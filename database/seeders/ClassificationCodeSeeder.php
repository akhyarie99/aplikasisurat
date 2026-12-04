<?php

namespace Database\Seeders;

use App\Models\ClassificationCode;
use Illuminate\Database\Seeder;

class ClassificationCodeSeeder extends Seeder
{
    public function run(): void
    {
        $codes = [
            ['code' => '000', 'name' => 'Umum', 'retention_active_years' => 2, 'retention_inactive_years' => 3],
            ['code' => '005', 'name' => 'Undangan / Rapat Koordinasi', 'retention_active_years' => 1, 'retention_inactive_years' => 2],
            ['code' => '100', 'name' => 'Pemerintahan & Kerja Sama', 'retention_active_years' => 3, 'retention_inactive_years' => 5],
            ['code' => '400', 'name' => 'Kesejahteraan & Program Sosial', 'retention_active_years' => 3, 'retention_inactive_years' => 5],
            ['code' => '800', 'name' => 'Kepegawaian / SDM', 'retention_active_years' => 5, 'retention_inactive_years' => 10],
            ['code' => '900', 'name' => 'Keuangan & Anggaran', 'retention_active_years' => 5, 'retention_inactive_years' => 10],
        ];

        foreach ($codes as $item) {
            ClassificationCode::updateOrCreate(['code' => $item['code']], $item);
        }
    }
}
