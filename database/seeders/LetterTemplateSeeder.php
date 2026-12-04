<?php

namespace Database\Seeders;

use App\Models\LetterTemplate;
use Illuminate\Database\Seeder;

class LetterTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'code' => 'SURAT_RESMI',
                'name' => 'Surat Dinas Resmi Standar',
                'header_html' => '<div style="text-align:center;border-bottom:3px double #1e293b;padding-bottom:10px;margin-bottom:20px;"><h2 style="margin:0;font-size:16px;text-transform:uppercase;">PEMERINTAH / ORGANISASI PUSAT</h2><p style="margin:2px 0;font-size:12px;">Jl. Merdeka Utama No. 10, Jakarta Pusat 10110 | Telp: (021) 555-0199</p></div>',
                'body_template' => '<p>Nomor : {{nomor_surat}}<br>Tanggal : {{tanggal}}<br>Perihal : <strong>{{perihal}}</strong></p><p>Kepada Yth.<br><strong>{{penerima}}</strong><br>di Tempat</p><p>Dengan hormat,</p><p>{{isi_surat}}</p><p>Demikian kami sampaikan, atas perhatian dan kerja samanya diucapkan terima kasih.</p>',
                'footer_html' => '<div style="margin-top:32px;text-align:right;"><p>Hormat kami,<br><strong>Pimpinan Organisasi</strong></p></div>',
                'is_active' => true,
            ],
            [
                'code' => 'SURAT_UNDANGAN',
                'name' => 'Surat Undangan Rapat',
                'header_html' => '<div style="text-align:center;border-bottom:3px double #1e293b;padding-bottom:10px;margin-bottom:20px;"><h2 style="margin:0;font-size:16px;text-transform:uppercase;">PEMERINTAH / ORGANISASI PUSAT</h2><p style="margin:2px 0;font-size:12px;">Sekretariat & Tata Usaha | Email: sekretariat@surat.local</p></div>',
                'body_template' => '<p>Nomor : {{nomor_surat}}<br>Tanggal : {{tanggal}}<br>Perihal : <strong>Undangan — {{perihal}}</strong></p><p>Yth. {{penerima}}</p><p>Sehubungan dengan {{perihal}}, kami mengundang Bapak/Ibu untuk hadir pada kegiatan yang dimaksud:</p><p>{{isi_surat}}</p><p>Atas kehadiran dan partisipasinya kami ucapkan terima kasih.</p>',
                'footer_html' => '<div style="margin-top:32px;text-align:right;"><p>Mengetahui,<br><strong>Direktur Utama</strong></p></div>',
                'is_active' => true,
            ],
        ];

        foreach ($templates as $tpl) {
            LetterTemplate::updateOrCreate(['code' => $tpl['code']], $tpl);
        }
    }
}
