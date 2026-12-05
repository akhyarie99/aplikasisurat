<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessWaWebhookJob;
use App\Models\WaWebhookEvent;
use App\Support\PhoneHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $secret = (string) config('correspondence.wa_crm.webhook_secret', '');
        if ($secret === '' && app()->environment('production')) {
            return response()->json(['message' => 'Webhook secret belum dikonfigurasi pada mode produksi.'], 403);
        }
        if ($secret !== '') {
            $headerSecret = (string) $request->header('X-Webhook-Secret', '');
            $signature = (string) $request->header('X-Waresponder-Signature', '');
            $expectedSig = 'sha256=' . hash_hmac('sha256', (string) $request->getContent(), $secret);

            $validSecret = $headerSecret !== '' && hash_equals($secret, $headerSecret);
            $validSig = $signature !== '' && hash_equals($expectedSig, $signature);

            if (! $validSecret && ! $validSig) {
                return response()->json(['message' => 'Invalid webhook signature or secret.'], 403);
            }
        }

        $allowedIps = config('correspondence.wa_crm.allowed_webhook_ips', []);
        if ($allowedIps !== [] && ! in_array($request->ip(), $allowedIps, true)) {
            return response()->json(['message' => 'IP not allowed.'], 403);
        }

        $payload = $request->all();
        $eventName = (string) ($payload['event'] ?? 'unknown');
        $tenantId = (string) ($payload['tenant_id'] ?? '');
        $timestamp = (string) ($payload['timestamp'] ?? '');
        $phone = PhoneHelper::normalize($payload['data']['contact']['phone'] ?? '') ?? '';
        $content = (string) ($payload['data']['message']['content'] ?? $payload['data']['message']['button_id'] ?? json_encode($payload['data'] ?? []));

        // Idempotency formula: tenant_id + phone + timestamp + sha256(content)
        $payloadHash = hash('sha256', "{$tenantId}|{$phone}|{$timestamp}|" . hash('sha256', $content));

        $existing = WaWebhookEvent::where('payload_hash', $payloadHash)->first();
        if ($existing) {
            return response()->json(['status' => 'duplicate_ignored'], 200);
        }

        $event = WaWebhookEvent::create([
            'event_name' => $eventName,
            'tenant_id' => $tenantId !== '' ? $tenantId : null,
            'sender_phone' => $phone !== '' ? $phone : null,
            'payload_hash' => $payloadHash,
            'raw_payload' => $payload,
            'processing_status' => 'pending',
        ]);

        ProcessWaWebhookJob::dispatch($event->id);

        return response()->json(['status' => 'accepted', 'event_id' => $event->id], 200);
    }
}
