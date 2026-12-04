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
}
