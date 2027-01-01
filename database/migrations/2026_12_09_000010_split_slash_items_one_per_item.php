<?php

use App\Models\Master\ItemKomoditas;
use App\Models\Master\ReferensiKomoditas;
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

        AcuanPanenKomoditas::clearCache();
        AcuanPanenKomoditas::syncMastersAndReferensi($hasExistingTaxonomy);

        if ($hasExistingTaxonomy && Schema::hasTable('item_komoditas') && Schema::hasTable('referensi_komoditas')) {
            ReferensiKomoditas::where('is_active', true)
                ->whereNotNull('master_komoditas_id')
                ->get()
                ->each(function (ReferensiKomoditas $ref): void {
                    ItemKomoditas::where('referensi_komoditas_id', $ref->id)->update([
                        'id_master_komoditas' => $ref->master_komoditas_id,
                        'nama' => $ref->nama,
                        'satuan_standar' => $ref->satuan_standar ?: 'kg',
                    ]);
                });
        }
    }

    public function down(): void
    {
        // Sinkronisasi penamaan item tanpa "/" bersifat idempotent
    }
};
