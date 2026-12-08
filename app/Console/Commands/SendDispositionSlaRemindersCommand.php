<?php

namespace App\Console\Commands;

use App\Models\Disposition;
use App\Models\SystemSetting;
use App\Services\NotificationService;
use App\Support\WorkingHoursHelper;
use Illuminate\Console\Command;

class SendDispositionSlaRemindersCommand extends Command
{
    protected $signature = 'correspondence:remind-sla {--type=all : all|upcoming|due_today|overdue}';
    protected $description = 'Kirim reminder SLA (H-3, H-1, Hari-H) dan eskalasi Overdue disposisi ke PIC & Atasan.';

    public function handle(NotificationService $notifications): int
    {
        $enabled = filter_var(SystemSetting::getValue('sla_reminders_enabled', true), FILTER_VALIDATE_BOOL);
        if (! $enabled) {
            $this->info('SLA & Escalation reminders are disabled in settings.');

            return self::SUCCESS;
        }

        $maxEscalationLevel = max(0, (int) SystemSetting::getValue('sla_max_escalation_level', 3));
        $escalateToLeader = filter_var(SystemSetting::getValue('sla_escalate_to_leader', true), FILTER_VALIDATE_BOOL);

        $type = $this->option('type');
        $tz = config('correspondence.quiet_hours.timezone', 'Asia/Jakarta');
        $nowLocal = now($tz);
        $todayStr = $nowLocal->toDateString();

        $active = Disposition::with(['correspondence', 'toUser', 'toUnit.headUser', 'fromUser'])
            ->where('status', '!=', Disposition::STATUS_COMPLETED)
            ->whereNotNull('due_at')
            ->get();

        $count = 0;

        foreach ($active as $disp) {
            $letter = $disp->correspondence;
            $pic = $disp->toUser ?: $disp->toUnit?->headUser;
            if (! $letter || ! $pic) {
                continue;
            }

            $dueLocal = $disp->due_at->copy()->timezone($tz);
            $daysRemaining = (int) round($nowLocal->copy()->startOfDay()->diffInDays($dueLocal->copy()->startOfDay(), false));

            // H-3 & H-1 (Template WA + Email)
            if (in_array($type, ['all', 'upcoming'], true)) {
                if ($daysRemaining === 3 && $disp->last_reminded_h3_at === null) {
                    $this->sendTemplateReminder($notifications, $disp, $pic, $letter, 'h3', $dueLocal);
                    $disp->update(['last_reminded_h3_at' => now()]);
                    $count++;
                } elseif ($daysRemaining === 1 && $disp->last_reminded_h1_at === null) {
                    $this->sendTemplateReminder($notifications, $disp, $pic, $letter, 'h1', $dueLocal);
                    $disp->update(['last_reminded_h1_at' => now()]);
                    $count++;
                }
            }

            // Hari-H (Due Today — Interactive Buttons)
            if (in_array($type, ['all', 'due_today'], true) && $dueLocal->toDateString() === $todayStr && $disp->last_reminded_h0_at === null) {
                $brandFooter = NotificationService::messageFooter();
                $body = "*PENGINGAT TENGGAT DISPOSISI (HARI INI)*\n\n"
                    . "Yth. {$pic->name},\n\n"
                    . "Disposisi surat berikut akan jatuh tempo pada hari ini:\n\n"
                    . "• *No. Agenda:* {$letter->agenda_number}\n"
                    . "• *Perihal:* {$letter->subject}\n"
                    . "• *Instruksi:* {$disp->instruction_type}\n"
                    . "• *Batas Waktu:* {$dueLocal->format('d M Y, H:i')} WIB\n\n"
                    . "_Silakan balas dengan angka pilihan di bawah untuk konfirmasi status:_";

                if ($pic->phone) {
                    $notifications->queueWa(
                        $pic->phone,
                        'reminder.sla_h0',
                        'buttons',
                        [
                            'body' => $body,
                            'footer' => $brandFooter,
                            'buttons' => [
                                ['id' => "disp_ack_{$disp->id}", 'text' => 'Sedang Dikerjakan'],
                                ['id' => "disp_done_{$disp->id}", 'text' => 'Tandai Selesai'],
                            ],
                        ],
                        $letter->id,
                        "wa:sla_h0:{$disp->id}:{$todayStr}",
                        null,
                        true,
                        false
                    );
                }
                if ($pic->email) {
                    $notifications->queueEmail(
                        $pic->email,
                        'reminder.sla_h0.email',
                        "[Hari-H] Disposisi Jatuh Tempo Hari Ini: {$letter->agenda_number}",
                        $body,
                        $letter->id,
                        "email:sla_h0:{$disp->id}:{$todayStr}",
                        null,
                        null,
                        null,
                        null,
                        true,
                        false
                    );
                }

                $disp->update(['last_reminded_h0_at' => now()]);
                $count++;
            }

            // Overdue & Eskalasi (H+1 & recurring every 24h / 8 working hours)
            if (in_array($type, ['all', 'overdue'], true) && $maxEscalationLevel > 0 && $disp->due_at->lt(now())) {
                $hoursOverdue = now()->diffInHours($disp->due_at, true);
                $canEscalate = $disp->escalation_level < $maxEscalationLevel
                    && ($disp->last_escalated_at === null
                        || WorkingHoursHelper::workingHoursBetween($disp->last_escalated_at, now()) >= 8.0);

                if ($hoursOverdue >= 24 && $canEscalate) {
                    $newLevel = $disp->escalation_level + 1;
                    $brandFooter = NotificationService::messageFooter();
                    $alertMsg = "*PEMBERITAHUAN ESKALASI KETERLAMBATAN (Level {$newLevel})*\n\n"
                        . "Disposisi surat berikut telah melewati batas waktu penyelesaian:\n\n"
                        . "• *No. Agenda:* {$letter->agenda_number}\n"
                        . "• *Perihal:* {$letter->subject}\n"
                        . "• *Penanggung Jawab:* {$pic->name}\n"
                        . "• *Tenggat Terlewati:* {$dueLocal->format('d M Y, H:i')} WIB\n\n"
                        . "Mohon segera ditindaklanjuti dan diperbarui status penyelesaiannya pada sistem.\n\n"
                        . $brandFooter;

                    if ($pic->phone) {
                        $notifications->queueWa($pic->phone, 'escalation.overdue.pic', 'text', ['body' => $alertMsg], $letter->id, "wa:esc_pic:{$disp->id}:lv{$newLevel}", null, true, true);
                    }
                    if ($pic->email) {
                        $notifications->queueEmail($pic->email, 'escalation.overdue.pic_email', "[OVERDUE Lv.{$newLevel}] {$letter->agenda_number}", $alertMsg, $letter->id, "email:esc_pic:{$disp->id}:lv{$newLevel}", null, null, null, null, true, true);
                    }

                    $leader = $disp->fromUser;
                    if ($escalateToLeader && $leader && $leader->id !== $pic->id) {
                        if ($leader->phone) {
                            $notifications->queueWa($leader->phone, 'escalation.overdue.leader', 'text', ['body' => $alertMsg], $letter->id, "wa:esc_lead:{$disp->id}:lv{$newLevel}", null, true, true);
                        }
                        if ($leader->email) {
                            $notifications->queueEmail($leader->email, 'escalation.overdue.leader_email', "[ESKALASI ATASAN Lv.{$newLevel}] {$letter->agenda_number}", $alertMsg, $letter->id, "email:esc_lead:{$disp->id}:lv{$newLevel}", null, null, null, null, true, true);
                        }
                    }

                    $disp->update([
                        'escalation_level' => $newLevel,
                        'last_escalated_at' => now(),
                    ]);
                    $count++;
                }
            }
        }

        $this->info("SLA & Escalation notifications processed: {$count}");

        return self::SUCCESS;
    }

