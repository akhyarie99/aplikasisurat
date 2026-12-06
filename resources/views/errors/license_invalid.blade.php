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
        .form-box { margin-top: 18px; border-top: 1px solid #e2e8f0; padding-top: 16px; }
        .form-box h2 { font-size: 15px; margin: 0 0 10px; color: #0f172a; }
        .field { margin-bottom: 10px; }
        .field label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 4px; }
        .field input { width: 100%; box-sizing: border-box; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13px; color: #0f172a; }
        .field input:focus { outline: none; border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.12); }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
        .btn { border: 0; border-radius: 10px; padding: 9px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
        .btn-primary { background: #0f172a; color: #fff; }
        .btn-primary:hover { background: #1e293b; }
        .btn-secondary { background: #e2e8f0; color: #0f172a; }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .alert { margin-top: 12px; padding: 10px 12px; border-radius: 10px; font-size: 12px; display: none; }
        .alert.error { display: block; background: #ffe4e6; color: #be123c; border: 1px solid #fecdd3; }
        .alert.success { display: block; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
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
        @if(config('license.driver') === 'online')
            <div class="form-box">
                <h2>Aktivasi Lisensi Online (Super Admin)</h2>
                <p style="font-size:12px;margin:0 0 12px;">
                    Masuk sebagai <strong>Super Admin</strong> lalu masukkan <strong>License Key</strong> resmi (format <code>LR-XXXX-XXXX-XXXX-XXXX</code>) dari server lisensi.
                </p>
                <form id="license-activate-form">
                    <div class="field">
                        <label for="sa-email">Email Super Admin</label>
                        <input id="sa-email" type="email" required placeholder="superadmin@contoh.sch.id" autocomplete="username">
                    </div>
                    <div class="field">
                        <label for="sa-password">Kata Sandi</label>
                        <input id="sa-password" type="password" required placeholder="••••••••" autocomplete="current-password">
                    </div>
                    <div class="field">
                        <label for="license-key">License Key</label>
                        <input id="license-key" type="text" placeholder="LR-XXXX-XXXX-XXXX-XXXX" class="mono" style="text-transform:uppercase;">
                    </div>
                    <div class="actions">
                        <button type="submit" id="btn-activate" class="btn btn-primary">Aktivasi Lisensi</button>
                        <button type="button" id="btn-sync" class="btn btn-secondary">Sinkronisasi Ulang</button>
                    </div>
                </form>
                <div id="activate-alert" class="alert"></div>
            </div>
            <script>
                (function () {
                    const form = document.getElementById('license-activate-form');
                    const emailEl = document.getElementById('sa-email');
                    const passEl = document.getElementById('sa-password');
                    const keyEl = document.getElementById('license-key');
                    const btnActivate = document.getElementById('btn-activate');
                    const btnSync = document.getElementById('btn-sync');
                    const alertEl = document.getElementById('activate-alert');

                    function showAlert(type, msg) {
                        alertEl.className = 'alert ' + type;
                        alertEl.textContent = msg;
                    }

                    async function loginSuperAdmin() {
                        const res = await fetch('/api/auth/login', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                            body: JSON.stringify({ email: emailEl.value.trim(), password: passEl.value }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.token) {
                            throw new Error(data.message || 'Login Super Admin gagal.');
                        }
                        if (data.user?.role !== 'super_admin') {
                            throw new Error('Akun ini bukan Super Admin.');
                        }
                        return data;
                    }

                    async function submitAction(mode) {
                        const licenseKey = keyEl.value.trim().toUpperCase();
                        if (mode === 'activate' && !licenseKey) {
                            showAlert('error', 'Masukkan License Key terlebih dahulu (format LR-XXXX-XXXX-XXXX-XXXX).');
                            return;
                        }
                        btnActivate.disabled = true;
                        btnSync.disabled = true;
                        showAlert('success', 'Menghubungi server lisensi...');
                        try {
                            const auth = await loginSuperAdmin();
                            const endpoint = mode === 'sync' ? '/api/license/sync' : '/api/license/activate';
                            const res = await fetch(endpoint, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'Authorization': 'Bearer ' + auth.token,
                                },
                                body: mode === 'sync' ? '{}' : JSON.stringify({ license_key: licenseKey }),
                            });
                            const data = await res.json().catch(() => ({}));
                            if (!res.ok) {
                                throw new Error(data.message || 'Aktivasi lisensi ditolak.');
                            }
                            localStorage.setItem('ecorr_token', auth.token);
                            localStorage.setItem('ecorr_user', JSON.stringify(auth.user));
                            showAlert('success', (data.message || 'Lisensi aktif!') + ' Mengalihkan ke aplikasi...');
                            setTimeout(() => { window.location.href = '/'; }, 800);
                        } catch (err) {
                            showAlert('error', err.message || 'Terjadi kesalahan saat aktivasi lisensi.');
                        } finally {
                            btnActivate.disabled = false;
                            btnSync.disabled = false;
                        }
                    }

                    form.addEventListener('submit', function (e) {
                        e.preventDefault();
                        submitAction('activate');
                    });
                    btnSync.addEventListener('click', function () {
                        submitAction('sync');
                    });
                })();
            </script>
        @else
            <p style="margin-top:16px;font-size:12px;">
                Hubungi penyedia aplikasi untuk menerbitkan file <code>license.key</code> resmi bagi domain dan server di atas, lalu letakkan di <code>storage/app/license.key</code>.
            </p>
        @endif
    </div>
</body>
</html>
