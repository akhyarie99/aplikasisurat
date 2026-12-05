<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lisensi Tidak Valid — E-Correspondence</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f1f5f9; color: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 16px; }
        .card { max-width: 540px; width: 100%; background: #fff; border: 1px solid #cbd5e1; border-radius: 20px; padding: 28px; box-shadow: 0 20px 40px rgba(15, 23, 42, 0.08); }
        .badge { display: inline-block; background: #ffe4e6; color: #be123c; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 999px; }
        h1 { font-size: 20px; margin: 12px 0 8px; }
        p { font-size: 14px; color: #475569; line-height: 1.5; }
        .info { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-top: 16px; font-size: 12px; }
        .mono { font-family: ui-monospace, monospace; word-break: break-all; color: #0369a1; font-weight: 600; }
    </style>
</head>
<body>
    <div class="card">
        <span class="badge">LISENSI DIBLOKIR</span>
        <h1>Akses Aplikasi Dibatasi</h1>
        <p>{{ $reason }}</p>
        <div class="info">
            <div><strong>Mode Lisensi:</strong> <span class="mono">{{ config('license.driver') === 'online' ? 'Online (' . config('license.server_url') . ')' : 'Offline (RSA-2048)' }}</span></div>
            <div style="margin-top:6px;"><strong>Domain Saat Ini:</strong> <span class="mono">{{ $host }}</span></div>
            <div style="margin-top:6px;"><strong>Hostname / IP:</strong> <span class="mono">{{ $server['hostname'] }} ({{ $server['server_ip'] }})</span></div>
            @if(!empty($server['machine_id']))
                <div style="margin-top:6px;"><strong>Machine ID (32-hex):</strong> <span class="mono">{{ $server['machine_id'] }}</span></div>
            @endif
            <div style="margin-top:6px;"><strong>Server Fingerprint ID:</strong><br><span class="mono">{{ $server['fingerprint'] }}</span></div>
        </div>
        <p style="margin-top:16px;font-size:12px;">
            @if(config('license.driver') === 'online')
                Login sebagai <strong>Super Admin</strong> ke menu <code>Pengaturan &rarr; Lisensi Server</code> untuk memasukkan License Key resmi atau sinkronisasi ulang dengan server lisensi.
            @else
                Hubungi penyedia aplikasi untuk menerbitkan file <code>license.key</code> resmi bagi domain dan server di atas, lalu letakkan di <code>storage/app/license.key</code>.
            @endif
        </p>
    </div>
</body>
</html>
