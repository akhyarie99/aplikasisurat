<?php

namespace App\Services;

use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendWaMessageJob;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Str;

class NotificationService
{
    public static function brandName(): string
    {
        $name = trim((string) SystemSetting::getValue('org_name', 'E-Correspondence'));

        return $name !== '' ? $name : 'E-Correspondence';
    }

    public static function messageFooter(?string $context = null): string
    {
        $brand = self::brandName();

        return $context ? "{$brand} — {$context}" : $brand;
    }

    public function nextSendTime(bool $isScheduledReminder = false, bool $isEmergency = false): ?Carbon
    {
        if (! $isScheduledReminder || $isEmergency) {
            return null;
        }

        $tz = config('correspondence.quiet_hours.timezone', 'Asia/Jakarta');
        $now = now($tz);

        $startStr = (string) config('correspondence.quiet_hours.start', '18:00');
        $endStr = (string) config('correspondence.quiet_hours.end', '07:00');
        $releaseStr = (string) config('correspondence.quiet_hours.release_time', '07:30');

        [$startH, $startM] = array_map('intval', explode(':', $startStr));
        [$endH, $endM] = array_map('intval', explode(':', $endStr));
        [$relH, $relM] = array_map('intval', explode(':', $releaseStr));

        $currentMinutes = ($now->hour * 60) + $now->minute;
        $startMinutes = ($startH * 60) + $startM;
        $endMinutes = ($endH * 60) + $endM;

        $inQuietHours = $startMinutes > $endMinutes
            ? ($currentMinutes >= $startMinutes || $currentMinutes < $endMinutes)
            : ($currentMinutes >= $startMinutes && $currentMinutes < $endMinutes);

        if (! $inQuietHours) {
            return null;
        }

        $release = $now->copy()->setTime($relH, $relM, 0);
        if ($currentMinutes >= $startMinutes) {
            $release->addDay();
        }

        return $release->utc();
    }

    public function queueWa(
        string $recipient,
        string $eventType,
        string $waType,
        array $waPayload,
        ?int $correspondenceId = null,
        ?string $idempotencyKey = null,
        ?array $fallbackEmail = null,
        bool $isScheduledReminder = false,
        bool $isEmergency = false,
        int $extraDelaySeconds = 0
    ): NotificationLog {
        $key = $idempotencyKey ?? ('wa:' . $eventType . ':' . $recipient . ':' . Str::uuid());

        $existing = NotificationLog::where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $log = NotificationLog::create([
            'idempotency_key' => $key,
            'channel' => NotificationLog::CHANNEL_WA,
            'recipient' => $recipient,
            'event_type' => $eventType,
            'correspondence_id' => $correspondenceId,
            'payload_json' => [
                'wa_type' => $waType,
                'wa_payload' => $waPayload,
                'fallback_email' => $fallbackEmail,
            ],
            'status' => NotificationLog::STATUS_QUEUED,
        ]);

        $delayUntil = $this->nextSendTime($isScheduledReminder, $isEmergency);
        $job = SendWaMessageJob::dispatch($log->id);

        if ($delayUntil) {
            $job->delay($delayUntil->addSeconds($extraDelaySeconds));
        } elseif ($extraDelaySeconds > 0 && ! app()->runningUnitTests()) {
            $job->delay(now()->addSeconds($extraDelaySeconds));
        }

        return $log;
    }

    public function queueEmail(
        string $recipientEmail,
        string $eventType,
        string $subject,
        string $bodyText,
        ?int $correspondenceId = null,
        ?string $idempotencyKey = null,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?string $attachmentStoragePath = null,
        ?string $attachmentName = null,
        bool $isScheduledReminder = false,
        bool $isEmergency = false
    ): NotificationLog {
        $key = $idempotencyKey ?? ('email:' . $eventType . ':' . $recipientEmail . ':' . Str::uuid());

        $existing = NotificationLog::where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $log = NotificationLog::create([
            'idempotency_key' => $key,
            'channel' => NotificationLog::CHANNEL_EMAIL,
            'recipient' => $recipientEmail,
            'event_type' => $eventType,
            'correspondence_id' => $correspondenceId,
            'payload_json' => [
                'subject' => $subject,
                'body' => $bodyText,
                'action_url' => $actionUrl,
                'action_label' => $actionLabel,
                'attachment_path' => $attachmentStoragePath,
                'attachment_name' => $attachmentName,
            ],
            'status' => NotificationLog::STATUS_QUEUED,
        ]);

        $delayUntil = $this->nextSendTime($isScheduledReminder, $isEmergency);
        $job = SendEmailNotificationJob::dispatch($log->id);
        if ($delayUntil) {
            $job->delay($delayUntil);
        }

        return $log;
    }
}
