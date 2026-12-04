<?php

namespace App\Services;

use App\Models\Correspondence;
use App\Models\LetterTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Storage;

class OutgoingPdfService
{
    public function renderBodyHtml(Correspondence $letter, ?LetterTemplate $template = null, ?string $rawContent = null): string
    {
        $template = $template ?: $letter->template ?: LetterTemplate::where('is_active', true)->first();

        $nomor = $letter->letter_number ?: '[DRAFT — NOMOR TERKUNCI SAAT APPROVED]';
        $tanggal = ($letter->letter_date ?? now())->locale('id')->translatedFormat('d F Y');
        $penerima = $letter->contact?->organization ?: $letter->contact?->name ?: 'Pihak Terkait';
        $perihal = e($letter->subject);
        $isi = $rawContent !== null
            ? nl2br(e($rawContent))
            : ($letter->body_html ? $this->sanitizeHtml($letter->body_html) : nl2br(e((string) $letter->summary)));

        if (! $template) {
            return "<p><strong>Nomor:</strong> " . e($nomor) . "</p><p><strong>Perihal:</strong> {$perihal}</p><div>{$isi}</div>";
        }

        $body = str_replace(
            ['{{nomor_surat}}', '{{tanggal}}', '{{penerima}}', '{{perihal}}', '{{isi_surat}}'],
            [e($nomor), e($tanggal), e($penerima), $perihal, $isi],
            $template->body_template
        );

        return $this->sanitizeHtml(($template->header_html ?? '') . $body . ($template->footer_html ?? ''));
    }

    public function sanitizeHtml(string $html): string
    {
        // Strip active script/embed/frame tags and inline event handlers
        $clean = preg_replace('/<\s*(script|iframe|object|embed|form|link|meta)[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $html) ?? '';
        $clean = preg_replace('/<\s*(script|iframe|object|embed|form|link|meta)[^>]*\/?>/is', '', $clean) ?? '';
        $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/is', '', $clean) ?? '';
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/is', '$1="#"', $clean) ?? '';

        return $clean;
    }

    public function generatePdf(Correspondence $letter, bool $withQr = false): string
    {
        $htmlContent = $letter->body_html ?: $this->renderBodyHtml($letter);
        $qrSvgDataUri = null;
        $verifyUrl = null;

        if ($withQr && $letter->verification_token) {
            $verifyUrl = rtrim((string) config('app.url'), '/') . '/verify/' . $letter->verification_token;
            $options = new QROptions([
                'outputInterface' => QRGdImagePNG::class,
                'eccLevel' => EccLevel::M,
                'scale' => 4,
            ]);
            $qrSvgDataUri = (new QRCode($options))->render($verifyUrl);
        }

        $pdf = Pdf::loadView('pdf.outgoing_letter', [
            'letter' => $letter,
            'htmlContent' => $htmlContent,
            'qrDataUri' => $qrSvgDataUri,
            'verifyUrl' => $verifyUrl,
        ])->setPaper('a4', 'portrait');

        $disk = config('correspondence.storage_disk', 'private');
        $filename = 'outgoing/' . now()->format('Y/m') . '/letter-' . $letter->id . '-' . ($withQr ? 'final' : 'draft') . '.pdf';
        Storage::disk($disk)->put($filename, $pdf->output());

        $letter->update(['file_path' => $filename]);

        return $filename;
    }
}
