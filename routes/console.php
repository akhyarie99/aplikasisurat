<?php

use Illuminate\Support\Facades\Schedule;

$tz = config('correspondence.quiet_hours.timezone', 'Asia/Jakarta');

// Every 15 minutes: 4-working-hour urgent leader bottleneck check & overdue escalations
Schedule::command('correspondence:remind-leaders --mode=urgent')
    ->everyFifteenMinutes()
    ->timezone($tz)
    ->withoutOverlapping();

Schedule::command('correspondence:remind-sla --type=overdue')
    ->everyFifteenMinutes()
    ->timezone($tz)
    ->withoutOverlapping();

// Mon-Fri 07:30 WIB: Daily WA Group Recap
Schedule::command('correspondence:daily-recap')
    ->weekdays()
    ->dailyAt('07:30')
    ->timezone($tz);

// 08:00 WIB: Leader >24h pending recap & PIC Due Today (Hari-H) interactive reminders
Schedule::command('correspondence:remind-leaders --mode=daily')
    ->dailyAt('08:00')
    ->timezone($tz);

Schedule::command('correspondence:remind-sla --type=due_today')
    ->dailyAt('08:00')
    ->timezone($tz);

// 08:30 WIB: PIC H-3 / H-1 SLA template reminders & scheduled follow-ups
Schedule::command('correspondence:remind-sla --type=upcoming')
    ->dailyAt('08:30')
    ->timezone($tz);

Schedule::command('correspondence:remind-followups')
    ->dailyAt('08:30')
    ->timezone($tz);
