<?php

use App\Support\AcuanPanenKomoditas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('referensi_komoditas')) {
            Schema::table('referensi_komoditas', function (Blueprint $table) {
                if (! Schema::hasColumn('referensi_komoditas', 'master_komoditas_id')) {
                    $table->foreignId('master_komoditas_id')
                        ->nullable()
                        ->after('id')
                        ->constrained('master_komoditas')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('referensi_komoditas', 'master_kode')) {
                    $table->string('master_kode', 40)->nullable()->after('kategori_kode');
                }
            });

            // Hapus entri lama di referensi_komoditas yang slug-nya berubah atau tidak ada di katalog faktual terbaru
            $validSlugs = array_column(AcuanPanenKomoditas::catalogDefinitions(), 'slug');
            DB::table('referensi_komoditas')->whereNotIn('slug', $validSlugs)->delete();
        }

        // Hanya menyentuh kategori/master jika DB sudah di-seed (live/dev), agar test RefreshDatabase yang membuat kategori sendiri di setUp() tetap bersih.
        $hasExistingTaxonomy = Schema::hasTable('kategori_komoditas')
            && DB::table('kategori_komoditas')->exists();

        AcuanPanenKomoditas::syncMastersAndReferensi($hasExistingTaxonomy);
    }

    public function down(): void
    {
        if (Schema::hasTable('referensi_komoditas')) {
            Schema::table('referensi_komoditas', function (Blueprint $table) {
                if (Schema::hasColumn('referensi_komoditas', 'master_komoditas_id')) {
                    $table->dropConstrainedForeignId('master_komoditas_id');
                }
                if (Schema::hasColumn('referensi_komoditas', 'master_kode')) {
                    $table->dropColumn('master_kode');
                }
            });
        }
    }
};
