<?php

namespace Tests\Feature;

use App\Jobs\SendWaMessageJob;
use App\Mail\CorrespondenceMail;
use App\Models\Contact;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\WaResponderService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage3WaEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_wa_responder_service_endpoints_and_contact_sync(): void
    {
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');

        Http::fake([
            'https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'msg_001']], 200),
            'https://crm.waresponder.com/api/v1/groups' => Http::response(['data' => [['jid' => '1203630001@g.us', 'name' => 'Grup TU']]], 200),
            'https://crm.waresponder.com/api/v1/contacts*' => Http::sequence()
                ->push(['data' => []], 200)
                ->push(['data' => ['id' => 998]], 201),
        ]);

        $wa = app(WaResponderService::class);
        $resText = $wa->sendText('08123456789', 'Halo');
        $this->assertSame('msg_001', $resText['data']['id']);

        $wa->sendDocument('08123456789', 'https://app.test/doc.pdf', 'surat.pdf', 'Lampiran');
        $wa->sendButtons('08123456789', 'Pilih:', [['id' => 'a', 'text' => 'OK']]);
        $wa->sendTemplate('08123456789', 'reminder_sla_surat', ['nama' => 'Budi']);
        $wa->sendReaction('08123456789', 'wamid_1', '✅');

        $groups = $wa->getGroups();
        $this->assertSame('1203630001@g.us', $groups[0]['jid']);

        $contact = Contact::create(['name' => 'Vendor Baru', 'phone' => '081999888777', 'type' => 'vendor']);
        $synced = $wa->syncContact($contact);
        $this->assertSame('998', $synced->wa_crm_contact_id);

        Http::assertSent(function ($request) {
            return $request->hasHeader('X-API-Key', 'wacrm_test_key');
        });
    }

    public function test_submit_incoming_dispatches_dual_channel_and_protects_confidential_letters(): void
    {
        Storage::fake('private');
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');

        Http::fake([
            'https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'msg_ok']], 200),
        ]);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $pdf = UploadedFile::fake()->create('normal.pdf', 100, 'application/pdf');

        // Normal letter -> sends document + buttons + email
        $res = $this->actingAs($tu)->post('/api/incoming', [
            'subject' => 'Rapat Koordinasi',
            'priority' => 'segera',
            'target_leader_id' => $pimpinan->id,
            'file' => $pdf,
        ]);
        $idNormal = $res->json('data.id');
        $this->actingAs($tu)->postJson("/api/incoming/{$idNormal}/submit")->assertOk();

        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'document');
        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'buttons' && str_contains($req->data()['body'] ?? '', '/m/disp/'));
        Mail::assertSent(CorrespondenceMail::class, fn ($m) => $m->hasTo($pimpinan->email));

        // Confidential letter -> NEVER sends document over WA
        $secretPdf = UploadedFile::fake()->create('secret.pdf', 100, 'application/pdf');
        $resSecret = $this->actingAs($tu)->post('/api/incoming', [
            'subject' => 'Dokumen Rahasia',
            'priority' => 'rahasia',
            'target_leader_id' => $pimpinan->id,
            'file' => $secretPdf,
        ]);
        $idSecret = $resSecret->json('data.id');

        Http::fake([
            'https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'msg_sec']], 200),
        ]);
        $this->actingAs($tu)->postJson("/api/incoming/{$idSecret}/submit")->assertOk();

        Http::assertNotSent(fn ($req) => ($req->data()['type'] ?? null) === 'document');
        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'text' && str_contains($req->data()['text'] ?? '', 'SURAT RAHASIA'));
    }

    public function test_quiet_hours_and_dlq_email_fallback_and_manual_retry(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 4, 22, 0, 0, 'Asia/Jakarta'));

        $svc = app(NotificationService::class);
        $release = $svc->nextSendTime(true, false);
        $this->assertNotNull($release);
        $this->assertSame('2026-12-05 07:30:00', $release->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertNull($svc->nextSendTime(true, true)); // emergency bypasses quiet hours

        Carbon::setTestNow();

        // Simulate permanent WA failure -> DLQ + email fallback
        $log = NotificationLog::create([
            'idempotency_key' => 'test:dlq:1',
            'channel' => NotificationLog::CHANNEL_WA,
            'recipient' => '628111222333',
            'event_type' => 'test.event',
            'payload_json' => [
                'wa_type' => 'text',
                'wa_payload' => ['body' => 'Test'],
                'fallback_email' => [
                    'to' => 'pimpinan@surat.local',
                    'subject' => 'Fallback Email Test',
                    'body' => 'WA gagal, ini email fallback.',
                ],
            ],
            'status' => NotificationLog::STATUS_QUEUED,
        ]);

        $job = new SendWaMessageJob($log->id);
        $job->failed(new Exception('503 Service Unavailable'));

        $this->assertDatabaseHas('notification_logs', ['id' => $log->id, 'status' => 'failed']);
        Mail::assertSent(CorrespondenceMail::class, fn ($m) => $m->hasTo('pimpinan@surat.local'));

        // Super Admin manual retry
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');
        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'retry_ok']], 200)]);
        $admin = User::where('email', 'admin@surat.local')->first();
        $this->actingAs($admin)->postJson("/api/notifications/logs/{$log->id}/retry")->assertOk();
        $this->assertDatabaseHas('notification_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_wa_session_status_qr_scan_and_manual_test_send_text_image_pdf(): void
    {
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');

        $admin = User::where('email', 'admin@surat.local')->first();
        $tu = User::where('email', 'tu@surat.local')->first();

        Http::fake([
            'https://crm.waresponder.com/api/v1/sessions' => Http::sequence()
                ->push([
                    ['id' => 18, 'name' => 'Instansi A', 'status' => 'disconnected', 'phone_number' => '628111'],
                    ['id' => 99, 'name' => 'Klien Lain Rahasia', 'status' => 'connected', 'phone_number' => '628999999'],
                ], 200)
                ->push([
                    'data' => ['id' => 77, 'name' => 'Surat Sekolah Baru', 'status' => 'qr'],
                ], 201),
            'https://crm.waresponder.com/api/v1/sessions/77' => Http::response([
                'id' => 77, 'name' => 'Surat Sekolah Baru', 'status' => 'qr', 'phone_number' => null,
            ], 200),
            'https://crm.waresponder.com/api/v1/sessions/77/qr' => Http::response([
                'status' => 'qr',
                'qr' => '2@SAMPLE_BAILEYS_QR_STRING',
            ], 200),
            'https://crm.waresponder.com/api/v1/messages/send' => Http::response([
                'data' => ['id' => 'wa_test_123'],
            ], 200),
        ]);

        // RBAC check
        $this->actingAs($tu)->getJson('/api/integrations/wa/status')->assertStatus(403);
        $this->actingAs($tu)->postJson('/api/integrations/wa/test', ['target' => '081234', 'type' => 'text', 'message' => 'hi'])->assertStatus(403);

        // Multi-session key without pin hides unrelated client phone numbers
        $this->actingAs($admin)->getJson('/api/integrations/wa/status')
            ->assertOk()
            ->assertJsonPath('data.requires_pin', true)
            ->assertJsonCount(0, 'data.sessions');

        // Creating a dedicated session automatically pins wa_crm_session_id and shows only that session
        $this->actingAs($admin)->postJson('/api/integrations/wa/session', [
            'name' => 'Surat Sekolah Baru',
        ])->assertCreated()
            ->assertJsonPath('data.status.pinned', true)
            ->assertJsonPath('data.status.sessions.0.id', 77);

        $qrRes = $this->actingAs($admin)->getJson('/api/integrations/wa/qr')
            ->assertOk()
            ->assertJsonPath('data.status', 'qr');
        $this->assertStringStartsWith('data:image/png;base64,', (string) $qrRes->json('data.qr_data_uri'));

        // Test 1: Text message
        $this->actingAs($admin)->postJson('/api/integrations/wa/test', [
            'target' => '082323026919',
            'type' => 'text',
            'message' => 'Halo tes text WA',
        ])->assertOk();

        // Test 2: Uploaded PNG image (sent via base64 data URI)
        $img = UploadedFile::fake()->image('banner-tes.png', 100, 100);
        $this->actingAs($admin)->post('/api/integrations/wa/test', [
            'target' => '082323026919',
            'type' => 'image',
            'message' => 'Caption gambar tes',
            'attachment' => $img,
        ])->assertOk();

        // Test 3: Uploaded PDF document (sent via base64 data URI)
        $pdf = UploadedFile::fake()->createWithContent('lampiran-tes.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
        $this->actingAs($admin)->post('/api/integrations/wa/test', [
            'target' => '1203630001@g.us',
            'type' => 'document',
            'message' => 'Caption PDF tes',
            'attachment' => $pdf,
        ])->assertOk();

        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'text' && ($req->data()['phone'] ?? null) === '6282323026919');
        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'image' && str_starts_with((string) ($req->data()['base64'] ?? ''), 'data:image/'));
        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'document' && str_starts_with((string) ($req->data()['base64'] ?? ''), 'data:application/pdf;base64,'));
    }

    public function test_wa_and_email_notifications_use_dynamic_org_name_branding(): void
    {
        Storage::fake('private');
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');
        SystemSetting::setValue('org_name', 'Yayasan Pendidikan Harapan Bangsa', 'branding');

        Http::fake([
            'https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'msg_brand']], 200),
        ]);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $progUser = User::where('email', 'program@surat.local')->first();
        $pdf = UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf');

        // 1. WaResponderService default footer respects org_name
        app(WaResponderService::class)->sendButtons('08123456789', 'Pesan uji', [['id' => 'x', 'text' => 'Pilih']]);
        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'buttons'
            && ($req->data()['footer'] ?? null) === 'Yayasan Pendidikan Harapan Bangsa');

        // 2. Incoming letter notification uses formal greeting + dynamic branding footer
        $res = $this->actingAs($tu)->post('/api/incoming', [
            'subject' => 'Undangan Rapat Tahunan',
            'priority' => 'penting',
            'target_leader_id' => $pimpinan->id,
            'file' => $pdf,
        ]);
        $letterId = $res->json('data.id');
        $this->actingAs($tu)->postJson("/api/incoming/{$letterId}/submit")->assertOk();

        Http::assertSent(function ($req) {
            $data = $req->data();
            if (($data['type'] ?? null) !== 'buttons' || ! str_contains((string) ($data['body'] ?? ''), 'Undangan Rapat Tahunan')) {
                return false;
            }
            $allButtonsShort = collect($data['buttons'] ?? [])->every(fn ($b) => mb_strlen((string) ($b['text'] ?? '')) <= 20);

            return ($data['footer'] ?? null) === 'Yayasan Pendidikan Harapan Bangsa'
                && str_contains((string) $data['body'], 'Yth.')
                && ! str_contains((string) $data['body'], 'E-Correspondence System')
                && $allButtonsShort;
        });

        // 3. Disposition notification also uses dynamic branding footer
        $this->actingAs($pimpinan)->postJson("/api/incoming/{$letterId}/dispositions", [
            'targets' => [['to_user_id' => $progUser->id]],
            'instruction_type' => 'Tindak Lanjuti',
        ])->assertCreated();

        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'buttons'
            && str_contains((string) ($req->data()['body'] ?? ''), 'DISPOSISI SURAT MASUK')
            && ($req->data()['footer'] ?? null) === 'Yayasan Pendidikan Harapan Bangsa');

        // 4. Email HTML view renders dynamic org_name footer
        $html = (new CorrespondenceMail('Judul Uji', 'Isi pesan uji'))->render();
        $this->assertStringContainsString('Yayasan Pendidikan Harapan Bangsa', $html);
        $this->assertStringNotContainsString('E-Correspondence System', $html);
    }
}
