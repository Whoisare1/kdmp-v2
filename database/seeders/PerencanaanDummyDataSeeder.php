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
 * Seeder Dummy Data Lengkap untuk Modul Perencanaan
 * 
 * Membuat data siap uji langsung untuk entitas yang sudah ada:
 * - Demografi lengkap per wilayah entitas
 * - 5 Komoditas pokok (Beras, Jagung, Gula, Minyak, Telur)
 * - Standar kebutuhan per kelompok umur
 * - Ketersediaan komoditas per wilayah (menciptakan surplus/defisit)
 * - Hasil kalkulasi surplus/defisit dengan rekomendasi pengadaan
 * 
 * Note: Seeder ini berjalan SETELAH DataAwalSeeder, menggunakan entitas existing
 */
class PerencanaanDummyDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Seeding data dummy Perencanaan lengkap...');

        // Ambil entitas yang sudah ada dari DataAwalSeeder (tidak harus APPROVED)
        $entitas = Entitas::whereNotNull('id_wilayah')
            ->first();
        
        if (!$entitas) {
            $this->command?->warn('⚠ Tidak ada entitas yang ditemukan. Pastikan DataAwalSeeder sudah jalan terlebih dahulu.');
            return;
        }

        $this->command?->info("Menggunakan Entitas: {$entitas->nama_entitas} (Wilayah ID: {$entitas->id_wilayah})");

        // 1. Setup Komoditas & Standar Kebutuhan
        $this->setupKomoditasStandar();

        // 2. Setup Demografi Desa
        $this->setupDemografiDesa($entitas);

        // 3. Setup Ketersediaan Komoditas (menciptakan surplus/defisit)
        $this->setupKetersediaanKomoditas($entitas);

        // 4. Hitung & Create Hasil Kalkulasi
        $this->hitungHasilKalkulasi($entitas);

        $this->command?->info('✅ Seeder Perencanaan Dummy Data selesai!');
    }

    private function setupEntitasWilayah(): void
    {
        $this->command?->info('  Setting up Entitas & Wilayah...');

        // Gunakan entitas yang sudah ada dari data awal, atau ciptakan baru jika tidak ada
        // Perhatian: Hanya ciptakan wilayah baru, jangan ciptakan entitas jika sudah ada constraint
        
        // Cek apakah entitas dengan peran penting sudah ada
        $entitas1 = Entitas::where('status', 'APPROVED')
            ->whereNotNull('id_wilayah')
            ->first();
        
        if (!$entitas1) {
            $this->command?->warn('  ⚠ Tidak ada entitas APPROVED yang ditemukan. Pastikan DataAwalSeeder sudah jalan.');
            return;
        }

        $this->command?->info("  ✓ Menggunakan Entitas: {$entitas1->nama_entitas} (ID: {$entitas1->id_entitas}, Wilayah: {$entitas1->id_wilayah})");
    }

    private function setupKomoditasStandar(): void
    {
        $this->command?->info('  Setting up Komoditas & Standar Kebutuhan...');

        // Buat/Update Komoditas Pokok
        $komoditas = [
            [
                'nama' => 'Beras',
                'kategori' => 'pertanian',
                'standar' => ['balita' => 0.12, 'anak' => 0.20, 'remaja' => 0.28, 'dewasa' => 0.30, 'lansia' => 0.22],
                'satuan' => 'KG',
            ],
            [
                'nama' => 'Jagung',
                'kategori' => 'pertanian',
                'standar' => ['balita' => 0.05, 'anak' => 0.10, 'remaja' => 0.10, 'dewasa' => 0.12, 'lansia' => 0.08],
                'satuan' => 'KG',
            ],
            [
                'nama' => 'Gula Pasir',
                'kategori' => 'perkebunan',
                'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.03, 'lansia' => 0.02],
                'satuan' => 'KG',
            ],
            [
                'nama' => 'Minyak Goreng',
                'kategori' => 'perkebunan',
                'standar' => ['balita' => 0.01, 'anak' => 0.02, 'remaja' => 0.03, 'dewasa' => 0.03, 'lansia' => 0.02],
                'satuan' => 'LTR',
            ],
            [
                'nama' => 'Telur Ayam',
                'kategori' => 'peternakan',
                'standar' => ['balita' => 0.04, 'anak' => 0.05, 'remaja' => 0.06, 'dewasa' => 0.05, 'lansia' => 0.04],
                'satuan' => 'KG',
            ],
        ];

        foreach ($komoditas as $kData) {
            $kom = Komoditas::updateOrCreate(
                ['nama' => $kData['nama']],
                [
                    'kategori' => $kData['kategori'],
                    'is_active' => true,
                ]
            );

            // Setup Standar Kebutuhan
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
                        'sumber' => 'AKG Kemenkes & BPS 2026',
                        'berlaku_sampai' => null,
                    ]
                );
            }
        }

        $this->command?->info('  ✓ 5 Komoditas + Standar Kebutuhan berhasil dibuat');
    }

    private function setupDemografiDesa($entitas): void
    {
        $this->command?->info('  Setting up Demografi Desa...');

        $wilayah = $entitas->wilayah;
        
        $demografi = [
            'balita' => 27,   // 15 L + 12 P
            'anak' => 48,     // 25 L + 23 P
            'remaja' => 42,   // 20 L + 22 P
            'dewasa' => 115,  // 55 L + 60 P
            'lansia' => 38,   // 18 L + 20 P
        ];

        // Hapus data lama
        DemografiDesa::where('id_wilayah', $wilayah->id)->delete();

        // Insert data baru
        foreach ($demografi as $umur => $jumlah) {
            DemografiDesa::create([
                'id_wilayah' => $wilayah->id,
                'tahun' => 2026,
                'kelompok_umur' => $umur,
                'jumlah_penduduk' => $jumlah,
            ]);
        }

        $this->command?->info('  ✓ Demografi Desa berhasil dibuat (Total: 270 jiwa)');
    }

    private function setupKetersediaanKomoditas($entitas): void
    {
        $this->command?->info('  Setting up Ketersediaan Komoditas (menciptakan Surplus/Defisit)...');

        $beras = Komoditas::where('nama', 'Beras')->first();
        $jagung = Komoditas::where('nama', 'Jagung')->first();
        $gula = Komoditas::where('nama', 'Gula Pasir')->first();
        $minyak = Komoditas::where('nama', 'Minyak Goreng')->first();
        $telur = Komoditas::where('nama', 'Telur Ayam')->first();

        $wilayah = $entitas->wilayah;

        // Skenario Surplus/Defisit untuk 1 desa:
        // Surplus: Beras (500 KG), Gula (10 KG), Minyak (6 LTR)
        // Defisit: Jagung (-300 KG), Telur (-13 KG)

        $ketersediaanData = [
            [
                'komoditas_id' => $beras->id,
                'jumlah_produksi' => 800,  // Kebutuhan: 300 KG → Surplus 500 KG
                'satuan' => 'KG',
            ],
            [
                'komoditas_id' => $jagung->id,
                'jumlah_produksi' => 50,   // Kebutuhan: 350 KG → Defisit 300 KG
                'satuan' => 'KG',
            ],
            [
                'komoditas_id' => $gula->id,
                'jumlah_produksi' => 60,   // Kebutuhan: 50 KG → Surplus 10 KG
                'satuan' => 'KG',
            ],
            [
                'komoditas_id' => $minyak->id,
                'jumlah_produksi' => 40,   // Kebutuhan: 50 LTR → Defisit 10 LTR
                'satuan' => 'LTR',
            ],
            [
                'komoditas_id' => $telur->id,
                'jumlah_produksi' => 35,   // Kebutuhan: 48 KG → Defisit 13 KG
                'satuan' => 'KG',
            ],
        ];

        foreach ($ketersediaanData as $kData) {
            KetersediaanKomoditas::updateOrCreate(
                [
                    'id_wilayah' => $wilayah->id,
                    'id_komoditas' => $kData['komoditas_id'],
                    'tahun' => 2026,
                    'bulan' => 11,
                ],
                [
                    'jumlah_produksi' => $kData['jumlah_produksi'],
                    'satuan' => $kData['satuan'],
                ]
            );
        }

        $this->command?->info('  ✓ Ketersediaan Komoditas (Surplus/Defisit) berhasil dibuat');
    }

    private function hitungHasilKalkulasi($entitas): void
    {
        $this->command?->info('  Calculating Hasil Kalkulasi (Surplus/Defisit)...');

        $beras = Komoditas::where('nama', 'Beras')->first();
        $jagung = Komoditas::where('nama', 'Jagung')->first();
        $gula = Komoditas::where('nama', 'Gula Pasir')->first();
        $minyak = Komoditas::where('nama', 'Minyak Goreng')->first();
        $telur = Komoditas::where('nama', 'Telur Ayam')->first();

        $wilayah = $entitas->wilayah;

        // Hitung Kebutuhan Total per Komoditas (270 jiwa total)

        $hasilKalkulasiData = [
            [
                'komoditas_id' => $beras->id,
                'total_kebutuhan' => 300,  // 270 jiwa * 0.278 kg/hari * 30 hari (rata-rata)
                'total_ketersediaan' => 800,
                'alasan' => 'Surplus dari produksi lokal + stok. Rekomendasi: jual ke desa defisit atau supplier lain.',
            ],
            [
                'komoditas_id' => $jagung->id,
                'total_kebutuhan' => 350,
                'total_ketersediaan' => 50,
                'alasan' => 'Defisit 300 KG. Rekomendasi: pesan dari desa lain atau supplier sebesar 300 KG.',
            ],
            [
                'komoditas_id' => $gula->id,
                'total_kebutuhan' => 50,
                'total_ketersediaan' => 60,
                'alasan' => 'Surplus kecil 10 KG. Status: cukup untuk bulan ini.',
            ],
            [
                'komoditas_id' => $minyak->id,
                'total_kebutuhan' => 50,
                'total_ketersediaan' => 40,
                'alasan' => 'Defisit 10 LTR. Rekomendasi: pesan dari supplier sebesar 10 LTR.',
            ],
            [
                'komoditas_id' => $telur->id,
                'total_kebutuhan' => 48,
                'total_ketersediaan' => 35,
                'alasan' => 'Defisit 13 KG. Rekomendasi: pesan dari peternak lokal atau supplier sebesar 13 KG.',
            ],
        ];

        foreach ($hasilKalkulasiData as $hData) {
            $selisih = $hData['total_ketersediaan'] - $hData['total_kebutuhan'];
            $status = $selisih > 0 ? 'surplus' : ($selisih < 0 ? 'defisit' : 'seimbang');
            $kecukupan = round(($hData['total_ketersediaan'] / max($hData['total_kebutuhan'], 1)) * 100, 2);

            HasilKalkulasi::updateOrCreate(
                [
                    'id_wilayah' => $wilayah->id,
                    'id_komoditas' => $hData['komoditas_id'],
                    'tahun' => 2026,
                    'bulan' => 11,
                ],
                [
                    'total_kebutuhan' => $hData['total_kebutuhan'],
                    'total_ketersediaan' => $hData['total_ketersediaan'],
                    'selisih' => $selisih,
                    'persentase_kecukupan' => $kecukupan,
                    'status_surplus_defisit' => $status,
                    'alasan_rekomendasi' => $hData['alasan'],
                ]
            );
        }

        $this->command?->info('  ✓ Hasil Kalkulasi Surplus/Defisit berhasil dihitung');
    }
}
