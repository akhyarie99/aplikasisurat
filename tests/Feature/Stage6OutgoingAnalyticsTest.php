<?php

namespace Tests\Feature;

use App\Mail\CorrespondenceMail;
use App\Models\Contact;
use App\Models\Correspondence;
use App\Models\LetterTemplate;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage6OutgoingAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_outgoing_approval_workflow_qr_verification_and_external_distribution(): void
    {
        Storage::fake('private');
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');
        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'wa_out']], 200)]);

        $tu = User::where('email', 'tu@surat.local')->first();
        $sek = User::where('email', 'sekretaris@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $unitUser = User::where('email', 'program@surat.local')->first();
        $contact = Contact::first();
        $template = LetterTemplate::where('code', 'SURAT_RESMI')->first();

        $parent = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0099',
            'subject' => 'Undangan Awal',
            'priority' => 'biasa',
            'status' => Correspondence::STATUS_DISPOSED,
            'created_by' => $tu->id,
        ]);

        // 1. Unit user creates outgoing draft linked to incoming letter, number MUST remain null
        $createRes = $this->actingAs($unitUser)->postJson('/api/outgoing', [
            'subject' => 'Balasan Undangan Rapat',
            'body_content' => 'Kami menyatakan siap hadir pada rapat tersebut.',
            'template_id' => $template->id,
            'contact_id' => $contact->id,
            'parent_letter_id' => $parent->id,
            'priority' => 'penting',
            'approval_steps' => [
                ['step_name' => 'Paraf Tata Usaha', 'approver_id' => $tu->id],
                ['step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id],
            ],
            'submit_for_approval' => true,
        ]);
        $createRes->assertOk();
        $outId = $createRes->json('data.id');
        $this->assertNull($createRes->json('data.letter_number'));

        // 2. TU approves step 1 -> moves to sign_pimpinan
        $this->actingAs($tu)->postJson("/api/outgoing/{$outId}/approve")->assertOk()
            ->assertJsonPath('data.status', Correspondence::STATUS_SIGN_PIMPINAN);

        // Sekretaris CANNOT sign final step on behalf of Pimpinan
        $this->actingAs($sek)->postJson("/api/outgoing/{$outId}/approve")->assertStatus(403);

        // 3. Pimpinan rejects for revision, then re-submit & approve
        $this->actingAs($pimpinan)->postJson("/api/outgoing/{$outId}/reject", ['notes' => 'Perbaiki tanggal rapat'])->assertOk()
            ->assertJsonPath('data.status', Correspondence::STATUS_REJECTED);

        $this->actingAs($unitUser)->postJson("/api/outgoing/{$outId}/submit")->assertOk();
        $approveFinal = $this->actingAs($pimpinan)->postJson("/api/outgoing/{$outId}/approve");
        $approveFinal->assertOk()
            ->assertJsonPath('data.status', Correspondence::STATUS_APPROVED);

        $letterNumber = $approveFinal->json('data.letter_number');
        $verifyToken = $approveFinal->json('data.verification_token');
        $this->assertMatchesRegularExpression('/^SK\/\d{4}\/\d{2}\/0001$/', $letterNumber);
        $this->assertNotNull($verifyToken);
        Storage::disk('private')->assertExists($approveFinal->json('data.file_path'));

        // 4. Public QR Verification endpoint
        $this->getJson("/api/verify/{$verifyToken}")
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('data.letter_number', $letterNumber);

        // 5. External distribution (WA + Email)
        $this->actingAs($tu)->postJson("/api/outgoing/{$outId}/send-external")
            ->assertOk()
            ->assertJsonPath('data.status', Correspondence::STATUS_SENT);

        Mail::assertSent(CorrespondenceMail::class, fn ($m) => $m->hasTo($contact->email));
        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'document' && ($req->data()['phone'] ?? null) === $contact->phone);
    }

    public function test_outgoing_supports_uploaded_word_or_stamped_pdf_without_overwriting(): void
    {
        Storage::fake('private');
        Mail::fake();
        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['message_id' => 'wa_stamped'], 200)]);
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $contact = Contact::first();

        $stampedPdf = \Illuminate\Http\UploadedFile::fake()->create('surat-ttd-stempel.pdf', 300, 'application/pdf');

        $res = $this->actingAs($tu)->post('/api/outgoing', [
            'subject' => 'Surat Resmi Bertanda Tangan Basah',
            'letter_number' => '001/ST-MANUAL/XII/2026',
            'priority' => 'penting',
            'contact_id' => $contact->id,
            'file' => $stampedPdf,
            'approval_steps' => [
                ['step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id],
            ],
            'submit_for_approval' => true,
        ]);

        $res->assertOk();
        $outId = $res->json('data.id');
        $uploadedPath = $res->json('data.file_path');
        $this->assertStringContainsString('/uploaded-', $uploadedPath);

        $approved = $this->actingAs($pimpinan)->postJson("/api/outgoing/{$outId}/approve");
        $approved->assertOk()
            ->assertJsonPath('data.file_path', $uploadedPath)
            ->assertJsonPath('data.letter_number', '001/ST-MANUAL/XII/2026');

        // Also test replacing via upload-file endpoint
        $newScan = \Illuminate\Http\UploadedFile::fake()->create('scan-revisi.pdf', 250, 'application/pdf');
        $this->actingAs($tu)->post("/api/outgoing/{$outId}/upload-file", ['file' => $newScan])->assertOk();
    }

    public function test_archive_executive_dashboard_and_report_exports(): void
    {
        $this->seed(DatabaseSeeder::class);
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $tu = User::where('email', 'tu@surat.local')->first();

        $letter = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0055',
            'subject' => 'Arsip Penting',
            'priority' => 'penting',
            'status' => Correspondence::STATUS_COMPLETED,
            'completed_at' => now(),
            'created_by' => $tu->id,
        ]);

        // Archive
        $this->actingAs($tu)->postJson("/api/correspondences/{$letter->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', Correspondence::STATUS_ARCHIVED);

        $this->actingAs($tu)->getJson('/api/archive?search=Arsip%20Penting')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Dashboard analytics
        $this->actingAs($pimpinan)->getJson('/api/analytics/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'kpis' => ['incoming_this_month', 'sla_compliance_rate', 'att_leader_hours', 'att_unit_hours'],
                    'sla_trend',
                    'unit_workload',
                    'priority_distribution',
                    'notification_stats',
                ],
            ]);

        // Exports: JSON (paginated + filtered), PDF, XLSX, CSV
        $this->actingAs($pimpinan)->getJson('/api/reports/agenda/export?report_type=agenda&format=json&per_page=5&page=1&type=incoming&priority=penting&search=Arsip%20Penting')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.total', 1);

        $this->actingAs($tu)->getJson('/api/contacts?paginate=1&per_page=5&page=1')
            ->assertOk()
            ->assertJsonPath('per_page', 5)
            ->assertJsonPath('current_page', 1);

        $this->actingAs($tu)->getJson('/api/classifications?paginate=1&per_page=5&page=1')
            ->assertOk()
            ->assertJsonPath('per_page', 5)
            ->assertJsonPath('current_page', 1);

        $this->actingAs($pimpinan)->get('/api/reports/agenda/export?report_type=sla&format=pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($pimpinan)->get('/api/reports/agenda/export?report_type=aging&format=xlsx')->assertOk();
        $this->actingAs($pimpinan)->get('/api/reports/agenda/export?report_type=audit&format=csv')->assertOk();
    }
}
