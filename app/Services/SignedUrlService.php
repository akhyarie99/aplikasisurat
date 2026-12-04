<?php

namespace App\Services;

use App\Models\Correspondence;
use Illuminate\Support\Facades\URL;

class SignedUrlService
{
    public function forCorrespondence(Correspondence $correspondence, ?int $ttlMinutes = null): string
    {
        $minutes = $ttlMinutes ?? (int) config('correspondence.signed_url_ttl_minutes', 15);

        return URL::temporarySignedRoute(
            'files.signed',
            now()->addMinutes($minutes),
            ['correspondence' => $correspondence->id]
        );
    }

    public function forPath(string $path, ?int $ttlMinutes = null): string
    {
        $minutes = $ttlMinutes ?? (int) config('correspondence.signed_url_ttl_minutes', 15);

        return URL::temporarySignedRoute(
            'files.signed-attachment',
            now()->addMinutes($minutes),
            ['path' => base64_encode($path)]
        );
    }
}
