<?php

use App\Http\Controllers\Master\ItemKomoditasController;
use App\Http\Controllers\Master\KategoriKomoditasController;
use App\Http\Controllers\Master\MasterKomoditasController;
use App\Http\Controllers\Master\WaitingItemController;
use App\Http\Controllers\Pendataan\PendataanDashboardController;
use App\Http\Controllers\Pendataan\PendudukDesaController;
use App\Http\Controllers\Pendataan\PetaniController;
use App\Http\Controllers\Pendataan\PotensiKomoditasController;
use App\Http\Controllers\Pendataan\PublicSurveiController;
use App\Http\Controllers\Pendataan\RekapitulasiKomoditasController;
use App\Http\Controllers\Pendataan\SurveiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes Modul Sistem Survei & Pendataan Desa
|--------------------------------------------------------------------------
*/

// ===== 1. SURVEI PUBLIK MANDIRI (TANPA LOGIN, BERBASIS TOKEN) =====
Route::prefix('survei-publik')->name('survei-publik.')->group(function () {
    Route::get('komoditas/{token}', [PublicSurveiController::class, 'formKomoditas'])->name('komoditas.create');
    Route::post('komoditas/{token}', [PublicSurveiController::class, 'storeKomoditas'])->name('komoditas.store');
    Route::get('penduduk/{token}', [PublicSurveiController::class, 'formPenduduk'])->name('penduduk.create');
    Route::post('penduduk/{token}', [PublicSurveiController::class, 'storePenduduk'])->name('penduduk.store');
    Route::get('{token}/selesai', [PublicSurveiController::class, 'selesai'])->name('selesai');
    Route::get('{token}', [PublicSurveiController::class, 'portal'])->name('portal');
});

// ===== 2. MODUL TERAUTENTIKASI (MASTER KOMODITAS & PENDATAAN DESA) =====
Route::middleware(['auth', 'peran:manajer,surveyor'])->group(function () {
    // ----- MASTER DATA KOMODITAS (3 TINGKAT: KATEGORI -> MASTER -> ITEM) -----
    Route::prefix('master')->name('master.')->group(function () {
        Route::resource('kategori-komoditas', KategoriKomoditasController::class)
            ->parameters(['kategori-komoditas' => 'kategoriKomoditas']);

        Route::resource('master-komoditas', MasterKomoditasController::class)
            ->parameters(['master-komoditas' => 'masterKomoditas']);

        Route::delete('item-komoditas-tanpa-petani', [ItemKomoditasController::class, 'cleanupTanpaPetani'])
            ->name('item-komoditas.cleanup-tanpa-petani');

        Route::resource('item-komoditas', ItemKomoditasController::class)
            ->parameters(['item-komoditas' => 'itemKomoditas']);

        // Antrean pengelompokan item baru dari Master "Lainnya"
        Route::post('item-komoditas/waiting/{itemKomoditas}/assign', [WaitingItemController::class, 'assign'])
            ->name('item-komoditas.waiting.assign');
        Route::delete('item-komoditas/waiting/{itemKomoditas}', [WaitingItemController::class, 'destroy'])
            ->name('item-komoditas.waiting.destroy');
    });

    // ----- PENDATAAN DESA (DASHBOARD, PENDUDUK, KOMODITAS, PRODUSEN, REKAPITULASI, SURVEI) -----
    Route::prefix('pendataan')->name('pendataan.')->group(function () {
        Route::get('/', fn () => redirect()->route('pendataan.dashboard'));
        Route::get('dashboard', fn () => redirect()->route('pendataan.dashboard'));
        Route::get('dashboard-survei', [PendataanDashboardController::class, 'index'])->name('dashboard');

        // Rekapitulasi Data Seluruh Desa + Cetak / Simpan PDF A4
        Route::get('rekapitulasi', [RekapitulasiKomoditasController::class, 'index'])->name('rekapitulasi');
        Route::get('rekapitulasi/cetak', [RekapitulasiKomoditasController::class, 'cetak'])->name('rekapitulasi.cetak');

        // Data Komoditas Desa (termasuk halaman Edit Komoditas terpadu)
        Route::get('komoditas', [PotensiKomoditasController::class, 'index'])->name('komoditas.index');
        Route::get('komoditas/tambah-jenis', [PotensiKomoditasController::class, 'createItem'])->name('komoditas.create-item');
        Route::post('komoditas/tambah-jenis', [PotensiKomoditasController::class, 'storeItem'])->name('komoditas.store-item');
        Route::get('komoditas/{itemKomoditas}/detail', [PotensiKomoditasController::class, 'showItem'])->name('komoditas.show');
        Route::get('komoditas/{itemKomoditas}/ubah', [PotensiKomoditasController::class, 'editItem'])->name('komoditas.edit-item');
        Route::put('komoditas/{itemKomoditas}', [PotensiKomoditasController::class, 'updateItem'])->name('komoditas.update-item');
        Route::delete('komoditas/{itemKomoditas}', [PotensiKomoditasController::class, 'destroyItem'])->name('komoditas.destroy-item');

        // Data Penduduk Desa (berbasis RT/RW + verifikasi kiriman survei)
        Route::post('penduduk/respon/{respon}/approve', [PendudukDesaController::class, 'approveRespon'])->name('penduduk.approve');
        Route::post('penduduk/respon/{respon}/reject', [PendudukDesaController::class, 'rejectRespon'])->name('penduduk.reject');
        Route::resource('penduduk', PendudukDesaController::class);

        // Data Produsen (Petani / Peternak / Pelaku Usaha) & Potensi Produksi
        Route::get('petani-komoditas', [PetaniController::class, 'hub'])->name('petani-komoditas.index');
        Route::resource('petani', PetaniController::class);
        Route::resource('potensi', PotensiKomoditasController::class);

        // Manajemen Sesi Survei & Pertanyaan Dinamis
        Route::delete('survei-hapus-semua', [SurveiController::class, 'destroyAll'])->name('survei.destroy-all');
        Route::delete('survei/respon/{respon}', [SurveiController::class, 'destroyRespon'])->name('survei.respon.destroy');
        Route::delete('survei/pertanyaan-custom/{pertanyaanCustom}', [SurveiController::class, 'destroyCustomPertanyaan'])->name('survei.custom.destroy');
        Route::patch('survei/pertanyaan-custom/{pertanyaanCustom}/move', [SurveiController::class, 'moveCustomPertanyaan'])->name('survei.custom.move');
        Route::patch('survei/pertanyaan-custom/{pertanyaanCustom}', [SurveiController::class, 'updateCustomPertanyaan'])->name('survei.custom.update');
        Route::post('survei/{survei}/pertanyaan-custom', [SurveiController::class, 'storeCustomPertanyaan'])->name('survei.custom.store');
        Route::delete('survei/pertanyaan/{pertanyaan}', [SurveiController::class, 'destroyPertanyaan'])->name('survei.pertanyaan.destroy');
        Route::post('survei/{survei}/pertanyaan', [SurveiController::class, 'storePertanyaan'])->name('survei.pertanyaan.store');
        Route::patch('survei/{survei}/toggle-status', [SurveiController::class, 'toggleStatus'])->name('survei.toggle-status');
        Route::post('survei/{survei}/regenerate-token', [SurveiController::class, 'regenerateToken'])->name('survei.regenerate-token');
        Route::resource('survei', SurveiController::class);
    });
});
