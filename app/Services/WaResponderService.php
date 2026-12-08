<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\SystemSetting;
use App\Support\PhoneHelper;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class WaResponderService
{
    protected function baseUrl(): string
    {
        $url = (string) SystemSetting::getValue(
            'wa_crm_base_url',
            config('correspondence.wa_crm.base_url', 'https://crm.waresponder.com/api/v1')
        );

        return rtrim($url, '/');
    }

    protected function apiKey(): string
    {
        return (string) (SystemSetting::getValue('wa_crm_api_key') ?: config('correspondence.wa_crm.api_key', ''));
    }

    public function pinnedSessionId(): ?string
    {
        $id = trim((string) SystemSetting::getValue('wa_crm_session_id', ''));

        return $id !== '' ? $id : null;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    protected function client(): PendingRequest
    {
        $key = $this->apiKey();

        return Http::baseUrl($this->baseUrl())
            ->withHeaders([
                'X-API-Key' => $key,
                'Authorization' => 'Bearer ' . $key,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])
            ->timeout((int) config('correspondence.wa_crm.timeout_seconds', 20));
    }

    public function formatTarget(string $phoneOrJid): string
    {
        if (str_ends_with($phoneOrJid, '@g.us')) {
            return $phoneOrJid;
        }

        return PhoneHelper::normalize($phoneOrJid) ?? $phoneOrJid;
    }

    public function sendText(string $phoneOrJid, string $body): array
    {
        return $this->postMessage([
            'phone' => $this->formatTarget($phoneOrJid),
            'type' => 'text',
            'message' => $body,
            'text' => $body,
        ]);
    }

    public function sendDocument(
        string $phoneOrJid,
        ?string $url,
        string $filename,
        string $caption = '',
        string $mimetype = 'application/pdf',
        ?string $base64 = null
    ): array {
        $payload = [
            'phone' => $this->formatTarget($phoneOrJid),
            'type' => 'document',
            'filename' => $filename,
            'mimetype' => $mimetype,
            'caption' => $caption,
            'message' => $caption,
        ];

        if ($base64 !== null && $base64 !== '') {
            $payload['base64'] = str_starts_with($base64, 'data:')
                ? $base64
                : "data:{$mimetype};base64,{$base64}";
        } else {
            $payload['url'] = (string) $url;
        }

        return $this->postMessage($payload);
    }

    public function sendImage(
        string $phoneOrJid,
        ?string $url,
        string $caption = '',
        string $mimetype = 'image/jpeg',
        ?string $base64 = null
    ): array {
        $payload = [
            'phone' => $this->formatTarget($phoneOrJid),
            'type' => 'image',
            'caption' => $caption,
            'message' => $caption,
            'mimetype' => $mimetype,
        ];

        if ($base64 !== null && $base64 !== '') {
            $payload['base64'] = str_starts_with($base64, 'data:')
                ? $base64
                : "data:{$mimetype};base64,{$base64}";
        } else {
            $payload['url'] = (string) $url;
        }

        return $this->postMessage($payload);
    }

    public function sendButtons(
        string $phoneOrJid,
        string $body,
        array $buttons,
        string $footer = ''
    ): array {
        $resolvedFooter = trim($footer) !== '' ? $footer : NotificationService::brandName();

        $safeButtons = array_map(function ($btn) {
            if (isset($btn['text'])) {
                $btn['text'] = mb_substr((string) $btn['text'], 0, 20);
            }
            return $btn;
        }, array_slice($buttons, 0, 3));

        return $this->postMessage([
            'phone' => $this->formatTarget($phoneOrJid),
            'type' => 'buttons',
            'message' => $body,
            'text' => $body,
            'body' => $body,
            'footer' => $resolvedFooter,
            'buttons' => $safeButtons,
        ]);
    }

    public function sendTemplate(string $phoneOrJid, string $templateName, array $templateVars = []): array
    {
        return $this->postMessage([
            'phone' => $this->formatTarget($phoneOrJid),
            'type' => 'template',
            'template_name' => $templateName,
            'template_vars' => $templateVars,
        ]);
    }

    public function sendReaction(string $phoneOrJid, string $messageId, string $emoji = '✅'): array
    {
        return $this->postMessage([
            'phone' => $this->formatTarget($phoneOrJid),
            'type' => 'reaction',
            'message_id' => $messageId,
            'emoji' => $emoji,
        ]);
    }

    public function getGroups(): array
    {
        $response = $this->client()->get('/groups');
        $response->throw();

        $json = $response->json();

        return $json['data'] ?? $json ?? [];
    }

    public function getSessions(): array
    {
        if ($pinnedId = $this->pinnedSessionId()) {
            $single = $this->client()->get("/sessions/{$pinnedId}");
            if ($single->successful()) {
                $session = $single->json();
                $data = isset($session['data']) && is_array($session['data']) ? $session['data'] : $session;

                return [
                    'connected' => ($data['status'] ?? '') === 'connected',
                    'pinned' => true,
                    'pinned_session_id' => $pinnedId,
                    'sessions' => is_array($data) && isset($data['id']) ? [$data] : [],
                    'base_url' => $this->baseUrl(),
                ];
            }
        }

        $res = $this->client()->get('/sessions');
        if ($res->successful()) {
            $raw = $res->json();
            $sessions = isset($raw['data']) && is_array($raw['data']) ? $raw['data'] : (is_array($raw) ? $raw : []);
            $sessions = array_values($sessions);

            // Prevent exposing other tenants/numbers when a multi-session API key is used without pinning
            if (count($sessions) > 1) {
                return [
                    'connected' => false,
                    'pinned' => false,
                    'requires_pin' => true,
                    'pinned_session_id' => null,
                    'sessions' => [],
                    'base_url' => $this->baseUrl(),
                ];
            }

            $connected = collect($sessions)->contains(fn ($s) => ($s['status'] ?? '') === 'connected');

            return [
                'connected' => $connected,
                'pinned' => count($sessions) === 1,
                'requires_pin' => false,
                'pinned_session_id' => isset($sessions[0]['id']) ? (string) $sessions[0]['id'] : null,
                'sessions' => $sessions,
                'base_url' => $this->baseUrl(),
            ];
        }

        // Fallback for app.waresponder.com style /device/status
        $fallback = $this->client()->get('/device/status');
        if ($fallback->successful()) {
            $json = $fallback->json() ?? [];
            $status = strtolower((string) ($json['status'] ?? ($json['connected'] ?? false ? 'connected' : 'disconnected')));

            return [
                'connected' => $status === 'connected' || (bool) ($json['connected'] ?? false),
                'pinned' => true,
                'pinned_session_id' => 'default',
                'sessions' => [[
                    'id' => 'default',
                    'name' => $json['device'] ?? 'Default Device',
                    'status' => $status,
                    'phone_number' => $json['phone'] ?? $json['phone_number'] ?? null,
                ]],
                'base_url' => $this->baseUrl(),
            ];
        }

        $res->throw();

        return ['connected' => false, 'pinned' => false, 'pinned_session_id' => null, 'sessions' => [], 'base_url' => $this->baseUrl()];
    }

    public function createSession(string $name, ?string $phone = null): array
    {
        $payload = ['name' => $name];
        if ($phone) {
            $payload['phone_number'] = PhoneHelper::normalize($phone) ?? $phone;
        }

        $res = $this->client()->post('/sessions', $payload);
        $res->throw();

        $json = $res->json() ?? [];
        $session = isset($json['data']) && is_array($json['data']) ? $json['data'] : $json;

        if (! empty($session['id'])) {
            SystemSetting::setValue('wa_crm_session_id', (string) $session['id'], 'wa');
        }

        return $session;
    }

    public function getSessionQr(int|string|null $sessionId = null): array
    {
        $pinnedId = $this->pinnedSessionId();
        $effectiveId = $pinnedId ?: $sessionId;
        $statusInfo = $this->getSessions();
        $sessions = $statusInfo['sessions'];

        $selected = null;
        if ($effectiveId !== null && $effectiveId !== '') {
            $selected = collect($sessions)->first(fn ($s) => (string) ($s['id'] ?? '') === (string) $effectiveId);
        }
        if (! $selected) {
            $selected = collect($sessions)->first(fn ($s) => ($s['status'] ?? '') !== 'connected') ?? ($sessions[0] ?? null);
        }

        $targetId = $selected['id'] ?? $effectiveId;
        $endpoint = ($targetId && $targetId !== 'default') ? "/sessions/{$targetId}/qr" : '/device/qr';
        $res = $this->client()->get($endpoint);
        $json = $res->json() ?? [];

        $rawQr = $json['qr'] ?? $json['qr_code'] ?? $json['qrcode'] ?? $json['data']['qr'] ?? null;
        $qrDataUri = null;
        if (is_string($rawQr) && $rawQr !== '') {
            if (str_starts_with($rawQr, 'data:image/') || str_starts_with($rawQr, 'http')) {
                $qrDataUri = $rawQr;
            } else {
                $options = new QROptions([
                    'outputInterface' => QRGdImagePNG::class,
                    'eccLevel' => EccLevel::M,
                    'scale' => 6,
                ]);
                $qrDataUri = (new QRCode($options))->render($rawQr);
            }
        }

        return [
            'session' => $selected,
            'status' => $json['status'] ?? ($selected['status'] ?? 'unknown'),
            'qr_data_uri' => $qrDataUri,
            'message' => $json['error'] ?? $json['message'] ?? ($qrDataUri ? 'Silakan pindai QR Code menggunakan WhatsApp.' : 'QR belum tersedia.'),
            'crm_portal_url' => preg_replace('#/api/v\d+$#', '', $this->baseUrl()) ?: 'https://crm.waresponder.com',
        ];
    }

    public function syncContact(Contact $contact): ?Contact
    {
        if (! $contact->phone || ! $this->apiKey()) {
            return $contact;
        }

        $phone = PhoneHelper::normalize($contact->phone);
        if (! $phone) {
            return $contact;
        }

        $lookup = $this->client()->get('/contacts', ['phone' => $phone]);
        if ($lookup->successful()) {
            $existing = $lookup->json('data.0') ?? $lookup->json('data');
            if (is_array($existing) && ! empty($existing['id'])) {
                $contact->update(['wa_crm_contact_id' => (string) $existing['id']]);
                return $contact->fresh();
            }
        }

        $created = $this->client()->post('/contacts', [
            'name' => $contact->name,
            'phone' => $phone,
            'email' => $contact->email,
            'organization' => $contact->organization,
            'source' => 'e-correspondence',
        ]);

        if ($created->successful()) {
            $crmId = $created->json('data.id') ?? $created->json('id');
            if ($crmId) {
                $contact->update(['wa_crm_contact_id' => (string) $crmId]);
            }
        }

        return $contact->fresh();
    }

    protected function postMessage(array $payload): array
    {
        if ($pinnedId = $this->pinnedSessionId()) {
            $payload['session_id'] = is_numeric($pinnedId) ? (int) $pinnedId : $pinnedId;
        }

        $response = $this->client()->post('/messages/send', $payload);
        $response->throw();

        return $response->json() ?? [];
    }
}
