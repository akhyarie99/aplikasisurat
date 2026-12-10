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

    public function test_custom_letterhead_footer_hide_unhide_and_template_crud(): void
    {
        Storage::fake('local');
        Storage::fake('private');
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $logo = \Illuminate\Http\UploadedFile::fake()->image('yapis-logo.png', 160, 160);

        $this->actingAs($tu)->post('/api/letterhead', [
            'show_header' => 1,
            'show_logo' => 1,
            'org_parent' => 'YAYASAN PENDIDIKAN ISLAM DAN SOSIAL (YAPIS) IBNU SINA',
            'org_name' => 'KB & TK, SD, SMP ISLAM AL-AZHAR CILACAP',
            'address_line' => 'Alamat: Jalan Galunggung No.8 Telp./Fax (0282) 532212 Cilacap 53223',
            'contact_line' => 'E-mail: alazhar_cilacap@yahoo.co.id',
            'border_style' => 'double',
            'show_footer' => 1,
            'footer_align' => 'right',
            'footer_place_date' => 'Cilacap, {{tanggal}}',
            'footer_title' => 'Mengetahui,',
            'footer_signer_role' => 'Kepala Yayasan',
            'footer_signer_name' => 'H. Ahmad',
            'footer_note' => 'Dokumen resmi yayasan.',
            'qr_position' => 'beside_ttd',
            'logo' => $logo,
        ])->assertOk()
            ->assertJsonPath('data.org_parent', 'YAYASAN PENDIDIKAN ISLAM DAN SOSIAL (YAPIS) IBNU SINA')
            ->assertJsonPath('data.show_header', true)
            ->assertJsonPath('data.show_footer', true)
            ->assertJsonPath('data.qr_position', 'beside_ttd');

        // Create custom template
        $tplRes = $this->actingAs($tu)->postJson('/api/templates', [
            'name' => 'Surat Keputusan (SK)',
            'code' => 'SURAT_SK_TEST',
            'show_header' => true,
            'use_global_header' => true,
            'body_template' => '<div><strong>SURAT KEPUTUSAN</strong> {{nomor_surat}} - {{perihal}}<p>{{isi_surat}}</p></div>',
            'show_footer' => true,
            'use_global_footer' => true,
            'is_active' => true,
        ])->assertCreated();
        $tplId = $tplRes->json('data.id');

        // 1. Outgoing letter with Kop & Footer shown
        $resVisible = $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Pengangkatan Pegawai Tetap',
            'priority' => 'biasa',
            'template_id' => $tplId,
            'body_content' => 'Menimbang butir 1 dan 2.',
            'show_header' => true,
            'show_footer' => true,
        ])->assertCreated();
        $htmlVisible = (string) $resVisible->json('data.body_html');
        $this->assertStringContainsString('KB &amp; TK, SD, SMP ISLAM AL-AZHAR CILACAP', $htmlVisible);
        $this->assertStringContainsString('Kepala Yayasan', $htmlVisible);
        $this->assertStringContainsString('data:image/png;base64,', $htmlVisible);
        $this->assertStringContainsString('qr-inline-slot', $htmlVisible);

        // 2. Outgoing letter with Kop & Footer hidden (kertas ber-kop fisik)
        $resHidden = $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Pengangkatan Tanpa Kop & Footer',
            'priority' => 'biasa',
            'template_id' => $tplId,
            'body_content' => 'Isi surat saja.',
            'show_header' => false,
            'show_footer' => false,
        ])->assertCreated();
        $htmlHidden = (string) $resHidden->json('data.body_html');
        $this->assertStringNotContainsString('AL-AZHAR CILACAP', $htmlHidden);
        $this->assertStringNotContainsString('Kepala Yayasan', $htmlHidden);

        // 3. Outgoing letter written with WYSIWYG rich HTML preserves tables/spacing while stripping scripts
        $resRichHtml = $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Surat Keputusan WYSIWYG',
            'priority' => 'biasa',
            'template_id' => LetterTemplate::where('code', 'SURAT_KEPUTUSAN')->value('id'),
            'body_content' => '<table border="0"><tr><td>Menimbang</td><td>:</td><td style="line-height:1.5;">Poin SK resmi</td></tr></table><script>alert(1)</script><p onclick="bad()" style="text-align:center;">MEMUTUSKAN</p>',
            'body_is_html' => true,
            'show_header' => true,
            'show_footer' => true,
        ])->assertCreated();
        $richHtml = (string) $resRichHtml->json('data.body_html');
        $this->assertStringContainsString('SURAT KEPUTUSAN', $richHtml);
        $this->assertStringContainsString('<table border="0">', $richHtml);
        $this->assertStringContainsString('line-height:1.5', $richHtml);
        $this->assertStringNotContainsString('<script', $richHtml);
        $this->assertStringNotContainsString('onclick', $richHtml);

        // Delete test template
        $this->actingAs($tu)->deleteJson("/api/templates/{$tplId}")->assertOk();
    }

    public function test_agenda_number_counter_tracking_and_traffic_destination_analytics(): void
    {
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $unitUser = User::where('email', 'program@surat.local')->first();
        $contact = Contact::first();

        // 1. Agenda numbering status & Roman month format counter override (TU & Super Admin allowed, unit blocked)
        $this->actingAs($unitUser)->postJson('/api/agenda-numbers/counter', [
            'type' => 'outgoing',
            'last_number' => 10,
        ])->assertStatus(403);

        $this->actingAs($tu)->postJson('/api/agenda-numbers/counter', [
            'type' => 'outgoing',
            'format' => 'SK/{YYYY}/{MM_ROMAN}/{SEQ}',
            'last_number' => 10,
        ])->assertOk()
            ->assertJsonPath('data.outgoing.last_number', 10)
            ->assertJsonPath('data.outgoing.next_number', 11);

        $statusRes = $this->actingAs($tu)->getJson('/api/agenda-numbers/status')->assertOk();
        $this->assertMatchesRegularExpression(
            '/^SK\/\d{4}\/(I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII)\/0011$/',
            (string) $statusRes->json('data.outgoing.next_preview')
        );

        // 2. Multi-period traffic & outgoing destinations analytics ("keluar ke mana saja")
        Correspondence::create([
            'type' => Correspondence::TYPE_OUTGOING,
            'letter_number' => 'SK/2026/XII/0010',
            'subject' => 'Balasan Kerja Sama Daerah',
            'priority' => 'biasa',
            'status' => Correspondence::STATUS_APPROVED,
            'contact_id' => $contact->id,
            'created_by' => $tu->id,
        ]);

        $this->actingAs($unitUser)->getJson('/api/analytics/traffic')->assertStatus(403);

        foreach (['daily', 'weekly', 'monthly', 'yearly'] as $period) {
            $res = $this->actingAs($tu)->getJson("/api/analytics/traffic?period={$period}&destination_scope=all")
                ->assertOk()
                ->assertJsonPath('data.period', $period)
                ->assertJsonStructure([
                    'data' => [
                        'snapshots' => ['today', 'this_week', 'this_month', 'this_year'],
                        'series',
                        'outgoing_destinations' => ['data', 'total', 'current_page'],
                    ],
                ]);

            $this->assertGreaterThan(0, count($res->json('data.outgoing_destinations.data')));
        }
        // Verify destination_scope=today strictly excludes yesterday evening letters (WIB 21:59 vs UTC boundary check)
        $yesterdayLetter = Correspondence::create([
            'type' => Correspondence::TYPE_OUTGOING,
            'letter_number' => 'SK/2026/12/0001',
            'subject' => 'Surat Kemarin Malam',
            'priority' => 'biasa',
            'status' => Correspondence::STATUS_APPROVED,
            'contact_id' => $contact->id,
            'created_by' => $tu->id,
        ]);
        $yesterdayLocal = now('Asia/Jakarta')->subDay()->setTime(21, 59, 0)->timezone(config('app.timezone', 'UTC'));
        $yesterdayLetter->forceFill(['created_at' => $yesterdayLocal, 'updated_at' => $yesterdayLocal])->saveQuietly();

        $todayTraffic = $this->actingAs($tu)->getJson('/api/analytics/traffic?period=daily&destination_scope=today')
            ->assertOk();
        $this->assertEquals(1, $todayTraffic->json('data.snapshots.today.outgoing'));
        $this->assertEquals(1, $todayTraffic->json('data.outgoing_destinations.data.0.total_letters'));
    }

    public function test_edit_and_delete_outgoing_letter_respects_rbac_and_final_lock(): void
    {
        Storage::fake('private');
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $unitProg = User::where('email', 'program@surat.local')->first();
        $unitKeu = User::where('email', 'keuangan@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $superAdmin = User::where('email', 'admin@surat.local')->first();

        $draft = $this->actingAs($unitProg)->postJson('/api/outgoing', [
            'subject' => 'Draf Awal Keliru',
            'priority' => 'biasa',
            'body_content' => '<p>Isi awal</p>',
            'body_is_html' => true,
            'show_header' => true,
            'show_footer' => true,
        ])->assertCreated();

        $draftId = $draft->json('data.id');
        $oldPath = $draft->json('data.file_path');

        // IDOR check: another unit cannot edit or delete someone else's outgoing letter
        $this->actingAs($unitKeu)->putJson("/api/outgoing/{$draftId}", ['subject' => 'Hack'])->assertStatus(403);
        $this->actingAs($unitKeu)->deleteJson("/api/outgoing/{$draftId}")->assertStatus(403);

        // Creator can edit & update content + regenerate draft PDF
        $this->actingAs($unitProg)->putJson("/api/outgoing/{$draftId}", [
            'subject' => 'Draf Sudah Diperbaiki',
            'body_content' => '<p>Isi yang sudah direvisi dengan rapi</p>',
            'body_is_html' => true,
            'show_header' => false,
            'show_footer' => true,
        ])->assertOk()
            ->assertJsonPath('data.subject', 'Draf Sudah Diperbaiki')
            ->assertJsonPath('data.show_header', false);

        $updatedHtml = (string) Correspondence::find($draftId)->body_html;
        $this->assertStringContainsString('Isi yang sudah direvisi dengan rapi', $updatedHtml);

        // Creator can delete unfinalized draft (removes file too)
        $this->actingAs($unitProg)->deleteJson("/api/outgoing/{$draftId}")->assertOk();
        $this->assertDatabaseMissing('correspondences', ['id' => $draftId]);
        Storage::disk('private')->assertMissing($oldPath);

        // Finalized (approved) letter is locked from edit/delete by TU/unit, only Super Admin allowed
        $locked = Correspondence::create([
            'type' => Correspondence::TYPE_OUTGOING,
            'letter_number' => 'SK/2026/12/0099',
            'subject' => 'Surat Resmi Terbit',
            'priority' => 'biasa',
            'status' => Correspondence::STATUS_APPROVED,
            'created_by' => $unitProg->id,
        ]);

        $this->actingAs($unitProg)->putJson("/api/outgoing/{$locked->id}", ['subject' => 'Ubah'])->assertStatus(422);
        $this->actingAs($tu)->deleteJson("/api/outgoing/{$locked->id}")->assertStatus(422);
        $this->actingAs($pimpinan)->deleteJson("/api/outgoing/{$locked->id}")->assertStatus(422);
        $this->actingAs($superAdmin)->deleteJson("/api/outgoing/{$locked->id}")->assertOk();
    }

    public function test_archive_detail_edit_meta_unarchive_and_super_admin_delete(): void
    {
        Storage::fake('private');
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $unitProg = User::where('email', 'program@surat.local')->first();
        $superAdmin = User::where('email', 'admin@surat.local')->first();

        $letter = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0888',
            'subject' => 'Arsip Surat Rahasia Uji',
            'priority' => 'rahasia',
            'status' => Correspondence::STATUS_COMPLETED,
            'classification_code' => '005',
            'retention_status' => 'active',
            'created_by' => $tu->id,
        ]);

        // Archive & view detail (unit user without disposition blocked from viewing secret archive detail)
        $this->actingAs($tu)->postJson("/api/correspondences/{$letter->id}/archive")->assertOk();
        $this->actingAs($unitProg)->getJson("/api/archive/{$letter->id}")->assertStatus(403);
        $this->actingAs($tu)->getJson("/api/archive/{$letter->id}")
            ->assertOk()
            ->assertJsonPath('data.subject', 'Arsip Surat Rahasia Uji');

        // Edit retention/classification meta (TU allowed)
        $this->actingAs($tu)->putJson("/api/correspondences/{$letter->id}/archive-meta", [
            'classification_code' => '100',
            'retention_status' => 'inactive',
            'summary' => 'Dipindahkan ke inaktif',
        ])->assertOk()
            ->assertJsonPath('data.classification_code', '100')
            ->assertJsonPath('data.retention_status', 'inactive');

        // Unarchive restores operational status
        $this->actingAs($tu)->postJson("/api/correspondences/{$letter->id}/unarchive")
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);

        // Delete from archive strictly restricted to Super Admin
        $this->actingAs($tu)->deleteJson("/api/archive/{$letter->id}")->assertStatus(403);
        $this->actingAs($superAdmin)->deleteJson("/api/archive/{$letter->id}")->assertOk();
        $this->assertDatabaseMissing('correspondences', ['id' => $letter->id]);
    }

    public function test_uploaded_banner_letterhead_and_top_right_date_recipient_format(): void
    {
        Storage::fake('local');
        Storage::fake('private');
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $banner = \Illuminate\Http\UploadedFile::fake()->image('kop-alazhar.png', 1200, 260);

        $res = $this->actingAs($tu)->post('/api/letterhead', [
            'show_header' => 1,
            'header_mode' => 'image',
            'banner_bottom_border' => 'none',
            'city' => 'Cilacap',
            'show_hijri_date' => 1,
            'banner' => $banner,
        ]);

        $res->assertOk()
            ->assertJsonPath('data.header_mode', 'image')
            ->assertJsonPath('data.city', 'Cilacap')
            ->assertJsonPath('data.show_hijri_date', true);
        $this->assertNotNull($res->json('data.banner_url'));

        $contact = Contact::create([
            'name' => 'Hj. Sri Hartanti Sachroni, S.S.',
            'organization' => 'Ketua Yayasan Sigma Mutiara Bunda',
            'type' => Contact::TYPE_PARTNER,
        ]);

        $tpl = LetterTemplate::where('code', 'SURAT_RESMI_ISLAMI')->first();
        $this->assertNotNull($tpl);

        $draft = $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Jawaban Surat Permohonan Kunjungan',
            'priority' => 'biasa',
            'template_id' => $tpl->id,
            'contact_id' => $contact->id,
            'letter_date' => '2026-11-23',
            'attachment_note' => '1 Berkas',
            'body_content' => '<p>Berdasarkan surat permohonan kunjungan tersebut, bersama ini kami menyetujui kegiatan dimaksud.</p>',
            'body_is_html' => true,
            'show_header' => true,
            'show_footer' => true,
        ])->assertCreated();

        $html = (string) $draft->json('data.body_html');
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('width:100%;height:auto', $html);
        $this->assertStringContainsString('text-align:right;padding:0;">Cilacap, 13 Jumadil Akhir 1448 H<br>23 November 2026 M', $html);
        $this->assertStringContainsString('1 Berkas', $html);
        $this->assertStringContainsString('Ykh.', $html);
        $this->assertStringContainsString('Hj. Sri Hartanti Sachroni, S.S.', $html);
        $this->assertStringContainsString('Ketua Yayasan Sigma Mutiara Bunda', $html);
        $this->assertStringContainsString('Assalamu`alaikum warahmatullahi wabarakatuh.', $html);

        // Remove banner and restore builder mode cleanly
        $this->actingAs($tu)->post('/api/letterhead', [
            'header_mode' => 'builder',
            'org_name' => 'YAPIS IBNU SINA CILACAP',
            'remove_banner' => 1,
        ])->assertOk()
            ->assertJsonPath('data.header_mode', 'builder')
            ->assertJsonPath('data.banner_url', null);

        // Enable underline toggles for letter number, subject (Hal), and Hijri date
        $this->actingAs($tu)->post('/api/letterhead', [
            'header_mode' => 'builder',
            'org_name' => 'YAPIS IBNU SINA CILACAP',
            'city' => 'Cilacap',
            'show_hijri_date' => 1,
            'underline_letter_number' => 1,
            'underline_subject' => 1,
            'underline_hijri_date' => 1,
        ])->assertOk()
            ->assertJsonPath('data.underline_letter_number', true)
            ->assertJsonPath('data.underline_subject', true)
            ->assertJsonPath('data.underline_hijri_date', true);

        $underlined = $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Undangan Resmi Yayasan',
            'letter_number' => '184.110.800.11.2026',
            'priority' => 'biasa',
            'template_id' => $tpl->id,
            'contact_id' => $contact->id,
            'letter_date' => '2026-11-23',
            'body_content' => '<p>Isi surat uji garis bawah.</p>',
            'body_is_html' => true,
        ])->assertCreated();

        $underlinedHtml = (string) $underlined->json('data.body_html');
        $this->assertStringContainsString('<u>184.110.800.11.2026</u>', $underlinedHtml);
        $this->assertStringContainsString('<strong><u>Undangan Resmi Yayasan</u></strong>', $underlinedHtml);
        $this->assertStringContainsString('Cilacap, <u>13 Jumadil Akhir 1448 H</u><br>23 November 2026 M', $underlinedHtml);
    }

    public function test_outgoing_manual_vs_auto_numbering_mode(): void
    {
        Storage::fake('private');
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $tpl = LetterTemplate::where('code', 'SURAT_RESMI')->first();

        // Switch outgoing numbering mode to manual
        $this->actingAs($tu)->postJson('/api/agenda-numbers/counter', [
            'type' => 'outgoing',
            'mode' => 'manual',
            'format' => 'SK/{YYYY}/{MM}/{SEQ}',
            'last_number' => 5,
        ])->assertOk()
            ->assertJsonPath('data.outgoing.mode', 'manual');

        $this->actingAs($tu)->getJson('/api/agenda-numbers/status')
            ->assertOk()
            ->assertJsonPath('data.outgoing.mode', 'manual');

        // Submitting without letter_number in manual mode MUST fail cleanly
        $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Surat Tanpa Nomor Di Mode Manual',
            'priority' => 'biasa',
            'template_id' => $tpl->id,
            'body_content' => '<p>Isi</p>',
            'body_is_html' => true,
            'approval_steps' => [
                ['step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id],
            ],
            'submit_for_approval' => true,
        ])->assertStatus(422);

        // Creating & approving WITH user-entered manual letter_number uses exact input & keeps auto counter intact
        $manualCreate = $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Surat Cocok Arsip Offline',
            'letter_number' => '184.110.800.11.2026',
            'priority' => 'penting',
            'template_id' => $tpl->id,
            'body_content' => '<p>Isi surat sesuai file offline.</p>',
            'body_is_html' => true,
            'approval_steps' => [
                ['step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id],
            ],
            'submit_for_approval' => true,
        ])->assertOk();

        $outId = $manualCreate->json('data.id');
        $this->assertSame('184.110.800.11.2026', $manualCreate->json('data.letter_number'));
        $this->assertStringContainsString('184.110.800.11.2026', (string) $manualCreate->json('data.body_html'));

        $approved = $this->actingAs($pimpinan)->postJson("/api/outgoing/{$outId}/approve")
            ->assertOk()
            ->assertJsonPath('data.letter_number', '184.110.800.11.2026')
            ->assertJsonPath('data.agenda_number', '184.110.800.11.2026');

        $this->assertStringContainsString('184.110.800.11.2026', (string) $approved->json('data.body_html'));
        // Auto counter must remain unchanged at 5
        $this->actingAs($tu)->getJson('/api/agenda-numbers/status')
            ->assertJsonPath('data.outgoing.last_number', 5);
    }

    public function test_outgoing_optional_wa_notification_skip_toggle(): void
    {
        Storage::fake('private');
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $contact = Contact::first();
        $tpl = LetterTemplate::where('code', 'SURAT_RESMI')->first();

        Http::fake([
            'https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'wa_skip_test']], 200),
        ]);

        // Create & submit outgoing letter with send_wa_notification = false
        $res = $this->actingAs($tu)->postJson('/api/outgoing', [
            'subject' => 'Surat Biasa Tanpa Notif WA',
            'priority' => 'biasa',
            'template_id' => $tpl->id,
            'contact_id' => $contact->id,
            'body_content' => '<p>Surat biasa tanpa notifikasi WA.</p>',
            'body_is_html' => true,
            'send_wa_notification' => false,
            'approval_steps' => [
                ['step_name' => 'Paraf Tata Usaha', 'approver_id' => $tu->id],
                ['step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id],
            ],
            'submit_for_approval' => true,
        ])->assertOk()
            ->assertJsonPath('data.send_wa_notification', false);

        $outId = $res->json('data.id');

        // Zero WA calls during submit & approval steps & external send when send_wa_notification is false
        Http::assertNothingSent();

        $this->actingAs($tu)->postJson("/api/outgoing/{$outId}/approve")->assertOk();
        Http::assertNothingSent();

        $this->actingAs($pimpinan)->postJson("/api/outgoing/{$outId}/approve")->assertOk();
        $this->actingAs($tu)->postJson("/api/outgoing/{$outId}/send-external")->assertOk();
        Http::assertNothingSent();

        // Deleting cleans up skip list cleanly
        $admin = User::where('email', 'admin@surat.local')->first();
        $this->actingAs($admin)->deleteJson("/api/outgoing/{$outId}")->assertOk();
        $this->assertNotContains($outId, SystemSetting::getValue('outgoing_skip_wa_ids', []));
    }
}
