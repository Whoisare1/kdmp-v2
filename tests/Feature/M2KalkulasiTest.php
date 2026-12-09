<?php

namespace Tests\Feature;

use App\Models\Master\Komoditas;
use App\Models\Pengguna;
use App\Models\Perencanaan\DemografiDesa;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KebutuhanKomoditas;
use App\Models\Perencanaan\KetersediaanKomoditas;
use App\Models\Perencanaan\KomoditasKalkulasiDesa;
use App\Services\Perencanaan\KalkulasiKebutuhanService;
use Database\Seeders\DataAwalSeeder;
use Database\Seeders\M2PerencanaanSeeder;
use Database\Seeders\PeranSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class M2KalkulasiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Pengguna::where('email', 'manajer@kdmp-a.test')->exists()) {
            $this->seed(PeranSeeder::class);
            $this->seed(DataAwalSeeder::class);
        }

        $this->seed(M2PerencanaanSeeder::class);

        DB::beginTransaction();
        $this->siapkanDataDasarKalkulasi($this->idWilayahManajer());
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function siapkanDataDasarKalkulasi(int $idWilayah): void
    {
        foreach (['balita' => 120, 'anak' => 250, 'remaja' => 300, 'dewasa' => 900, 'lansia' => 180] as $umur => $jumlah) {
            DemografiDesa::updateOrCreate(
                ['id_wilayah' => $idWilayah, 'tahun' => 2026, 'kelompok_umur' => $umur],
                ['jumlah_penduduk' => $jumlah]
            );
        }

        $beras = Komoditas::where('nama', 'Beras')->first();
        if ($beras) {
            KetersediaanKomoditas::updateOrCreate(
                ['id_wilayah' => $idWilayah, 'id_komoditas' => $beras->id, 'tahun' => 2026, 'bulan' => 3],
                ['jumlah_produksi' => 18000, 'satuan' => 'KG']
            );
        }

        $gula = Komoditas::where('nama', 'Gula Pasir')->first();
        if ($gula) {
            KetersediaanKomoditas::where('id_wilayah', $idWilayah)
                ->where('id_komoditas', $gula->id)
                ->where('tahun', 2026)
                ->where('bulan', 3)
                ->delete();
        }
    }

    public function test_service_kalkulasi_kebutuhan_menghitung_dengan_benar(): void
    {
        $idWilayah = $this->idWilayahManajer();
        $service = app(KalkulasiKebutuhanService::class);
        $result = $service->hitungKebutuhan($idWilayah, 2026, 3);

        $this->assertEquals($idWilayah, $result['id_wilayah']);
        $this->assertEquals(2026, $result['tahun']);
        $this->assertEquals(3, $result['bulan']);
        $this->assertEquals(31, $result['jumlah_hari']);
        $this->assertGreaterThan(0, $result['total_baris_kebutuhan']);
        $this->assertGreaterThan(0, $result['total_hasil_kalkulasi']);

        // Cek bahwa kebutuhan_komoditas terisi
        $countKebutuhan = KebutuhanKomoditas::where('id_wilayah', $idWilayah)
            ->where('tahun', 2026)
            ->where('bulan', 3)
            ->count();
        $this->assertGreaterThan(0, $countKebutuhan);

        // Cek bahwa hasil_kalkulasi terisi dengan status surplus/defisit
        $hasilBeras = HasilKalkulasi::where('id_wilayah', $idWilayah)
            ->where('tahun', 2026)
            ->where('bulan', 3)
            ->whereHas('komoditas', fn ($q) => $q->where('nama', 'Beras'))
            ->first();

        $this->assertNotNull($hasilBeras);
        $this->assertEquals('surplus', $hasilBeras->status_surplus_defisit);
        $this->assertSame('resmi', $hasilBeras->status);
        $this->assertGreaterThan(0, (float) $hasilBeras->total_kebutuhan);
        $this->assertEquals(18000.0, (float) $hasilBeras->total_ketersediaan);

        // Cek Gula Pasir defisit
        $hasilGula = HasilKalkulasi::where('id_wilayah', $idWilayah)
            ->where('tahun', 2026)
            ->where('bulan', 3)
            ->whereHas('komoditas', fn ($q) => $q->where('nama', 'Gula Pasir'))
            ->first();

        $this->assertNotNull($hasilGula);
        $this->assertEquals('defisit', $hasilGula->status_surplus_defisit);
        $this->assertEquals(0.0, (float) $hasilGula->total_ketersediaan);
    }

    public function test_kalkulasi_enam_bulanan_menjumlahkan_produksi_lintas_bulan(): void
    {
        $idWilayah = $this->idWilayahManajer();
        $beras = Komoditas::where('nama', 'Beras')->firstOrFail();

        KetersediaanKomoditas::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', $beras->id)
            ->where('tahun', 2026)
            ->whereIn('bulan', [1, 2, 3, 4, 5, 6])
            ->delete();

        KetersediaanKomoditas::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => $beras->id,
            'tahun' => 2026,
            'bulan' => 1,
            'jumlah_produksi' => 1000,
            'satuan' => 'KG',
        ]);
        KetersediaanKomoditas::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => $beras->id,
            'tahun' => 2026,
            'bulan' => 4,
            'jumlah_produksi' => 2.5,
            'satuan' => 'TON',
        ]);

        $service = app(KalkulasiKebutuhanService::class);
        $service->hitungKebutuhan($idWilayah, 2026, 'ganjil', $beras->id);

        $hasil = HasilKalkulasi::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', $beras->id)
            ->where('tahun', 2026)
            ->where('bulan', 1)
            ->latest('versi')
            ->firstOrFail();

        $this->assertEquals(3500.0, (float) $hasil->total_ketersediaan);
    }

    public function test_kalkulasi_menolak_satuan_yang_tidak_dapat_dikonversi(): void
    {
        $idWilayah = $this->idWilayahManajer();
        $beras = Komoditas::where('nama', 'Beras')->firstOrFail();

        KetersediaanKomoditas::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', $beras->id)
            ->where('tahun', 2026)
            ->whereIn('bulan', [1, 2, 3, 4, 5, 6])
            ->delete();

        KetersediaanKomoditas::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => $beras->id,
            'tahun' => 2026,
            'bulan' => 1,
            'jumlah_produksi' => 100,
            'satuan' => 'BUTIR',
        ]);

        try {
            app(KalkulasiKebutuhanService::class)
                ->hitungKebutuhan($idWilayah, 2026, 'ganjil', $beras->id);
            $this->fail('Satuan BUTIR seharusnya tidak dijumlahkan ke kebutuhan KG tanpa konversi.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('tidak dapat dikonversi', $exception->getMessage());
        }
    }

    public function test_kalkulasi_bersifat_idempotent_tidak_duplikasi(): void
    {
        $idWilayah = $this->idWilayahManajer();
        $service = app(KalkulasiKebutuhanService::class);

        // Jalankan kalkulasi pertama
        $service->hitungKebutuhan($idWilayah, 2026, 3);
        $count1 = KebutuhanKomoditas::where('id_wilayah', $idWilayah)->where('tahun', 2026)->where('bulan', 3)->count();
        $countHasil1 = HasilKalkulasi::where('id_wilayah', $idWilayah)->where('tahun', 2026)->where('bulan', 3)->count();

        // Jalankan kalkulasi kedua dengan parameter sama
        $service->hitungKebutuhan($idWilayah, 2026, 3);
        $count2 = KebutuhanKomoditas::where('id_wilayah', $idWilayah)->where('tahun', 2026)->where('bulan', 3)->count();
        $countHasil2 = HasilKalkulasi::where('id_wilayah', $idWilayah)->where('tahun', 2026)->where('bulan', 3)->count();

        $this->assertEquals($count1, $count2);
        $this->assertEquals($countHasil1, $countHasil2);
    }

    public function test_perubahan_input_membuat_versi_hasil_resmi_baru(): void
    {
        $idWilayah = $this->idWilayahManajer();
        $beras = Komoditas::where('nama', 'Beras')->firstOrFail();
        $populasi2026 = DemografiDesa::where('id_wilayah', $idWilayah)
            ->where('tahun', 2026)
            ->get();
        foreach ($populasi2026 as $demo) {
            DemografiDesa::create([
                'id_wilayah' => $idWilayah,
                'tahun' => 2028,
                'kelompok_umur' => $demo->kelompok_umur,
                'jumlah_penduduk' => $demo->jumlah_penduduk,
            ]);
        }
        KetersediaanKomoditas::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => $beras->id,
            'tahun' => 2028,
            'bulan' => 3,
            'jumlah_produksi' => 18000,
            'satuan' => 'KG',
        ]);

        $service = app(KalkulasiKebutuhanService::class);
        $service->hitungKebutuhan($idWilayah, 2028, 3, $beras->id);
        $hasilLama = HasilKalkulasi::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', $beras->id)
            ->where('tahun', 2028)
            ->where('bulan', 3)
            ->firstOrFail();
        KetersediaanKomoditas::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', $beras->id)
            ->where('tahun', 2028)
            ->where('bulan', 3)
            ->update(['jumlah_produksi' => 17000]);

        $service->hitungKebutuhan($idWilayah, 2028, 3, $beras->id);
        $hasilBaru = HasilKalkulasi::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', $beras->id)
            ->where('tahun', 2028)
            ->where('bulan', 3)
            ->latest('versi')
            ->firstOrFail();

        $this->assertSame('resmi', $hasilBaru->status);
        $this->assertSame((int) $hasilLama->versi + 1, (int) $hasilBaru->versi);
        $this->assertNotSame((int) $hasilLama->id_hasil, (int) $hasilBaru->id_hasil);
        $this->assertSame(18000.0, (float) $hasilLama->total_ketersediaan);
    }

    public function test_halaman_kebutuhan_komoditas_dapat_diakses_oleh_manajer(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $this->assertNotNull($user);
        $idWilayah = $this->idWilayahManajer();
        foreach (Komoditas::where('is_active', true)->get() as $komoditas) {
            KomoditasKalkulasiDesa::firstOrCreate(
                ['id_wilayah' => $idWilayah, 'id_komoditas' => $komoditas->id],
                ['created_at' => now()]
            );
        }
        app(KalkulasiKebutuhanService::class)->hitungKebutuhan($idWilayah, 2026, 3);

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
        app(KalkulasiKebutuhanService::class)->hitungKebutuhan($this->idWilayahManajer(), 2026, 3);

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

        foreach (Komoditas::where('is_active', true)->get() as $komoditas) {
            KomoditasKalkulasiDesa::firstOrCreate(
                ['id_wilayah' => $idWilayah, 'id_komoditas' => $komoditas->id],
                ['created_at' => now()]
            );
        }

        $response = $this->actingAs($user)->post(route('perencanaan.kebutuhan-komoditas.kalkulasi'), [
            'tahun' => 2026,
            'bulan' => 4, // April 30 hari
        ]);

        $response->assertRedirect(route('perencanaan.neraca-komoditas.index', [
            'tahun' => 2026,
            'periode' => 'ganjil',
        ]));
        $response->assertSessionHas('status');

        $countKebutuhanBulan4 = KebutuhanKomoditas::where('id_wilayah', $idWilayah)
            ->where('tahun', 2026)
            ->where('bulan', 4)
            ->count();
        $this->assertGreaterThan(0, $countKebutuhanBulan4);
    }

    public function test_defisit_dapat_memicu_buat_permintaan_pengadaan_dengan_data_terisi(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $idWilayah = $this->idWilayahManajer();
        $beras = Komoditas::where('nama', 'Beras')->firstOrFail();
        KetersediaanKomoditas::updateOrCreate(
            ['id_wilayah' => $idWilayah, 'id_komoditas' => $beras->id, 'tahun' => 2026, 'bulan' => 3],
            ['jumlah_produksi' => 1000, 'satuan' => 'KG']
        );
        app(KalkulasiKebutuhanService::class)->hitungKebutuhan($idWilayah, 2026, 3);
        $hasilDefisit = HasilKalkulasi::resmiTerbaru()
            ->where('id_wilayah', $idWilayah)
            ->where('id_komoditas', $beras->id)
            ->where('tahun', 2026)
            ->where('bulan', 3)
            ->where('status_surplus_defisit', 'defisit')
            ->firstOrFail();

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
        $response->assertSee('Report Surplus & Defisit');
        $response->assertSee('Total Komoditas');
        $response->assertSee('Surplus');
        $response->assertSee('Defisit');
    }

    public function test_detail_kebutuhan_komoditas_dapat_diakses(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first();
        $this->assertNotNull($user);
        $idWilayah = $this->idWilayahManajer();
        app(KalkulasiKebutuhanService::class)->hitungKebutuhan($idWilayah, 2026, 3);

        $itemKebutuhan = KebutuhanKomoditas::where('id_wilayah', $idWilayah)->first();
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
        $idWilayah = $this->idWilayahManajer();
        app(KalkulasiKebutuhanService::class)->hitungKebutuhan($idWilayah, 2026, 3);

        $hasilNeraca = HasilKalkulasi::where('id_wilayah', $idWilayah)->first();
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

    private function idWilayahManajer(): int
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();

        return (int) DB::table('entitas')->where('id_entitas', $user->id_entitas)->value('id_wilayah');
    }
}
