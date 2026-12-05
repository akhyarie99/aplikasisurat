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
            'show_logo' => true,
            'logo_filename' => $brandLogo,
            'org_parent' => '',
            'org_name' => $brandName,
            'address_line' => 'Jl. Merdeka Utama No. 10, Pusat 10110 | Telp: (021) 555-0199',
            'contact_line' => 'E-mail: sekretariat@surat.local',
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

    public function renderBodyHtml(Correspondence $letter, ?LetterTemplate $template = null, ?string $rawContent = null, array $options = []): string
    {
        $template = $template ?: $letter->template ?: LetterTemplate::where('is_active', true)->first();
        $cfg = $this->getLetterheadConfig();

        $nomor = $letter->letter_number ?: '[DRAFT — NOMOR TERKUNCI SAAT APPROVED]';
        $tanggal = ($letter->letter_date ?? now())->locale('id')->translatedFormat('d F Y');
        $penerima = $letter->contact?->organization ?: $letter->contact?->name ?: 'Pihak Terkait';
        $perihal = e($letter->subject);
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

        if (! $template) {
            $body = '<p><strong>Nomor:</strong> ' . e($nomor) . '</p><p><strong>Perihal:</strong> ' . $perihal . '</p><div>' . $isi . '</div>';
            $footerHtml = $showFooter ? $this->renderGlobalFooterHtml($cfg) : '';
        } else {
            $body = str_replace(
                ['{{nomor_surat}}', '{{tanggal}}', '{{penerima}}', '{{perihal}}', '{{isi_surat}}'],
                [e($nomor), e($tanggal), e($penerima), $perihal, $isi],
                $template->body_template
            );
            $footerHtml = '';
            if ($showFooter) {
                $footerHtml = (! $template->use_global_footer && $template->footer_html)
                    ? (string) $template->footer_html
                    : $this->renderGlobalFooterHtml($cfg);
            }
        }

        $combined = str_replace(
            ['{{nomor_surat}}', '{{tanggal}}', '{{penerima}}', '{{perihal}}'],
            [e($nomor), e($tanggal), e($penerima), $perihal],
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
