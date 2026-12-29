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

        if (! Schema::hasTable('item_komoditas') || ! Schema::hasTable('master_komoditas') || ! Schema::hasTable('kategori_komoditas')) {
            return;
        }

        $ekrafKategoriIds = DB::table('kategori_komoditas')
            ->where(function ($q): void {
                $q->whereIn('kode', ['EKRAF_PANGAN', 'EKRAF_NON_PANGAN'])
                    ->orWhere('kode', 'like', '%EKRAF%')
                    ->orWhere('nama', 'like', '%Ekonomi Kreatif%')
                    ->orWhere('nama', 'like', '%Ekraf%');
            })
            ->pluck('id')
            ->all();

        if (empty($ekrafKategoriIds)) {
            return;
        }

        $ekrafMasterIds = DB::table('master_komoditas')
            ->whereIn('id_kategori', $ekrafKategoriIds)
            ->pluck('id')
            ->all();

        if (empty($ekrafMasterIds)) {
            return;
        }

        $ekrafItemIds = DB::table('item_komoditas')
            ->whereIn('id_master_komoditas', $ekrafMasterIds)
            ->pluck('id')
            ->all();

        if (empty($ekrafItemIds)) {
            return;
        }

        DB::table('item_komoditas')
            ->whereIn('id', $ekrafItemIds)
            ->update([
                'satuan_standar' => 'pcs',
                'tipe_siklus' => 'bulanan',
                'lama_panen_min_hari' => 30,
                'lama_panen_max_hari' => 30,
                'jeda_siklus_hari' => 0,
                'lama_panen_teks' => 'Per bulan (12x/thn)',
                'prediksi_panen_per_tahun' => 12,
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('potensi_produksi_petani')) {
            DB::table('potensi_produksi_petani')
                ->whereIn('item_komoditas_id', $ekrafItemIds)
                ->update([
                    'satuan' => 'pcs',
                    'pola_panen' => 'bulanan',
                    'frekuensi_per_tahun' => 12,
                    'interval_tahun' => 1,
                    'bulan_panen' => json_encode(range(1, 12)),
                    'periode_panen' => 'Bulanan (Jan–Des)',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Standardisasi Ekraf menjadi pcs & siklus bulanan tidak memerlukan rollback destruktif.
    }
};
