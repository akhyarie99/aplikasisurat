<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\NotificationService;
use App\Services\WaResponderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendWaMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $notificationLogId) {}

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    protected function dispatchDocument(WaResponderService $wa, NotificationLog $log, array $data): array
    {
        $url = (string) ($data['url'] ?? '');
        $base64 = $data['base64'] ?? null;

        // If running locally (localhost/127.0.0.1), remote WA gateway cannot fetch local URLs -> send base64 directly
        $host = parse_url($url, PHP_URL_HOST);
        if (! $base64 && $log->correspondence_id && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $letter = \App\Models\Correspondence::find($log->correspondence_id);
            $disk = config('correspondence.storage_disk', 'private');
            if ($letter?->file_path && \Illuminate\Support\Facades\Storage::disk($disk)->exists($letter->file_path)) {
                $base64 = base64_encode(\Illuminate\Support\Facades\Storage::disk($disk)->get($letter->file_path));
            }
        }

        return $wa->sendDocument(
            $log->recipient,
            $url,
            $data['filename'] ?? 'dokumen.pdf',
            $data['caption'] ?? '',
            $data['mimetype'] ?? 'application/pdf',
            $base64
        );
    }

    public function middleware(): array
    {
        return [new RateLimited('wa-crm-sender')];
    }

    public function handle(WaResponderService $wa): void
    {
        $log = NotificationLog::find($this->notificationLogId);
        if (! $log || $log->status === NotificationLog::STATUS_SENT) {
            return;
        }

        if (! $wa->isConfigured()) {
            $this->failed(new \RuntimeException('WA_CRM_API_KEY belum dikonfigurasi.'));
            return;
        }

        if (! app()->runningUnitTests()) {
            sleep(random_int(
                (int) config('correspondence.wa_crm.jitter_min_seconds', 2),
                (int) config('correspondence.wa_crm.jitter_max_seconds', 5)
            ));
        }

        $log->increment('attempts');

        $payload = $log->payload_json ?? [];
        $waType = $payload['wa_type'] ?? 'text';
        $data = $payload['wa_payload'] ?? [];

        $response = match ($waType) {
            'document' => $this->dispatchDocument($wa, $log, $data),
            'buttons' => $wa->sendButtons(
                $log->recipient,
                $data['body'] ?? $data['text'] ?? '',
                $data['buttons'] ?? [],
                $data['footer'] ?? NotificationService::brandName()
            ),
            'template' => $wa->sendTemplate(
                $log->recipient,
                $data['template_name'] ?? '',
                $data['template_vars'] ?? []
            ),
            'reaction' => $wa->sendReaction(
                $log->recipient,
                $data['message_id'] ?? '',
                $data['emoji'] ?? '✅'
            ),
            default => $wa->sendText($log->recipient, $data['text'] ?? $data['body'] ?? ''),
        };

        $log->update([
            'status' => NotificationLog::STATUS_SENT,
            'provider_message_id' => $response['data']['id'] ?? $response['message_id'] ?? $response['id'] ?? null,
            'error_message' => null,
            'sent_at' => now(),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $log = NotificationLog::find($this->notificationLogId);
        if (! $log) {
            return;
        }

        $log->update([
            'status' => NotificationLog::STATUS_FAILED,
            'error_message' => $exception->getMessage(),
        ]);

        // Fallback to Email if WA fails permanently
        $fallback = $log->payload_json['fallback_email'] ?? null;
        if (is_array($fallback) && ! empty($fallback['to'])) {
            app(NotificationService::class)->queueEmail(
                $fallback['to'],
                $log->event_type . '.email_fallback',
                $fallback['subject'] ?? ('Notifikasi Sistem Surat — ' . NotificationService::brandName()),
                $fallback['body'] ?? 'Pengiriman notifikasi WhatsApp gagal, berikut salinan informasi surat.',
                $log->correspondence_id,
                'fallback:' . $log->idempotency_key,
                $fallback['action_url'] ?? null,
                $fallback['action_label'] ?? 'Buka Aplikasi'
            );
        }
    }
}
