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
        $agendaNo = $letter->agenda_number ?: '-';
        $priorityLabel = match ($letter->priority) {
            'segera' => 'Segera',
            'penting' => 'Penting',
            'rahasia' => 'Rahasia',
            default => 'Biasa',
        };
        $leaderGreeting = trim($leader->name . ($leader->position ? " ({$leader->position})" : ''));
        $brandFooter = NotificationService::messageFooter();

        $emailBody = "Yth. {$leaderGreeting},\n\n"
            . "Terdapat surat masuk baru yang memerlukan arahan dan disposisi Bapak/Ibu:\n\n"
            . "No. Agenda   : {$agendaNo}\n"
            . "Pengirim     : {$senderName}\n"
            . "Perihal      : {$letter->subject}\n"
            . "Sifat        : {$priorityLabel}\n"
            . "Unit Terkait : {$unitNames}\n\n"
            . "Silakan membuka tautan di bawah ini untuk meninjau dan memberikan disposisi.";

        // Security rule: NEVER send document attachment via WA/Email if priority is rahasia
        $isConfidential = $letter->isConfidential();

        if ($leader->phone) {
            if ($isConfidential) {
                $confidentialBody = "*PEMBERITAHUAN SURAT RAHASIA*\n"
                    . "_Menunggu Disposisi Pimpinan_\n\n"
                    . "Yth. {$leaderGreeting},\n\n"
                    . "Terdapat surat masuk bersifat *RAHASIA* yang memerlukan disposisi Bapak/Ibu:\n\n"
                    . "• *No. Agenda:* {$agendaNo}\n"
                    . "• *Pengirim:* {$senderName}\n"
                    . "• *Perihal:* {$letter->subject}\n"
                    . "• *Unit Terkait:* {$unitNames}\n\n"
                    . "_Demi menjaga kerahasiaan dokumen, berkas lampiran tidak dikirimkan melalui WhatsApp._\n"
                    . "*Tautan Akses Aman:*\n{$magicUrl}\n\n"
                    . $brandFooter;

                $notifications->queueWa(
                    $leader->phone,
                    'incoming.submitted.confidential',
                    'text',
                    [
                        'body' => $confidentialBody,
                    ],
                    $letter->id,
                    "wa:submitted:{$letter->id}:{$leader->id}:confidential",
                    $leader->email ? [
                        'to' => $leader->email,
                        'subject' => "[RAHASIA] Permintaan Disposisi Surat Masuk ({$agendaNo})",
                        'body' => $emailBody,
                        'action_url' => $magicUrl,
                        'action_label' => 'Buka & Disposisi Surat',
                    ] : null
                );
            } else {
                if ($letter->file_path) {
                    $signedPdfUrl = $signedUrls->forCorrespondence($letter, 15);
                    $filename = str_replace('/', '-', (string) $agendaNo) . '.pdf';
                    $notifications->queueWa(
                        $leader->phone,
                        'incoming.submitted.document',
                        'document',
                        [
                            'url' => $signedPdfUrl,
                            'filename' => $filename,
                            'mimetype' => 'application/pdf',
                            'caption' => "Lampiran Surat Masuk ({$agendaNo})\nPerihal: {$letter->subject}\nSifat: {$priorityLabel}",
                        ],
                        $letter->id,
                        "wa:submitted_doc:{$letter->id}:{$leader->id}"
                    );
                }

                $body = "*PEMBERITAHUAN SURAT MASUK*\n"
                    . "_Menunggu Disposisi Pimpinan_\n\n"
                    . "Yth. {$leaderGreeting},\n\n"
                    . "Terdapat surat masuk baru yang memerlukan arahan dan disposisi Bapak/Ibu:\n\n"
                    . "• *No. Agenda:* {$agendaNo}\n"
                    . "• *Pengirim:* {$senderName}\n"
                    . "• *Perihal:* {$letter->subject}\n"
                    . "• *Sifat:* {$priorityLabel}\n"
                    . "• *Unit Terkait:* {$unitNames}\n\n"
                    . "*Tautan Disposisi Cepat:*\n{$magicUrl}\n\n"
                    . "_Atau balas pesan ini dengan angka pilihan berikut:_";

                $notifications->queueWa(
                    $leader->phone,
                    'incoming.submitted.buttons',
                    'buttons',
                    [
                        'body' => $body,
                        'footer' => $brandFooter,
                        'buttons' => [
                            ['id' => "lead_ack_{$letter->id}", 'text' => 'Sudah Dibaca'],
                            ['id' => "lead_fwd_{$letter->id}", 'text' => 'Teruskan ke Unit'],
                            ['id' => "lead_arch_{$letter->id}", 'text' => 'Arsipkan Surat'],
                        ],
                    ],
                    $letter->id,
                    "wa:submitted_btn:{$letter->id}:{$leader->id}",
                    $leader->email ? [
                        'to' => $leader->email,
                        'subject' => "Permintaan Disposisi Surat Masuk: {$agendaNo}",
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
