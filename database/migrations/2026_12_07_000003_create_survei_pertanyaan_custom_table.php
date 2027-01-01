<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('survei_pertanyaan_custom')) {
            Schema::create('survei_pertanyaan_custom', function (Blueprint $table) {
                $table->id();
                $table->foreignId('survei_sesi_id')->constrained('survei_sesi')->cascadeOnDelete();
                $table->string('teks_pertanyaan', 255);
                $table->string('deskripsi', 255)->nullable();
                $table->string('tipe_jawaban', 30)->default('teks_singkat');
                $table->json('opsi_pilihan')->nullable();
                $table->boolean('wajib')->default(false);
                $table->unsignedInteger('urutan')->default(1);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_pertanyaan_custom');
    }
};
