<?php

namespace App\Services;

use App\Models\Correspondence;
use App\Models\LetterTemplate;
use App\Models\SystemSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Storage;

class OutgoingPdfService
{
    public function getLetterheadConfig(): array
    {
        $brandLogo = SystemSetting::getValue('org_logo_filename') ?: null;
        $brandName = (string) SystemSetting::getValue('org_name', 'PEMERINTAH / ORGANISASI PUSAT');

        $defaults = [
            'show_header' => true,
            'header_mode' => 'builder',
            'banner_filename' => null,
            'banner_bottom_border' => 'none',
            'show_logo' => true,
            'logo_filename' => $brandLogo,
            'org_parent' => '',
            'org_name' => $brandName,
            'address_line' => 'Jl. Merdeka Utama No. 10, Pusat 10110 | Telp: (021) 555-0199',
            'contact_line' => 'E-mail: sekretariat@surat.local',
            'city' => '',
            'show_hijri_date' => false,
            'underline_letter_number' => false,
            'underline_subject' => false,
            'underline_hijri_date' => false,
            'border_style' => 'double',
            'show_footer' => true,
            'footer_align' => 'right',
            'footer_place_date' => '{{tanggal}}',
            'footer_title' => 'Hormat kami,',
            'footer_signer_role' => 'Pimpinan Organisasi',
            'footer_signer_name' => '',
            'footer_left_title' => 'Mengetahui,',
            'footer_left_role' => 'Ketua / Kepala Lembaga',
            'footer_left_name' => '',
            'footer_note' => '',
            'qr_position' => 'beside_ttd',
        ];

        $raw = SystemSetting::getValue('letterhead_config', []);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (is_array($raw)) {
            $defaults = array_merge($defaults, $raw);
        }

        if (empty($defaults['logo_filename']) && $brandLogo) {
            $defaults['logo_filename'] = $brandLogo;
        }

        return $defaults;
    }

