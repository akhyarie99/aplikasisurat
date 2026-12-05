<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use ParagonIE_Sodium_Compat;

class LicenseService
{
    public function getDriver(): string
    {
        $driver = strtolower((string) config('license.driver', 'offline'));

        return in_array($driver, ['online', 'offline'], true) ? $driver : 'offline';
    }

    public function getServerFingerprint(): array
    {
        $hostname = (string) (gethostname() ?: php_uname('n'));
        $serverIp = (string) (request()?->server('SERVER_ADDR') ?: gethostbyname($hostname));

        $machineRaw = '';
        if (is_readable('/etc/machine-id')) {
            $machineRaw = trim((string) @file_get_contents('/etc/machine-id'));
        } elseif (is_readable('/var/lib/dbus/machine-id')) {
            $machineRaw = trim((string) @file_get_contents('/var/lib/dbus/machine-id'));
        } elseif (PHP_OS_FAMILY === 'Windows') {
            $machineRaw = php_uname('s') . '|' . php_uname('m') . '|' . $hostname . '|' . base_path();
        }

        if ($machineRaw === '') {
            $machineRaw = $hostname . '|' . php_uname();
        }

        return [
            'hostname' => $hostname,
            'server_ip' => $serverIp,
            'fingerprint' => hash('sha256', $hostname . '|' . $machineRaw),
        ];
    }

    /**
     * 32-char lowercase hex identifier expected by lisensi.smartedugame.com (/api/v1/*),
     * deterministically bound to this server fingerprint + active domain.
     */
    public function getMachineId32(?string $requestHost = null, ?string $serverIp = null): string
    {
        $server = $this->getServerFingerprint();
        $host = $this->resolveHost($requestHost);
        if ($host === '') {
            $host = strtolower($server['hostname']);
        }
        $ipPart = (string) ($serverIp ?: $server['server_ip']);

        return substr(hash('sha256', $server['fingerprint'] . '|' . $host . '|' . $ipPart), 0, 32);
    }

    public function getPublicKey(): string
    {
        $inline = (string) config('license.public_key', '');
        if ($inline !== '') {
            return str_replace('\n', "\n", $inline);
        }

        $path = (string) config('license.public_key_path', config_path('license_public.pem'));
        if ($path !== '' && is_readable($path)) {
            return (string) file_get_contents($path);
        }

        return '';
    }

    public function generateKeyPair(): array
    {
        $opts = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        foreach ([
            getenv('OPENSSL_CONF') ?: null,
            'C:/xampp/php/extras/openssl/openssl.cnf',
            'C:/xampp/apache/conf/openssl.cnf',
        ] as $conf) {
            if ($conf && file_exists($conf)) {
                $opts['config'] = $conf;
                break;
            }
        }

        $resource = openssl_pkey_new($opts);
        if (! $resource) {
            throw new \RuntimeException('Gagal membuat keypair OpenSSL: ' . openssl_error_string());
        }

        openssl_pkey_export($resource, $privatePem, null, $opts);
        $details = openssl_pkey_get_details($resource);

        return [
            'private' => $privatePem,
            'public' => $details['key'],
        ];
    }

