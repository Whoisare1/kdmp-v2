<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // -------------------------------------------------------------
        // PEMBERSIHAN TABEL & OBJEK AKUNTANSI LAMA (ERP KLASIK V1)
        // -------------------------------------------------------------
        // Hapus trigger lama yang menempel di jurnal_detail
        DB::unprepared('DROP TRIGGER IF EXISTS trg_jurnal_detail_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_jurnal_detail_no_update');

        // Hapus view agregasi lama yang membaca jurnal_header & jurnal_detail
        DB::statement('DROP VIEW IF EXISTS v_saldo_berjalan');

        // Hapus tabel lama yang tidak digunakan lagi oleh arsitektur dosen V2
        Schema::dropIfExists('buku_besar_periode');
        Schema::dropIfExists('jurnal_detail');
        Schema::dropIfExists('jurnal_header');

        // -------------------------------------------------------------
        // SKEMA AKUNTANSI V2 (FLAT, RUNNING BALANCE, PRE-POPULATED 12 BLN)
        // -------------------------------------------------------------

        // 1. TABEL JURNAL (Flat Table - Satu Lembar Tanpa Header/Detail)
        if (!Schema::hasTable('jurnal')) {
            Schema::create('jurnal', function (Blueprint $t) {
                $t->id('id_jurnal');
                $t->foreignId('id_entitas')->nullable()->constrained('entitas', 'id_entitas')->nullOnDelete();
                $t->string('nota', 50)->index()->comment('Nomor struk/bukti transaksi');
                $t->string('keterangan', 255)->nullable()->comment('Beli, Jual, Operasional, dll.');
                $t->dateTime('tanggal_transaksi')->index()->comment('Timestamp presisi jam-menit-detik');
                $t->string('kode_induk', 10)->nullable()->index();
                $t->string('kode_anak', 10)->index();
                $t->decimal('debet', 18, 2)->default(0);
                $t->decimal('kredit', 18, 2)->default(0);
                $t->decimal('saldo', 18, 2)->default(0)->comment('Running balance fisik akun');
                $t->boolean('status_posting')->default(false)->index()->comment('0 = false/antre, 1 = true/posted');
                $t->timestamps();

                $t->foreign('kode_anak')->references('kode_anak')->on('master_coa');
                $t->index(['id_entitas', 'status_posting', 'tanggal_transaksi'], 'idx_jurnal_posting');
                $t->index(['id_entitas', 'kode_anak', 'tanggal_transaksi'], 'idx_jurnal_kartu');
            });
        }

        // 2. TABEL BUKU BESAR (Struktur 12 Bulan Fisik dari Januari s.d. Desember)
        if (!Schema::hasTable('buku_besar')) {
            Schema::create('buku_besar', function (Blueprint $t) {
                $t->id('id_bukubesar');
                $t->foreignId('id_entitas')->nullable()->constrained('entitas', 'id_entitas')->nullOnDelete();
                $t->year('tahun_jurnal');
                $t->unsignedTinyInteger('bulan_jurnal')->comment('1 s.d. 12 (Januari - Desember)');
                $t->string('kode_induk', 10)->nullable()->index();
                $t->string('kode_anak', 10)->index();
                $t->decimal('debet', 18, 2)->default(0);
                $t->decimal('kredit', 18, 2)->default(0);
                $t->decimal('saldo', 18, 2)->default(0)->comment('Saldo akhir bulan');
                $t->timestamps();

                $t->unique(['id_entitas', 'tahun_jurnal', 'bulan_jurnal', 'kode_anak'], 'idx_bb_unique');
                $t->index(['id_entitas', 'tahun_jurnal', 'bulan_jurnal'], 'idx_bb_periode');
                $t->foreign('kode_anak')->references('kode_anak')->on('master_coa');
            });
        }

        // 3. TABEL NERACA (Struktur Saldo Tahunan Pembanding N-1 dan N)
        if (!Schema::hasTable('neraca')) {
            Schema::create('neraca', function (Blueprint $t) {
                $t->id('id_neraca');
                $t->foreignId('id_entitas')->nullable()->constrained('entitas', 'id_entitas')->nullOnDelete();
                $t->year('tahun_jurnal')->comment('Tahun N-1 atau Tahun N');
                $t->string('kode_induk', 10)->nullable()->index();
                $t->string('kode_anak', 10)->index();
                $t->decimal('debet', 18, 2)->default(0);
                $t->decimal('kredit', 18, 2)->default(0);
                $t->decimal('saldo', 18, 2)->default(0)->comment('Saldo akhir tahun');
                $t->timestamps();

                $t->unique(['id_entitas', 'tahun_jurnal', 'kode_anak'], 'idx_neraca_unique');
                $t->foreign('kode_anak')->references('kode_anak')->on('master_coa');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('neraca');
        Schema::dropIfExists('buku_besar');
        Schema::dropIfExists('jurnal');
    }
};
