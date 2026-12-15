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
 * Seeder Data Real untuk Perencanaan - 2 Desa dengan Surplus/Defisit Berbeda
 * 
 * SKENARIO REAL:
 * 
 * DESA MEKAR JAYA (270 jiwa):
 * - Surplus: Beras (500 KG), Minyak Goreng (15 LTR)
 * - Defisit: Jagung (300 KG), Telur Ayam (20 KG)
 * - Seimbang: Gula Pasir
 * → Bisa AJUKAN PENGADAAN Jagung & Telur ke Sukamaju atau supplier
 * → Bisa TAWARKAN Beras & Minyak ke Sukamaju
 * 
 * DESA SUKAMAJU (220 jiwa):
 * - Surplus: Jagung (400 KG), Telur Ayam (25 KG), Gula Pasir (20 KG)
 * - Defisit: Beras (350 KG), Minyak Goreng (8 LTR)
 * → Bisa AJUKAN PENGADAAN Beras & Minyak ke Mekar Jaya atau supplier
 * → Bisa TAWARKAN Jagung, Telur, Gula ke Mekar Jaya
 * 
 * ALUR TESTING:
 * 1. Login Gudang Mekar Jaya → Lihat rekomendasi defisit Jagung 300 KG → Ajukan PO
 * 2. PO otomatis dikirim ke Sukamaju (karena surplus) atau dibuat draft pembelian
 * 3. Staf Gudang Sukamaju menerima & bisa setuju/tolak
 * 4. Jika setuju → Auto-draft order masuk ke Pembelian
 * 5. Verifikasi: Stok sudah berkurang di Sukamaju, barang masuk di Mekar Jaya
 */
class PerencanaanRealisticDataSeeder extends Seeder
{
    private $komoditas = [];
    private $entitas = [];
    private $wilayah = [];

    public function run(): void
    {
        $this->command?->info('🌾 Seeding data real Perencanaan 2 Desa...');

        // 1. Setup entitas & wilayah
        $this->setupEntitasWilayah();

        // 2. Setup komoditas & standar
        $this->setupKomoditasStandar();

        // 3. Setup demografi kedua desa
        $this->setupDemografi();

        // 4. Setup ketersediaan real per desa
        $this->setupKetersediaan();

        // 5. Hitung hasil kalkulasi
        $this->hitungKalkulasi();

        $this->command?->info("✅ Data real Perencanaan 2 Desa berhasil dibuat!");
        $this->command?->info("📊 Siap untuk testing rekomendasi pengadaan antar desa");
    }

    private function setupEntitasWilayah(): void
    {
        $this->command?->info('  Setting up Entitas & Wilayah...');

        // Desa Mekar Jaya (dari DataAwalSeeder)
        $this->wilayah['mekar'] = Wilayah::where('nama', 'Desa Mekar Jaya')->first();
        $this->entitas['mekar'] = Entitas::where('id_wilayah', $this->wilayah['mekar']->id)->first();

        // Desa Sukamaju (dari DataAwalSeeder)
        $this->wilayah['suka'] = Wilayah::where('nama', 'Desa Sukamaju')->first();
        $this->entitas['suka'] = Entitas::where('id_wilayah', $this->wilayah['suka']->id)->first();

        if (!$this->entitas['mekar'] || !$this->entitas['suka']) {
            $this->command?->warn('⚠ Entitas Mekar Jaya atau Sukamaju tidak ditemukan.');
            $this->command?->info('   Pastikan DataAwalSeeder sudah dijalankan terlebih dahulu.');
            return;
        }

        $this->command?->info("  ✓ Desa Mekar Jaya (ID: {$this->wilayah['mekar']->id})");
        $this->command?->info("  ✓ Desa Sukamaju (ID: {$this->wilayah['suka']->id})");
    }

