<?php

namespace Tests\Feature;

use App\Models\Master\Barang;
use App\Models\Master\Gudang;
use App\Models\Master\Pihak;
use App\Models\Master\UnitUsaha;
use App\Models\Pembelian\Pembelian;
use App\Services\Gudang\RekomendasiSurplusDefisitService;
use App\Services\Pembelian\PurchaseRecommendation;
use App\Services\Pembelian\PurchaseRecommendationProvider;
use App\Services\Pembelian\PurchaseSupplierCandidate;
use App\Services\PembelianService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class RekomendasiWargaLokalTest extends TestCase
{
    use DatabaseTransactions;

    private int $idWilayah;
    private int $idEntitasPembeli;
    private int $idEntitasLain;
    private int $idGudangPembeli;
    private int $idUnitUsaha;
    private int $idSatuanKg;
    private int $idBarang;
    private int $idPihakWarga;
    private int $idPihakWargaEntitasLain;
    private int $idPihakDesaMitra;
    private int $idPotensi;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $this->idWilayah = DB::table('wilayah')->insertGetId([
            'tingkat' => 'desa',
            'nama' => 'Desa '.$suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->idEntitasPembeli = $this->buatEntitas($this->idWilayah, 'P'.$suffix, 'Pembeli '.$suffix);
        $idWilayahLain = DB::table('wilayah')->insertGetId([
            'tingkat' => 'desa',
            'nama' => 'Desa Lain '.$suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->idEntitasLain = $this->buatEntitas($idWilayahLain, 'L'.$suffix, 'Mitra '.$suffix);
        $this->idGudangPembeli = DB::table('gudang')->insertGetId([
            'id_entitas' => $this->idEntitasPembeli,
            'kode_gudang' => 'GP'.$suffix,
            'nama_gudang' => 'Gudang Pembeli '.$suffix,
            'is_active' => true,
        ]);

        [$this->idSatuanKg, $this->idUnitUsaha, $this->idBarang] = $this->buatBarangKg($suffix);

        $this->idPihakWarga = $this->buatPihak($this->idEntitasPembeli, 'petani', 'Pak Budi '.$suffix);
        $this->idPihakWargaEntitasLain = $this->buatPihak($this->idEntitasLain, 'warga', 'Warga Lain '.$suffix);
        $this->idPihakDesaMitra = $this->buatPihak(
            $this->idEntitasPembeli,
            'entitas_lain',
            'Koperasi Mitra '.$suffix,
            $this->idEntitasLain,
        );

        $idMasterKom = DB::table('master_komoditas')->value('id');
        if (! $idMasterKom) {
            $idKategori = DB::table('kategori_komoditas')->value('id')
                ?? DB::table('kategori_komoditas')->insertGetId([
                    'kode' => 'K-'.$suffix,
                    'nama' => 'Pangan '.$suffix,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            $idMasterKom = DB::table('master_komoditas')->insertGetId([
                'id_kategori' => $idKategori,
                'kode' => 'MK-'.$suffix,
                'nama' => 'Komoditas '.$suffix,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idItemKom = DB::table('item_komoditas')->insertGetId([
            'id_master_komoditas' => $idMasterKom,
            'kode' => 'IK-'.$suffix,
            'nama' => 'Beras Lokal '.$suffix,
            'satuan_standar' => 'kg',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idPetani = DB::table('petani')->insertGetId([
            'id_wilayah' => $this->idWilayah,
            'id_pihak' => $this->idPihakWarga,
            'nama_lengkap' => 'Pak Budi '.$suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->idPotensi = DB::table('potensi_produksi_petani')->insertGetId([
            'petani_id' => $idPetani,
            'item_komoditas_id' => $idItemKom,
            'estimasi_volume_panen' => '500.00',
            'satuan' => 'kg',
            'harga_satuan' => '10000.00',
            'status_verifikasi' => 'belum_verifikasi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_potensi_belum_verifikasi_atau_beda_entitas_ditolak(): void
    {
        $service = app(RekomendasiSurplusDefisitService::class);

        // Belum diverifikasi -> tidak boleh memakai estimasi_volume_panen
        try {
            $service->buatRekomendasiWargaLokal(
                idEntitasTujuan: $this->idEntitasPembeli,
                idPotensiPetani: $this->idPotensi,
                idGudang: $this->idGudangPembeli,
                qtyDasar: '50.0000',
                tglBerlakuSampai: now()->addDays(3),
            );
            $this->fail('Seharusnya menolak potensi yang belum diverifikasi.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('belum diverifikasi', strtolower($e->getMessage()));
        }

        // Beda entitas saat verifikasi -> ditolak
        $this->expectException(RuntimeException::class);
        $service->verifikasiPotensiWarga(
            idEntitas: $this->idEntitasLain,
            idPotensiPetani: $this->idPotensi,
            idBarang: $this->idBarang,
            idSatuan: $this->idSatuanKg,
            qtySiapBeli: '100.0000',
            hargaDisetujui: '12500.00',
        );
    }

    public function test_alur_lengkap_verifikasi_rekomendasi_mark_processed_dan_batal_po_idempoten(): void
    {
        $service = app(RekomendasiSurplusDefisitService::class);
        $provider = app(PurchaseRecommendationProvider::class);

        // 1. Verifikasi (100 kg siap beli @ Rp 12.500; estimasi_volume_panen tetap 500)
        $service->verifikasiPotensiWarga(
            idEntitas: $this->idEntitasPembeli,
            idPotensiPetani: $this->idPotensi,
            idBarang: $this->idBarang,
            idSatuan: $this->idSatuanKg,
            qtySiapBeli: '100.0000',
            hargaDisetujui: '12500.00',
            diverifikasiOleh: 1,
        );

        // 2. Buat rekomendasi 60 kg -> qty_reserved jadi 60, stok milik sendiri tidak disentuh
        $rek = $service->buatRekomendasiWargaLokal(
            idEntitasTujuan: $this->idEntitasPembeli,
            idPotensiPetani: $this->idPotensi,
            idGudang: $this->idGudangPembeli,
            qtyDasar: '60.0000',
            tglBerlakuSampai: now()->addDays(3),
        );

        $this->assertSame('warga_lokal', $rek->sumber_rekomendasi);
        $this->assertNull($rek->id_entitas_asal);
        $this->assertDatabaseHas('potensi_produksi_petani', [
            'id' => $this->idPotensi,
            'estimasi_volume_panen' => '500.00',
            'qty_siap_beli' => '100.0000',
            'qty_reserved' => '60.0000',
        ]);
        $this->assertDatabaseMissing('stok', [
            'id_gudang' => $this->idGudangPembeli,
            'id_barang' => $this->idBarang,
        ]);

        // 3. Duplikat rekomendasi aktif untuk potensi & pemasok yang sama harus ditolak
        try {
            $service->buatRekomendasiWargaLokal(
                idEntitasTujuan: $this->idEntitasPembeli,
                idPotensiPetani: $this->idPotensi,
                idGudang: $this->idGudangPembeli,
                qtyDasar: '10.0000',
                tglBerlakuSampai: now()->addDays(3),
            );
            $this->fail('Seharusnya menolak rekomendasi duplikat aktif.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah ada', strtolower($e->getMessage()));
        }

        // 4. Provider hanya mengembalikan ke entitas pembeli dengan kandidat warga_lokal terverifikasi
        $this->assertTrue($provider->pendingForEntity($this->idEntitasLain)->isEmpty());
        $items = $provider->pendingForEntity($this->idEntitasPembeli);
        $this->assertCount(1, $items);

        $dto = $items->first();
        $this->assertSame('RW-'.$rek->id_rekomendasi, $dto->requestCode);
        $this->assertSame(60.0, $dto->quantity);
        $candidate = $dto->supplierCandidates->first();
        $this->assertSame('warga_lokal', $candidate->sourceType);
        $this->assertSame(60.0, $candidate->availableQuantity);
        $this->assertSame('KG', $candidate->unit);
        $this->assertSame(12500.0, $candidate->standardSellingPrice);
        $this->assertSame($this->idPihakWarga, $dto->preferredSupplier()?->pihak->id_pihak);

        // 5. Operator simpan PO draft -> markProcessed mengurangi qty_siap_beli & qty_reserved penuh
        $pembelian1 = $this->buatPembelianDraft($this->idEntitasPembeli, $this->idPihakWarga);
        $provider->markProcessed($this->idEntitasPembeli, (string) $rek->id_rekomendasi, $pembelian1);
        // Idempoten untuk PO yang sama
        $provider->markProcessed($this->idEntitasPembeli, (string) $rek->id_rekomendasi, $pembelian1);

        $this->assertDatabaseHas('potensi_produksi_petani', [
            'id' => $this->idPotensi,
            'qty_siap_beli' => '40.0000',
            'qty_reserved' => '0.0000',
        ]);
        $this->assertDatabaseHas('rekomendasi_transaksi', [
            'id_rekomendasi' => $rek->id_rekomendasi,
            'status' => 'diproses',
            'id_transaksi_terbentuk' => $pembelian1->id_pembelian,
        ]);

        // 6. Anti double-PO: PO kedua tidak boleh memakai rekomendasi yang sudah diproses
        $pembelian2 = $this->buatPembelianDraft($this->idEntitasPembeli, $this->idPihakWarga);
        try {
            $provider->markProcessed($this->idEntitasPembeli, (string) $rek->id_rekomendasi, $pembelian2);
            $this->fail('Seharusnya menolak pemakaian ulang oleh PO kedua.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak lagi menunggu', strtolower($e->getMessage()));
        }

        // 7. Pembatalan PO draft memulihkan qty_siap_beli secara idempoten (tidak double restore)
        PembelianService::cancelPurchase($pembelian1);
        $service->pulihkanDariPembelianDibatalkan($pembelian1->fresh());

        $this->assertDatabaseHas('potensi_produksi_petani', [
            'id' => $this->idPotensi,
            'qty_siap_beli' => '100.0000',
            'qty_reserved' => '0.0000',
        ]);
        $this->assertDatabaseHas('rekomendasi_transaksi', [
            'id_rekomendasi' => $rek->id_rekomendasi,
            'status' => 'dibatalkan',
        ]);
    }

    public function test_kedaluwarsa_dan_pembatalan_antrean_melepas_reservasi_tanpa_kurangi_siap_beli(): void
    {
        $service = app(RekomendasiSurplusDefisitService::class);

        $service->verifikasiPotensiWarga(
            idEntitas: $this->idEntitasPembeli,
            idPotensiPetani: $this->idPotensi,
            idBarang: $this->idBarang,
            idSatuan: $this->idSatuanKg,
            qtySiapBeli: '100.0000',
            hargaDisetujui: '12000.00',
        );

        // Kasus A: Kedaluwarsa
        $rekExp = $service->buatRekomendasiWargaLokal(
            idEntitasTujuan: $this->idEntitasPembeli,
            idPotensiPetani: $this->idPotensi,
            idGudang: $this->idGudangPembeli,
            qtyDasar: '35.0000',
            tglBerlakuSampai: now()->addHours(2),
        );
        DB::table('rekomendasi_transaksi')
            ->where('id_rekomendasi', $rekExp->id_rekomendasi)
            ->update(['tgl_berlaku_sampai' => now()->subMinute()]);

        $dilepas = $service->lepaskanReservasiKedaluwarsa();
        $this->assertGreaterThanOrEqual(1, $dilepas);
        $this->assertDatabaseHas('rekomendasi_transaksi', [
            'id_rekomendasi' => $rekExp->id_rekomendasi,
            'status' => 'kadaluarsa',
        ]);
        $this->assertDatabaseHas('potensi_produksi_petani', [
            'id' => $this->idPotensi,
            'qty_siap_beli' => '100.0000',
            'qty_reserved' => '0.0000',
        ]);

        // Kasus B: Batal manual sebelum jadi PO (idempoten)
        $rekBatal = $service->buatRekomendasiWargaLokal(
            idEntitasTujuan: $this->idEntitasPembeli,
            idPotensiPetani: $this->idPotensi,
            idGudang: $this->idGudangPembeli,
            qtyDasar: '25.0000',
            tglBerlakuSampai: now()->addHours(2),
        );
        $service->batalkanRekomendasiWarga($this->idEntitasPembeli, (int) $rekBatal->id_rekomendasi);
        $service->batalkanRekomendasiWarga($this->idEntitasPembeli, (int) $rekBatal->id_rekomendasi);

        $this->assertDatabaseHas('rekomendasi_transaksi', [
            'id_rekomendasi' => $rekBatal->id_rekomendasi,
            'status' => 'dibatalkan',
        ]);
        $this->assertDatabaseHas('potensi_produksi_petani', [
            'id' => $this->idPotensi,
            'qty_siap_beli' => '100.0000',
            'qty_reserved' => '0.0000',
        ]);
    }

    public function test_preferred_supplier_tidak_memprioritaskan_kandidat_belum_terverifikasi(): void
    {
        $barang = Barang::findOrFail($this->idBarang);
        $unitUsaha = UnitUsaha::findOrFail($this->idUnitUsaha);
        $gudang = Gudang::findOrFail($this->idGudangPembeli);
        $pihakA = Pihak::withoutGlobalScopes()->findOrFail($this->idPihakWarga);
        $pihakB = Pihak::withoutGlobalScopes()->findOrFail($this->idPihakDesaMitra);

        $kandidatTanpaQty = new PurchaseSupplierCandidate($pihakA, 'warga_lokal', 'Warga A', null, 'KG', 10000.0);
        $kandidatTanpaHarga = new PurchaseSupplierCandidate($pihakA, 'warga_lokal', 'Warga A', 50.0, 'KG', null);
        $kandidatValid = new PurchaseSupplierCandidate($pihakB, 'desa_lain', 'Desa Mitra', 50.0, 'KG', 12000.0);

        $rekHanyaNull = new PurchaseRecommendation(
            '1',
            $this->idEntitasPembeli,
            'TEST-1',
            1,
            $barang,
            $this->idSatuanKg,
            20.0,
            $unitUsaha,
            $gudang,
            collect([$kandidatTanpaQty, $kandidatTanpaHarga]),
        );
        $this->assertNull($rekHanyaNull->preferredSupplier());

        $rekCampuran = new PurchaseRecommendation(
            '2',
            $this->idEntitasPembeli,
            'TEST-2',
            2,
            $barang,
            $this->idSatuanKg,
            20.0,
            $unitUsaha,
            $gudang,
            collect([$kandidatTanpaQty, $kandidatTanpaHarga, $kandidatValid]),
        );
        $this->assertSame($this->idPihakDesaMitra, $rekCampuran->preferredSupplier()?->pihak->id_pihak);
    }

    public function test_pembatalan_po_tidak_mengubah_rekomendasi_desa_lain(): void
    {
        $idRekDesa = DB::table('rekomendasi_transaksi')->insertGetId([
            'id_pengajuan_gudang' => 999999,
            'sumber_pengajuan' => 'antar_entitas',
            'jenis_rekomendasi' => 'pembelian',
            'sumber_rekomendasi' => 'desa_lain',
            'id_entitas_asal' => $this->idEntitasLain,
            'id_entitas_tujuan' => $this->idEntitasPembeli,
            'id_pihak_mitra' => $this->idPihakDesaMitra,
            'id_gudang' => $this->idGudangPembeli,
            'id_barang' => $this->idBarang,
            'nama_barang' => 'Beras Mitra',
            'id_satuan' => $this->idSatuanKg,
            'qty_disetujui' => '20.0000',
            'harga_satuan_kesepakatan' => '11000.00',
            'id_unit_usaha' => $this->idUnitUsaha,
            'tgl_berlaku_sampai' => now()->addDays(2),
            'status' => 'diproses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pembelian = $this->buatPembelianDraft($this->idEntitasPembeli, $this->idPihakDesaMitra);
        DB::table('rekomendasi_transaksi')
            ->where('id_rekomendasi', $idRekDesa)
            ->update(['id_transaksi_terbentuk' => $pembelian->id_pembelian]);

        PembelianService::cancelPurchase($pembelian);

        $this->assertDatabaseHas('rekomendasi_transaksi', [
            'id_rekomendasi' => $idRekDesa,
            'status' => 'diproses',
            'id_transaksi_terbentuk' => $pembelian->id_pembelian,
        ]);
    }

    public function test_provider_tetap_membaca_dan_memproses_rekomendasi_desa_lain(): void
    {
        $idRekDesa = DB::table('rekomendasi_transaksi')->insertGetId([
            'id_pengajuan_gudang' => 888888,
            'sumber_pengajuan' => 'antar_entitas',
            'jenis_rekomendasi' => 'pembelian',
            'sumber_rekomendasi' => 'desa_lain',
            'id_entitas_asal' => $this->idEntitasLain,
            'id_entitas_tujuan' => $this->idEntitasPembeli,
            'id_pihak_mitra' => $this->idPihakDesaMitra,
            'id_gudang' => $this->idGudangPembeli,
            'id_barang' => $this->idBarang,
            'nama_barang' => 'Beras Mitra',
            'id_satuan' => $this->idSatuanKg,
            'qty_disetujui' => '40.0000',
            'harga_satuan_kesepakatan' => '11500.00',
            'id_unit_usaha' => $this->idUnitUsaha,
            'tgl_berlaku_sampai' => now()->addDays(2),
            'status' => 'menunggu',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $provider = app(PurchaseRecommendationProvider::class);
        $items = $provider->pendingForEntity($this->idEntitasPembeli);
        $this->assertCount(1, $items);

        $dto = $items->first();
        $this->assertSame("RSD-888888-{$idRekDesa}", $dto->requestCode);
        $this->assertSame('desa_lain', $dto->supplierCandidates->first()->sourceType);
        $this->assertSame(40.0, $dto->supplierCandidates->first()->availableQuantity);
        $this->assertSame(11500.0, $dto->supplierCandidates->first()->standardSellingPrice);
        $this->assertSame('KG', $dto->supplierCandidates->first()->unit);

        $pembelian = $this->buatPembelianDraft($this->idEntitasPembeli, $this->idPihakDesaMitra);
        $provider->markProcessed($this->idEntitasPembeli, (string) $idRekDesa, $pembelian);
        $provider->markProcessed($this->idEntitasPembeli, (string) $idRekDesa, $pembelian);

        $this->assertDatabaseHas('rekomendasi_transaksi', [
            'id_rekomendasi' => $idRekDesa,
            'status' => 'diproses',
            'id_transaksi_terbentuk' => $pembelian->id_pembelian,
        ]);
    }

    private function buatEntitas(int $idWilayah, string $kode, string $nama): int
    {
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

    private function buatPihak(int $idEntitas, string $jenis, string $nama, ?int $idMitra = null): int
    {
        $maxId = (int) DB::table('master_pihak')->max('id_pihak');
        $id = $maxId + 1;

        DB::table('master_pihak')->insert([
            'id_pihak' => $id,
            'id_entitas' => $idEntitas,
            'jenis_pihak' => $jenis,
            'id_entitas_mitra' => $idMitra,
            'nama' => $nama,
            'is_anggota' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * @return array{int, int, int}
     */
    private function buatBarangKg(string $suffix): array
    {
        $maxSatuan = (int) DB::table('satuan')->max('id');
        $idSatuanKg = $maxSatuan + 1;
        DB::table('satuan')->insert([
            'id' => $idSatuanKg,
            'kode_satuan' => 'KG',
            'is_active' => true,
        ]);

        $idKomoditas = DB::table('komoditas')->insertGetId([
            'kategori' => 'pangan',
            'nama' => 'Komoditas '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $kodeAkun = 'W'.$suffix;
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

        $idBarang = DB::table('master_barang')->insertGetId([
            'kode_barang' => 'B'.$suffix,
            'id_komoditas' => $idKomoditas,
            'id_unit_usaha' => $idUnitUsaha,
            'nama_barang' => 'Beras '.$suffix,
            'id_satuan_dasar' => $idSatuanKg,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$idSatuanKg, $idUnitUsaha, $idBarang];
    }

    private function buatPembelianDraft(int $idEntitas, int $idPihak): Pembelian
    {
        return Pembelian::query()->create([
            'id_entitas' => $idEntitas,
            'kode_pembelian' => 'PO-TEST-'.strtoupper(bin2hex(random_bytes(3))),
            'sumber_pembelian' => 'warga_lokal',
            'id_pihak' => $idPihak,
            'id_unit_usaha' => $this->idUnitUsaha,
            'id_gudang' => $this->idGudangPembeli,
            'tanggal_transaksi' => now()->toDateString(),
            'jenis_pembayaran' => 'tunai',
            'total_pembelian' => 750000,
            'diskon' => 0,
            'status' => 'draft',
            'status_posting' => 'F',
        ]);
    }
}
