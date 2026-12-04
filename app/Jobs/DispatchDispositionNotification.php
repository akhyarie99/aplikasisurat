<?php

namespace App\Jobs;

use App\Models\Disposition;
use App\Services\NotificationService;
use App\Services\SignedUrlService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DispatchDispositionNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $dispositionId) {}

    public function handle(NotificationService $notifications, SignedUrlService $signedUrls): void
    {
        $disposition = Disposition::with(['correspondence', 'fromUser', 'toUser', 'toUnit.headUser'])
            ->find($this->dispositionId);

        if (! $disposition || ! $disposition->correspondence) {
            return;
        }

        $letter = $disposition->correspondence;
        $pic = $disposition->toUser ?: $disposition->toUnit?->headUser;
        if (! $pic) {
            return;
        }

        $dueLabel = $disposition->due_at
            ? $disposition->due_at->timezone('Asia/Jakarta')->format('d M Y (H:i') . ' WIB)'
            : 'Sesuai SLA';
        $fromName = $disposition->fromUser?->name ?? 'Pimpinan';

        $body = "📌 *DISPOSISI BARU*\n"
            . "No. Agenda: {$letter->agenda_number}\n"
            . "Perihal: {$letter->subject}\n"
            . "Dari: {$fromName}\n"
            . "Instruksi: {$disposition->instruction_type}\n"
            . ($disposition->notes ? "Catatan: {$disposition->notes}\n" : '')
            . "Tenggat: {$dueLabel}";

        $appUrl = rtrim((string) config('app.url'), '/') . '/dispositions';

        if ($pic->phone) {
            // Send PDF document unless letter is Rahasia
            if (! $letter->isConfidential() && $letter->file_path) {
                $signedUrl = $signedUrls->forCorrespondence($letter, 15);
                $notifications->queueWa(
                    $pic->phone,
                    'disposition.assigned.document',
                    'document',
                    [
                        'url' => $signedUrl,
                        'filename' => str_replace('/', '-', (string) $letter->agenda_number) . '.pdf',
                        'mimetype' => 'application/pdf',
                        'caption' => "📄 Lampiran Disposisi: {$letter->subject}",
                    ],
                    $letter->id,
                    "wa:disp_doc:{$disposition->id}:{$pic->id}"
                );
            }

            $notifications->queueWa(
                $pic->phone,
                'disposition.assigned.buttons',
                'buttons',
                [
                    'body' => $body,
                    'footer' => 'E-Correspondence System',
                    'buttons' => [
                        ['id' => "disp_ack_{$disposition->id}", 'text' => '✅ Terima Disposisi'],
                        ['id' => "disp_done_{$disposition->id}", 'text' => '🏁 Tandai Selesai'],
                        ['id' => "disp_pdf_{$disposition->id}", 'text' => '📄 Minta File PDF'],
                    ],
                ],
                $letter->id,
                "wa:disp_btn:{$disposition->id}:{$pic->id}",
                $pic->email ? [
                    'to' => $pic->email,
                    'subject' => "Disposisi Baru: {$letter->agenda_number} — {$letter->subject}",
                    'body' => $body,
                    'action_url' => $appUrl,
                    'action_label' => 'Buka Daftar Disposisi',
                ] : null,
                false,
                false,
                2
            );
        }

        if ($pic->email) {
            $notifications->queueEmail(
                $pic->email,
                'disposition.assigned.email',
                "Disposisi Baru: {$letter->agenda_number} — {$letter->subject}",
                $body,
                $letter->id,
                "email:disp:{$disposition->id}:{$pic->id}",
                $appUrl,
                'Buka Disposisi',
                $letter->isConfidential() ? null : $letter->file_path,
                'surat-disposisi.pdf'
            );
        }
    }
}
