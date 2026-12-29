<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Master\Komoditas;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KetersediaanKomoditas;
use App\Models\Perencanaan\PermintaanPengadaan;
use App\Models\Perencanaan\PermintaanPengadaanDetail;
use App\Models\Survei\PemenuhanKomoditas;
use App\Models\Survei\SesiSurvei;
use App\Models\Tenant\Entitas;
use App\Models\Tenant\Wilayah;
use App\Services\Perencanaan\PerbandinganHargaService;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class M3PerencanaanTest extends TestCase
{
    use WithoutMiddleware;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        // Test ini sengaja menonaktifkan middleware; sediakan shared error bag
        // yang biasanya dibuat oleh middleware web di request aplikasi nyata.
        View::share('errors', new ViewErrorBag());
        DB::table('master_unit_usaha')->updateOrInsert(
            ['id_unit_usaha' => 1],
            [
                'kode_unit_usaha' => 'SEMBAKO-TEST',
                'nama_unit_usaha' => 'Sembako Test',
                'kode_akun_persediaan' => '11231',
                'kode_akun_pendapatan_anggota' => '41',
                'kode_akun_pendapatan_non_anggota' => '41',
                'kode_akun_hpp' => '431',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_store_pr_menyimpan_header_detail_dan_lokasi_tujuan_valid(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $idWilayah = $this->idWilayahAktif($user);
        $idGudang = $this->idGudangEntitas($user);
        $idBarang = $this->idBarangAktif();
        $idKomoditas = (int) DB::table('master_barang')->where('id_barang', $idBarang)->value('id_komoditas');
        $hasil = HasilKalkulasi::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => $idKomoditas,
            'tahun' => 2026,
            'bulan' => 10,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->post(route('perencanaan.permintaan-pengadaan.store'), [
            'id_hasil' => $hasil->id_hasil,
            'id_barang' => $idBarang,
            'id_gudang' => $idGudang,
            'tgl_pengajuan' => '2026-10-30',
            'catatan' => 'Kebutuhan pengadaan test',
        ]);

        $response->assertRedirect(route('perencanaan.permintaan-pengadaan.show', PermintaanPengadaan::latest('id_permintaan')->value('id_permintaan')));
        $this->assertDatabaseHas('permintaan_pengadaan', [
            'id_entitas' => $user->id_entitas,
            'id_unit_usaha' => 1,
            'id_gudang' => $idGudang,
            'status' => 'draft',
        ]);

        $pr = PermintaanPengadaan::where('id_entitas', $user->id_entitas)->latest('id_permintaan')->firstOrFail();
        $this->assertSame(1, $pr->detail()->count());
        $this->assertSame(75.0, (float) $pr->detail()->first()->jumlah_diminta);
        $this->assertSame($hasil->id_hasil, $pr->detail()->first()->id_hasil);
    }

    public function test_store_pr_menolak_gudang_milik_entitas_lain(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $idWilayah = $this->idWilayahAktif($user);
        $idGudangEntitasLain = (int) DB::table('gudang')
            ->where('id_entitas', '!=', $user->id_entitas)
            ->where('is_active', true)
            ->value('id_gudang');
        $hasil = HasilKalkulasi::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 10,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->post(route('perencanaan.permintaan-pengadaan.store'), [
            'id_hasil' => $hasil->id_hasil,
            'id_barang' => 1,
            'id_gudang' => $idGudangEntitasLain,
            'tgl_pengajuan' => '2026-10-30',
        ]);

        $response->assertNotFound();
        $this->assertSame(0, PermintaanPengadaan::where('id_entitas', $user->id_entitas)->count());
    }

    public function test_calon_supplier_mengambil_potensi_produksi_desa_dan_kosong_dengan_benar(): void
    {
        $service = app(PerbandinganHargaService::class);
        KetersediaanKomoditas::create([
            'id_wilayah' => 1,
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 10,
            'jumlah_produksi' => 500,
            'satuan' => 'KG',
        ]);

        $candidates = $service->calonSupplier(1, 2026, 10);
        $this->assertCount(1, $candidates);
        $this->assertSame(500.0, (float) $candidates->first()->jumlah_produksi);
        $this->assertFalse(array_key_exists('stok_aktual', $candidates->first()->getAttributes()));
        $this->assertCount(0, $service->calonSupplier(1, 2026, 11));
    }

    public function test_perbandingan_harga_mengurutkan_desa_dan_mengabaikan_satuan_berbeda(): void
    {
        $petugas = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $sesiA = SesiSurvei::create([
            'id_petugas' => $petugas->id,
            'id_wilayah' => 1,
            'tahun' => 2026,
            'tanggal_survei' => '2026-10-10',
            'status' => 'disetujui',
        ]);
        $sesiB = SesiSurvei::create([
            'id_petugas' => $petugas->id,
            'id_wilayah' => 2,
            'tahun' => 2026,
            'tanggal_survei' => '2026-10-12',
            'status' => 'disetujui',
        ]);
        $sesiLain = SesiSurvei::create([
            'id_petugas' => $petugas->id,
            'id_wilayah' => 2,
            'tahun' => 2025,
            'tanggal_survei' => '2025-10-12',
            'status' => 'disetujui',
        ]);
        $sesiDraft = SesiSurvei::create([
            'id_petugas' => $petugas->id,
            'id_wilayah' => 1,
            'tahun' => 2026,
            'tanggal_survei' => '2026-10-13',
            'status' => 'draft',
        ]);

        PemenuhanKomoditas::create([
            'id_sesi' => $sesiA->id,
            'id_komoditas' => 1,
            'sumber_pemenuhan' => 'Pasar',
            'nama_tempat' => 'Pasar A',
            'harga' => 12000,
            'satuan_harga' => 'KG',
            'tanggal_survei' => '2026-10-10',
        ]);
        PemenuhanKomoditas::create([
            'id_sesi' => $sesiB->id,
            'id_komoditas' => 1,
            'sumber_pemenuhan' => 'Pasar',
            'nama_tempat' => 'Pasar B',
            'harga' => 10000,
            'satuan_harga' => 'KG',
            'tanggal_survei' => '2026-10-12',
        ]);
        PemenuhanKomoditas::create([
            'id_sesi' => $sesiB->id,
            'id_komoditas' => 1,
            'sumber_pemenuhan' => 'Pasar',
            'nama_tempat' => 'Pasar B',
            'harga' => 9,
            'satuan_harga' => 'LITER',
            'tanggal_survei' => '2026-10-12',
        ]);
        PemenuhanKomoditas::create([
            'id_sesi' => $sesiLain->id,
            'id_komoditas' => 1,
            'sumber_pemenuhan' => 'Pasar',
            'nama_tempat' => 'Pasar Lama',
            'harga' => 1,
            'satuan_harga' => 'KG',
            'tanggal_survei' => '2025-10-12',
        ]);
        PemenuhanKomoditas::create([
            'id_sesi' => $sesiDraft->id,
            'id_komoditas' => 1,
            'sumber_pemenuhan' => 'Pasar',
            'nama_tempat' => 'Pasar Draft',
            'harga' => 1,
            'satuan_harga' => 'KG',
            'tanggal_survei' => '2026-10-13',
        ]);

        $result = app(PerbandinganHargaService::class)->bandingkan(1, 1, 2026, 10);

        $this->assertSame(10000.0, $result['lowest']);
        $this->assertSame(12000.0, $result['highest']);
        $this->assertSame(2000.0, $result['difference']);
        $this->assertSame('KG', $result['satuan']);
        $this->assertSame([2, 1], $result['items']->pluck('id_wilayah_sumber')->all());
        $this->assertSame([1, 2], $result['items']->pluck('rank_harga')->all());
    }

    public function test_perbandingan_harga_mengembalikan_ringkasan_kosong(): void
    {
        $result = app(PerbandinganHargaService::class)->bandingkan(1, 5, 2026, 12);

        $this->assertCount(0, $result['items']);
        $this->assertNull($result['lowest']);
        $this->assertNull($result['highest']);
        $this->assertNull($result['difference']);
        $this->assertNull($result['satuan']);
    }

    public function test_store_pr_menggunakan_harga_survei_valid_dan_menghitung_subtotal(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $idWilayah = $this->idWilayahAktif($user);
        $idGudang = $this->idGudangEntitas($user);
        $idBarang = $this->idBarangAktif();
        $idKomoditas = (int) DB::table('master_barang')->where('id_barang', $idBarang)->value('id_komoditas');
        $sesi = SesiSurvei::create([
            'id_petugas' => $user->id,
            'id_wilayah' => $idWilayah,
            'tahun' => 2026,
            'tanggal_survei' => '2026-10-10',
            'status' => 'disetujui',
        ]);
        PemenuhanKomoditas::create([
            'id_sesi' => $sesi->id,
            'id_komoditas' => $idKomoditas,
            'sumber_pemenuhan' => 'Pasar',
            'nama_tempat' => 'Pasar A',
            'harga' => 12000,
            'satuan_harga' => 'KG',
            'tanggal_survei' => '2026-10-10',
        ]);
        $hasil = HasilKalkulasi::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => $idKomoditas,
            'tahun' => 2026,
            'bulan' => 10,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -2,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->post(route('perencanaan.permintaan-pengadaan.store'), [
            'id_hasil' => $hasil->id_hasil,
            'id_barang' => $idBarang,
            'id_gudang' => $idGudang,
            'tgl_pengajuan' => '2026-10-30',
        ]);

        $pr = PermintaanPengadaan::where('id_entitas', $user->id_entitas)->latest('id_permintaan')->firstOrFail();
        $response->assertRedirect(route('perencanaan.permintaan-pengadaan.show', $pr->id_permintaan));
        $detail = $pr->detail()->firstOrFail();
        $this->assertSame(12000.0, (float) $detail->harga_perkiraan);
        $this->assertSame(24000.0, (float) $detail->subtotal);
        $this->assertSame(24000.0, (float) $pr->total_nilai);
    }

    public function test_index_perencanaan_menampilkan_kebutuhan_defisit_dari_kalkulasi(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        HasilKalkulasi::create([
            'id_wilayah' => $this->idWilayahAktif($user),
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 7,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->get(route('perencanaan.permintaan-pengadaan.index'));

        $response->assertOk()
            ->assertSee('Perencanaan Pengadaan Antar-Desa')
            ->assertSee('Belum ada pasangan untuk direkomendasikan')
            ->assertDontSee('Buat draft PR')
            ->assertSee('Periode Genap')
            ->assertSee('komoditas');
    }

    public function test_halaman_rekomendasi_dapat_dibuka_dari_menu_sidebar_perencanaan(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $urlRekomendasi = route('perencanaan.rekomendasi-pengadaan.index');

        $this->actingAs($user)
            ->get($urlRekomendasi)
            ->assertOk()
            ->assertSee('Perencanaan Pengadaan')
            ->assertSee($urlRekomendasi, false);
    }

    public function test_rekomendasi_mengelompokkan_semua_kategori_komoditas(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $komoditas = Komoditas::create([
            'nama' => 'Ikan Uji Rekomendasi',
            'kategori' => 'perikanan',
            'is_active' => true,
        ]);
        $hasil = HasilKalkulasi::create([
            'id_wilayah' => $this->idWilayahAktif($user),
            'id_komoditas' => $komoditas->id,
            'tahun' => 2026,
            'bulan' => 7,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->get(route('perencanaan.permintaan-pengadaan.index'));

        $response->assertOk()
            ->assertSee('Perikanan')
            ->assertSee('Pertanian')
            ->assertSee('Perkebunan')
            ->assertSee('Peternakan')
            ->assertSee('Ikan Uji Rekomendasi')
            ->assertSee('Belum ada pasangan untuk direkomendasikan')
            ->assertDontSee(route('perencanaan.permintaan-pengadaan.from-hasil', $hasil->id_hasil))
            ->assertDontSee('Setujui PR')
            ->assertDontSee('<details open', false);
    }

    public function test_rekomendasi_menampilkan_nama_komoditas_satu_kali_dengan_dropdown_periode_panen(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $komoditas = Komoditas::create([
            'nama' => 'Komoditas Uji Periode Panen',
            'kategori' => 'pertanian',
            'is_active' => true,
        ]);

        foreach ([1, 7] as $bulan) {
            HasilKalkulasi::create([
                'id_wilayah' => $this->idWilayahAktif($user),
                'id_komoditas' => $komoditas->id,
                'tahun' => 2099,
                'bulan' => $bulan,
                'total_kebutuhan' => 100,
                'total_ketersediaan' => 25,
                'selisih' => -75,
                'status_surplus_defisit' => 'defisit',
                'id_unit_usaha_rekomendasi' => 1,
                'status' => 'disetujui',
            ]);
        }

        $response = $this->actingAs($user)->get(route('perencanaan.rekomendasi-pengadaan.index'));

        $response->assertOk()
            ->assertSee('2 periode panen')
            ->assertSee('Periode Ganjil · Tahun 2099')
            ->assertSee('Periode Genap · Tahun 2099');
        $this->assertSame(1, substr_count($response->getContent(), $komoditas->nama));
    }

    public function test_rekomendasi_mencocokkan_defisit_dengan_desa_surplus_seperiode(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $idWilayah = $this->idWilayahAktif($user);
        $desaSurplus = Wilayah::firstOrCreate(
            ['nama' => 'Desa Surplus Rekomendasi Uji'],
            ['tingkat' => 'desa', 'is_active' => true]
        );
        $desaBedaPeriode = Wilayah::firstOrCreate(
            ['nama' => 'Desa Surplus Beda Periode Uji'],
            ['tingkat' => 'desa', 'is_active' => true]
        );
        $this->buatEntitasDesaAktif($desaSurplus);
        $versiDefisit = (int) HasilKalkulasi::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', 1)
            ->where('tahun', 2026)
            ->where('bulan', 7)
            ->max('versi') + 1;
        $versiSurplus = (int) HasilKalkulasi::where('id_wilayah', $desaSurplus->id)
            ->where('id_komoditas', 1)
            ->where('tahun', 2026)
            ->where('bulan', 7)
            ->max('versi') + 1;

        HasilKalkulasi::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 7,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'versi' => $versiDefisit,
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);
        HasilKalkulasi::create([
            'id_wilayah' => $desaSurplus->id,
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 7,
            'total_kebutuhan' => 25,
            'total_ketersediaan' => 100,
            'selisih' => 75,
            'status_surplus_defisit' => 'surplus',
            'versi' => $versiSurplus,
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);
        HasilKalkulasi::create([
            'id_wilayah' => $desaBedaPeriode->id,
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 1,
            'total_kebutuhan' => 25,
            'total_ketersediaan' => 100,
            'selisih' => 75,
            'status_surplus_defisit' => 'surplus',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->get(route('perencanaan.permintaan-pengadaan.index'));

        $response->assertOk()
            ->assertSee($desaSurplus->nama)
            ->assertSee('Komoditas Defisit Desa Sendiri')
            ->assertSee('Periode Genap')
            ->assertSee('Tahun 2026')
            ->assertSee('Surplus Komoditas Desa Lain')
            ->assertSee('Pilih desa surplus')
            ->assertSee('Ajukan pencocokan ke Gudang')
            ->assertSee('Surplus 75,00')
            ->assertSee('Tersedia 100,00')
            ->assertDontSee($desaBedaPeriode->nama);
    }

    public function test_form_pencocokan_menggunakan_alur_bilateral(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $idWilayah = $this->idWilayahAktif($user);
        $desaSurplus = Wilayah::firstOrCreate(
            ['nama' => 'Desa Surplus Alur Bilateral Uji'],
            ['tingkat' => 'desa', 'is_active' => true]
        );
        $this->buatEntitasDesaAktif($desaSurplus);
        HasilKalkulasi::create([
            'id_wilayah' => $idWilayah,
            'id_komoditas' => 1,
            'tahun' => 2098,
            'bulan' => 1,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);
        HasilKalkulasi::create([
            'id_wilayah' => $desaSurplus->id,
            'id_komoditas' => 1,
            'tahun' => 2098,
            'bulan' => 1,
            'total_kebutuhan' => 25,
            'total_ketersediaan' => 100,
            'selisih' => 75,
            'status_surplus_defisit' => 'surplus',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $this->actingAs($user)
            ->get(route('perencanaan.rekomendasi-pengadaan.index'))
            ->assertOk()
            ->assertSee('Ajukan pencocokan ke Gudang')
            ->assertSee(route('perencanaan.rekomendasi-pengadaan.ajukan-ke-gudang'))
            ->assertSee('id_hasil_pengaju', false)
            ->assertSee('id_hasil_penerima', false)
            ->assertDontSee('Setujui permintaan desa ini');
    }

    public function test_endpoint_rekomendasi_lama_sudah_ditutup(): void
    {
        $jumlahPembelianSebelumnya = DB::table('pembelian')->count();

        $this->post('/perencanaan/rekomendasi-pengadaan', [
                'id_hasil_defisit' => 1,
                'id_hasil_surplus' => 2,
            ])
            ->assertStatus(405);

        $this->post('/perencanaan/rekomendasi-pengadaan/1/setujui')
            ->assertNotFound();

        $this->assertSame($jumlahPembelianSebelumnya, DB::table('pembelian')->count());
    }

    private function buatEntitasDesaAktif(Wilayah $wilayah): Entitas
    {
        return Entitas::updateOrCreate(
            ['id_wilayah' => $wilayah->id],
            [
                'kode_entitas' => 'UJI-'.strtoupper(substr(md5((string) $wilayah->id), 0, 8)),
                'nama_entitas' => 'Entitas '.$wilayah->nama,
                'tahun_buku_awal' => 2026,
                'is_active' => true,
                'status' => 'APPROVED',
            ]
        );
    }

    public function test_laporan_desa_sendiri_memiliki_tautan_ke_rekomendasi_pengadaan(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $hasil = HasilKalkulasi::create([
            'id_wilayah' => $this->idWilayahAktif($user),
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 1,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->get(route('perencanaan.laporan.index', [
            'periode' => 'ganjil',
        ]));

        $response->assertOk()
            ->assertSee('Ajukan rekomendasi')
            ->assertSee(route('perencanaan.rekomendasi-pengadaan.index'))
            ->assertDontSee(route('perencanaan.rekomendasi-pengadaan.broadcast'))
            ->assertDontSee(route('perencanaan.permintaan-pengadaan.from-hasil', $hasil->id_hasil));
        $this->assertSame(0, PermintaanPengadaanDetail::where('id_hasil', $hasil->id_hasil)->count());
    }

    public function test_desa_aktif_tidak_bisa_membuat_pr_dari_hasil_desa_lain(): void
    {
        $user = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $wilayahLain = Wilayah::where('id', '!=', $this->idWilayahAktif($user))->firstOrFail();
        $hasilDesaLain = HasilKalkulasi::create([
            'id_wilayah' => $wilayahLain->id,
            'id_komoditas' => 1,
            'tahun' => 2026,
            'bulan' => 7,
            'total_kebutuhan' => 100,
            'total_ketersediaan' => 25,
            'selisih' => -75,
            'status_surplus_defisit' => 'defisit',
            'id_unit_usaha_rekomendasi' => 1,
            'status' => 'disetujui',
        ]);

        $response = $this->actingAs($user)->get(route('perencanaan.permintaan-pengadaan.from-hasil', $hasilDesaLain->id_hasil));

        $response->assertForbidden();
    }

    public function test_halaman_perbandingan_harga_menampilkan_data_dan_periode_yang_dipilih(): void
    {
        $petugas = Pengguna::where('email', 'manajer@kdmp-a.test')->firstOrFail();
        $sesi = SesiSurvei::create([
            'id_petugas' => $petugas->id,
            'id_wilayah' => $this->idWilayahAktif($petugas),
            'tahun' => 2026,
            'tanggal_survei' => '2026-10-10',
            'status' => 'disetujui',
        ]);
        PemenuhanKomoditas::create([
            'id_sesi' => $sesi->id,
            'id_komoditas' => 1,
            'sumber_pemenuhan' => 'Pasar',
            'nama_tempat' => 'Pasar A',
            'harga' => 12000,
            'satuan_harga' => 'KG',
            'tanggal_survei' => '2026-10-10',
        ]);

        $response = $this->actingAs($petugas)->get(route('perencanaan.perbandingan-harga.index', [
            'id_komoditas' => 1,
            'tahun' => 2026,
            'periode' => 'genap',
        ]));

        $response->assertOk()
            ->assertSee('Rp 12.000,00')
            ->assertSee('Genap (Juli–Desember)');
    }

    private function idWilayahAktif(Pengguna $user): int
    {
        return (int) DB::table('entitas')->where('id_entitas', $user->id_entitas)->value('id_wilayah');
    }

    private function idGudangEntitas(Pengguna $user): int
    {
        return (int) DB::table('gudang')
            ->where('id_entitas', $user->id_entitas)
            ->where('is_active', true)
            ->value('id_gudang');
    }

    private function idBarangAktif(): int
    {
        return (int) DB::table('master_barang')
            ->where('is_active', true)
            ->value('id_barang');
    }
}
