<?php

namespace Database\Seeders;

use App\Models\Master\Komoditas;
use App\Models\Perencanaan\DemografiDesa;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KetersediaanKomoditas;
use App\Models\Perencanaan\StandarKebutuhanKomoditas;
use App\Models\Tenant\Wilayah;
use App\Services\Perencanaan\KalkulasiKebutuhanService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class M2DummySurplusDefisitSeeder extends Seeder
{
    private const TAHUN = 2026;
    private const PERIODE = 'genap';

    public function run(): void
    {
        $database = DB::connection('mysql')->getDatabaseName();
        if ($database !== 'kdmp_test') {
            throw new RuntimeException(
                "Seeder data dummy ini hanya boleh dijalankan pada database kdmp_test, bukan '{$database}'."
            );
        }

        $beras = Komoditas::query()
            ->where('nama', 'Beras')
            ->where('is_active', true)
            ->first();

        if (! $beras) {
            throw new RuntimeException('Komoditas Beras belum tersedia. Jalankan M2PerencanaanSeeder terlebih dahulu.');
        }

        $kelompokUmur = ['balita', 'anak', 'remaja', 'dewasa', 'lansia'];
        $jumlahStandar = StandarKebutuhanKomoditas::query()
            ->where('id_komoditas', $beras->id)
            ->whereIn('kelompok_umur', $kelompokUmur)
            ->where('berlaku_mulai', '<=', '2026-12-31')
            ->where(function ($query): void {
                $query->whereNull('berlaku_sampai')
                    ->orWhere('berlaku_sampai', '>=', '2026-07-01');
            })
            ->distinct('kelompok_umur')
            ->count('kelompok_umur');

        if ($jumlahStandar !== count($kelompokUmur)) {
            throw new RuntimeException('Standar kebutuhan Beras tahun 2026 belum lengkap. Jalankan M2PerencanaanSeeder terlebih dahulu.');
        }

        $desaData = [
            'Desa Mekar Jaya' => [
                'populasi' => ['balita' => 10, 'anak' => 20, 'remaja' => 15, 'dewasa' => 50, 'lansia' => 5],
                'produksi_bulanan' => 1200,
                'status_harapan' => 'surplus',
            ],
            'Desa Sukamaju' => [
                'populasi' => ['balita' => 20, 'anak' => 30, 'remaja' => 25, 'dewasa' => 100, 'lansia' => 10],
                'produksi_bulanan' => 1000,
                'status_harapan' => 'defisit',
            ],
        ];

        $ringkasan = DB::connection('mysql')->transaction(function () use ($desaData, $beras, $kelompokUmur): array {
            $hasilKalkulasi = [];

            foreach ($desaData as $namaDesa => $data) {
                $wilayah = Wilayah::query()->where('nama', $namaDesa)->first();
                if (! $wilayah) {
                    throw new RuntimeException("Wilayah '{$namaDesa}' belum tersedia; seeder tidak membuat desa baru.");
                }

                $entitasAktif = DB::table('entitas')
                    ->where('id_wilayah', $wilayah->id)
                    ->where('is_active', true)
                    ->exists();
                if (! $entitasAktif) {
                    throw new RuntimeException("Wilayah '{$namaDesa}' belum memiliki entitas aktif.");
                }

                foreach ($kelompokUmur as $umur) {
                    DemografiDesa::updateOrCreate(
                        [
                            'id_wilayah' => $wilayah->id,
                            'tahun' => self::TAHUN,
                            'kelompok_umur' => $umur,
                        ],
                        [
                            'id_sesi_survei' => null,
                            'jumlah_penduduk' => $data['populasi'][$umur],
                        ]
                    );
                }

                foreach (range(7, 12) as $bulan) {
                    KetersediaanKomoditas::updateOrCreate(
                        [
                            'id_wilayah' => $wilayah->id,
                            'id_komoditas' => $beras->id,
                            'tahun' => self::TAHUN,
                            'bulan' => $bulan,
                        ],
                        [
                            'id_sesi_survei' => null,
                            'jumlah_produksi' => $data['produksi_bulanan'],
                            'satuan' => 'KG',
                        ]
                    );
                }

                $hasilKalkulasi[$namaDesa] = app(KalkulasiKebutuhanService::class)
                    ->hitungKebutuhan((int) $wilayah->id, self::TAHUN, self::PERIODE, (int) $beras->id);

                $hasilResmi = HasilKalkulasi::query()
                    ->resmiTerbaru()
                    ->where('id_wilayah', $wilayah->id)
                    ->where('id_komoditas', $beras->id)
                    ->where('tahun', self::TAHUN)
                    ->where('bulan', 7)
                    ->firstOrFail();

                if ($hasilResmi->status_surplus_defisit !== $data['status_harapan']) {
                    throw new RuntimeException(
                        "Kalkulasi '{$namaDesa}' menghasilkan status '{$hasilResmi->status_surplus_defisit}', "
                        ."seharusnya '{$data['status_harapan']}'."
                    );
                }
            }

            return $hasilKalkulasi;
        });

        foreach ($ringkasan as $namaDesa => $hasil) {
            $rincian = collect($hasil['rincian'])->firstWhere('komoditas', 'Beras');
            $this->command?->info(sprintf(
                '%s: Beras %s (%s kg kebutuhan, %s kg ketersediaan).',
                $namaDesa,
                $rincian['status'],
                number_format($rincian['total_kebutuhan'], 2, ',', '.'),
                number_format($rincian['total_ketersediaan'], 2, ',', '.')
            ));

            $statusEntitas = DB::table('entitas')
                ->join('wilayah', 'wilayah.id', '=', 'entitas.id_wilayah')
                ->where('wilayah.nama', $namaDesa)
                ->where('entitas.is_active', true)
                ->value('entitas.status');

            if ($statusEntitas !== 'APPROVED') {
                $this->command?->warn(
                    "{$namaDesa} masih berstatus entitas {$statusEntitas}; rekomendasi antar-desa mensyaratkan status APPROVED."
                );
            }
        }
    }
}
