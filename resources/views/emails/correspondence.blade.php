<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; color: #1e293b; line-height: 1.6; background: #f8fafc; padding: 20px; }
        .card { max-width: 600px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 24px; }
        .btn { display: inline-block; margin-top: 16px; padding: 10px 18px; background: #4f46e5; color: #ffffff !important; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; }
        .footer { margin-top: 24px; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 12px; }
    </style>
</head>
<body>
    <div class="card">
        <h2 style="margin-top:0;color:#0f172a;">{{ $mailSubject }}</h2>
        <div style="white-space: pre-line;">{{ $bodyText }}</div>
        @if($actionUrl)
            <p>
                <a href="{{ $actionUrl }}" class="btn">{{ $actionLabel ?? 'Buka di Sistem' }}</a>
            </p>
        @endif
        <div class="footer">
            {{ \App\Services\NotificationService::brandName() }} — Notifikasi Otomatis Tata Naskah Dinas
        </div>
    </div>
</body>
</html>
