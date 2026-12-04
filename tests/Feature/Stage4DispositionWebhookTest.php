<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\FollowUp;
use App\Models\MagicLink;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\MagicLinkService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Stage4DispositionWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_disposition_lifecycle_nested_delegation_and_rahasia_reveal(): void
    {
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');
        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'wa_1']], 200)]);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $progUser = User::where('email', 'program@surat.local')->first();
        $keuUser = User::where('email', 'keuangan@surat.local')->first();
        $progUnit = Unit::where('code', 'PROG')->first();
        $keuUnit = Unit::where('code', 'KEU')->first();

        // Create & submit a Rahasia letter
        $res = $this->actingAs($tu)->postJson('/api/incoming', [
            'subject' => 'Audit Internal Rahasia',
            'priority' => 'rahasia',
            'target_leader_id' => $pimpinan->id,
            'watcher_unit_ids' => [$progUnit->id],
        ]);
        $letterId = $res->json('data.id');
        $this->actingAs($tu)->postJson("/api/incoming/{$letterId}/submit")->assertOk();

        // PROG unit user cannot see Rahasia before disposition
        $this->actingAs($progUser)->getJson("/api/incoming/{$letterId}")->assertStatus(403);

        // Pimpinan disposes to PROG & KEU in parallel
        $dispRes = $this->actingAs($pimpinan)->postJson("/api/incoming/{$letterId}/dispositions", [
            'targets' => [
                ['to_unit_id' => $progUnit->id],
                ['to_unit_id' => $keuUnit->id],
            ],
            'instruction_type' => 'Telaah & Laporkan',
            'notes' => 'Segera telaah bersama',
            'priority' => 'segera',
        ]);
        $dispRes->assertCreated()->assertJsonCount(2, 'data');

        // Now PROG user CAN view the Rahasia letter
        $this->actingAs($progUser)->getJson("/api/incoming/{$letterId}")->assertOk();

        $progDispId = $dispRes->json('data.0.id');
        $keuDispId = $dispRes->json('data.1.id');

        // Acknowledge & nested delegation
        $this->actingAs($progUser)->patchJson("/api/dispositions/{$progDispId}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.status', Disposition::STATUS_ACKNOWLEDGED);

        $this->actingAs($progUser)->postJson("/api/incoming/{$letterId}/dispositions", [
            'targets' => [['to_user_id' => $progUser->id]],
            'instruction_type' => 'Tindak Lanjuti',
            'parent_disposition_id' => $progDispId,
        ])->assertCreated();

        // Follow-up 50% -> in_progress
        $this->actingAs($progUser)->postJson("/api/dispositions/{$progDispId}/follow-ups", [
            'action_note' => 'Sedang menyusun draf telaahan',
            'progress_percent' => 50,
            'next_followup_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated();

        $this->assertDatabaseHas('correspondences', ['id' => $letterId, 'status' => Correspondence::STATUS_IN_PROGRESS]);

        // Both complete 100% -> correspondence completed
        $this->actingAs($progUser)->postJson("/api/dispositions/{$progDispId}/follow-ups", [
            'action_note' => 'Telaahan PROG selesai',
            'progress_percent' => 100,
        ])->assertCreated();

        $this->actingAs($keuUser)->postJson("/api/dispositions/{$keuDispId}/follow-ups", [
            'action_note' => 'Telaahan KEU selesai',
            'progress_percent' => 100,
        ])->assertCreated();

        $this->assertDatabaseHas('correspondences', ['id' => $letterId, 'status' => Correspondence::STATUS_COMPLETED]);
    }

    public function test_magic_link_auto_login_and_two_way_wa_webhook_idempotency(): void
    {
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');
        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'wa_ok']], 200)]);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $progUser = User::where('email', 'program@surat.local')->first();
        $progUnit = Unit::where('code', 'PROG')->first();

        $create = $this->actingAs($tu)->postJson('/api/incoming', [
            'subject' => 'Rapat Lintas Dinas',
            'priority' => 'segera',
            'target_leader_id' => $pimpinan->id,
            'watcher_unit_ids' => [$progUnit->id],
        ]);
        $letter = Correspondence::find($create->json('data.id'));
        $this->actingAs($tu)->postJson("/api/incoming/{$letter->id}/submit")->assertOk();
        $letter->refresh();

        // 1. Magic Link auto-login
        $magicUrl = app(MagicLinkService::class)->createFor($pimpinan, $letter, MagicLink::PURPOSE_DISPOSITION);
        $token = basename($magicUrl);
        $this->getJson("/api/magic/{$token}")
            ->assertOk()
            ->assertJsonPath('purpose', MagicLink::PURPOSE_DISPOSITION)
            ->assertJsonPath('correspondence.status', Correspondence::STATUS_READ_BY_LEADER);

        // 2. Webhook: lead_fwd_{id} creates disposition + duplicate payload is ignored
        $fwdPayload = [
            'event' => 'message.received',
            'timestamp' => '2026-12-04T10:30:00.000Z',
            'tenant_id' => 3,
            'data' => [
                'contact' => ['id' => 1, 'name' => 'Pimpinan', 'phone' => '628111222333'],
                'message' => ['id' => 'wamid_fwd_1', 'type' => 'buttons_response', 'button_id' => "lead_fwd_{$letter->id}", 'content' => 'Teruskan'],
            ],
        ];
        $this->postJson('/api/webhooks/waresponder', $fwdPayload)->assertOk()->assertJsonPath('status', 'accepted');
        $this->postJson('/api/webhooks/waresponder', $fwdPayload)->assertOk()->assertJsonPath('status', 'duplicate_ignored');

        $this->assertDatabaseHas('dispositions', ['correspondence_id' => $letter->id, 'to_unit_id' => $progUnit->id]);

        // 3. Webhook: PIC replies "SELESAI #<agenda> Sudah dihadiri"
        $donePayload = [
            'event' => 'message.received',
            'timestamp' => '2026-12-04T11:00:00.000Z',
            'tenant_id' => 3,
            'data' => [
                'contact' => ['id' => 42, 'name' => 'Budi', 'phone' => $progUser->phone],
                'message' => ['id' => 'wamid_done_1', 'type' => 'text', 'content' => "SELESAI #{$letter->agenda_number} Sudah dikonfirmasi hadir"],
            ],
        ];
        $this->postJson('/api/webhooks/waresponder', $donePayload)->assertOk()->assertJsonPath('status', 'accepted');

        $this->assertDatabaseHas('follow_ups', [
            'correspondence_id' => $letter->id,
            'source' => FollowUp::SOURCE_WA_WEBHOOK,
            'action_note' => 'Sudah dikonfirmasi hadir',
            'progress_percent' => 100,
        ]);
        $this->assertDatabaseHas('correspondences', ['id' => $letter->id, 'status' => Correspondence::STATUS_COMPLETED]);

        // 4. External Contact Reply logged to follow-up timeline
        $contact = Contact::first();
        $letter->update(['contact_id' => $contact->id]);
        $extPayload = [
            'event' => 'message.received',
            'timestamp' => '2026-12-04T12:00:00.000Z',
            'tenant_id' => 3,
            'data' => [
                'contact' => ['id' => 77, 'name' => $contact->name, 'phone' => $contact->phone],
                'message' => ['type' => 'text', 'content' => 'Baik, kami konfirmasi hadir jam 09.00'],
            ],
        ];
        $this->postJson('/api/webhooks/waresponder', $extPayload)->assertOk()->assertJsonPath('status', 'accepted');
        $this->assertDatabaseHas('follow_ups', [
            'correspondence_id' => $letter->id,
            'source' => FollowUp::SOURCE_WA_WEBHOOK,
        ]);
    }
}
