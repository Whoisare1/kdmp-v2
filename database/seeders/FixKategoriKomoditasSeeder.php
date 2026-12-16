<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mengganti semua kategori komoditas yang tidak standar
 * menjadi 4 kategori baku: pertanian, perkebunan, peternakan, perikanan.
 *
 * Pemetaan:
 *  - perikanan  : semua ikan & udang
 *  - peternakan : daging, telur, susu, keju
 *  - perkebunan : buah-buahan, kopi, teh, gula, minyak, dan produk olahan perkebunan
 *  - pertanian  : semua sisanya (tanaman pangan, sayuran, umbi, rempah)
 */
class FixKategoriKomoditasSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('🔧 Fix: Mengganti kategori komoditas ke 4 kategori baku...');

        // --- PERIKANAN ---
        $ikan = [
            'Ikan Lele', 'Ikan Nila', 'Ikan Mas', 'Ikan Tongkol',
            'Ikan Cakalang', 'Udang', 'Nila',
        ];
        $n = DB::table('komoditas')->whereIn('nama', $ikan)->update(['kategori' => 'perikanan', 'updated_at' => now()]);
        $this->command?->info("  ✓ perikanan: $n komoditas");

        // --- PETERNAKAN ---
        $ternak = [
            'Telur Ayam', 'Daging Sapi', 'Daging Ayam', 'Daging Babi',
            'Daging Kambing', 'Susu Sapi', 'Keju', 'Kambing',
        ];
        $n = DB::table('komoditas')->whereIn('nama', $ternak)->update(['kategori' => 'peternakan', 'updated_at' => now()]);
        $this->command?->info("  ✓ peternakan: $n komoditas");

        // --- PERKEBUNAN ---
        $kebun = [
            // Buah-buahan
            'Pisang', 'Mangga', 'Jeruk', 'Nanas', 'Papaya', 'Semangka',
            'Melon', 'Apel', 'Pir', 'Alpukat', 'Belimbing', 'Rambutan',
            // Tanaman perkebunan & produk olahannya
            'Kopi', 'Teh', 'Kakao', 'Tebu', 'Kelapa', 'Kelapa Sawit',
            'Kopi Robusta', 'Kopi Arabika',
            // Produk olahan perkebunan (sembako yang asal perkebunan)
            'Gula Pasir', 'Gula Merah', 'Minyak Goreng',
            'Kecap Manis', 'Madu', 'Vinegar', 'Bumbu Kaldu', 'Garam',
        ];
        $n = DB::table('komoditas')->whereIn('nama', $kebun)->update(['kategori' => 'perkebunan', 'updated_at' => now()]);
        $this->command?->info("  ✓ perkebunan: $n komoditas");

        // --- PERTANIAN: semua yang belum termasuk 3 kategori di atas ---
        // (pangan_pokok, sayuran, buah sisa, hewani sisa, sembako sisa, pangan, lainnya,
        //  dan nilai kapitalisasi lama: Pertanian, Peternakan, Perikanan, dll.)
        $kategoriBukanPertanian = ['perikanan', 'peternakan', 'perkebunan'];
        $n = DB::table('komoditas')
            ->whereNotIn('kategori', $kategoriBukanPertanian)
            ->update(['kategori' => 'pertanian', 'updated_at' => now()]);
        $this->command?->info("  ✓ pertanian (sisa): $n komoditas");

        // Ringkasan
        $this->command?->info('');
        $this->command?->info('📋 Distribusi kategori akhir:');
        foreach (DB::table('komoditas')
            ->selectRaw('kategori, count(*) as total')
            ->groupBy('kategori')
            ->orderBy('kategori')
            ->get() as $r) {
            $this->command?->info("  $r->kategori: $r->total komoditas");
        }

        // Tampilkan contoh per kategori
        $this->command?->info('');
        $this->command?->info('📌 Contoh komoditas per kategori:');
        foreach (['pertanian', 'perkebunan', 'peternakan', 'perikanan'] as $kat) {
            $contoh = DB::table('komoditas')
                ->where('kategori', $kat)
                ->pluck('nama')
                ->take(5)
                ->implode(', ');
            $this->command?->info("  $kat: $contoh ...");
        }

        $this->command?->info('');
        $this->command?->info('✅ Kategori komoditas berhasil distandarisasi ke 4 kategori.');
    }
}
