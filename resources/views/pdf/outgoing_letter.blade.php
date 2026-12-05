<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: "DejaVu Serif", "DejaVu Sans", Arial, sans-serif; font-size: 11.5pt; color: #0f172a; line-height: 1.5; margin: 28px; }
        p { margin: 0 0 8px 0; }
        table { border-collapse: collapse; }
        td, th { vertical-align: top; }
        ul, ol { margin: 4px 0 8px 0; padding-left: 22px; }
        .qr-box { margin-top: 28px; padding-top: 12px; border-top: 1px solid #cbd5e1; display: table; width: 100%; }
        .qr-cell { display: table-cell; vertical-align: middle; }
    </style>
</head>
<body>
    {!! $htmlContent !!}

    @if($qrDataUri)
        <div class="qr-box">
            <div class="qr-cell" style="width:95px;">
                <img src="{{ $qrDataUri }}" style="width:85px;height:85px;" alt="QR Verifikasi" />
            </div>
            <div class="qr-cell" style="font-size:10px;color:#475569;padding-left:10px;">
                <strong>Dokumen Terverifikasi Elektronik</strong><br>
                Nomor Resmi: {{ $letter->letter_number }}<br>
                Pindai QR atau kunjungi: {{ $verifyUrl }}
            </div>
        </div>
    @endif
</body>
</html>
