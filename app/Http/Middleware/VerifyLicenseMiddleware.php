<?php

namespace App\Http\Middleware;

use App\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyLicenseMiddleware
{
    public function __construct(protected LicenseService $licenseService) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('license.enforced', false)) {
            return $next($request);
        }

        // Allow health check & Super Admin license activation endpoints
        $path = ltrim($request->path(), '/');
        if (in_array($path, ['up', 'api/auth/login', 'api/auth/me', 'api/license/status', 'api/license/activate', 'api/license/sync', 'api/license/deactivate'], true)) {
            return $next($request);
        }

        $result = $this->licenseService->verify($request->getHost(), $request->server('SERVER_ADDR'));

        if ($result['valid']) {
            return $next($request);
        }

        if ($request->expectsJson() || str_starts_with($path, 'api/')) {
            return response()->json([
                'message' => 'Lisensi aplikasi tidak valid atau tidak terdaftar untuk domain/server ini.',
                'reason' => $result['reason'],
                'server_fingerprint' => $result['server']['fingerprint'],
                'host' => $request->getHost(),
            ], 403);
        }

        return response()->view('errors.license_invalid', [
            'reason' => $result['reason'],
            'host' => $request->getHost(),
            'server' => $result['server'],
        ], 403);
    }
}
