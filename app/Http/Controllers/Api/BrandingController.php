<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandingController extends Controller
{
    public function show(): JsonResponse
    {
        $logoFilename = SystemSetting::getValue('org_logo_filename');
        $logoUrl = $logoFilename ? url('/branding/logo/' . $logoFilename) : null;

        $rawShowDemo = SystemSetting::getValue('show_demo_login', null);
        $showDemoLogin = $rawShowDemo === null
            ? ! app()->environment('production')
            : filter_var($rawShowDemo, FILTER_VALIDATE_BOOL);

        $rawFooter = SystemSetting::getValue('login_footer_text', null);
        $loginFooterText = $rawFooter === null
            ? 'Powered By : Al Akhyarie (082323026919)'
            : (string) $rawFooter;

        return response()->json([
            'data' => [
                'org_name' => (string) SystemSetting::getValue('org_name', 'E-Correspondence'),
                'org_tagline' => (string) SystemSetting::getValue('org_tagline', 'Mudah, Cepat dan Terpercaya'),
                'logo_url' => $logoUrl,
                'show_demo_login' => $showDemoLogin,
                'login_footer_text' => $loginFooterText,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'org_name' => ['required', 'string', 'max:100'],
            'org_tagline' => ['nullable', 'string', 'max:140'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'show_demo_login' => ['nullable', 'boolean'],
            'login_footer_text' => ['nullable', 'string', 'max:160'],
        ]);

        SystemSetting::setValue('org_name', $data['org_name'], 'branding');
        SystemSetting::setValue('org_tagline', $data['org_tagline'] ?? 'Mudah, Cepat dan Terpercaya', 'branding');

        if ($request->has('show_demo_login')) {
            $enabled = filter_var($request->input('show_demo_login'), FILTER_VALIDATE_BOOL);
            SystemSetting::setValue('show_demo_login', $enabled ? '1' : '0', 'branding');
        }

        if ($request->exists('login_footer_text')) {
            SystemSetting::setValue('login_footer_text', trim((string) ($data['login_footer_text'] ?? '')), 'branding');
        }

        if ($request->hasFile('logo')) {
            $oldFile = SystemSetting::getValue('org_logo_filename');
            if ($oldFile && Storage::disk('local')->exists('branding/' . $oldFile)) {
                Storage::disk('local')->delete('branding/' . $oldFile);
            }

            $ext = $request->file('logo')->getClientOriginalExtension() ?: 'png';
            $filename = 'logo-' . Str::random(10) . '.' . $ext;
            $request->file('logo')->storeAs('branding', $filename, 'local');
            SystemSetting::setValue('org_logo_filename', $filename, 'branding');
        }

        $setting = SystemSetting::where('key', 'org_name')->first();
        if ($setting) {
            AuditService::log('branding.updated', $setting, null, ['org_name' => $data['org_name']]);
        }

        return $this->show();
    }

    public function destroyLogo(): JsonResponse
    {
        $oldFile = SystemSetting::getValue('org_logo_filename');
        if ($oldFile && Storage::disk('local')->exists('branding/' . $oldFile)) {
            Storage::disk('local')->delete('branding/' . $oldFile);
        }

        SystemSetting::setValue('org_logo_filename', '', 'branding');

        return $this->show();
    }

    public function serveLogo(string $filename): StreamedResponse
    {
        $safe = basename($filename);
        $path = 'branding/' . $safe;
        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path);
    }

    public function mobileSummary(Request $request): JsonResponse
    {
        $user = $request->user();

        $incomingQuery = Correspondence::where('type', Correspondence::TYPE_INCOMING);
        if ($user->isUnitUser()) {
            $incomingQuery->where('status', '!=', Correspondence::STATUS_DRAFT)
                ->where(function ($q) use ($user) {
                    $q->where('priority', '!=', Correspondence::PRIORITY_RAHASIA)
                        ->where(function ($w) use ($user) {
                            if ($user->unit_id) {
                                $w->whereHas('watchers', fn ($q2) => $q2->where('unit_id', $user->unit_id))
                                    ->orWhereHas('dispositions', fn ($q2) => $q2->where('to_unit_id', $user->unit_id));
                            }
                            $w->orWhereHas('dispositions', fn ($q2) => $q2->where('to_user_id', $user->id));
                        });
                });
        }

        $unreadCount = Correspondence::where('type', Correspondence::TYPE_INCOMING)
            ->where('status', Correspondence::STATUS_SUBMITTED_TO_LEADER)
            ->count();

        $pendingDispositions = Disposition::where('status', Disposition::STATUS_PENDING)
            ->when($user->isUnitUser(), function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('to_user_id', $user->id);
                    if ($user->unit_id) {
                        $sub->orWhere('to_unit_id', $user->unit_id);
                    }
                });
            })
            ->count();

        $incomingCount = (clone $incomingQuery)->count();
        $outgoingCount = Correspondence::where('type', Correspondence::TYPE_OUTGOING)->count();
        $archiveCount = Correspondence::where('status', Correspondence::STATUS_ARCHIVED)->count();

        // Build unified notifications feed for mobile notifications tab
        $recentLetters = Correspondence::orderByDesc('id')->limit(6)->get()->map(fn ($c) => [
            'id' => 'letter-' . $c->id,
            'category' => 'surat',
            'title' => $c->type === 'incoming' ? 'Surat Masuk: ' . ($c->agenda_number ?: 'Draf') : 'Surat Keluar: ' . ($c->letter_number ?: 'Draf'),
            'body' => $c->subject,
            'time' => $c->created_at?->toIso8601String(),
            'unread' => in_array($c->status, [Correspondence::STATUS_SUBMITTED_TO_LEADER, Correspondence::STATUS_SIGN_PIMPINAN], true),
            'to' => $c->type === 'incoming' ? '/incoming' : '/outgoing',
        ]);

        $recentLogs = NotificationLog::orderByDesc('id')->limit(5)->get()->map(fn ($n) => [
            'id' => 'notif-' . $n->id,
            'category' => 'sistem',
            'title' => strtoupper($n->channel) . ' · ' . $n->event_type,
            'body' => 'Tujuan: ' . $n->recipient . ' (' . $n->status . ')',
            'time' => $n->created_at?->toIso8601String(),
            'unread' => $n->status === NotificationLog::STATUS_FAILED,
            'to' => $user->isSuperAdmin() ? '/admin' : '/dispositions',
        ]);

        $recentDispositions = Disposition::with('correspondence:id,agenda_number,subject')
            ->orderByDesc('id')
            ->limit(4)
            ->get()
            ->map(fn ($d) => [
                'id' => 'disp-' . $d->id,
                'category' => 'informasi',
                'title' => 'Disposisi: ' . $d->instruction_type,
                'body' => ($d->correspondence?->agenda_number ? $d->correspondence->agenda_number . ' — ' : '') . ($d->correspondence?->subject ?? ''),
                'time' => $d->created_at?->toIso8601String(),
                'unread' => $d->status === Disposition::STATUS_PENDING,
                'to' => '/dispositions',
            ]);

        $feed = $recentLetters->concat($recentDispositions)->concat($recentLogs)
            ->sortByDesc('time')
            ->values();

        $activityCount = AuditLog::where('user_id', $user->id)->count();

        return response()->json([
            'counts' => [
                'incoming' => $incomingCount,
                'outgoing' => $outgoingCount,
                'archive' => $archiveCount,
                'unread_incoming' => $unreadCount,
                'pending_dispositions' => $pendingDispositions,
                'unread_notifications' => $unreadCount + $pendingDispositions,
                'activity_count' => $activityCount,
            ],
            'notifications' => $feed,
        ]);
    }
}
