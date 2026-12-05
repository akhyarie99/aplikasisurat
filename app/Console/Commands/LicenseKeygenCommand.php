<?php

namespace App\Console\Commands;

use App\Services\LicenseService;
use Illuminate\Console\Command;

class LicenseKeygenCommand extends Command
{
    protected $signature = 'license:keygen {--force : Timpa keypair yang sudah ada}';
    protected $description = 'Generate RSA-2048 Private Key (vendor rahasia) dan Public Key (disertakan di aplikasi).';

    public function handle(LicenseService $licenseService): int
    {
        $privatePath = storage_path('app/vendor_private.pem');
        $publicPath = config_path('license_public.pem');

        if ((file_exists($privatePath) || file_exists($publicPath)) && ! $this->option('force')) {
            $this->warn('Keypair sudah ada. Gunakan --force jika benar-benar ingin membuat ulang (lisensi lama akan tidak berlaku!).');
            return self::FAILURE;
        }

        $keys = $licenseService->generateKeyPair();
        file_put_contents($privatePath, $keys['private']);
        file_put_contents($publicPath, $keys['public']);

        $this->info('Keypair lisensi berhasil dibuat:');
        $this->line("• Private Key (SIMPAN RAHASIA, JANGAN DEPLOY KE KLIEN): {$privatePath}");
        $this->line("• Public Key (Deploy bersama kode aplikasi): {$publicPath}");

        return self::SUCCESS;
    }
}
