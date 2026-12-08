<?php

namespace App\Console\Commands;

use App\Models\Correspondence;
use App\Models\MagicLink;
use App\Models\User;
use App\Services\MagicLinkService;
use App\Services\NotificationService;
use App\Support\WorkingHoursHelper;
use Illuminate\Console\Command;

class SendLeaderPendingRemindersCommand extends Command
{
    protected $signature = 'correspondence:remind-leaders {--mode=all : all|urgent|daily}';
    protected $description = 'Kirim pengingat surat yang menunggu disposisi di meja Pimpinan (4 jam kerja & > 24 jam).';

    public function handle(NotificationService $notifications, MagicLinkService $magicLinks): int
    {
        $mode = $this->option('mode');
        $now = now();
        $secretaries = User::where('role', User::ROLE_SEKRETARIS)->where('is_active', true)->get();

        $pendingLetters = Correspondence::with('targetLeader')
            ->where('type', Correspondence::TYPE_INCOMING)
            ->whereIn('status', [Correspondence::STATUS_SUBMITTED_TO_LEADER, Correspondence::STATUS_READ_BY_LEADER])
            ->whereNotNull('submitted_at')
            ->get();

        $sentCount = 0;

        foreach ($pendingLetters as $letter) {
            $leader = $letter->targetLeader ?: User::where('role', User::ROLE_PIMPINAN)->where('is_active', true)->first();
            if (! $leader) {
                continue;
            }

            // 1. Segera > 4 working hours
            if (in_array($mode, ['all', 'urgent'], true)
                && $letter->priority === Correspondence::PRIORITY_SEGERA
                && $letter->leader_reminded_4h_at === null
            ) {
                $workingHours = WorkingHoursHelper::workingHoursBetween($letter->submitted_at, $now);
                if ($workingHours >= 4.0) {
                    $magicUrl = $magicLinks->createFor($leader, $letter, MagicLink::PURPOSE_DISPOSITION);
                    $brandFooter = NotificationService::messageFooter();
                    $leaderGreeting = trim($leader->name . ($leader->position ? " ({$leader->position})" : ''));
                    $msg = "*PENGINGAT DISPOSISI PRIORITAS SEGERA (> 4 Jam Kerja)*\n\n"
                        . "Yth. {$leaderGreeting},\n\n"
                        . "Surat berprioritas *Segera* berikut belum memperoleh disposisi lebih dari 4 jam kerja:\n\n"
                        . "• *No. Agenda:* {$letter->agenda_number}\n"
                        . "• *Perihal:* {$letter->subject}\n\n"
                        . "*Tautan Disposisi Cepat:*\n{$magicUrl}\n\n"
                        . $brandFooter;

                    if ($leader->phone) {
                        $notifications->queueWa($leader->phone, 'reminder.leader_4h', 'text', ['body' => $msg], $letter->id, "wa:lead4h:{$letter->id}:{$leader->id}", null, true, true);
                    }
                    if ($leader->email) {
                        $notifications->queueEmail($leader->email, 'reminder.leader_4h.email', "[URGENT] Pengingat Disposisi {$letter->agenda_number}", $msg, $letter->id, "email:lead4h:{$letter->id}:{$leader->id}", $magicUrl, 'Disposisi Cepat', null, null, true, true);
                    }

                    foreach ($secretaries as $sec) {
                        $ccMsg = "*TEMBUSAN PENGINGAT DISPOSISI PIMPINAN*\n\n"
                            . "Yth. {$sec->name},\n\n"
                            . "Sebagai informasi koordinasi, surat berprioritas *Segera* dengan No. Agenda {$letter->agenda_number} ({$letter->subject}) telah lebih dari 4 jam kerja menunggu disposisi Pimpinan.\n\n"
                            . $brandFooter;
                        if ($sec->phone) {
                            $notifications->queueWa($sec->phone, 'reminder.leader_4h.cc', 'text', ['body' => $ccMsg], $letter->id, "wa:lead4h_cc:{$letter->id}:{$sec->id}", null, true, true);
                        }
                        if ($sec->email) {
                            $notifications->queueEmail($sec->email, 'reminder.leader_4h.cc_email', "[CC Sekretaris] Surat Segera Menunggu Disposisi {$letter->agenda_number}", $ccMsg, $letter->id, "email:lead4h_cc:{$letter->id}:{$sec->id}", null, null, null, null, true, true);
                        }
                    }

                    $letter->update(['leader_reminded_4h_at' => $now]);
                    $sentCount++;
                }
            }

            // 2. Biasa / Penting > 24 hours
            if (in_array($mode, ['all', 'daily'], true)
                && $letter->leader_reminded_24h_at === null
                && $letter->submitted_at->lte($now->copy()->subHours(24))
            ) {
                $magicUrl = $magicLinks->createFor($leader, $letter, MagicLink::PURPOSE_DISPOSITION);
                $brandFooter = NotificationService::messageFooter();
                $msg = "*PENGINGAT SURAT MENUNGGU DISPOSISI (> 24 Jam)*\n\n"
                    . "• *No. Agenda:* {$letter->agenda_number}\n"
                    . "• *Perihal:* {$letter->subject}\n\n"
                    . "*Tautan Disposisi Cepat:*\n{$magicUrl}\n\n"
                    . $brandFooter;

                if ($leader->phone) {
                    $notifications->queueWa($leader->phone, 'reminder.leader_24h', 'text', ['body' => $msg], $letter->id, "wa:lead24h:{$letter->id}:{$leader->id}", null, true, false);
                }
                foreach ($secretaries as $sec) {
                    if ($sec->phone) {
                        $notifications->queueWa($sec->phone, 'reminder.leader_24h.cc', 'text', ['body' => $msg], $letter->id, "wa:lead24h_cc:{$letter->id}:{$sec->id}", null, true, false);
                    }
                }

                $letter->update(['leader_reminded_24h_at' => $now]);
                $sentCount++;
            }
        }

        $this->info("Leader reminders processed: {$sentCount}");

        return self::SUCCESS;
    }
}
