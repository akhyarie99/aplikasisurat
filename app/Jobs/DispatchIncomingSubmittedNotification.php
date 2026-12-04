<?php

namespace App\Jobs;

use App\Models\Correspondence;
use App\Models\MagicLink;
use App\Models\User;
use App\Services\MagicLinkService;
use App\Services\NotificationService;
use App\Services\SignedUrlService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DispatchIncomingSubmittedNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $correspondenceId) {}

    public function handle(
        NotificationService $notifications,
        SignedUrlService $signedUrls,
        MagicLinkService $magicLinks
    ): void {
        $letter = Correspondence::with(['contact', 'targetLeader', 'watcherUnits'])
            ->find($this->correspondenceId);

        if (! $letter) {
            return;
        }

        $leader = $letter->targetLeader ?: User::where('role', User::ROLE_PIMPINAN)->where('is_active', true)->first();
        if (! $leader) {
            return;
        }

        $magicUrl = $magicLinks->createFor($leader, $letter, MagicLink::PURPOSE_DISPOSITION);
        $senderName = $letter->contact?->organization ?: $letter->contact?->name ?: 'Eksternal';
        $unitNames = $letter->watcherUnits->pluck('name')->implode(', ') ?: '-';

        $emailBody = "Surat masuk baru menunggu disposisi Anda.\n"
            . "No. Agenda: {$letter->agenda_number}\n"
            . "Pengirim: {$senderName}\n"
            . "Perihal: {$letter->subject}\n"
            . "Sifat: " . strtoupper($letter->priority) . "\n"
            . "Unit Terkait: {$unitNames}";

        // Security rule: NEVER send document attachment via WA/Email if priority is rahasia
        $isConfidential = $letter->isConfidential();

        if ($leader->phone) {
            if ($isConfidential) {
                $notifications->queueWa(
                    $leader->phone,
                    'incoming.submitted.confidential',
                    'text',
                    [
                        'body' => "🔒 *SURAT RAHASIA MENUNGGU DISPOSISI*\nNo. Agenda: {$letter->agenda_number}\nPerihal: {$letter->subject}\n\nDemi keamanan, lampiran tidak dikirim via WhatsApp. Silakan login atau buka Magic Link:\n{$magicUrl}",
                    ],
                    $letter->id,
                    "wa:submitted:{$letter->id}:{$leader->id}:confidential",
                    $leader->email ? [
                        'to' => $leader->email,
                        'subject' => "[RAHASIA] Surat Masuk {$letter->agenda_number}",
                        'body' => $emailBody,
                        'action_url' => $magicUrl,
                        'action_label' => 'Buka & Disposisi Surat',
                    ] : null
                );
            } else {
                if ($letter->file_path) {
                    $signedPdfUrl = $signedUrls->forCorrespondence($letter, 15);
                    $filename = str_replace('/', '-', (string) $letter->agenda_number) . '.pdf';
                    $notifications->queueWa(
                        $leader->phone,
                        'incoming.submitted.document',
                        'document',
                        [
                            'url' => $signedPdfUrl,
                            'filename' => $filename,
                            'mimetype' => 'application/pdf',
                            'caption' => "📄 Lampiran Surat Masuk: {$letter->subject} (Sifat: " . ucfirst($letter->priority) . ")",
                        ],
                        $letter->id,
                        "wa:submitted_doc:{$letter->id}:{$leader->id}"
                    );
                }

                $body = "📥 *SURAT MASUK MENUNGGU DISPOSISI*\n"
                    . "No. Agenda: {$letter->agenda_number}\n"
                    . "Pengirim: {$senderName}\n"
                    . "Perihal: {$letter->subject}\n"
                    . "Unit Terkait: {$unitNames}\n\n"
                    . "👉 Buka & Disposisi Cepat (Magic Link):\n{$magicUrl}";

                $notifications->queueWa(
                    $leader->phone,
                    'incoming.submitted.buttons',
                    'buttons',
                    [
                        'body' => $body,
                        'footer' => 'E-Correspondence System',
                        'buttons' => [
                            ['id' => "lead_ack_{$letter->id}", 'text' => '👀 Sudah Dibaca'],
                            ['id' => "lead_fwd_{$letter->id}", 'text' => '➡️ Teruskan ke Unit'],
                            ['id' => "lead_arch_{$letter->id}", 'text' => '🗄️ Cukup Arsipkan'],
                        ],
                    ],
                    $letter->id,
                    "wa:submitted_btn:{$letter->id}:{$leader->id}",
                    $leader->email ? [
                        'to' => $leader->email,
                        'subject' => "Surat Masuk Menunggu Disposisi: {$letter->agenda_number}",
                        'body' => $emailBody,
                        'action_url' => $magicUrl,
                        'action_label' => 'Buka & Disposisi Cepat',
                    ] : null,
                    false,
                    false,
                    2 // 2 second stagger after document
                );
            }
        }

        if ($leader->email) {
            $notifications->queueEmail(
                $leader->email,
                'incoming.submitted.email',
                ($isConfidential ? '[RAHASIA] ' : '') . "Surat Masuk {$letter->agenda_number} — {$letter->subject}",
                $emailBody,
                $letter->id,
                "email:submitted:{$letter->id}:{$leader->id}",
                $magicUrl,
                'Buka & Disposisi Cepat',
                $isConfidential ? null : $letter->file_path,
                $letter->agenda_number ? str_replace('/', '-', $letter->agenda_number) . '.pdf' : 'surat.pdf'
            );
        }
    }
}
