<?php

use App\Support\AcuanPanenKomoditas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasExistingTaxonomy = Schema::hasTable('kategori_komoditas')
            && DB::table('kategori_komoditas')->exists();

        AcuanPanenKomoditas::syncMastersAndReferensi($hasExistingTaxonomy);
    }

    public function down(): void
    {
        // Tidak ada rollback penghapusan master karena penggabungan menyelamatkan relasi item.
    }
};
