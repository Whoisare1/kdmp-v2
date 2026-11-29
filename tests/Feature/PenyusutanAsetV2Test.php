<?php

namespace Tests\Feature;

use App\Models\Master\AsetTetap;
use App\Models\Pengguna;
use App\Models\Tenant\Entitas;
use App\Services\Finance\PenyusutanAsetService;
use App\Services\TenantAkuntansiService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PenyusutanAsetV2Test extends TestCase
{
    protected Entitas $entitas;
    protected ?Pengguna $akuntan = null;
    protected array $asetIdsDibuat = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->entitas = Entitas::where('is_active', 1)->first() ?? Entitas::firstOrFail();

        TenantAkuntansiService::provisionTenantDatabase($this->entitas);
        TenantAkuntansiService::switchToTenant($this->entitas);

        app()->instance('entitas_aktif', $this->entitas->id_entitas);
        app()->instance('koperasi_aktif', $this->entitas->id_entitas);

        // Bersihkan tabel akuntansi tenant agar pengujian steril
        $connAcc = DB::connection('akuntansi');
        $connAcc->table('periode_tutup')->delete();
        $connAcc->table('jurnal')->where('id_entitas', $this->entitas->id_entitas)->delete();
        $connAcc->table('buku_besar')->where('id_entitas', $this->entitas->id_entitas)->delete();
        $connAcc->table('neraca')->where('id_entitas', $this->entitas->id_entitas)->delete();

        $this->akuntan = Pengguna::withoutGlobalScopes()
            ->where('id_entitas', $this->entitas->id_entitas)
            ->whereHas('peran', fn ($q) => $q->where('kode', 'akuntan'))
            ->first()
            ?? Pengguna::withoutGlobalScopes()
                ->whereNull('id_entitas')
                ->first();

        if (! $this->akuntan) {
            $this->akuntan = Pengguna::updateOrCreate(
                ['email' => 'akuntan.penyusutan@kdmp.test'],
                [
                    'nama'       => 'Akuntan Penyusutan V2',
                    'password'   => bcrypt('password'),
                    'id_entitas' => $this->entitas->id_entitas,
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
        if (! empty($this->asetIdsDibuat)) {
            DB::table('aset_tetap')->whereIn('id_aset', $this->asetIdsDibuat)->delete();
        }

        parent::tearDown();
    }

    public function test_penyusutan_otomatis_v2_idempoten_dan_neraca_balance(): void
    {
        $idEntitas = (int) $this->entitas->id_entitas;
        $tahun     = 2026;
        $connAcc   = DB::connection('akuntansi');

        // Pastikan COA Biaya Penyusutan V2 (55, 551, 552, 553) otomatis tersedia di tenant
        $this->assertTrue($connAcc->table('master_coa')->where('kode_anak', '551')->exists());
        $this->assertTrue($connAcc->table('master_coa')->where('kode_anak', '552')->exists());
        $this->assertTrue($connAcc->table('master_coa')->where('kode_anak', '553')->exists());

        // 1. Saldo awal balance: Komputer (1214) = 1.200.000, Tanah (1213) = 50.000.000, Modal (31) = 51.200.000
        $connAcc->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '1214', 1200000, 0, 'Saldo Awal Komputer']);
        $connAcc->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '1213', 50000000, 0, 'Saldo Awal Tanah']);
        $connAcc->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '31', 0, 51200000, 'Saldo Awal Modal']);

        // 2. Daftarkan 2 aset: Tanah (tidak disusutkan) & Komputer (1.2jt - residu 200rb / 2 bln = 500rb/bln)
        $sfx = uniqid();
        $idTanah = DB::table('aset_tetap')->insertGetId([
            'id_entitas'      => $idEntitas,
            'kode_aset'       => 'TNH-V2-' . $sfx,
            'nama_aset'       => 'Tanah Gudang V2',
            'kategori'        => 'tanah',
            'tgl_perolehan'   => '2026-10-01',
            'nilai_perolehan' => 50000000,
            'nilai_residu'    => 0,
            'umur_bulan'      => 0,
            'akum_penyusutan' => 0,
            'kode_akun_aset'  => '1213',
            'kode_akun_akum'  => null,
            'kode_akun_biaya' => null,
            'status'          => 'aktif',
        ]);
        $idKomputer = DB::table('aset_tetap')->insertGetId([
            'id_entitas'      => $idEntitas,
            'kode_aset'       => 'KMP-V2-' . $sfx,
            'nama_aset'       => 'Komputer Kasir V2',
            'kategori'        => 'peralatan',
            'tgl_perolehan'   => '2026-10-05',
            'nilai_perolehan' => 1200000,
            'nilai_residu'    => 200000,
            'umur_bulan'      => 2,
            'akum_penyusutan' => 0,
            'kode_akun_aset'  => '1214',
            'kode_akun_akum'  => '1215',
            'kode_akun_biaya' => '552',
            'status'          => 'aktif',
        ]);
        $this->asetIdsDibuat = [$idTanah, $idKomputer];

        // 3. Jalankan Artisan command otomatis untuk periode Oktober 2026
        $this->artisan('akuntansi:proses-penyusutan', [
            '--tahun'   => 2026,
            '--bulan'   => 10,
            '--entitas' => $idEntitas,
        ])->assertExitCode(0);

        $notaOkt = PenyusutanAsetService::formatNota($idKomputer, 2026, 10);
        $this->assertEquals(2, $connAcc->table('jurnal')->where('nota', $notaOkt)->where('status_posting', 1)->count());
        $this->assertDatabaseHas('aset_tetap', [
            'id_aset'         => $idKomputer,
            'akum_penyusutan' => 500000,
            'status'          => 'aktif',
        ]);
        $this->assertDatabaseHas('aset_tetap', [
            'id_aset'         => $idTanah,
            'akum_penyusutan' => 0,
            'status'          => 'aktif',
        ]);

        // 4. Jalankan ulang periode yang sama -> harus idempoten (tidak menggandakan jurnal/akumulasi)
        $this->artisan('akuntansi:proses-penyusutan', [
            '--tahun'   => 2026,
            '--bulan'   => 10,
            '--entitas' => $idEntitas,
        ])->assertExitCode(0);

        $this->assertEquals(2, $connAcc->table('jurnal')->where('nota', $notaOkt)->count());
        $this->assertDatabaseHas('aset_tetap', [
            'id_aset'         => $idKomputer,
            'akum_penyusutan' => 500000,
            'status'          => 'aktif',
        ]);

        // 5. Jalankan catch-up sampai Desember 2026 -> November menyusutkan 500rb lagi & status jadi habis_susut; Desember tidak menyusut lagi
        $this->artisan('akuntansi:proses-penyusutan', [
            '--tahun'    => 2026,
            '--bulan'    => 12,
            '--entitas'  => $idEntitas,
            '--catch-up' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('aset_tetap', [
            'id_aset'         => $idKomputer,
            'akum_penyusutan' => 1000000,
            'status'          => 'habis_susut',
        ]);

        // Cek buku_besar Desember: 1215 (Akum. Komputer) = 1.000.000, 552 (Biaya Penyusutan Komputer) = 1.000.000, 12 (Aktiva Tetap net) = 50.200.000
        $bbAkum  = (float) $connAcc->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 12)->where('kode_anak', '1215')->value('saldo');
        $bbBiaya = (float) $connAcc->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 12)->where('kode_anak', '552')->value('saldo');
        $bbIndukAktivaTetap = (float) $connAcc->table('buku_besar')->where('tahun_jurnal', 2026)->where('bulan_jurnal', 12)->where('kode_anak', '12')->value('saldo');

        $this->assertEquals(1000000.0, $bbAkum);
        $this->assertEquals(1000000.0, $bbBiaya);
        $this->assertEquals(50200000.0, $bbIndukAktivaTetap);

        // 6. Verifikasi Laporan Neraca 100% BALANCE (akun kontra 1215 mengurangi Aktiva sehingga 50.200.000 = Modal 51.200.000 - Rugi 1.000.000)
        $this->assertNotNull($this->akuntan, 'Pengguna akuntan/superadmin harus tersedia untuk verifikasi UI Neraca');

        $res = $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $idEntitas])
            ->get(route('akuntansi.laporan.neraca', ['tahun' => 2026, 'bulan' => 12]));

        $res->assertOk();
        $res->assertViewHas('isBalance', true);
        $res->assertViewHas('totalAktiva', 50200000.0);
        $res->assertViewHas('totalPassiva', 50200000.0);

        // 6b. Verifikasi form Tambah Aset Tetap menampilkan akun COA V2 (aset, akumulasi kontra, biaya penyusutan 55x)
        $formRes = $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $idEntitas])
            ->get(route('akuntansi.aset-tetap.create'));

        $formRes->assertOk()
            ->assertSee('value="1211"', false)
            ->assertSee('value="1214"', false)
            ->assertSee('value="1212"', false)
            ->assertSee('value="1215"', false)
            ->assertSee('value="551"', false)
            ->assertSee('value="552"', false);

        // 7. Pastikan aset tanah (belum disusutkan) tidak ikut terkunci oleh jurnal penyusutan aset komputer
        $tanahModel = AsetTetap::withoutGlobalScopes()->findOrFail($idTanah);
        $kompModel  = AsetTetap::withoutGlobalScopes()->findOrFail($idKomputer);
        $this->assertFalse($tanahModel->sudahDisusutkan());
        $this->assertTrue($kompModel->sudahDisusutkan());
    }

    public function test_tutup_buku_otomatis_melengkapi_penyusutan_aset_sebelum_jurnal_penutup(): void
    {
        $idEntitas = (int) $this->entitas->id_entitas;
        $tahun     = 2026;
        $connAcc   = DB::connection('akuntansi');

        $connAcc->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '1216', 2400000, 0, 'Saldo Awal Kendaraan']);
        $connAcc->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, $tahun, '31', 0, 2400000, 'Saldo Awal Modal']);

        // Kendaraan diperoleh Nov 2026: (2.400.000 - 0) / 12 bln = 200.000/bln -> Nov + Des = 400.000
        $idKendaraan = DB::table('aset_tetap')->insertGetId([
            'id_entitas'      => $idEntitas,
            'kode_aset'       => 'KND-V2-' . uniqid(),
            'nama_aset'       => 'Motor Operasional V2',
            'kategori'        => 'kendaraan',
            'tgl_perolehan'   => '2026-11-10',
            'nilai_perolehan' => 2400000,
            'nilai_residu'    => 0,
            'umur_bulan'      => 12,
            'akum_penyusutan' => 0,
            'kode_akun_aset'  => '1216',
            'kode_akun_akum'  => '1217',
            'kode_akun_biaya' => '553',
            'status'          => 'aktif',
        ]);
        $this->asetIdsDibuat[] = $idKendaraan;

        $this->assertNotNull($this->akuntan);

        $res = $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $idEntitas])
            ->post(route('akuntansi.tutup-buku.store'), [
                'tahun'      => $tahun,
                'konfirmasi' => '1',
            ]);

        $res->assertRedirect(route('akuntansi.tutup-buku.index', ['tahun' => $tahun]));

        // Nov & Des otomatis tersusutkan 2 x 200.000 = 400.000 sebelum jurnal penutup TTP-2026 dibuat
        $this->assertDatabaseHas('aset_tetap', [
            'id_aset'         => $idKendaraan,
            'akum_penyusutan' => 400000,
            'status'          => 'aktif',
        ]);

        // Jurnal penutup TTP-2026 tercatat dan saldo Modal (31) berkurang 400.000 menjadi 2.000.000
        $this->assertTrue($connAcc->table('jurnal')->where('nota', 'TTP-2026')->exists());
        $modalAkhir = (float) $connAcc->table('buku_besar')
            ->where('tahun_jurnal', 2026)
            ->where('bulan_jurnal', 12)
            ->where('kode_anak', '31')
            ->value('saldo');
        $this->assertEquals(2000000.0, $modalAkhir);
    }

    public function test_opsi_a_otomatis_daftar_aset_dari_saldo_awal_kas_keluar_dan_lepas_saat_jurnal_balik(): void
    {
        $idEntitas = (int) $this->entitas->id_entitas;
        $service   = app(PenyusutanAsetService::class);
        $tahun     = 2026;

        // 1. Saldo Awal: Komputer (1214) = 6.000.000 (umur 24 bln) + Akum. Awal (1215) = 1.000.000 + Tanah (1213) = 40.000.000
        $jmlSa = $service->sinkronDariSaldoAwal($idEntitas, $tahun, [
            ['kode_anak' => '1214', 'posisi' => 'D', 'nilai' => 6000000, 'umur_bulan' => 24, 'nilai_residu' => 0],
            ['kode_anak' => '1213', 'posisi' => 'D', 'nilai' => 40000000],
            ['kode_anak' => '1215', 'posisi' => 'K', 'nilai' => 1000000],
            ['kode_anak' => '31',   'posisi' => 'K', 'nilai' => 45000000],
        ]);
        $this->assertSame(2, $jmlSa);

        $asetSaKomp = AsetTetap::withoutGlobalScopes()
            ->where('id_entitas', $idEntitas)
            ->where('kode_aset', "SA-{$tahun}-1214")
            ->firstOrFail();
        $asetSaTanah = AsetTetap::withoutGlobalScopes()
            ->where('id_entitas', $idEntitas)
            ->where('kode_aset', "SA-{$tahun}-1213")
            ->firstOrFail();
        $this->asetIdsDibuat[] = $asetSaKomp->id_aset;
        $this->asetIdsDibuat[] = $asetSaTanah->id_aset;

        $this->assertEquals(6000000.0, (float) $asetSaKomp->nilai_perolehan);
        $this->assertEquals(1000000.0, (float) $asetSaKomp->akum_penyusutan);
        $this->assertSame(24, (int) $asetSaKomp->umur_bulan);
        $this->assertSame('1215', $asetSaKomp->kode_akun_akum);
        $this->assertSame('552', $asetSaKomp->kode_akun_biaya);
        $this->assertSame(0, (int) $asetSaTanah->umur_bulan);
        $this->assertNull($asetSaTanah->kode_akun_akum);

        // 2. Pembelian Aset via Kas Keluar tanpa isi umur_bulan -> tetap terdaftar dengan umur_bulan = 0 (tidak disusutkan dulu)
        $notaBeli = 'KSK-202611-9901';
        $jmlTrx = $service->daftarkanDariTransaksi($idEntitas, $notaBeli, '2026-11-15', 'Beli Motor Pengantar', [
            ['kode_anak' => '1216', 'posisi' => 'D', 'nilai' => 18000000, 'umur_bulan' => 0],
            ['kode_anak' => '1111', 'posisi' => 'K', 'nilai' => 18000000],
        ]);
        $this->assertSame(1, $jmlTrx);

        $asetTrx = AsetTetap::withoutGlobalScopes()
            ->where('id_entitas', $idEntitas)
            ->where('kode_aset', PenyusutanAsetService::formatKodeAsetTransaksi($notaBeli))
            ->firstOrFail();
        $this->asetIdsDibuat[] = $asetTrx->id_aset;

        $this->assertSame('kendaraan', $asetTrx->kategori);
        $this->assertSame(0, (int) $asetTrx->umur_bulan);
        $this->assertSame('1217', $asetTrx->kode_akun_akum);
        $this->assertSame('553', $asetTrx->kode_akun_biaya);
        $this->assertSame('aktif', $asetTrx->status);

        // 3. Jurnal Pembalik atas nota pembelian -> aset otomatis ditandai dilepas agar tidak disusutkan
        $dilepas = $service->lepaskanDariNotaBalik($idEntitas, $notaBeli);
        $this->assertSame(1, $dilepas);
        $this->assertSame('dilepas', $asetTrx->fresh()->status);
    }
}
