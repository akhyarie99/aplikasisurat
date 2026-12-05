<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use ParagonIE_Sodium_Compat;
use Tests\TestCase;

class LicenseVerificationTest extends TestCase
{
    use RefreshDatabase;
    private function b64u(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function signEd25519(array $payload, string $secretKey): string
    {
        $body = $this->b64u(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $sig = ParagonIE_Sodium_Compat::crypto_sign_detached($body, $secretKey);

        return $body . '.' . $this->b64u($sig);
    }

    public function test_signed_license_locks_domain_ip_fingerprint_expiry_and_rejects_tampering(): void
    {
        $this->seed(DatabaseSeeder::class);

        $svc = app(LicenseService::class);
        $keys = $svc->generateKeyPair();

        $tmpLicense = storage_path('app/test_license.key');
        config([
            'license.driver' => 'offline',
            'license.enforced' => true,
            'license.allow_localhost_in_local' => false,
            'license.public_key' => $keys['public'],
            'license.license_file' => $tmpLicense,
            'app.url' => 'https://surat.instansi.go.id',
        ]);

        // 1. Missing license file blocks access (403)
        @unlink($tmpLicense);
        $this->get('https://surat.instansi.go.id/')->assertStatus(403);
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertStatus(403);

        // 2. Issue valid signed license for surat.instansi.go.id + current fingerprint
        $fingerprint = $svc->getServerFingerprint()['fingerprint'];
        $validJson = $svc->issueLicense($keys['private'], [
            'client' => 'Dinas Resmi',
            'allowed_domains' => ['surat.instansi.go.id'],
            'machine_fingerprint' => $fingerprint,
            'expires_at' => now()->addYear()->toDateString(),
        ]);
        file_put_contents($tmpLicense, $validJson);

        // Authorized domain passes
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertOk();

        // Unauthorized domain blocked (403)
        $this->getJson('https://bajakan.domain.com/api/branding')->assertStatus(403);

        // Tampered payload rejected
        $decoded = json_decode($validJson, true);
        $tamperedPayload = rtrim(strtr(base64_encode(json_encode([
            'client' => 'Hacker',
            'allowed_domains' => ['bajakan.domain.com'],
            'expires_at' => '2099-12-31',
        ])), '+/', '-_'), '=');
        file_put_contents($tmpLicense, json_encode([
            'payload' => $tamperedPayload,
            'signature' => $decoded['signature'],
        ]));
        $this->getJson('https://bajakan.domain.com/api/branding')->assertStatus(403);

        // Wrong machine fingerprint rejected
        $wrongMachine = $svc->issueLicense($keys['private'], [
            'client' => 'Dinas Resmi',
            'allowed_domains' => ['surat.instansi.go.id'],
            'machine_fingerprint' => str_repeat('a', 64),
            'expires_at' => now()->addYear()->toDateString(),
        ]);
        file_put_contents($tmpLicense, $wrongMachine);
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertStatus(403);

        // Expired license rejected
        $expired = $svc->issueLicense($keys['private'], [
            'client' => 'Dinas Resmi',
            'allowed_domains' => ['surat.instansi.go.id'],
            'expires_at' => now()->subDay()->toDateString(),
        ]);
        file_put_contents($tmpLicense, $expired);
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertStatus(403);

        // Super Admin can activate valid license via API
        $admin = User::where('email', 'admin@surat.local')->first();
        $this->actingAs($admin)->postJson('https://surat.instansi.go.id/api/license/activate', [
            'license_content' => $validJson,
        ])->assertOk();

        $this->getJson('https://surat.instansi.go.id/api/branding')->assertOk();

        @unlink($tmpLicense);
    }

    public function test_online_license_activates_syncs_enforces_domain_grace_period_and_revocation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $kp = ParagonIE_Sodium_Compat::crypto_sign_keypair();
        $secretKey = ParagonIE_Sodium_Compat::crypto_sign_secretkey($kp);
        $publicKey = ParagonIE_Sodium_Compat::crypto_sign_publickey($kp);

        $statePath = storage_path('app/test_license_online.json');
        @unlink($statePath);

        config([
            'license.driver' => 'online',
            'license.enforced' => true,
            'license.allow_localhost_in_local' => false,
            'license.server_url' => 'https://lisensi.smartedugame.com',
            'license.product' => 'aplikasisurat',
            'license.online_public_key' => base64_encode($publicKey),
            'license.online_state_file' => $statePath,
            'app.url' => 'https://surat.instansi.go.id',
        ]);

        /** @var LicenseService $svc */
        $svc = app(LicenseService::class);
        $machineId = $svc->getMachineId32('surat.instansi.go.id', null);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $machineId);

        Cache::flush();

        // 1. Before activation -> blocked (403)
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertStatus(403);

        $tokenV1 = $this->signEd25519([
            'v' => 1,
            'prod' => 'aplikasisurat',
            'lic' => 'L9A2BC',
            'mid' => $machineId,
            'plan' => 'yearly',
            'cust' => 'Dinas Pendidikan',
            'dev' => 1,
            'pcn' => 'surat.instansi.go.id',
            'feat' => ['correspondence'],
            'iat' => time(),
            'exp' => time() + 86400 * 30,
            'chk' => time() + 86400 * 7,
        ], $secretKey);

        $tokenV2 = $this->signEd25519([
            'v' => 1,
            'prod' => 'aplikasisurat',
            'lic' => 'L9A2BC',
            'mid' => $machineId,
            'plan' => 'yearly',
            'cust' => 'Dinas Pendidikan',
            'dev' => 1,
            'pcn' => 'surat.instansi.go.id',
            'feat' => ['correspondence'],
            'iat' => time(),
            'exp' => time() + 86400 * 60,
            'chk' => time() + 86400 * 7,
        ], $secretKey);

        Http::fake([
            'https://lisensi.smartedugame.com/api/v1/activate' => Http::response(['token' => $tokenV1], 200),
            'https://lisensi.smartedugame.com/api/v1/validate' => Http::sequence()
                ->push(['token' => $tokenV2], 200)
                ->push(['error' => 'revoked'], 403),
            'https://lisensi.smartedugame.com/api/v1/deactivate' => Http::response(['ok' => true], 200),
        ]);

        // 2. Super Admin activates online via License Key
        $admin = User::where('email', 'admin@surat.local')->first();
        $this->actingAs($admin)->postJson('https://surat.instansi.go.id/api/license/activate', [
            'license_key' => 'LR-ABCD-EFGH-JKLM-NPQR',
        ])->assertOk();

        // Authorized domain works
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertOk();

        // Cloning state file to another domain is rejected (different 32-hex machine_id)
        $this->getJson('https://bajakan.domain.com/api/branding')->assertStatus(403);

        // 3. Explicit sync refreshes token from server (sequence #1 -> 200)
        $this->actingAs($admin)->postJson('https://surat.instansi.go.id/api/license/sync')
            ->assertOk()
            ->assertJsonPath('data.payload.client', 'Dinas Pendidikan');

        // 4. Subsequent sync returns revoked (sequence #2 -> 403) and blocks access
        $this->actingAs($admin)->postJson('https://surat.instansi.go.id/api/license/sync')
            ->assertStatus(422);
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertStatus(403);

        // 5. Deactivate releases activation cleanly
        $this->actingAs($admin)->postJson('https://surat.instansi.go.id/api/license/deactivate')
            ->assertOk();
        $this->assertFileDoesNotExist($statePath);

        // 6. Test offline grace fallback when server is temporarily unreachable
        \Illuminate\Support\Facades\Http::clearResolvedInstances();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://lisensi.smartedugame.com/api/v1/activate' => Http::response(['token' => $tokenV1], 200),
            'https://lisensi.smartedugame.com/api/v1/validate' => fn () => throw new ConnectionException('Connection timed out'),
        ]);
        $this->actingAs($admin)->postJson('https://surat.instansi.go.id/api/license/activate', [
            'license_key' => 'LR-ABCD-EFGH-JKLM-NPQR',
        ])->assertOk();
        Cache::flush();

        // Still within chk (7 days grace) -> stays accessible despite ConnectionException
        $this->getJson('https://surat.instansi.go.id/api/branding')->assertOk();

        @unlink($statePath);
    }
}
