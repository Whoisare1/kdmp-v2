<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengguna')) {
            throw new RuntimeException('Tabel pengguna tidak ditemukan.');
        }

        $idColumn = collect(Schema::getColumns('pengguna'))
            ->firstWhere('name', 'id');

        if (
            $idColumn === null
            || $idColumn['nullable']
            || ! str_contains($idColumn['type'], 'bigint')
            || ! str_contains($idColumn['type'], 'unsigned')
        ) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: pengguna.id harus berupa BIGINT UNSIGNED NOT NULL.'
            );
        }

        $duplicateIdExists = DB::table('pengguna')
            ->select('id')
            ->groupBy('id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        $nullIdExists = DB::table('pengguna')->whereNull('id')->exists();

        if ($duplicateIdExists || $nullIdExists) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: ditemukan ID pengguna duplikat atau NULL.'
            );
        }

        $primaryKeyColumns = DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'pengguna')
            ->where('INDEX_NAME', 'PRIMARY')
            ->orderBy('SEQ_IN_INDEX')
            ->pluck('COLUMN_NAME')
            ->all();

        if ($primaryKeyColumns !== [] && $primaryKeyColumns !== ['id']) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: primary key tabel pengguna tidak sesuai.'
            );
        }

        if ($primaryKeyColumns === [] || ! $idColumn['auto_increment']) {
            DB::statement(
                'ALTER TABLE `pengguna` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT'
                .($primaryKeyColumns === [] ? ', ADD PRIMARY KEY (`id`)' : '')
            );
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration perbaikan primary key pengguna tidak boleh di-rollback otomatis.'
        );
    }
};
