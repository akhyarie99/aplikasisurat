<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\SystemSetting;
use App\Support\PhoneHelper;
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

    public function sendButtons(
        string $phoneOrJid,
        string $body,
        array $buttons,
        string $footer = 'E-Correspondence System'
    ): array {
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
            'footer' => $footer,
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
        $response = $this->client()->post('/messages/send', $payload);
        $response->throw();

        return $response->json() ?? [];
    }
}
