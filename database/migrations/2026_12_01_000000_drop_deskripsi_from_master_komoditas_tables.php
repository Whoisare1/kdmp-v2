<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('kategori_komoditas', function (Blueprint $table) {
            if (Schema::hasColumn('kategori_komoditas', 'deskripsi')) {
                $table->dropColumn('deskripsi');
            }
        });

        Schema::table('master_komoditas', function (Blueprint $table) {
            if (Schema::hasColumn('master_komoditas', 'deskripsi')) {
                $table->dropColumn('deskripsi');
            }
        });

        Schema::table('item_komoditas', function (Blueprint $table) {
            if (Schema::hasColumn('item_komoditas', 'deskripsi')) {
                $table->dropColumn('deskripsi');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kategori_komoditas', function (Blueprint $table) {
            $table->text('deskripsi')->nullable()->after('nama');
        });

        Schema::table('master_komoditas', function (Blueprint $table) {
            $table->text('deskripsi')->nullable()->after('nama');
        });

        Schema::table('item_komoditas', function (Blueprint $table) {
            $table->text('deskripsi')->nullable()->after('satuan_standar');
        });
    }
};
