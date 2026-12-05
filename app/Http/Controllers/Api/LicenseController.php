<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LicenseController extends Controller
{
    public function __construct(protected LicenseService $licenseService) {}

    public function status(Request $request): JsonResponse
    {
        $host = $request->getHost();
        $ip = $request->server('SERVER_ADDR');
        $result = $this->licenseService->verify($host, $ip);
        $server = $result['server'];
        $server['machine_id'] = $server['machine_id'] ?? $this->licenseService->getMachineId32($host, $ip);

        return response()->json([
            'data' => [
                'driver' => $this->licenseService->getDriver(),
                'server_url' => config('license.server_url'),
                'product' => config('license.product'),
                'enforced' => (bool) config('license.enforced'),
                'valid' => $result['valid'],
                'reason' => $result['reason'],
                'payload' => $result['payload'],
                'server' => $server,
                'current_host' => $host,
            ],
        ]);
    }

    public function activate(Request $request): JsonResponse
    {
        $request->validate([
            'license_key' => ['nullable', 'string', 'max:80'],
            'license_content' => ['nullable', 'string'],
            'license_file' => ['nullable', 'file', 'max:100'],
        ]);

        $host = $request->getHost();
        $ip = $request->server('SERVER_ADDR');

        // Online license key activation (lisensi.smartedugame.com)
        if ($licenseKey = trim((string) $request->input('license_key', ''))) {
            $check = $this->licenseService->activateOnline($licenseKey, $host, $ip);
            if (! $check['valid']) {
                return response()->json([
                    'message' => 'Aktivasi lisensi online ditolak: ' . $check['reason'],
                    'data' => $check,
                ], 422);
            }

            return response()->json([
                'message' => 'Lisensi online berhasil diaktivasi untuk domain & server ini.',
                'data' => $check,
            ]);
        }

        // Offline license.key activation (RSA-2048)
        $raw = $request->input('license_content');
        if ($request->hasFile('license_file')) {
            $raw = (string) file_get_contents($request->file('license_file')->getRealPath());
        }

        if (! $raw) {
            return response()->json(['message' => 'Masukkan License Key atau isi file license.key.'], 422);
        }

        $check = $this->licenseService->verifyOffline($host, $ip, $raw);
        if (! $check['valid']) {
            return response()->json([
                'message' => 'Lisensi ditolak: ' . $check['reason'],
            ], 422);
        }

        $targetPath = (string) config('license.license_file');
        if (! is_dir(dirname($targetPath))) {
            mkdir(dirname($targetPath), 0755, true);
        }
        file_put_contents($targetPath, $raw);

        return response()->json([
            'message' => 'Lisensi berhasil diaktifkan untuk domain & server ini.',
            'data' => $check,
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        if ($this->licenseService->getDriver() !== 'online') {
            return response()->json(['message' => 'Sinkronisasi server hanya tersedia pada mode lisensi online.'], 422);
        }

        $check = $this->licenseService->verifyOnline($request->getHost(), $request->server('SERVER_ADDR'), true);
        if (! $check['valid']) {
            return response()->json([
                'message' => 'Sinkronisasi lisensi ditolak: ' . $check['reason'],
                'data' => $check,
            ], 422);
        }

        return response()->json([
            'message' => 'Lisensi berhasil disinkronkan dengan server pusat.',
            'data' => $check,
        ]);
    }

    public function deactivate(Request $request): JsonResponse
    {
        if ($this->licenseService->getDriver() !== 'online') {
            return response()->json(['message' => 'Deaktivasi online hanya tersedia pada mode lisensi online.'], 422);
        }

        $result = $this->licenseService->deactivateOnline($request->getHost(), $request->server('SERVER_ADDR'));
        if (! $result['valid']) {
            return response()->json([
                'message' => 'Gagal melepas aktivasi: ' . $result['reason'],
                'data' => $result,
            ], 422);
        }

        return response()->json([
            'message' => $result['reason'],
            'data' => $result,
        ]);
    }
}
