<?php

namespace Tests\Feature;

use App\Models\Gudang\PermintaanAntarEntitas;
use App\Models\Konsinyasi\PengirimanKonsinyasi;
use App\Models\Pengguna;
use App\Notifications\AppNotification;
use App\Services\KonsinyasiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class NotifikasiGudangDanKonsinyasiTest extends TestCase
{
    use DatabaseTransactions;

    private int $idEntitasPemilik;
    private int $idEntitasPenerima;
    private int $idGudangPemilik;
    private int $idGudangPenerima;
    private int $idBarang;
    private Pengguna $penggunaPemilik;
    private Pengguna $penggunaPenerima;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $this->idEntitasPemilik = $this->buatEntitas('PA'.$suffix, 'Desa Pemilik '.$suffix);
        $this->idEntitasPenerima = $this->buatEntitas('PB'.$suffix, 'Desa Penerima '.$suffix);

        $this->penggunaPemilik = $this->buatPengguna($this->idEntitasPemilik, 'pemilik-notif-'.$suffix.'@example.test', 'admin_gudang');
        $this->penggunaPenerima = $this->buatPengguna($this->idEntitasPenerima, 'penerima-notif-'.$suffix.'@example.test', 'admin_gudang');

        $this->idGudangPemilik = DB::table('gudang')->insertGetId([
            'id_entitas' => $this->idEntitasPemilik,
            'kode_gudang' => 'GPA'.$suffix,
            'nama_gudang' => 'Gudang A '.$suffix,
            'is_active' => true,
        ]);
        $this->idGudangPenerima = DB::table('gudang')->insertGetId([
            'id_entitas' => $this->idEntitasPenerima,
            'kode_gudang' => 'GPB'.$suffix,
            'nama_gudang' => 'Gudang B '.$suffix,
            'is_active' => true,
        ]);
        $this->idBarang = $this->buatBarang($suffix);
    }

    public function test_command_cek_batas_titip_konsinyasi_mengirim_notifikasi_ke_pemilik_dan_penerima(): void
    {
        $kirimanLewat = PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-LWT-'.strtoupper(bin2hex(random_bytes(3))),
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => $this->idGudangPemilik,
            'id_gudang_tujuan' => $this->idGudangPenerima,
            'tgl_kirim' => now()->subDays(20)->toDateString(),
            'tgl_batas_titip' => now()->subDay()->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'status' => 'diterima',
            'status_posting' => 'T',
        ]);

        DB::table('stok_konsinyasi')->insert([
            'id_kiriman' => $kirimanLewat->id_kiriman,
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_penerima' => $this->idGudangPenerima,
            'id_barang' => $this->idBarang,
            'qty_titip' => 10,
            'qty_terjual' => 4,
            'qty_retur' => 0,
            'qty_susut' => 0,
            'qty_sisa' => 6,
            'harga_titip_satuan' => 10000,
            'harga_jual_satuan' => 12000,
            'hpp_pemilik' => 7000,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Kiriman mendekati batas titip (10 hari lagi), tetapi sisa stok 0 -> tidak boleh memicu notifikasi
        $kirimanHabis = PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-HBS-'.strtoupper(bin2hex(random_bytes(3))),
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => $this->idGudangPemilik,
            'id_gudang_tujuan' => $this->idGudangPenerima,
            'tgl_kirim' => now()->subDays(10)->toDateString(),
            'tgl_batas_titip' => now()->addDays(10)->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'status' => 'diterima',
            'status_posting' => 'T',
        ]);

        DB::table('stok_konsinyasi')->insert([
            'id_kiriman' => $kirimanHabis->id_kiriman,
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_penerima' => $this->idGudangPenerima,
            'id_barang' => $this->idBarang,
            'qty_titip' => 5,
            'qty_terjual' => 5,
            'qty_retur' => 0,
            'qty_susut' => 0,
            'qty_sisa' => 0,
            'harga_titip_satuan' => 10000,
            'harga_jual_satuan' => 12000,
            'hpp_pemilik' => 7000,
            'status' => 'habis',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('konsinyasi:cek-batas-titip')->assertExitCode(0);

        $notifPemilik = $this->penggunaPemilik->notifications()->get();
        $notifPenerima = $this->penggunaPenerima->notifications()->get();

        $this->assertCount(1, $notifPemilik);
        $this->assertCount(1, $notifPenerima);
        $this->assertSame('konsinyasi_lewat_batas_titip', $notifPemilik->first()->data['type']);
        $this->assertSame((int) $kirimanLewat->id_kiriman, (int) $notifPemilik->first()->data['id_kiriman']);

        // Jalankan lagi dalam 24 jam selama unread -> tidak duplikat
        $this->artisan('konsinyasi:cek-batas-titip')->assertExitCode(0);
        $this->assertCount(1, $this->penggunaPemilik->notifications()->get());
    }

    public function test_posting_dan_terima_konsinyasi_mengirim_notifikasi_antar_entitas(): void
    {
        $kiriman = PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-NTF-'.strtoupper(bin2hex(random_bytes(3))),
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => $this->idGudangPemilik,
            'id_gudang_tujuan' => $this->idGudangPenerima,
            'tgl_kirim' => now()->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'status' => 'draft',
            'status_posting' => 'F',
        ]);

        $mockService = Mockery::mock(KonsinyasiService::class);
        $mockService->shouldReceive('kirim')
            ->once()
            ->with((int) $kiriman->id_kiriman)
            ->andReturnUsing(function () use ($kiriman): bool {
                $kiriman->update(['status' => 'dikirim', 'status_posting' => 'T']);

                return true;
            });
        $this->app->instance(KonsinyasiService::class, $mockService);

        $this->actingAs($this->penggunaPemilik)
            ->post(route('konsinyasi.pengiriman.posting', $kiriman->id_kiriman))
            ->assertRedirect(route('konsinyasi.pengiriman.show', $kiriman->id_kiriman));

        $notifMasuk = $this->penggunaPenerima->notifications()->first();
        $this->assertNotNull($notifMasuk);
        $this->assertSame('konsinyasi_kiriman_masuk', $notifMasuk->data['type']);

        $this->actingAs($this->penggunaPenerima)
            ->patch(route('konsinyasi.pengiriman.terima', $kiriman->id_kiriman))
            ->assertRedirect(route('konsinyasi.pengiriman.show', $kiriman->id_kiriman));

        $notifDiterima = $this->penggunaPemilik->notifications()->first();
        $this->assertNotNull($notifDiterima);
        $this->assertSame('konsinyasi_kiriman_diterima', $notifDiterima->data['type']);
    }

    public function test_halaman_notifikasi_mendukung_filter_belum_dibaca_dan_tandai_semua(): void
    {
        $this->penggunaPemilik->notify(new AppNotification(
            title: 'Notif Satu',
            message: 'Pesan belum dibaca 1',
            url: '/gudang',
            data: ['type' => 'uji_1'],
        ));
        $this->penggunaPemilik->notify(new AppNotification(
            title: 'Notif Dua',
            message: 'Pesan sudah dibaca 2',
            url: '/gudang',
            data: ['type' => 'uji_2'],
        ));

        $notifKedua = $this->penggunaPemilik->notifications()->where('data->type', 'uji_2')->firstOrFail();
        $notifKedua->markAsRead();

        $this->actingAs($this->penggunaPemilik)
            ->get(route('notifications.index', ['status' => 'belum_dibaca']))
            ->assertOk()
            ->assertSee('Notif Satu')
            ->assertDontSee('Notif Dua');

        $this->actingAs($this->penggunaPemilik)
            ->patch(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $this->penggunaPemilik->unreadNotifications()->count());
    }

    public function test_permintaan_antar_entitas_respond_dan_dispatch_mengirim_notifikasi(): void
    {
        $idKomoditas = DB::table('master_barang')->where('id_barang', $this->idBarang)->value('id_komoditas');
        $idWilayahPemilik = DB::table('entitas')->where('id_entitas', $this->idEntitasPemilik)->value('id_wilayah');
        $idWilayahPenerima = DB::table('entitas')->where('id_entitas', $this->idEntitasPenerima)->value('id_wilayah');
        $kodeSatuan = DB::table('satuan')
            ->join('master_barang', 'master_barang.id_satuan_dasar', '=', 'satuan.id')
            ->where('master_barang.id_barang', $this->idBarang)
            ->value('satuan.kode_satuan');

        DB::table('stok')->insert([
            'id_gudang' => $this->idGudangPemilik,
            'id_barang' => $this->idBarang,
            'qty_on_hand' => 50,
            'qty_reserved' => 0,
            'hpp_rata2' => 5000,
            'nilai_persediaan' => 250000,
            'updated_at' => now(),
        ]);
        DB::table('barang_per_koperasi')->insert([
            [
                'id_entitas' => $this->idEntitasPemilik,
                'id_barang' => $this->idBarang,
                'is_dijual' => true,
                'harga_jual_standar' => 8000,
            ],
            [
                'id_entitas' => $this->idEntitasPenerima,
                'id_barang' => $this->idBarang,
                'is_dijual' => false,
                'harga_jual_standar' => 0,
            ],
        ]);
        DB::table('master_pihak')->insert([
            [
                'id_entitas' => $this->idEntitasPemilik,
                'jenis_pihak' => 'entitas_lain',
                'id_entitas_mitra' => $this->idEntitasPenerima,
                'nama' => 'Mitra Penerima',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_entitas' => $this->idEntitasPenerima,
                'jenis_pihak' => 'entitas_lain',
                'id_entitas_mitra' => $this->idEntitasPemilik,
                'nama' => 'Mitra Pemilik',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        foreach ([$idWilayahPemilik, $idWilayahPenerima] as $wilayahId) {
            DB::table('kebutuhan_komoditas')->insert([
                'id_wilayah' => $wilayahId,
                'id_komoditas' => $idKomoditas,
                'tahun' => now()->year,
                'bulan' => now()->month,
                'kelompok_umur' => 'dewasa',
                'jumlah_penduduk' => 1,
                'per_kapita_harian' => 0,
                'faktor_musiman' => 1,
                'kebutuhan_bulanan' => 20,
                'satuan' => $kodeSatuan,
                'created_at' => now(),
            ]);
        }

        $idHasilPemilik = DB::table('hasil_kalkulasi')->insertGetId([
            'id_wilayah' => $idWilayahPemilik,
            'id_komoditas' => $idKomoditas,
            'tahun' => now()->year,
            'bulan' => now()->month,
            'versi' => 1,
            'total_kebutuhan' => 10,
            'total_ketersediaan' => 50,
            'selisih' => 40,
            'status_surplus_defisit' => 'surplus',
            'persentase_kecukupan' => 100,
            'status' => 'disetujui',
            'created_at' => now(),
        ]);
        $idHasilPenerima = DB::table('hasil_kalkulasi')->insertGetId([
            'id_wilayah' => $idWilayahPenerima,
            'id_komoditas' => $idKomoditas,
            'tahun' => now()->year,
            'bulan' => now()->month,
            'versi' => 1,
            'total_kebutuhan' => 40,
            'total_ketersediaan' => 10,
            'selisih' => -30,
            'status_surplus_defisit' => 'defisit',
            'persentase_kecukupan' => 25,
            'status' => 'disetujui',
            'created_at' => now(),
        ]);

        $manajer = $this->buatPengguna(
            $this->idEntitasPemilik,
            'manajer-notif-'.bin2hex(random_bytes(3)).'@example.test',
            'manajer',
        );
        $this->actingAs($manajer)
            ->post(route('perencanaan.permintaan-antar-entitas.store'), [
                'id_hasil_pengaju' => $idHasilPemilik,
                'id_hasil_penerima' => $idHasilPenerima,
            ])
            ->assertRedirect();

        $permintaan = PermintaanAntarEntitas::query()
            ->where('id_entitas_pengaju', $this->idEntitasPemilik)
            ->latest('id_permintaan_gudang')
            ->firstOrFail();

        $this->assertSame('gudang_permintaan_masuk', $this->penggunaPenerima->notifications()->first()?->data['type']);
        $this->assertSame('gudang_permintaan_masuk', $this->penggunaPemilik->notifications()->first()?->data['type']);
        $this->assertNull($permintaan->id_persetujuan_pengaju);
        $this->assertNull($permintaan->tgl_persetujuan_pengaju);

        $this->actingAs($this->penggunaPenerima)
            ->patch(route('gudang.permintaan-antar-entitas.respond', $permintaan->id_permintaan_gudang), [
                'status' => 'disetujui',
            ])
            ->assertRedirect();

        $this->assertSame('terkirim', $permintaan->fresh()->status);
        $this->actingAs($this->penggunaPemilik)
            ->patch(route('gudang.permintaan-antar-entitas.respond', $permintaan->id_permintaan_gudang), [
                'status' => 'disetujui',
            ])
            ->assertRedirect();

        $this->assertSame('disetujui', $permintaan->fresh()->status);
        $this->assertTrue(
            $this->penggunaPenerima->notifications()->get()->pluck('data.type')->contains('gudang_permintaan_disetujui')
        );

        $kasirPenjual = $this->buatPengguna($this->idEntitasPemilik, 'kasir-notif-'.bin2hex(random_bytes(3)).'@example.test', 'kasir');
        $pembeliUser = $this->buatPengguna($this->idEntitasPenerima, 'pembelian-notif-'.bin2hex(random_bytes(3)).'@example.test', 'pembelian');

        $this->actingAs($this->penggunaPemilik)
            ->patch(route('gudang.permintaan-antar-entitas.dispatch', $permintaan->id_permintaan_gudang))
            ->assertRedirect();

        $this->assertSame('gudang_rekomendasi_dilempar', $kasirPenjual->notifications()->first()?->data['type']);
        $this->assertSame('gudang_rekomendasi_dilempar', $pembeliUser->notifications()->first()?->data['type']);
    }

    private function buatEntitas(string $kode, string $nama): int
    {
        $idWilayah = DB::table('wilayah')->insertGetId([
            'tingkat' => 'desa',
            'nama' => $nama,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('entitas')->insertGetId([
            'kode_entitas' => $kode,
            'nama_entitas' => $nama,
            'jenis_entitas' => 'Koperasi Desa',
            'id_wilayah' => $idWilayah,
            'tahun_buku_awal' => now()->year,
            'is_active' => true,
            'status' => 'APPROVED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatBarang(string $suffix): int
    {
        $idSatuan = DB::table('satuan')->insertGetId([
            'kode_satuan' => 'KG-'.$suffix,
            'is_active' => true,
        ]);
        $idKomoditas = DB::table('komoditas')->insertGetId([
            'kategori' => 'pangan',
            'nama' => 'Komoditas '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $kodeAkun = 'N'.$suffix;
        if (Schema::hasTable('master_coa')) {
            DB::table('master_coa')->insert([
                'kode_anak' => $kodeAkun,
                'nama_rekening' => 'Akun '.$suffix,
                'posisi_normal' => 'D',
                'is_transaction' => 'T',
                'kelompok' => 'Aktiva',
                'is_kontra' => false,
                'level' => 3,
                'urutan_laporan' => 1,
                'is_active' => true,
            ]);
        }
        $idUnitUsaha = DB::table('master_unit_usaha')->insertGetId([
            'kode_unit_usaha' => 'UN'.$suffix,
            'nama_unit_usaha' => 'Unit '.$suffix,
            'kode_akun_persediaan' => $kodeAkun,
            'kode_akun_pendapatan_anggota' => $kodeAkun,
            'kode_akun_pendapatan_non_anggota' => $kodeAkun,
            'kode_akun_hpp' => $kodeAkun,
        ]);

        return DB::table('master_barang')->insertGetId([
            'kode_barang' => 'BN'.$suffix,
            'id_komoditas' => $idKomoditas,
            'id_unit_usaha' => $idUnitUsaha,
            'nama_barang' => 'Barang Notif '.$suffix,
            'id_satuan_dasar' => $idSatuan,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatPengguna(int $idEntitas, string $email, string $kodePeran): Pengguna
    {
        $pengguna = Pengguna::query()->create([
            'id_entitas' => $idEntitas,
            'nama' => 'Petugas '.$email,
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
        ]);
        $idPeran = DB::table('peran')->where('kode', $kodePeran)->value('id_peran')
            ?? DB::table('peran')->insertGetId(['kode' => $kodePeran, 'nama' => ucfirst($kodePeran)]);
        DB::table('pengguna_peran')->insertOrIgnore([
            'id_pengguna' => $pengguna->id,
            'id_peran' => $idPeran,
        ]);

        return $pengguna;
    }
}
