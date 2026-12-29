<?php

use App\Services\TenantAkuntansiService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Migration resmi penyelarasan Arsitektur Akuntansi V2 (Konsep Dosen) + Provisioning Tenant.
 *
 * Saat deploy ke hosting (VPS/cPanel), cukup jalankan:
 *   php artisan migrate
 *
 * Yang dilakukan migration ini secara otomatis & idempoten:
 *   1. Melepas foreign key lama di database utama yang merujuk ke tabel akuntansi.
 *   2. Menghapus tabel/view/SP akuntansi lama dari database utama (karena akuntansi
 *      dipisah ke database masing-masing entitas: kdmp_acc_{id}).
 *   3. Memastikan kolom `api_key` dan `database_akuntansi` tersedia di tabel `entitas`.
 *   4. Menjalankan provisioning otomatis seluruh database akuntansi entitas terdaftar
 *      dengan tepat 6 tabel konsep dosen:
 *        - master_coa
 *        - jurnal (flat + kolom saldo berjalan + kolom sumber)
 *        - buku_besar (12 bulan pre-calculated + rollup induk)
 *        - neraca (tahunan N-1 & N)
 *        - periode_tutup (hanya bulan yang sudah ditutup)
 *        - setting_jurnal (aturan jurnal otomatis per jenis transaksi)
 *      beserta seluruh Stored Procedure (tanpa VIEW v_saldo_berjalan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        $legacyTables = [
            'periode_akuntansi',
            'config_shu',
            'buku_besar_periode',
            'jurnal_detail',
            'jurnal_header',
            'jurnal',
            'buku_besar',
            'neraca',
            'master_detail_transaksi',
            'master_transaksi',
            'master_coa',
        ];

        // 1. Hapus view, trigger, & stored procedure akuntansi lama di database utama
        DB::unprepared('DROP VIEW IF EXISTS v_saldo_berjalan');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_jurnal_detail_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_jurnal_detail_no_update');

        foreach ([
            'sp_post_jurnal',
            'sp_tutup_tahun',
            'sp_jurnal_pembalik',
            'sp_posting_jurnal_v2',
            'sp_inisialisasi_buku_besar_v2',
            'sp_input_saldo_awal_v2',
        ] as $sp) {
            DB::unprepared("DROP PROCEDURE IF EXISTS {$sp}");
        }

        // 2. Lepas seluruh Foreign Key di database utama yang merujuk ke tabel akuntansi lama
        $placeholders = implode(',', array_fill(0, count($legacyTables), '?'));
        $foreignKeys = DB::select(
            "SELECT TABLE_NAME, CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME IN ({$placeholders})",
            $legacyTables
        );

        foreach ($foreignKeys as $fk) {
            try {
                DB::statement("ALTER TABLE `{$fk->TABLE_NAME}` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
            } catch (\Throwable $e) {
                Log::warning("Lewati drop FK {$fk->TABLE_NAME}.{$fk->CONSTRAINT_NAME}: " . $e->getMessage());
            }
        }

        // 3. Hapus tabel-tabel akuntansi lama dari database utama
        Schema::disableForeignKeyConstraints();
        foreach ($legacyTables as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();

        // 4. Pastikan kolom integrasi tenant akuntansi tersedia di tabel entitas
        if (Schema::hasTable('entitas')) {
            Schema::table('entitas', function (Blueprint $table) {
                if (! Schema::hasColumn('entitas', 'api_key')) {
                    $table->string('api_key', 100)->nullable()->unique()->after('status');
                }
                if (! Schema::hasColumn('entitas', 'database_akuntansi')) {
                    $table->string('database_akuntansi', 100)->nullable()->after('api_key');
                }
            });
        }

        // 4b. Sinkronkan kode akun COA V2 pada master_unit_usaha (agar deploy fresh via migrate tidak membawa kode V1 1123/511)
        if (Schema::hasTable('master_unit_usaha')) {
            DB::table('master_unit_usaha')
                ->where('kode_unit_usaha', 'SEMBAKO')
                ->update([
                    'kode_akun_persediaan' => '11231',
                    'kode_akun_pendapatan_anggota' => '41',
                    'kode_akun_pendapatan_non_anggota' => '41',
                    'kode_akun_hpp' => '431',
                ]);

            DB::table('master_unit_usaha')
                ->where('kode_unit_usaha', 'APOTEK')
                ->update([
                    'kode_akun_persediaan' => '11232',
                    'kode_akun_pendapatan_anggota' => '41',
                    'kode_akun_pendapatan_non_anggota' => '41',
                    'kode_akun_hpp' => '432',
                ]);
        }

        // 5. Sinkronkan / buat 6 tabel + SP + COA + setting_jurnal di semua database tenant
        if (Schema::hasTable('entitas')) {
            try {
                TenantAkuntansiService::provisionAllTenants();
            } catch (\Throwable $e) {
                // Aman untuk shared hosting bila privilege CREATE DATABASE dibatasi;
                // user dapat menjalankan `php artisan akuntansi:init-tenants` setelah membuat DB di cPanel.
                Log::warning('Provisioning tenant akuntansi saat migrate: ' . $e->getMessage());
            }
        }
    }

    public function down(): void
    {
        // Migration penyelarasan arsitektur V2 bersifat satu arah agar tidak merusak database tenant.
    }
};