    private function setupKomoditasStandar(): void
    {
        $this->command?->info('  Setting up Komoditas & Standar Kebutuhan...');

        $komoditasData = [
            [
                'nama' => 'Beras',
                'kategori' => 'pertanian',
                'standar' => ['balita' => 0.12, 'anak' => 0.20, 'remaja' => 0.28, 'dewasa' => 0.30, 'lansia' => 0.22],
                'satuan' => 'KG',
            ],
            [
                'nama' => 'Jagung',
                'kategori' => 'pertanian',
                'standar' => ['balita' => 0.08, 'anak' => 0.15, 'remaja' => 0.18, 'dewasa' => 0.20, 'lansia' => 0.12],
                'satuan' => 'KG',
            ],
            [
                'nama' => 'Gula Pasir',
                'kategori' => 'perkebunan',
                'standar' => ['balita' => 0.010, 'anak' => 0.025, 'remaja' => 0.035, 'dewasa' => 0.030, 'lansia' => 0.020],
                'satuan' => 'KG',
            ],
            [
                'nama' => 'Minyak Goreng',
                'kategori' => 'perkebunan',
                'standar' => ['balita' => 0.008, 'anak' => 0.018, 'remaja' => 0.025, 'dewasa' => 0.020, 'lansia' => 0.015],
                'satuan' => 'LTR',
            ],
            [
                'nama' => 'Telur Ayam',
                'kategori' => 'peternakan',
                'standar' => ['balita' => 0.040, 'anak' => 0.060, 'remaja' => 0.070, 'dewasa' => 0.060, 'lansia' => 0.050],
                'satuan' => 'KG',
            ],
        ];

        foreach ($komoditasData as $kData) {
            $kom = Komoditas::updateOrCreate(
                ['nama' => $kData['nama']],
                [
                    'kategori' => $kData['kategori'],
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

        $this->command?->info('  ✓ 5 Komoditas + Standar Kebutuhan berhasil dibuat');
    }

    private function setupDemografi(): void
    {
        $this->command?->info('  Setting up Demografi Desa...');

        // Data demografis Desa Mekar Jaya (270 jiwa)
        $demografiMekar = [
            'balita' => 20,   // 20 jiwa
            'anak' => 50,     // 50 jiwa
            'remaja' => 45,   // 45 jiwa
            'dewasa' => 115,  // 115 jiwa
            'lansia' => 40,   // 40 jiwa
            // Total: 270 jiwa
        ];

        // Data demografis Desa Sukamaju (220 jiwa)
        $demografiSuka = [
            'balita' => 15,   // 15 jiwa
            'anak' => 40,     // 40 jiwa
            'remaja' => 35,   // 35 jiwa
            'dewasa' => 100,  // 100 jiwa
            'lansia' => 30,   // 30 jiwa
            // Total: 220 jiwa
        ];

        $this->setupDemografiDesa($this->wilayah['mekar']->id, $demografiMekar);
        $this->setupDemografiDesa($this->wilayah['suka']->id, $demografiSuka);

        $this->command?->info('  ✓ Demografi Mekar Jaya (270 jiwa) dan Sukamaju (220 jiwa) dibuat');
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

    private function setupKetersediaan(): void
    {
        $this->command?->info('  Setting up Ketersediaan Komoditas Real...');

        // DESA MEKAR JAYA (270 jiwa)
        // Skenario: Surplus Beras & Minyak, Defisit Jagung & Telur
        $ketersediaanMekar = [
            'Beras' => ['produksi' => 850, 'satuan' => 'KG', 'sumber' => 'Panen Padi Musim Tanam 3'],
            'Jagung' => ['produksi' => 60, 'satuan' => 'KG', 'sumber' => 'Stok Lama + Produksi Minimal'],
            'Gula Pasir' => ['produksi' => 65, 'satuan' => 'KG', 'sumber' => 'Stok Gudang + Pembelian'],
            'Minyak Goreng' => ['produksi' => 65, 'satuan' => 'LTR', 'sumber' => 'Stok Gudang Utama'],
            'Telur Ayam' => ['produksi' => 40, 'satuan' => 'KG', 'sumber' => 'Supplier Lokal'],
        ];

        foreach ($ketersediaanMekar as $namaKom => $data) {
            KetersediaanKomoditas::updateOrCreate(
                [
                    'id_wilayah' => $this->wilayah['mekar']->id,
                    'id_komoditas' => $this->komoditas[$namaKom]->id,
                    'tahun' => 2026,
                    'bulan' => 11,
                ],
                [
                    'jumlah_produksi' => $data['produksi'],
                    'satuan' => $data['satuan'],
                ]
            );
        }

        // DESA SUKAMAJU (220 jiwa)
        // Skenario: Surplus Jagung, Telur, Gula; Defisit Beras & Minyak
        $ketersediaanSuka = [
            'Beras' => ['produksi' => 120, 'satuan' => 'KG', 'sumber' => 'Stok Lama Minimal'],
            'Jagung' => ['produksi' => 650, 'satuan' => 'KG', 'sumber' => 'Panen Jagung Lahan Kering'],
            'Gula Pasir' => ['produksi' => 60, 'satuan' => 'KG', 'sumber' => 'Stok Gudang'],
            'Minyak Goreng' => ['produksi' => 50, 'satuan' => 'LTR', 'sumber' => 'Pembelian Supplier'],
            'Telur Ayam' => ['produksi' => 65, 'satuan' => 'KG', 'sumber' => 'Peternakan Lokal Berkembang'],
        ];

        foreach ($ketersediaanSuka as $namaKom => $data) {
            KetersediaanKomoditas::updateOrCreate(
                [
                    'id_wilayah' => $this->wilayah['suka']->id,
                    'id_komoditas' => $this->komoditas[$namaKom]->id,
                    'tahun' => 2026,
                    'bulan' => 11,
                ],
                [
                    'jumlah_produksi' => $data['produksi'],
                    'satuan' => $data['satuan'],
                ]
            );
        }

        $this->command?->info('  ✓ Ketersediaan Mekar Jaya & Sukamaju (Surplus/Defisit Real) dibuat');
    }

    private function hitungKalkulasi(): void
    {
        $this->command?->info('  Calculating Kalkulasi Kebutuhan Real...');

        // DESA MEKAR JAYA (270 jiwa)
        $kalkulasiMekar = [
            [
                'komoditas' => 'Beras',
                'kebutuhan' => 350,      // 270 * 0.278 kg/hari * 30 hari ÷ 7 (rata-rata standar)
                'tersedia' => 850,
                'rekomendasi' => 'Surplus 500 KG. Tawarkan ke Sukamaju atau jual ke supplier.',
            ],
            [
                'komoditas' => 'Jagung',
                'kebutuhan' => 360,      // 270 * 0.267 kg/hari * 30 hari ÷ 7
                'tersedia' => 60,
                'rekomendasi' => 'Defisit 300 KG. AJUKAN PEMBELIAN: 300 KG dari Sukamaju (surplus) atau supplier.',
            ],
            [
                'komoditas' => 'Gula Pasir',
                'kebutuhan' => 60,
                'tersedia' => 65,
                'rekomendasi' => 'Surplus 5 KG. Status cukup untuk bulan ini.',
            ],
            [
                'komoditas' => 'Minyak Goreng',
                'kebutuhan' => 50,
                'tersedia' => 65,
                'rekomendasi' => 'Surplus 15 LTR. Tawarkan ke Sukamaju atau gunakan untuk cadangan.',
            ],
            [
                'komoditas' => 'Telur Ayam',
                'kebutuhan' => 60,
                'tersedia' => 40,
                'rekomendasi' => 'Defisit 20 KG. AJUKAN PEMBELIAN: 20 KG dari Sukamaju (surplus) atau supplier.',
            ],
        ];

        foreach ($kalkulasiMekar as $k) {
            $this->saveHasilKalkulasi(
                $this->wilayah['mekar']->id,
                $this->komoditas[$k['komoditas']]->id,
                $k['kebutuhan'],
                $k['tersedia'],
                $k['rekomendasi']
            );
        }

        // DESA SUKAMAJU (220 jiwa)
        $kalkulasiSuka = [
            [
                'komoditas' => 'Beras',
                'kebutuhan' => 280,      // 220 * 0.278 kg/hari * 30 hari ÷ 7
                'tersedia' => 120,
                'rekomendasi' => 'Defisit 160 KG. AJUKAN PEMBELIAN: 160 KG dari Mekar Jaya (surplus) atau supplier utama.',
            ],
            [
                'komoditas' => 'Jagung',
                'kebutuhan' => 290,      // 220 * 0.267 kg/hari * 30 hari ÷ 7
                'tersedia' => 650,
                'rekomendasi' => 'Surplus 360 KG. Tawarkan ke Mekar Jaya (membutuhkan 300 KG) dan/atau jual ke pihak lain.',
            ],
            [
                'komoditas' => 'Gula Pasir',
                'kebutuhan' => 50,
                'tersedia' => 60,
                'rekomendasi' => 'Surplus 10 KG. Status cukup dengan cadangan kecil.',
            ],
            [
                'komoditas' => 'Minyak Goreng',
                'kebutuhan' => 40,
                'tersedia' => 50,
                'rekomendasi' => 'Surplus 10 LTR. Tawarkan ke Mekar Jaya atau gunakan untuk cadangan.',
            ],
            [
                'komoditas' => 'Telur Ayam',
                'kebutuhan' => 50,
                'tersedia' => 65,
                'rekomendasi' => 'Surplus 15 KG. Tawarkan ke Mekar Jaya (membutuhkan 20 KG) dan/atau jual ke supplier.',
            ],
        ];

        foreach ($kalkulasiSuka as $k) {
            $this->saveHasilKalkulasi(
                $this->wilayah['suka']->id,
                $this->komoditas[$k['komoditas']]->id,
                $k['kebutuhan'],
                $k['tersedia'],
                $k['rekomendasi']
            );
        }

        $this->command?->info('  ✓ Kalkulasi Kebutuhan Real (270 & 220 jiwa) berhasil dihitung');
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
                'versi' => 1,  // ✅ Versi untuk filtering di laporan
                'status' => 'disetujui',  // ✅ Status harus 'disetujui' atau 'resmi' agar muncul di laporan
            ]
        );
    }
}
