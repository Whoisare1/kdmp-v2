<?php

namespace Database\Seeders;

use App\Models\Master\Komoditas;
use App\Models\Master\Barang;
use App\Models\Master\Satuan;
use App\Models\Perencanaan\DemografiDesa;
use App\Models\Perencanaan\KomoditasKalkulasiDesa;
use App\Models\Tenant\Wilayah;
use App\Models\Perencanaan\StandarKebutuhanKomoditas;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class M2PerencanaanSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Satuan Dasar
        $satuanList = [
            ['kode' => 'KG', 'alias' => ['Kilogram', 'kg']],
            ['kode' => 'LTR', 'alias' => ['Liter', 'ltr', 'l']],
            ['kode' => 'BUTIR', 'alias' => ['Butir', 'btr']],
        ];

        foreach ($satuanList as $s) {
            DB::table('satuan')->updateOrInsert(
                ['kode_satuan' => $s['kode']],
                [
                    'alias_json' => json_encode($s['alias']),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        // 2. Master Komoditas Pokok
        // Komoditas olahan/umum berikut tidak dipakai sebagai dasar neraca tani.
        // Dinonaktifkan (bukan dihapus) agar histori transaksi tetap aman.
        Komoditas::query()
            ->whereRaw("LOWER(TRIM(nama)) IN ('roti', 'nasi', 'bumbu', 'kaldu', 'bumbu kaldu')")
            ->update(['is_active' => false]);

        $komoditasList = [
            ['kategori' => 'pertanian', 'nama' => 'Beras'],
            ['kategori' => 'perkebunan', 'nama' => 'Gula Pasir'],
            ['kategori' => 'perkebunan', 'nama' => 'Minyak Goreng'],
            ['kategori' => 'peternakan', 'nama' => 'Telur Ayam'],
            ['kategori' => 'peternakan', 'nama' => 'Daging Sapi'],
        ];

        $komoditasIds = [];
        foreach ($komoditasList as $k) {
            $record = Komoditas::updateOrCreate(
                ['nama' => $k['nama']],
                [
                    'kategori' => $k['kategori'],
                    'is_active' => true,
                ]
            );
            $komoditasIds[$k['nama']] = $record->id;
        }

        // Barang dasar wajib tersedia agar hasil surplus/defisit dapat
        // diteruskan menjadi rekomendasi dan PR Gudang.
        $idUnitUsaha = DB::table('master_unit_usaha')
            ->where('kode_unit_usaha', 'SEMBAKO')
            ->value('id_unit_usaha')
            ?? DB::table('master_unit_usaha')->value('id_unit_usaha');
        $kodeBarang = [
            'Beras' => ['kode' => 'BRG-PERENCANAAN-BERAS', 'satuan' => 'KG'],
            'Gula Pasir' => ['kode' => 'BRG-PERENCANAAN-GULA', 'satuan' => 'KG'],
            'Minyak Goreng' => ['kode' => 'BRG-PERENCANAAN-MINYAK', 'satuan' => 'LTR'],
            'Telur Ayam' => ['kode' => 'BRG-PERENCANAAN-TELUR', 'satuan' => 'BUTIR'],
            'Daging Sapi' => ['kode' => 'BRG-PERENCANAAN-DAGING', 'satuan' => 'KG'],
        ];
        foreach ($kodeBarang as $namaKomoditas => $barang) {
            $idSatuan = DB::table('satuan')
                ->where('kode_satuan', $barang['satuan'])
                ->value('id');
            if (! $idUnitUsaha || ! $idSatuan) {
                continue;
            }
            Barang::updateOrCreate(
                ['kode_barang' => $barang['kode']],
                [
                    'id_komoditas' => $komoditasIds[$namaKomoditas],
                    'id_unit_usaha' => $idUnitUsaha,
                    'nama_barang' => $namaKomoditas,
                    'id_satuan_dasar' => $idSatuan,
                    'is_active' => true,
                ],
            );
        }

        // 3. Standar Kebutuhan Komoditas (Konsumsi harian per kapita)
        // Sumber: Standar Gizi AKG Kemenkes / BPS
        $standarGizi = [
            'Beras' => [
                'satuan' => 'KG',
                'nilai' => [
                    'balita' => 0.120000,
                    'anak' => 0.200000,
                    'remaja' => 0.280000,
                    'dewasa' => 0.300000,
                    'lansia' => 0.220000,
                ],
            ],
            'Gula Pasir' => [
                'satuan' => 'KG',
                'nilai' => [
                    'balita' => 0.015000,
                    'anak' => 0.025000,
                    'remaja' => 0.035000,
                    'dewasa' => 0.030000,
                    'lansia' => 0.020000,
                ],
            ],
            'Minyak Goreng' => [
                'satuan' => 'LTR',
                'nilai' => [
                    'balita' => 0.010000,
                    'anak' => 0.020000,
                    'remaja' => 0.030000,
                    'dewasa' => 0.025000,
                    'lansia' => 0.020000,
                ],
            ],
            'Telur Ayam' => [
                'satuan' => 'KG',
                'nilai' => [
                    'balita' => 0.040000,
                    'anak' => 0.050000,
                    'remaja' => 0.060000,
                    'dewasa' => 0.050000,
                    'lansia' => 0.040000,
                ],
            ],
            'Daging Sapi' => [
                'satuan' => 'KG',
                'nilai' => [
                    'balita' => 0.010000,
                    'anak' => 0.015000,
                    'remaja' => 0.025000,
                    'dewasa' => 0.020000,
                    'lansia' => 0.015000,
                ],
            ],
        ];

        $sektorKomoditas = collect($komoditasList)->pluck('kategori', 'nama')->all();
        foreach ($standarGizi as $namaKomoditas => $data) {
            $idKom = $komoditasIds[$namaKomoditas];
            foreach ($data['nilai'] as $umur => $perKapita) {
                DB::table('standar_kebutuhan_komoditas')->updateOrInsert(
                    [
                        'id_komoditas' => $idKom,
                        'kelompok_umur' => $umur,
                        'berlaku_mulai' => '2026-01-01',
                    ],
                    [
                        'sektor' => $sektorKomoditas[$namaKomoditas],
                        'per_kapita_harian' => $perKapita,
                        'satuan' => $data['satuan'],
                        'sumber' => 'AKG Kemenkes & BPS 2026',
                        'berlaku_sampai' => null,
                        'created_at' => now(),
                    ]
                );
            }
        }

        // 4. Data demo M2 agar alur Survei -> Kalkulasi -> Gudang langsung siap.
        // Idempotent: aman dijalankan ulang tanpa menggandakan baris.
        $satuanKomoditas = [
            'Beras' => 'KG',
            'Gula Pasir' => 'KG',
            'Minyak Goreng' => 'LTR',
            'Telur Ayam' => 'KG',
            'Daging Sapi' => 'KG',
        ];
        $produksiPerPolaDesa = [
            // Pola berlawanan membuat setiap desa memiliki komoditas surplus
            // dan defisit, sehingga rekomendasi antar-desa dapat diuji.
            0 => ['Beras' => 18000, 'Gula Pasir' => 0, 'Minyak Goreng' => 3000, 'Telur Ayam' => 0, 'Daging Sapi' => 2500],
            1 => ['Beras' => 0, 'Gula Pasir' => 5000, 'Minyak Goreng' => 0, 'Telur Ayam' => 6000, 'Daging Sapi' => 0],
        ];
        foreach (Wilayah::where('tingkat', 'desa')->orderBy('id')->get()->values() as $indeksWilayah => $wilayah) {
            foreach (['balita', 'anak', 'remaja', 'dewasa', 'lansia'] as $kelompokUmur) {
                DemografiDesa::updateOrCreate(
                    [
                        'id_wilayah' => $wilayah->id,
                        'tahun' => 2026,
                        'kelompok_umur' => $kelompokUmur,
                    ],
                    [
                        'jumlah_penduduk' => 100,
                        'id_sesi_survei' => null,
                        'created_at' => now(),
                    ]
                );
            }

            foreach ($komoditasIds as $idKomoditas) {
                KomoditasKalkulasiDesa::updateOrCreate(
                    [
                        'id_wilayah' => $wilayah->id,
                        'id_komoditas' => $idKomoditas,
                    ],
                    ['created_at' => now()]
                );
            }

            $polaProduksi = $produksiPerPolaDesa[$indeksWilayah % 2];
            foreach ($komoditasIds as $namaKomoditas => $idKomoditas) {
                $produksi = (float) $polaProduksi[$namaKomoditas];
                $kebutuhan = 1000.0;
                $selisih = $produksi - $kebutuhan;

                DB::table('ketersediaan_komoditas')->updateOrInsert(
                    [
                        'id_wilayah' => $wilayah->id,
                        'id_komoditas' => $idKomoditas,
                        'tahun' => 2026,
                        'bulan' => 3,
                    ],
                    [
                        'id_sesi_survei' => null,
                        'jumlah_produksi' => $produksi,
                        'satuan' => $satuanKomoditas[$namaKomoditas],
                        'created_at' => now(),
                    ]
                );

                // Skenario uji yang siap dipakai: desa dengan pola produksi 0
                // menjadi defisit, sedangkan desa dengan produksi tinggi menjadi
                // surplus pada komoditas, bulan, dan tahun yang sama.
                DB::table('kebutuhan_komoditas')->updateOrInsert(
                    [
                        'id_wilayah' => $wilayah->id,
                        'id_komoditas' => $idKomoditas,
                        'tahun' => 2026,
                        'bulan' => 3,
                        'kelompok_umur' => 'dewasa',
                    ],
                    [
                        'jumlah_penduduk' => 1000,
                        'per_kapita_harian' => 0.033333,
                        'faktor_musiman' => 1,
                        'kebutuhan_bulanan' => $kebutuhan,
                        'satuan' => $satuanKomoditas[$namaKomoditas],
                        'id_standar' => null,
                        'created_at' => now(),
                    ]
                );

                DB::table('hasil_kalkulasi')->updateOrInsert(
                    [
                        'id_wilayah' => $wilayah->id,
                        'id_komoditas' => $idKomoditas,
                        'tahun' => 2026,
                        'bulan' => 3,
                        'versi' => 1,
                    ],
                    [
                        'total_kebutuhan' => $kebutuhan,
                        'total_ketersediaan' => $produksi,
                        'selisih' => $selisih,
                        'status_surplus_defisit' => $selisih > 0 ? 'surplus' : ($selisih < 0 ? 'defisit' : 'seimbang'),
                        'persentase_kecukupan' => $kebutuhan > 0 ? ($produksi / $kebutuhan) * 100 : 0,
                        'id_unit_usaha_rekomendasi' => $idUnitUsaha,
                        'alasan_rekomendasi' => $selisih < 0 ? 'Data dummy: kebutuhan lebih besar dari ketersediaan dan dapat diajukan ke desa surplus.' : 'Data dummy: ketersediaan lebih besar dari kebutuhan dan dapat ditawarkan ke desa defisit.',
                        'prioritas' => $selisih < 0 ? 1 : 3,
                        'status' => 'disetujui',
                        'created_at' => now(),
                    ]
                );
            }
        }

    }
}
