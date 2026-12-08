<?php

use App\Http\Controllers\Akuntansi\AsetTetapController;
use App\Http\Controllers\Akuntansi\DashboardController as AkuntansiDashboardController;
use App\Http\Controllers\Akuntansi\JurnalController;
use App\Http\Controllers\Akuntansi\LaporanController;
use App\Http\Controllers\Akuntansi\TutupBukuController;
use App\Http\Controllers\Akuntansi\SaldoAwalController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoPeranController;
use App\Http\Controllers\Gudang\GudangDashboardController;
use App\Http\Controllers\Publik\EtalasePublikController;
use App\Http\Controllers\Gudang\PencocokanSurplusDefisitController;
use App\Http\Controllers\Gudang\BatchController;
use App\Http\Controllers\Gudang\KartuStokController;
use App\Http\Controllers\Gudang\KerusakanBarangController;
use App\Http\Controllers\Gudang\OpnameController;
use App\Http\Controllers\Gudang\PermintaanAntarEntitasController;
use App\Http\Controllers\Gudang\VerifikasiPermintaanPengadaanController;
use App\Http\Controllers\Gudang\PenerimaanBarangController;
use App\Http\Controllers\Gudang\StokController;
use App\Http\Controllers\Keuangan\HutangController;
use App\Http\Controllers\Keuangan\KasTransaksiController;
use App\Http\Controllers\Keuangan\PelunasanController;
use App\Http\Controllers\Keuangan\PiutangController;
use App\Http\Controllers\Keuangan\SimpananController;
use App\Http\Controllers\Konsinyasi\PengirimanKonsinyasiController;
use App\Http\Controllers\Konsinyasi\RekonsiliasiController;
use App\Http\Controllers\Konsinyasi\ReturKonsinyasiController;
use App\Http\Controllers\Konsinyasi\SetoranKonsinyasiController;
use App\Http\Controllers\Konsinyasi\StokKonsinyasiController;
use App\Http\Controllers\Konsinyasi\SusutKonsinyasiController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Master\BarangController;
use App\Http\Controllers\Master\CoaController;
use App\Http\Controllers\Master\GudangController as MasterGudangController;
use App\Http\Controllers\Master\KasBankController;
use App\Http\Controllers\Master\KomoditasController;
use App\Http\Controllers\Master\EntitasController;
use App\Http\Controllers\Master\PihakController;
use App\Http\Controllers\Master\SatuanController;
use App\Http\Controllers\Master\PenggunaKoperasiController;
use App\Http\Controllers\Pembelian\PembelianController;
use App\Http\Controllers\Pembelian\ReturPembelianController;
use App\Http\Controllers\Penjualan\PenjualanController;
use App\Http\Controllers\Penjualan\ReturPenjualanController;
use App\Http\Controllers\Perencanaan\DashboardM2Controller;
use App\Http\Controllers\Perencanaan\DemografiController;
use App\Http\Controllers\Perencanaan\KebutuhanKomoditasController;
use App\Http\Controllers\Perencanaan\LaporanM2Controller;
use App\Http\Controllers\Perencanaan\NeracaKomoditasController;
use App\Http\Controllers\Perencanaan\PerbandinganHargaController;
use App\Http\Controllers\Perencanaan\PermintaanPengadaanController;
use App\Http\Controllers\Perencanaan\PotensiProduksiController;
use App\Http\Controllers\Perencanaan\RekomendasiPengadaanDesaController;
use App\Http\Controllers\Perencanaan\StandarKebutuhanController;
use Illuminate\Support\Facades\Route;

Route::get('/', \App\Http\Controllers\LandingController::class)->name('landing');

// ===== Zona Publik Lintas Entitas (Bisa Diakses Tanpa Login maupun Seluruh Entitas) =====
Route::get('/publik/komoditas', [EtalasePublikController::class, 'komoditas'])->name('publik.komoditas');

// ===== Simulator & Switcher Peran Demo (Login Otomatis & Sinkronisasi Alur) =====
Route::post('/demo/switch-peran', [DemoPeranController::class, 'switchPeran'])->name('demo.switch-peran');

Route::middleware('auth')->get('/home', function () {
    return redirect()->route('dashboard');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
});

