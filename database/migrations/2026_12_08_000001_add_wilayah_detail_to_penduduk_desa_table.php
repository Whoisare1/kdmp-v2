<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penduduk_desa', function (Blueprint $table) {
            if (! Schema::hasColumn('penduduk_desa', 'dusun')) {
                $table->string('dusun', 100)->nullable()->after('tahun');
            }
            if (! Schema::hasColumn('penduduk_desa', 'rt')) {
                $table->string('rt', 10)->nullable()->after('dusun');
            }
            if (! Schema::hasColumn('penduduk_desa', 'rw')) {
                $table->string('rw', 10)->nullable()->after('rt');
            }
        });

        // Buat index non-unik terlebih dahulu agar FK id_wilayah tetap memiliki index di MySQL sebelum unique lama dihapus.
        Schema::table('penduduk_desa', function (Blueprint $table) {
            $table->index(['id_wilayah', 'tahun'], 'penduduk_desa_wilayah_tahun_idx');
            $table->index(['id_wilayah', 'dusun', 'rt'], 'penduduk_desa_wilayah_dusun_rt_idx');
        });

        Schema::table('penduduk_desa', function (Blueprint $table) {
            $table->dropUnique('penduduk_desa_tahun_unik');
        });
    }

    public function down(): void
    {
        Schema::table('penduduk_desa', function (Blueprint $table) {
            $table->unique(['id_wilayah', 'tahun'], 'penduduk_desa_tahun_unik');
        });

        Schema::table('penduduk_desa', function (Blueprint $table) {
            $table->dropIndex('penduduk_desa_wilayah_dusun_rt_idx');
            $table->dropIndex('penduduk_desa_wilayah_tahun_idx');
        });

        Schema::table('penduduk_desa', function (Blueprint $table) {
            $dropCols = array_values(array_filter(
                ['rw', 'rt', 'dusun'],
                fn (string $col) => Schema::hasColumn('penduduk_desa', $col)
            ));
            if ($dropCols !== []) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
