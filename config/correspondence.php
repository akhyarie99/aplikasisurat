<?php

return [
    'storage_disk' => env('CORRESPONDENCE_STORAGE_DISK', 'private'),

    'wa_crm' => [
        'base_url' => env('WA_RESPONDER_BASE_URL', env('WA_CRM_BASE_URL', 'https://crm.waresponder.com/api/v1')),
        'api_key' => env('WA_RESPONDER_TOKEN', env('WA_CRM_API_KEY', '')),
        'webhook_secret' => env('WA_CRM_WEBHOOK_SECRET', ''),
        'allowed_webhook_ips' => array_filter(explode(',', (string) env('WA_CRM_ALLOWED_IPS', ''))),
        'daily_group_jid' => env('WA_CRM_DAILY_GROUP_JID', ''),
        'rate_limit_per_minute' => (int) env('WA_CRM_RATE_LIMIT', 15),
        'jitter_min_seconds' => 2,
        'jitter_max_seconds' => 5,
        'timeout_seconds' => 20,
    ],

    'quiet_hours' => [
        'start' => env('QUIET_HOURS_START', '18:00'),
        'end' => env('QUIET_HOURS_END', '07:00'),
        'release_time' => env('QUIET_HOURS_RELEASE', '07:30'),
        'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
    ],

    'working_hours' => [
        'start_hour' => 8,
        'end_hour' => 17,
        'workdays' => [1, 2, 3, 4, 5], // Mon-Fri
        'leader_urgent_reminder_hours' => 4,
        'leader_normal_reminder_hours' => 24,
    ],

    'agenda_formats' => [
        'incoming' => env('AGENDA_FORMAT_INCOMING', 'AG-SM/{YYYY}/{MM}/{SEQ}'),
        'outgoing' => env('AGENDA_FORMAT_OUTGOING', 'SK/{YYYY}/{MM}/{SEQ}'),
    ],

    'signed_url_ttl_minutes' => 15,
    'magic_link_ttl_hours' => 24,
];
