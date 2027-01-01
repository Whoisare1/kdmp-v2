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
        $patiMasterCodes = [];
        foreach (AcuanPanenKomoditas::masterDefinitions() as $kat) {
            foreach ($kat['masters'] as $m) {
                $patiMasterCodes[] = $m['kode'];
            }
        }
        $nonPatiSlugs = AcuanPanenKomoditas::nonPatiSlugs();

        // 1. Bersihkan item beserta relasinya untuk master/komoditas di luar Kab. Pati
        if (Schema::hasTable('item_komoditas')) {
            $nonPatiItemIds = ItemKomoditas::query()
                ->whereHas('masterKomoditas', fn ($q) => $q->whereNotIn('kode', $patiMasterCodes))
                ->orWhereHas('referensiKomoditas', fn ($q) => $q->whereIn('slug', $nonPatiSlugs))
                ->pluck('id')
                ->all();

            if (! empty($nonPatiItemIds)) {
                if (Schema::hasTable('potensi_produksi_petani')) {
                    DB::table('potensi_produksi_petani')->whereIn('item_komoditas_id', $nonPatiItemIds)->delete();
                }
                if (Schema::hasTable('survei_pertanyaan_komoditas')) {
                    DB::table('survei_pertanyaan_komoditas')->whereIn('item_komoditas_id', $nonPatiItemIds)->delete();
                }
                ItemKomoditas::whereIn('id', $nonPatiItemIds)->delete();
            }
        }

        // 2. Sinkronkan 57 master murni Kab. Pati hanya bila taksonomi sudah terisi (hindari bentrok test kosong)
        $hasExistingTaxonomy = Schema::hasTable('kategori_komoditas')
            && DB::table('kategori_komoditas')->exists();
        AcuanPanenKomoditas::clearCache();
        AcuanPanenKomoditas::syncMastersAndReferensi($hasExistingTaxonomy);

        // 3. Sinkronkan nama & id_master_komoditas item eksisting yang direstrukturisasi (mis. Petis Runting -> Kuliner Khas & Tape)
        if (Schema::hasTable('item_komoditas') && Schema::hasTable('referensi_komoditas')) {
            ReferensiKomoditas::where('is_active', true)
                ->whereNotNull('master_komoditas_id')
                ->whereNotIn('slug', $nonPatiSlugs)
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
        // Sinkronisasi data master/referensi bersifat idempotent
    }
};
