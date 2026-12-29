<?php

namespace Database\Seeders;

use App\Http\Controllers\Master\EntitasController;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Tenant\Entitas;
use App\Models\Tenant\Wilayah;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder 4 entitas desa baru di Kabupaten Pati (mengacu pada daftar wilayah
 * WilayahPatiSeeder / scratch_wilayah.json) dalam kondisi kosongan:
 * tanpa saldo awal, tanpa stok, tanpa transaksi, tanpa data survei/perencanaan.
 *
 * Keempat desa dipilih dengan karakter wilayah & potensi komoditas berbeda
 * agar ideal untuk simulasi demo surplus-defisit & perdagangan antardesa:
 * 1. Desa Bajomulyo, Kec. Juwana       -> Pesisir / perikanan laut & tambak (ikan, bandeng)
 * 2. Desa Prawoto, Kec. Sukolilo       -> Lumbung padi / pertanian sawah (beras)
 * 3. Desa Sitiluhur, Kec. Gembong      -> Pegunungan Muria / perkebunan & hortikultura (kopi, buah)
 * 4. Desa Ngemplak Kidul, Kec. Margoyoso -> Palawija & agroindustri (singkong, tapioka, hasil bumi)
 *
 * Cara jalankan:
 *   php artisan db:seed --class=EntitasDesaBaruKosongSeeder
 */
class EntitasDesaBaruKosongSeeder extends Seeder
{
    public function run(): void
    {
        // Gunakan hierarki yang sama persis dengan WilayahPatiSeeder
        // agar langsung tersambung jika WilayahPatiSeeder sudah dijalankan.
        $kabupaten = Wilayah::firstOrCreate(
            ['tingkat' => 'kab', 'nama' => 'Pati'],
            ['parent_id' => null]
        );

        $desaBaru = [
            [
                'kode'      => 'KDMP-JWN',
                'nama'      => 'Koperasi Desa Merah Putih Bajomulyo',
                'kecamatan' => 'Juwana',
                'desa'      => 'Bajomulyo',
                'slug'      => 'bajomulyo',
                'karakter'  => 'Pesisir / Perikanan Laut & Tambak',
            ],
            [
                'kode'      => 'KDMP-SKL',
                'nama'      => 'Koperasi Desa Merah Putih Prawoto',
                'kecamatan' => 'Sukolilo',
                'desa'      => 'Prawoto',
                'slug'      => 'prawoto',
                'karakter'  => 'Lumbung Padi / Pertanian Sawah',
            ],
            [
                'kode'      => 'KDMP-GMB',
                'nama'      => 'Koperasi Desa Merah Putih Sitiluhur',
                'kecamatan' => 'Gembong',
                'desa'      => 'Sitiluhur',
                'slug'      => 'sitiluhur',
                'karakter'  => 'Pegunungan Muria / Perkebunan & Hortikultura',
            ],
            [
                'kode'      => 'KDMP-MGY',
                'nama'      => 'Koperasi Desa Merah Putih Ngemplak Kidul',
                'kecamatan' => 'Margoyoso',
                'desa'      => 'Ngemplak Kidul',
                'slug'      => 'ngemplakkidul',
                'karakter'  => 'Palawija & Agroindustri (Singkong/Tapioka)',
            ],
        ];

        $entitasDibuat = [];

        foreach ($desaBaru as $desa) {
            $kecamatan = Wilayah::firstOrCreate([
                'parent_id' => $kabupaten->id,
                'tingkat'   => 'kec',
                'nama'      => $desa['kecamatan'],
            ]);

            $wilayahDesa = Wilayah::firstOrCreate([
                'parent_id' => $kecamatan->id,
                'tingkat'   => 'desa',
                'nama'      => $desa['desa'],
            ]);

            $entitas = Entitas::updateOrCreate(
                ['kode_entitas' => $desa['kode']],
                [
                    'nama_entitas'    => $desa['nama'],
                    'jenis_entitas'   => 'Koperasi Desa',
                    'id_wilayah'      => $wilayahDesa->id,
                    'tahun_buku_awal' => (int) date('Y'),
                    'status'          => 'APPROVED',
                    'is_active'       => true,
                ]
            );

            // Inisialisasi kerangka dasar kosong (Gudang Utama, Kas/Bank, mitra, satuan dasar, DB akuntansi jika diizinkan)
            EntitasController::provisionDefaultMasterData($entitas);

            // Akun login standar per peran agar tiap desa langsung bisa diuji login (password: "password")
            $namaDesaLabel = 'Desa ' . $desa['desa'];
            $daftarAkun = [
                ['kode' => 'manajer',      'nama' => 'Manajer ' . $namaDesaLabel,        'email' => 'manajer@' . $desa['slug'] . '.test'],
                ['kode' => 'kasir',        'nama' => 'Kasir ' . $namaDesaLabel,          'email' => 'kasir@' . $desa['slug'] . '.test'],
                ['kode' => 'admin_gudang', 'nama' => 'Admin Gudang ' . $namaDesaLabel,   'email' => 'gudang@' . $desa['slug'] . '.test'],
                ['kode' => 'surveyor',     'nama' => 'Surveyor ' . $namaDesaLabel,       'email' => 'surveyor@' . $desa['slug'] . '.test'],
                ['kode' => 'pembelian',    'nama' => 'Staf Pembelian ' . $namaDesaLabel, 'email' => 'pembelian@' . $desa['slug'] . '.test'],
                ['kode' => 'akuntan',      'nama' => 'Akuntan ' . $namaDesaLabel,        'email' => 'akuntan@' . $desa['slug'] . '.test'],
            ];

            foreach ($daftarAkun as $staf) {
                $pengguna = Pengguna::updateOrCreate(
                    ['email' => $staf['email']],
                    [
                        'id_entitas' => $entitas->id_entitas,
                        'nama'       => $staf['nama'],
                        'password'   => Hash::make('password'),
                        'is_active'  => true,
                    ]
                );

                $idPeran = Peran::where('kode', $staf['kode'])->value('id_peran');
                if ($idPeran) {
                    DB::table('pengguna_peran')->updateOrInsert([
                        'id_pengguna' => $pengguna->id,
                        'id_peran'    => $idPeran,
                    ]);
                }
            }

            $entitasDibuat[] = [
                'entitas'   => $entitas->fresh(),
                'kecamatan' => $desa['kecamatan'],
                'desa'      => $desa['desa'],
                'karakter'  => $desa['karakter'],
            ];
        }

        if ($this->command) {
            $this->command->info('Berhasil menyiapkan 4 entitas desa baru Kabupaten Pati (kosongan):');
            foreach ($entitasDibuat as $row) {
                $e = $row['entitas'];
                $this->command->line(
                    "  - [ID: {$e->id_entitas}] {$e->kode_entitas} | Desa {$row['desa']}, Kec. {$row['kecamatan']} ({$row['karakter']}) | DB: {$e->database_akuntansi}"
                );
            }
            $this->command->comment('Catatan cPanel: buat 4 database akuntansi sesuai nama DB di atas lewat uapi lalu jalankan: php artisan akuntansi:init-tenants');
        }
    }
}
