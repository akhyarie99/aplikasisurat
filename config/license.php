<?php

return [
    // 'offline' = file license.key bertanda tangan RSA-2048
    // 'online'  = server lisensi terpusat (lisensi.smartedugame.com, token Ed25519 + grace period)
    'driver' => env('LICENSE_DRIVER', 'offline'),

    'enforced' => filter_var(env('LICENSE_ENFORCED', env('APP_ENV') === 'production'), FILTER_VALIDATE_BOOL),
    'allow_localhost_in_local' => filter_var(env('LICENSE_ALLOW_LOCALHOST', env('APP_ENV') !== 'production'), FILTER_VALIDATE_BOOL),

    // Offline RSA-2048 settings
    'license_file' => env('LICENSE_FILE_PATH', storage_path('app/license.key')),
    'public_key_path' => env('LICENSE_PUBLIC_KEY_PATH', config_path('license_public.pem')),
    'public_key' => env('LICENSE_PUBLIC_KEY', ''),

    // Online License Server settings (lisensi.smartedugame.com / lisensi_renderloopnlive)
    'server_url' => rtrim((string) env('LICENSE_SERVER_URL', 'https://lisensi.smartedugame.com'), '/'),
    'product' => env('LICENSE_PRODUCT', 'aplikasisurat'),
    'online_public_key' => env('LICENSE_ONLINE_PUBLIC_KEY', 'niJaAt5w/xZ+qaUMwleeqrwe1/+9zkkoVEzDsucqcTI='), // Base64 Ed25519 public key dari server lisensi
    'online_state_file' => env('LICENSE_ONLINE_STATE_PATH', storage_path('app/license_online.json')),
    'revalidate_hours' => max(1, (int) env('LICENSE_REVALIDATE_HOURS', 6)),
    'http_timeout' => max(2, (int) env('LICENSE_HTTP_TIMEOUT', 6)),
];
