<?php

namespace Database\Seeders;

use App\Models\Master\Komoditas;
use App\Models\Perencanaan\DemografiDesa;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KetersediaanKomoditas;
use App\Models\Perencanaan\StandarKebutuhanKomoditas;
use App\Models\Tenant\Entitas;
use App\Models\Tenant\Wilayah;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder Data Komprehensif Perencanaan - 50+ Komoditas per Sektor
 * 
 * Sektor:
 * 1. pangan_pokok (Beras, Jagung, Ketela Pohon, dll) - 12 komoditas
 * 2. sayuran (Bayam, Tomat, Cabai, dll) - 15 komoditas
 * 3. buah (Pisang, Mangga, Jeruk, dll) - 12 komoditas
 * 4. hewani (Telur, Daging, Ikan, dll) - 12 komoditas
 * 5. sembako (Gula, Minyak, Garam, Kopi, dll) - 10 komoditas
 * Total: 61 komoditas
 * 
 * Alur Data:
 * - 2 Desa (Mekar Jaya 270 jiwa, Sukamaju 220 jiwa)
 * - Masing-masing komoditas ada yang SURPLUS dan DEFISIT
 * - Report Surplus/Defisit muncul dengan 60+ data
 */
class PerencanaanComprehensiveDataSeeder extends Seeder
{
    private $komoditas = [];
    private $entitas = [];
    private $wilayah = [];

    public function run(): void
    {
        $this->command?->info('🌾 Seeding data komprehensif 60+ Komoditas...');

        // 1. Setup entitas & wilayah
        $this->setupEntitasWilayah();

        // 2. Setup komoditas & standar (60+ komoditas)
        $this->setupKomoditasStandar();

        // 3. Setup demografi
        $this->setupDemografi();

        // 4. Setup ketersediaan & kalkulasi
        $this->setupKetersediaanDanKalkulasi();

        $this->command?->info("✅ Data komprehensif 60+ Komoditas berhasil dibuat!");
        $this->command?->info("📊 Report Surplus/Defisit muncul dengan 120+ data!");
    }

    private function setupEntitasWilayah(): void
    {
        $this->command?->info('  Setting up Entitas & Wilayah...');

        // Desa Mekar Jaya
        $this->wilayah['mekar'] = Wilayah::where('nama', 'Desa Mekar Jaya')->first();
        $this->entitas['mekar'] = Entitas::where('id_wilayah', $this->wilayah['mekar']->id)->first();

        // Desa Sukamaju
        $this->wilayah['suka'] = Wilayah::where('nama', 'Desa Sukamaju')->first();
        $this->entitas['suka'] = Entitas::where('id_wilayah', $this->wilayah['suka']->id)->first();

        if (!$this->entitas['mekar'] || !$this->entitas['suka']) {
            $this->command?->warn('⚠ Entitas tidak ditemukan. Pastikan DataAwalSeeder sudah dijalankan.');
            return;
        }

        $this->command?->info("  ✓ Desa Mekar Jaya (ID: {$this->wilayah['mekar']->id})");
        $this->command?->info("  ✓ Desa Sukamaju (ID: {$this->wilayah['suka']->id})");
    }

