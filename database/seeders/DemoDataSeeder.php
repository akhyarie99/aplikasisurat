<?php

namespace Database\Seeders;

use App\Models\ApprovalStep;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\FollowUp;
use App\Models\LetterTemplate;
use App\Models\MagicLink;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaWebhookEvent;
use App\Services\OutgoingPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // Only run full DatabaseSeeder on an empty installation so existing
        // custom admin accounts, passwords, and WA/branding settings are preserved.
        if (Unit::count() === 0 || User::count() === 0) {
            $this->call(DatabaseSeeder::class);
        } else {
            if (\App\Models\ClassificationCode::count() === 0) {
                $this->call(ClassificationCodeSeeder::class);
            }
            if (LetterTemplate::count() === 0) {
                $this->call(LetterTemplateSeeder::class);
            }
            if (Contact::count() === 0) {
                $this->call(ContactSeeder::class);
            }
        }

        if (empty(SystemSetting::getValue('wa_crm_base_url'))) {
            SystemSetting::setValue('wa_crm_base_url', env('WA_CRM_BASE_URL', 'https://crm.waresponder.com/api/v1'), 'wa');
        }
        if (empty(SystemSetting::getValue('wa_crm_api_key')) && env('WA_CRM_API_KEY')) {
            SystemSetting::setValue('wa_crm_api_key', env('WA_CRM_API_KEY'), 'wa');
        }

        // Prevent duplicate seeding if already populated
        if (Correspondence::count() > 0) {
            Cache::forget('analytics.dashboard.summary');
            return;
        }

        $tu = User::where('email', 'tu@surat.local')->first() ?? User::where('role', User::ROLE_TU)->first();
        $sek = User::where('email', 'sekretaris@surat.local')->first() ?? User::where('role', User::ROLE_SEKRETARIS)->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first() ?? User::where('role', User::ROLE_PIMPINAN)->first();
        $progUser = User::where('email', 'program@surat.local')->first() ?? User::where('role', User::ROLE_UNIT_USER)->first();
        $keuUser = User::where('email', 'keuangan@surat.local')->first() ?? $progUser;
        $tiUser = User::where('email', 'ti@surat.local')->first() ?? $progUser;

        $progUnit = Unit::where('code', 'PROG')->first();
        $keuUnit = Unit::where('code', 'KEU')->first();
        $sdmUnit = Unit::where('code', 'SDM')->first();
        $tiUnit = Unit::where('code', 'TI')->first();

        $dinsos = Contact::where('email', 'dinsos@contoh.go.id')->first();
        $vendor = Contact::where('email', 'corporate@mitradigital.co.id')->first();
        $bappeda = Contact::where('email', 'sekretariat@bappeda.go.id')->first();

        Contact::updateOrCreate(
            ['phone' => '6282323026919'],
            [
                'name' => 'Klien Demo WA',
                'organization' => 'Mitra Pengujian WhatsApp',
                'email' => 'demo-client@surat.local',
                'type' => Contact::TYPE_PARTNER,
                'address' => 'Jakarta',
            ]
        );

        $disk = config('correspondence.storage_disk', 'private');
        $makeIncomingPdf = function (string $title, string $code, string $sender) use ($disk): string {
            $html = "<div style='font-family:DejaVu Sans,sans-serif;padding:24px;'>"
                . "<h2 style='margin-bottom:4px;'>SURAT MASUK RESMI</h2>"
                . "<p style='color:#475569;font-size:12px;'>Pengirim: {$sender} | Ref: {$code}</p><hr>"
                . "<h3>{$title}</h3>"
                . "<p style='font-size:13px;line-height:1.6;'>Dengan hormat, bersama surat ini kami sampaikan permohonan koordinasi dan tindak lanjut terkait perihal tersebut di atas sesuai jadwal dan ketentuan yang berlaku.</p>"
                . "</div>";
            $path = 'incoming/' . now()->format('Y/m') . '/demo-' . Str::slug($code) . '.pdf';
            Storage::disk($disk)->put($path, Pdf::loadHTML($html)->output());
            return $path;
        };

        // 1. Draft incoming letter (for TU to edit & click "Ajukan ke Pimpinan")
        $inDraft = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'letter_number' => '421/108/DISDIK/2026',
            'subject' => 'Permohonan Narasumber Workshop Digitalisasi Arsip',
            'summary' => 'Undangan permohonan narasumber pada tanggal 15 Desember 2026.',
            'letter_date' => now()->subDays(1)->toDateString(),
            'received_date' => now()->toDateString(),
            'classification_code' => '005',
            'priority' => Correspondence::PRIORITY_BIASA,
            'status' => Correspondence::STATUS_DRAFT,
            'contact_id' => $dinsos?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Permohonan Narasumber Workshop Digitalisasi Arsip', 'draft-01', 'Dinas Sosial'),
            'sla_due_at' => now()->addDays(7),
            'created_by' => $tu->id,
        ]);
        $inDraft->watcherUnits()->sync([$progUnit->id, $sdmUnit->id]);

        // 2. Submitted to leader (Segera, > 4h waiting)
        $inSubmitted = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0001',
            'letter_number' => '005/DS-PROV/XII/2026',
            'subject' => 'Undangan Rapat Koordinasi Percepatan Program Q4',
            'summary' => 'Rapat koordinasi pimpinan lintas instansi di Ruang Rapat Utama.',
            'letter_date' => now()->subDays(1)->toDateString(),
            'received_date' => now()->toDateString(),
            'classification_code' => '005',
            'priority' => Correspondence::PRIORITY_SEGERA,
            'status' => Correspondence::STATUS_SUBMITTED_TO_LEADER,
            'contact_id' => $dinsos?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Undangan Rapat Koordinasi Percepatan Program Q4', 'ag-0001', 'Dinas Sosial Provinsi'),
            'submitted_at' => now()->subHours(5),
            'sla_due_at' => now()->addDay(),
            'created_by' => $tu->id,
        ]);
        $inSubmitted->watcherUnits()->sync([$progUnit->id]);

        MagicLink::create([
            'token_hash' => hash('sha256', 'demo-magic-disposition-token-2026'),
            'user_id' => $pimpinan->id,
            'correspondence_id' => $inSubmitted->id,
            'purpose' => MagicLink::PURPOSE_DISPOSITION,
            'expires_at' => now()->addDays(7),
        ]);

        // 3. Read by leader (Penting)
        $inRead = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0002',
            'letter_number' => '090/BAPPEDA/XII/2026',
            'subject' => 'Permintaan Data Realisasi Anggaran & Capaian Program 2026',
            'summary' => 'Permintaan laporan evaluasi kinerja dan serapan anggaran triwulan IV.',
            'letter_date' => now()->subDays(2)->toDateString(),
            'received_date' => now()->subDay()->toDateString(),
            'classification_code' => '900',
            'priority' => Correspondence::PRIORITY_PENTING,
            'status' => Correspondence::STATUS_READ_BY_LEADER,
            'contact_id' => $bappeda?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Permintaan Data Realisasi Anggaran & Capaian Program', 'ag-0002', 'Bappeda Kota'),
            'submitted_at' => now()->subHours(10),
            'leader_read_at' => now()->subHours(2),
            'sla_due_at' => now()->addDays(3),
            'created_by' => $tu->id,
        ]);
        $inRead->watcherUnits()->sync([$progUnit->id, $keuUnit->id]);

        // 4. In progress (Parallel disposition to PROG & KEU with Follow-ups)
        $inProgress = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0003',
            'letter_number' => '112/BAPPEDA/XII/2026',
            'subject' => 'Sinkronisasi Rencana Kerja Pemerintah Daerah Tahun 2027',
            'summary' => 'Usulan prioritas program dan estimasi pembiayaan tahun anggaran 2027.',
            'letter_date' => now()->subDays(4)->toDateString(),
            'received_date' => now()->subDays(3)->toDateString(),
            'classification_code' => '100',
            'priority' => Correspondence::PRIORITY_SEGERA,
            'status' => Correspondence::STATUS_IN_PROGRESS,
            'contact_id' => $bappeda?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Sinkronisasi Rencana Kerja Tahun 2027', 'ag-0003', 'Bappeda Kota'),
            'submitted_at' => now()->subDays(3),
            'leader_read_at' => now()->subDays(3)->addHour(),
            'sla_due_at' => now()->addDay(),
            'created_by' => $tu->id,
        ]);
        $inProgress->watcherUnits()->sync([$progUnit->id, $keuUnit->id]);

        $dispProg = Disposition::create([
            'correspondence_id' => $inProgress->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $progUser->id,
            'to_unit_id' => $progUnit->id,
            'instruction_type' => 'Telaah & Laporkan',
            'notes' => 'Siapkan matriks program prioritas dan koordinasikan dengan Keuangan.',
            'priority' => 'segera',
            'due_at' => now()->addHours(4), // Due today
            'read_at' => now()->subDays(2),
            'acknowledged_at' => now()->subDays(2),
            'status' => Disposition::STATUS_IN_PROGRESS,
        ]);

        Disposition::create([
            'correspondence_id' => $inProgress->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $keuUser->id,
            'to_unit_id' => $keuUnit->id,
            'instruction_type' => 'Koordinasikan',
            'notes' => 'Review pagu indikatif anggaran 2027.',
            'priority' => 'penting',
            'due_at' => now()->addDays(2),
            'status' => Disposition::STATUS_PENDING,
        ]);

        FollowUp::create([
            'correspondence_id' => $inProgress->id,
            'disposition_id' => $dispProg->id,
            'user_id' => $progUser->id,
            'action_note' => 'Draf awal matriks program selesai disusun bersama tim perencana.',
            'progress_percent' => 35,
            'source' => FollowUp::SOURCE_WEB,
            'created_at' => now()->subDays(2),
        ]);
        FollowUp::create([
            'correspondence_id' => $inProgress->id,
            'disposition_id' => $dispProg->id,
            'user_id' => $progUser->id,
            'action_note' => 'Finalisasi dokumen usulan dan konfirmasi ulang jadwal rapat ke Bappeda.',
            'progress_percent' => 70,
            'next_followup_at' => now()->addDay(),
            'source' => FollowUp::SOURCE_WEB,
            'created_at' => now()->subHours(6),
        ]);

        // 5. Overdue + Escalated disposition (TI)
        $inOverdue = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0004',
            'letter_number' => 'INV/MDN/XII/2026/88',
            'subject' => 'Audit Keamanan Jaringan & Pembaruan Sertifikat SSL Server',
            'summary' => 'Tindak lanjut temuan kerentanan infrastruktur jaringan internal.',
            'letter_date' => now()->subDays(6)->toDateString(),
            'received_date' => now()->subDays(5)->toDateString(),
            'classification_code' => '000',
            'priority' => Correspondence::PRIORITY_PENTING,
            'status' => Correspondence::STATUS_IN_PROGRESS,
            'contact_id' => $vendor?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Audit Keamanan Jaringan & Pembaruan SSL', 'ag-0004', 'PT Mitra Digital Nusantara'),
            'submitted_at' => now()->subDays(5),
            'leader_read_at' => now()->subDays(5)->addHours(2),
            'sla_due_at' => now()->subDays(2),
            'created_by' => $tu->id,
        ]);
        $inOverdue->watcherUnits()->sync([$tiUnit->id]);

        $dispTi = Disposition::create([
            'correspondence_id' => $inOverdue->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $tiUser->id,
            'to_unit_id' => $tiUnit->id,
            'instruction_type' => 'Tindak Lanjuti',
            'notes' => 'Segera lakukan patching server dan laporkan hasilnya.',
            'priority' => 'segera',
            'due_at' => now()->subDays(2),
            'read_at' => now()->subDays(4),
            'acknowledged_at' => now()->subDays(4),
            'status' => Disposition::STATUS_IN_PROGRESS,
            'escalation_level' => 1,
            'last_escalated_at' => now()->subDay(),
        ]);

        FollowUp::create([
            'correspondence_id' => $inOverdue->id,
            'disposition_id' => $dispTi->id,
            'user_id' => $tiUser->id,
            'action_note' => 'Sedang proses pembaruan sertifikat SSL staging sebelum produksi.',
            'progress_percent' => 60,
            'source' => FollowUp::SOURCE_WEB,
            'created_at' => now()->subDays(3),
        ]);

        // 6. Waiting Verification
        $inWaitingVer = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0005',
            'letter_number' => '800/SDM/XII/2026',
            'subject' => 'Rekonsiliasi Data Pajak & Tunjangan Pegawai Triwulan IV',
            'summary' => 'Verifikasi laporan realisasi belanja pegawai.',
            'letter_date' => now()->subDays(5)->toDateString(),
            'received_date' => now()->subDays(4)->toDateString(),
            'classification_code' => '900',
            'priority' => Correspondence::PRIORITY_BIASA,
            'status' => Correspondence::STATUS_WAITING_VERIFICATION,
            'contact_id' => $dinsos?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Rekonsiliasi Data Pajak & Tunjangan Pegawai', 'ag-0005', 'Dinas Sosial'),
            'submitted_at' => now()->subDays(4),
            'leader_read_at' => now()->subDays(4)->addHours(1),
            'sla_due_at' => now()->addDays(2),
            'created_by' => $tu->id,
        ]);
        $inWaitingVer->watcherUnits()->sync([$keuUnit->id]);

        $dispKeuVer = Disposition::create([
            'correspondence_id' => $inWaitingVer->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $keuUser->id,
            'to_unit_id' => $keuUnit->id,
            'instruction_type' => 'Tindak Lanjuti',
            'notes' => 'Selesaikan rekonsiliasi dan unggah berita acara.',
            'priority' => 'biasa',
            'due_at' => now()->addDays(2),
            'read_at' => now()->subDays(3),
            'acknowledged_at' => now()->subDays(3),
            'status' => Disposition::STATUS_WAITING_VERIFICATION,
        ]);

        FollowUp::create([
            'correspondence_id' => $inWaitingVer->id,
            'disposition_id' => $dispKeuVer->id,
            'user_id' => $keuUser->id,
            'action_note' => 'Berita acara rekonsiliasi selesai ditandatangani, mohon verifikasi pimpinan.',
            'progress_percent' => 100,
            'source' => FollowUp::SOURCE_WEB,
            'created_at' => now()->subHours(4),
        ]);

        // 7. Completed on time
        $inCompleted = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0006',
            'letter_number' => '005/DINSOS/XI/2026',
            'subject' => 'Undangan Rakor Penyaluran Bantuan Sosial Daerah',
            'summary' => 'Penugasan perwakilan unit program untuk hadir dan menyampaikan paparan.',
            'letter_date' => now()->subDays(10)->toDateString(),
            'received_date' => now()->subDays(9)->toDateString(),
            'classification_code' => '400',
            'priority' => Correspondence::PRIORITY_SEGERA,
            'status' => Correspondence::STATUS_COMPLETED,
            'contact_id' => $dinsos?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Undangan Rakor Penyaluran Bantuan Sosial', 'ag-0006', 'Dinas Sosial Provinsi'),
            'submitted_at' => now()->subDays(9),
            'leader_read_at' => now()->subDays(9)->addMinutes(45),
            'sla_due_at' => now()->subDays(4),
            'completed_at' => now()->subDays(5),
            'created_by' => $tu->id,
        ]);
        $inCompleted->watcherUnits()->sync([$progUnit->id]);

        $dispDone = Disposition::create([
            'correspondence_id' => $inCompleted->id,
            'from_user_id' => $pimpinan->id,
            'to_user_id' => $progUser->id,
            'to_unit_id' => $progUnit->id,
            'instruction_type' => 'Hadiri/Wakili',
            'notes' => 'Hadiri rapat dan buat surat balasan resmi.',
            'priority' => 'segera',
            'due_at' => now()->subDays(4),
            'read_at' => now()->subDays(8),
            'acknowledged_at' => now()->subDays(8),
            'completed_at' => now()->subDays(5),
            'status' => Disposition::STATUS_COMPLETED,
        ]);

        FollowUp::create([
            'correspondence_id' => $inCompleted->id,
            'disposition_id' => $dispDone->id,
            'user_id' => $progUser->id,
            'action_note' => 'Sudah dihadiri sesuai jadwal dan notulen telah diarsipkan.',
            'progress_percent' => 100,
            'source' => FollowUp::SOURCE_WA_WEBHOOK,
            'created_at' => now()->subDays(5),
        ]);

        // 8. Confidential (Rahasia) incoming letter
        $inSecret = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0007',
            'letter_number' => 'RHS-01/INSP/XII/2026',
            'subject' => 'Laporan Hasil Pemeriksaan Khusus Internal (Rahasia)',
            'summary' => 'Dokumen bersifat rahasia hanya untuk Pimpinan.',
            'letter_date' => now()->subDays(2)->toDateString(),
            'received_date' => now()->subDay()->toDateString(),
            'classification_code' => '800',
            'priority' => Correspondence::PRIORITY_RAHASIA,
            'status' => Correspondence::STATUS_SUBMITTED_TO_LEADER,
            'contact_id' => $bappeda?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Laporan Pemeriksaan Khusus Internal (Rahasia)', 'ag-0007', 'Inspektorat'),
            'submitted_at' => now()->subHours(6),
            'sla_due_at' => now()->addDays(2),
            'created_by' => $tu->id,
        ]);
        $inSecret->watcherUnits()->sync([$progUnit->id]);

        // 9. Archived active & inactive letters
        Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => 'AG-SM/2026/12/0008',
            'letter_number' => '010/VEND/XI/2026',
            'subject' => 'Berita Acara Serah Terima Pengadaan Perangkat TI',
            'summary' => 'Serah terima perangkat selesai dan diarsipkan.',
            'letter_date' => now()->subDays(15)->toDateString(),
            'received_date' => now()->subDays(14)->toDateString(),
            'classification_code' => '000',
            'priority' => Correspondence::PRIORITY_BIASA,
            'status' => Correspondence::STATUS_ARCHIVED,
            'retention_status' => 'active',
            'contact_id' => $vendor?->id,
            'target_leader_id' => $pimpinan->id,
            'file_path' => $makeIncomingPdf('Berita Acara Serah Terima Pengadaan TI', 'ag-0008', 'PT Mitra Digital Nusantara'),
            'submitted_at' => now()->subDays(14),
            'leader_read_at' => now()->subDays(14),
            'completed_at' => now()->subDays(12),
            'archived_at' => now()->subDays(11),
            'created_by' => $tu->id,
        ]);

        // Outgoing letters across approval stages
        $pdfService = app(OutgoingPdfService::class);
        $tplResmi = LetterTemplate::where('code', 'SURAT_RESMI')->first();
        $tplUndangan = LetterTemplate::where('code', 'SURAT_UNDANGAN')->first();

        // Outgoing 1: Draft (replying to $inProgress)
        $outDraft = Correspondence::create([
            'type' => Correspondence::TYPE_OUTGOING,
            'subject' => 'Penyampaian Usulan Awal Rencana Kerja 2027',
            'summary' => 'Usulan awal program prioritas unit untuk tahun 2027.',
            'template_id' => $tplResmi?->id,
            'letter_date' => now()->toDateString(),
            'classification_code' => '100',
            'priority' => Correspondence::PRIORITY_PENTING,
            'status' => Correspondence::STATUS_DRAFT,
            'contact_id' => $bappeda?->id,
            'parent_letter_id' => $inProgress->id,
            'created_by' => $progUser->id,
        ]);
        $outDraft->load('contact', 'template');
        $outDraft->update(['body_html' => $pdfService->renderBodyHtml($outDraft, $tplResmi, 'Sehubungan dengan surat Bappeda nomor 112/BAPPEDA/XII/2026, bersama ini kami sampaikan draf usulan rencana kerja unit.')]);
        ApprovalStep::create(['correspondence_id' => $outDraft->id, 'step_order' => 1, 'step_name' => 'Review Sekretaris', 'approver_id' => $sek->id, 'status' => ApprovalStep::STATUS_PENDING]);
        ApprovalStep::create(['correspondence_id' => $outDraft->id, 'step_order' => 2, 'step_name' => 'Paraf Tata Usaha', 'approver_id' => $tu->id, 'status' => ApprovalStep::STATUS_PENDING]);
        ApprovalStep::create(['correspondence_id' => $outDraft->id, 'step_order' => 3, 'step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id, 'status' => ApprovalStep::STATUS_PENDING]);
        $pdfService->generatePdf($outDraft, false);

        // Outgoing 2: Sign Pimpinan stage (waiting for Pimpinan final approval)
        $outSign = Correspondence::create([
            'type' => Correspondence::TYPE_OUTGOING,
            'subject' => 'Undangan Rapat Evaluasi Kinerja Akhir Tahun 2026',
            'summary' => 'Undangan resmi untuk mitra strategis dan dinas terkait.',
            'template_id' => $tplUndangan?->id,
            'letter_date' => now()->toDateString(),
            'classification_code' => '005',
            'priority' => Correspondence::PRIORITY_SEGERA,
            'status' => Correspondence::STATUS_SIGN_PIMPINAN,
            'contact_id' => $dinsos?->id,
            'created_by' => $tu->id,
        ]);
        $outSign->load('contact', 'template');
        $outSign->update(['body_html' => $pdfService->renderBodyHtml($outSign, $tplUndangan, 'Hari/Tanggal: Senin, 14 Desember 2026 pukul 09.00 WIB di Aula Utama.')]);
        ApprovalStep::create(['correspondence_id' => $outSign->id, 'step_order' => 1, 'step_name' => 'Review Sekretaris', 'approver_id' => $sek->id, 'status' => ApprovalStep::STATUS_APPROVED, 'acted_at' => now()->subHours(5)]);
        ApprovalStep::create(['correspondence_id' => $outSign->id, 'step_order' => 2, 'step_name' => 'Paraf Tata Usaha', 'approver_id' => $tu->id, 'status' => ApprovalStep::STATUS_APPROVED, 'acted_at' => now()->subHours(3)]);
        ApprovalStep::create(['correspondence_id' => $outSign->id, 'step_order' => 3, 'step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id, 'status' => ApprovalStep::STATUS_PENDING]);
        $pdfService->generatePdf($outSign, false);

        // Outgoing 3: Approved with QR Code (ready to send externally)
        $outApproved = Correspondence::create([
            'type' => Correspondence::TYPE_OUTGOING,
            'agenda_number' => 'SK/2026/12/0001',
            'letter_number' => 'SK/2026/12/0001',
            'subject' => 'Persetujuan Kerja Sama Pemeliharaan Sistem Jaringan',
            'summary' => 'Surat persetujuan kontrak pemeliharaan tahunan.',
            'template_id' => $tplResmi?->id,
            'letter_date' => now()->subDay()->toDateString(),
            'classification_code' => '100',
            'priority' => Correspondence::PRIORITY_PENTING,
            'status' => Correspondence::STATUS_APPROVED,
            'contact_id' => $vendor?->id,
            'verification_token' => 'demo-qr-verify-2026-0001',
            'created_by' => $tiUser->id,
        ]);
        $outApproved->load('contact', 'template');
        $outApproved->update(['body_html' => $pdfService->renderBodyHtml($outApproved, $tplResmi, 'Dengan ini kami menyetujui jadwal pemeliharaan sistem jaringan sesuai proposal teknis yang diajukan.')]);
        ApprovalStep::create(['correspondence_id' => $outApproved->id, 'step_order' => 1, 'step_name' => 'Paraf Tata Usaha', 'approver_id' => $tu->id, 'status' => ApprovalStep::STATUS_APPROVED, 'acted_at' => now()->subDays(2)]);
        ApprovalStep::create(['correspondence_id' => $outApproved->id, 'step_order' => 2, 'step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id, 'status' => ApprovalStep::STATUS_APPROVED, 'acted_at' => now()->subDay()]);
        $pdfService->generatePdf($outApproved, true);

        // Outgoing 4: Sent externally (replying to $inCompleted)
        $outSent = Correspondence::create([
            'type' => Correspondence::TYPE_OUTGOING,
            'agenda_number' => 'SK/2026/12/0002',
            'letter_number' => 'SK/2026/12/0002',
            'subject' => 'Konfirmasi Kehadiran Rakor Penyaluran Bantuan Sosial',
            'summary' => 'Surat balasan resmi konfirmasi delegasi.',
            'template_id' => $tplResmi?->id,
            'letter_date' => now()->subDays(6)->toDateString(),
            'classification_code' => '400',
            'priority' => Correspondence::PRIORITY_BIASA,
            'status' => Correspondence::STATUS_SENT,
            'contact_id' => $dinsos?->id,
            'parent_letter_id' => $inCompleted->id,
            'verification_token' => 'demo-qr-verify-2026-0002',
            'created_by' => $progUser->id,
        ]);
        $outSent->load('contact', 'template');
        $outSent->update(['body_html' => $pdfService->renderBodyHtml($outSent, $tplResmi, 'Kami mengonfirmasi kehadiran Kepala Bagian Program dalam Rakor Penyaluran Bantuan Sosial.')]);
        ApprovalStep::create(['correspondence_id' => $outSent->id, 'step_order' => 1, 'step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id, 'status' => ApprovalStep::STATUS_APPROVED, 'acted_at' => now()->subDays(6)]);
        $pdfService->generatePdf($outSent, true);

        FollowUp::create([
            'correspondence_id' => $outSent->id,
            'user_id' => null,
            'action_note' => 'Balasan WA Eksternal (Kepala Dinas Sosial): Terima kasih, surat konfirmasi sudah kami terima.',
            'progress_percent' => 100,
            'source' => FollowUp::SOURCE_WA_WEBHOOK,
            'created_at' => now()->subDays(5),
        ]);

        // Notification Logs (sent + 1 failed DLQ for demo Retry button)
        NotificationLog::create([
            'idempotency_key' => 'demo:wa:1',
            'channel' => NotificationLog::CHANNEL_WA,
            'recipient' => $pimpinan->phone,
            'event_type' => 'incoming.submitted.buttons',
            'correspondence_id' => $inSubmitted->id,
            'payload_json' => ['wa_type' => 'buttons', 'wa_payload' => ['body' => 'Demo notifikasi pimpinan']],
            'provider_message_id' => 'wamid_demo_001',
            'status' => NotificationLog::STATUS_SENT,
            'attempts' => 1,
            'sent_at' => now()->subHours(5),
        ]);
        NotificationLog::create([
            'idempotency_key' => 'demo:email:1',
            'channel' => NotificationLog::CHANNEL_EMAIL,
            'recipient' => $pimpinan->email,
            'event_type' => 'incoming.submitted.email',
            'correspondence_id' => $inSubmitted->id,
            'payload_json' => ['subject' => 'Surat Masuk AG-SM/2026/12/0001', 'body' => 'Demo email pimpinan'],
            'status' => NotificationLog::STATUS_SENT,
            'attempts' => 1,
            'sent_at' => now()->subHours(5),
        ]);
        NotificationLog::create([
            'idempotency_key' => 'demo:wa:dlq',
            'channel' => NotificationLog::CHANNEL_WA,
            'recipient' => '6281355556666',
            'event_type' => 'escalation.overdue.pic',
            'correspondence_id' => $inOverdue->id,
            'payload_json' => [
                'wa_type' => 'text',
                'wa_payload' => ['body' => 'Demo pengingat eskalasi overdue untuk Divisi TI'],
            ],
            'status' => NotificationLog::STATUS_FAILED,
            'attempts' => 3,
            'error_message' => 'Simulated timeout (Dead Letter Queue Demo — klik Retry untuk mengirim ulang)',
        ]);

        // Webhook Event sample
        WaWebhookEvent::create([
            'event_name' => 'message.received',
            'tenant_id' => '3',
            'sender_phone' => $progUser->phone,
            'payload_hash' => hash('sha256', 'demo-webhook-event-1'),
            'raw_payload' => ['event' => 'message.received', 'data' => ['message' => ['content' => 'SELESAI #AG-SM/2026/12/0006 Sudah dihadiri']]],
            'processed_at' => now()->subDays(5),
            'processing_status' => 'processed',
        ]);

        // Audit Logs (including confidential letter audit trail)
        AuditLog::create([
            'user_id' => $tu->id,
            'action' => 'incoming.submitted_to_leader',
            'auditable_type' => Correspondence::class,
            'auditable_id' => $inSubmitted->id,
            'new_values' => ['agenda_number' => $inSubmitted->agenda_number],
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subHours(5),
        ]);
        AuditLog::create([
            'user_id' => $tu->id,
            'action' => 'document.access_denied',
            'auditable_type' => Correspondence::class,
            'auditable_id' => $inSecret->id,
            'new_values' => ['reason' => 'rbac_or_confidential'],
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subHours(4),
        ]);
        AuditLog::create([
            'user_id' => $pimpinan->id,
            'action' => 'document.signed_url_issued',
            'auditable_type' => Correspondence::class,
            'auditable_id' => $inSecret->id,
            'new_values' => ['expires_minutes' => 15],
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subHours(3),
        ]);

        // Sync agenda sequences so newly created numbers continue seamlessly
        \App\Models\AgendaSequence::updateOrCreate(
            ['sequence_key' => 'incoming:' . now()->format('Y:m')],
            ['last_number' => 8]
        );
        \App\Models\AgendaSequence::updateOrCreate(
            ['sequence_key' => 'outgoing:' . now()->format('Y:m')],
            ['last_number' => 2]
        );

        Cache::forget('analytics.dashboard.summary');
    }
}
