<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\FollowUp;
use App\Models\User;
use App\Models\WaWebhookEvent;
use App\Services\AuditService;
use App\Services\DispositionService;
use App\Services\NotificationService;
use App\Services\SignedUrlService;
use App\Support\PhoneHelper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessWaWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $webhookEventId) {}

    public function handle(
        DispositionService $dispositionService,
        NotificationService $notifications,
        SignedUrlService $signedUrls
    ): void {
        $event = WaWebhookEvent::find($this->webhookEventId);
        if (! $event || $event->processing_status === 'processed') {
            return;
        }

        try {
            $payload = $event->raw_payload ?? [];
            $data = $payload['data'] ?? [];
            $phone = PhoneHelper::normalize($data['contact']['phone'] ?? $event->sender_phone ?? '');
            $message = $data['message'] ?? [];
            $buttonId = $message['button_id'] ?? $message['selected_button_id'] ?? $data['button_id'] ?? null;
            $content = trim((string) ($message['content'] ?? $message['text'] ?? ''));
            $messageId = $message['id'] ?? $message['message_id'] ?? null;

            $actionToken = $buttonId ?: $content;
            $handled = false;
            $confirmationText = null;

            // 1. Leader button actions: lead_ack_{id}, lead_fwd_{id}, lead_arch_{id}
            if (preg_match('/^(lead_ack|lead_fwd|lead_arch)_(\d+)$/', $actionToken, $m)) {
                $letter = Correspondence::with(['watcherUnits.headUser', 'targetLeader'])->find((int) $m[2]);
                $actor = User::where('phone', $phone)->first() ?: $letter?->targetLeader;

                if ($letter && $actor) {
                    if ($m[1] === 'lead_ack') {
                        $updates = ['leader_read_at' => $letter->leader_read_at ?? now()];
                        if ($letter->status === Correspondence::STATUS_SUBMITTED_TO_LEADER) {
                            $updates['status'] = Correspondence::STATUS_READ_BY_LEADER;
                        }
                        $letter->update($updates);
                        AuditService::log('correspondence.read_by_leader', $letter, null, ['via' => 'wa_webhook'], $actor->id);
                        $confirmationText = "Konfirmasi: Surat {$letter->agenda_number} telah ditandai *Sudah Dibaca*.";
                        $handled = true;
                    } elseif ($m[1] === 'lead_fwd') {
                        $targets = $letter->watcherUnits->map(fn ($u) => [
                            'to_unit_id' => $u->id,
                            'to_user_id' => $u->head_user_id,
                        ])->values()->all();

                        if ($targets === []) {
                            $fallbackPic = User::where('role', User::ROLE_UNIT_USER)->where('is_active', true)->first();
                            if ($fallbackPic) {
                                $targets = [['to_unit_id' => $fallbackPic->unit_id, 'to_user_id' => $fallbackPic->id]];
                            }
                        }

                        if ($targets !== []) {
                            $dispositionService->createDispositions(
                                $letter,
                                $actor,
                                $targets,
                                'Tindak Lanjuti',
                                'Diteruskan cepat melalui WhatsApp Pimpinan'
                            );
                        }
                        $confirmationText = "Konfirmasi: Surat {$letter->agenda_number} berhasil didisposisikan ke unit terkait.";
                        $handled = true;
                    } elseif ($m[1] === 'lead_arch') {
                        $letter->update([
                            'status' => Correspondence::STATUS_ARCHIVED,
                            'archived_at' => now(),
                        ]);
                        AuditService::log('correspondence.archived', $letter, null, ['via' => 'wa_webhook'], $actor->id);
                        $confirmationText = "Konfirmasi: Surat {$letter->agenda_number} telah diarsipkan.";
                        $handled = true;
                    }
                }
            }

            // 2. PIC button actions: disp_ack_{id}, disp_done_{id}, disp_pdf_{id}
            if (! $handled && preg_match('/^(disp_ack|disp_done|disp_pdf)_(\d+)$/', $actionToken, $m)) {
                $disposition = Disposition::with(['correspondence', 'toUser'])->find((int) $m[2]);
                $actor = User::where('phone', $phone)->first() ?: $disposition?->toUser;

                if ($disposition && $actor) {
                    if ($m[1] === 'disp_ack') {
                        $dispositionService->acknowledge($disposition, $actor);
                        $confirmationText = "Konfirmasi: Disposisi #{$disposition->id} telah diterima.";
                        $handled = true;
                    } elseif ($m[1] === 'disp_done') {
                        $dispositionService->recordFollowUp(
                            $disposition,
                            $actor,
                            'Diselesaikan melalui tombol cepat WhatsApp.',
                            100,
                            null,
                            null,
                            FollowUp::SOURCE_WA_WEBHOOK
                        );
                        $confirmationText = "Konfirmasi: Disposisi #{$disposition->id} telah ditandai *Selesai*.";
                        $handled = true;
                    } elseif ($m[1] === 'disp_pdf') {
                        $letter = $disposition->correspondence;
                        if ($letter && ! $letter->isConfidential() && $letter->file_path && $phone) {
                            $url = $signedUrls->forCorrespondence($letter, 15);
                            $notifications->queueWa(
                                $phone,
                                'webhook.disp_pdf',
                                'document',
                                [
                                    'url' => $url,
                                    'filename' => str_replace('/', '-', (string) $letter->agenda_number) . '.pdf',
                                    'mimetype' => 'application/pdf',
                                    'caption' => "Berkas Surat {$letter->agenda_number}",
                                ],
                                $letter->id
                            );
                        } elseif ($letter && $letter->isConfidential() && $phone) {
                            $confirmationText = 'Dokumen bersifat Rahasia tidak dapat dikirim melalui WhatsApp. Silakan akses secara aman melalui aplikasi web.';
                        }
                        $handled = true;
                    }
                }
            }

            // 3. Text command: SELESAI #<no_agenda> <catatan>
            if (! $handled && preg_match('/^SELESAI\s+#([A-Za-z0-9\-\/]+)\s*(.*)$/i', $content, $m)) {
                $agenda = trim($m[1]);
                $note = trim($m[2]) !== '' ? trim($m[2]) : 'Diselesaikan via perintah WhatsApp';
                $letter = Correspondence::where('agenda_number', $agenda)->first();
                $actor = User::where('phone', $phone)->first();

                if ($letter && $actor) {
                    $dispositions = $letter->dispositions()
                        ->where(function ($q) use ($actor) {
                            $q->where('to_user_id', $actor->id);
                            if ($actor->unit_id) {
                                $q->orWhere('to_unit_id', $actor->unit_id);
                            }
                        })
                        ->where('status', '!=', Disposition::STATUS_COMPLETED)
                        ->get();

                    foreach ($dispositions as $disp) {
                        $dispositionService->recordFollowUp(
                            $disp,
                            $actor,
                            $note,
                            100,
                            null,
                            null,
                            FollowUp::SOURCE_WA_WEBHOOK
                        );
                    }

                    if ($dispositions->isNotEmpty()) {
                        $confirmationText = "Terima kasih. Progres tindak lanjut untuk surat {$agenda} telah dicatat selesai.";
                        $handled = true;
                    }
                }
            }

            // 4. External Contact Reply -> record in follow-up timeline & notify creator/TU
            if (! $handled && $phone) {
                $contact = Contact::where('phone', $phone)->first();
                if ($contact) {
                    $latestLetter = Correspondence::where('contact_id', $contact->id)
                        ->orderByDesc('id')
                        ->first();

                    if ($latestLetter) {
                        FollowUp::create([
                            'correspondence_id' => $latestLetter->id,
                            'disposition_id' => null,
                            'user_id' => null,
                            'action_note' => "Balasan WA Eksternal ({$contact->name}): {$content}",
                            'progress_percent' => 0,
                            'source' => FollowUp::SOURCE_WA_WEBHOOK,
                            'created_at' => now(),
                        ]);

                        $creator = User::find($latestLetter->created_by);
                        if ($creator?->phone) {
                            $notifications->queueWa(
                                $creator->phone,
                                'webhook.external_reply',
                                'text',
                                [
                                    'body' => "*BALASAN DARI KONTAK EKSTERNAL*\n\n• *Pengirim:* {$contact->name}\n• *Terkait Surat:* {$latestLetter->agenda_number} — {$latestLetter->subject}\n• *Isi Pesan:* {$content}\n\n" . NotificationService::messageFooter(),
                                ],
                                $latestLetter->id
                            );
                        }
                        $handled = true;
                    }
                }
            }

            // Visual confirmation: reaction if message_id available, or short confirmation text
            if ($handled && $phone) {
                if ($messageId) {
                    $notifications->queueWa(
                        $phone,
                        'webhook.reaction',
                        'reaction',
                        ['message_id' => $messageId, 'emoji' => '✅']
                    );
                } elseif ($confirmationText) {
                    $notifications->queueWa(
                        $phone,
                        'webhook.confirmation',
                        'text',
                        ['body' => $confirmationText]
                    );
                }
            }

            $event->update([
                'processing_status' => $handled ? 'processed' : 'ignored',
                'processed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $event->update([
                'processing_status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
