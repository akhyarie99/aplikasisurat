<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $dir = Unit::updateOrCreate(
            ['code' => 'DIR'],
            ['name' => 'Direktorat Utama', 'parent_id' => null]
        );

        $units = [
            ['code' => 'TU', 'name' => 'Tata Usaha & Kearsipan', 'parent_id' => $dir->id],
            ['code' => 'PROG', 'name' => 'Bagian Program & Perencanaan', 'parent_id' => $dir->id],
            ['code' => 'KEU', 'name' => 'Bagian Keuangan & Aset', 'parent_id' => $dir->id],
            ['code' => 'SDM', 'name' => 'Bagian SDM & Umum', 'parent_id' => $dir->id],
            ['code' => 'TI', 'name' => 'Divisi Teknologi Informasi', 'parent_id' => $dir->id],
        ];

        foreach ($units as $unit) {
            Unit::updateOrCreate(['code' => $unit['code']], $unit);
        }
    }
}
