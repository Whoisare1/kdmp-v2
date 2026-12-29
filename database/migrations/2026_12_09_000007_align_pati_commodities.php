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

        if (
            $hasExistingTaxonomy
            && Schema::hasTable('item_komoditas')
            && Schema::hasTable('master_komoditas')
        ) {
            $nonPatiMasterKodes = [
                'KENTANG', 'TALAS', 'WORTEL', 'KUBIS', 'SELADA', 'SELEDRI',
                'NANAS', 'SALAK', 'MANGGIS', 'DUKU', 'BUAH_NAGA', 'STROBERI',
                'ANGGUR', 'TEH', 'SAWIT', 'KARET', 'BUNGA',
                'KELINCI', 'WALET', 'RUMPUT_LAUT',
            ];

            $nonPatiSlugs = [
                'beras-merah-hitam', 'sorgum', 'wijen',
                'kedelai-edamame', 'kacang-kapri', 'kacang-merah', 'kacang-koro', 'kecipir',
                'ubi-cilembu', 'kentang-granola', 'kentang-atlantik',
                'talas-bogor', 'talas-beneng', 'talas-jepang', 'wortel',
                'paprika', 'bawang-putih', 'bawang-bombay', 'kucai', 'tomat-ceri',
                'sawi-putih', 'kubis', 'brokoli-kembang-kol', 'selada', 'seledri',
                'nanas', 'salak', 'manggis', 'duku', 'buah-naga', 'stroberi', 'anggur',
                'pala-kemiri-vanili', 'pucuk-teh', 'kelapa-sawit',
                'gula-aren', 'gula-semut', 'karet', 'bunga-potong',
                'daging-sapi-bali', 'daging-sapi-madura', 'daging-sapi-afkir',
                'daging-domba-garut', 'susu-kerbau', 'daging-kelinci', 'sarang-walet',
                'ikan-sidat', 'ikan-kerapu', 'ikan-tuna-cakalang', 'rumput-laut',
            ];

            $masterIdsToClear = DB::table('master_komoditas')
                ->whereIn('kode', $nonPatiMasterKodes)
                ->pluck('id')
                ->all();

            $refIdsToClear = Schema::hasTable('referensi_komoditas')
                ? DB::table('referensi_komoditas')->whereIn('slug', $nonPatiSlugs)->pluck('id')->all()
                : [];

            $protectedItemIds = Schema::hasTable('survei_pertanyaan_komoditas')
                ? DB::table('survei_pertanyaan_komoditas')->pluck('item_komoditas_id')->all()
                : [];

            $itemQuery = DB::table('item_komoditas');
            if (! empty($masterIdsToClear) || ! empty($refIdsToClear)) {
                $itemQuery->where(function ($q) use ($masterIdsToClear, $refIdsToClear): void {
                    if (! empty($masterIdsToClear)) {
                        $q->whereIn('id_master_komoditas', $masterIdsToClear);
                    }
                    if (! empty($refIdsToClear)) {
                        $q->orWhereIn('referensi_komoditas_id', $refIdsToClear);
                    }
                });

                if (! empty($protectedItemIds)) {
                    $itemQuery->whereNotIn('id', $protectedItemIds);
                }

                $itemIdsToDelete = $itemQuery->pluck('id')->all();

                if (! empty($itemIdsToDelete)) {
                    if (Schema::hasTable('potensi_produksi_petani')) {
                        DB::table('potensi_produksi_petani')
                            ->whereIn('item_komoditas_id', $itemIdsToDelete)
                            ->delete();
                    }
                    DB::table('item_komoditas')->whereIn('id', $itemIdsToDelete)->delete();
                }
            }
        }

        AcuanPanenKomoditas::syncMastersAndReferensi($hasExistingTaxonomy);
    }

    public function down(): void
    {
        // Penyelarasan komoditas Kabupaten Pati tidak memerlukan rollback destruktif.
    }
};
