<?php

namespace Tests\Feature;

use App\Mail\CorrespondenceMail;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\FollowUp;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Support\WorkingHoursHelper;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Stage5SchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_working_hours_helper_counts_only_business_hours(): void
    {
        // Friday 15:00 WIB -> Monday 10:00 WIB = 2h Fri (15-17) + 2h Mon (08-10) = 4.0h
        $start = Carbon::create(2026, 12, 4, 15, 0, 0, 'Asia/Jakarta');
        $end = Carbon::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta');

        $this->assertSame(4.0, WorkingHoursHelper::workingHoursBetween($start, $end));
    }

    public function test_leader_4h_urgent_reminder_copies_secretary_and_sla_escalation_notifies_leader(): void
    {
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');
        SystemSetting::setValue('wa_crm_daily_group_jid', '1203639999@g.us', 'wa');
        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'wa_rem']], 200)]);

        // Set current time to Monday 2026-12-07 12:30 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 30, 0, 'Asia/Jakarta'));

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $sekretaris = User::where('email', 'sekretaris@surat.local')->first();
        $progUser = User::where('email', 'program@surat.local')->first();
        $progUnit = Unit::where('code', 'PROG')->first();

        // Urgent letter submitted at 08:00 WIB (> 4 working hours ago)
        $urgent = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0010',
            'subject' => 'Surat Segera Belum Disposisi',
            'priority' => Correspondence::PRIORITY_SEGERA,
            'status' => Correspondence::STATUS_SUBMITTED_TO_LEADER,
            'target_leader_id' => $pimpinan->id,
            'submitted_at' => Carbon::create(2026, 12, 7, 8, 0, 0, 'Asia/Jakarta')->utc(),
            'created_by' => $tu->id,
        ]);

        $this->artisan('correspondence:remind-leaders --mode=urgent')->assertExitCode(0);

        $this->assertNotNull($urgent->fresh()->leader_reminded_4h_at);
        Mail::assertSent(CorrespondenceMail::class, fn ($m) => $m->hasTo($pimpinan->email));
        Mail::assertSent(CorrespondenceMail::class, fn ($m) => $m->hasTo($sekretaris->email));

        // Overdue disposition (> 24h past due) -> escalates to PIC + fromUser
        $overdueDisp = Disposition::create([
            'correspondence_id' => $urgent->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $progUser->id,
            'to_unit_id' => $progUnit->id,
            'instruction_type' => 'Tindak Lanjuti',
            'due_at' => now()->subHours(26),
            'status' => Disposition::STATUS_IN_PROGRESS,
        ]);

        // Due in 3 days -> template reminder
        $h3Disp = Disposition::create([
            'correspondence_id' => $urgent->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $progUser->id,
            'to_unit_id' => $progUnit->id,
            'instruction_type' => 'Telaah & Laporkan',
            'due_at' => now()->addDays(3),
            'status' => Disposition::STATUS_PENDING,
        ]);

        $this->artisan('correspondence:remind-sla')->assertExitCode(0);

        $this->assertSame(1, $overdueDisp->fresh()->escalation_level);
        $this->assertNotNull($h3Disp->fresh()->last_reminded_h3_at);
        Http::assertSent(fn ($req) => ($req->data()['type'] ?? null) === 'template' && ($req->data()['template_name'] ?? null) === 'reminder_sla_surat');

        // Scheduled follow-up reminder
        $fu = FollowUp::create([
            'correspondence_id' => $urgent->id,
            'disposition_id' => $overdueDisp->id,
            'user_id' => $progUser->id,
            'action_note' => 'Konfirmasi ulang ke dinas',
            'progress_percent' => 40,
            'next_followup_at' => now()->subMinutes(10),
            'source' => FollowUp::SOURCE_WEB,
        ]);

        $this->artisan('correspondence:remind-followups')->assertExitCode(0);
        $this->assertNotNull($fu->fresh()->followup_reminded_at);

        // Daily WA group recap
        $this->artisan('correspondence:daily-recap')->assertExitCode(0);
        Http::assertSent(fn ($req) => ($req->data()['phone'] ?? null) === '1203639999@g.us');

        Carbon::setTestNow();
    }

    public function test_sla_settings_cap_escalation_level_skip_leader_and_disable_reminders(): void
    {
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        SystemSetting::setValue('wa_crm_api_key', 'wacrm_test_key', 'wa');

        $admin = User::where('email', 'admin@surat.local')->first();
        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $progUser = User::where('email', 'program@surat.local')->first();
        $progUnit = Unit::where('code', 'PROG')->first();

        // Admin updates SLA controls via API settings endpoint
        $this->actingAs($admin)->putJson('/api/settings', [
            'settings' => [
                'sla_reminders_enabled' => true,
                'sla_escalate_to_leader' => false,
                'sla_max_escalation_level' => 2,
            ],
        ])->assertOk();

        $this->actingAs($admin)->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.sla_reminders_enabled', true)
            ->assertJsonPath('data.sla_escalate_to_leader', false)
            ->assertJsonPath('data.sla_max_escalation_level', 2);

        $letter = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0099',
            'subject' => 'Uji Kontrol Eskalasi SLA',
            'priority' => Correspondence::PRIORITY_PENTING,
            'status' => Correspondence::STATUS_IN_PROGRESS,
            'target_leader_id' => $pimpinan->id,
            'created_by' => $tu->id,
        ]);

        // Disposition at escalation_level 1 (< max 2): escalates PIC only, NOT leader
        $disp = Disposition::create([
            'correspondence_id' => $letter->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $progUser->id,
            'to_unit_id' => $progUnit->id,
            'instruction_type' => 'Tindak Lanjuti',
            'due_at' => now()->subDays(3),
            'status' => Disposition::STATUS_IN_PROGRESS,
            'escalation_level' => 1,
            'last_escalated_at' => now()->subDays(2),
        ]);

        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'wa_cap']], 200)]);
        $this->artisan('correspondence:remind-sla --type=overdue')->assertExitCode(0);

        $this->assertSame(2, $disp->fresh()->escalation_level);
        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => ($req->data()['phone'] ?? null) === $progUser->phone);
        Http::assertNotSent(fn ($req) => ($req->data()['phone'] ?? null) === $pimpinan->phone);

        // Now at max level 2 -> another run must NOT escalate to level 3
        $disp->update(['last_escalated_at' => now()->subDays(2)]);
        Http::fake(['https://crm.waresponder.com/api/v1/messages/send' => Http::response(['data' => ['id' => 'wa_none']], 200)]);
        $this->artisan('correspondence:remind-sla --type=overdue')->assertExitCode(0);
        $this->assertSame(2, $disp->fresh()->escalation_level);
        Http::assertNothingSent();

        // Disabling sla_reminders_enabled skips all reminders cleanly
        SystemSetting::setValue('sla_reminders_enabled', false, 'sla');
        $disp->update(['escalation_level' => 0, 'last_escalated_at' => null]);
        $this->artisan('correspondence:remind-sla --type=all')->assertExitCode(0);
        $this->assertSame(0, $disp->fresh()->escalation_level);
        Http::assertNothingSent();
    }
}
