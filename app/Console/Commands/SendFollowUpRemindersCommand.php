<?php

namespace App\Console\Commands;

use App\Models\Disposition;
use App\Models\FollowUp;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendFollowUpRemindersCommand extends Command
{
    protected $signature = 'correspondence:remind-followups';
    protected $description = 'Kirim pengingat jadwal follow-up PIC (next_followup_at).';

    public function handle(NotificationService $notifications): int
    {
        $items = FollowUp::with(['correspondence', 'disposition', 'user'])
            ->whereNotNull('next_followup_at')
            ->whereNull('followup_reminded_at')
            ->where('next_followup_at', '<=', now())
            ->get();

        $sent = 0;

        foreach ($items as $item) {
            if ($item->disposition && $item->disposition->status === Disposition::STATUS_COMPLETED) {
                continue;
            }
            $user = $item->user;
            $letter = $item->correspondence;
            if (! $user || ! $letter) {
                continue;
            }

            $msg = "🔔 *PENGINGAT FOLLOW-UP TERJADWAL*\n"
                . "No. Agenda: {$letter->agenda_number}\n"
                . "Perihal: {$letter->subject}\n"
                . "Catatan sebelumnya: {$item->action_note}";

            if ($user->phone) {
                $notifications->queueWa($user->phone, 'reminder.followup', 'text', ['body' => $msg], $letter->id, "wa:fu_rem:{$item->id}", null, true, false);
            }
            if ($user->email) {
                $notifications->queueEmail($user->email, 'reminder.followup.email', "Pengingat Follow-Up: {$letter->agenda_number}", $msg, $letter->id, "email:fu_rem:{$item->id}", null, null, null, null, true, false);
            }

            $item->update(['followup_reminded_at' => now()]);
            $sent++;
        }

        $this->info("Follow-up reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
