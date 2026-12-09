<?php

namespace Database\Seeders;

use App\Models\LetterTemplate;
use Illuminate\Database\Seeder;

class LetterTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $headerBlock = '<table style="width:100%;border-collapse:collapse;margin-bottom:14px;">'
            . '<tr>'
            . '<td style="width:58%;vertical-align:top;padding:0;">'
            . '<table style="border-collapse:collapse;width:100%;">'
            . '<tr><td style="width:74px;padding:1px 0;">Nomor</td><td style="width:12px;padding:1px 0;">:</td><td style="padding:1px 0;">{{nomor_surat}}</td></tr>'
            . '<tr><td style="padding:1px 0;">Lampiran</td><td style="padding:1px 0;">:</td><td style="padding:1px 0;">{{lampiran}}</td></tr>'
            . '<tr><td style="padding:1px 0;">Hal</td><td style="padding:1px 0;">:</td><td style="padding:1px 0;"><strong>{{perihal}}</strong></td></tr>'
            . '</table>'
            . '</td>'
            . '<td style="width:42%;vertical-align:top;text-align:right;padding:0;">{{kota_tanggal_kanan}}</td>'
            . '</tr>'
            . '</table>';

        $recipientBlock = '<p style="margin:10px 0 14px 0;">Ykh.<br>{{penerima_blok}}<br>Di &ndash;<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Tempat</p>';

        $templates = [
            [
                'code' => 'SURAT_RESMI',
                'name' => 'Surat Dinas Resmi Standar',
                'header_html' => '<div style="text-align:center;border-bottom:3px double #1e293b;padding-bottom:10px;margin-bottom:20px;"><h2 style="margin:0;font-size:16px;text-transform:uppercase;">PEMERINTAH / ORGANISASI PUSAT</h2><p style="margin:2px 0;font-size:12px;">Jl. Merdeka Utama No. 10, Jakarta Pusat 10110 | Telp: (021) 555-0199</p></div>',
                'body_template' => $headerBlock . $recipientBlock . '<p>Dengan hormat,</p><div>{{isi_surat}}</div><p style="margin-top:10px;">Demikian kami sampaikan, atas perhatian dan kerja samanya diucapkan terima kasih.</p>',
                'footer_html' => '<div style="margin-top:32px;text-align:right;"><p>Hormat kami,<br><strong>Pimpinan Organisasi</strong></p></div>',
                'is_active' => true,
            ],
            [
                'code' => 'SURAT_RESMI_ISLAMI',
                'name' => 'Surat Resmi Yayasan / Sekolah Islam',
                'header_html' => '',
                'body_template' => $headerBlock
                    . $recipientBlock
                    . '<p><em>Assalamu`alaikum warahmatullahi wabarakatuh.</em></p>'
                    . '<p>Segala puji bagi Allah <em>subhanahu wa ta\'ala</em>, Tuhan Yang Maha Menguasai bumi beserta isinya. Semoga kita senantiasa berada dalam bimbingan dan lindungan-Nya. <em>Aamiin.</em> Sholawat dan salam senantiasa tercurah kepada junjungan kita Nabi Muhammad <em>sallallahu alaihi wasallam</em>.</p>'
                    . '<div>{{isi_surat}}</div>'
                    . '<p style="margin-top:10px;">Demikian surat ini kami sampaikan. Atas perhatian dan kerja samanya kami ucapkan terima kasih.</p>'
                    . '<p><em>Wassalamu`alaikum warahmatullahi wabarakatuh.</em></p>',
                'footer_html' => '',
                'is_active' => true,
            ],
            [
                'code' => 'SURAT_UNDANGAN',
                'name' => 'Surat Undangan Rapat',
                'header_html' => '<div style="text-align:center;border-bottom:3px double #1e293b;padding-bottom:10px;margin-bottom:20px;"><h2 style="margin:0;font-size:16px;text-transform:uppercase;">PEMERINTAH / ORGANISASI PUSAT</h2><p style="margin:2px 0;font-size:12px;">Sekretariat & Tata Usaha | Email: sekretariat@surat.local</p></div>',
                'body_template' => $headerBlock . $recipientBlock . '<p>Dengan hormat,</p><p>Sehubungan dengan {{perihal}}, kami mengundang Bapak/Ibu untuk hadir pada kegiatan dimaksud:</p><div>{{isi_surat}}</div><p style="margin-top:10px;">Atas kehadiran dan partisipasinya kami ucapkan terima kasih.</p>',
                'footer_html' => '<div style="margin-top:32px;text-align:right;"><p>Mengetahui,<br><strong>Direktur Utama</strong></p></div>',
                'is_active' => true,
            ],
            [
                'code' => 'SURAT_BALASAN',
                'name' => 'Surat Balasan Resmi',
                'header_html' => '<div style="text-align:center;border-bottom:3px double #1e293b;padding-bottom:10px;margin-bottom:20px;"><h2 style="margin:0;font-size:16px;text-transform:uppercase;">PEMERINTAH / ORGANISASI PUSAT</h2><p style="margin:2px 0;font-size:12px;">Jl. Merdeka Utama No. 10, Jakarta Pusat 10110</p></div>',
                'body_template' => $headerBlock . $recipientBlock . '<p>Dengan hormat,</p><div>{{isi_surat}}</div><p style="margin-top:10px;">Demikian surat balasan ini kami sampaikan. Atas perhatian dan kerja sama Bapak/Ibu kami ucapkan terima kasih.</p>',
                'footer_html' => '<div style="margin-top:32px;text-align:right;"><p>Hormat kami,<br><strong>Pimpinan</strong></p></div>',
                'is_active' => true,
            ],
            [
                'code' => 'SURAT_KEPUTUSAN',
                'name' => 'Surat Keputusan (SK)',
                'header_html' => '',
                'body_template' => '<div style="text-align:center;margin-bottom:14px;"><div style="font-size:13pt;font-weight:bold;text-decoration:underline;letter-spacing:2px;">SURAT KEPUTUSAN</div><div>Nomor: {{nomor_surat}}</div><p style="margin-top:10px;"><strong>Tentang :</strong><br>{{perihal}}</p></div><div>{{isi_surat}}</div>',
                'footer_html' => '',
                'is_active' => true,
            ],
        ];

        foreach ($templates as $tpl) {
            LetterTemplate::updateOrCreate(['code' => $tpl['code']], $tpl);
        }
    }
}