// ===== Modul Survei Lapangan KDMP =====
require __DIR__ . '/survei.php';

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/notifikasi', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifikasi/{id}/dibaca', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])
        ->name('notifications.read');

    // ===== Modul Master Komoditas, Pendataan Desa, dan Laporan =====
    require __DIR__ . '/routes_pendataan_laporan.php';

    // ===== SUPER ADMIN =====
    Route::middleware('super_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Admin\SuperAdminController::class, 'dashboard'])->name('dashboard');
        Route::post('/approve/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'approve'])->name('approve');
    });

    // ===== M0 â€” Master & Periode =====
    Route::prefix('master')->name('master.')->group(function () {
        // Daftar seluruh entitas (lintas desa) hanya untuk super admin.
        Route::resource('entitas', EntitasController::class)->middleware('super_admin');
        Route::resource('komoditas', KomoditasController::class);
        Route::resource('satuan', SatuanController::class);
        Route::get('barang/stok-minimum', [\App\Http\Controllers\Master\StokMinimumBarangController::class, 'index'])
            ->name('barang.stok-minimum.index');
        Route::patch('barang/stok-minimum/{idBarang}', [\App\Http\Controllers\Master\StokMinimumBarangController::class, 'update'])
            ->name('barang.stok-minimum.update');
        Route::get('barang/hubungkan', [BarangController::class, 'hubungkan'])
            ->name('barang.hubungkan.create');
        Route::post('barang/hubungkan', [BarangController::class, 'storeHubungkan'])
            ->name('barang.hubungkan.store');
        Route::resource('barang', BarangController::class);
        Route::resource('pihak', PihakController::class);
        Route::resource('kas-bank', KasBankController::class);
        Route::resource('gudang', MasterGudangController::class);
        Route::resource('coa', CoaController::class);
        Route::resource('pengguna', PenggunaKoperasiController::class)->middleware('peran:manajer');
    });



    // ===== M2/M3 â€” Kalkulasi Kebutuhan & Perencanaan =====
    Route::prefix('perencanaan')->name('perencanaan.')->middleware('peran:manajer')->group(function () {
        Route::get('dashboard', [DashboardM2Controller::class, 'index'])->name('dashboard');
        Route::resource('demografi', DemografiController::class);
        Route::resource('potensi-produksi', PotensiProduksiController::class);
        Route::post('potensi-produksi/komoditas', [PotensiProduksiController::class, 'storeKomoditas'])
            ->name('potensi-produksi.komoditas.store');
        Route::resource('standar-kebutuhan', StandarKebutuhanController::class);
        Route::post('kebutuhan-komoditas/master', [KebutuhanKomoditasController::class, 'simpanMaster'])
            ->name('kebutuhan-komoditas.master');
        Route::post('kebutuhan-komoditas/kalkulasi', [KebutuhanKomoditasController::class, 'kalkulasi'])
            ->name('kebutuhan-komoditas.kalkulasi');
        Route::resource('kebutuhan-komoditas', KebutuhanKomoditasController::class)
            ->only(['index', 'show']);
        Route::resource('neraca-komoditas', NeracaKomoditasController::class)
            ->only(['index', 'show']);
        Route::post('neraca-komoditas/{hasil}/ajukan-ke-gudang', [NeracaKomoditasController::class, 'ajukanKeGudang'])
            ->name('neraca-komoditas.ajukan-ke-gudang');
        Route::get('laporan', [LaporanM2Controller::class, 'index'])->name('laporan.index');
        Route::resource('perbandingan-harga', PerbandinganHargaController::class);
        Route::get('rekomendasi-pengadaan', [PermintaanPengadaanController::class, 'index'])
            ->name('rekomendasi-pengadaan.index');
        Route::get('permintaan-pengadaan/from-hasil/{hasil}', [PermintaanPengadaanController::class, 'fromHasil'])
            ->name('permintaan-pengadaan.from-hasil');
        Route::post('rekomendasi-pengadaan', [RekomendasiPengadaanDesaController::class, 'store'])
            ->name('rekomendasi-pengadaan.store');
        Route::post('rekomendasi-pengadaan/{id}/setujui', [RekomendasiPengadaanDesaController::class, 'setujui'])
            ->name('rekomendasi-pengadaan.setujui');
        Route::post('permintaan-pengadaan/{id}/ajukan', [PermintaanPengadaanController::class, 'ajukan'])
            ->name('permintaan-pengadaan.ajukan');
        Route::get('permintaan-pengadaan/daftar', [PermintaanPengadaanController::class, 'daftar'])
            ->name('permintaan-pengadaan.daftar');
        Route::resource('permintaan-pengadaan', PermintaanPengadaanController::class);
    });

    // ===== M4 â€” Gudang =====
    Route::prefix('gudang')->name('gudang.')->middleware('peran:admin_gudang')->group(function () {
        Route::get('/', [GudangDashboardController::class, 'index'])->name('index');
        Route::get('rekomendasi-pengadaan/kirim', [PermintaanPengadaanController::class, 'index'])
            ->name('rekomendasi-pengadaan.kirim');
        Route::post('rekomendasi-pengadaan/kirim', [RekomendasiPengadaanDesaController::class, 'store'])
            ->name('rekomendasi-pengadaan.kirim.store');
        Route::get('rekomendasi-pengadaan', [RekomendasiPengadaanDesaController::class, 'inbox'])
            ->name('rekomendasi-pengadaan.index');
        Route::post('rekomendasi-pengadaan/{id}/setujui', [RekomendasiPengadaanDesaController::class, 'setujui'])
            ->name('rekomendasi-pengadaan.setujui');
        Route::post('rekomendasi-pengadaan/{id}/tolak', [RekomendasiPengadaanDesaController::class, 'tolak'])
            ->name('rekomendasi-pengadaan.tolak');
        Route::get('permintaan-pengadaan', [VerifikasiPermintaanPengadaanController::class, 'index'])
            ->name('permintaan-pengadaan.index');
        Route::get('permintaan-pengadaan/{id}', [VerifikasiPermintaanPengadaanController::class, 'show'])
            ->whereNumber('id')->name('permintaan-pengadaan.show');
        Route::post('permintaan-pengadaan/{id}/setujui', [VerifikasiPermintaanPengadaanController::class, 'setujui'])
            ->whereNumber('id')->name('permintaan-pengadaan.setujui');
        Route::post('permintaan-pengadaan/{id}/tolak', [VerifikasiPermintaanPengadaanController::class, 'tolak'])
            ->whereNumber('id')->name('permintaan-pengadaan.tolak');
        Route::get('pencocokan-surplus-defisit', [PencocokanSurplusDefisitController::class, 'index'])
            ->name('pencocokan-surplus-defisit.index');
        Route::post('permintaan-antar-entitas', [PermintaanAntarEntitasController::class, 'store'])
            ->name('permintaan-antar-entitas.store');
        Route::patch('permintaan-antar-entitas/{id}/status', [PermintaanAntarEntitasController::class, 'respond'])
            ->whereNumber('id')->name('permintaan-antar-entitas.respond');
        Route::patch('permintaan-antar-entitas/{id}/lempar', [PermintaanAntarEntitasController::class, 'dispatch'])
            ->whereNumber('id')->name('permintaan-antar-entitas.dispatch');
        Route::get('batch', [BatchController::class, 'index'])->name('batch.index');
        Route::patch('batch/{idBatch}/klasifikasikan-stok-awal', [BatchController::class, 'klasifikasikanStokAwal'])
            ->name('batch.klasifikasikan-stok-awal');
        Route::resource('penerimaan', PenerimaanBarangController::class);
        Route::patch('opname/{id}/approve', [OpnameController::class, 'approve'])->name('opname.approve');
        Route::resource('opname', OpnameController::class);
        Route::resource('kerusakan', KerusakanBarangController::class);
        Route::get('kartu-stok/export-csv', [KartuStokController::class, 'exportCsv'])->name('kartu-stok.export');
        Route::resource('kartu-stok', KartuStokController::class)->only(['index', 'show']);
        Route::resource('stok', StokController::class)->only(['index', 'show']);
    });

    // ===== M5 Ã¢â‚¬â€ Pembelian =====
    Route::prefix('pembelian')->name('pembelian.')->middleware('peran:pembelian,admin_gudang')->group(function () {
    Route::resource('pembelian', PembelianController::class);
    Route::get('pembelian/{pembelian}/invoice', [PembelianController::class, 'invoice'])
        ->name('pembelian.invoice');

    Route::patch('pembelian/{pembelian}/approve', [PembelianController::class, 'approve'])
        ->name('approve');

    Route::patch('pembelian/{pembelian}/ajukan-akuntansi', [PembelianController::class, 'ajukanAkuntansi'])
        ->name('ajukan-akuntansi');

    Route::patch('pembelian/{pembelian}/cancel', [PembelianController::class, 'cancel'])
        ->name('cancel');

    Route::get('pembelian/{pembelian}/grn/create', [PembelianController::class, 'createGrn'])
        ->name('create-grn');

    Route::post('pembelian/{pembelian}/grn', [PembelianController::class, 'storeGrn'])
        ->name('store-grn');

    Route::get('pembelian/{pembelian}/retur', [PembelianController::class, 'showRetur'])
        ->name('show-retur');

    Route::resource('retur', ReturPembelianController::class);
    Route::get('retur/{retur}/invoice', [ReturPembelianController::class, 'invoice'])
        ->name('retur.invoice');
    Route::patch('retur/{retur}/ajukan-akuntansi', [ReturPembelianController::class, 'ajukanAkuntansi'])
        ->name('retur.ajukan-akuntansi');
    });

    // ===== M6 â€” Penjualan =====
    Route::prefix('penjualan')->name('penjualan.')->middleware('peran:kasir')->group(function () {
        Route::patch('penjualan/{penjualan}/post-jurnal', [PenjualanController::class, 'postJurnal'])->name('penjualan.post-jurnal');
        Route::resource('penjualan', PenjualanController::class);
        Route::resource('retur', ReturPenjualanController::class);
    });

    // ===== M7 â€” Konsinyasi Antar Desa =====
    Route::prefix('konsinyasi')->name('konsinyasi.')->group(function () {
        Route::get('pengiriman/{id}/posting', [PengirimanKonsinyasiController::class, 'postingPage'])
            ->name('pengiriman.posting-page');
        Route::post('pengiriman/{id}/posting', [PengirimanKonsinyasiController::class, 'posting'])
            ->name('pengiriman.posting');
        Route::patch('pengiriman/{id}/terima', [PengirimanKonsinyasiController::class, 'terima'])
            ->name('pengiriman.terima');
        Route::resource('pengiriman', PengirimanKonsinyasiController::class);
        Route::resource('stok', StokKonsinyasiController::class)->only(['index', 'show']);
        Route::resource('retur', ReturKonsinyasiController::class)->only(['index', 'create', 'store']);
        Route::resource('susut', SusutKonsinyasiController::class)->only(['index', 'create', 'store']);
        Route::resource('setoran', SetoranKonsinyasiController::class);
        Route::get('rekonsiliasi', [RekonsiliasiController::class, 'index'])->name('rekonsiliasi.index');
    });

    // ===== M8/M9 â€” Keuangan & Akuntansi (fokus pendalaman besok) =====
    Route::prefix('keuangan')->name('keuangan.')->middleware(['peran:akuntan,kasir', 'idempotent'])->group(function () {
        Route::resource('piutang', PiutangController::class)->only(['index', 'show']);
        Route::resource('hutang', HutangController::class)->only(['index', 'show']);
        // AJAX: ambil piutang/hutang terbuka milik pihak tertentu (harus SEBELUM resource)
        Route::get('pelunasan/pihak/{pihak}/terbuka', [PelunasanController::class, 'terbuka'])
            ->name('pelunasan.terbuka');
        // Pelunasan tidak bisa di-edit/hapus setelah posted â€” pembatalan via jurnal balik
        Route::resource('pelunasan', PelunasanController::class)->except(['edit', 'update', 'destroy']);
        Route::resource('kas-transaksi', KasTransaksiController::class);
        Route::resource('simpanan', SimpananController::class);
    });

    Route::prefix('akuntansi')->name('akuntansi.')->middleware(['peran:akuntan', 'idempotent'])->group(function () {
        Route::get('dashboard', [AkuntansiDashboardController::class, 'index'])->name('dashboard');
        Route::post('jurnal/posting-semua', [JurnalController::class, 'postingSemua'])->name('jurnal.posting-semua');
        Route::post('jurnal/proses-gudang', [JurnalController::class, 'prosesGudang'])->name('jurnal.proses-gudang');
        Route::resource('jurnal', JurnalController::class)->only(['index', 'show', 'store']);
        Route::post('jurnal/{id}/balik', [JurnalController::class, 'balik'])->name('jurnal.balik');
        Route::get('saldo-awal', [SaldoAwalController::class, 'index'])->name('saldo-awal.index');
        Route::post('saldo-awal', [SaldoAwalController::class, 'store'])->name('saldo-awal.store');
        Route::resource('aset-tetap', AsetTetapController::class);
        Route::get('tutup-buku', [TutupBukuController::class, 'index'])->name('tutup-buku.index');
        Route::post('tutup-buku', [TutupBukuController::class, 'store'])->name('tutup-buku.store');

        Route::prefix('laporan')->name('laporan.')->group(function () {
            Route::get('buku-besar', [LaporanController::class, 'bukuBesar'])->name('buku-besar');
            Route::get('neraca', [LaporanController::class, 'neraca'])->name('neraca');
            Route::get('neraca/export-csv', [LaporanController::class, 'exportNeracaCsv'])->name('neraca.export');
            Route::get('laba-rugi', [LaporanController::class, 'labaRugi'])->name('laba-rugi');
            Route::get('laba-rugi/export-csv', [LaporanController::class, 'exportLabaRugiCsv'])->name('laba-rugi.export');
            Route::get('arus-kas', [LaporanController::class, 'arusKas'])->name('arus-kas');
        });
    });
});

Route::post('/admin/set-entitas', function (\Illuminate\Http\Request $request) {
    if (auth()->user()->id_entitas === null) {
        if ($request->id_entitas) {
            $request->session()->put('entitas_aktif_pilihan', $request->id_entitas);
        } else {
            $request->session()->forget('entitas_aktif_pilihan');
        }
    }
    return back();
})->name('admin.set_entitas')->middleware(['auth', 'super_admin']);
