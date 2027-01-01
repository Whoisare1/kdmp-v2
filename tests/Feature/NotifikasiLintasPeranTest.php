<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Notifications\AppNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotifikasiLintasPeranTest extends TestCase
{
    use DatabaseTransactions;

    private int $idEntitas;
    private int $idEntitasLain;
    private Pengguna $adminGudang;
    private Pengguna $manajer;
    private Pengguna $kasir;
    private Pengguna $adminGudangLain;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $this->idEntitas = $this->buatEntitas('NA'.$suffix, 'Desa Notif A '.$suffix);
        $this->idEntitasLain = $this->buatEntitas('NB'.$suffix, 'Desa Notif B '.$suffix);

        $this->adminGudang = $this->buatPengguna($this->idEntitas, "gudang-{$suffix}@example.test", 'admin_gudang');
        $this->manajer = $this->buatPengguna($this->idEntitas, "manajer-{$suffix}@example.test", 'manajer');
        $this->kasir = $this->buatPengguna($this->idEntitas, "kasir-{$suffix}@example.test", 'kasir');
        $this->adminGudangLain = $this->buatPengguna($this->idEntitasLain, "gudang-lain-{$suffix}@example.test", 'admin_gudang');
    }

    public function test_semua_peran_dapat_melihat_notifikasi_entitas_dengan_pembatasan_tombol_buka(): void
    {
        // Kirim notif yang sama ke admin_gudang & manajer (seharusnya terdeduplikasi di tampilan kasir)
        $notifGudang = new AppNotification(
            title: 'Stok Menipis Beras Uji',
            message: 'Sisa stok beras di bawah batas minimum.',
            url: route('gudang.stok.index', ['status' => 'menipis'], false),
            data: ['type' => 'stok_minimum', 'id_entitas' => $this->idEntitas],
        );
        $this->adminGudang->notify($notifGudang);
        $this->manajer->notify($notifGudang);

        // Kirim notif khusus perencanaan (hanya manajer yang boleh buka)
        $this->manajer->notify(new AppNotification(
            title: 'Tinjauan Pengadaan Beras Uji',
            message: 'Perlu tindak lanjut perencanaan.',
            url: route('perencanaan.rekomendasi-pengadaan.index', [], false),
            data: ['type' => 'pengadaan_stok_minimum', 'id_entitas' => $this->idEntitas],
        ));

        // Kirim notif dari entitas lain (tidak boleh terlihat)
        $this->adminGudangLain->notify(new AppNotification(
            title: 'Rahasia Entitas Lain Uji',
            message: 'Notifikasi milik desa berbeda.',
            url: route('gudang.stok.index', [], false),
            data: ['type' => 'stok_minimum', 'id_entitas' => $this->idEntitasLain],
        ));

        // 1. Kasir (peran terbatas) dapat membuka /notifikasi, melihat notif entitasnya (1x, bukan dobel),
        //    tidak melihat notif entitas lain, dan tidak mendapat tombol Buka untuk halaman Gudang/Perencanaan.
        $responseKasir = $this->actingAs($this->kasir)->get(route('notifications.index'));
        $responseKasir->assertOk()
            ->assertSee('Stok Menipis Beras Uji')
            ->assertSee('Tinjauan Pengadaan Beras Uji')
            ->assertSee('Hanya lihat — akses halaman tujuan dibatasi untuk peran lain')
            ->assertDontSee('Rahasia Entitas Lain Uji')
            ->assertDontSee('Tandai sudah dibaca')
            ->assertDontSee('>Buka</a>', false);

        $this->assertSame(1, substr_count($responseKasir->getContent(), 'Stok Menipis Beras Uji'));

        // 2. Kasir tetap mendapat tombol Buka jika notifikasinya menuju halaman Penjualan.
        $this->kasir->notify(new AppNotification(
            title: 'Order Penjualan Baru Uji',
            message: 'Silakan proses di POS.',
            url: route('penjualan.penjualan.index', [], false),
            data: ['type' => 'gudang_rekomendasi_dilempar', 'id_entitas' => $this->idEntitas],
        ));
        $this->actingAs($this->kasir)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Order Penjualan Baru Uji')
            ->assertSee(route('penjualan.penjualan.index', [], false));

        // 3. Admin Gudang melihat tombol Buka untuk Gudang, tapi tidak untuk halaman Perencanaan.
        $this->actingAs($this->adminGudang)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Stok Menipis Beras Uji')
            ->assertSee('Tinjauan Pengadaan Beras Uji')
            ->assertSee(route('gudang.stok.index', ['status' => 'menipis'], false))
            ->assertDontSee(route('perencanaan.rekomendasi-pengadaan.index', [], false))
            ->assertSee(route('notifications.read-all'));

        // 4. Manajer melihat tombol Buka untuk keduanya.
        $this->actingAs($this->manajer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee(route('gudang.stok.index', ['status' => 'menipis'], false))
            ->assertSee(route('perencanaan.rekomendasi-pengadaan.index', [], false));
    }

    public function test_route_tandai_semua_dibaca_hanya_menandai_milik_pengguna_aktif(): void
    {
        $this->adminGudang->notify(new AppNotification(
            title: 'Notif Admin',
            message: 'Untuk admin gudang.',
            url: route('gudang.stok.index', [], false),
            data: ['type' => 'uji', 'id_entitas' => $this->idEntitas],
        ));
        $this->manajer->notify(new AppNotification(
            title: 'Notif Manajer',
            message: 'Untuk manajer.',
            url: route('gudang.stok.index', [], false),
            data: ['type' => 'uji', 'id_entitas' => $this->idEntitas],
        ));

        $this->actingAs($this->adminGudang)
            ->patch(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $this->adminGudang->unreadNotifications()->count());
        $this->assertSame(1, $this->manajer->unreadNotifications()->count());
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

    private function buatPengguna(int $idEntitas, string $email, string $kodePeran): Pengguna
    {
        $pengguna = Pengguna::query()->create([
            'id_entitas' => $idEntitas,
            'nama' => 'Pengguna '.$kodePeran,
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
        ]);

        $idPeran = DB::table('peran')->where('kode', $kodePeran)->value('id_peran');
        if (! $idPeran) {
            $idPeran = DB::table('peran')->insertGetId([
                'kode' => $kodePeran,
                'nama' => ucwords(str_replace('_', ' ', $kodePeran)),
            ]);
        }

        DB::table('pengguna_peran')->insert([
            'id_pengguna' => $pengguna->id,
            'id_peran' => $idPeran,
        ]);

        return $pengguna;
    }
}
