<?php

use App\Models\Master\ItemKomoditas;
use App\Support\AcuanPanenKomoditas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('item_komoditas')
            && Schema::hasTable('referensi_komoditas')
            && Schema::hasColumn('item_komoditas', 'lama_panen_min_hari')
        ) {
            // Amankan aturan item manual ke tabel terpisah `referensi_komoditas` sebelum kolom aturan dilepas dari `item_komoditas`
            DB::table('item_komoditas')
                ->whereNull('referensi_komoditas_id')
                ->where(function ($q): void {
                    $q->whereNotNull('lama_panen_min_hari')
                        ->orWhereNotNull('lama_panen_teks');
                })
                ->get()
                ->each(function ($row): void {
                    $master = DB::table('master_komoditas')->where('id', $row->id_master_komoditas)->first();
                    $kat = $master ? DB::table('kategori_komoditas')->where('id', $master->id_kategori)->first() : null;
                    $min = $row->lama_panen_min_hari ? (int) $row->lama_panen_min_hari : null;
                    $max = $row->lama_panen_max_hari ? (int) $row->lama_panen_max_hari : $min;
                    $jeda = (int) ($row->jeda_siklus_hari ?? 0);
                    $tipe = $row->tipe_siklus ?: 'siklus';
                    $pred = \App\Models\Master\ReferensiKomoditas::hitungPrediksiPanen($min, $max, $jeda, $tipe, $row->prediksi_panen_per_tahun);

                    $refId = DB::table('referensi_komoditas')->insertGetId([
                        'master_komoditas_id' => $row->id_master_komoditas,
                        'master_kode' => $master?->kode ?: 'CUSTOM',
                        'slug' => 'custom-' . substr(Str::slug($row->nama ?: 'item'), 0, 50) . '-' . $row->id,
                        'nama' => $row->nama,
                        'kategori_kode' => $kat?->kode ?: 'PERTANIAN',
                        'kelompok_nama' => $master?->nama ?: 'Komoditas Desa',
                        'satuan_standar' => $row->satuan_standar ?: 'kg',
                        'alias_kata_kunci' => json_encode([mb_strtolower((string) $row->nama)], JSON_UNESCAPED_UNICODE),
                        'tipe_siklus' => $tipe,
                        'lama_panen_min_hari' => $min,
                        'lama_panen_max_hari' => $max,
                        'jeda_siklus_hari' => $jeda,
                        'lama_panen_teks' => $row->lama_panen_teks ?: (AcuanPanenKomoditas::formatHariTeks($min, $max) ?: 'Siklus khusus'),
                        'durasi_keterangan' => $row->lama_panen_teks ?: 'Aturan siklus khusus',
                        'frekuensi_min_tahun' => $pred['min'],
                        'frekuensi_max_tahun' => $pred['max'],
                        'prediksi_panen_per_tahun' => $pred['prediksi'],
                        'rentang_panen_teks' => $pred['rentang'],
                        'sumber_referensi' => $row->sumber_referensi ?: 'Aturan Item Khusus',
                        'is_active' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('item_komoditas')
                        ->where('id', $row->id)
                        ->update(['referensi_komoditas_id' => $refId]);
                });

            Schema::table('item_komoditas', function (Blueprint $table): void {
                foreach ([
                    'lama_panen_min_hari',
                    'lama_panen_max_hari',
                    'jeda_siklus_hari',
                    'lama_panen_teks',
                    'tipe_siklus',
                    'prediksi_panen_per_tahun',
                    'sumber_referensi',
                ] as $col) {
                    if (Schema::hasColumn('item_komoditas', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        ItemKomoditas::clearSchemaCache();

        $hasExistingTaxonomy = Schema::hasTable('kategori_komoditas')
            && DB::table('kategori_komoditas')->exists();
        AcuanPanenKomoditas::syncMastersAndReferensi($hasExistingTaxonomy);

        if (Schema::hasTable('potensi_produksi_petani') && Schema::hasTable('referensi_komoditas')) {
            $mingguanItemIds = DB::table('item_komoditas')
                ->join('referensi_komoditas', 'item_komoditas.referensi_komoditas_id', '=', 'referensi_komoditas.id')
                ->where('referensi_komoditas.tipe_siklus', 'mingguan')
                ->pluck('item_komoditas.id')
                ->all();

            if (! empty($mingguanItemIds)) {
                DB::table('potensi_produksi_petani')
                    ->whereIn('item_komoditas_id', $mingguanItemIds)
                    ->where('pola_panen', 'mingguan')
                    ->update([
                        'frekuensi_per_tahun' => 48,
                        'periode_panen' => 'Mingguan (Setiap Minggu)',
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('item_komoditas', function (Blueprint $table): void {
            if (! Schema::hasColumn('item_komoditas', 'lama_panen_min_hari')) {
                $table->unsignedSmallInteger('lama_panen_min_hari')->nullable()->after('satuan_standar');
                $table->unsignedSmallInteger('lama_panen_max_hari')->nullable()->after('lama_panen_min_hari');
                $table->unsignedSmallInteger('jeda_siklus_hari')->default(0)->after('lama_panen_max_hari');
                $table->string('lama_panen_teks', 120)->nullable()->after('jeda_siklus_hari');
                $table->string('tipe_siklus', 30)->nullable()->after('lama_panen_teks');
                $table->unsignedSmallInteger('prediksi_panen_per_tahun')->nullable()->after('tipe_siklus');
                $table->string('sumber_referensi', 150)->nullable()->after('prediksi_panen_per_tahun');
            }
        });

        ItemKomoditas::clearSchemaCache();
    }
};
