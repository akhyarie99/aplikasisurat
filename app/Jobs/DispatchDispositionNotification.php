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
        $recipientGreeting = trim($pic->name . ($pic->position ? " ({$pic->position})" : ''));
        $brandFooter = NotificationService::messageFooter();
        $agendaNo = $letter->agenda_number ?: '-';

        $notesLineWa = $disposition->notes ? "• *Catatan:* {$disposition->notes}\n" : '';
        $notesLineEmail = $disposition->notes ? "Catatan      : {$disposition->notes}\n" : '';

        $body = "*DISPOSISI SURAT MASUK*\n\n"
            . "Yth. {$recipientGreeting},\n\n"
            . "Anda menerima tugas disposisi surat dengan rincian sebagai berikut:\n\n"
            . "• *No. Agenda:* {$agendaNo}\n"
            . "• *Perihal:* {$letter->subject}\n"
            . "• *Dari:* {$fromName}\n"
            . "• *Instruksi:* {$disposition->instruction_type}\n"
            . $notesLineWa
            . "• *Tenggat:* {$dueLabel}\n\n"
            . "_Silakan balas dengan angka pilihan di bawah ini untuk memperbarui status:_";

        $emailBody = "Yth. {$recipientGreeting},\n\n"
            . "Anda menerima tugas disposisi surat dengan rincian sebagai berikut:\n\n"
            . "No. Agenda   : {$agendaNo}\n"
            . "Perihal      : {$letter->subject}\n"
            . "Dari         : {$fromName}\n"
            . "Instruksi    : {$disposition->instruction_type}\n"
            . $notesLineEmail
            . "Tenggat      : {$dueLabel}\n\n"
            . "Silakan membuka tautan di bawah ini untuk meninjau dan menindaklanjuti disposisi.";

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
                        'filename' => str_replace('/', '-', (string) $agendaNo) . '.pdf',
                        'mimetype' => 'application/pdf',
                        'caption' => "Lampiran Disposisi ({$agendaNo})\nPerihal: {$letter->subject}",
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
                    'footer' => $brandFooter,
                    'buttons' => [
                        ['id' => "disp_ack_{$disposition->id}", 'text' => 'Terima Disposisi'],
                        ['id' => "disp_done_{$disposition->id}", 'text' => 'Tandai Selesai'],
                        ['id' => "disp_pdf_{$disposition->id}", 'text' => 'Unduh Berkas PDF'],
                    ],
                ],
                $letter->id,
                "wa:disp_btn:{$disposition->id}:{$pic->id}",
                $pic->email ? [
                    'to' => $pic->email,
                    'subject' => "Disposisi Surat ({$agendaNo}) — {$letter->subject}",
                    'body' => $emailBody,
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
                "Disposisi Surat ({$agendaNo}) — {$letter->subject}",
                $emailBody,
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
