<?php

namespace Tests\Feature;

use App\Models\Correspondence;
use App\Models\MagicLink;
use App\Models\User;
use App\Services\MagicLinkService;
use App\Services\OutgoingPdfService;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_magic_link_token_is_strictly_scoped_to_target_correspondence(): void
    {
        $this->seed(DemoDataSeeder::class);

        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $letters = Correspondence::where('type', Correspondence::TYPE_INCOMING)
            ->where('status', '!=', Correspondence::STATUS_DRAFT)
            ->take(2)
            ->get();

        $targetLetter = $letters[0];
        $otherLetter = $letters[1];

        $magicUrl = app(MagicLinkService::class)->createFor($pimpinan, $targetLetter, MagicLink::PURPOSE_DISPOSITION);
        $token = basename($magicUrl);

        $loginRes = $this->getJson("/api/magic/{$token}")->assertOk();
        $scopedBearer = $loginRes->json('token');

        // Allowed on target letter
        $this->withToken($scopedBearer)->getJson("/api/incoming/{$targetLetter->id}")->assertOk();

        // Blocked on other letter, audit logs, and admin settings
        $this->withToken($scopedBearer)->getJson("/api/incoming/{$otherLetter->id}")->assertStatus(403);
        $this->withToken($scopedBearer)->getJson('/api/audit-logs')->assertStatus(403);
        $this->withToken($scopedBearer)->getJson('/api/analytics/dashboard')->assertStatus(403);
    }

    public function test_analytics_reports_and_outgoing_idor_are_enforced(): void
    {
        $this->seed(DemoDataSeeder::class);

        $unitUser = User::where('email', 'program@surat.local')->first();
        $keuUser = User::where('email', 'keuangan@surat.local')->first();
        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();

        // Unit user blocked from executive dashboard & reports export
        $this->actingAs($unitUser)->getJson('/api/analytics/dashboard')->assertStatus(403);
        $this->actingAs($unitUser)->getJson('/api/reports/agenda/export?report_type=audit')->assertStatus(403);

        // TU blocked from confidential audit report, Pimpinan allowed
        $this->actingAs($tu)->getJson('/api/reports/agenda/export?report_type=audit')->assertStatus(403);
        $this->actingAs($pimpinan)->getJson('/api/reports/agenda/export?report_type=audit')->assertOk();

        // IDOR check: keuUser cannot submit/upload on program@surat.local's outgoing draft
        $progDraft = Correspondence::where('type', Correspondence::TYPE_OUTGOING)
            ->where('created_by', $unitUser->id)
            ->first();

        $this->actingAs($keuUser)->postJson("/api/outgoing/{$progDraft->id}/submit")->assertStatus(403);
        $this->actingAs($keuUser)->post('/api/outgoing/' . $progDraft->id . '/upload-file', [
            'file' => UploadedFile::fake()->create('hack.pdf', 50, 'application/pdf'),
        ])->assertStatus(403);
    }

    public function test_webhook_hmac_signature_svg_rejection_xss_sanitizer_and_security_headers(): void
    {
        $this->seed(DemoDataSeeder::class);
        config(['correspondence.wa_crm.webhook_secret' => 'super_secret_123']);

        $payload = json_encode([
            'event' => 'message.received',
            'timestamp' => '2026-12-04T20:00:00Z',
            'tenant_id' => 3,
            'data' => ['contact' => ['phone' => '628123456789'], 'message' => ['content' => 'ping']],
        ]);

        // Missing/wrong signature -> 403
        $this->call('POST', '/api/webhooks/waresponder', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(403);

        // Valid X-Waresponder-Signature -> 200
        $sig = 'sha256=' . hash_hmac('sha256', $payload, 'super_secret_123');
        $this->call('POST', '/api/webhooks/waresponder', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WARESPONDER_SIGNATURE' => $sig,
        ], $payload)->assertOk();

        // SVG logo upload rejected (prevents stored SVG XSS)
        $admin = User::where('email', 'admin@surat.local')->first();
        $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg onload="alert(1)"></svg>');
        $this->actingAs($admin)->postJson('/api/settings/branding', [
            'org_name' => 'Test',
            'logo' => $svg,
        ])->assertStatus(422);

        // HTML sanitizer strips active scripts & handlers
        $dirty = '<p onclick="alert(1)">Halo</p><script>alert(2)</script><a href="javascript:alert(3)">Klik</a>';
        $clean = app(OutgoingPdfService::class)->sanitizeHtml($dirty);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);

        // Security headers present
        $res = $this->getJson('/api/branding');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_nested_disposition_idor_and_confidential_outgoing_unit_isolation(): void
    {
        $this->seed(DemoDataSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $progUser = User::where('email', 'program@surat.local')->first();
        $keuUser = User::where('email', 'keuangan@surat.local')->first();

        $progColleague = User::create([
            'name' => 'Rekan Program',
            'email' => 'program2@surat.local',
            'password' => bcrypt('password'),
            'role' => User::ROLE_UNIT_USER,
            'unit_id' => $progUser->unit_id,
            'is_active' => true,
        ]);

        // 1. Nested disposition IDOR blocked: keuUser cannot spoof progUser's parent_disposition_id
        $inRes = $this->actingAs($tu)->postJson('/api/incoming', [
            'subject' => 'Surat Rahasia Uji IDOR Disposisi',
            'priority' => 'rahasia',
            'target_leader_id' => $pimpinan->id,
        ])->assertCreated();
        $inId = $inRes->json('data.id');
        $this->actingAs($tu)->postJson("/api/incoming/{$inId}/submit")->assertOk();

        $disp = $this->actingAs($pimpinan)->postJson("/api/incoming/{$inId}/dispositions", [
            'targets' => [['to_unit_id' => $progUser->unit_id]],
            'instruction_type' => 'Tindak Lanjuti',
        ])->assertCreated();
        $progDispId = $disp->json('data.0.id');

        $this->actingAs($keuUser)->postJson("/api/incoming/{$inId}/dispositions", [
            'targets' => [['to_user_id' => $keuUser->id]],
            'instruction_type' => 'Tindak Lanjuti',
            'parent_disposition_id' => $progDispId,
        ])->assertStatus(403);

        // 2. Confidential outgoing letter created by progUser cannot be read directly by unit colleague
        $outRes = $this->actingAs($progUser)->postJson('/api/outgoing', [
            'subject' => 'Surat Keluar Rahasia Unit',
            'priority' => 'rahasia',
        ])->assertCreated();
        $outId = $outRes->json('data.id');

        $this->actingAs($progUser)->getJson("/api/outgoing/{$outId}")->assertOk();
        $this->actingAs($progColleague)->getJson("/api/outgoing/{$outId}")->assertStatus(403);
    }
}
