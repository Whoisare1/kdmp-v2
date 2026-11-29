<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Tenant\Entitas;
use App\Services\TenantAkuntansiService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TutupBukuTest extends TestCase
{
    private ?Pengguna $akuntan = null;
    private ?Entitas $entitas = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entitas = Entitas::where('is_active', 1)->first() ?? Entitas::first();
        if (!$this->entitas) {
            $this->entitas = Entitas::create([
                'nama' => 'Koperasi KDMP Unit A',
                'kode' => 'KDMP-A',
                'jenis' => 'koperasi',
                'status' => 'APPROVED',
            ]);
        }

        // Pastikan database akuntansi V2 untuk tenant sudah ter-provision & aktif
        TenantAkuntansiService::provisionTenantDatabase($this->entitas);
        TenantAkuntansiService::switchToTenant($this->entitas);

        // Gunakan pengguna akuntan milik entitas ini atau super_admin (id_entitas = null)
        $this->akuntan = Pengguna::withoutGlobalScopes()
            ->where('id_entitas', $this->entitas->id_entitas)
            ->whereHas('peran', fn ($q) => $q->where('kode', 'akuntan'))
            ->where('is_active', true)
            ->first()
            ?? Pengguna::withoutGlobalScopes()
                ->whereNull('id_entitas')
                ->where('is_active', true)
                ->first();

        if (!$this->akuntan) {
            $this->akuntan = Pengguna::updateOrCreate(
                ['email' => 'akuntan@kdmp-a.test'],
                [
                    'nama' => 'Akuntan KDMP',
                    'password' => bcrypt('password'),
                    'id_entitas' => $this->entitas->id_entitas,
                    'is_active' => true,
                ]
            );
            $peranId = Peran::where('kode', 'akuntan')->value('id_peran');
            if ($peranId) {
                DB::table('pengguna_peran')->updateOrInsert([
                    'id_pengguna' => $this->akuntan->id,
                    'id_peran' => $peranId,
                ]);
            }
        }

        // Reset data tahun 2026 & 2027 di DB tenant agar test idempotent
        $idEntitas = (int) $this->entitas->id_entitas;
        DB::connection('akuntansi')->table('periode_tutup')->whereIn('tahun_jurnal', [2026, 2027])->delete();
        DB::connection('akuntansi')->table('jurnal')->where('id_entitas', $idEntitas)->whereYear('tanggal_transaksi', '>=', 2026)->delete();
        DB::connection('akuntansi')->table('buku_besar')->where('id_entitas', $idEntitas)->whereIn('tahun_jurnal', [2026, 2027])->delete();
        DB::connection('akuntansi')->table('neraca')->where('id_entitas', $idEntitas)->whereIn('tahun_jurnal', [2026, 2027])->delete();

        // Inisialisasi saldo awal balance 2026 agar pra-kondisi buku_besar & balance terpenuhi
        DB::connection('akuntansi')->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, 2026, '1111', 5000000, 0, 'Saldo Awal Kas Test']);
        DB::connection('akuntansi')->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [$idEntitas, 2026, '31', 0, 5000000, 'Saldo Awal Modal Test']);
    }

    public function test_halaman_tutup_buku_dapat_diakses(): void
    {
        $response = $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $this->entitas->id_entitas])
            ->get('/akuntansi/tutup-buku?tahun=2026');

        $response->assertStatus(200);
        $response->assertSee('Tutup Buku');
        $response->assertSee('Ringkasan Laba/Rugi');
        $response->assertSee('Pra-Kondisi');
    }

    public function test_eksekusi_tutup_buku_berhasil(): void
    {
        $response = $this->actingAs($this->akuntan)
            ->withSession(['entitas_aktif_pilihan' => $this->entitas->id_entitas])
            ->post('/akuntansi/tutup-buku', [
                'tahun' => 2026,
                'konfirmasi' => 1,
            ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        // Pastikan seluruh 12 bulan tahun 2026 terkunci di tabel periode_tutup V2
        TenantAkuntansiService::switchToTenant($this->entitas);
        $lockedCount = DB::connection('akuntansi')->table('periode_tutup')
            ->where('tahun_jurnal', 2026)
            ->count();
        $this->assertEquals(12, $lockedCount, '12 bulan tahun 2026 harus tercatat di periode_tutup');

        // Pastikan buku_besar tahun 2027 terbentuk (carry-forward oleh sp_perpanjang_v2)
        $saldoKas2027 = (float) DB::connection('akuntansi')->table('buku_besar')
            ->where('id_entitas', $this->entitas->id_entitas)
            ->where('tahun_jurnal', 2027)
            ->where('bulan_jurnal', 1)
            ->where('kode_anak', '1111')
            ->value('saldo');
        $this->assertEquals(5000000.0, $saldoKas2027, 'Saldo Kas 2027 harus terbawa Rp 5.000.000');
    }
}
