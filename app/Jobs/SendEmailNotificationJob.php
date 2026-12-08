<?php

namespace App\Jobs;

use App\Mail\CorrespondenceMail;
use App\Models\NotificationLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SendEmailNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $notificationLogId) {}

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $log = NotificationLog::find($this->notificationLogId);
        if (! $log || $log->status === NotificationLog::STATUS_SENT) {
            return;
        }

        $log->increment('attempts');
        $payload = $log->payload_json ?? [];

        $localPath = null;
        if (! empty($payload['attachment_path'])) {
            $disk = config('correspondence.storage_disk', 'private');
            if (Storage::disk($disk)->exists($payload['attachment_path'])) {
                $localPath = Storage::disk($disk)->path($payload['attachment_path']);
            }
        }

        Mail::to($log->recipient)->send(new CorrespondenceMail(
            $payload['subject'] ?? ('Notifikasi — ' . \App\Services\NotificationService::brandName()),
            $payload['body'] ?? '',
            $payload['action_url'] ?? null,
            $payload['action_label'] ?? null,
            $localPath,
            $payload['attachment_name'] ?? null
        ));

        $log->update([
            'status' => NotificationLog::STATUS_SENT,
            'error_message' => null,
            'sent_at' => now(),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        NotificationLog::whereKey($this->notificationLogId)->update([
            'status' => NotificationLog::STATUS_FAILED,
            'error_message' => $exception->getMessage(),
        ]);
    }
}
