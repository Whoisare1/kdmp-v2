<?php

namespace Tests\Feature;

use App\Models\Master\Komoditas;
use App\Models\Pengguna;
use App\Models\Perencanaan\DemografiDesa;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KetersediaanKomoditas;
use App\Models\Perencanaan\StandarKebutuhanKomoditas;
use App\Models\Tenant\Entitas;
use App\Models\Tenant\Wilayah;
use App\Services\Perencanaan\KalkulasiKebutuhanService;
use Database\Seeders\DataAwalSeeder;
use Database\Seeders\M2PerencanaanSeeder;
use Database\Seeders\PeranSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KalkulasiAkgDanKomparasiDesaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (
            ! Pengguna::where('email', 'manajer@kdmp-a.test')->exists()
            || ! DB::table('master_unit_usaha')->where('kode_unit_usaha', 'SEMBAKO')->exists()
        ) {
            $this->seed(PeranSeeder::class);
            $this->seed(DataAwalSeeder::class);
        }

        $this->seed(M2PerencanaanSeeder::class);

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function idUnitUsahaSembako(): int
    {
        return (int) DB::table('master_unit_usaha')
            ->where('kode_unit_usaha', 'SEMBAKO')
            ->value('id_unit_usaha');
    }

    public function test_akg_balita_nol_tetap_dihitung_valid_tanpa_error(): void
    {
        $wilayah = Wilayah::firstOrCreate(
            ['nama' => 'Desa Uji Coba'],
            ['tingkat' => 'desa', 'is_active' => true]
        );

        $komoditas = Komoditas::firstOrCreate(
            ['nama' => 'Cabai Rawit Merah'],
            ['kategori' => 'pertanian', 'is_active' => true]
        );

        // Buat demografi lengkap
        foreach (['balita' => 50, 'anak' => 100, 'remaja' => 150, 'dewasa' => 300, 'lansia' => 80] as $umur => $jml) {
            DemografiDesa::updateOrCreate(
                ['id_wilayah' => $wilayah->id, 'tahun' => 2026, 'kelompok_umur' => $umur],
                ['jumlah_penduduk' => $jml]
            );
        }

        // Standar AKG: balita = 0 (karena bayi tidak makan cabai), kelompok lain > 0
        foreach (['balita' => 0.000000, 'anak' => 0.005000, 'remaja' => 0.015000, 'dewasa' => 0.020000, 'lansia' => 0.010000] as $umur => $perKapita) {
            StandarKebutuhanKomoditas::updateOrCreate(
                [
                    'id_komoditas' => $komoditas->id,
                    'kelompok_umur' => $umur,
                    'berlaku_mulai' => '2026-01-01',
                ],
                [
                    'sektor' => 'pertanian',
                    'per_kapita_harian' => $perKapita,
                    'satuan' => 'KG',
                    'satuan_periode' => 'harian',
                    'sumber' => 'Uji Coba AKG Balita 0',
                ]
            );
        }

        $service = app(KalkulasiKebutuhanService::class);
        $result = $service->hitungKebutuhan($wilayah->id, 2026, 'ganjil', $komoditas->id);

        $this->assertGreaterThan(0, $result['total_baris_kebutuhan']);
        $this->assertGreaterThan(0, $result['total_hasil_kalkulasi']);

        $hasil = HasilKalkulasi::where('id_wilayah', $wilayah->id)
            ->where('id_komoditas', $komoditas->id)
            ->where('tahun', 2026)
            ->first();

        $this->assertNotNull($hasil);
        $this->assertGreaterThan(0, (float) $hasil->total_kebutuhan);
    }

    public function test_dashboard_bisa_memilah_desa_lain_untuk_komparasi(): void
    {
        $desa1 = Wilayah::where('tingkat', 'desa')->first();
        $desa2 = Wilayah::where('tingkat', 'desa')->skip(1)->first();

        if (! $desa2) {
            $desa2 = Wilayah::create(['nama' => 'Desa Pembanding', 'tingkat' => 'desa', 'is_active' => true]);
        }

        $entitas = Entitas::first();
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first() ?? Pengguna::first();

        $response = $this->actingAs($user)->get(route('perencanaan.dashboard', [
            'id_wilayah' => $desa2->id,
        ]));

        $response->assertOk();
        $response->assertSee('Mode Komparasi');
        $response->assertSee($desa2->nama);
    }

    public function test_dashboard_menampilkan_sektor_perikanan_dan_komoditasnya(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $komoditas = Komoditas::create([
            'nama' => 'Ikan Uji Dashboard',
            'kategori' => 'Perikanan',
            'is_active' => true,
        ]);
        HasilKalkulasi::create([
            'id_wilayah' => Entitas::findOrFail($user->id_entitas)->id_wilayah,
            'id_komoditas' => $komoditas->id,
            'tahun' => 2026,
            'bulan' => 1,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => $this->idUnitUsahaSembako(),
            'status' => 'resmi',
        ]);

        $response = $this->actingAs($user)->get(route('perencanaan.dashboard'));

        $response->assertOk()
            ->assertSee('Perikanan')
            ->assertSee('Pertanian')
            ->assertSee('Perkebunan')
            ->assertSee('Peternakan')
            ->assertSee('Ikan Uji Dashboard')
            ->assertSee('Sektor: Perikanan');
    }

    public function test_dashboard_menampilkan_produksi_perikanan_yang_belum_dikalkulasi(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $idWilayah = Entitas::findOrFail($user->id_entitas)->id_wilayah;
        $komoditas = Komoditas::create([
            'nama' => 'Ikan Produksi Belum Kalkulasi',
            'kategori' => 'perikanan',
            'is_active' => true,
        ]);
        KetersediaanKomoditas::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => $komoditas->id,
            'tahun' => 2026,
            'bulan' => 1,
            'jumlah_produksi' => 125,
            'satuan' => 'KG',
        ]);

        $response = $this->actingAs($user)->get(route('perencanaan.dashboard'));

        $response->assertOk()
            ->assertSee('Ikan Produksi Belum Kalkulasi')
            ->assertSee('Produksi tercatat 125,0 KG')
            ->assertSee('Belum ada hasil kalkulasi');
    }

    public function test_laporan_menampilkan_pemilahan_sektor_defisit_dan_surplus(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first() ?? Pengguna::first();

        $response = $this->actingAs($user)->get(route('perencanaan.laporan.index'));

        $response->assertOk();
        $response->assertSee('Report Surplus & Defisit');
        $response->assertSee('Total Komoditas');
        $response->assertSee('Surplus');
        $response->assertSee('Defisit');
        $response->assertSee('Seimbang');
        $response->assertSee('Lihat rekomendasi pengadaan');
    }

    public function test_laporan_menolak_filter_wilayah_yang_tidak_ada(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->first() ?? Pengguna::first();

        $response = $this->actingAs($user)->get(route('perencanaan.laporan.index', [
            'id_wilayah' => 999999,
        ]));

        $response->assertNotFound();
    }
}
