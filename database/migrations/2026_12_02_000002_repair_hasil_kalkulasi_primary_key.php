<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hasil_kalkulasi')) {
            throw new RuntimeException('Tabel hasil_kalkulasi tidak ditemukan.');
        }

        $idColumn = collect(Schema::getColumns('hasil_kalkulasi'))
            ->firstWhere('name', 'id_hasil');

        if (
            $idColumn === null
            || $idColumn['nullable']
            || ! str_contains($idColumn['type'], 'bigint')
            || ! str_contains($idColumn['type'], 'unsigned')
        ) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: hasil_kalkulasi.id_hasil harus berupa BIGINT UNSIGNED NOT NULL.'
            );
        }

        $duplicateIdExists = DB::table('hasil_kalkulasi')
            ->select('id_hasil')
            ->groupBy('id_hasil')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        $nullIdExists = DB::table('hasil_kalkulasi')->whereNull('id_hasil')->exists();

        if ($duplicateIdExists || $nullIdExists) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: ditemukan ID hasil kalkulasi duplikat atau NULL.'
            );
        }

        $primaryKeyColumns = DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'hasil_kalkulasi')
            ->where('INDEX_NAME', 'PRIMARY')
            ->orderBy('SEQ_IN_INDEX')
            ->pluck('COLUMN_NAME')
            ->all();

        if ($primaryKeyColumns !== [] && $primaryKeyColumns !== ['id_hasil']) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: primary key tabel hasil_kalkulasi tidak sesuai.'
            );
        }

        if ($primaryKeyColumns === [] || ! $idColumn['auto_increment']) {
            DB::statement(
                'ALTER TABLE `hasil_kalkulasi` MODIFY `id_hasil` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT'
                .($primaryKeyColumns === [] ? ', ADD PRIMARY KEY (`id_hasil`)' : '')
            );
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration perbaikan primary key hasil_kalkulasi tidak boleh di-rollback otomatis.'
        );
    }
};
