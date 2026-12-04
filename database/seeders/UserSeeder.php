<?php

namespace Database\Seeders;

use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $dir = Unit::where('code', 'DIR')->first();
        $tu = Unit::where('code', 'TU')->first();
        $prog = Unit::where('code', 'PROG')->first();
        $keu = Unit::where('code', 'KEU')->first();
        $ti = Unit::where('code', 'TI')->first();

        $password = Hash::make('password123');

        $users = [
            [
                'email' => 'admin@surat.local',
                'name' => 'Super Administrator',
                'phone' => '081100000001',
                'role' => User::ROLE_SUPER_ADMIN,
                'unit_id' => $ti?->id,
                'is_active' => true,
            ],
            [
                'email' => 'tu@surat.local',
                'name' => 'Siti Aminah (TU)',
                'phone' => '081100000002',
                'role' => User::ROLE_TU,
                'unit_id' => $tu?->id,
                'is_active' => true,
            ],
            [
                'email' => 'sekretaris@surat.local',
                'name' => 'Rina Kartika (Sekretaris)',
                'phone' => '081100000003',
                'role' => User::ROLE_SEKRETARIS,
                'unit_id' => $dir?->id,
                'is_active' => true,
            ],
            [
                'email' => 'pimpinan@surat.local',
                'name' => 'Dr. Hendra Wijaya (Direktur Utama)',
                'phone' => '08111222333',
                'role' => User::ROLE_PIMPINAN,
                'unit_id' => $dir?->id,
                'is_active' => true,
            ],
            [
                'email' => 'program@surat.local',
                'name' => 'Budi Santoso (Bagian Program)',
                'phone' => '08123456789',
                'role' => User::ROLE_UNIT_USER,
                'unit_id' => $prog?->id,
                'is_active' => true,
            ],
            [
                'email' => 'keuangan@surat.local',
                'name' => 'Dewi Lestari (Bagian Keuangan)',
                'phone' => '08129876543',
                'role' => User::ROLE_UNIT_USER,
                'unit_id' => $keu?->id,
                'is_active' => true,
            ],
            [
                'email' => 'ti@surat.local',
                'name' => 'Andi Pratama (Divisi TI)',
                'phone' => '081355556666',
                'role' => User::ROLE_UNIT_USER,
                'unit_id' => $ti?->id,
                'is_active' => true,
            ],
        ];

        foreach ($users as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                array_merge($data, ['password' => $password, 'email_verified_at' => now()])
            );

            if ($data['role'] === User::ROLE_PIMPINAN && $dir) {
                $dir->update(['head_user_id' => $user->id]);
            }
            if ($data['email'] === 'program@surat.local' && $prog) {
                $prog->update(['head_user_id' => $user->id]);
            }
            if ($data['email'] === 'keuangan@surat.local' && $keu) {
                $keu->update(['head_user_id' => $user->id]);
            }
            if ($data['email'] === 'ti@surat.local' && $ti) {
                $ti->update(['head_user_id' => $user->id]);
            }
        }
    }
}
