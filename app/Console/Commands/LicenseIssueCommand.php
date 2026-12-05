<?php

namespace App\Console\Commands;

use App\Services\LicenseService;
use Illuminate\Console\Command;

class LicenseIssueCommand extends Command
{
    protected $signature = 'license:issue
        {--client= : Nama instansi/klien}
        {--domains= : Domain diizinkan, pisahkan koma (cth: surat.dinas.go.id,www.surat.dinas.go.id)}
        {--ips= : IP server diizinkan (opsional, pisahkan koma)}
        {--fingerprint= : Server Fingerprint ID (opsional untuk mengunci ke 1 mesin)}
        {--expires= : Tanggal kedaluwarsa YYYY-MM-DD (default: +1 tahun)}
        {--private-key= : Path ke vendor_private.pem}
        {--out= : Path output license.key}';

    protected $description = 'Terbitkan file license.key bertanda tangan digital untuk domain & server tertentu.';

    public function handle(LicenseService $licenseService): int
    {
        $privatePath = $this->option('private-key') ?: storage_path('app/vendor_private.pem');
        if (! is_readable($privatePath)) {
            $this->error("Private key tidak ditemukan di {$privatePath}. Jalankan 'php artisan license:keygen' terlebih dahulu.");
            return self::FAILURE;
        }

        $client = (string) ($this->option('client') ?: $this->ask('Nama Klien / Instansi', 'Instansi Resmi'));
        $domainsRaw = (string) ($this->option('domains') ?: $this->ask('Domain yang diizinkan (pisahkan koma)', '127.0.0.1,localhost'));
        $ipsRaw = (string) ($this->option('ips') ?? '');
        $fingerprint = (string) ($this->option('fingerprint') ?? '');
        $expires = (string) ($this->option('expires') ?: now()->addYear()->toDateString());
        $outPath = (string) ($this->option('out') ?: storage_path('app/license.key'));

        $payload = [
            'client' => $client,
            'allowed_domains' => array_values(array_filter(array_map('trim', explode(',', $domainsRaw)))),
            'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', $ipsRaw)))),
            'machine_fingerprint' => trim($fingerprint),
            'expires_at' => $expires,
        ];

        $signedJson = $licenseService->issueLicense((string) file_get_contents($privatePath), $payload);
        file_put_contents($outPath, $signedJson);

        $this->info("Lisensi resmi berhasil diterbitkan ke: {$outPath}");
        $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
