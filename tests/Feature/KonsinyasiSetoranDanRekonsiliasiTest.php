<?php

namespace Tests\Feature;

use App\Models\Konsinyasi\PengirimanKonsinyasi;
use App\Models\Konsinyasi\SetoranKonsinyasi;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KonsinyasiSetoranDanRekonsiliasiTest extends TestCase
{
    use DatabaseTransactions;

    private Pengguna $penggunaPemilik;
    private Pengguna $penggunaPenerima;
    private Pengguna $penggunaLain;
    private int $idEntitasPemilik;
    private int $idEntitasPenerima;
    private int $idEntitasLain;
    private int $idKasPemilik;
    private int $idKasPenerima;
    private int $idKasLain;
    private int $idGudangPemilik;
    private int $idGudangPenerima;
    private int $idBarang;
    private int $idKiriman;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $this->idEntitasPemilik = $this->buatEntitas('A'.$suffix, 'Desa Pemilik '.$suffix);
        $this->idEntitasPenerima = $this->buatEntitas('B'.$suffix, 'Desa Penerima '.$suffix);
        $this->idEntitasLain = $this->buatEntitas('C'.$suffix, 'Desa Lain '.$suffix);

        $this->penggunaPemilik = $this->buatPengguna($this->idEntitasPemilik, 'pemilik-'.$suffix.'@example.test');
        $this->penggunaPenerima = $this->buatPengguna($this->idEntitasPenerima, 'penerima-'.$suffix.'@example.test');
        $this->penggunaLain = $this->buatPengguna($this->idEntitasLain, 'lain-'.$suffix.'@example.test');

        $kodeAkun = 'K'.$suffix;
        if (Schema::hasTable('master_coa')) {
            DB::table('master_coa')->insert([
                'kode_anak' => $kodeAkun,
                'nama_rekening' => 'Kas/Persediaan '.$suffix,
                'posisi_normal' => 'D',
                'is_transaction' => 'T',
                'kelompok' => 'Aktiva',
                'is_kontra' => false,
                'level' => 3,
                'urutan_laporan' => 1,
                'is_active' => true,
            ]);
        }

        $this->idKasPemilik = $this->buatKasBank($this->idEntitasPemilik, 'Kas Pemilik '.$suffix, $kodeAkun);
        $this->idKasPenerima = $this->buatKasBank($this->idEntitasPenerima, 'Kas Penerima '.$suffix, $kodeAkun);
        $this->idKasLain = $this->buatKasBank($this->idEntitasLain, 'Kas Lain '.$suffix, $kodeAkun);

        $this->idGudangPemilik = $this->buatGudang($this->idEntitasPemilik, 'A'.$suffix);
        $this->idGudangPenerima = $this->buatGudang($this->idEntitasPenerima, 'B'.$suffix);
        $this->idBarang = $this->buatBarang($suffix, $kodeAkun);

        $this->idKiriman = (int) PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-'.$suffix,
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => $this->idGudangPemilik,
            'id_gudang_tujuan' => $this->idGudangPenerima,
            'tgl_kirim' => now()->subDays(2)->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'total_nilai_titip' => 120000,
            'total_hpp_pemilik' => 80000,
            'status' => 'diterima',
            'status_posting' => 'T',
        ])->id_kiriman;
    }

    public function test_penyetor_dapat_membuka_form_create_dan_menyimpan_setoran_konsinyasi_sebagai_draft(): void
    {
        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.setoran.create'))
            ->assertOk()
            ->assertSee('Catat Setoran Hasil Konsinyasi')
            ->assertDontSee('Form Belum Diimplementasikan');

        $kode = 'SET-TEST-'.strtoupper(bin2hex(random_bytes(3)));

        $response = $this->actingAs($this->penggunaPenerima)
            ->post(route('konsinyasi.setoran.store'), [
                'kode_setoran' => $kode,
                'id_entitas_penerima_dana' => $this->idEntitasPemilik,
                'tanggal' => now()->toDateString(),
                'total_nilai' => '36000.00',
                'id_kas_bank_penyetor' => $this->idKasPenerima,
                'id_kas_bank_penerima' => $this->idKasPemilik,
                'catatan' => 'Setoran penjualan beras tahap 1',
            ]);

        $setoran = SetoranKonsinyasi::query()->where('kode_setoran', $kode)->firstOrFail();

        $response->assertRedirect(route('konsinyasi.setoran.show', $setoran->id_setoran))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('setoran_konsinyasi', [
            'id_setoran' => $setoran->id_setoran,
            'id_entitas_penyetor' => $this->idEntitasPenerima,
            'id_entitas_penerima_dana' => $this->idEntitasPemilik,
            'total_nilai' => 36000.00,
            'status_posting' => 'F',
            'id_jurnal_penyetor' => null,
            'id_jurnal_penerima' => null,
        ]);

        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.setoran.show', $setoran->id_setoran))
            ->assertOk()
            ->assertSee($kode)
            ->assertSee('Belum diposting')
            ->assertDontSee('Form Belum Diimplementasikan');
    }

    public function test_validasi_kepemilikan_kas_bank_dan_entitas_pada_setoran_konsinyasi(): void
    {
        $this->actingAs($this->penggunaPenerima)
            ->from(route('konsinyasi.setoran.create'))
            ->post(route('konsinyasi.setoran.store'), [
                'kode_setoran' => 'SET-ERR-1',
                'id_entitas_penerima_dana' => $this->idEntitasPenerima,
                'tanggal' => now()->toDateString(),
                'total_nilai' => '10000',
                'id_kas_bank_penyetor' => $this->idKasPenerima,
                'id_kas_bank_penerima' => $this->idKasPemilik,
            ])
            ->assertSessionHasErrors('id_entitas_penerima_dana');

        $this->actingAs($this->penggunaPenerima)
            ->from(route('konsinyasi.setoran.create'))
            ->post(route('konsinyasi.setoran.store'), [
                'kode_setoran' => 'SET-ERR-2',
                'id_entitas_penerima_dana' => $this->idEntitasPemilik,
                'tanggal' => now()->toDateString(),
                'total_nilai' => '10000',
                'id_kas_bank_penyetor' => $this->idKasLain,
                'id_kas_bank_penerima' => $this->idKasPemilik,
            ])
            ->assertSessionHasErrors('id_kas_bank_penyetor');

        $this->actingAs($this->penggunaPenerima)
            ->from(route('konsinyasi.setoran.create'))
            ->post(route('konsinyasi.setoran.store'), [
                'kode_setoran' => 'SET-ERR-3',
                'id_entitas_penerima_dana' => $this->idEntitasPemilik,
                'tanggal' => now()->toDateString(),
                'total_nilai' => '10000',
                'id_kas_bank_penyetor' => $this->idKasPenerima,
                'id_kas_bank_penerima' => $this->idKasLain,
            ])
            ->assertSessionHasErrors('id_kas_bank_penerima');
    }

    public function test_penerima_dana_dapat_melihat_tetapi_tidak_dapat_mengubah_atau_menghapus_setoran(): void
    {
        $setoran = SetoranKonsinyasi::query()->create([
            'kode_setoran' => 'SET-VIEW-'.strtoupper(bin2hex(random_bytes(3))),
            'id_entitas_penyetor' => $this->idEntitasPenerima,
            'id_entitas_penerima_dana' => $this->idEntitasPemilik,
            'tanggal' => now()->toDateString(),
            'total_nilai' => 25000,
            'id_kas_bank_penyetor' => $this->idKasPenerima,
            'id_kas_bank_penerima' => $this->idKasPemilik,
            'status_posting' => 'F',
            'created_at' => now(),
        ]);

        $this->actingAs($this->penggunaPemilik)
            ->get(route('konsinyasi.setoran.index'))
            ->assertOk()
            ->assertSee($setoran->kode_setoran);

        $this->actingAs($this->penggunaPemilik)
            ->get(route('konsinyasi.setoran.show', $setoran->id_setoran))
            ->assertOk()
            ->assertSee($setoran->kode_setoran);

        $this->actingAs($this->penggunaPemilik)
            ->get(route('konsinyasi.setoran.edit', $setoran->id_setoran))
            ->assertForbidden();

        $this->actingAs($this->penggunaPemilik)
            ->delete(route('konsinyasi.setoran.destroy', $setoran->id_setoran))
            ->assertForbidden();

        $this->actingAs($this->penggunaLain)
            ->get(route('konsinyasi.setoran.show', $setoran->id_setoran))
            ->assertNotFound();
    }

    public function test_penyetor_dapat_mengubah_dan_menghapus_draft_tetapi_tidak_yang_sudah_diposting(): void
    {
        $draft = SetoranKonsinyasi::query()->create([
            'kode_setoran' => 'SET-DRF-'.strtoupper(bin2hex(random_bytes(3))),
            'id_entitas_penyetor' => $this->idEntitasPenerima,
            'id_entitas_penerima_dana' => $this->idEntitasPemilik,
            'tanggal' => now()->toDateString(),
            'total_nilai' => 15000,
            'id_kas_bank_penyetor' => $this->idKasPenerima,
            'id_kas_bank_penerima' => $this->idKasPemilik,
            'status_posting' => 'F',
            'created_at' => now(),
        ]);

        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.setoran.edit', $draft->id_setoran))
            ->assertOk()
            ->assertSee('Ubah Draft Setoran Konsinyasi');

        $this->actingAs($this->penggunaPenerima)
            ->put(route('konsinyasi.setoran.update', $draft->id_setoran), [
                'kode_setoran' => $draft->kode_setoran,
                'id_entitas_penerima_dana' => $this->idEntitasPemilik,
                'tanggal' => now()->toDateString(),
                'total_nilai' => '20000.00',
                'id_kas_bank_penyetor' => $this->idKasPenerima,
                'id_kas_bank_penerima' => $this->idKasPemilik,
                'catatan' => 'Revisi nominal',
            ])
            ->assertRedirect(route('konsinyasi.setoran.show', $draft->id_setoran));

        $this->assertDatabaseHas('setoran_konsinyasi', [
            'id_setoran' => $draft->id_setoran,
            'total_nilai' => 20000.00,
            'catatan' => 'Revisi nominal',
        ]);

        $this->actingAs($this->penggunaPenerima)
            ->delete(route('konsinyasi.setoran.destroy', $draft->id_setoran))
            ->assertRedirect(route('konsinyasi.setoran.index'));

        $this->assertDatabaseMissing('setoran_konsinyasi', [
            'id_setoran' => $draft->id_setoran,
        ]);

        $posted = SetoranKonsinyasi::query()->create([
            'kode_setoran' => 'SET-PST-'.strtoupper(bin2hex(random_bytes(3))),
            'id_entitas_penyetor' => $this->idEntitasPenerima,
            'id_entitas_penerima_dana' => $this->idEntitasPemilik,
            'tanggal' => now()->toDateString(),
            'total_nilai' => 50000,
            'id_kas_bank_penyetor' => $this->idKasPenerima,
            'id_kas_bank_penerima' => $this->idKasPemilik,
            'status_posting' => 'T',
            'created_at' => now(),
        ]);

        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.setoran.edit', $posted->id_setoran))
            ->assertForbidden();

        $this->actingAs($this->penggunaPenerima)
            ->delete(route('konsinyasi.setoran.destroy', $posted->id_setoran))
            ->assertForbidden();
    }

    public function test_rekonsiliasi_menampilkan_kecocokan_stok_kartu_setoran_dan_isolasi_entitas(): void
    {
        $idStokCocok = DB::table('stok_konsinyasi')->insertGetId([
            'id_kiriman' => $this->idKiriman,
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_penerima' => $this->idGudangPenerima,
            'id_barang' => $this->idBarang,
            'qty_titip' => 10,
            'qty_terjual' => 3,
            'qty_retur' => 0,
            'qty_susut' => 0,
            'qty_sisa' => 7,
            'harga_titip_satuan' => 12000,
            'harga_jual_satuan' => 13000,
            'hpp_pemilik' => 8000,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('kartu_konsinyasi')->insert([
            [
                'id_stok_konsinyasi' => $idStokCocok,
                'tanggal' => now()->subDays(2)->toDateString(),
                'jenis_mutasi' => 'TITIP',
                'ref_tipe' => 'KIRIM_KONSINYASI',
                'ref_id' => $this->idKiriman,
                'qty' => 10,
                'harga_titip_satuan' => 12000,
                'harga_jual_satuan' => 13000,
                'saldo_qty' => 10,
                'created_at' => now(),
            ],
            [
                'id_stok_konsinyasi' => $idStokCocok,
                'tanggal' => now()->subDay()->toDateString(),
                'jenis_mutasi' => 'JUAL',
                'ref_tipe' => 'POS_PENJUALAN',
                'ref_id' => 1,
                'qty' => 3,
                'harga_titip_satuan' => 12000,
                'harga_jual_satuan' => 13000,
                'saldo_qty' => 7,
                'created_at' => now(),
            ],
        ]);

        SetoranKonsinyasi::query()->create([
            'kode_setoran' => 'SET-REKON-'.strtoupper(bin2hex(random_bytes(3))),
            'id_entitas_penyetor' => $this->idEntitasPenerima,
            'id_entitas_penerima_dana' => $this->idEntitasPemilik,
            'tanggal' => now()->toDateString(),
            'total_nilai' => 16000,
            'id_kas_bank_penyetor' => $this->idKasPenerima,
            'id_kas_bank_penerima' => $this->idKasPemilik,
            'status_posting' => 'F',
            'created_at' => now(),
        ]);

        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.rekonsiliasi.index'))
            ->assertOk()
            ->assertSee('1 / 1 cocok')
            ->assertSee('36.000,00')
            ->assertSee('16.000,00')
            ->assertSee('20.000,00')
            ->assertSee('Catat Setoran');

        $this->actingAs($this->penggunaLain)
            ->get(route('konsinyasi.rekonsiliasi.index'))
            ->assertOk()
            ->assertSee('0 / 0 cocok')
            ->assertDontSee('36.000,00');
    }

    public function test_rekonsiliasi_mendeteksi_selisih_rumus_dan_filter_hanya_selisih(): void
    {
        $idStokCocok = DB::table('stok_konsinyasi')->insertGetId([
            'id_kiriman' => $this->idKiriman,
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_penerima' => $this->idGudangPenerima,
            'id_barang' => $this->idBarang,
            'qty_titip' => 5,
            'qty_terjual' => 0,
            'qty_retur' => 0,
            'qty_susut' => 0,
            'qty_sisa' => 5,
            'harga_titip_satuan' => 10000,
            'harga_jual_satuan' => 12000,
            'hpp_pemilik' => 7000,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('kartu_konsinyasi')->insert([
            'id_stok_konsinyasi' => $idStokCocok,
            'tanggal' => now()->toDateString(),
            'jenis_mutasi' => 'TITIP',
            'ref_tipe' => 'KIRIM_KONSINYASI',
            'ref_id' => $this->idKiriman,
            'qty' => 5,
            'harga_titip_satuan' => 10000,
            'harga_jual_satuan' => 12000,
            'saldo_qty' => 5,
            'created_at' => now(),
        ]);

        DB::table('stok_konsinyasi')->insert([
            'id_kiriman' => $this->idKiriman,
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_penerima' => $this->idGudangPenerima,
            'id_barang' => $this->idBarang,
            'qty_titip' => 8,
            'qty_terjual' => 1,
            'qty_retur' => 0,
            'qty_susut' => 0,
            'qty_sisa' => 4,
            'harga_titip_satuan' => 10000,
            'harga_jual_satuan' => 12000,
            'hpp_pemilik' => 7000,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.rekonsiliasi.index', ['hanya_selisih' => '1']))
            ->assertOk()
            ->assertSee('1 / 2 cocok')
            ->assertSee('1 baris berselisih')
            ->assertSee('Selisih rumus qty_titip - (terjual+retur+susut+sisa)')
            ->assertSee('Belum ada mutasi pada kartu_konsinyasi');
    }

    public function test_super_admin_dapat_mengakses_setoran_dan_rekonsiliasi_tanpa_403_atau_500(): void
    {
        $superAdmin = Pengguna::query()->whereNull('id_entitas')->first()
            ?? Pengguna::query()->create([
                'id_entitas' => null,
                'nama' => 'Super Admin Uji',
                'email' => 'superadmin-uji-'.bin2hex(random_bytes(3)).'@example.test',
                'password' => 'password',
                'is_active' => true,
            ]);

        $this->actingAs($superAdmin)
            ->withSession(['entitas_aktif_pilihan' => $this->idEntitasPenerima])
            ->get(route('konsinyasi.setoran.index'))
            ->assertOk();

        $this->actingAs($superAdmin)
            ->withSession(['entitas_aktif_pilihan' => $this->idEntitasPenerima])
            ->get(route('konsinyasi.setoran.create'))
            ->assertOk();

        $this->actingAs($superAdmin)
            ->withSession(['entitas_aktif_pilihan' => $this->idEntitasPenerima])
            ->get(route('konsinyasi.rekonsiliasi.index'))
            ->assertOk();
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

    private function buatKasBank(int $idEntitas, string $nama, string $kodeAkun): int
    {
        return DB::table('master_kas_bank')->insertGetId([
            'id_entitas' => $idEntitas,
            'jenis' => 'kas',
            'nama' => $nama,
            'no_rekening' => null,
            'kode_akun' => $kodeAkun,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    private function buatGudang(int $idEntitas, string $kode): int
    {
        return DB::table('gudang')->insertGetId([
            'id_entitas' => $idEntitas,
            'kode_gudang' => 'G'.$kode,
            'nama_gudang' => 'Gudang '.$kode,
            'is_active' => true,
        ]);
    }

    private function buatBarang(string $suffix, string $kodeAkun): int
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
        $idUnitUsaha = DB::table('master_unit_usaha')->insertGetId([
            'kode_unit_usaha' => 'U'.$suffix,
            'nama_unit_usaha' => 'Unit '.$suffix,
            'kode_akun_persediaan' => $kodeAkun,
            'kode_akun_pendapatan_anggota' => $kodeAkun,
            'kode_akun_pendapatan_non_anggota' => $kodeAkun,
            'kode_akun_hpp' => $kodeAkun,
        ]);

        return DB::table('master_barang')->insertGetId([
            'kode_barang' => 'B'.$suffix,
            'id_komoditas' => $idKomoditas,
            'id_unit_usaha' => $idUnitUsaha,
            'nama_barang' => 'Barang '.$suffix,
            'id_satuan_dasar' => $idSatuan,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatPengguna(int $idEntitas, string $email): Pengguna
    {
        $pengguna = Pengguna::query()->create([
            'id_entitas' => $idEntitas,
            'nama' => 'Petugas '.$email,
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
        ]);
        $idPeran = DB::table('peran')->where('kode', 'admin_gudang')->value('id_peran')
            ?? DB::table('peran')->insertGetId(['kode' => 'admin_gudang', 'nama' => 'Admin Gudang']);
        DB::table('pengguna_peran')->insertOrIgnore([
            'id_pengguna' => $pengguna->id,
            'id_peran' => $idPeran,
        ]);

        return $pengguna;
    }
}
