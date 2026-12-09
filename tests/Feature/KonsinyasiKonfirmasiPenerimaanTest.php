<?php

namespace Tests\Feature;

use App\Models\Konsinyasi\PengirimanKonsinyasi;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KonsinyasiKonfirmasiPenerimaanTest extends TestCase
{
    use DatabaseTransactions;

    private Pengguna $penggunaPenerima;
    private Pengguna $penggunaLain;
    private int $idEntitasPemilik;
    private int $idEntitasPenerima;
    private int $idKiriman;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $this->idEntitasPemilik = $this->buatEntitas('A'.$suffix, 'Pemilik '.$suffix);
        $this->idEntitasPenerima = $this->buatEntitas('B'.$suffix, 'Penerima '.$suffix);
        $idEntitasLain = $this->buatEntitas('C'.$suffix, 'Lain '.$suffix);

        $this->penggunaPenerima = $this->buatPengguna($this->idEntitasPenerima, 'penerima-'.$suffix.'@example.test');
        $this->penggunaLain = $this->buatPengguna($idEntitasLain, 'lain-'.$suffix.'@example.test');

        $idGudangPemilik = $this->buatGudang($this->idEntitasPemilik, 'A'.$suffix);
        $idGudangPenerima = $this->buatGudang($this->idEntitasPenerima, 'B'.$suffix);

        $this->idKiriman = (int) PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-'.$suffix,
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => $idGudangPemilik,
            'id_gudang_tujuan' => $idGudangPenerima,
            'tgl_kirim' => now()->subDay()->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'total_nilai_titip' => 100,
            'total_hpp_pemilik' => 80,
            'status' => 'dikirim',
            'status_posting' => 'T',
        ])->id_kiriman;
    }

    public function test_entitas_penerima_mengonfirmasi_barang_dan_tanggal_terima(): void
    {
        $this->actingAs($this->penggunaPenerima)
            ->patch(route('konsinyasi.pengiriman.terima', $this->idKiriman), [
                'catatan_penerimaan' => 'Barang diterima lengkap.',
            ])
            ->assertRedirect(route('konsinyasi.pengiriman.show', $this->idKiriman))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pengiriman_konsinyasi', [
            'id_kiriman' => $this->idKiriman,
            'status' => 'diterima',
            'tgl_terima' => now()->toDateString(),
            'catatan_penerimaan' => 'Barang diterima lengkap.',
        ]);
    }

    public function test_entitas_yang_tidak_terlibat_tidak_dapat_mengonfirmasi(): void
    {
        $this->actingAs($this->penggunaLain)
            ->patch(route('konsinyasi.pengiriman.terima', $this->idKiriman))
            ->assertForbidden();

        $this->assertDatabaseHas('pengiriman_konsinyasi', [
            'id_kiriman' => $this->idKiriman,
            'status' => 'dikirim',
            'tgl_terima' => null,
        ]);
    }

    public function test_filter_perhatian_hanya_menampilkan_kiriman_dengan_sisa_stok(): void
    {
        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.pengiriman.index', ['perhatian' => 'perlu']))
            ->assertOk()
            ->assertDontSee('KON-');
    }

    public function test_pengguna_tanpa_peran_gudang_atau_manajer_ditolak_di_rute_konsinyasi(): void
    {
        $penggunaKasir = Pengguna::query()->create([
            'id_entitas' => $this->idEntitasPenerima,
            'nama' => 'Kasir Non Konsinyasi',
            'email' => 'kasir-konsinyasi-'.bin2hex(random_bytes(3)).'@example.test',
            'password' => 'password',
            'is_active' => true,
        ]);
        $idPeranKasir = DB::table('peran')->where('kode', 'kasir')->value('id_peran')
            ?? DB::table('peran')->insertGetId(['kode' => 'kasir', 'nama' => 'Kasir']);
        DB::table('pengguna_peran')->insertOrIgnore([
            'id_pengguna' => $penggunaKasir->id,
            'id_peran' => $idPeranKasir,
        ]);

        $this->actingAs($penggunaKasir)
            ->get(route('konsinyasi.pengiriman.index'))
            ->assertForbidden();
    }

    public function test_entitas_lain_tidak_dapat_mengubah_draft_pengiriman_konsinyasi(): void
    {
        $draft = PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-DRAFT-'.strtoupper(bin2hex(random_bytes(3))),
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => DB::table('gudang')->where('id_entitas', $this->idEntitasPemilik)->value('id_gudang'),
            'id_gudang_tujuan' => DB::table('gudang')->where('id_entitas', $this->idEntitasPenerima)->value('id_gudang'),
            'tgl_kirim' => now()->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'status' => 'draft',
            'status_posting' => 'F',
        ]);

        $this->actingAs($this->penggunaLain)
            ->get(route('konsinyasi.pengiriman.edit', $draft->id_kiriman))
            ->assertNotFound();

        $this->actingAs($this->penggunaPenerima)
            ->get(route('konsinyasi.pengiriman.edit', $draft->id_kiriman))
            ->assertForbidden();
    }

    public function test_kirim_konsinyasi_memperhitungkan_stok_yang_sudah_direservasi(): void
    {
        $suffix = strtoupper(bin2hex(random_bytes(3)));
        $idSatuan = DB::table('satuan')->insertGetId(['kode_satuan' => 'KG-K'.$suffix, 'is_active' => true]);
        $idKomoditas = DB::table('komoditas')->insertGetId([
            'kategori' => 'pangan',
            'nama' => 'Komoditas K'.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $kodeAkun = 'K'.$suffix;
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
            'kode_unit_usaha' => 'UK'.$suffix,
            'nama_unit_usaha' => 'Unit '.$suffix,
            'kode_akun_persediaan' => $kodeAkun,
            'kode_akun_pendapatan_anggota' => $kodeAkun,
            'kode_akun_pendapatan_non_anggota' => $kodeAkun,
            'kode_akun_hpp' => $kodeAkun,
        ]);
        $idBarang = DB::table('master_barang')->insertGetId([
            'kode_barang' => 'BK'.$suffix,
            'id_komoditas' => $idKomoditas,
            'id_unit_usaha' => $idUnitUsaha,
            'nama_barang' => 'Barang K'.$suffix,
            'id_satuan_dasar' => $idSatuan,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $idGudangPemilik = (int) DB::table('gudang')->where('id_entitas', $this->idEntitasPemilik)->value('id_gudang');
        $idGudangPenerima = (int) DB::table('gudang')->where('id_entitas', $this->idEntitasPenerima)->value('id_gudang');
        DB::table('stok')->insert([
            'id_gudang' => $idGudangPemilik,
            'id_barang' => $idBarang,
            'qty_on_hand' => 20,
            'qty_reserved' => 15,
            'hpp_rata2' => 10,
            'nilai_persediaan' => 200,
            'updated_at' => now(),
        ]);

        $draft = PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-RSV-'.$suffix,
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => $idGudangPemilik,
            'id_gudang_tujuan' => $idGudangPenerima,
            'tgl_kirim' => now()->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'status' => 'draft',
            'status_posting' => 'F',
        ]);
        DB::table('pengiriman_konsinyasi_detail')->insert([
            'id_kiriman' => $draft->id_kiriman,
            'id_barang' => $idBarang,
            'qty_dasar' => 10,
            'harga_titip_satuan' => 12,
            'harga_jual_saran' => 15,
            'hpp_pemilik' => 0,
            'total_nilai_titip' => 0,
            'total_hpp' => 0,
        ]);

        $hasil = app(\App\Services\KonsinyasiService::class)->kirim((int) $draft->id_kiriman);

        $this->assertFalse($hasil);
        $this->assertDatabaseHas('pengiriman_konsinyasi', [
            'id_kiriman' => $draft->id_kiriman,
            'status' => 'menunggu_stok',
            'status_posting' => 'F',
        ]);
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

    private function buatGudang(int $idEntitas, string $kode): int
    {
        return DB::table('gudang')->insertGetId([
            'id_entitas' => $idEntitas,
            'kode_gudang' => 'G'.$kode,
            'nama_gudang' => 'Gudang '.$kode,
            'is_active' => true,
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
