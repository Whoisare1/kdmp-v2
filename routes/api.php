<?php

use App\Http\Controllers\Api\AkuntansiV2Controller;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Akuntansi V2 KDMP
|--------------------------------------------------------------------------
| Seluruh endpoint akuntansi terisolasi per entitas melalui header X-API-KEY.
*/

Route::prefix('v1/akuntansi')->middleware('throttle:60,1')->group(function () {
    // 1. Ingestion data transaksi dari Kasir (POS) dan Gudang
    Route::post('/transaksi', [AkuntansiV2Controller::class, 'catatTransaksi']);

    // 2. Eksekusi posting Stored Procedure
    Route::post('/posting', [AkuntansiV2Controller::class, 'posting']);

    // 3. Query Buku Jurnal
    Route::get('/jurnal', [AkuntansiV2Controller::class, 'getJurnal']);

    // 4. Query Buku Besar (Laporan Bulanan 12 Bulan)
    Route::get('/buku-besar', [AkuntansiV2Controller::class, 'getBukuBesar']);

    // 5. Query Neraca (Laporan Tahunan)
    Route::get('/neraca', [AkuntansiV2Controller::class, 'getNeraca']);
});
