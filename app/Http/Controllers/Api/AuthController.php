<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Correspondence;
use App\Models\MagicLink;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with('unit')->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json(['message' => 'Email atau kata sandi tidak valid.'], 422);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Akun Anda sedang dinonaktifkan.'], 403);
        }

        $token = $user->createToken('spa-auth')->plainTextToken;

        AuditService::log('auth.login', $user, null, ['email' => $user->email], $user->id, $request->ip());

        return response()->json([
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user()->load('unit'),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        AuditService::log('auth.logout', $user, null, null, $user->id, $request->ip());

        return response()->json(['message' => 'Berhasil keluar.']);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:8'],
            'avatar' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $updates = [];
        if (array_key_exists('name', $data)) {
            $updates['name'] = $data['name'];
        }
        if (array_key_exists('phone', $data)) {
            $updates['phone'] = $data['phone'];
        }
        if (! empty($data['password'])) {
            $updates['password'] = $data['password'];
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path && Storage::disk('local')->exists($user->avatar_path)) {
                Storage::disk('local')->delete($user->avatar_path);
            }
            $ext = $request->file('avatar')->getClientOriginalExtension() ?: 'jpg';
            $filename = 'avatar-' . $user->id . '-' . Str::random(8) . '.' . $ext;
            $updates['avatar_path'] = $request->file('avatar')->storeAs('avatars', $filename, 'local');
        }

        if ($updates !== []) {
            $user->update($updates);
            AuditService::log('auth.profile_updated', $user, null, ['fields' => array_keys($updates)], $user->id, $request->ip());
        }

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'user' => $user->fresh('unit'),
        ]);
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->avatar_path && Storage::disk('local')->exists($user->avatar_path)) {
            Storage::disk('local')->delete($user->avatar_path);
        }
        $user->update(['avatar_path' => null]);

        return response()->json([
            'message' => 'Foto profil dihapus.',
            'user' => $user->fresh('unit'),
        ]);
    }

    public function serveAvatar(string $filename): StreamedResponse
    {
        $safe = basename($filename);
        $path = 'avatars/' . $safe;
        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path);
    }

    public function magicLogin(Request $request, string $token): JsonResponse
    {
        $hash = hash('sha256', $token);
        $magicLink = MagicLink::with(['user.unit', 'correspondence.contact', 'correspondence.watcherUnits', 'correspondence.dispositions.toUnit', 'correspondence.dispositions.toUser', 'correspondence.approvalSteps.approver'])
            ->where('token_hash', $hash)
            ->first();

        if (! $magicLink || ! $magicLink->isValid()) {
            return response()->json(['message' => 'Magic Link tidak valid atau telah kedaluwarsa.'], 410);
        }

        $user = $magicLink->user;
        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Akun pengguna tidak aktif.'], 403);
        }

        if (! $magicLink->used_at) {
            $magicLink->update(['used_at' => now()]);
        }

        $correspondence = $magicLink->correspondence;
        if ($correspondence && $correspondence->type === Correspondence::TYPE_INCOMING) {
            if ($user->isPimpinan() && $correspondence->leader_read_at === null) {
                $oldStatus = $correspondence->status;
                $updates = ['leader_read_at' => now()];
                if ($correspondence->status === Correspondence::STATUS_SUBMITTED_TO_LEADER) {
                    $updates['status'] = Correspondence::STATUS_READ_BY_LEADER;
                }
                $correspondence->update($updates);
                AuditService::log(
                    'correspondence.read_by_leader',
                    $correspondence,
                    ['status' => $oldStatus],
                    ['status' => $correspondence->status, 'via' => 'magic_link'],
                    $user->id,
                    $request->ip()
                );
            }
        }

        $abilities = ['magic:' . $magicLink->purpose, 'correspondence:' . $magicLink->correspondence_id];
        $scopedToken = $user->createToken('magic-link', $abilities, now()->addHours(4))->plainTextToken;

        AuditService::log('auth.magic_link_used', $magicLink, null, ['correspondence_id' => $magicLink->correspondence_id], $user->id, $request->ip());

        return response()->json([
            'token' => $scopedToken,
            'purpose' => $magicLink->purpose,
            'user' => $user,
            'correspondence' => $correspondence->fresh(['contact', 'targetLeader', 'watcherUnits', 'dispositions.toUnit', 'dispositions.toUser', 'approvalSteps.approver']),
        ]);
    }
}
