<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GudangNotifikasiKedaluwarsaTest extends TestCase
{
    use DatabaseTransactions;

    private int $idEntitas;
    private int $idEntitasLain;
    private int $idGudang;
    private int $idBarang;
    private Pengguna $adminGudang;
    private Pengguna $manajer;
    private Pengguna $kasir;
    private Pengguna $adminGudangLain;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $this->idEntitas = $this->buatEntitas('A'.$suffix, 'Desa Kedaluwarsa '.$suffix);
        $this->idEntitasLain = $this->buatEntitas('B'.$suffix, 'Desa Lain '.$suffix);

        $this->adminGudang = $this->buatPengguna($this->idEntitas, 'gudang-'.$suffix.'@example.test', 'admin_gudang');
        $this->manajer = $this->buatPengguna($this->idEntitas, 'manajer-'.$suffix.'@example.test', 'manajer');
        $this->kasir = $this->buatPengguna($this->idEntitas, 'kasir-'.$suffix.'@example.test', 'kasir');
        $this->adminGudangLain = $this->buatPengguna($this->idEntitasLain, 'gudang-lain-'.$suffix.'@example.test', 'admin_gudang');

        $this->idGudang = DB::table('gudang')->insertGetId([
            'id_entitas' => $this->idEntitas,
            'kode_gudang' => 'GK'.$suffix,
            'nama_gudang' => 'Gudang Utama '.$suffix,
            'is_active' => true,
        ]);

        $this->idBarang = $this->buatBarang($suffix);

        DB::table('barang_per_koperasi')->insert([
            'id_entitas' => $this->idEntitas,
            'id_barang' => $this->idBarang,
            'lacak_batch' => true,
            'is_dijual' => true,
            'harga_jual_standar' => 15000,
        ]);
    }

    public function test_command_mengirim_notifikasi_batch_kedaluwarsa_dan_mendekati_kedaluwarsa(): void
    {
        $batchLewatId = DB::table('stok_batch')->insertGetId([
            'id_gudang' => $this->idGudang,
            'id_barang' => $this->idBarang,
            'kode_batch' => 'BATCH-EXPIRED',
            'tanggal_kedaluwarsa' => now()->subDays(2)->toDateString(),
            'qty_on_hand' => 5,
            'is_stok_awal' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $batchSegeraId = DB::table('stok_batch')->insertGetId([
            'id_gudang' => $this->idGudang,
            'id_barang' => $this->idBarang,
            'kode_batch' => 'BATCH-SOON',
            'tanggal_kedaluwarsa' => now()->addDays(10)->toDateString(),
            'qty_on_hand' => 12,
            'is_stok_awal' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Batch aman (> 30 hari) dan batch habis (qty 0) tidak boleh memicu notifikasi
        DB::table('stok_batch')->insert([
            [
                'id_gudang' => $this->idGudang,
                'id_barang' => $this->idBarang,
                'kode_batch' => 'BATCH-AMAN',
                'tanggal_kedaluwarsa' => now()->addDays(60)->toDateString(),
                'qty_on_hand' => 20,
                'is_stok_awal' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_gudang' => $this->idGudang,
                'id_barang' => $this->idBarang,
                'kode_batch' => 'BATCH-KOSONG',
                'tanggal_kedaluwarsa' => now()->subDays(1)->toDateString(),
                'qty_on_hand' => 0,
                'is_stok_awal' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->artisan('gudang:cek-kedaluwarsa')
            ->assertExitCode(0);

        $notifGudang = $this->adminGudang->notifications()->get();
        $this->assertCount(2, $notifGudang);
        $this->assertEqualsCanonicalizing(
            ['batch_kedaluwarsa', 'batch_mendekati_kedaluwarsa'],
            $notifGudang->pluck('data.type')->all(),
        );
        $this->assertEqualsCanonicalizing(
            [$batchLewatId, $batchSegeraId],
            $notifGudang->pluck('data.id_batch')->all(),
        );

        $notifikasiLama = $this->adminGudang->notifications()
            ->where('id', $notifGudang->first()->id)
            ->firstOrFail();
        $dataLama = $notifikasiLama->data;
        $dataLama['url'] = 'http://localhost/gudang/batch?status=segera';
        DB::table('notifications')->where('id', $notifikasiLama->id)->update([
            'data' => json_encode($dataLama),
        ]);

        $this->assertCount(2, $this->manajer->notifications()->get());
        $this->assertCount(0, $this->kasir->notifications()->get());
        $this->assertCount(0, $this->adminGudangLain->notifications()->get());

        // Jalankan ulang dalam 24 jam selama masih unread: tidak boleh duplikat
        $this->artisan('gudang:cek-kedaluwarsa')
            ->assertExitCode(0);

        $this->assertCount(2, $this->adminGudang->notifications()->get());

        // Verifikasi tampil di halaman /notifikasi
        $this->actingAs($this->adminGudang)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Barang Kedaluwarsa:')
            ->assertSee('Mendekati Kedaluwarsa:')
            ->assertSee('BATCH-EXPIRED')
            ->assertSee('BATCH-SOON')
            ->assertSee('href="/gudang/batch?status=segera"', false);

        $this->get(route('gudang.batch.index', ['status' => 'kedaluwarsa']))->assertOk();
        $this->get(route('gudang.batch.index', ['status' => 'segera']))->assertOk();
    }

    public function test_notifikasi_mendekati_kedaluwarsa_tetap_dikirim_saat_pelacakan_batch_dinonaktifkan(): void
    {
        DB::table('barang_per_koperasi')
            ->where('id_entitas', $this->idEntitas)
            ->where('id_barang', $this->idBarang)
            ->update(['lacak_batch' => false]);

        $batchId = DB::table('stok_batch')->insertGetId([
            'id_gudang' => $this->idGudang,
            'id_barang' => $this->idBarang,
            'kode_batch' => 'BATCH-SEGERA-NONTRACK',
            'tanggal_kedaluwarsa' => now()->addDays(5)->toDateString(),
            'qty_on_hand' => 3,
            'is_stok_awal' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('gudang:cek-kedaluwarsa')->assertExitCode(0);

        $notifikasi = $this->adminGudang->notifications()->firstOrFail();
        $this->assertSame('batch_mendekati_kedaluwarsa', $notifikasi->data['type']);
        $this->assertSame($batchId, $notifikasi->data['id_batch']);
        $this->assertSame(route('gudang.batch.index', ['status' => 'segera'], false), $notifikasi->data['url']);
        $this->actingAs($this->adminGudang)->get($notifikasi->data['url'])->assertOk();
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

    private function buatBarang(string $suffix): int
    {
        $idSatuan = DB::table('satuan')->insertGetId([
            'kode_satuan' => 'PCS-'.$suffix,
            'is_active' => true,
        ]);
        $idKomoditas = DB::table('komoditas')->insertGetId([
            'kategori' => 'pangan',
            'nama' => 'Komoditas '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $kodeAkun = 'E'.$suffix;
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
            'kode_unit_usaha' => 'UE'.$suffix,
            'nama_unit_usaha' => 'Unit '.$suffix,
            'kode_akun_persediaan' => $kodeAkun,
            'kode_akun_pendapatan_anggota' => $kodeAkun,
            'kode_akun_pendapatan_non_anggota' => $kodeAkun,
            'kode_akun_hpp' => $kodeAkun,
        ]);

        return DB::table('master_barang')->insertGetId([
            'kode_barang' => 'BE'.$suffix,
            'id_komoditas' => $idKomoditas,
            'id_unit_usaha' => $idUnitUsaha,
            'nama_barang' => 'Susu Kemasan '.$suffix,
            'id_satuan_dasar' => $idSatuan,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatPengguna(int $idEntitas, string $email, string $kodePeran): Pengguna
    {
        $pengguna = Pengguna::query()->create([
            'id_entitas' => $idEntitas,
            'nama' => 'User '.$email,
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
        ]);
        $idPeran = DB::table('peran')->where('kode', $kodePeran)->value('id_peran')
            ?? DB::table('peran')->insertGetId(['kode' => $kodePeran, 'nama' => ucfirst($kodePeran)]);
        DB::table('pengguna_peran')->insertOrIgnore([
            'id_pengguna' => $pengguna->id,
            'id_peran' => $idPeran,
        ]);

        return $pengguna;
    }
}
