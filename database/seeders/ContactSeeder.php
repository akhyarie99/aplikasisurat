<?php

namespace Database\Seeders;

use App\Models\Contact;
use Illuminate\Database\Seeder;

class ContactSeeder extends Seeder
{
    public function run(): void
    {
        $contacts = [
            [
                'name' => 'Kepala Dinas Sosial',
                'organization' => 'Dinas Sosial Provinsi',
                'phone' => '081199887766',
                'email' => 'dinsos@contoh.go.id',
                'type' => Contact::TYPE_GOVERNMENT,
                'address' => 'Jl. Kebon Sirih No. 45, Jakarta',
            ],
            [
                'name' => 'PT Mitra Digital Nusantara',
                'organization' => 'PT Mitra Digital Nusantara',
                'phone' => '081222334455',
                'email' => 'corporate@mitradigital.co.id',
                'type' => Contact::TYPE_VENDOR,
                'address' => 'Menara Sudirman Lt. 12, Jakarta',
            ],
            [
                'name' => 'Bappeda Kota',
                'organization' => 'Badan Perencanaan Pembangunan Daerah',
                'phone' => '081344556677',
                'email' => 'sekretariat@bappeda.go.id',
                'type' => Contact::TYPE_GOVERNMENT,
                'address' => 'Komplek Perkantoran Pemda Blok A',
            ],
        ];

        foreach ($contacts as $contact) {
            Contact::updateOrCreate(['email' => $contact['email']], $contact);
        }
    }
}
