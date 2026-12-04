<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendWaMessageJob;
use App\Models\NotificationLog;
use App\Services\AuditService;
use App\Services\WaResponderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function notificationLogs(Request $request): JsonResponse
    {
        $query = NotificationLog::orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($channel = $request->query('channel')) {
            $query->where('channel', $channel);
        }

        return response()->json($query->paginate(25));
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
