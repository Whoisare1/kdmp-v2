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
        if (! Schema::hasTable('referensi_komoditas')) {
            Schema::create('referensi_komoditas', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('nama', 150);
                $table->string('kategori_kode', 40)->default('PERTANIAN');
                $table->string('kelompok_nama', 100);
                $table->string('satuan_standar', 30)->default('kg');
                $table->longText('alias_kata_kunci')->nullable();
                $table->string('tipe_siklus', 30)->default('siklus');
                $table->unsignedSmallInteger('lama_panen_min_hari')->nullable();
                $table->unsignedSmallInteger('lama_panen_max_hari')->nullable();
                $table->unsignedSmallInteger('jeda_siklus_hari')->default(0);
                $table->string('lama_panen_teks', 120);
                $table->string('durasi_keterangan', 255);
                $table->unsignedSmallInteger('frekuensi_min_tahun')->default(1);
                $table->unsignedSmallInteger('frekuensi_max_tahun')->default(1);
                $table->unsignedSmallInteger('prediksi_panen_per_tahun')->default(1);
                $table->string('rentang_panen_teks', 60)->default('1');
                $table->string('sumber_referensi', 150)->nullable();
                $table->text('catatan_budidaya')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['kategori_kode', 'is_active']);
            });
        }

        Schema::table('item_komoditas', function (Blueprint $table) {
            if (! Schema::hasColumn('item_komoditas', 'referensi_komoditas_id')) {
                $table->foreignId('referensi_komoditas_id')
                    ->nullable()
                    ->after('id_master_komoditas')
                    ->constrained('referensi_komoditas')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('item_komoditas', 'lama_panen_min_hari')) {
                $table->unsignedSmallInteger('lama_panen_min_hari')->nullable()->after('satuan_standar');
            }
            if (! Schema::hasColumn('item_komoditas', 'lama_panen_max_hari')) {
                $table->unsignedSmallInteger('lama_panen_max_hari')->nullable()->after('lama_panen_min_hari');
            }
            if (! Schema::hasColumn('item_komoditas', 'jeda_siklus_hari')) {
                $table->unsignedSmallInteger('jeda_siklus_hari')->default(0)->after('lama_panen_max_hari');
            }
            if (! Schema::hasColumn('item_komoditas', 'lama_panen_teks')) {
                $table->string('lama_panen_teks', 120)->nullable()->after('jeda_siklus_hari');
            }
            if (! Schema::hasColumn('item_komoditas', 'tipe_siklus')) {
                $table->string('tipe_siklus', 30)->nullable()->after('lama_panen_teks');
            }
            if (! Schema::hasColumn('item_komoditas', 'prediksi_panen_per_tahun')) {
                $table->unsignedSmallInteger('prediksi_panen_per_tahun')->nullable()->after('tipe_siklus');
            }
            if (! Schema::hasColumn('item_komoditas', 'sumber_referensi')) {
                $table->string('sumber_referensi', 150)->nullable()->after('prediksi_panen_per_tahun');
            }
        });

        // Isi tabel referensi_komoditas di backend database dengan katalog komoditas & lama panennya
        $now = now();
        foreach (AcuanPanenKomoditas::catalogDefinitions() as $def) {
            DB::table('referensi_komoditas')->updateOrInsert(
                ['slug' => $def['slug']],
                [
                    'nama' => $def['nama'],
                    'kategori_kode' => $def['kategori_kode'],
                    'kelompok_nama' => $def['kelompok_nama'],
                    'satuan_standar' => $def['satuan_standar'],
                    'alias_kata_kunci' => json_encode($def['alias_kata_kunci'], JSON_UNESCAPED_UNICODE),
                    'tipe_siklus' => $def['tipe_siklus'],
                    'lama_panen_min_hari' => $def['lama_panen_min_hari'],
                    'lama_panen_max_hari' => $def['lama_panen_max_hari'],
                    'jeda_siklus_hari' => $def['jeda_siklus_hari'],
                    'lama_panen_teks' => $def['lama_panen_teks'],
                    'durasi_keterangan' => $def['durasi_keterangan'],
                    'frekuensi_min_tahun' => $def['frekuensi_min_tahun'],
                    'frekuensi_max_tahun' => $def['frekuensi_max_tahun'],
                    'prediksi_panen_per_tahun' => $def['prediksi_panen_per_tahun'],
                    'rentang_panen_teks' => $def['rentang_panen_teks'],
                    'sumber_referensi' => $def['sumber_referensi'],
                    'catatan_budidaya' => $def['catatan_budidaya'],
                    'is_active' => $def['is_active'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        AcuanPanenKomoditas::clearCache();

        // Hapus item_komoditas tanpa petani (kecuali yang sedang terpasang di pertanyaan survei aktif)
        $orphanQuery = DB::table('item_komoditas')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('potensi_produksi_petani')
                    ->whereColumn('potensi_produksi_petani.item_komoditas_id', 'item_komoditas.id');
            });

        if (Schema::hasTable('survei_pertanyaan_komoditas')) {
            $orphanQuery->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('survei_pertanyaan_komoditas')
                    ->whereColumn('survei_pertanyaan_komoditas.item_komoditas_id', 'item_komoditas.id');
            });
        }

        $orphanQuery->delete();

        // Backfill kolom lama panen & prediksi/tahun pada item_komoditas yang masih bertahan (punya petani/pertanyaan)
        $remaining = \App\Models\Master\ItemKomoditas::with('masterKomoditas')->get();
        foreach ($remaining as $item) {
            $item->syncInfoPanen();
            $item->saveQuietly();
        }
    }

    public function down(): void
    {
        Schema::table('item_komoditas', function (Blueprint $table) {
            if (Schema::hasColumn('item_komoditas', 'referensi_komoditas_id')) {
                $table->dropConstrainedForeignId('referensi_komoditas_id');
            }
            foreach ([
                'sumber_referensi',
                'prediksi_panen_per_tahun',
                'tipe_siklus',
                'lama_panen_teks',
                'jeda_siklus_hari',
                'lama_panen_max_hari',
                'lama_panen_min_hari',
            ] as $col) {
                if (Schema::hasColumn('item_komoditas', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('referensi_komoditas');
    }
};
