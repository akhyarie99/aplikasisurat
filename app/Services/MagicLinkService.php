<?php

namespace App\Services;

use App\Models\Correspondence;
use App\Models\MagicLink;
use App\Models\User;
use Illuminate\Support\Str;

class MagicLinkService
{
    public function createFor(User $user, Correspondence $correspondence, string $purpose = MagicLink::PURPOSE_DISPOSITION): string
    {
        $plainToken = Str::random(48);
        $ttlHours = (int) config('correspondence.magic_link_ttl_hours', 24);

        MagicLink::create([
            'token_hash' => hash('sha256', $plainToken),
            'user_id' => $user->id,
            'correspondence_id' => $correspondence->id,
            'purpose' => $purpose,
            'expires_at' => now()->addHours($ttlHours),
        ]);

        $pathPrefix = $purpose === MagicLink::PURPOSE_APPROVAL ? 'appr' : 'disp';

        return rtrim((string) config('app.url'), '/') . "/m/{$pathPrefix}/{$plainToken}";
    }
}