    public function getLogoDataUri(?string $filename): ?string
    {
        if (! $filename) {
            return null;
        }

        $safe = basename($filename);
        $path = 'branding/' . $safe;
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        $bytes = Storage::disk('local')->get($path);

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    public function renderGlobalHeaderHtml(array $cfg): string
    {
        if (($cfg['header_mode'] ?? 'builder') === 'image' && ! empty($cfg['banner_filename'])) {
            $bannerDataUri = $this->getLogoDataUri($cfg['banner_filename']);
            if ($bannerDataUri) {
                $bannerBorder = match ($cfg['banner_bottom_border'] ?? 'none') {
                    'double' => 'border-bottom:4px double #0f172a;padding-bottom:6px;',
                    'solid' => 'border-bottom:2px solid #0f172a;padding-bottom:6px;',
                    default => '',
                };

                return '<div style="width:100%;margin-bottom:14px;' . $bannerBorder . '">'
                    . '<img src="' . $bannerDataUri . '" style="width:100%;height:auto;display:block;" alt="Kop Surat" />'
                    . '</div>';
            }
        }

        $borderCss = match ($cfg['border_style'] ?? 'double') {
            'solid' => 'border-bottom:2px solid #0f172a;',
            'none' => '',
            default => 'border-bottom:4px double #0f172a;',
        };

        $logoDataUri = ! empty($cfg['show_logo']) ? $this->getLogoDataUri($cfg['logo_filename'] ?? null) : null;

        $parentHtml = ! empty($cfg['org_parent'])
            ? '<div style="font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:0.3px;line-height:1.25;">' . e($cfg['org_parent']) . '</div>'
            : '';
        $nameHtml = '<div style="font-size:17px;font-weight:800;text-transform:uppercase;letter-spacing:0.4px;line-height:1.25;margin-top:2px;">' . e($cfg['org_name'] ?: 'INSTANSI / LEMBAGA') . '</div>';
        $addrHtml = ! empty($cfg['address_line'])
            ? '<div style="font-size:11px;margin-top:3px;color:#1e293b;">' . e($cfg['address_line']) . '</div>'
            : '';
        $contactHtml = ! empty($cfg['contact_line'])
            ? '<div style="font-size:11px;margin-top:1px;color:#1e293b;">' . e($cfg['contact_line']) . '</div>'
            : '';

        if ($logoDataUri) {
            return '<table style="width:100%;border-collapse:collapse;' . $borderCss . 'padding-bottom:10px;margin-bottom:18px;">'
                . '<tr>'
                . '<td style="width:94px;vertical-align:middle;text-align:center;padding-bottom:8px;">'
                . '<img src="' . $logoDataUri . '" style="width:78px;height:78px;object-fit:contain;" alt="Logo" />'
                . '</td>'
                . '<td style="vertical-align:middle;text-align:center;padding-bottom:8px;padding-right:16px;">'
                . $parentHtml . $nameHtml . $addrHtml . $contactHtml
                . '</td>'
                . '</tr></table>';
        }

        return '<div style="text-align:center;' . $borderCss . 'padding-bottom:10px;margin-bottom:18px;">'
            . $parentHtml . $nameHtml . $addrHtml . $contactHtml
            . '</div>';
    }

    public function renderGlobalFooterHtml(array $cfg): string
    {
        $align = $cfg['footer_align'] ?? 'right';
        $placeDate = ! empty($cfg['footer_place_date']) ? e($cfg['footer_place_date']) . '<br>' : '';
        $title = ! empty($cfg['footer_title']) ? e($cfg['footer_title']) . '<br>' : '';
        $role = ! empty($cfg['footer_signer_role']) ? '<strong>' . e($cfg['footer_signer_role']) . '</strong>' : '';
        $name = ! empty($cfg['footer_signer_name'])
            ? '<div style="margin-top:52px;"><strong><u>' . e($cfg['footer_signer_name']) . '</u></strong></div>'
            : '<div style="margin-top:46px;"></div>';

        if ($align === 'two_column') {
            $leftTitle = ! empty($cfg['footer_left_title']) ? e($cfg['footer_left_title']) . '<br>' : '';
            $leftRole = ! empty($cfg['footer_left_role']) ? '<strong>' . e($cfg['footer_left_role']) . '</strong>' : '';
            $leftName = ! empty($cfg['footer_left_name'])
                ? '<div style="margin-top:52px;"><strong><u>' . e($cfg['footer_left_name']) . '</u></strong></div>'
                : '<div style="margin-top:46px;"></div>';

            $block = '<table style="width:100%;margin-top:28px;border-collapse:collapse;"><tr>'
                . '<td style="width:50%;text-align:center;vertical-align:top;">' . $leftTitle . $leftRole . $leftName . '</td>'
                . '<td style="width:50%;text-align:center;vertical-align:top;">' . $placeDate . $title . $role . $name . '</td>'
                . '</tr></table>';
        } elseif ($align === 'right' && ($cfg['qr_position'] ?? 'beside_ttd') === 'beside_ttd') {
            $block = '<table style="width:100%;margin-top:28px;border-collapse:collapse;"><tr>'
                . '<td style="width:54%;vertical-align:bottom;text-align:left;padding-right:12px;"><div class="qr-inline-slot"></div></td>'
                . '<td style="width:46%;vertical-align:top;text-align:center;">'
                . '<p style="margin:0;">' . $placeDate . $title . $role . '</p>' . $name
                . '</td>'
                . '</tr></table>';
        } else {
            $cssAlign = in_array($align, ['left', 'center', 'right'], true) ? $align : 'right';
            $block = '<div style="margin-top:28px;text-align:' . $cssAlign . ';">'
                . '<p style="margin:0;">' . $placeDate . $title . $role . '</p>' . $name
                . '</div>';
        }

        if (! empty($cfg['footer_note'])) {
            $block .= '<div style="margin-top:18px;padding-top:6px;border-top:1px solid #cbd5e1;font-size:10px;color:#64748b;text-align:center;">'
                . e($cfg['footer_note'])
                . '</div>';
        }

        return $block;
    }

    public function formatHijriDate(\DateTimeInterface $date): string
    {
        $d = (int) $date->format('j');
        $m = (int) $date->format('n');
        $y = (int) $date->format('Y');

        if ($m < 3) {
            $y--;
            $m += 12;
        }
        $a = intdiv($y, 100);
        $b = 2 - $a + intdiv($a, 4);
        if ($y < 1583) {
            $b = 0;
        }
        $jd = (int) floor(365.25 * ($y + 4716)) + (int) floor(30.6001 * ($m + 1)) + $d + $b - 1524;

        $z = $jd - 1948439 + 10632;
        $n = intdiv($z - 1, 10631);
        $z = $z - 10631 * $n + 354;
        $j = intdiv(10985 - $z, 5316) * intdiv(50 * $z, 17719) + intdiv($z, 5670) * intdiv(43 * $z, 15238);
        $z = $z - intdiv(30 - $j, 15) * intdiv(17719 * $j, 50) - intdiv($j, 16) * intdiv(15238 * $j, 43) + 29;
        $hMonth = intdiv(24 * $z, 709);
        $hDay = $z - intdiv(709 * $hMonth, 24);
        $hYear = 30 * $n + $j - 30;

        $months = [
            1 => 'Muharram',
            2 => 'Safar',
            3 => 'Rabiul Awal',
            4 => 'Rabiul Akhir',
            5 => 'Jumadil Awal',
            6 => 'Jumadil Akhir',
            7 => 'Rajab',
            8 => 'Syaban',
            9 => 'Ramadan',
            10 => 'Syawal',
            11 => 'Dzulkaidah',
            12 => 'Dzulhijjah',
        ];

        return $hDay . ' ' . ($months[$hMonth] ?? '') . ' ' . $hYear . ' H';
    }

    public function renderBodyHtml(Correspondence $letter, ?LetterTemplate $template = null, ?string $rawContent = null, array $options = []): string
    {
        $template = $template ?: $letter->template ?: LetterTemplate::where('is_active', true)->first();
        $cfg = $this->getLetterheadConfig();

        $nomor = $letter->letter_number ?: '[DRAFT — NOMOR TERKUNCI SAAT APPROVED]';
        $dateObj = $letter->letter_date ?? now();
        $tanggal = $dateObj->locale('id')->translatedFormat('d F Y');
        $tanggalHijriah = $this->formatHijriDate($dateObj);

        $city = trim((string) ($cfg['city'] ?? ''));
        if ($city === '' && ! empty($cfg['footer_place_date']) && str_contains((string) $cfg['footer_place_date'], ',')) {
            $candidate = trim(explode(',', (string) $cfg['footer_place_date'], 2)[0]);
            if (! str_contains($candidate, '{{')) {
                $city = $candidate;
            }
        }
        $prefixCity = $city !== '' ? e($city) . ', ' : '';
        $hijriPart = ! empty($cfg['underline_hijri_date'])
            ? '<u>' . e($tanggalHijriah) . '</u>'
            : e($tanggalHijriah);
        $kotaTanggalKanan = ! empty($cfg['show_hijri_date'])
            ? $prefixCity . $hijriPart . '<br>' . e($tanggal) . ' M'
            : $prefixCity . e($tanggal);

        $cName = trim((string) ($letter->contact?->name ?? ''));
        $cOrg = trim((string) ($letter->contact?->organization ?? ''));
        $penerima = $cOrg ?: ($cName ?: 'Pihak Terkait');
        if ($cName !== '' && $cOrg !== '' && mb_strtolower($cName) !== mb_strtolower($cOrg)) {
            $penerimaBlok = '<strong>' . e($cName) . '</strong><br><strong>' . e($cOrg) . '</strong>';
        } elseif ($cName !== '' || $cOrg !== '') {
            $penerimaBlok = '<strong>' . e($cName ?: $cOrg) . '</strong>';
        } else {
            $penerimaBlok = '<strong>Pihak Terkait</strong>';
        }

        $lampiran = trim((string) ($options['lampiran'] ?? '')) ?: '-';
        $nomorHtml = ! empty($cfg['underline_letter_number']) ? '<u>' . e($nomor) . '</u>' : e($nomor);
        $perihal = ! empty($cfg['underline_subject']) ? '<u>' . e($letter->subject) . '</u>' : e($letter->subject);
        $contentIsHtml = (bool) ($options['content_is_html'] ?? false);

        if ($rawContent !== null) {
            $isi = $contentIsHtml
                ? $this->sanitizeHtml((string) $rawContent)
                : nl2br(e($rawContent));
        } else {
            $isi = $letter->body_html
                ? $this->sanitizeHtml($letter->body_html)
                : nl2br(e((string) $letter->summary));
        }

        $showHeader = array_key_exists('show_header', $options) && $options['show_header'] !== null
            ? (bool) $options['show_header']
            : (($cfg['show_header'] ?? true) && ($template?->show_header ?? true));

        $showFooter = array_key_exists('show_footer', $options) && $options['show_footer'] !== null
            ? (bool) $options['show_footer']
            : (($cfg['show_footer'] ?? true) && ($template?->show_footer ?? true));

        $headerHtml = '';
        if ($showHeader) {
            $headerHtml = ($template && ! $template->use_global_header && $template->header_html)
                ? (string) $template->header_html
                : $this->renderGlobalHeaderHtml($cfg);
        }

        $placeholders = [
            '{{nomor_surat}}',
            '{{lampiran}}',
            '{{tanggal}}',
            '{{tanggal_hijriah}}',
            '{{kota}}',
            '{{kota_tanggal_kanan}}',
            '{{penerima}}',
            '{{penerima_nama}}',
            '{{penerima_instansi}}',
            '{{penerima_blok}}',
            '{{perihal}}',
            '{{isi_surat}}',
        ];
        $replacements = [
            $nomorHtml,
            e($lampiran),
            e($tanggal),
            $hijriPart,
            e($city),
            $kotaTanggalKanan,
            e($penerima),
            e($cName ?: $penerima),
            e($cOrg ?: $penerima),
            $penerimaBlok,
            $perihal,
            $isi,
        ];

        if (! $template) {
            $body = '<p><strong>Nomor:</strong> ' . $nomorHtml . '</p><p><strong>Perihal:</strong> ' . $perihal . '</p><div>' . $isi . '</div>';
            $footerHtml = $showFooter ? $this->renderGlobalFooterHtml($cfg) : '';
        } else {
            $body = str_replace($placeholders, $replacements, $template->body_template);
            $footerHtml = '';
            if ($showFooter) {
                $footerHtml = (! $template->use_global_footer && $template->footer_html)
                    ? (string) $template->footer_html
                    : $this->renderGlobalFooterHtml($cfg);
            }
        }

        $combined = str_replace(
            array_slice($placeholders, 0, -1),
            array_slice($replacements, 0, -1),
            $headerHtml . $body . $footerHtml
        );

        return $this->sanitizeHtml($combined);
    }

    public function sanitizeHtml(string $html): string
    {
        // Strip active script/embed/frame/style tags and inline event handlers
        $clean = preg_replace('/<\s*(script|iframe|object|embed|form|link|meta|style)[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $html) ?? '';
        $clean = preg_replace('/<\s*(script|iframe|object|embed|form|link|meta|style)[^>]*\/?>/is', '', $clean) ?? '';
        $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/is', '', $clean) ?? '';
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/is', '$1="#"', $clean) ?? '';
        $clean = preg_replace('/expression\s*\([^)]*\)/i', '', $clean) ?? '';

        return $clean;
    }

    public function generatePdf(Correspondence $letter, bool $withQr = false): string
    {
        $htmlContent = $letter->body_html ?: $this->renderBodyHtml($letter);
        $bottomQrDataUri = null;
        $verifyUrl = null;

        if ($withQr && $letter->verification_token) {
            $verifyUrl = rtrim((string) config('app.url'), '/') . '/verify/' . $letter->verification_token;
            $options = new QROptions([
                'outputInterface' => QRGdImagePNG::class,
                'eccLevel' => EccLevel::M,
                'scale' => 4,
            ]);
            $qrDataUri = (new QRCode($options))->render($verifyUrl);

            if (str_contains($htmlContent, '<div class="qr-inline-slot"></div>')) {
                $inlineQrHtml = '<table style="border-collapse:collapse;border:1px solid #cbd5e1;background:#f8fafc;"><tr>'
                    . '<td style="padding:5px;vertical-align:middle;"><img src="' . $qrDataUri . '" style="width:68px;height:68px;display:block;" alt="QR Verifikasi" /></td>'
                    . '<td style="padding:5px 8px 5px 4px;vertical-align:middle;font-size:8.5px;line-height:1.35;color:#334155;">'
                    . '<strong style="color:#0f172a;">Dokumen Terverifikasi Elektronik</strong><br>'
                    . 'No: ' . e((string) $letter->letter_number) . '<br>'
                    . '<span style="color:#0284c7;">' . e($verifyUrl) . '</span>'
                    . '</td></tr></table>';
                $htmlContent = str_replace('<div class="qr-inline-slot"></div>', $inlineQrHtml, $htmlContent);
            } else {
                $bottomQrDataUri = $qrDataUri;
            }
        }

        $pdf = Pdf::loadView('pdf.outgoing_letter', [
            'letter' => $letter,
            'htmlContent' => $htmlContent,
            'qrDataUri' => $bottomQrDataUri,
            'verifyUrl' => $verifyUrl,
        ])->setPaper('a4', 'portrait');

        $disk = config('correspondence.storage_disk', 'private');
        $filename = 'outgoing/' . now()->format('Y/m') . '/letter-' . $letter->id . '-' . ($withQr ? 'final' : 'draft') . '.pdf';
        Storage::disk($disk)->put($filename, $pdf->output());

        $letter->update(['file_path' => $filename]);

        return $filename;
    }
}
