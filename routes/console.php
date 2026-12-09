<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Bersihkan token idempotency setiap hari (token berusia > 72 jam)
Schedule::command('idempotency:prune --hours=72')->daily();

// Proses antrean jurnal transaksi gudang secara berkala
Schedule::command('jurnal:proses-gudang')->everyMinute();

// Cek stok minimum dan kirim notifikasi ke Gudang serta Perencanaan setiap jam
Schedule::command('gudang:cek-stok-minimum')->hourly();

// Cek batch barang yang sudah atau mendekati kedaluwarsa setiap jam
Schedule::command('gudang:cek-kedaluwarsa')->hourly();

// Cek batas waktu titipan konsinyasi setiap jam
Schedule::command('konsinyasi:cek-batas-titip')->hourly();

// Lepaskan reservasi surplus-defisit yang telah kedaluwarsa
Schedule::command('gudang:lepaskan-reservasi-surplus')->everyMinute();

// Penyusutan Aset Tetap V2 otomatis tiap akhir bulan + catch-up harian untuk bulan yang sudah selesai
Schedule::command('akuntansi:proses-penyusutan --catch-up')->lastDayOfMonth('23:30');
Schedule::command('akuntansi:proses-penyusutan --otomatis')->dailyAt('01:30');

// Pengganti ev_perpanjang (akunting_routines.sql dosen): otomatis bentuk buku_besar
// tahun N+1 tiap bulan Desember agar operasional & laporan Jan-Mar tahun baru lancar
// meski Tutup Buku tahun N baru dilakukan bulan Maret.
Schedule::call(function () {
    if ((int) date('n') !== 12) {
        return;
    }
    $tahunBerikutnya = (int) date('Y') + 1;
    foreach (\App\Models\Tenant\Entitas::all() as $entitas) {
        try {
            \App\Services\TenantAkuntansiService::pastikanTahunTersedia((int) $entitas->id_entitas, $tahunBerikutnya);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Auto-perpanjang entitas #{$entitas->id_entitas}: " . $e->getMessage());
        }
    }
})->dailyAt('01:00');
