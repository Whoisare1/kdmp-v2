<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Fix data agar fitur Rekomendasi Pengadaan Antar Desa bisa diuji.
 *
 * Masalah yang diperbaiki:
 * 1. Status kedua entitas masih PENDING → ubah jadi APPROVED
 * 2. Data hasil_kalkulasi bulan 7 (sisa seeder lama) menyebabkan versi
 *    tertinggi tidak konsisten; hapus agar hanya data bulan 11 yang dipakai
 * 3. Pastikan komoditas_kalkulasi_desa terisi untuk kedua desa
 */
class FixEntitasApprovedSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('🔧 Fix: Mengaktifkan status APPROVED untuk kedua entitas...');

        // 1. Update status entitas PENDING → APPROVED
        $jumlah = DB::table('entitas')
            ->where('status', 'PENDING')
            ->whereIn('id_wilayah', [1, 2])
            ->update([
                'status'     => 'APPROVED',
                'updated_at' => now(),
            ]);
        $this->command?->info("  ✓ $jumlah entitas diubah ke APPROVED");

        // 2. Hapus hasil_kalkulasi lama bulan 7 (data dari seeder sebelumnya
        //    yang berbeda periode — biarkan hanya bulan 11 agar versi bersih)
        $hapus = DB::table('hasil_kalkulasi')
            ->where('bulan', 7)
            ->where('tahun', 2026)
            ->delete();
        $this->command?->info("  ✓ $hapus baris hasil_kalkulasi bulan 7 dihapus");

        // 3. Pastikan komoditas_kalkulasi_desa terisi untuk komoditas bulan 11
        $komoditasBulan11 = DB::table('hasil_kalkulasi')
            ->where('bulan', 11)
            ->where('tahun', 2026)
            ->distinct()
            ->pluck('id_komoditas');

        $wilayahs = [1, 2];
        $inserted = 0;
        foreach ($wilayahs as $idWilayah) {
            foreach ($komoditasBulan11 as $idKomoditas) {
                $ada = DB::table('komoditas_kalkulasi_desa')
                    ->where('id_wilayah', $idWilayah)
                    ->where('id_komoditas', $idKomoditas)
                    ->exists();
                if (! $ada) {
                    DB::table('komoditas_kalkulasi_desa')->insert([
                        'id_wilayah'   => $idWilayah,
                        'id_komoditas' => $idKomoditas,
                        'created_at'   => now(),
                    ]);
                    $inserted++;
                }
            }
        }
        $this->command?->info("  ✓ $inserted baris komoditas_kalkulasi_desa ditambahkan");

        // Ringkasan akhir
        $this->command?->info('');
        $this->command?->info('📋 Ringkasan data siap uji:');

        foreach (DB::table('entitas')->whereIn('id_wilayah', [1, 2])->get() as $e) {
            $this->command?->info("  Entitas: $e->nama_entitas | Status: $e->status");
        }

        $totalHasil = DB::table('hasil_kalkulasi')->where('tahun', 2026)->where('bulan', 11)->count();
        $totalSurplus = DB::table('hasil_kalkulasi')
            ->where('tahun', 2026)->where('bulan', 11)
            ->where('status_surplus_defisit', 'surplus')->count();
        $totalDefisit = DB::table('hasil_kalkulasi')
            ->where('tahun', 2026)->where('bulan', 11)
            ->where('status_surplus_defisit', 'defisit')->count();

        $this->command?->info("  Total hasil_kalkulasi Nov 2026: $totalHasil");
        $this->command?->info("  Surplus: $totalSurplus | Defisit: $totalDefisit");

        // Pasangan yang bisa dicocokkan: Mekar Jaya defisit ↔ Sukamaju surplus
        $pasangan = DB::table('hasil_kalkulasi as hd')
            ->join('hasil_kalkulasi as hs', function ($join) {
                $join->on('hd.id_komoditas', '=', 'hs.id_komoditas')
                     ->on('hd.tahun', '=', 'hs.tahun')
                     ->on('hd.bulan', '=', 'hs.bulan');
            })
            ->join('komoditas', 'komoditas.id', '=', 'hd.id_komoditas')
            ->where('hd.id_wilayah', 1)
            ->where('hd.status_surplus_defisit', 'defisit')
            ->where('hs.id_wilayah', 2)
            ->where('hs.status_surplus_defisit', 'surplus')
            ->where('hd.tahun', 2026)
            ->where('hd.bulan', 11)
            ->select('komoditas.nama', 'hd.selisih as defisit_mekar', 'hs.selisih as surplus_suka')
            ->get();

        $this->command?->info('');
        $this->command?->info('🔗 Pasangan cocok (Mekar Jaya DEFISIT ↔ Sukamaju SURPLUS):');
        foreach ($pasangan as $p) {
            $this->command?->info("  Komoditas: $p->nama | Defisit: $p->defisit_mekar | Surplus: $p->surplus_suka");
        }

        $pasangan2 = DB::table('hasil_kalkulasi as hd')
            ->join('hasil_kalkulasi as hs', function ($join) {
                $join->on('hd.id_komoditas', '=', 'hs.id_komoditas')
                     ->on('hd.tahun', '=', 'hs.tahun')
                     ->on('hd.bulan', '=', 'hs.bulan');
            })
            ->join('komoditas', 'komoditas.id', '=', 'hd.id_komoditas')
            ->where('hd.id_wilayah', 2)
            ->where('hd.status_surplus_defisit', 'defisit')
            ->where('hs.id_wilayah', 1)
            ->where('hs.status_surplus_defisit', 'surplus')
            ->where('hd.tahun', 2026)
            ->where('hd.bulan', 11)
            ->select('komoditas.nama', 'hd.selisih as defisit_suka', 'hs.selisih as surplus_mekar')
            ->get();

        $this->command?->info('');
        $this->command?->info('🔗 Pasangan cocok (Sukamaju DEFISIT ↔ Mekar Jaya SURPLUS):');
        foreach ($pasangan2 as $p) {
            $this->command?->info("  Komoditas: $p->nama | Defisit: $p->defisit_suka | Surplus: $p->surplus_mekar");
        }

        $this->command?->info('');
        $this->command?->info('✅ Data siap! Silakan login dan coba fitur:');
        $this->command?->info('   Login sebagai Manajer Mekar Jaya  → manajer@kdmp-a.test');
        $this->command?->info('   Login sebagai Manajer Sukamaju    → manajer@kdmp-b.test');
        $this->command?->info('   URL: /perencanaan/rekomendasi-pengadaan');
    }
}
