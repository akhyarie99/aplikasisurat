<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandingMobileSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_branding_logo_upload_reset_and_mobile_summary(): void
    {
        Storage::fake('local');
        $this->seed(DemoDataSeeder::class);

        $admin = User::where('email', 'admin@surat.local')->first();
        $tu = User::where('email', 'tu@surat.local')->first();

        // Public branding endpoint
        $this->getJson('/api/branding')
            ->assertOk()
            ->assertJsonStructure(['data' => ['org_name', 'org_tagline', 'logo_url', 'show_demo_login', 'login_footer_text']]);

        // Non-admin cannot update branding
        $this->actingAs($tu)->post('/api/settings/branding', [
            'org_name' => 'Unauthorized',
        ])->assertStatus(403);

        // Super Admin uploads logo + updates name/tagline + hides demo login for production
        $logo = UploadedFile::fake()->image('instansi-logo.png', 200, 200);
        $res = $this->actingAs($admin)->post('/api/settings/branding', [
            'org_name' => 'Sekretariat Daerah',
            'org_tagline' => 'Digital & Terpercaya',
            'show_demo_login' => 0,
            'login_footer_text' => 'Powered By : Al Azhar Cilacap',
            'logo' => $logo,
        ]);

        $res->assertOk()
            ->assertJsonPath('data.org_name', 'Sekretariat Daerah')
            ->assertJsonPath('data.org_tagline', 'Digital & Terpercaya')
            ->assertJsonPath('data.show_demo_login', false)
            ->assertJsonPath('data.login_footer_text', 'Powered By : Al Azhar Cilacap');

        // Clearing login_footer_text persists empty string instead of reverting to default
        $this->actingAs($admin)->post('/api/settings/branding', [
            'org_name' => 'Sekretariat Daerah',
            'org_tagline' => 'Digital & Terpercaya',
            'login_footer_text' => '',
        ])->assertOk()->assertJsonPath('data.login_footer_text', '');

        $logoUrl = $res->json('data.logo_url');
        $this->assertNotNull($logoUrl);

        $logoPath = parse_url($logoUrl, PHP_URL_PATH);
        $this->get($logoPath)->assertOk();

        // Reset logo
        $this->actingAs($admin)->deleteJson('/api/settings/branding/logo')
            ->assertOk()
            ->assertJsonPath('data.logo_url', null);

        // Mobile summary endpoint
        $this->actingAs($tu)->getJson('/api/mobile/summary')
            ->assertOk()
            ->assertJsonStructure([
                'counts' => ['incoming', 'outgoing', 'archive', 'unread_incoming', 'pending_dispositions', 'unread_notifications'],
                'notifications',
            ]);

        // Self-service profile photo upload & role escalation protection
        $avatar = UploadedFile::fake()->image('me.jpg', 150, 150);
        $profileRes = $this->actingAs($tu)->post('/api/auth/profile', [
            'name' => 'Siti Aminah Edited',
            'phone' => '081100009999',
            'role' => 'super_admin', // should be ignored!
            'avatar' => $avatar,
        ]);

        $profileRes->assertOk()
            ->assertJsonPath('user.name', 'Siti Aminah Edited')
            ->assertJsonPath('user.role', 'tu');

        $avatarUrl = $profileRes->json('user.avatar_url');
        $this->assertNotNull($avatarUrl);
        $this->get(parse_url($avatarUrl, PHP_URL_PATH))->assertOk();

        $this->actingAs($tu)->deleteJson('/api/auth/profile/avatar')
            ->assertOk()
            ->assertJsonPath('user.avatar_url', null);
    }
}
