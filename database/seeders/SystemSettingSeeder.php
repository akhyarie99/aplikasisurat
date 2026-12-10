<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        SystemSetting::setValue('org_name', 'E-Correspondence', 'branding');
        SystemSetting::setValue('org_tagline', 'Mudah, Cepat dan Terpercaya', 'branding');
        SystemSetting::setValue('wa_crm_base_url', 'https://crm.waresponder.com/api/v1', 'wa');
        SystemSetting::setValue('wa_crm_api_key', '', 'wa');
        SystemSetting::setValue('wa_crm_daily_group_jid', '', 'wa');
        SystemSetting::setValue('agenda_mode_incoming', 'auto', 'agenda');
        SystemSetting::setValue('agenda_mode_outgoing', 'auto', 'agenda');
        SystemSetting::setValue('agenda_format_incoming', 'AG-SM/{YYYY}/{MM}/{SEQ}', 'agenda');
        SystemSetting::setValue('agenda_format_outgoing', 'SK/{YYYY}/{MM}/{SEQ}', 'agenda');
        SystemSetting::setValue('sla_rules', [
            'segera' => 1,
            'penting' => 3,
            'biasa' => 7,
            'rahasia' => 2,
        ], 'sla');
        SystemSetting::setValue('sla_reminders_enabled', true, 'sla');
        SystemSetting::setValue('sla_escalate_to_leader', true, 'sla');
        SystemSetting::setValue('sla_max_escalation_level', 3, 'sla');
        SystemSetting::setValue('quiet_hours', [
            'start' => '18:00',
            'end' => '07:00',
            'release_time' => '07:30',
        ], 'notification');
    }
}
