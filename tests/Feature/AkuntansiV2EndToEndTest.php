<?php

namespace Tests\Feature;

use App\Models\Tenant\Entitas;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AkuntansiV2EndToEndTest extends TestCase
{
    protected Entitas $entitas;
    protected string $apiKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entitas = Entitas::where('is_active', 1)->first() 
            ?? Entitas::first();

        // Pastikan database fisik tenant terisolasi siap
        \App\Services\TenantAkuntansiService::provisionTenantDatabase($this->entitas);
        \App\Services\TenantAkuntansiService::switchToTenant($this->entitas);

        $this->apiKey = $this->entitas->api_key 
            ?? 'kdmp_key_test_' . $this->entitas->id_entitas;

        // Bersihkan data jurnal, buku besar, neraca, dan periode tutup agar steril di database tenant
        DB::connection('akuntansi')->table('jurnal')->where('id_entitas', $this->entitas->id_entitas)->delete();
        DB::connection('akuntansi')->table('buku_besar')->where('id_entitas', $this->entitas->id_entitas)->delete();
        DB::connection('akuntansi')->table('neraca')->where('id_entitas', $this->entitas->id_entitas)->delete();
        DB::connection('akuntansi')->table('periode_tutup')->delete();
    }

    /**
     * Uji 1: Inisialisasi dan Input Saldo Awal Tahun 2026 (SP sp_input_saldo_awal_v2)
     */
    public function test_input_saldo_awal_dan_distribusi_12_bulan(): void
    {
        $idEntitas = $this->entitas->id_entitas;
        $tahun = 2026;

        // 1. Kas (1111): Debet Rp 10.000.000
        DB::connection('akuntansi')->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '1111', 10000000, 0, 'Saldo Awal Kas']);

        // 2. Bank A (11121): Debet Rp 50.000.000
        DB::connection('akuntansi')->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '11121', 50000000, 0, 'Saldo Awal Bank A']);

        // 3. Persediaan Sembako (11231): Debet Rp 20.000.000
        DB::connection('akuntansi')->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '11231', 20000000, 0, 'Saldo Awal Stok']);

        // 4. Modal Awal (31): Kredit Rp 80.000.000
        DB::connection('akuntansi')->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '31', 0, 80000000, 'Saldo Awal Modal']);

        // Verifikasi tabel jurnal memiliki 4 baris saldo awal bulan Januari (nota SA-202601)
        $countJurnal = DB::connection('akuntansi')->table('jurnal')
            ->where('id_entitas', $idEntitas)
            ->where('nota', 'SA-202601')
            ->count();
        $this->assertEquals(4, $countJurnal, 'Harus ada 4 baris saldo awal di jurnal (SA-202601)');

        // Verifikasi tabel buku besar memiliki 12 bulan fisik penuh
        $bbKas = DB::connection('akuntansi')->table('buku_besar')
            ->where('id_entitas', $idEntitas)
            ->where('tahun_jurnal', $tahun)
            ->where('kode_anak', '1111')
            ->get();
        $this->assertCount(12, $bbKas, 'Buku besar Kas harus terpopulasi 12 bulan penuh');
        foreach ($bbKas as $bb) {
            $this->assertEquals(10000000, (float) $bb->saldo, "Saldo Kas bulan {$bb->bulan_jurnal} harus 10jt");
        }

        // Verifikasi Rollup ke Akun Induk Kas & Bank (111) dan Aktiva Lancar (11)
        $bbInduk = DB::connection('akuntansi')->table('buku_besar')
            ->where('id_entitas', $idEntitas)
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', 1)
            ->where('kode_anak', '111') // Kas & Bank (10jt Kas + 50jt Bank = 60jt)
            ->first();
        $this->assertNotNull($bbInduk);
        $this->assertEquals(60000000, (float) $bbInduk->saldo, 'Rollup Kas & Bank harus 60jt');
    }

    /**
     * Uji 2: Ingestion Transaksi POS Kasir via REST API (POST /api/v1/akuntansi/transaksi)
     */
    public function test_api_ingestion_transaksi_kasir_dan_posting_otomatis(): void
    {
        // Siapkan saldo awal terlebih dahulu
        $this->test_input_saldo_awal_dan_distribusi_12_bulan();

        $payload = [
            'kode_transaksi' => 'JTW',
            'nomor_nota'     => 'POS-20261122-001',
            'tanggal'        => '2026-11-22 14:30:00',
            'keterangan'     => 'Penjualan tunai kasir sembako',
            'variables'      => [
                'total_bayar' => 200000,
                'nilai_hpp'   => 150000,
            ],
            'auto_post'      => true,
        ];

        $response = $this->withHeaders([
            'X-API-KEY' => $this->apiKey,
            'Accept'    => 'application/json',
        ])->postJson('/api/v1/akuntansi/transaksi', $payload);

        $response->assertStatus(201);
        $response->assertJson([
            'status'     => 'success',
            'nomor_nota' => 'POS-20261122-001',
            'posted'     => true,
        ]);

        // Verifikasi 4 baris jurnal tercipta dan status_posting = 1
        $jurnalRows = DB::connection('akuntansi')->table('jurnal')
            ->where('id_entitas', $this->entitas->id_entitas)
            ->where('nota', 'POS-20261122-001')
            ->get();
        $this->assertCount(4, $jurnalRows, 'Harus ada 4 baris jurnal (Kas, Pendapatan, HPP, Persediaan)');

        foreach ($jurnalRows as $j) {
            $this->assertEquals(1, $j->status_posting, 'Baris jurnal harus sudah terposting');
        }

        // Verifikasi running balance Kas (1111): 10.000.000 + 200.000 = 10.200.000
        $jurnalKas = $jurnalRows->firstWhere('kode_anak', '1111');
        $this->assertNotNull($jurnalKas);
        $this->assertEquals(10200000, (float) $jurnalKas->saldo, 'Saldo Kas harus menjadi 10.200.000');

        // Verifikasi running balance Persediaan Sembako (11231): 20.000.000 - 150.000 = 19.850.000
        $jurnalStok = $jurnalRows->firstWhere('kode_anak', '11231');
        $this->assertNotNull($jurnalStok);
        $this->assertEquals(19850000, (float) $jurnalStok->saldo, 'Saldo Persediaan harus berkurang jadi 19.850.000');
    }

    /**
     * Uji 3: Verifikasi Integritas Laporan Keuangan Instan (Neraca & Laba Rugi 100% Balance)
     */
    public function test_laporan_keuangan_balance_dan_laba_rugi(): void
    {
        // Jalankan transaksi di atas
        $this->test_api_ingestion_transaksi_kasir_dan_posting_otomatis();

        $idEntitas = $this->entitas->id_entitas;
        $tahun = 2026;
        $bulan = 11; // November

        // 1. Ambil Buku Besar Bulan November untuk seluruh akun anak (T)
        $bbAnak = DB::connection('akuntansi')->table('buku_besar as bb')
            ->join('master_coa as c', 'c.kode_anak', '=', 'bb.kode_anak')
            ->where('bb.id_entitas', $idEntitas)
            ->where('bb.tahun_jurnal', $tahun)
            ->where('bb.bulan_jurnal', $bulan)
            ->where('c.is_transaction', 'T')
            ->select('bb.*', 'c.kelompok', 'c.posisi_normal')
            ->get();

        $totalDebet = 0;
        $totalKredit = 0;

        foreach ($bbAnak as $row) {
            if ($row->posisi_normal === 'D') {
                $totalDebet += (float) $row->saldo;
            } else {
                $totalKredit += (float) $row->saldo;
            }
        }

        // Trial Balance: Total Debet harus sama persis dengan Total Kredit
        $this->assertEquals(
            $totalDebet,
            $totalKredit,
            "Neraca Saldo Trial Balance harus 100% BALANCE (Debet: {$totalDebet}, Kredit: {$totalKredit})"
        );

        // 2. Verifikasi Laba Rugi: Pendapatan (200.000) - HPP (150.000) = 50.000
        $pendapatan = (float) DB::connection('akuntansi')->table('buku_besar')
            ->where('id_entitas', $idEntitas)
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', $bulan)
            ->where('kode_anak', '41')
            ->value('saldo');

        $hpp = (float) DB::connection('akuntansi')->table('buku_besar')
            ->where('id_entitas', $idEntitas)
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', $bulan)
            ->where('kode_anak', '431')
            ->value('saldo');

        $labaBersih = $pendapatan - $hpp;
        $this->assertEquals(50000, $labaBersih, 'Laba bersih harus Rp 50.000');

        // 3. Verifikasi Neraca Fisik:
        // Aktiva: Kas (10.2jt) + Bank (50jt) + Persediaan (19.85jt) = 80.050.000
        // Kewajiban: 0
        // Modal: Modal Awal (80jt) + Laba Berjalan (50rb) = 80.050.000
        $kas = (float) DB::connection('akuntansi')->table('buku_besar')->where('id_entitas', $idEntitas)->where('tahun_jurnal', $tahun)->where('bulan_jurnal', $bulan)->where('kode_anak', '1111')->value('saldo');
        $bank = (float) DB::connection('akuntansi')->table('buku_besar')->where('id_entitas', $idEntitas)->where('tahun_jurnal', $tahun)->where('bulan_jurnal', $bulan)->where('kode_anak', '11121')->value('saldo');
        $stok = (float) DB::connection('akuntansi')->table('buku_besar')->where('id_entitas', $idEntitas)->where('tahun_jurnal', $tahun)->where('bulan_jurnal', $bulan)->where('kode_anak', '11231')->value('saldo');

        $totalAktiva = $kas + $bank + $stok;
        $modalAwal = (float) DB::connection('akuntansi')->table('buku_besar')->where('id_entitas', $idEntitas)->where('tahun_jurnal', $tahun)->where('bulan_jurnal', $bulan)->where('kode_anak', '31')->value('saldo');
        $totalModalPasiva = $modalAwal + $labaBersih;

        $this->assertEquals(80050000, $totalAktiva, 'Total Aktiva harus Rp 80.050.000');
        $this->assertEquals(80050000, $totalModalPasiva, 'Total Pasiva + Laba harus Rp 80.050.000');
        $this->assertEquals($totalAktiva, $totalModalPasiva, 'Neraca Aktiva = Pasiva 100% BALANCE!');
    }

    /**
     * Uji 4: Query Laporan Akuntansi via API Endpoint (Jurnal, Buku Besar, Neraca)
     */
    public function test_api_query_laporan_jurnal_buku_besar_dan_neraca(): void
    {
        $this->test_api_ingestion_transaksi_kasir_dan_posting_otomatis();

        // 1. GET /api/v1/akuntansi/jurnal
        $resJurnal = $this->withHeaders([
            'X-API-KEY' => $this->apiKey,
            'Accept'    => 'application/json',
        ])->getJson('/api/v1/akuntansi/jurnal?nota=POS-20261122-001');

        $resJurnal->assertStatus(200);
        $resJurnal->assertJsonPath('status', 'success');
        $this->assertCount(4, $resJurnal->json('data.data'));

        // 2. GET /api/v1/akuntansi/buku-besar?tahun=2026&bulan=11
        $resBB = $this->withHeaders([
            'X-API-KEY' => $this->apiKey,
            'Accept'    => 'application/json',
        ])->getJson('/api/v1/akuntansi/buku-besar?tahun=2026&bulan=11');

        $resBB->assertStatus(200);
        $resBB->assertJsonPath('status', 'success');
        $this->assertNotEmpty($resBB->json('data'));

        // 3. GET /api/v1/akuntansi/neraca?tahun=2026
        $resNeraca = $this->withHeaders([
            'X-API-KEY' => $this->apiKey,
            'Accept'    => 'application/json',
        ])->getJson('/api/v1/akuntansi/neraca?tahun=2026');

        $resNeraca->assertStatus(200);
        $resNeraca->assertJsonPath('status', 'success');
        $this->assertNotEmpty($resNeraca->json('data'));
    }
}
