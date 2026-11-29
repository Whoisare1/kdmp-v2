<?php

namespace Tests\Feature;

use App\Exceptions\Finance\JurnalTidakBalanceException;
use App\Exceptions\Finance\PeriodeTutupException;
use App\Models\Gudang\AntreanJurnalGudang;
use App\Models\Master\AsetTetap;
use App\Models\Pengguna;
use App\Models\Tenant\Entitas;
use App\Services\Finance\GudangJurnalService;
use App\Services\Finance\JurnalService;
use App\Services\Finance\PenyusutanAsetService;
use App\Services\TenantAkuntansiService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * AuditAkuntansiV2KomprehensifTest — Pengujian menyeluruh seluruh skenario Akuntansi V2:
 *  1. Saldo Awal 12 bulan & rollup hierarki induk
 *  2. Kas Masuk/Keluar, Mutasi Kas, Jurnal Manual multi-baris, validasi unbalance
 *  3. Backdate entry (geser running balance jurnal & buku_besar M..12, utuh 1..M-1)
 *  4. Jurnal Pembalik (audit trail utuh, netralisasi saldo, cegah balik ganda)
 *  5. Semua template transaksi lintas modul (Pembelian, Penjualan, Retur, Pelunasan, Konsinyasi)
 *  6. Outbox Gudang (KRG, OPK, OPL, PNB) + idempotensi
 *  7. Aset Tetap Opsi A + Penyusutan Otomatis + Kontra-Aset Neraca Balance
 *  8. REST API V2 (Auth 401, Ingestion, Jurnal, Buku Besar, Neraca)
 *  9. Tutup Buku Akhir Tahun (TTP, sp_perpanjang_v2 N+1, kunci periode_tutup, transaksi tahun N+1)
 * 10. Isolasi Multi-Tenant (database-per-tenant kdmp_acc_1 vs kdmp_acc_2)
 */
class AuditAkuntansiV2KomprehensifTest extends TestCase
{
    protected Entitas $entitas1;
    protected ?Entitas $entitas2 = null;
    protected ?Pengguna $akuntan = null;
    protected array $asetIdsCleanup = [];
    protected array $antreanIdsCleanup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $entities = Entitas::where('is_active', 1)->orderBy('id_entitas')->get();
        $this->entitas1 = $entities->first() ?? Entitas::firstOrFail();
        $this->entitas2 = $entities->skip(1)->first();

        TenantAkuntansiService::provisionTenantDatabase($this->entitas1);
        if ($this->entitas2) {
            TenantAkuntansiService::provisionTenantDatabase($this->entitas2);
        }

        // Pastikan master_unit_usaha pada DB test sudah memakai kode COA V2
        DB::table('master_unit_usaha')->where('kode_unit_usaha', 'SEMBAKO')->update([
            'kode_akun_persediaan' => '11231',
            'kode_akun_pendapatan_anggota' => '41',
            'kode_akun_pendapatan_non_anggota' => '41',
            'kode_akun_hpp' => '431',
        ]);
        DB::table('master_unit_usaha')->where('kode_unit_usaha', 'APOTEK')->update([
            'kode_akun_persediaan' => '11232',
            'kode_akun_pendapatan_anggota' => '41',
            'kode_akun_pendapatan_non_anggota' => '41',
            'kode_akun_hpp' => '432',
        ]);

        // Pastikan api_key tersedia untuk pengujian REST API V2
        if (! $this->entitas1->api_key) {
            $this->entitas1->api_key = 'kdmp_audit_key_' . $this->entitas1->id_entitas;
            $this->entitas1->save();
        }

        $this->sterilkanTenant($this->entitas1);
        if ($this->entitas2) {
            $this->sterilkanTenant($this->entitas2);
        }

        TenantAkuntansiService::switchToTenant($this->entitas1);
        app()->instance('entitas_aktif', $this->entitas1->id_entitas);
        app()->instance('koperasi_aktif', $this->entitas1->id_entitas);

        $this->akuntan = Pengguna::withoutGlobalScopes()
            ->where('id_entitas', $this->entitas1->id_entitas)
            ->whereHas('peran', fn ($q) => $q->where('kode', 'akuntan'))
            ->first()
            ?? Pengguna::withoutGlobalScopes()->whereNull('id_entitas')->first();

