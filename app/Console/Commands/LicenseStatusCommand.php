<?php

namespace App\Console\Commands;

use App\Services\LicenseService;
use Illuminate\Console\Command;

class LicenseStatusCommand extends Command
{
    protected $signature = 'license:status';
    protected $description = 'Tampilkan Server Fingerprint ID dan status lisensi saat ini.';

    public function handle(LicenseService $licenseService): int
    {
        $result = $licenseService->verify();

        $this->info('Status Lisensi: ' . ($result['valid'] ? 'VALID' : 'TIDAK VALID'));
        $this->line('Enforced: ' . (config('license.enforced') ? 'Ya (Strict)' : 'Tidak (Dev Mode)'));
        $this->line('Keterangan: ' . $result['reason']);
        $this->line('Hostname: ' . $result['server']['hostname']);
        $this->line('Server IP: ' . $result['server']['server_ip']);
        $this->line('Server Fingerprint ID: ' . $result['server']['fingerprint']);

        if ($result['payload']) {
            $this->line('Payload Lisensi: ' . json_encode($result['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        return self::SUCCESS;
    }
}
