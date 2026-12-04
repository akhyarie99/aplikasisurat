<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SystemSettingSeeder::class,
            UnitSeeder::class,
            UserSeeder::class,
            ClassificationCodeSeeder::class,
            LetterTemplateSeeder::class,
            ContactSeeder::class,
        ]);
    }
}