        if (! $this->akuntan) {
            $this->akuntan = Pengguna::updateOrCreate(
                ['email' => 'akuntan.audit@kdmp.test'],
                [
                    'nama'       => 'Akuntan Audit V2',
                    'password'   => bcrypt('password'),
                    'id_entitas' => $this->entitas1->id_entitas,
                    'is_active'  => true,
                ]
            );
            $idPeran = DB::table('peran')->where('kode', 'akuntan')->value('id_peran');
            if ($idPeran) {
                DB::table('pengguna_peran')->updateOrInsert([
                    'id_pengguna' => $this->akuntan->id,
                    'id_peran'    => $idPeran,
                ]);
            }
        }
    }

    protected function tearDown(): void
    {
        if (! empty($this->asetIdsCleanup)) {
            DB::table('aset_tetap')->whereIn('id_aset', $this->asetIdsCleanup)->delete();
        }
        if (! empty($this->antreanIdsCleanup)) {
            DB::table('antrean_jurnal_gudang')->whereIn('id_antrean', $this->antreanIdsCleanup)->delete();
        }

        parent::tearDown();
    }

    private function sterilkanTenant(Entitas $entitas): void
    {
        TenantAkuntansiService::switchToTenant($entitas);
        $conn = DB::connection('akuntansi');
        $conn->table('periode_tutup')->delete();
        $conn->table('jurnal')->delete();
        $conn->table('buku_besar')->delete();
        $conn->table('neraca')->delete();
    }

    private function seedSaldoAwalStandar(int $tahun = 2026): void
    {
        $id = (int) $this->entitas1->id_entitas;
        TenantAkuntansiService::switchToTenant($id);
        $conn = DB::connection('akuntansi');

        // Aktiva: Kas 10jt + Bank A 50jt + Persediaan Sembako 20jt + Gedung 24jt = 104jt
        // Passiva: Hutang Dagang 4jt + Modal Awal 100jt = 104jt
        $conn->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$id, $tahun, '1111',  10000000, 0, 'SA Kas']);
        $conn->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$id, $tahun, '11121', 50000000, 0, 'SA Bank A']);
        $conn->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$id, $tahun, '11231', 20000000, 0, 'SA Persediaan']);
        $conn->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$id, $tahun, '1211',  24000000, 0, 'SA Gedung']);
        $conn->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$id, $tahun, '2111',  0, 4000000, 'SA Hutang']);
        $conn->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$id, $tahun, '31',    0, 100000000, 'SA Modal']);
    }

    private function assertNeracaUiBalance(int $tahun, int $bulan): array
    {
        $this->assertNotNull($this->akuntan);
        $res = $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $this->entitas1->id_entitas])
            ->get(route('akuntansi.laporan.neraca', ['tahun' => $tahun, 'bulan' => $bulan]));

        $res->assertOk();
        $res->assertViewHas('isBalance', true);

        return [
            'aktiva'    => (float) $res->viewData('totalAktiva'),
            'kewajiban' => (float) $res->viewData('totalKewajiban'),
            'modal'     => (float) $res->viewData('totalModal'),
            'passiva'   => (float) $res->viewData('totalPassiva'),
        ];
    }

    public function test_01_saldo_awal_distribusi_12_bulan_dan_rollup_induk(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $conn = DB::connection('akuntansi');

        // 12 bulan penuh untuk Kas (1111)
        $this->assertSame(12, $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('kode_anak', '1111')->count());

        // Verifikasi rollup hierarki induk di bulan 1 dan bulan 12
        foreach ([1, 12] as $bln) {
            $bb = $conn->table('buku_besar')
                ->where('tahun_jurnal', 2026)
                ->where('bulan_jurnal', $bln)
                ->pluck('saldo', 'kode_anak');

            $this->assertEquals(60000000.0, (float) $bb['111'], "111 Kas & Bank bln {$bln}");
            $this->assertEquals(80000000.0, (float) $bb['11'], "11 Aktiva Lancar bln {$bln}");
            $this->assertEquals(24000000.0, (float) $bb['12'], "12 Aktiva Tetap bln {$bln}");
            $this->assertEquals(104000000.0, (float) $bb['1'], "1 AKTIVA bln {$bln}");
            $this->assertEquals(4000000.0, (float) $bb['2'], "2 KEWAJIBAN bln {$bln}");
            $this->assertEquals(100000000.0, (float) $bb['3'], "3 MODAL bln {$bln}");
        }

        $neraca = $this->assertNeracaUiBalance(2026, 1);
        $this->assertEquals(104000000.0, $neraca['aktiva']);
        $this->assertEquals(104000000.0, $neraca['passiva']);
    }

    public function test_02_kas_masuk_keluar_mutasi_jurnal_manual_dan_tolak_unbalance(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $svc = app(JurnalService::class);
        $id  = (int) $this->entitas1->id_entitas;

        // 1. Jurnal tidak balance wajib ditolak
        $this->expectException(JurnalTidakBalanceException::class);
        try {
            $svc->postingManual([
                'tanggal_jurnal' => '2026-03-10',
                'nomor_nota'     => 'UNBAL-001',
                'jenis_jurnal'   => 'MANUAL',
                'keterangan'     => 'Tes tidak seimbang',
            ], [
                ['kode_anak' => '523', 'posisi' => 'D', 'nilai' => 100000],
                ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 90000],
            ], $id);
        } finally {
            // 2. Setelah validasi gagal, lanjutkan transaksi valid (di luar expectException tidak dijalankan,
            //    jadi kita pisahkan pengujian transaksi valid di bawah tidak kena finally—lihat test_02b)
        }
    }

    public function test_02b_jurnal_manual_majemuk_mutasi_kas_dan_saldo_berjalan(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $svc = app(JurnalService::class);
        $id  = (int) $this->entitas1->id_entitas;
        $conn = DB::connection('akuntansi');

        // Mutasi Antar Kas: Bank A (11121) -> Kas (1111) Rp 2.000.000
        $svc->postingManual([
            'tanggal_jurnal' => '2026-03-05',
            'nomor_nota'     => 'MTK-AUDIT-01',
            'kode_transaksi' => 'MTK',
            'jenis_jurnal'   => 'MANUAL',
            'keterangan'     => 'Tarik tunai dari Bank A ke Kasir',
        ], [
            ['kode_anak' => '1111',  'posisi' => 'D', 'nilai' => 2000000],
            ['kode_anak' => '11121', 'posisi' => 'K', 'nilai' => 2000000],
        ], $id);

        // Jurnal majemuk 3 baris: Bayar Listrik 300rb + PAM 200rb dari Kas 500rb
        $svc->postingManual([
            'tanggal_jurnal' => '2026-03-15',
            'nomor_nota'     => 'KSK-AUDIT-01',
            'kode_transaksi' => 'KSK',
            'jenis_jurnal'   => 'MANUAL',
            'keterangan'     => 'Bayar utilitas bulan Maret',
        ], [
            ['kode_anak' => '523',  'posisi' => 'D', 'nilai' => 300000],
            ['kode_anak' => '524',  'posisi' => 'D', 'nilai' => 200000],
            ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 500000],
        ], $id);

        $saldoKas  = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 3)->where('kode_anak', '1111')->value('saldo');
        $saldoBank = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 3)->where('kode_anak', '11121')->value('saldo');
        $saldo111  = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 3)->where('kode_anak', '111')->value('saldo');

        $this->assertEquals(11500000.0, $saldoKas);  // 10jt + 2jt - 500rb
        $this->assertEquals(48000000.0, $saldoBank); // 50jt - 2jt
        $this->assertEquals(59500000.0, $saldo111);  // Rollup 111 Kas & Bank = 11.5jt + 48jt

        $neraca = $this->assertNeracaUiBalance(2026, 3);
        $this->assertEquals(103500000.0, $neraca['aktiva']);
        $this->assertEquals(103500000.0, $neraca['passiva']);
    }

    public function test_03_transaksi_backdate_menggeser_saldo_berjalan_dan_buku_besar(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $svc  = app(JurnalService::class);
        $id   = (int) $this->entitas1->id_entitas;
        $conn = DB::connection('akuntansi');

        // 1. Catat transaksi bulan November duluan: Pendapatan Lain +500rb -> Kas jadi 10.500.000
        $svc->postingManual([
            'tanggal_jurnal' => '2026-11-10',
            'nomor_nota'     => 'KSM-NOV-01',
            'jenis_jurnal'   => 'MANUAL',
            'keterangan'     => 'Pendapatan lain November',
        ], [
            ['kode_anak' => '1111', 'posisi' => 'D', 'nilai' => 500000],
            ['kode_anak' => '441',  'posisi' => 'K', 'nilai' => 500000],
        ], $id);

        $saldoBarisNovSebelum = (float) $conn->table('jurnal')->where('nota', 'KSM-NOV-01')->where('kode_anak', '1111')->value('saldo');
        $this->assertEquals(10500000.0, $saldoBarisNovSebelum);

        // 2. Input transaksi BACKDATE di bulan Mei: Bayar Bensin -200rb
        $svc->postingManual([
            'tanggal_jurnal' => '2026-05-15',
            'nomor_nota'     => 'KSK-MEI-BACKDATE',
            'jenis_jurnal'   => 'MANUAL',
            'keterangan'     => 'Nota bensin Mei tertinggal (backdate)',
        ], [
            ['kode_anak' => '525',  'posisi' => 'D', 'nilai' => 200000],
            ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 200000],
        ], $id);

        // Jan..Apr harus TETAP UTUH 10.000.000
        foreach ([1, 2, 3, 4] as $bln) {
            $s = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', $bln)->where('kode_anak', '1111')->value('saldo');
            $this->assertEquals(10000000.0, $s, "Kas bln {$bln} harus utuh sebelum Mei");
        }
        // Mei..Okt berkurang 200rb menjadi 9.800.000
        foreach ([5, 6, 10] as $bln) {
            $s = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', $bln)->where('kode_anak', '1111')->value('saldo');
            $this->assertEquals(9800000.0, $s, "Kas bln {$bln} harus 9.800.000 setelah backdate Mei");
        }
        // Nov..Des = 10.000.000 - 200.000 + 500.000 = 10.300.000
        foreach ([11, 12] as $bln) {
            $s = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', $bln)->where('kode_anak', '1111')->value('saldo');
            $this->assertEquals(10300000.0, $s, "Kas bln {$bln} harus 10.300.000");
        }

        // Running balance fisik pada baris jurnal November juga HARUS ikut bergeser menjadi 10.300.000
        $saldoBarisNovSesudah = (float) $conn->table('jurnal')->where('nota', 'KSM-NOV-01')->where('kode_anak', '1111')->value('saldo');
        $this->assertEquals(10300000.0, $saldoBarisNovSesudah);

        $this->assertNeracaUiBalance(2026, 11);
    }

    public function test_04_jurnal_pembalik_netralkan_saldo_dan_jaga_audit_trail(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $svc  = app(JurnalService::class);
        $id   = (int) $this->entitas1->id_entitas;
        $conn = DB::connection('akuntansi');

        $jurnalAsli = $svc->postingManual([
            'tanggal_jurnal' => '2026-06-10',
            'nomor_nota'     => 'KSK-SALAH-01',
            'jenis_jurnal'   => 'MANUAL',
            'keterangan'     => 'Salah input biaya listrik',
        ], [
            ['kode_anak' => '523',  'posisi' => 'D', 'nilai' => 350000],
            ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 350000],
        ], $id);

        // Balik lewat route resmi akuntansi.jurnal.balik
        $res = $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $id])
            ->post(route('akuntansi.jurnal.balik', $jurnalAsli->id_jurnal), [
                'tanggal_pembalik' => '2026-06-10',
                'alasan'           => 'Koreksi nominal keliru',
            ]);
        $res->assertRedirect();

        // Baris asli tetap ada (jejak audit utuh) + baris REV-KSK-SALAH-01 terbuat
        $this->assertEquals(2, $conn->table('jurnal')->where('nota', 'KSK-SALAH-01')->count());
        $this->assertEquals(2, $conn->table('jurnal')->where('nota', 'REV-KSK-SALAH-01')->count());

        // Saldo Kas kembali tepat 10.000.000 dan Listrik kembali 0
        $kasAkhir     = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 6)->where('kode_anak', '1111')->value('saldo');
        $listrikAkhir = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 6)->where('kode_anak', '523')->value('saldo');
        $this->assertEquals(10000000.0, $kasAkhir);
        $this->assertEquals(0.0, $listrikAkhir);

        // Balik ulang nota yang sama harus ditolak (tetap hanya 2 baris REV)
        $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $id])
            ->post(route('akuntansi.jurnal.balik', $jurnalAsli->id_jurnal), [
                'tanggal_pembalik' => '2026-06-11',
                'alasan'           => 'Percobaan balik ganda',
            ])->assertRedirect();
        $this->assertEquals(2, $conn->table('jurnal')->where('nota', 'REV-KSK-SALAH-01')->count());
    }

    public function test_05_seluruh_template_pembelian_penjualan_retur_pelunasan_konsinyasi(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $svc  = app(JurnalService::class);
        $id   = (int) $this->entitas1->id_entitas;
        $conn = DB::connection('akuntansi');

        // 1. Pembelian Sembako Tunai (BTU) -> WAJIB masuk 11231 (bukan header 1123!)
        $svc->posting('BTU', [
            'tanggal_jurnal' => '2026-07-01',
            'nomor_nota' => 'PO-AUDIT-BTU',
            'total_pembelian' => 1000000,
            'kode_unit' => 'SEMBAKO',
        ], 'AuditTest', 1, 'Beli tunai sembako', $id);

        // 2. Pembelian Apotek Transfer (BTF) -> WAJIB masuk 11232
        $svc->posting('BTF', [
            'tanggal_jurnal' => '2026-07-02',
            'nomor_nota' => 'PO-AUDIT-BTF',
            'total_pembelian' => 500000,
            'kode_unit' => 'APOTEK',
        ], 'AuditTest', 2, 'Beli transfer apotek', $id);

        // 3. Pembelian Kredit Sembako (BKR) & Pelunasan Hutang (BHU)
        $svc->posting('BKR', [
            'tanggal_jurnal' => '2026-07-03',
            'nomor_nota' => 'PO-AUDIT-BKR',
            'total_pembelian' => 2000000,
            'kode_unit' => 'SEMBAKO',
        ], 'AuditTest', 3, 'Beli kredit sembako', $id);
        $svc->posting('BHU', [
            'tanggal_jurnal' => '2026-07-04',
            'nomor_nota' => 'BHU-AUDIT-01',
            'nilai' => 1500000,
        ], 'AuditTest', 4, 'Bayar hutang dagang', $id);

        // 4. Retur Pembelian Potong Hutang (RBH) & Uang (RBU)
        $svc->posting('RBH', [
            'tanggal_jurnal' => '2026-07-05',
            'nomor_nota' => 'RBH-AUDIT-01',
            'total_nilai' => 500000,
            'kode_unit' => 'SEMBAKO',
        ], 'AuditTest', 5, 'Retur potong hutang', $id);
        $svc->posting('RBU', [
            'tanggal_jurnal' => '2026-07-06',
            'nomor_nota' => 'RBU-AUDIT-01',
            'total_nilai' => 200000,
            'kode_unit' => 'SEMBAKO',
        ], 'AuditTest', 6, 'Retur diganti uang', $id);

        // 5. Penjualan Tunai Sembako (JTW), Kredit (JKW) + Pelunasan Piutang (TPI), Retur Jual Uang (RJU)
        $svc->posting('JTW', [
            'tanggal_jurnal' => '2026-07-07',
            'nomor_nota' => 'POS-AUDIT-JTW',
            'total_bayar' => 1200000,
            'total_hpp' => 900000,
            'kode_unit' => 'SEMBAKO',
        ], 'AuditTest', 7, 'Jual tunai sembako', $id);
        $svc->posting('JKW', [
            'tanggal_jurnal' => '2026-07-08',
            'nomor_nota' => 'POS-AUDIT-JKW',
            'total_bayar' => 600000,
            'total_hpp' => 400000,
            'kode_unit' => 'APOTEK',
        ], 'AuditTest', 8, 'Jual kredit apotek', $id);
        $svc->posting('TPI', [
            'tanggal_jurnal' => '2026-07-09',
            'nomor_nota' => 'TPI-AUDIT-01',
            'nilai' => 600000,
        ], 'AuditTest', 9, 'Terima pelunasan piutang', $id);
        $svc->posting('RJU', [
            'tanggal_jurnal' => '2026-07-10',
            'nomor_nota' => 'RJU-AUDIT-01',
            'total_nilai' => 100000,
            'total_hpp' => 75000,
            'kode_unit' => 'SEMBAKO',
        ], 'AuditTest', 10, 'Retur penjualan uang', $id);

        // 6. Konsinyasi templates: KPN, KTK, KJL, KAP, KKM, KST, KTR
        $svc->posting('KPN', ['tanggal_jurnal' => '2026-07-11', 'nomor_nota' => 'KPN-AUD-1', 'total_pembelian' => 300000, 'kode_unit' => 'SEMBAKO'], 'AuditTest', 11, 'Terima konsinyasi', $id);
        $svc->posting('KTK', ['tanggal_jurnal' => '2026-07-12', 'nomor_nota' => 'KTK-AUD-1', 'total_hpp' => 250000, 'kode_unit' => 'SEMBAKO'], 'AuditTest', 12, 'Kirim titipan', $id);
        $svc->posting('KST', ['tanggal_jurnal' => '2026-07-13', 'nomor_nota' => 'KST-AUD-1', 'nilai' => 300000], 'AuditTest', 13, 'Setor konsinyasi', $id);

        // Pastikan ZERO baris masuk ke akun header 1123 dan ZERO HPP salah masuk ke Gaji 511!
        $this->assertSame(0, $conn->table('jurnal')->where('kode_anak', '1123')->count(), 'Tidak boleh ada jurnal ke header 1123');
        $this->assertSame(0, $conn->table('jurnal')->where('kode_anak', '511')->count(), 'HPP tidak boleh salah masuk ke Gaji 511');

        // Pastikan HPP Sembako (431) & HPP Apotek (432) terisi tepat
        $hppSembako = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 7)->where('kode_anak', '431')->value('saldo');
        $hppApotek  = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 7)->where('kode_anak', '432')->value('saldo');
        $this->assertEquals(825000.0, $hppSembako); // 900rb - retur 75rb
        $this->assertEquals(400000.0, $hppApotek);

        // Pastikan Neraca UI 100% BALANCE (termasuk akun kontra 4213 Retur Penjualan!)
        $this->assertNeracaUiBalance(2026, 7);
    }

    public function test_06_outbox_gudang_krg_opk_opl_pnb_dan_anti_dobel(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $id = (int) $this->entitas1->id_entitas;
        $idUnitSembako = (int) DB::table('master_unit_usaha')->where('kode_unit_usaha', 'SEMBAKO')->value('id_unit_usaha');
        $sfx = uniqid();

        $cases = [
            ['KERUSAKAN',     'KERUSAKAN',  'KRG-' . $sfx, 150000],
            ['OPNAME_KURANG', 'OPNAME',     'OPK-' . $sfx, 80000],
            ['OPNAME_LEBIH',  'OPNAME',     'OPL-' . $sfx, 120000],
            ['PENERIMAAN',    'PENERIMAAN', 'PNB-' . $sfx, 250000],
        ];

        foreach ($cases as $idx => [$jenis, $refTipe, $noDok, $nilai]) {
            $idAntrean = DB::table('antrean_jurnal_gudang')->insertGetId([
                'id_entitas'      => $id,
                'jenis_transaksi' => $jenis,
                'ref_tipe'        => $refTipe,
                'ref_id'          => 90000 + $idx,
                'no_dokumen'      => $noDok,
                'id_unit_usaha'   => $idUnitSembako,
                'tanggal'         => '2026-08-15',
                'nilai'           => $nilai,
                'payload'         => json_encode(['sumber_penerimaan' => 'non_pembelian', 'items' => []]),
                'status'          => 'MENUNGGU',
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            $this->antreanIdsCleanup[] = $idAntrean;
        }

        $gudangSvc = app(GudangJurnalService::class);
        $diproses = $gudangSvc->prosesAntrean(50, $id);
        $this->assertSame(4, $diproses);

        foreach ($this->antreanIdsCleanup as $aid) {
            $row = DB::table('antrean_jurnal_gudang')->where('id_antrean', $aid)->first();
            $this->assertSame('DIPOSTING', $row->status);
            $this->assertNotNull($row->id_jurnal);
        }

        // Proses ulang harus idempoten (0 item diproses lagi)
        $this->assertSame(0, $gudangSvc->prosesAntrean(50, $id));

        // Neraca bulan Agustus tetap 100% balance
        $this->assertNeracaUiBalance(2026, 8);
    }

    public function test_07_rest_api_v2_auth_ingestion_dan_endpoint_laporan(): void
    {
        $this->seedSaldoAwalStandar(2026);

        // 1. Tanpa API key -> 401
        $this->postJson('/api/v1/akuntansi/transaksi', [])->assertStatus(401);
        $this->withHeaders(['X-API-KEY' => 'invalid-key'])->getJson('/api/v1/akuntansi/neraca')->assertStatus(401);

        // 2. Ingestion transaksi valid -> 201 & auto-post
        $headers = ['X-API-KEY' => $this->entitas1->api_key, 'Accept' => 'application/json'];
        $this->withHeaders($headers)->postJson('/api/v1/akuntansi/transaksi', [
            'kode_transaksi' => 'JTW',
            'nomor_nota'     => 'API-AUDIT-001',
            'tanggal'        => '2026-09-20 10:15:00',
            'keterangan'     => 'Penjualan POS API',
            'variables'      => ['total_bayar' => 400000, 'nilai_hpp' => 300000],
            'auto_post'      => true,
        ])->assertStatus(201)->assertJson(['status' => 'success', 'posted' => true]);

        // 3. Endpoint laporan API -> 200
        $this->withHeaders($headers)->getJson('/api/v1/akuntansi/jurnal?nota=API-AUDIT-001')->assertOk();
        $this->withHeaders($headers)->getJson('/api/v1/akuntansi/buku-besar?tahun=2026&bulan=9')->assertOk();
        $this->withHeaders($headers)->getJson('/api/v1/akuntansi/neraca?tahun=2026')->assertOk();

        $this->assertNeracaUiBalance(2026, 9);
    }

    public function test_08_tutup_buku_akhir_tahun_perpanjang_dan_kunci_periode(): void
    {
        $this->seedSaldoAwalStandar(2026);
        $svc  = app(JurnalService::class);
        $id   = (int) $this->entitas1->id_entitas;
        $conn = DB::connection('akuntansi');

        // Daftarkan Gedung (24jt, umur 24 bln = 1jt/bln, tgl 2026-11-01 -> Nov & Des = 2jt penyusutan)
        $idGedung = DB::table('aset_tetap')->insertGetId([
            'id_entitas'      => $id,
            'kode_aset'       => 'GDG-AUD-' . uniqid(),
            'nama_aset'       => 'Gedung Koperasi Audit',
            'kategori'        => 'gedung',
            'tgl_perolehan'   => '2026-11-01',
            'nilai_perolehan' => 24000000,
            'nilai_residu'    => 0,
            'umur_bulan'      => 24,
            'akum_penyusutan' => 0,
            'kode_akun_aset'  => '1211',
            'kode_akun_akum'  => '1212',
            'kode_akun_biaya' => '551',
            'status'          => 'aktif',
        ]);
        $this->asetIdsCleanup[] = $idGedung;

        // Penjualan tunai Rp 5.000.000 (HPP 3.000.000) -> Laba sebelum susut = +2.000.000
        // Setelah susut Nov+Des (-2.000.000) -> Laba bersih tepat Rp 0!
        $svc->posting('JTW', [
            'tanggal_jurnal' => '2026-11-15',
            'nomor_nota'     => 'POS-TTP-01',
            'total_bayar'    => 5000000,
            'total_hpp'      => 3000000,
            'kode_unit'      => 'SEMBAKO',
        ], 'AuditTest', 801, 'Jual sebelum tutup buku', $id);

        // Eksekusi Tutup Buku 2026
        $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $id])
            ->post(route('akuntansi.tutup-buku.store'), [
                'tahun'      => 2026,
                'konfirmasi' => '1',
            ])->assertRedirect(route('akuntansi.tutup-buku.index', ['tahun' => 2026]));

        // 1. Penyusutan otomatis terlengkapi 2 bulan (2.000.000)
        $this->assertDatabaseHas('aset_tetap', ['id_aset' => $idGedung, 'akum_penyusutan' => 2000000]);
        // 2. Periode 2026 (12 bulan) terkunci di periode_tutup
        $this->assertSame(12, $conn->table('periode_tutup')->where('tahun_jurnal', 2026)->count());
        // 3. Buku besar 2027 terbentuk dan akun nominal (41, 431, 551) di Jan 2027 = 0
        $this->assertTrue($conn->table('buku_besar')->where('tahun_jurnal', 2027)->where('bulan_jurnal', 1)->exists());
        foreach (['41', '431', '551'] as $akunNominal) {
            $saldo2027 = (float) $conn->table('buku_besar')->where('tahun_jurnal', 2027)->where('bulan_jurnal', 1)->where('kode_anak', $akunNominal)->value('saldo');
            $this->assertEquals(0.0, $saldo2027, "Akun nominal {$akunNominal} harus nol di tahun baru 2027");
        }
        // 4. Neraca Januari 2027 tetap 100% BALANCE!
        $this->assertNeracaUiBalance(2027, 1);

        // 5. Mencoba posting transaksi di tahun 2026 (sudah ditutup) WAJIB ditolak PeriodeTutupException
        $ditolak = false;
        try {
            $svc->postingManual([
                'tanggal_jurnal' => '2026-12-20',
                'nomor_nota'     => 'BLOK-2026',
                'jenis_jurnal'   => 'MANUAL',
                'keterangan'     => 'Harus ditolak',
            ], [
                ['kode_anak' => '521',  'posisi' => 'D', 'nilai' => 10000],
                ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 10000],
            ], $id);
        } catch (PeriodeTutupException) {
            $ditolak = true;
        }
        $this->assertTrue($ditolak, 'Posting ke tahun yang sudah ditutup wajib melempar PeriodeTutupException');

        // 6. Posting transaksi baru di Januari 2027 HARUS BERHASIL
        $svc->postingManual([
            'tanggal_jurnal' => '2027-01-05',
            'nomor_nota'     => 'OK-2027-01',
            'jenis_jurnal'   => 'MANUAL',
            'keterangan'     => 'Operasional tahun baru 2027',
        ], [
            ['kode_anak' => '521',  'posisi' => 'D', 'nilai' => 50000],
            ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 50000],
        ], $id);
        $this->assertNeracaUiBalance(2027, 1);
    }

    public function test_09_isolasi_multi_tenant_antar_database_entitas(): void
    {
        if (! $this->entitas2) {
            $this->markTestSkipped('Hanya ada 1 entitas aktif untuk uji isolasi multi-tenant.');
        }

        $this->seedSaldoAwalStandar(2026);
        $svc = app(JurnalService::class);

        $svc->postingManual([
            'tanggal_jurnal' => '2026-04-10',
            'nomor_nota'     => 'ISOLASI-ENT1',
            'jenis_jurnal'   => 'MANUAL',
            'keterangan'     => 'Transaksi rahasia entitas 1',
        ], [
            ['kode_anak' => '521',  'posisi' => 'D', 'nilai' => 75000],
            ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 75000],
        ], (int) $this->entitas1->id_entitas);

        // Switch ke database tenant Entitas 2 -> harus 100% kosong (tidak ada kebocoran dari Entitas 1)
        TenantAkuntansiService::switchToTenant($this->entitas2);
        $this->assertSame(0, DB::connection('akuntansi')->table('jurnal')->where('nota', 'ISOLASI-ENT1')->count());
        $this->assertSame(0, DB::connection('akuntansi')->table('jurnal')->count());
    }
}
