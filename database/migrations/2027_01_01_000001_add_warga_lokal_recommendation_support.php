<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('petani') && ! Schema::hasColumn('petani', 'id_pihak')) {
            Schema::table('petani', function (Blueprint $table): void {
                $table->unsignedBigInteger('id_pihak')->nullable()->after('id_wilayah');
                $table->index('id_pihak', 'idx_petani_id_pihak');
                $table->foreign('id_pihak', 'fk_petani_master_pihak')
                    ->references('id_pihak')
                    ->on('master_pihak')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('potensi_produksi_petani')) {
            Schema::table('potensi_produksi_petani', function (Blueprint $table): void {
                if (! Schema::hasColumn('potensi_produksi_petani', 'id_barang')) {
                    $table->unsignedBigInteger('id_barang')->nullable()->after('item_komoditas_id');
                    $table->foreign('id_barang', 'fk_potensi_master_barang')
                        ->references('id_barang')
                        ->on('master_barang')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'id_satuan')) {
                    $table->unsignedBigInteger('id_satuan')->nullable()->after('id_barang');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'qty_siap_beli')) {
                    $table->decimal('qty_siap_beli', 18, 4)->nullable()->after('estimasi_volume_panen');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'qty_reserved')) {
                    $table->decimal('qty_reserved', 18, 4)->default(0)->after('qty_siap_beli');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'harga_disetujui')) {
                    $table->decimal('harga_disetujui', 18, 2)->nullable()->after('harga_satuan');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'status_verifikasi')) {
                    $table->string('status_verifikasi', 20)->default('belum_verifikasi')->after('harga_disetujui');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'diverifikasi_oleh')) {
                    $table->unsignedBigInteger('diverifikasi_oleh')->nullable()->after('status_verifikasi');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'diverifikasi_pada')) {
                    $table->dateTime('diverifikasi_pada')->nullable()->after('diverifikasi_oleh');
                }
            });

            if (! $this->indexExists('potensi_produksi_petani', 'idx_potensi_id_satuan')) {
                Schema::table('potensi_produksi_petani', function (Blueprint $table): void {
                    $table->index('id_satuan', 'idx_potensi_id_satuan');
                });
            }

            if (! $this->indexExists('potensi_produksi_petani', 'idx_potensi_verifikasi_barang')) {
                Schema::table('potensi_produksi_petani', function (Blueprint $table): void {
                    $table->index(['status_verifikasi', 'id_barang'], 'idx_potensi_verifikasi_barang');
                });
            }
        }

        if (Schema::hasTable('rekomendasi_transaksi')) {
            Schema::table('rekomendasi_transaksi', function (Blueprint $table): void {
                if (! Schema::hasColumn('rekomendasi_transaksi', 'sumber_rekomendasi')) {
                    $table->string('sumber_rekomendasi', 20)->default('desa_lain')->after('jenis_rekomendasi');
                }
                if (! Schema::hasColumn('rekomendasi_transaksi', 'sumber_pengajuan')) {
                    $table->string('sumber_pengajuan', 30)->default('antar_entitas')->after('id_pengajuan_gudang');
                }
                if (! Schema::hasColumn('rekomendasi_transaksi', 'id_potensi_petani')) {
                    $table->unsignedBigInteger('id_potensi_petani')->nullable()->after('id_pihak_mitra');
                    $table->foreign('id_potensi_petani', 'fk_rekomendasi_potensi_petani')
                        ->references('id')
                        ->on('potensi_produksi_petani')
                        ->nullOnDelete();
                }
            });

            // Izinkan NULL pada id_entitas_asal dan id_pengajuan_gudang untuk sumber warga_lokal
            Schema::table('rekomendasi_transaksi', function (Blueprint $table): void {
                $table->unsignedBigInteger('id_entitas_asal')->nullable()->change();
                $table->unsignedBigInteger('id_pengajuan_gudang')->nullable()->change();
            });

            if ($this->indexExists('rekomendasi_transaksi', 'uq_rekomendasi_pengajuan_barang_gudang')) {
                Schema::table('rekomendasi_transaksi', function (Blueprint $table): void {
                    $table->dropUnique('uq_rekomendasi_pengajuan_barang_gudang');
                });
            }

            if (! $this->indexExists('rekomendasi_transaksi', 'uq_rek_pengajuan_sumber_brg_gdg_pihak')) {
                Schema::table('rekomendasi_transaksi', function (Blueprint $table): void {
                    $table->unique(
                        ['id_pengajuan_gudang', 'sumber_rekomendasi', 'jenis_rekomendasi', 'id_barang', 'id_gudang', 'id_pihak_mitra'],
                        'uq_rek_pengajuan_sumber_brg_gdg_pihak',
                    );
                });
            }

            if (! $this->indexExists('rekomendasi_transaksi', 'idx_rekomendasi_sumber_status')) {
                Schema::table('rekomendasi_transaksi', function (Blueprint $table): void {
                    $table->index(
                        ['sumber_rekomendasi', 'id_entitas_tujuan', 'status'],
                        'idx_rekomendasi_sumber_status',
                    );
                });
            }

            if (! $this->indexExists('rekomendasi_transaksi', 'idx_rekomendasi_warga_aktif')) {
                Schema::table('rekomendasi_transaksi', function (Blueprint $table): void {
                    $table->index(
                        ['id_potensi_petani', 'id_pihak_mitra', 'status'],
                        'idx_rekomendasi_warga_aktif',
                    );
                });
            }
        }
    }

    public function down(): void
    {
        $adaDataBaru = (Schema::hasTable('petani') && DB::table('petani')->whereNotNull('id_pihak')->exists())
            || (Schema::hasTable('potensi_produksi_petani') && DB::table('potensi_produksi_petani')
                ->where(function ($query): void {
                    $query->whereNotNull('id_barang')
                        ->orWhereNotNull('id_satuan')
                        ->orWhereNotNull('qty_siap_beli')
                        ->orWhereNotNull('harga_disetujui')
                        ->orWhere('qty_reserved', '>', 0)
                        ->orWhere('status_verifikasi', '!=', 'belum_verifikasi');
                })
                ->exists())
            || (Schema::hasTable('rekomendasi_transaksi') && DB::table('rekomendasi_transaksi')
                ->where(function ($query): void {
                    $query->where('sumber_rekomendasi', '!=', 'desa_lain')
                        ->orWhere('sumber_pengajuan', '!=', 'antar_entitas')
                        ->orWhereNotNull('id_potensi_petani')
                        ->orWhereNull('id_entitas_asal')
                        ->orWhereNull('id_pengajuan_gudang');
                })
                ->exists());

        if ($adaDataBaru) {
            throw new RuntimeException(
                'Data rekomendasi warga lokal sudah ada; rollback dibatalkan agar data tidak hilang.'
            );
        }

        if (Schema::hasTable('rekomendasi_transaksi')) {
            Schema::table('rekomendasi_transaksi', function (Blueprint $table): void {
                if ($this->indexExists('rekomendasi_transaksi', 'idx_rekomendasi_warga_aktif')) {
                    $table->dropIndex('idx_rekomendasi_warga_aktif');
                }
                if ($this->indexExists('rekomendasi_transaksi', 'idx_rekomendasi_sumber_status')) {
                    $table->dropIndex('idx_rekomendasi_sumber_status');
                }
                if ($this->indexExists('rekomendasi_transaksi', 'uq_rek_pengajuan_sumber_brg_gdg_pihak')) {
                    $table->dropUnique('uq_rek_pengajuan_sumber_brg_gdg_pihak');
                }
                if (! $this->indexExists('rekomendasi_transaksi', 'uq_rekomendasi_pengajuan_barang_gudang')) {
                    $table->unique(
                        ['id_pengajuan_gudang', 'jenis_rekomendasi', 'id_barang', 'id_gudang'],
                        'uq_rekomendasi_pengajuan_barang_gudang',
                    );
                }
                $table->unsignedBigInteger('id_entitas_asal')->nullable(false)->change();
                $table->unsignedBigInteger('id_pengajuan_gudang')->nullable(false)->change();
                if (Schema::hasColumn('rekomendasi_transaksi', 'id_potensi_petani')) {
                    $table->dropForeign('fk_rekomendasi_potensi_petani');
                    $table->dropColumn('id_potensi_petani');
                }
                if (Schema::hasColumn('rekomendasi_transaksi', 'sumber_pengajuan')) {
                    $table->dropColumn('sumber_pengajuan');
                }
                if (Schema::hasColumn('rekomendasi_transaksi', 'sumber_rekomendasi')) {
                    $table->dropColumn('sumber_rekomendasi');
                }
            });
        }

        if (Schema::hasTable('potensi_produksi_petani')) {
            Schema::table('potensi_produksi_petani', function (Blueprint $table): void {
                if ($this->indexExists('potensi_produksi_petani', 'idx_potensi_id_satuan')) {
                    $table->dropIndex('idx_potensi_id_satuan');
                }
                if ($this->indexExists('potensi_produksi_petani', 'idx_potensi_verifikasi_barang')) {
                    $table->dropIndex('idx_potensi_verifikasi_barang');
                }
                if (Schema::hasColumn('potensi_produksi_petani', 'id_barang')) {
                    $table->dropForeign('fk_potensi_master_barang');
                }
                $columns = array_values(array_filter([
                    'id_barang', 'id_satuan', 'qty_siap_beli', 'qty_reserved',
                    'harga_disetujui', 'status_verifikasi', 'diverifikasi_oleh', 'diverifikasi_pada',
                ], fn (string $col): bool => Schema::hasColumn('potensi_produksi_petani', $col)));
                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('petani') && Schema::hasColumn('petani', 'id_pihak')) {
            Schema::table('petani', function (Blueprint $table): void {
                $table->dropForeign('fk_petani_master_pihak');
                $table->dropIndex('idx_petani_id_pihak');
                $table->dropColumn('id_pihak');
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            return collect(DB::select("PRAGMA index_list('{$table}')"))
                ->contains(fn ($index): bool => ($index->name ?? '') === $indexName);
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $indexName)
            ->exists();
    }
};
