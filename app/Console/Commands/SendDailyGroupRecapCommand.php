<?php

namespace App\Console\Commands;

use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\SystemSetting;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendDailyGroupRecapCommand extends Command
{
    protected $signature = 'correspondence:daily-recap';
    protected $description = 'Kirim rekap pagi ke grup WhatsApp Manajemen / TU (Senin-Jumat 07:30 WIB).';

    public function handle(NotificationService $notifications): int
    {
        $groupJid = (string) (SystemSetting::getValue('wa_crm_daily_group_jid') ?: config('correspondence.wa_crm.daily_group_jid', ''));
        if ($groupJid === '') {
            $this->warn('WA Group JID belum dikonfigurasi.');
            return self::SUCCESS;
        }

        $tz = config('correspondence.quiet_hours.timezone', 'Asia/Jakarta');
        $today = now($tz);
        $yesterdayStart = $today->copy()->subDay()->startOfDay()->utc();
        $yesterdayEnd = $today->copy()->subDay()->endOfDay()->utc();
        $todayStart = $today->copy()->startOfDay()->utc();
        $todayEnd = $today->copy()->endOfDay()->utc();

        $incomingYesterday = Correspondence::where('type', Correspondence::TYPE_INCOMING)
            ->whereBetween('created_at', [$yesterdayStart, $yesterdayEnd])
            ->count();

        $waitingLeader = Correspondence::where('type', Correspondence::TYPE_INCOMING)
            ->whereIn('status', [Correspondence::STATUS_SUBMITTED_TO_LEADER, Correspondence::STATUS_READ_BY_LEADER])
            ->count();

        $dueToday = Disposition::where('status', '!=', Disposition::STATUS_COMPLETED)
            ->whereBetween('due_at', [$todayStart, $todayEnd])
            ->count();

        $totalOverdue = Disposition::where('status', '!=', Disposition::STATUS_COMPLETED)
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();

        $brandFooter = NotificationService::messageFooter();
        $body = "*REKAP HARIAN PERSURATAN*\n"
            . "Tanggal: {$today->format('d M Y')}\n\n"
            . "• Surat Masuk Kemarin: {$incomingYesterday}\n"
            . "• Menunggu Disposisi Pimpinan: {$waitingLeader}\n"
            . "• Disposisi Jatuh Tempo Hari Ini: {$dueToday}\n"
            . "• Total Disposisi Melewati Tenggat: {$totalOverdue}\n\n"
            . $brandFooter;

        $notifications->queueWa(
            $groupJid,
            'daily.group_recap',
            'text',
            ['body' => $body],
            null,
            'wa:daily_recap:' . $today->toDateString()
        );

        $this->info('Daily group recap queued.');

        return self::SUCCESS;
    }
}
