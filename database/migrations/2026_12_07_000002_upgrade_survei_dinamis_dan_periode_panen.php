<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('potensi_produksi_petani', function (Blueprint $table) {
            $table->string('periode_panen', 150)->default('Musiman')->change();
            if (! Schema::hasColumn('potensi_produksi_petani', 'pola_panen')) {
                $table->string('pola_panen', 30)->nullable()->after('periode_panen');
            }
            if (! Schema::hasColumn('potensi_produksi_petani', 'frekuensi_per_tahun')) {
                $table->unsignedSmallInteger('frekuensi_per_tahun')->nullable()->after('pola_panen');
            }
            if (! Schema::hasColumn('potensi_produksi_petani', 'interval_tahun')) {
                $table->unsignedSmallInteger('interval_tahun')->nullable()->after('frekuensi_per_tahun');
            }
            if (! Schema::hasColumn('potensi_produksi_petani', 'bulan_panen')) {
                $table->longText('bulan_panen')->nullable()->after('interval_tahun');
            }
        });
    }

    public function down(): void
    {
        Schema::table('potensi_produksi_petani', function (Blueprint $table) {
            foreach (['bulan_panen', 'interval_tahun', 'frekuensi_per_tahun', 'pola_panen'] as $col) {
                if (Schema::hasColumn('potensi_produksi_petani', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
