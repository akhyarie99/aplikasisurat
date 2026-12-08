<?php

namespace App\Console\Commands;

use App\Models\Correspondence;
use App\Models\NotificationLog;
use App\Services\WaResponderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TestWaCommand extends Command
{
    protected $signature = 'correspondence:test-wa {phone : Nomor tujuan (mis. 6282323026919)} {--message= : Pesan custom} {--with-pdf : Sekalian kirim lampiran PDF contoh}';
    protected $description = 'Uji kirim pesan WhatsApp (teks dan opsional lampiran PDF) melalui WaResponderService.';

    public function handle(WaResponderService $wa): int
    {
        $phone = $wa->formatTarget((string) $this->argument('phone'));
        $brandFooter = NotificationService::messageFooter();
        $message = $this->option('message')
            ?: "*UJI KONEKSI WHATSAPP*\n"
                . "Integrasi API crm.waresponder.com pada sistem {$brandFooter} berhasil terhubung.\n"
                . "Waktu: " . now('Asia/Jakarta')->format('d M Y, H:i:s') . " WIB\n"
                . "Tautan Uji Disposisi:\n" . rtrim((string) config('app.url'), '/') . "/m/disp/demo-magic-disposition-token-2026\n\n"
                . $brandFooter;

        try {
            $response = $wa->sendText($phone, $message);

            NotificationLog::create([
                'idempotency_key' => 'test:wa:' . $phone . ':' . Str::uuid(),
                'channel' => NotificationLog::CHANNEL_WA,
                'recipient' => $phone,
                'event_type' => 'manual.test_wa',
                'payload_json' => ['wa_type' => 'text', 'wa_payload' => ['text' => $message]],
                'provider_message_id' => $response['message_id'] ?? $response['data']['id'] ?? null,
                'status' => NotificationLog::STATUS_SENT,
                'attempts' => 1,
                'sent_at' => now(),
            ]);

            $this->info("Pesan teks berhasil dikirim ke {$phone}!");
            $this->line(json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            if ($this->option('with-pdf')) {
                $letter = Correspondence::whereNotNull('file_path')->first();
                $disk = config('correspondence.storage_disk', 'private');
                if ($letter && Storage::disk($disk)->exists($letter->file_path)) {
                    $b64 = base64_encode(Storage::disk($disk)->get($letter->file_path));
                    $docRes = $wa->sendDocument(
                        $phone,
                        null,
                        'Contoh-Surat-Resmi.pdf',
                        "Lampiran Contoh Surat\nPerihal: {$letter->subject}",
                        'application/pdf',
                        $b64
                    );

                    NotificationLog::create([
                        'idempotency_key' => 'test:wa_doc:' . $phone . ':' . Str::uuid(),
                        'channel' => NotificationLog::CHANNEL_WA,
                        'recipient' => $phone,
                        'event_type' => 'manual.test_wa_doc',
                        'correspondence_id' => $letter->id,
                        'payload_json' => ['wa_type' => 'document', 'wa_payload' => ['filename' => 'Contoh-Surat-Resmi.pdf']],
                        'provider_message_id' => $docRes['message_id'] ?? $docRes['data']['id'] ?? null,
                        'status' => NotificationLog::STATUS_SENT,
                        'attempts' => 1,
                        'sent_at' => now(),
                    ]);

                    $this->info("Lampiran PDF berhasil dikirim ke {$phone}!");
                    $this->line(json_encode($docRes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                }
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            NotificationLog::create([
                'idempotency_key' => 'test:wa:err:' . $phone . ':' . Str::uuid(),
                'channel' => NotificationLog::CHANNEL_WA,
                'recipient' => $phone,
                'event_type' => 'manual.test_wa',
                'payload_json' => ['wa_type' => 'text', 'wa_payload' => ['text' => $message]],
                'status' => NotificationLog::STATUS_FAILED,
                'attempts' => 1,
                'error_message' => $e->getMessage(),
            ]);

            $this->error("Gagal mengirim ke {$phone}: " . $e->getMessage());

            return self::FAILURE;
        }
    }
}
