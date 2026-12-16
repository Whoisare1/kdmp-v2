<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Perencanaan\DemografiDesa;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KomoditasKalkulasiDesa;
use App\Models\Perencanaan\KebutuhanKomoditas;
use App\Models\Perencanaan\KetersediaanKomoditas;
use App\Models\Perencanaan\StandarKebutuhanKomoditas;
use App\Models\Master\Komoditas;
use App\Services\Perencanaan\KalkulasiKebutuhanService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class M2KalkulasiTest extends TestCase
{
    public function test_service_kalkulasi_kebutuhan_menghitung_dengan_benar(): void
    {
        DB::beginTransaction();

        try {
            $idWilayah = $this->idWilayahManajer();
            $beras = Komoditas::where('nama', 'Beras')->firstOrFail();
            $gula = Komoditas::where('nama', 'Gula Pasir')->firstOrFail();
            $this->buatDataDasarDummy($idWilayah, $beras->id);
            $this->buatDataDasarDummy($idWilayah, $gula->id);
            KetersediaanKomoditas::updateOrCreate(
                [
                    'id_wilayah' => $idWilayah,
                    'id_komoditas' => $beras->id,
                    'tahun' => 2026,
                    'bulan' => 3,
                ],
                ['jumlah_produksi' => 18000, 'satuan' => 'KG']
            );

            $result = app(KalkulasiKebutuhanService::class)->hitungKebutuhan(
                $idWilayah,
                2026,
                3,
                [$beras->id, $gula->id]
            );

            $this->assertEquals($idWilayah, $result['id_wilayah']);
            $this->assertEquals(2026, $result['tahun']);
            $this->assertEquals(3, $result['bulan']);
            $this->assertEquals(31, $result['jumlah_hari']);
            $this->assertGreaterThan(0, $result['total_baris_kebutuhan']);
            $this->assertEquals(2, $result['total_hasil_kalkulasi']);

            $countKebutuhan = KebutuhanKomoditas::where('id_wilayah', $idWilayah)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->count();
            $this->assertGreaterThan(0, $countKebutuhan);

            $hasilBeras = HasilKalkulasi::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $beras->id)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->latest('versi')
                ->firstOrFail();

            $this->assertEquals('surplus', $hasilBeras->status_surplus_defisit);
            $this->assertEquals('disetujui', $hasilBeras->status);
            $this->assertGreaterThan(0, (float) $hasilBeras->total_kebutuhan);
            $this->assertEquals(18000.0, (float) $hasilBeras->total_ketersediaan);

            $hasilGula = HasilKalkulasi::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $gula->id)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->latest('versi')
                ->firstOrFail();

            $this->assertEquals('defisit', $hasilGula->status_surplus_defisit);
            $this->assertEquals('disetujui', $hasilGula->status);
            $this->assertEquals(0.0, (float) $hasilGula->total_ketersediaan);
        } finally {
            DB::rollBack();
        }
    }

    public function test_kalkulasi_menyimpan_versi_disetujui_baru_saat_dihitung_ulang(): void
    {
        DB::beginTransaction();

        try {
            $idWilayah = $this->idWilayahManajer();
            $beras = Komoditas::where('nama', 'Beras')->firstOrFail();
            $this->buatDataDasarDummy($idWilayah, $beras->id);
            $service = app(KalkulasiKebutuhanService::class);

            $service->hitungKebutuhan($idWilayah, 2026, 3, $beras->id);
            $countHasilPertama = HasilKalkulasi::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $beras->id)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->count();
            $hasilPertama = HasilKalkulasi::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $beras->id)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->latest('versi')
                ->firstOrFail();

            $service->hitungKebutuhan($idWilayah, 2026, 3, $beras->id);
            $hasilTerbaru = HasilKalkulasi::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $beras->id)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->latest('versi')
                ->firstOrFail();

            $this->assertSame($countHasilPertama + 1, HasilKalkulasi::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $beras->id)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->count());
            $this->assertSame('disetujui', $hasilTerbaru->status);
            $this->assertSame((int) $hasilPertama->versi + 1, (int) $hasilTerbaru->versi);
        } finally {
            DB::rollBack();
        }
    }

    public function test_dashboard_hanya_menggunakan_versi_hasil_terbaru(): void
    {
        DB::beginTransaction();

        try {
            $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
            $idWilayah = $this->idWilayahManajer();
            $beras = Komoditas::where('nama', 'Beras')->firstOrFail();

            HasilKalkulasi::create([
                'id_wilayah' => $idWilayah,
                'id_komoditas' => $beras->id,
                'tahun' => 2097,
                'bulan' => 1,
                'total_kebutuhan' => 10,
                'total_ketersediaan' => 20,
                'selisih' => 10,
                'status_surplus_defisit' => 'surplus',
                'versi' => 1,
                'status' => 'disetujui',
            ]);
            $hasilTerbaru = HasilKalkulasi::create([
                'id_wilayah' => $idWilayah,
                'id_komoditas' => $beras->id,
                'tahun' => 2097,
                'bulan' => 1,
                'total_kebutuhan' => 15,
                'total_ketersediaan' => 25,
                'selisih' => 10,
                'status_surplus_defisit' => 'surplus',
                'versi' => 2,
                'status' => 'disetujui',
            ]);

            $response = $this->actingAs($user)->get(route('perencanaan.dashboard', [
                'tahun' => 2097,
                'bulan' => 1,
            ]));

            $response->assertOk()->assertViewHas('daftarHasil', function ($hasil) use ($hasilTerbaru): bool {
                return $hasil->count() === 1
                    && (int) $hasil->first()->id_hasil === (int) $hasilTerbaru->id_hasil;
            });
        } finally {
            DB::rollBack();
        }
    }

    public function test_kalkulasi_menjumlahkan_produksi_periode_dan_report_menampilkan_hasil_disetujui(): void
    {
        DB::beginTransaction();

        try {
            $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
            $idWilayah = $this->idWilayahManajer();
            $beras = Komoditas::where('nama', 'Beras')->firstOrFail();

            $this->buatDataDasarDummy($idWilayah, $beras->id);

            foreach (range(1, 6) as $bulan) {
                KetersediaanKomoditas::updateOrCreate(
                    [
                        'id_wilayah' => $idWilayah,
                        'id_komoditas' => $beras->id,
                        'tahun' => 2026,
                        'bulan' => $bulan,
                    ],
                    [
                        'jumlah_produksi' => 100,
                        'satuan' => 'KG',
                    ]
                );
            }

            KomoditasKalkulasiDesa::firstOrCreate(
                ['id_wilayah' => $idWilayah, 'id_komoditas' => $beras->id],
                ['created_at' => now()]
            );
            $response = $this->actingAs($user)->post(route('perencanaan.kebutuhan-komoditas.kalkulasi'), [
                'tahun' => 2026,
                'periode' => 'ganjil',
                'id_komoditas' => $beras->id,
            ]);
            $response->assertSessionHas('status');

            $hasil = HasilKalkulasi::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $beras->id)
                ->where('tahun', 2026)
                ->where('bulan', 1)
                ->latest('versi')
                ->firstOrFail();

            $this->assertEquals(600.0, (float) $hasil->total_ketersediaan);
            $this->assertEquals('disetujui', $hasil->status);

            $response = $this->actingAs($user)->get(route('perencanaan.laporan.index', [
                'tahun' => 2026,
                'periode' => 'ganjil',
            ]));

            $response->assertOk()
                ->assertSee('Beras')
                ->assertSee('600,00');
        } finally {
            DB::rollBack();
        }
    }

    public function test_halaman_kebutuhan_komoditas_dapat_diakses_oleh_manajer(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $this->assertNotNull($user);

        $response = $this->actingAs($user)->get(route('perencanaan.kebutuhan-komoditas.index', [
            'tahun' => 2026,
            'bulan' => 3,
        ]));

        $response->assertStatus(200);
        $response->assertSee('Kebutuhan Komoditas (Hasil Kalkulasi)');
        $response->assertSee('Komoditas Desa');
        $response->assertSee('berdasarkan Kategori');
        $response->assertSee('Beras');
    }

    public function test_halaman_neraca_komoditas_dapat_diakses_dan_menampilkan_status(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $this->assertNotNull($user);

        $response = $this->actingAs($user)->get(route('perencanaan.neraca-komoditas.index', [
            'tahun' => 2026,
            'bulan' => 3,
        ]));

        $response->assertStatus(200);
        $response->assertSee('Surplus Defisit');
        $response->assertSee('SURPLUS');
        $response->assertSee('DEFISIT');
    }

    public function test_post_kalkulasi_berhasil_via_controller(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $idWilayah = $this->idWilayahManajer();
        $beras = Komoditas::where('nama', 'Beras')->firstOrFail();

        DB::beginTransaction();
        try {
            $this->buatDataDasarDummy($idWilayah, $beras->id);
            KomoditasKalkulasiDesa::firstOrCreate(
                ['id_wilayah' => $idWilayah, 'id_komoditas' => $beras->id],
                ['created_at' => now()]
            );

            $response = $this->actingAs($user)->post(route('perencanaan.kebutuhan-komoditas.kalkulasi'), [
                'tahun' => 2026,
                'bulan' => 4, // April masuk periode Januari-Juni
                'id_komoditas' => $beras->id,
            ]);

            $response->assertRedirect(route('perencanaan.neraca-komoditas.index', [
                'tahun' => 2026,
                'periode' => 'ganjil',
                'id_komoditas' => $beras->id,
            ]));
            $response->assertSessionHas('status');

            $countKebutuhanBulanAwalPeriode = KebutuhanKomoditas::where('id_wilayah', $idWilayah)
                ->where('tahun', 2026)
                ->where('bulan', 1)
                ->count();
            $this->assertGreaterThan(0, $countKebutuhanBulanAwalPeriode);
        } finally {
            DB::rollBack();
        }
    }

    public function test_defisit_dapat_memicu_buat_permintaan_pengadaan_dengan_data_terisi(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $hasilDefisit = HasilKalkulasi::where('id_wilayah', $this->idWilayahManajer())
            ->where('status_surplus_defisit', 'defisit')
            ->first();

        $this->assertNotNull($hasilDefisit);

        $response = $this->actingAs($user)->get(route('perencanaan.neraca-komoditas.index', [
            'tahun' => 2026,
            'bulan' => 3,
        ]));

        $response->assertStatus(200);
        $response->assertSee('Lihat rekomendasi pengadaan');
        $response->assertDontSee('Buat Permintaan Pengadaan');

        $redirect = $this->actingAs($user)->get(route('perencanaan.permintaan-pengadaan.from-hasil', [
            'hasil' => $hasilDefisit->id_hasil,
        ]));

        $redirect->assertRedirect(route('perencanaan.permintaan-pengadaan.create', [
            'id_hasil' => $hasilDefisit->id_hasil,
        ]));

        $form = $this->actingAs($user)->get(route('perencanaan.permintaan-pengadaan.create', [
            'id_hasil' => $hasilDefisit->id_hasil,
        ]));

        $form->assertStatus(200);
        $form->assertSee('PR - Pengadaan Defisit');
        $form->assertSee($hasilDefisit->komoditas->nama ?? 'Komoditas');
    }

    public function test_dashboard_m2_dapat_diakses_dan_menampilkan_ringkasan_komoditas(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $idWilayah = $this->idWilayahManajer();
        $this->assertNotNull($user);
        DB::transaction(function () use ($user, $idWilayah): void {
            foreach (Komoditas::where('is_active', true)->get() as $komoditas) {
                KomoditasKalkulasiDesa::firstOrCreate(
                    ['id_wilayah' => $idWilayah, 'id_komoditas' => $komoditas->id],
                    ['created_at' => now()]
                );
            }

            // Pastikan ada data kalkulasi
            $service = app(KalkulasiKebutuhanService::class);
            $service->hitungKebutuhan($idWilayah, 2026, 3);

            $response = $this->actingAs($user)->get(route('perencanaan.dashboard', [
                'tahun' => 2026,
                'bulan' => 3,
            ]));

            $response->assertStatus(200);
            $response->assertSee('Ringkasan Desa');
            $response->assertSee('Distribusi Status Neraca Komoditas');
            $response->assertSee('Surplus');
            $response->assertSee('Defisit');
            $response->assertSee('Hasil Survei');
            $response->assertSee('Jumlah Penduduk');
            $response->assertSee('Potensi Komoditi');
            $response->assertSee('<details', false);
            $response->assertDontSee('<details open', false);
            $response->assertSee('Kalkulasi & Neraca');
            $content = $response->getContent();
            $this->assertLessThan(
                strpos($content, 'Rekomendasi Pengadaan'),
                strpos($content, 'Laporan Surplus Defisit')
            );
            $response->assertDontSee('Jalankan Kalkulasi Desa Saya');
        });
    }

    public function test_laporan_m2_dapat_diakses_dan_menampilkan_rekapitulasi(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $this->assertNotNull($user);

        $response = $this->actingAs($user)->get(route('perencanaan.laporan.index', [
            'tahun' => 2026,
            'bulan' => 3,
        ]));

        $response->assertStatus(200);
        $response->assertSee('Laporan Rekapitulasi Neraca Komoditas Pangan');
        $response->assertSee('LAPORAN KALKULASI');
        $response->assertSee('Cetak / Ekspor PDF');
    }

    public function test_detail_kebutuhan_komoditas_dapat_diakses(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $this->assertNotNull($user);

        $itemKebutuhan = KebutuhanKomoditas::where('id_wilayah', $this->idWilayahManajer())->first();
        $this->assertNotNull($itemKebutuhan);

        $response = $this->actingAs($user)->get(route('perencanaan.kebutuhan-komoditas.show', [
            'kebutuhan_komodita' => $itemKebutuhan->id,
        ]));

        $response->assertStatus(200);
        $response->assertSee('Rincian Perhitungan Kebutuhan Berdasarkan Kelompok Umur');
        $response->assertSee($itemKebutuhan->komoditas->nama ?? 'Komoditas');
    }

    public function test_detail_neraca_komoditas_dapat_diakses(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $this->assertNotNull($user);

        $hasilNeraca = HasilKalkulasi::where('id_wilayah', $this->idWilayahManajer())->first();
        $this->assertNotNull($hasilNeraca);

        $response = $this->actingAs($user)->get(route('perencanaan.neraca-komoditas.show', [
            'neraca_komodita' => $hasilNeraca->id_hasil,
        ]));

        $response->assertStatus(200);
        $response->assertSee('Total Kebutuhan Konsumsi');
        $response->assertSee('Ketersediaan Produksi Panen');
        $response->assertSee('Selisih Neraca');
        $response->assertSee($hasilNeraca->komoditas->nama ?? 'Komoditas');
    }

    public function test_detail_neraca_mendeteksi_catatan_panen_di_bulan_lain_dalam_periode(): void
    {
        DB::beginTransaction();

        try {
            $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
            $idWilayah = $this->idWilayahManajer();
            $beras = Komoditas::where('nama', 'Beras')->firstOrFail();
            $hasil = HasilKalkulasi::create([
                'id_wilayah' => $idWilayah,
                'id_komoditas' => $beras->id,
                'tahun' => 2099,
                'bulan' => 1,
                'total_kebutuhan' => 100,
                'total_ketersediaan' => 50,
                'selisih' => -50,
                'status_surplus_defisit' => 'defisit',
                'versi' => 1,
                'status' => 'disetujui',
            ]);
            KetersediaanKomoditas::create([
                'id_wilayah' => $idWilayah,
                'id_komoditas' => $beras->id,
                'tahun' => 2099,
                'bulan' => 3,
                'jumlah_produksi' => 50,
                'satuan' => 'KG',
            ]);

            $response = $this->actingAs($user)->get(route('perencanaan.neraca-komoditas.show', [
                'neraca_komodita' => $hasil->id_hasil,
            ]));

            $response->assertOk()
                ->assertSee('Tercatat pada kalender panen desa pada periode ini');
        } finally {
            DB::rollBack();
        }
    }

    private function idWilayahManajer(): int
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();

        return (int) DB::table('entitas')->where('id_entitas', $user->id_entitas)->value('id_wilayah');
    }

    private function buatDataDasarDummy(int $idWilayah, int $idKomoditas): void
    {
        foreach (['balita', 'anak', 'remaja', 'dewasa', 'lansia'] as $kelompokUmur) {
            DemografiDesa::updateOrCreate(
                [
                    'id_wilayah' => $idWilayah,
                    'tahun' => 2026,
                    'kelompok_umur' => $kelompokUmur,
                ],
                ['jumlah_penduduk' => 1000]
            );

            StandarKebutuhanKomoditas::updateOrCreate(
                [
                    'id_komoditas' => $idKomoditas,
                    'kelompok_umur' => $kelompokUmur,
                    'berlaku_mulai' => '2026-01-01',
                ],
                [
                    'sektor' => 'pangan',
                    'per_kapita_harian' => 0.01,
                    'satuan' => 'KG',
                    'satuan_periode' => 'harian',
                    'sumber' => 'Data dummy tes kalkulasi',
                    'berlaku_sampai' => null,
                ]
            );
        }
    }
}
