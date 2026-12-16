<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Perencanaan\PermintaanPengadaan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GudangPermintaanAntarEntitasTest extends TestCase
{
    use DatabaseTransactions;

    private Pengguna $pengaju;
    private Pengguna $penerima;
    private int $idPermintaan;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = bin2hex(random_bytes(5));
        $idWilayahPengaju = DB::table('wilayah')->insertGetId([
            'tingkat' => 'desa',
            'nama' => 'Dummy Pengaju '.$suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $idWilayahPenerima = DB::table('wilayah')->insertGetId([
            'tingkat' => 'desa',
            'nama' => 'Dummy Penerima '.$suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idEntitasPengaju = DB::table('entitas')->insertGetId([
            'kode_entitas' => 'DMP-'.$suffix,
            'nama_entitas' => 'Entitas Dummy Pengaju',
            'jenis_entitas' => 'Koperasi Desa',
            'id_wilayah' => $idWilayahPengaju,
            'tahun_buku_awal' => now()->year,
            'is_active' => true,
            'status' => 'APPROVED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $idEntitasPenerima = DB::table('entitas')->insertGetId([
            'kode_entitas' => 'DMR-'.$suffix,
            'nama_entitas' => 'Entitas Dummy Penerima',
            'jenis_entitas' => 'Koperasi Desa',
            'id_wilayah' => $idWilayahPenerima,
            'tahun_buku_awal' => now()->year,
            'is_active' => true,
            'status' => 'APPROVED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->pengaju = Pengguna::query()->create([
            'id_entitas' => $idEntitasPengaju,
            'nama' => 'Pengguna Dummy Pengaju',
            'email' => 'pengaju-'.$suffix.'@example.test',
            'password' => 'password',
            'is_active' => true,
        ]);
        $this->penerima = Pengguna::query()->create([
            'id_entitas' => $idEntitasPenerima,
            'nama' => 'Pengguna Dummy Penerima',
            'email' => 'penerima-'.$suffix.'@example.test',
            'password' => 'password',
            'is_active' => true,
        ]);
        $peranGudang = Peran::query()->firstOrCreate(
            ['kode' => 'admin_gudang'],
            ['nama' => 'Admin Gudang'],
        );
        $this->pengaju->peran()->attach($peranGudang->id_peran);
        $this->penerima->peran()->attach($peranGudang->id_peran);

        $this->idPermintaan = DB::table('permintaan_antar_entitas_gudang')->insertGetId([
            'id_entitas_pengaju' => $idEntitasPengaju,
            'id_entitas_penerima' => $idEntitasPenerima,
            'id_hasil_pengaju' => 900000001,
            'id_hasil_penerima' => 900000002,
            'jenis_permintaan' => 'tawaran_jual',
            'nama_komoditas' => 'Beras Dummy',
            'tahun' => now()->year,
            'bulan' => now()->month,
            'qty_rekomendasi' => 10,
            'satuan' => 'KG',
            'status' => 'terkirim',
            'created_by' => $this->pengaju->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_persetujuan_satu_gudang_membiarkan_permintaan_menunggu_dan_tidak_mengubah_stok(): void
    {
        $jumlahBarisStokSebelum = DB::table('stok')->count();

        $response = $this->actingAs($this->penerima)
            ->from('/gudang/pencocokan-surplus-defisit')
            ->patch(route('gudang.permintaan-antar-entitas.respond', $this->idPermintaan), [
                'status' => 'disetujui',
            ]);

        $response->assertRedirect('/gudang/pencocokan-surplus-defisit');
        $this->assertDatabaseHas('permintaan_antar_entitas_gudang', [
            'id_permintaan_gudang' => $this->idPermintaan,
            'status' => 'terkirim',
            'id_persetujuan_pengaju' => null,
            'id_persetujuan_penerima' => $this->penerima->id,
        ]);
        $this->assertSame($jumlahBarisStokSebelum, DB::table('stok')->count());
    }

    public function test_kedua_gudang_harus_menyetujui_sebelum_status_disetujui(): void
    {
        $response = $this->actingAs($this->pengaju)
            ->patch(route('gudang.permintaan-antar-entitas.respond', $this->idPermintaan), [
                'status' => 'disetujui',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('permintaan_antar_entitas_gudang', [
            'id_permintaan_gudang' => $this->idPermintaan,
            'status' => 'terkirim',
            'id_persetujuan_pengaju' => $this->pengaju->id,
            'id_persetujuan_penerima' => null,
        ]);

        $this->actingAs($this->penerima)
            ->patch(route('gudang.permintaan-antar-entitas.respond', $this->idPermintaan), [
                'status' => 'disetujui',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('permintaan_antar_entitas_gudang', [
            'id_permintaan_gudang' => $this->idPermintaan,
            'status' => 'disetujui',
            'id_persetujuan_pengaju' => $this->pengaju->id,
            'id_persetujuan_penerima' => $this->penerima->id,
        ]);
    }

    public function test_manajer_tidak_dapat_menyetujui_atau_melempar_permintaan(): void
    {
        $manajer = Pengguna::query()->create([
            'id_entitas' => $this->pengaju->id_entitas,
            'nama' => 'Manajer Perencanaan',
            'email' => 'manajer-'.bin2hex(random_bytes(4)).'@example.test',
            'password' => 'password',
            'is_active' => true,
        ]);
        $peranManajer = Peran::query()->firstOrCreate(
            ['kode' => 'manajer'],
            ['nama' => 'Manajer'],
        );
        $manajer->peran()->attach($peranManajer->id_peran);

        $halamanGudang = $this->actingAs($manajer)
            ->get(route('gudang.pencocokan-surplus-defisit.index'));
        $halamanGudang->assertOk()
            ->assertDontSee('Setujui')
            ->assertDontSee('Lempar ke Penjualan/Pembelian');

        $this->actingAs($manajer)
            ->patch(route('gudang.permintaan-antar-entitas.respond', $this->idPermintaan), [
                'status' => 'disetujui',
            ])
            ->assertForbidden();

        $this->actingAs($manajer)
            ->patch(route('gudang.permintaan-antar-entitas.dispatch', $this->idPermintaan))
            ->assertForbidden();

        $this->assertDatabaseHas('permintaan_antar_entitas_gudang', [
            'id_permintaan_gudang' => $this->idPermintaan,
            'status' => 'terkirim',
            'id_persetujuan_pengaju' => null,
            'id_persetujuan_penerima' => null,
        ]);
    }

    public function test_manajer_tidak_dapat_meninjau_pr_di_gudang(): void
    {
        $manajer = Pengguna::query()->create([
            'id_entitas' => $this->pengaju->id_entitas,
            'nama' => 'Manajer Perencanaan',
            'email' => 'manajer-pr-'.bin2hex(random_bytes(4)).'@example.test',
            'password' => 'password',
            'is_active' => true,
        ]);
        $peranManajer = Peran::query()->firstOrCreate(
            ['kode' => 'manajer'],
            ['nama' => 'Manajer'],
        );
        $manajer->peran()->attach($peranManajer->id_peran);
        $pr = PermintaanPengadaan::query()->create([
            'id_entitas' => $this->pengaju->id_entitas,
            'kode_permintaan' => PermintaanPengadaan::generateKode($this->pengaju->id_entitas),
            'tgl_pengajuan' => now()->toDateString(),
            'status' => 'diajukan',
            'created_by' => $manajer->id,
        ]);

        $this->actingAs($manajer)
            ->patch(route('gudang.permintaan-pengadaan.update-status', $pr->id_permintaan), [
                'status' => 'disetujui',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('permintaan_pengadaan', [
            'id_permintaan' => $pr->id_permintaan,
            'status' => 'diajukan',
        ]);
    }

    public function test_persetujuan_lama_dari_manajer_harus_dikonfirmasi_ulang_gudang(): void
    {
        $manajer = Pengguna::query()->create([
            'id_entitas' => $this->pengaju->id_entitas,
            'nama' => 'Manajer Perencanaan',
            'email' => 'manajer-lama-'.bin2hex(random_bytes(4)).'@example.test',
            'password' => 'password',
            'is_active' => true,
        ]);
        $peranManajer = Peran::query()->firstOrCreate(
            ['kode' => 'manajer'],
            ['nama' => 'Manajer'],
        );
        $manajer->peran()->attach($peranManajer->id_peran);
        DB::table('permintaan_antar_entitas_gudang')
            ->where('id_permintaan_gudang', $this->idPermintaan)
            ->update([
                'status' => 'disetujui',
                'id_persetujuan_pengaju' => $manajer->id,
                'tgl_persetujuan_pengaju' => now(),
                'id_persetujuan_penerima' => $this->penerima->id,
                'tgl_persetujuan_penerima' => now(),
            ]);

        $this->actingAs($this->pengaju)
            ->patch(route('gudang.permintaan-antar-entitas.dispatch', $this->idPermintaan))
            ->assertSessionHasErrors('status');

        $this->actingAs($this->pengaju)
            ->patch(route('gudang.permintaan-antar-entitas.respond', $this->idPermintaan), [
                'status' => 'disetujui',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('permintaan_antar_entitas_gudang', [
            'id_permintaan_gudang' => $this->idPermintaan,
            'status' => 'disetujui',
            'id_persetujuan_pengaju' => $this->pengaju->id,
            'id_persetujuan_penerima' => $this->penerima->id,
        ]);
    }

    public function test_status_yang_tidak_dikenal_ditolak(): void
    {
        $response = $this->actingAs($this->penerima)
            ->patch(route('gudang.permintaan-antar-entitas.respond', $this->idPermintaan), [
                'status' => 'diposting',
            ]);

        $response->assertSessionHasErrors('status');
        $this->assertDatabaseHas('permintaan_antar_entitas_gudang', [
            'id_permintaan_gudang' => $this->idPermintaan,
            'status' => 'terkirim',
        ]);
    }

    public function test_filter_status_membatasi_riwayat_permintaan(): void
    {
        DB::table('permintaan_antar_entitas_gudang')
            ->where('id_permintaan_gudang', $this->idPermintaan)
            ->update(['status' => 'ditolak']);

        $menunggu = $this->actingAs($this->pengaju)
            ->get(route('gudang.pencocokan-surplus-defisit.index', [
                'status_permintaan' => 'terkirim',
                'tahun' => now()->year,
                'bulan' => now()->month,
            ]));
        $menunggu->assertOk();
        $menunggu->assertSee('Tidak ada permintaan dengan status Terkirim.');
        $menunggu->assertDontSee('Beras Dummy');

        $ditolak = $this->get(route('gudang.pencocokan-surplus-defisit.index', [
            'status_permintaan' => 'ditolak',
            'tahun' => now()->year,
            'bulan' => now()->month,
        ]));
        $ditolak->assertOk();
        $ditolak->assertSee('Beras Dummy');
        $ditolak->assertSee('Ditolak');
    }
}