    public function issueLicense(string $privateKeyPem, array $payload): string
    {
        $normalized = [
            'client' => (string) ($payload['client'] ?? 'Licensed Client'),
            'allowed_domains' => array_values(array_filter(array_map('strtolower', $payload['allowed_domains'] ?? []))),
            'allowed_ips' => array_values(array_filter($payload['allowed_ips'] ?? [])),
            'machine_fingerprint' => (string) ($payload['machine_fingerprint'] ?? ''),
            'issued_at' => $payload['issued_at'] ?? now()->toIso8601String(),
            'expires_at' => (string) ($payload['expires_at'] ?? now()->addYear()->toDateString()),
        ];

        $payloadB64 = $this->base64UrlEncode(json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $privateKey = openssl_pkey_get_private($privateKeyPem);
        if (! $privateKey) {
            throw new \RuntimeException('Private key tidak valid.');
        }

        $signature = '';
        if (! openssl_sign($payloadB64, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Gagal menandatangani lisensi: ' . openssl_error_string());
        }

        return json_encode([
            'payload' => $payloadB64,
            'signature' => $this->base64UrlEncode($signature),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function verify(?string $requestHost = null, ?string $serverIp = null, ?string $rawLicense = null): array
    {
        if ($rawLicense === null && $this->getDriver() === 'online') {
            return $this->verifyOnline($requestHost, $serverIp);
        }

        return $this->verifyOffline($requestHost, $serverIp, $rawLicense);
    }

    public function verifyOffline(?string $requestHost = null, ?string $serverIp = null, ?string $rawLicense = null): array
    {
        $server = $this->getServerFingerprint();
        $host = $this->resolveHost($requestHost);
        $appUrlHost = strtolower((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: ''));
        $activeIp = $serverIp ?: $server['server_ip'];

        if ($this->isLocalBypass($host)) {
            return $this->result(true, 'Local development mode', null, $server);
        }

        $publicKeyPem = $this->getPublicKey();
        if ($publicKeyPem === '') {
            return $this->result(false, 'Public key lisensi tidak ditemukan.', null, $server);
        }

        $licenseContent = $rawLicense;
        if ($licenseContent === null) {
            $licensePath = (string) config('license.license_file');
            if (! is_readable($licensePath)) {
                return $this->result(false, 'File lisensi (license.key) tidak ditemukan di server.', null, $server);
            }
            $licenseContent = (string) file_get_contents($licensePath);
        }

        $decoded = json_decode($licenseContent, true);
        if (! is_array($decoded) || empty($decoded['payload']) || empty($decoded['signature'])) {
            return $this->result(false, 'Format file lisensi tidak valid.', null, $server);
        }

        $publicKey = openssl_pkey_get_public($publicKeyPem);
        if (! $publicKey) {
            return $this->result(false, 'Public key lisensi rusak.', null, $server);
        }

        $sigBytes = $this->base64UrlDecode((string) $decoded['signature']);
        $ok = openssl_verify((string) $decoded['payload'], $sigBytes, $publicKey, OPENSSL_ALGO_SHA256);

        if ($ok !== 1) {
            return $this->result(false, 'Tanda tangan digital lisensi tidak sah (tampered / bukan lisensi resmi).', null, $server);
        }

        $payload = json_decode($this->base64UrlDecode((string) $decoded['payload']), true);
        if (! is_array($payload)) {
            return $this->result(false, 'Payload lisensi tidak dapat dibaca.', null, $server);
        }

        if (! empty($payload['expires_at'])) {
            $expires = Carbon::parse($payload['expires_at'])->endOfDay();
            if (now()->gt($expires)) {
                return $this->result(false, "Masa berlaku lisensi telah habis pada {$payload['expires_at']}.", $payload, $server);
            }
        }

        $allowedDomains = $payload['allowed_domains'] ?? [];
        if ($allowedDomains !== []) {
            if (! $this->hostMatchesAllowed($host, $allowedDomains)) {
                return $this->result(false, "Domain '{$host}' tidak terdaftar pada lisensi ini.", $payload, $server);
            }
            if ($appUrlHost !== '' && ! $this->hostMatchesAllowed($appUrlHost, $allowedDomains)) {
                return $this->result(false, "APP_URL '{$appUrlHost}' tidak terdaftar pada lisensi ini.", $payload, $server);
            }
        }

        $allowedIps = $payload['allowed_ips'] ?? [];
        if ($allowedIps !== [] && ! in_array($activeIp, $allowedIps, true) && ! in_array($server['server_ip'], $allowedIps, true)) {
            return $this->result(false, "IP Server ({$activeIp}) tidak sesuai dengan lisensi.", $payload, $server);
        }

        if (! empty($payload['machine_fingerprint']) && ! hash_equals($payload['machine_fingerprint'], $server['fingerprint'])) {
            return $this->result(false, 'Fingerprint mesin server tidak cocok dengan lisensi (aplikasi terdeteksi dipindahkan ke server lain).', $payload, $server);
        }

        return $this->result(true, 'Lisensi aktif dan valid.', $payload, $server);
    }

    public function verifyOnline(?string $requestHost = null, ?string $serverIp = null, bool $forceSync = false): array
    {
        $server = $this->getServerFingerprint();
        $host = $this->resolveHost($requestHost);
        $machineId = $this->getMachineId32($requestHost, $serverIp);
        $server['machine_id'] = $machineId;

        if (! $forceSync && $this->isLocalBypass($host)) {
            return $this->result(true, 'Local development mode', null, $server);
        }

        $state = $this->readOnlineState();
        if (! $state || empty($state['token'])) {
            return $this->result(false, 'Lisensi online belum diaktivasi untuk domain/server ini.', null, $server);
        }

        $payload = $this->verifyEd25519Token((string) $state['token']);
        if (! $payload) {
            return $this->result(false, 'Token lisensi online tidak valid atau tanda tangan Ed25519 ditolak.', null, $server);
        }

        $bindingError = $this->checkOnlinePayloadBinding($payload, $machineId);
        if ($bindingError !== null) {
            return $this->result(false, $bindingError, $this->formatOnlinePayload($payload, $state), $server);
        }

        $cacheKey = $this->revalidateCacheKey($machineId);
        $rejectedKey = $this->rejectedCacheKey($machineId);

        if (! $forceSync && ($cachedReject = Cache::get($rejectedKey))) {
            return $this->result(false, (string) $cachedReject, $this->formatOnlinePayload($payload, $state), $server);
        }

        $needsSync = $forceSync || ! Cache::has($cacheKey);

        if ($needsSync) {
            $sync = $this->syncTokenWithServer((string) $state['token'], $machineId);
            if ($sync['status'] === 'ok') {
                $newToken = $sync['token'];
                $newPayload = $this->verifyEd25519Token($newToken);
                if (! $newPayload) {
                    return $this->result(false, 'Token pembaruan dari server lisensi gagal diverifikasi.', null, $server);
                }
                $newBindingError = $this->checkOnlinePayloadBinding($newPayload, $machineId);
                if ($newBindingError !== null) {
                    return $this->result(false, $newBindingError, $this->formatOnlinePayload($newPayload, $state), $server);
                }

                $state['token'] = $newToken;
                $state['last_validated_at'] = now()->toIso8601String();
                $state['last_error'] = null;
                $this->writeOnlineState($state);
                Cache::forget($rejectedKey);
                Cache::put($cacheKey, true, now()->addHours((int) config('license.revalidate_hours', 6)));
                $payload = $newPayload;
            } elseif ($sync['status'] === 'rejected') {
                $state['last_error'] = $sync['reason'];
                $this->writeOnlineState($state);
                Cache::forget($cacheKey);
                Cache::put($rejectedKey, $sync['reason'], now()->addMinutes(5));

                return $this->result(false, $sync['reason'], $this->formatOnlinePayload($payload, $state), $server);
            } else {
                // Network/5xx unreachable: allow temporary fallback within server's offline grace (chk)
                $graceDeadline = isset($payload['chk']) ? (int) $payload['chk'] : 0;
                if ($graceDeadline > 0 && time() <= $graceDeadline) {
                    Cache::put($cacheKey, true, now()->addMinutes(15));

                    return $this->result(
                        true,
                        'Lisensi aktif (mode grace period offline; server lisensi sedang tidak terjangkau).',
                        $this->formatOnlinePayload($payload, $state),
                        $server
                    );
                }

                return $this->result(
                    false,
                    $sync['reason'] ?: 'Gagal menghubungi server lisensi dan batas grace period offline sudah habis.',
                    $this->formatOnlinePayload($payload, $state),
                    $server
                );
            }
        }

        if (! empty($payload['exp']) && time() > (int) $payload['exp']) {
            return $this->result(
                false,
                'Masa berlaku lisensi telah habis pada ' . Carbon::createFromTimestamp((int) $payload['exp'])->toDateString() . '.',
                $this->formatOnlinePayload($payload, $state),
                $server
            );
        }

        return $this->result(
            true,
            'Lisensi online aktif dan terverifikasi.',
            $this->formatOnlinePayload($payload, $state),
            $server
        );
    }

    public function activateOnline(string $licenseKey, ?string $requestHost = null, ?string $serverIp = null): array
    {
        $licenseKey = strtoupper(trim($licenseKey));
        $server = $this->getServerFingerprint();
        $host = $this->resolveHost($requestHost);
        if ($host === '') {
            $host = $server['hostname'];
        }
        $machineId = $this->getMachineId32($host, $serverIp);
        $server['machine_id'] = $machineId;

        $endpoint = $this->serverUrl('/api/v1/activate');
        try {
            $response = Http::timeout((int) config('license.http_timeout', 6))
                ->acceptJson()
                ->post($endpoint, [
                    'product' => (string) config('license.product', 'aplikasisurat'),
                    'machine_id' => $machineId,
                    'license_key' => $licenseKey,
                    'machine_name' => substr($host, 0, 60),
                    'os' => PHP_OS_FAMILY . ' / PHP ' . PHP_VERSION,
                    'app_version' => (string) config('app.version', '1.0.0'),
                ]);
        } catch (ConnectionException $e) {
            return $this->result(false, 'Tidak dapat terhubung ke server lisensi (' . $this->serverUrl() . ').', null, $server);
        }

        if (! $response->successful()) {
            return $this->result(false, $this->extractApiError($response->json(), $response->status()), null, $server);
        }

        $token = (string) ($response->json('token') ?? '');
        if ($token === '') {
            return $this->result(false, 'Server lisensi tidak mengembalikan token aktivasi.', null, $server);
        }

        $payload = $this->verifyEd25519Token($token);
        if (! $payload) {
            return $this->result(false, 'Token dari server lisensi gagal lolos verifikasi Ed25519.', null, $server);
        }

        $bindingError = $this->checkOnlinePayloadBinding($payload, $machineId);
        if ($bindingError !== null) {
            return $this->result(false, $bindingError, $this->formatOnlinePayload($payload, []), $server);
        }

        $cleaned = preg_replace('/[^A-Z0-9]/', '', $licenseKey) ?: $licenseKey;
        $state = [
            'server_url' => $this->serverUrl(),
            'product' => (string) config('license.product', 'aplikasisurat'),
            'machine_id' => $machineId,
            'host' => $host,
            'key_last4' => substr($cleaned, -4),
            'token' => $token,
            'activated_at' => now()->toIso8601String(),
            'last_validated_at' => now()->toIso8601String(),
            'last_error' => null,
        ];
        $this->writeOnlineState($state);
        Cache::forget($this->rejectedCacheKey($machineId));
        Cache::put($this->revalidateCacheKey($machineId), true, now()->addHours((int) config('license.revalidate_hours', 6)));

        return $this->result(
            true,
            'Lisensi berhasil diaktivasi dengan server lisensi pusat.',
            $this->formatOnlinePayload($payload, $state),
            $server
        );
    }

    public function deactivateOnline(?string $requestHost = null, ?string $serverIp = null): array
    {
        $server = $this->getServerFingerprint();
        $machineId = $this->getMachineId32($requestHost, $serverIp);
        $server['machine_id'] = $machineId;

        $state = $this->readOnlineState();
        if (! $state || empty($state['token'])) {
            return $this->result(false, 'Tidak ada aktivasi lisensi online yang tersimpan.', null, $server);
        }

        try {
            $response = Http::timeout((int) config('license.http_timeout', 6))
                ->acceptJson()
                ->post($this->serverUrl('/api/v1/deactivate'), [
                    'product' => (string) config('license.product', 'aplikasisurat'),
                    'machine_id' => $state['machine_id'] ?? $machineId,
                    'token' => $state['token'],
                ]);
        } catch (ConnectionException $e) {
            return $this->result(false, 'Gagal menghubungi server lisensi untuk melepas aktivasi.', null, $server);
        }

        // Clear local state on success or when server reports key/activation no longer valid
        if ($response->successful() || in_array($response->status(), [401, 404], true)) {
            $statePath = (string) config('license.online_state_file');
            if ($statePath !== '' && file_exists($statePath)) {
                @unlink($statePath);
            }
            Cache::forget($this->revalidateCacheKey($machineId));
            Cache::forget($this->rejectedCacheKey($machineId));

            return $this->result(true, 'Aktivasi lisensi berhasil dilepas dari domain/server ini.', null, $server);
        }

        return $this->result(false, $this->extractApiError($response->json(), $response->status()), null, $server);
    }

    public function verifyEd25519Token(string $token): ?array
    {
        $parts = explode('.', trim($token), 2);
        if (count($parts) !== 2) {
            return null;
        }

        $publicB64 = trim((string) config('license.online_public_key', ''));
        if ($publicB64 !== '') {
            $publicKey = base64_decode($publicB64, true);
            $signature = $this->base64UrlDecode($parts[1]);

            if ($publicKey === false || strlen($publicKey) !== ParagonIE_Sodium_Compat::CRYPTO_SIGN_PUBLICKEYBYTES) {
                return null;
            }
            if ($signature === '' || strlen($signature) !== ParagonIE_Sodium_Compat::CRYPTO_SIGN_BYTES) {
                return null;
            }

            if (! ParagonIE_Sodium_Compat::crypto_sign_verify_detached($signature, $parts[0], $publicKey)) {
                return null;
            }
        }

        $payload = json_decode($this->base64UrlDecode($parts[0]), true);

        return is_array($payload) ? $payload : null;
    }

    protected function syncTokenWithServer(string $token, string $machineId): array
    {
        try {
            $response = Http::timeout((int) config('license.http_timeout', 6))
                ->acceptJson()
                ->post($this->serverUrl('/api/v1/validate'), [
                    'product' => (string) config('license.product', 'aplikasisurat'),
                    'machine_id' => $machineId,
                    'token' => $token,
                ]);
        } catch (ConnectionException $e) {
            return ['status' => 'unreachable', 'reason' => 'Koneksi ke server lisensi gagal.'];
        }

        if ($response->successful()) {
            $newToken = (string) ($response->json('token') ?? '');
            if ($newToken !== '') {
                return ['status' => 'ok', 'token' => $newToken];
            }

            return ['status' => 'unreachable', 'reason' => 'Respons server lisensi tidak berisi token.'];
        }

        if ($response->status() >= 400 && $response->status() < 500) {
            return [
                'status' => 'rejected',
                'reason' => $this->extractApiError($response->json(), $response->status()),
            ];
        }

        return ['status' => 'unreachable', 'reason' => 'Server lisensi sedang bermasalah (' . $response->status() . ').'];
    }

    protected function checkOnlinePayloadBinding(array $payload, string $expectedMachineId): ?string
    {
        $expectedProduct = (string) config('license.product', 'aplikasisurat');
        if (($payload['prod'] ?? '') !== $expectedProduct) {
            return "Produk token ('" . ($payload['prod'] ?? '-') . "') tidak cocok dengan aplikasi ini ({$expectedProduct}).";
        }

        if (! hash_equals($expectedMachineId, (string) ($payload['mid'] ?? ''))) {
            return 'Aktivasi tidak cocok dengan domain atau server ini (machine_id berbeda).';
        }

        return null;
    }

    protected function formatOnlinePayload(array $payload, array $state): array
    {
        $exp = isset($payload['exp']) && $payload['exp']
            ? Carbon::createFromTimestamp((int) $payload['exp'])->toDateString()
            : 'Lifetime';
        $chk = isset($payload['chk']) && $payload['chk']
            ? Carbon::createFromTimestamp((int) $payload['chk'])->toDateTimeString()
            : null;

        return [
            'client' => (string) ($payload['cust'] ?? 'Licensed Client'),
            'public_id' => (string) ($payload['lic'] ?? ''),
            'plan' => (string) ($payload['plan'] ?? ''),
            'product' => (string) ($payload['prod'] ?? ''),
            'expires_at' => $exp,
            'grace_until' => $chk,
            'max_devices' => $payload['dev'] ?? 1,
            'allowed_domains' => ! empty($payload['pcn']) ? [(string) $payload['pcn']] : [],
            'key_last4' => $state['key_last4'] ?? null,
            'last_validated_at' => $state['last_validated_at'] ?? null,
        ];
    }

    protected function extractApiError(?array $json, int $status): string
    {
        $code = $json['error'] ?? null;
        $message = $json['message'] ?? null;
        if (is_string($message) && trim($message) !== '') {
            return $message;
        }

        return match ($code) {
            'invalid_key' => 'Kunci lisensi tidak ditemukan.',
            'revoked' => 'Lisensi telah dicabut oleh penyedia.',
            'expired' => 'Masa berlaku lisensi telah habis.',
            'activation_limit' => 'Batas domain/server untuk kunci lisensi ini sudah penuh.',
            'wrong_machine' => 'Aktivasi tidak terdaftar untuk domain/server ini.',
            'wrong_product' => 'Kunci lisensi ini bukan untuk produk aplikasi ini.',
            'trial_used' => 'Kuota trial untuk server ini sudah pernah digunakan.',
            default => "Server lisensi menolak permintaan (HTTP {$status}).",
        };
    }

    protected function serverUrl(string $path = ''): string
    {
        $base = rtrim((string) config('license.server_url', 'https://lisensi.smartedugame.com'), '/');

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }

    protected function readOnlineState(): ?array
    {
        $path = (string) config('license.online_state_file');
        if ($path === '' || ! is_readable($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    protected function writeOnlineState(array $state): void
    {
        $path = (string) config('license.online_state_file');
        if ($path === '') {
            return;
        }
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    protected function revalidateCacheKey(string $machineId): string
    {
        return 'license_online_synced:' . $machineId;
    }

    protected function rejectedCacheKey(string $machineId): string
    {
        return 'license_online_rejected:' . $machineId;
    }

    protected function resolveHost(?string $requestHost = null): string
    {
        return strtolower((string) ($requestHost ?: parse_url((string) config('app.url'), PHP_URL_HOST) ?: ''));
    }

    protected function isLocalBypass(string $host): bool
    {
        return config('license.allow_localhost_in_local')
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            && app()->environment('local', 'testing');
    }

    protected function result(bool $valid, string $reason, ?array $payload, array $server): array
    {
        return [
            'valid' => $valid,
            'reason' => $reason,
            'payload' => $payload,
            'server' => $server,
        ];
    }

    protected function hostMatchesAllowed(string $host, array $allowedDomains): bool
    {
        if ($host === '') {
            return false;
        }

        foreach ($allowedDomains as $pattern) {
            $pattern = strtolower(trim((string) $pattern));
            if ($pattern === $host) {
                return true;
            }
            if (str_starts_with($pattern, '*.')) {
                $suffix = substr($pattern, 1); // .domain.com
                if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected function base64UrlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode(strtr($data, '-_', '+/'));
    }
}
