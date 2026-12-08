<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE hasil_kalkulasi MODIFY status ENUM('draft', 'disetujui', 'resmi') NOT NULL DEFAULT 'draft'");
        }

        DB::table('hasil_kalkulasi')
            ->where('status', 'disetujui')
            ->update(['status' => 'resmi']);

        Schema::table('permintaan_pengadaan', function (Blueprint $table): void {
            $table->foreignId('id_rekomendasi')
                ->nullable()
                ->unique()
                ->constrained('rekomendasi_pengadaan_desa', 'id_rekomendasi');
        });
    }

    public function down(): void
    {
        Schema::table('permintaan_pengadaan', function (Blueprint $table): void {
            $table->dropForeign(['id_rekomendasi']);
            $table->dropUnique(['id_rekomendasi']);
            $table->dropColumn('id_rekomendasi');
        });

        DB::table('hasil_kalkulasi')
            ->where('status', 'resmi')
            ->update(['status' => 'disetujui']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE hasil_kalkulasi MODIFY status ENUM('draft', 'disetujui') NOT NULL DEFAULT 'draft'");
        }
    }
};
