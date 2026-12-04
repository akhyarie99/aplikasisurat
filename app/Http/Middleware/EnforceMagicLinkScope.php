<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnforceMagicLinkScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (! ($token instanceof PersonalAccessToken) || $token->name !== 'magic-link') {
            return $next($request);
        }

        $abilities = $token->abilities ?? [];
        $scopedCorrespondenceId = null;
        foreach ($abilities as $ability) {
            if (str_starts_with((string) $ability, 'correspondence:')) {
                $scopedCorrespondenceId = (int) substr((string) $ability, strlen('correspondence:'));
                break;
            }
        }

        if (! $scopedCorrespondenceId) {
            return response()->json(['message' => 'Magic Link token scope tidak valid.'], 403);
        }

        $path = ltrim($request->path(), '/');

        // Minimal read-only context allowed for Magic Link UI
        $allowedStatic = ['api/auth/me', 'api/auth/logout', 'api/units', 'api/users/options', 'api/branding'];
        if (in_array($path, $allowedStatic, true)) {
            return $next($request);
        }

        $allowedPatterns = [
            "api/incoming/{$scopedCorrespondenceId}",
            "api/incoming/{$scopedCorrespondenceId}/signed-url",
            "api/incoming/{$scopedCorrespondenceId}/dispositions",
            "api/outgoing/{$scopedCorrespondenceId}",
            "api/outgoing/{$scopedCorrespondenceId}/signed-url",
            "api/outgoing/{$scopedCorrespondenceId}/approve",
            "api/outgoing/{$scopedCorrespondenceId}/reject",
        ];

        if (in_array($path, $allowedPatterns, true)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Sesi Magic Link hanya berlaku terbatas untuk surat terkait.',
        ], 403);
    }
}
