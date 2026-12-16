<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PeranSeeder::class,
            DataAwalSeeder::class,
            M2PerencanaanSeeder::class,
            PerencanaanComprehensiveDataSeeder::class,  // ⭐ 60+ KOMODITAS COMPREHENSIVE
            KonsinyasiDemoSeeder::class,
        ]);
        // Provisioning database akuntansi terpisah (6 tabel dosen + COA + setting_jurnal) per entitas
        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') {
            \App\Services\TenantAkuntansiService::provisionAllTenants();
        }
    }
}
