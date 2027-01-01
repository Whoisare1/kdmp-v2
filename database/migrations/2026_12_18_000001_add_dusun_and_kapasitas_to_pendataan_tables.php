<?php

use App\Support\AlamatHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('petani') && ! Schema::hasColumn('petani', 'dusun')) {
            Schema::table('petani', function (Blueprint $table) {
                $table->string('dusun', 100)->nullable()->after('nomor_hp');
            });
        }

        if (Schema::hasTable('potensi_produksi_petani')) {
            Schema::table('potensi_produksi_petani', function (Blueprint $table) {
                if (! Schema::hasColumn('potensi_produksi_petani', 'kapasitas_produksi')) {
                    $table->decimal('kapasitas_produksi', 12, 2)->nullable()->after('luas_lahan_ha');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'satuan_kapasitas')) {
                    $table->string('satuan_kapasitas', 30)->nullable()->after('kapasitas_produksi');
                }
                if (! Schema::hasColumn('potensi_produksi_petani', 'tanggal_pendataan')) {
                    $table->date('tanggal_pendataan')->nullable()->after('periode_panen');
                }
            });
        }

        // Backfill non-destruktif kolom dusun pada data petani lama dari awalan alamat
        if (Schema::hasTable('petani') && Schema::hasColumn('petani', 'dusun')) {
            $petaniRows = DB::table('petani')
                ->whereNull('dusun')
                ->whereNotNull('alamat')
                ->get(['id', 'alamat']);

            foreach ($petaniRows as $row) {
                $extracted = AlamatHelper::extractDusunFromAddress((string) $row->alamat);
                if ($extracted !== null && $extracted !== '') {
                    DB::table('petani')
                        ->where('id', $row->id)
                        ->update(['dusun' => $extracted]);
                }
            }
        }

        // Backfill non-destruktif tanggal_pendataan dan kapasitas_produksi dari luas_lahan_ha lama
        if (Schema::hasTable('potensi_produksi_petani')) {
            $potensiRows = DB::table('potensi_produksi_petani')
                ->get(['id', 'luas_lahan_ha', 'kapasitas_produksi', 'satuan_kapasitas', 'tanggal_pendataan', 'created_at']);

            foreach ($potensiRows as $row) {
                $updates = [];

                if ($row->tanggal_pendataan === null) {
                    $dateStr = $row->created_at ? substr((string) $row->created_at, 0, 10) : date('Y-m-d');
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
                        $updates['tanggal_pendataan'] = $dateStr;
                    }
                }

                if ($row->kapasitas_produksi === null && $row->luas_lahan_ha !== null && (float) $row->luas_lahan_ha > 0) {
                    $updates['kapasitas_produksi'] = (float) $row->luas_lahan_ha;
                    $updates['satuan_kapasitas'] = $row->satuan_kapasitas ?: 'ha';
                }

                if ($updates !== []) {
                    DB::table('potensi_produksi_petani')
                        ->where('id', $row->id)
                        ->update($updates);
                }
            }
        }

        // Rapikan pengelompokan item "bebek madura" (jika ada di kategori selain Peternakan) ke Master Bebek -> Peternakan
        if (
            Schema::hasTable('kategori_komoditas')
            && Schema::hasTable('master_komoditas')
            && Schema::hasTable('item_komoditas')
        ) {
            $katPeternakan = DB::table('kategori_komoditas')
                ->whereRaw("UPPER(kode) = 'PETERNAKAN'")
                ->first();

            if ($katPeternakan) {
                $bebekMadura = DB::table('item_komoditas')
                    ->whereRaw("LOWER(TRIM(nama)) = 'bebek madura'")
                    ->first();

                if ($bebekMadura) {
                    $oldMasterId = $bebekMadura->id_master_komoditas;
                    $masterBebek = DB::table('master_komoditas')
                        ->where('id_kategori', $katPeternakan->id)
                        ->whereRaw("LOWER(TRIM(nama)) = 'bebek'")
                        ->first();

                    if (! $masterBebek) {
                        $newMasterId = DB::table('master_komoditas')->insertGetId([
                            'id_kategori' => $katPeternakan->id,
                            'kode' => 'BEBEK',
                            'nama' => 'Bebek',
                            'is_active' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } else {
                        $newMasterId = $masterBebek->id;
                    }

                    DB::table('item_komoditas')
                        ->where('id', $bebekMadura->id)
                        ->update([
                            'id_master_komoditas' => $newMasterId,
                            'nama' => 'Bebek Madura',
                            'updated_at' => now(),
                        ]);

                    if ($oldMasterId && (int) $oldMasterId !== (int) $newMasterId) {
                        $remainingItems = DB::table('item_komoditas')->where('id_master_komoditas', $oldMasterId)->count();
                        $remainingRefs = Schema::hasTable('referensi_komoditas')
                            ? DB::table('referensi_komoditas')->where('master_komoditas_id', $oldMasterId)->count()
                            : 0;
                        $oldMaster = DB::table('master_komoditas')->where('id', $oldMasterId)->first();

                        if (
                            $remainingItems === 0
                            && $remainingRefs === 0
                            && $oldMaster
                            && strtolower(trim((string) $oldMaster->nama)) === 'bebek'
                        ) {
                            DB::table('master_komoditas')->where('id', $oldMasterId)->delete();
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('potensi_produksi_petani')) {
            Schema::table('potensi_produksi_petani', function (Blueprint $table) {
                foreach (['tanggal_pendataan', 'satuan_kapasitas', 'kapasitas_produksi'] as $col) {
                    if (Schema::hasColumn('potensi_produksi_petani', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('petani') && Schema::hasColumn('petani', 'dusun')) {
            Schema::table('petani', function (Blueprint $table) {
                $table->dropColumn('dusun');
            });
        }
    }
};