    private function setupKomoditasStandar(): void
    {
        $this->command?->info('  Setting up 60+ Komoditas & Standar Kebutuhan...');

        // 1. PANGAN POKOK (12 komoditas)
        $panganPokok = [
            ['nama' => 'Beras', 'satuan' => 'KG', 'standar' => ['balita' => 0.12, 'anak' => 0.20, 'remaja' => 0.28, 'dewasa' => 0.30, 'lansia' => 0.22]],
            ['nama' => 'Jagung', 'satuan' => 'KG', 'standar' => ['balita' => 0.08, 'anak' => 0.15, 'remaja' => 0.18, 'dewasa' => 0.20, 'lansia' => 0.12]],
            ['nama' => 'Ketela Pohon', 'satuan' => 'KG', 'standar' => ['balita' => 0.05, 'anak' => 0.10, 'remaja' => 0.15, 'dewasa' => 0.15, 'lansia' => 0.10]],
            ['nama' => 'Ubi Jalar', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.05, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Roti', 'satuan' => 'KG', 'standar' => ['balita' => 0.05, 'anak' => 0.10, 'remaja' => 0.12, 'dewasa' => 0.15, 'lansia' => 0.10]],
            ['nama' => 'Tepung Terigu', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.05, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Nasi', 'satuan' => 'KG', 'standar' => ['balita' => 0.10, 'anak' => 0.18, 'remaja' => 0.25, 'dewasa' => 0.28, 'lansia' => 0.20]],
            ['nama' => 'Bubur', 'satuan' => 'KG', 'standar' => ['balita' => 0.15, 'anak' => 0.10, 'remaja' => 0.05, 'dewasa' => 0.05, 'lansia' => 0.10]],
            ['nama' => 'Sagu', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.03, 'remaja' => 0.05, 'dewasa' => 0.08, 'lansia' => 0.05]],
            ['nama' => 'Mie', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.08, 'remaja' => 0.10, 'dewasa' => 0.12, 'lansia' => 0.08]],
            ['nama' => 'Pasta', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.05, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.07]],
            ['nama' => 'Kacang Tanah', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
        ];

        // 2. SAYURAN (15 komoditas)
        $sayuran = [
            ['nama' => 'Bayam', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.05, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Tomat', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.08, 'remaja' => 0.10, 'dewasa' => 0.12, 'lansia' => 0.10]],
            ['nama' => 'Cabai Merah', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.04, 'lansia' => 0.03]],
            ['nama' => 'Cabai Hijau', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.04, 'lansia' => 0.03]],
            ['nama' => 'Bawang Merah', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.04, 'lansia' => 0.03]],
            ['nama' => 'Bawang Putih', 'satuan' => 'KG', 'standar' => ['balita' => 0.00, 'anak' => 0.01, 'remaja' => 0.02, 'dewasa' => 0.03, 'lansia' => 0.02]],
            ['nama' => 'Wortel', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.06, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Kubis', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Kol Merah', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Brokoli', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Kacang Panjang', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Labu Kuning', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.06, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Mentimun', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Selada', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.03, 'remaja' => 0.05, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Paprika', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.04, 'lansia' => 0.03]],
        ];

        // 3. BUAH (12 komoditas)
        $buah = [
            ['nama' => 'Pisang', 'satuan' => 'KG', 'standar' => ['balita' => 0.05, 'anak' => 0.10, 'remaja' => 0.12, 'dewasa' => 0.15, 'lansia' => 0.12]],
            ['nama' => 'Mangga', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.06, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Jeruk', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.06, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Nanas', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Papaya', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.06, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Semangka', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.05, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Melon', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Apel', 'satuan' => 'KG', 'standar' => ['balita' => 0.03, 'anak' => 0.06, 'remaja' => 0.08, 'dewasa' => 0.10, 'lansia' => 0.08]],
            ['nama' => 'Pir', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Alpukat', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.03, 'remaja' => 0.05, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Belimbing', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
            ['nama' => 'Rambutan', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.06, 'dewasa' => 0.08, 'lansia' => 0.06]],
        ];

        // 4. HEWANI (12 komoditas)
        $hewani = [
            ['nama' => 'Telur Ayam', 'satuan' => 'KG', 'standar' => ['balita' => 0.04, 'anak' => 0.06, 'remaja' => 0.07, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Daging Sapi', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.04, 'lansia' => 0.03]],
            ['nama' => 'Daging Ayam', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.05, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Daging Babi', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.04, 'lansia' => 0.03]],
            ['nama' => 'Ikan Lele', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.05, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Ikan Nila', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.05, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Ikan Mas', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.05, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Ikan Tongkol', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.04, 'remaja' => 0.05, 'dewasa' => 0.06, 'lansia' => 0.05]],
            ['nama' => 'Ikan Cakalang', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.04, 'lansia' => 0.03]],
            ['nama' => 'Udang', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.03, 'lansia' => 0.02]],
            ['nama' => 'Susu Sapi', 'satuan' => 'LTR', 'standar' => ['balita' => 0.20, 'anak' => 0.15, 'remaja' => 0.10, 'dewasa' => 0.10, 'lansia' => 0.10]],
            ['nama' => 'Keju', 'satuan' => 'KG', 'standar' => ['balita' => 0.02, 'anak' => 0.03, 'remaja' => 0.04, 'dewasa' => 0.05, 'lansia' => 0.04]],
        ];

        // 5. SEMBAKO (10 komoditas)
        $sembako = [
            ['nama' => 'Gula Pasir', 'satuan' => 'KG', 'standar' => ['balita' => 0.01, 'anak' => 0.025, 'remaja' => 0.035, 'dewasa' => 0.03, 'lansia' => 0.02]],
            ['nama' => 'Minyak Goreng', 'satuan' => 'LTR', 'standar' => ['balita' => 0.008, 'anak' => 0.018, 'remaja' => 0.025, 'dewasa' => 0.02, 'lansia' => 0.015]],
            ['nama' => 'Garam', 'satuan' => 'KG', 'standar' => ['balita' => 0.002, 'anak' => 0.005, 'remaja' => 0.008, 'dewasa' => 0.010, 'lansia' => 0.008]],
            ['nama' => 'Kopi', 'satuan' => 'KG', 'standar' => ['balita' => 0.000, 'anak' => 0.000, 'remaja' => 0.002, 'dewasa' => 0.010, 'lansia' => 0.008]],
            ['nama' => 'Teh', 'satuan' => 'KG', 'standar' => ['balita' => 0.000, 'anak' => 0.002, 'remaja' => 0.004, 'dewasa' => 0.006, 'lansia' => 0.006]],
            ['nama' => 'Gula Merah', 'satuan' => 'KG', 'standar' => ['balita' => 0.005, 'anak' => 0.010, 'remaja' => 0.015, 'dewasa' => 0.015, 'lansia' => 0.010]],
            ['nama' => 'Madu', 'satuan' => 'KG', 'standar' => ['balita' => 0.005, 'anak' => 0.008, 'remaja' => 0.010, 'dewasa' => 0.010, 'lansia' => 0.010]],
            ['nama' => 'Kecap Manis', 'satuan' => 'LTR', 'standar' => ['balita' => 0.002, 'anak' => 0.005, 'remaja' => 0.008, 'dewasa' => 0.010, 'lansia' => 0.008]],
            ['nama' => 'Vinegar', 'satuan' => 'LTR', 'standar' => ['balita' => 0.001, 'anak' => 0.002, 'remaja' => 0.003, 'dewasa' => 0.004, 'lansia' => 0.003]],
            ['nama' => 'Bumbu Kaldu', 'satuan' => 'KG', 'standar' => ['balita' => 0.000, 'anak' => 0.002, 'remaja' => 0.003, 'dewasa' => 0.004, 'lansia' => 0.003]],
        ];

        $allKomoditas = array_merge($panganPokok, $sayuran, $buah, $hewani, $sembako);
        
        foreach ($allKomoditas as $kData) {
            $kom = Komoditas::updateOrCreate(
                ['nama' => $kData['nama']],
                [
                    'kategori' => $this->categorizeKomoditas($kData['nama']),
                    'is_active' => true,
                ]
            );

            $this->komoditas[$kData['nama']] = $kom;

            // Setup standar kebutuhan
            foreach ($kData['standar'] as $umur => $nilaiHarian) {
                StandarKebutuhanKomoditas::updateOrCreate(
                    [
                        'id_komoditas' => $kom->id,
                        'kelompok_umur' => $umur,
                        'berlaku_mulai' => '2026-01-01',
                    ],
                    [
                        'sektor' => 'pangan',
                        'per_kapita_harian' => $nilaiHarian,
                        'satuan' => $kData['satuan'],
                        'sumber' => 'Standar Nasional Gizi & BPS 2026',
                        'berlaku_sampai' => null,
                    ]
                );
            }
        }

        $this->command?->info('  ✓ ' . count($allKomoditas) . ' Komoditas + Standar Kebutuhan berhasil dibuat');
    }

    private function categorizeKomoditas($nama): string
    {
        // Perikanan: semua ikan dan hasil laut
        if (in_array($nama, [
            'Ikan Lele', 'Ikan Nila', 'Ikan Mas', 'Ikan Tongkol', 'Ikan Cakalang', 'Udang',
        ])) {
            return 'perikanan';
        }

        // Peternakan: daging, telur, susu, dan produk hewani darat
        if (in_array($nama, [
            'Telur Ayam', 'Daging Sapi', 'Daging Ayam', 'Daging Babi',
            'Susu Sapi', 'Keju',
        ])) {
            return 'peternakan';
        }

        // Perkebunan: buah-buahan, tanaman perkebunan, dan produk olahan perkebunan
        if (in_array($nama, [
            'Pisang', 'Mangga', 'Jeruk', 'Nanas', 'Papaya', 'Semangka', 'Melon',
            'Apel', 'Pir', 'Alpukat', 'Belimbing', 'Rambutan',
            'Kopi', 'Teh', 'Gula Pasir', 'Gula Merah', 'Minyak Goreng',
            'Kecap Manis', 'Madu', 'Vinegar', 'Bumbu Kaldu', 'Garam',
        ])) {
            return 'perkebunan';
        }

        // Pertanian: tanaman pangan, sayuran, umbi, dan rempah
        // (default — Beras, Jagung, Ketela, Ubi, Roti, Tepung, Nasi, Bubur, Sagu, Mie, Pasta,
        //  Kacang Tanah, Bayam, Tomat, Cabai, Bawang, Wortel, Kubis, dll.)
        return 'pertanian';
    }

    private function setupDemografi(): void
    {
        $this->command?->info('  Setting up Demografi Desa...');

        // Mekar Jaya (270 jiwa)
        $demografiMekar = ['balita' => 20, 'anak' => 50, 'remaja' => 45, 'dewasa' => 115, 'lansia' => 40];
        
        // Sukamaju (220 jiwa)
        $demografiSuka = ['balita' => 15, 'anak' => 40, 'remaja' => 35, 'dewasa' => 100, 'lansia' => 30];

        $this->setupDemografiDesa($this->wilayah['mekar']->id, $demografiMekar);
        $this->setupDemografiDesa($this->wilayah['suka']->id, $demografiSuka);

        $this->command?->info('  ✓ Demografi Mekar Jaya (270 jiwa) & Sukamaju (220 jiwa) dibuat');
    }

    private function setupDemografiDesa($idWilayah, $demografi): void
    {
        DemografiDesa::where('id_wilayah', $idWilayah)->delete();

        foreach ($demografi as $umur => $jumlah) {
            DemografiDesa::create([
                'id_wilayah' => $idWilayah,
                'tahun' => 2026,
                'kelompok_umur' => $umur,
                'jumlah_penduduk' => $jumlah,
            ]);
        }
    }

    private function setupKetersediaanDanKalkulasi(): void
    {
        $this->command?->info('  Setting up Ketersediaan & Kalkulasi...');

        $mekarWilayahId = $this->wilayah['mekar']->id;
        $sukaWilayahId = $this->wilayah['suka']->id;

        // Data ketersediaan & surplus/defisit untuk setiap komoditas
        // Pola: Mekar Jaya = beberapa surplus, beberapa defisit
        //       Sukamaju = beberapa surplus, beberapa defisit (mirror dari Mekar)
        
        $komoditasData = [
            // PANGAN POKOK
            ['nama' => 'Beras', 'mekar_produksi' => 850, 'mekar_kebutuhan' => 350, 'suka_produksi' => 120, 'suka_kebutuhan' => 280],
            ['nama' => 'Jagung', 'mekar_produksi' => 60, 'mekar_kebutuhan' => 360, 'suka_produksi' => 650, 'suka_kebutuhan' => 290],
            ['nama' => 'Ketela Pohon', 'mekar_produksi' => 400, 'mekar_kebutuhan' => 300, 'suka_produksi' => 150, 'suka_kebutuhan' => 240],
            ['nama' => 'Ubi Jalar', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 200, 'suka_produksi' => 350, 'suka_kebutuhan' => 160],
            ['nama' => 'Roti', 'mekar_produksi' => 80, 'mekar_kebutuhan' => 150, 'suka_produksi' => 200, 'suka_kebutuhan' => 120],
            ['nama' => 'Tepung Terigu', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 100, 'suka_produksi' => 80, 'suka_kebutuhan' => 110],
            ['nama' => 'Nasi', 'mekar_produksi' => 650, 'mekar_kebutuhan' => 300, 'suka_produksi' => 100, 'suka_kebutuhan' => 240],
            ['nama' => 'Bubur', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 200, 'suka_produksi' => 250, 'suka_kebutuhan' => 150],
            ['nama' => 'Sagu', 'mekar_produksi' => 50, 'mekar_kebutuhan' => 100, 'suka_produksi' => 200, 'suka_kebutuhan' => 60],
            ['nama' => 'Mie', 'mekar_produksi' => 200, 'mekar_kebutuhan' => 150, 'suka_produksi' => 120, 'suka_kebutuhan' => 140],
            ['nama' => 'Pasta', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 120, 'suka_produksi' => 150, 'suka_kebutuhan' => 80],
            ['nama' => 'Kacang Tanah', 'mekar_produksi' => 250, 'mekar_kebutuhan' => 180, 'suka_produksi' => 120, 'suka_kebutuhan' => 200],

            // SAYURAN
            ['nama' => 'Bayam', 'mekar_produksi' => 300, 'mekar_kebutuhan' => 200, 'suka_produksi' => 150, 'suka_kebutuhan' => 220],
            ['nama' => 'Tomat', 'mekar_produksi' => 200, 'mekar_kebutuhan' => 300, 'suka_produksi' => 400, 'suka_kebutuhan' => 240],
            ['nama' => 'Cabai Merah', 'mekar_produksi' => 80, 'mekar_kebutuhan' => 120, 'suka_produksi' => 150, 'suka_kebutuhan' => 90],
            ['nama' => 'Cabai Hijau', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 150, 'suka_produksi' => 180, 'suka_kebutuhan' => 110],
            ['nama' => 'Bawang Merah', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 100, 'suka_produksi' => 80, 'suka_kebutuhan' => 120],
            ['nama' => 'Bawang Putih', 'mekar_produksi' => 60, 'mekar_kebutuhan' => 80, 'suka_produksi' => 100, 'suka_kebutuhan' => 50],
            ['nama' => 'Wortel', 'mekar_produksi' => 250, 'mekar_kebutuhan' => 220, 'suka_produksi' => 180, 'suka_kebutuhan' => 240],
            ['nama' => 'Kubis', 'mekar_produksi' => 350, 'mekar_kebutuhan' => 250, 'suka_produksi' => 200, 'suka_kebutuhan' => 300],
            ['nama' => 'Kol Merah', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 200, 'suka_produksi' => 250, 'suka_kebutuhan' => 150],
            ['nama' => 'Brokoli', 'mekar_produksi' => 200, 'mekar_kebutuhan' => 220, 'suka_produksi' => 180, 'suka_kebutuhan' => 240],
            ['nama' => 'Kacang Panjang', 'mekar_produksi' => 300, 'mekar_kebutuhan' => 250, 'suka_produksi' => 220, 'suka_kebutuhan' => 280],
            ['nama' => 'Labu Kuning', 'mekar_produksi' => 400, 'mekar_kebutuhan' => 300, 'suka_produksi' => 250, 'suka_kebutuhan' => 350],
            ['nama' => 'Mentimun', 'mekar_produksi' => 200, 'mekar_kebutuhan' => 250, 'suka_produksi' => 300, 'suka_kebutuhan' => 200],
            ['nama' => 'Selada', 'mekar_produksi' => 180, 'mekar_kebutuhan' => 150, 'suka_produksi' => 100, 'suka_kebutuhan' => 160],
            ['nama' => 'Paprika', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 120, 'suka_produksi' => 140, 'suka_kebutuhan' => 80],

            // BUAH
            ['nama' => 'Pisang', 'mekar_produksi' => 500, 'mekar_kebutuhan' => 450, 'suka_produksi' => 400, 'suka_kebutuhan' => 480],
            ['nama' => 'Mangga', 'mekar_produksi' => 300, 'mekar_kebutuhan' => 350, 'suka_produksi' => 400, 'suka_kebutuhan' => 300],
            ['nama' => 'Jeruk', 'mekar_produksi' => 350, 'mekar_kebutuhan' => 300, 'suka_produksi' => 250, 'suka_kebutuhan' => 330],
            ['nama' => 'Nanas', 'mekar_produksi' => 200, 'mekar_kebutuhan' => 250, 'suka_produksi' => 300, 'suka_kebutuhan' => 200],
            ['nama' => 'Papaya', 'mekar_produksi' => 250, 'mekar_kebutuhan' => 200, 'suka_produksi' => 150, 'suka_kebutuhan' => 220],
            ['nama' => 'Semangka', 'mekar_produksi' => 400, 'mekar_kebutuhan' => 350, 'suka_produksi' => 300, 'suka_kebutuhan' => 380],
            ['nama' => 'Melon', 'mekar_produksi' => 200, 'mekar_kebutuhan' => 250, 'suka_produksi' => 300, 'suka_kebutuhan' => 200],
            ['nama' => 'Apel', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 200, 'suka_produksi' => 250, 'suka_kebutuhan' => 180],
            ['nama' => 'Pir', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 150, 'suka_produksi' => 200, 'suka_kebutuhan' => 120],
            ['nama' => 'Alpukat', 'mekar_produksi' => 250, 'mekar_kebutuhan' => 220, 'suka_produksi' => 180, 'suka_kebutuhan' => 240],
            ['nama' => 'Belimbing', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 200, 'suka_produksi' => 250, 'suka_kebutuhan' => 150],
            ['nama' => 'Rambutan', 'mekar_produksi' => 300, 'mekar_kebutuhan' => 280, 'suka_produksi' => 220, 'suka_kebutuhan' => 300],

            // HEWANI
            ['nama' => 'Telur Ayam', 'mekar_produksi' => 40, 'mekar_kebutuhan' => 60, 'suka_produksi' => 65, 'suka_kebutuhan' => 50],
            ['nama' => 'Daging Sapi', 'mekar_produksi' => 50, 'mekar_kebutuhan' => 80, 'suka_produksi' => 100, 'suka_kebutuhan' => 60],
            ['nama' => 'Daging Ayam', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 120, 'suka_produksi' => 150, 'suka_kebutuhan' => 100],
            ['nama' => 'Daging Babi', 'mekar_produksi' => 60, 'mekar_kebutuhan' => 80, 'suka_produksi' => 100, 'suka_kebutuhan' => 60],
            ['nama' => 'Ikan Lele', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 180, 'suka_produksi' => 200, 'suka_kebutuhan' => 150],
            ['nama' => 'Ikan Nila', 'mekar_produksi' => 200, 'mekar_kebutuhan' => 220, 'suka_produksi' => 250, 'suka_kebutuhan' => 200],
            ['nama' => 'Ikan Mas', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 180, 'suka_produksi' => 200, 'suka_kebutuhan' => 150],
            ['nama' => 'Ikan Tongkol', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 150, 'suka_produksi' => 200, 'suka_kebutuhan' => 120],
            ['nama' => 'Ikan Cakalang', 'mekar_produksi' => 80, 'mekar_kebutuhan' => 120, 'suka_produksi' => 150, 'suka_kebutuhan' => 90],
            ['nama' => 'Udang', 'mekar_produksi' => 60, 'mekar_kebutuhan' => 100, 'suka_produksi' => 150, 'suka_kebutuhan' => 80],
            ['nama' => 'Susu Sapi', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 150, 'suka_produksi' => 200, 'suka_kebutuhan' => 120],
            ['nama' => 'Keju', 'mekar_produksi' => 50, 'mekar_kebutuhan' => 80, 'suka_produksi' => 100, 'suka_kebutuhan' => 60],

            // SEMBAKO
            ['nama' => 'Gula Pasir', 'mekar_produksi' => 65, 'mekar_kebutuhan' => 60, 'suka_produksi' => 60, 'suka_kebutuhan' => 50],
            ['nama' => 'Minyak Goreng', 'mekar_produksi' => 65, 'mekar_kebutuhan' => 50, 'suka_produksi' => 50, 'suka_kebutuhan' => 40],
            ['nama' => 'Garam', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 80, 'suka_produksi' => 80, 'suka_kebutuhan' => 70],
            ['nama' => 'Kopi', 'mekar_produksi' => 50, 'mekar_kebutuhan' => 80, 'suka_produksi' => 100, 'suka_kebutuhan' => 60],
            ['nama' => 'Teh', 'mekar_produksi' => 60, 'mekar_kebutuhan' => 50, 'suka_produksi' => 40, 'suka_kebutuhan' => 60],
            ['nama' => 'Gula Merah', 'mekar_produksi' => 150, 'mekar_kebutuhan' => 200, 'suka_produksi' => 250, 'suka_kebutuhan' => 150],
            ['nama' => 'Madu', 'mekar_produksi' => 80, 'mekar_kebutuhan' => 100, 'suka_produksi' => 120, 'suka_kebutuhan' => 90],
            ['nama' => 'Kecap Manis', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 80, 'suka_produksi' => 60, 'suka_kebutuhan' => 100],
            ['nama' => 'Vinegar', 'mekar_produksi' => 60, 'mekar_kebutuhan' => 50, 'suka_produksi' => 40, 'suka_kebutuhan' => 60],
            ['nama' => 'Bumbu Kaldu', 'mekar_produksi' => 100, 'mekar_kebutuhan' => 80, 'suka_produksi' => 60, 'suka_kebutuhan' => 100],
        ];

        // Setup ketersediaan
        foreach ($komoditasData as $data) {
            $kom = $this->komoditas[$data['nama']];
            
            // Mekar Jaya
            KetersediaanKomoditas::updateOrCreate(
                [
                    'id_wilayah' => $mekarWilayahId,
                    'id_komoditas' => $kom->id,
                    'tahun' => 2026,
                    'bulan' => 11,
                ],
                [
                    'jumlah_produksi' => $data['mekar_produksi'],
                    'satuan' => $kom->kategori === 'hewani' ? 'KG' : 'KG',
                ]
            );

            // Sukamaju
            KetersediaanKomoditas::updateOrCreate(
                [
                    'id_wilayah' => $sukaWilayahId,
                    'id_komoditas' => $kom->id,
                    'tahun' => 2026,
                    'bulan' => 11,
                ],
                [
                    'jumlah_produksi' => $data['suka_produksi'],
                    'satuan' => $kom->kategori === 'hewani' ? 'KG' : 'KG',
                ]
            );

            // Kalkulasi Mekar Jaya
            $this->saveHasilKalkulasi(
                $mekarWilayahId,
                $kom->id,
                $data['mekar_kebutuhan'],
                $data['mekar_produksi'],
                "Data " . $data['nama']
            );

            // Kalkulasi Sukamaju
            $this->saveHasilKalkulasi(
                $sukaWilayahId,
                $kom->id,
                $data['suka_kebutuhan'],
                $data['suka_produksi'],
                "Data " . $data['nama']
            );
        }

        $this->command?->info('  ✓ Ketersediaan & Kalkulasi 61 Komoditas (122 data) dibuat');
    }

    private function saveHasilKalkulasi($idWilayah, $idKomoditas, $kebutuhan, $tersedia, $rekomendasi): void
    {
        $selisih = $tersedia - $kebutuhan;
        $statusSurplusDefisit = $selisih > 0 ? 'surplus' : ($selisih < 0 ? 'defisit' : 'seimbang');
        $kecukupan = round(($tersedia / max($kebutuhan, 1)) * 100, 2);

        HasilKalkulasi::updateOrCreate(
            [
                'id_wilayah' => $idWilayah,
                'id_komoditas' => $idKomoditas,
                'tahun' => 2026,
                'bulan' => 11,
            ],
            [
                'total_kebutuhan' => $kebutuhan,
                'total_ketersediaan' => $tersedia,
                'selisih' => $selisih,
                'persentase_kecukupan' => $kecukupan,
                'status_surplus_defisit' => $statusSurplusDefisit,
                'alasan_rekomendasi' => $rekomendasi,
                'prioritas' => 1,
                'versi' => 1,
                'status' => 'disetujui',
            ]
        );
    }
}
