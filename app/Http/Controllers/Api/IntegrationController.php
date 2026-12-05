<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendWaMessageJob;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\WaResponderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class IntegrationController extends Controller
{
    public function waGroups(WaResponderService $wa): JsonResponse
    {
        try {
            $groups = $wa->getGroups();
            return response()->json(['data' => $groups]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal menghubungi API WA CRM: ' . $e->getMessage(),
            ], 502);
        }
    }

    public function waStatus(WaResponderService $wa): JsonResponse
    {
        if (! $wa->isConfigured()) {
            return response()->json(['message' => 'API Key WA CRM belum diatur.'], 422);
        }

        try {
            return response()->json(['data' => $wa->getSessions()]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal mengecek status sesi WhatsApp: ' . $e->getMessage(),
            ], 502);
        }
    }

    public function waQr(Request $request, WaResponderService $wa): JsonResponse
    {
        if (! $wa->isConfigured()) {
            return response()->json(['message' => 'API Key WA CRM belum diatur.'], 422);
        }

        try {
            $sessionId = $request->query('session_id');
            return response()->json(['data' => $wa->getSessionQr($sessionId)]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal mengambil QR WhatsApp: ' . $e->getMessage(),
            ], 502);
        }
    }

    public function createWaSession(Request $request, WaResponderService $wa): JsonResponse
    {
        if (! $wa->isConfigured()) {
            return response()->json(['message' => 'API Key WA CRM belum dikonfigurasi.'], 422);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone_number' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $session = $wa->createSession(trim($data['name']), $data['phone_number'] ?? null);
            $setting = SystemSetting::where('key', 'wa_crm_session_id')->first();
            if ($setting) {
                AuditService::log('wa.session_created', $setting, null, ['session' => $session]);
            }
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal membuat sesi WA baru: ' . $e->getMessage(),
            ], 502);
        }

        return response()->json([
            'message' => 'Sesi WA baru berhasil dibuat dan dikunci ke aplikasi ini.',
            'data' => [
                'session' => $session,
                'status' => $wa->getSessions(),
            ],
        ], 201);
    }

    public function waTestSend(Request $request, WaResponderService $wa): JsonResponse
    {
        if (! $wa->isConfigured()) {
            return response()->json(['message' => 'API Key WA CRM belum dikonfigurasi.'], 422);
        }

        $data = $request->validate([
            'target' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:text,image,document'],
            'message' => ['nullable', 'string', 'max:4000'],
            'media_url' => ['nullable', 'url', 'max:500'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);

        if ($data['type'] === 'text' && trim((string) ($data['message'] ?? '')) === '') {
            return response()->json(['message' => 'Isi pesan teks wajib diisi.'], 422);
        }

        if (in_array($data['type'], ['image', 'document'], true) && ! $request->hasFile('attachment') && empty($data['media_url'])) {
            return response()->json(['message' => 'Unggah file atau masukkan URL media untuk tipe gambar/PDF.'], 422);
        }

        $caption = trim((string) ($data['message'] ?? ''));
        $target = trim($data['target']);

        $base64 = null;
        $mime = null;
        $filename = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $detected = (string) $file->getMimeType();
            $mime = ($detected && $detected !== 'application/x-empty')
                ? $detected
                : ($file->getClientMimeType() ?: ($data['type'] === 'document' ? 'application/pdf' : 'image/jpeg'));
            $filename = $file->getClientOriginalName() ?: ($data['type'] === 'document' ? 'tes-lampiran.pdf' : 'tes-gambar.png');
            $rawBytes = (string) file_get_contents($file->getRealPath());
            $base64 = base64_encode($rawBytes !== '' ? $rawBytes : $filename);
        }

        try {
            $resp = match ($data['type']) {
                'image' => $wa->sendImage(
                    $target,
                    $data['media_url'] ?? null,
                    $caption,
                    $mime ?: 'image/jpeg',
                    $base64
                ),
                'document' => $wa->sendDocument(
                    $target,
                    $data['media_url'] ?? null,
                    $filename ?: 'dokumen-tes.pdf',
                    $caption,
                    $mime ?: 'application/pdf',
                    $base64
                ),
                default => $wa->sendText($target, $caption),
            };

            $log = NotificationLog::create([
                'idempotency_key' => 'wa_test:' . Str::uuid(),
                'channel' => NotificationLog::CHANNEL_WA,
                'recipient' => $wa->formatTarget($target),
                'event_type' => 'wa.manual_test.' . $data['type'],
                'payload_json' => [
                    'type' => $data['type'],
                    'message' => $caption,
                    'filename' => $filename,
                ],
                'status' => NotificationLog::STATUS_SENT,
                'provider_message_id' => $resp['message_id'] ?? ($resp['data']['id'] ?? null),
                'sent_at' => now(),
            ]);

            AuditService::log('wa.test_sent', $log, null, ['type' => $data['type'], 'target' => $target]);

            return response()->json([
                'message' => 'Pesan tes WhatsApp berhasil dikirim!',
                'data' => $resp,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal mengirim pesan tes WhatsApp: ' . $e->getMessage(),
            ], 502);
        }
    }

    public function notificationLogs(Request $request): JsonResponse
    {
        $query = NotificationLog::orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($channel = $request->query('channel')) {
            $query->where('channel', $channel);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('recipient', 'like', "%{$search}%")
                    ->orWhere('event_type', 'like', "%{$search}%")
                    ->orWhere('error_message', 'like', "%{$search}%");
            });
        }

        $perPage = max(5, min(100, (int) $request->query('per_page', 15)));

        return response()->json($query->paginate($perPage));
    }

    public function retryNotification(NotificationLog $notificationLog): JsonResponse
    {
        $notificationLog->update([
            'status' => NotificationLog::STATUS_QUEUED,
            'error_message' => null,
        ]);

        if ($notificationLog->channel === NotificationLog::CHANNEL_WA) {
            SendWaMessageJob::dispatch($notificationLog->id);
        } else {
            SendEmailNotificationJob::dispatch($notificationLog->id);
        }

        AuditService::log('notification.manual_retry', $notificationLog, null, [
            'channel' => $notificationLog->channel,
            'recipient' => $notificationLog->recipient,
        ]);

        return response()->json([
            'message' => 'Notifikasi dijadwalkan ulang ke antrean.',
            'data' => $notificationLog->fresh(),
        ]);
    }
}
