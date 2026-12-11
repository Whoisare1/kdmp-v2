<?php

namespace Tests\Feature;

use App\Http\Controllers\Master\EntitasController;
use App\Models\Master\Komoditas;
use App\Models\Master\Satuan;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Tenant\Entitas;
use App\Models\Tenant\Wilayah;
use App\Services\TenantAkuntansiService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EntitasProvisioningTest extends TestCase
{
    use DatabaseTruncation;

    private Pengguna $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin' => 'Super Administrator', 'manajer' => 'Manajer'] as $kode => $nama) {
            Peran::firstOrCreate(['kode' => $kode], ['nama' => $nama]);
        }

        $sfx = uniqid();
        $idAdmin = DB::table('pengguna')->insertGetId([
            'id_entitas' => null,
            'nama' => 'Super Admin Uji',
            'email' => 'sa-' . $sfx . '@test.local',
            'password' => Hash::make('password'),
            'is_active' => 1,
            'created_at' => now(),
        ]);
        $this->superAdmin = Pengguna::withoutGlobalScopes()->findOrFail($idAdmin);
    }

    public function test_approve_entitas_baru_menggunakan_katalog_master_global_tanpa_membuat_barang(): void
    {
        $sfx = uniqid();
        DB::table('satuan')->insert([
            [
                'kode_satuan' => 'KG',
                'alias_json' => json_encode(['kilogram', 'kg']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'kode_satuan' => 'KARUNG',
                'alias_json' => json_encode(['karung']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $wilayah = Wilayah::create(['tingkat' => 'desa', 'nama' => 'Desa Baru ' . $sfx]);

        $entitas = Entitas::create([
            'kode_entitas' => 'NEW-' . $sfx,
            'nama_entitas' => 'Koperasi Desa Harapan',
            'jenis_entitas' => 'Koperasi Desa',
            'id_wilayah' => $wilayah->id,
            'tahun_buku_awal' => 2026,
            'status' => 'PENDING',
            'is_active' => false,
        ]);

        $manajer = Pengguna::create([
            'id_entitas' => $entitas->id_entitas,
            'nama' => 'Manajer Baru',
            'email' => 'manajer-baru-' . $sfx . '@test.local',
            'password' => Hash::make('password'),
            'is_active' => false,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.approve', $entitas->id_entitas), ['action' => 'approve'])
            ->assertRedirect();

        $idEntitas = $entitas->id_entitas;

        // Data wajib operasional terbuat
        $this->assertDatabaseHas('gudang', ['id_entitas' => $idEntitas, 'kode_gudang' => 'UTAMA']);
        $this->assertDatabaseHas('master_kas_bank', ['id_entitas' => $idEntitas, 'kode_akun' => '1111']);
        $entitas = $entitas->fresh();
        $this->assertNotEmpty($entitas->database_akuntansi);
        TenantAkuntansiService::switchToTenant($entitas);
        $this->assertTrue(Schema::connection('akuntansi')->hasTable('master_coa'));
        $this->assertTrue(Schema::connection('akuntansi')->hasTable('jurnal'));

        // Satuan dipakai dari katalog global; komoditas dasar tetap dibuat global.
        $this->assertSame(
            ['KARUNG', 'KG'],
            Satuan::forEntitas($idEntitas)->orderBy('kode_satuan')->pluck('kode_satuan')->all()
        );
        $this->assertSame(
            ['Beras', 'Cabai Merah', 'Daging Sapi', 'Gula Pasir', 'Jagung', 'Minyak Goreng', 'Telur Ayam'],
            Komoditas::forEntitas($idEntitas)->orderBy('nama')->pluck('nama')->all()
        );
        $this->assertSame(
            0,
            DB::table('satuan')->where('id_entitas', $idEntitas)->count()
        );

        // Master Barang tetap kosong ("tanpa barang")
        $this->assertSame(0, DB::table('master_barang')->where('id_entitas', $idEntitas)->count());

        // Manajer baru langsung melihat opsi Komoditas & Satuan saat membuka form Tambah Barang
        $manajer->refresh();
        $this->actingAs($manajer)
            ->get(route('master.barang.create'))
            ->assertOk()
            ->assertSee('Beras')
            ->assertSee('KG')
            ->assertSee('KARUNG');

        // Idempoten dan tidak menimpa kustomisasi pengguna saat dipanggil ulang
        DB::table('satuan')
            ->where('kode_satuan', 'KG')
            ->update(['is_active' => false]);

        EntitasController::provisionDefaultMasterData($entitas->fresh());

        $this->assertSame(2, Satuan::forEntitas($idEntitas)->count());
        $this->assertSame(7, Komoditas::forEntitas($idEntitas)->count());
        $this->assertFalse((bool) DB::table('satuan')
            ->where('kode_satuan', 'KG')
            ->value('is_active'));
    }

    public function test_tambah_entitas_approved_lewat_super_admin_menggunakan_komoditas_global_tanpa_barang(): void
    {
        $sfx = uniqid();
        $res = $this->actingAs($this->superAdmin)->post(route('master.entitas.store'), [
            'kode_entitas' => 'SA-' . $sfx,
            'nama_entitas' => 'BUMDes Mandiri Baru',
            'jenis_entitas' => 'BUMDes',
            'nama_wilayah_baru' => 'Desa Mandiri ' . $sfx,
            'tahun_buku_awal' => 2026,
            'status' => 'APPROVED',
            'is_active' => 1,
            'admin_nama' => 'Admin BUMDes Mandiri',
            'admin_email' => 'admin-bumdes-' . $sfx . '@test.local',
            'admin_password' => 'password123',
            'admin_password_confirmation' => 'password123',
        ]);

        $res->assertRedirect(route('master.entitas.index'));

        $entitas = Entitas::where('kode_entitas', 'SA-' . $sfx)->firstOrFail();

        $this->assertSame(0, DB::table('satuan')->where('id_entitas', $entitas->id_entitas)->count());
        $this->assertSame(7, Komoditas::forEntitas($entitas->id_entitas)->count());
        $this->assertSame(
            7,
            DB::table('komoditas')->whereNull('id_entitas')->count()
        );
        $this->assertSame(0, DB::table('master_barang')->where('id_entitas', $entitas->id_entitas)->count());
    }
}

