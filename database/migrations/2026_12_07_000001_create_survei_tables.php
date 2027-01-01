<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('survei_sesi')) {
            Schema::create('survei_sesi', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_wilayah')->constrained('wilayah')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('pengguna')->nullOnDelete();
                $table->string('judul', 150);
                $table->unsignedSmallInteger('tahun');
                $table->unsignedTinyInteger('bulan')->nullable();
                $table->string('periode_jadwal', 30)->default('awal_tahun');
                $table->string('jenis_survei', 30)->default('komoditas');
                $table->string('status', 20)->default('aktif');
                $table->date('tanggal_mulai')->nullable();
                $table->date('tanggal_selesai')->nullable();
                $table->string('token', 64)->unique();
                $table->string('token_komoditas', 64)->unique();
                $table->string('token_penduduk', 64)->unique();
                $table->text('catatan')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('survei_pertanyaan_komoditas')) {
            Schema::create('survei_pertanyaan_komoditas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('survei_sesi_id')->constrained('survei_sesi')->cascadeOnDelete();
                $table->foreignId('item_komoditas_id')->constrained('item_komoditas')->cascadeOnDelete();
                $table->string('teks_pertanyaan', 255);
                $table->unsignedInteger('urutan')->default(1);
                $table->timestamps();

                $table->unique(['survei_sesi_id', 'item_komoditas_id'], 'survei_sesi_item_unique');
            });
        }

        if (! Schema::hasTable('survei_respon_pendataan')) {
            Schema::create('survei_respon_pendataan', function (Blueprint $table) {
                $table->id();
                $table->foreignId('survei_sesi_id')->constrained('survei_sesi')->cascadeOnDelete();
                $table->foreignId('id_wilayah')->constrained('wilayah')->cascadeOnDelete();
                $table->string('jenis', 30);
                $table->string('nama_pengisi', 150);
                $table->string('kontak_pengisi', 30)->nullable();
                $table->foreignId('petani_id')->nullable()->constrained('petani')->nullOnDelete();
                $table->foreignId('penduduk_desa_id')->nullable()->constrained('penduduk_desa')->nullOnDelete();
                $table->string('ringkasan', 255)->nullable();
                $table->longText('data_snapshot')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_respon_pendataan');
        Schema::dropIfExists('survei_pertanyaan_komoditas');
        Schema::dropIfExists('survei_sesi');
    }
};
