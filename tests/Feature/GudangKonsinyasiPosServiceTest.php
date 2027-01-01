<?php

namespace Tests\Feature;

use App\Models\Konsinyasi\PengirimanKonsinyasi;
use App\Services\Finance\JurnalService;
use App\Services\KonsinyasiService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class GudangKonsinyasiPosServiceTest extends TestCase
{
    use DatabaseTransactions;

    private int $idEntitasPemilik;
    private int $idEntitasPenerima;
    private int $idGudangPemilik;
    private int $idGudangPenerima;
    private int $idBarang;
    private int $idStokKonsinyasi;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $this->idEntitasPemilik = $this->buatEntitas('A'.$suffix, 'Pemilik '.$suffix);
        $this->idEntitasPenerima = $this->buatEntitas('B'.$suffix, 'Penerima '.$suffix);
        $this->idGudangPemilik = $this->buatGudang($this->idEntitasPemilik, 'A'.$suffix);
        $this->idGudangPenerima = $this->buatGudang($this->idEntitasPenerima, 'B'.$suffix);
        $this->idBarang = $this->buatBarang($suffix);

        DB::table('stok')->insert([
            'id_gudang' => $this->idGudangPemilik,
            'id_barang' => $this->idBarang,
            'qty_on_hand' => '20.0000',
            'qty_reserved' => '10.0000',
            'hpp_rata2' => '8000.0000',
            'nilai_persediaan' => '160000.00',
            'updated_at' => now(),
        ]);

        $idKiriman = (int) PengirimanKonsinyasi::query()->create([
            'kode_kiriman' => 'KON-'.$suffix,
            'jenis_pemilik' => 'entitas',
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_asal' => $this->idGudangPemilik,
            'id_gudang_tujuan' => $this->idGudangPenerima,
            'tgl_kirim' => now()->subDay()->toDateString(),
            'model_imbalan' => 'selisih_harga',
            'persen_komisi' => 0,
            'penanggung_susut' => 'pemilik',
            'total_nilai_titip' => 120000,
            'total_hpp_pemilik' => 80000,
            'status' => 'dikirim',
            'status_posting' => 'T',
        ])->id_kiriman;

        $this->idStokKonsinyasi = (int) DB::table('stok_konsinyasi')->insertGetId([
            'id_kiriman' => $idKiriman,
            'id_entitas_pemilik' => $this->idEntitasPemilik,
            'id_entitas_penerima' => $this->idEntitasPenerima,
            'id_gudang_penerima' => $this->idGudangPenerima,
            'id_barang' => $this->idBarang,
            'qty_titip' => '10.0000',
            'qty_terjual' => '0.0000',
            'qty_retur' => '0.0000',
            'qty_susut' => '0.0000',
            'qty_sisa' => '10.0000',
            'harga_titip_satuan' => '12000.00',
            'harga_jual_satuan' => '13500.00',
            'hpp_pemilik' => '8000.0000',
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_keluar_dari_reservasi_sebagian_menyisakan_reservasi_aktif(): void
    {
        $kartu = app(StokService::class)->keluarDariReservasi(
            entitasId: $this->idEntitasPemilik,
            gudangId: $this->idGudangPemilik,
            barangId: $this->idBarang,
            qty: '4.0000',
            refTipe: 'PENJUALAN',
            refId: 101,
        );

        $this->assertEquals('OUT', $kartu->jenis_mutasi);
        $this->assertEquals('4.0000', number_format((float) $kartu->qty_keluar, 4, '.', ''));
        $this->assertEquals('16.0000', number_format((float) $kartu->saldo_qty, 4, '.', ''));
        $this->assertEquals('32000.00', number_format((float) $kartu->nilai_mutasi, 2, '.', ''));

        $this->assertDatabaseHas('stok', [
            'id_gudang' => $this->idGudangPemilik,
            'id_barang' => $this->idBarang,
            'qty_on_hand' => '16.0000',
            'qty_reserved' => '6.0000',
            'nilai_persediaan' => '128000.00',
        ]);
    }

    public function test_keluar_dari_reservasi_campuran_menghormati_sisa_reservasi_lain(): void
    {
        // Reserved 10, on_hand 20 (bebas 10). Jual 12 dengan 6 dari reservasi -> bebas berkurang 6 (sisa 4).
        app(StokService::class)->keluarDariReservasi(
            entitasId: $this->idEntitasPemilik,
            gudangId: $this->idGudangPemilik,
            barangId: $this->idBarang,
            qty: '12.0000',
            refTipe: 'PENJUALAN',
            refId: 102,
            qtyLepasReservasi: '6.0000',
        );

        $this->assertDatabaseHas('stok', [
            'id_gudang' => $this->idGudangPemilik,
            'id_barang' => $this->idBarang,
            'qty_on_hand' => '8.0000',
            'qty_reserved' => '4.0000',
            'nilai_persediaan' => '64000.00',
        ]);
    }

    public function test_keluar_dari_reservasi_menolak_jika_melebihi_reservasi_atau_beda_entitas(): void
    {
        $service = app(StokService::class);

        try {
            $service->keluarDariReservasi(
                entitasId: $this->idEntitasPemilik,
                gudangId: $this->idGudangPemilik,
                barangId: $this->idBarang,
                qty: '11.0000',
                refTipe: 'PENJUALAN',
                refId: 103,
            );
            $this->fail('Seharusnya menolak qty yang melebihi qty_reserved.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('reservasi', strtolower($e->getMessage()));
        }

        try {
            $service->keluarDariReservasi(
                entitasId: $this->idEntitasPenerima,
                gudangId: $this->idGudangPemilik,
                barangId: $this->idBarang,
                qty: '1.0000',
                refTipe: 'PENJUALAN',
                refId: 104,
            );
            $this->fail('Seharusnya menolak gudang milik entitas lain.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('entitas', strtolower($e->getMessage()));
        }

        $this->expectException(InvalidArgumentException::class);
        $service->keluarDariReservasi(
            entitasId: $this->idEntitasPemilik,
            gudangId: $this->idGudangPemilik,
            barangId: $this->idBarang,
            qty: '2.0000',
            refTipe: 'PENJUALAN',
            refId: 105,
            qtyLepasReservasi: '3.0000',
        );
    }

    public function test_keluar_dari_reservasi_menolak_jika_memakan_reservasi_lain(): void
    {
        // Reserved 10, on_hand 20 (bebas 10). Jual 12 dengan 1 dari reservasi -> butuh bebas 11 (> 10).
        $this->expectException(RuntimeException::class);

        app(StokService::class)->keluarDariReservasi(
            entitasId: $this->idEntitasPemilik,
            gudangId: $this->idGudangPemilik,
            barangId: $this->idBarang,
            qty: '12.0000',
            refTipe: 'PENJUALAN',
            refId: 106,
            qtyLepasReservasi: '1.0000',
        );
    }

    public function test_jual_konsinyasi_memperbarui_stok_dan_kartu_tanpa_menyentuh_stok_milik_sendiri_atau_jurnal(): void
    {
        $jurnalMock = $this->createMock(JurnalService::class);
        $jurnalMock->expects($this->never())->method('posting');
        $this->app->instance(JurnalService::class, $jurnalMock);

        $service = app(KonsinyasiService::class);

        $kartu = $service->jual(
            entitasPenerimaId: $this->idEntitasPenerima,
            idStokKonsinyasi: $this->idStokKonsinyasi,
            qty: '3.5000',
            refTipe: 'PENJUALAN',
            refId: 201,
            hargaJualSatuan: '14000.00',
        );

        $this->assertEquals('JUAL', $kartu->jenis_mutasi);
        $this->assertEquals('6.5000', number_format((float) $kartu->saldo_qty, 4, '.', ''));
        $this->assertEquals('14000.00', number_format((float) $kartu->harga_jual_satuan, 2, '.', ''));
        $this->assertNull($kartu->id_jurnal_penerima);
        $this->assertNull($kartu->id_jurnal_pemilik);

        $this->assertDatabaseHas('stok_konsinyasi', [
            'id_stok_konsinyasi' => $this->idStokKonsinyasi,
            'qty_terjual' => '3.5000',
            'qty_sisa' => '6.5000',
            'status' => 'aktif',
        ]);

        // Pastikan tabel stok milik sendiri di penerima tidak tersentuh
        $this->assertDatabaseMissing('stok', [
            'id_gudang' => $this->idGudangPenerima,
            'id_barang' => $this->idBarang,
        ]);

        // Penjualan sisa 6.5 -> status menjadi habis
        $service->jual(
            entitasPenerimaId: $this->idEntitasPenerima,
            idStokKonsinyasi: $this->idStokKonsinyasi,
            qty: '6.5000',
            refTipe: 'PENJUALAN',
            refId: 202,
        );

        $this->assertDatabaseHas('stok_konsinyasi', [
            'id_stok_konsinyasi' => $this->idStokKonsinyasi,
            'qty_terjual' => '10.0000',
            'qty_sisa' => '0.0000',
            'status' => 'habis',
        ]);
    }

    public function test_jual_konsinyasi_menolak_duplikat_referensi_dan_entitas_lain(): void
    {
        $service = app(KonsinyasiService::class);

        try {
            $service->jual(
                entitasPenerimaId: $this->idEntitasPemilik,
                idStokKonsinyasi: $this->idStokKonsinyasi,
                qty: '1.0000',
                refTipe: 'PENJUALAN',
                refId: 301,
            );
            $this->fail('Seharusnya menolak entitas selain penerima.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('penerima', strtolower($e->getMessage()));
        }

        $service->jual(
            entitasPenerimaId: $this->idEntitasPenerima,
            idStokKonsinyasi: $this->idStokKonsinyasi,
            qty: '2.0000',
            refTipe: 'PENJUALAN',
            refId: 302,
        );

        $this->expectException(RuntimeException::class);
        $service->jual(
            entitasPenerimaId: $this->idEntitasPenerima,
            idStokKonsinyasi: $this->idStokKonsinyasi,
            qty: '1.0000',
            refTipe: 'PENJUALAN',
            refId: 302,
        );
    }

    public function test_jual_konsinyasi_menolak_qty_melebihi_sisa_dan_kiriman_belum_posting(): void
    {
        $service = app(KonsinyasiService::class);

        try {
            $service->jual(
                entitasPenerimaId: $this->idEntitasPenerima,
                idStokKonsinyasi: $this->idStokKonsinyasi,
                qty: '15.0000',
                refTipe: 'PENJUALAN',
                refId: 401,
            );
            $this->fail('Seharusnya menolak qty yang melebihi sisa.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak mencukupi', strtolower($e->getMessage()));
        }

        $idKiriman = (int) DB::table('stok_konsinyasi')
            ->where('id_stok_konsinyasi', $this->idStokKonsinyasi)
            ->value('id_kiriman');
        DB::table('pengiriman_konsinyasi')
            ->where('id_kiriman', $idKiriman)
            ->update(['status_posting' => 'F']);

        $this->expectException(RuntimeException::class);
        $service->jual(
            entitasPenerimaId: $this->idEntitasPenerima,
            idStokKonsinyasi: $this->idStokKonsinyasi,
            qty: '1.0000',
            refTipe: 'PENJUALAN',
            refId: 402,
        );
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
        $kodeAkun = 'T'.$suffix;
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
}
