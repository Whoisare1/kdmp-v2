<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Cuplikan Rute: Master Komoditas, Pendataan Desa, dan Laporan
|--------------------------------------------------------------------------
|
| Salin atau masukkan rute di bawah ini ke dalam routes/web.php di proyek
| tujuan di dalam grup middleware auth Anda:
|
| Route::middleware('auth')->group(function () {
|     require __DIR__ . '/routes_pendataan_laporan.php';
| });
|
*/

Route::middleware('peran:manajer,surveyor')->group(function () {
    // ===== 1. MASTER PERTANYAAN SURVEI =====
    Route::prefix('master')->name('master.')->group(function () {
        Route::resource('pertanyaan', \App\Http\Controllers\Master\MasterPertanyaanController::class)
            ->parameters(['pertanyaan' => 'pertanyaan']);
    });

    // ===== 2. LAPORAN & ANALISIS POTENSI =====
    Route::prefix('laporan')->name('laporan.')->group(function () {
        Route::get('/', function () {
            return redirect()->route('laporan.potensi.index');
        })->name('index');
        Route::get('demografi', [\App\Http\Controllers\Laporan\LaporanDemografiController::class, 'index'])->name('demografi.index');
        Route::get('potensi-desa', [\App\Http\Controllers\Laporan\LaporanPotensiController::class, 'index'])->name('potensi.index');
        Route::get('petani-komoditas', [\App\Http\Controllers\Laporan\LaporanPetaniKomoditasController::class, 'index'])->name('petani-komoditas.index');
        Route::get('analisis-potensi', [\App\Http\Controllers\Laporan\LaporanAnalisisPotensiController::class, 'index'])->name('analisis.index');
    });
});