    protected function sendTemplateReminder(
        NotificationService $notifications,
        Disposition $disp,
        $pic,
        $letter,
        string $tag,
        $dueLocal
    ): void {
        if ($pic->phone) {
            $notifications->queueWa(
                $pic->phone,
                "reminder.sla_{$tag}",
                'template',
                [
                    'template_name' => 'reminder_sla_surat',
                    'template_vars' => [
                        'nama' => $pic->name,
                        'no_agenda' => $letter->agenda_number ?? '-',
                        'tenggat' => $dueLocal->format('d M Y'),
                    ],
                ],
                $letter->id,
                "wa:sla_{$tag}:{$disp->id}",
                null,
                true,
                false
            );
        }

        if ($pic->email) {
            $body = "Yth. {$pic->name},\n\nKami mengingatkan bahwa disposisi surat {$letter->agenda_number} perihal \"{$letter->subject}\" akan jatuh tempo pada {$dueLocal->format('d M Y, H:i')} WIB.\n\nMohon untuk segera ditindaklanjuti sebelum batas waktu tersebut.";
            $notifications->queueEmail(
                $pic->email,
                "reminder.sla_{$tag}.email",
                "Pengingat SLA (" . strtoupper($tag) . "): {$letter->agenda_number}",
                $body,
                $letter->id,
                "email:sla_{$tag}:{$disp->id}",
                null,
                null,
                null,
                null,
                true,
                false
            );
        }
    }
}
