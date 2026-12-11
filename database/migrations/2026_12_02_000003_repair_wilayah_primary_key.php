<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wilayah')) {
            throw new RuntimeException('Tabel wilayah tidak ditemukan.');
        }

        $idColumn = collect(Schema::getColumns('wilayah'))
            ->firstWhere('name', 'id');

        if (
            $idColumn === null
            || $idColumn['nullable']
            || ! str_contains($idColumn['type'], 'bigint')
            || ! str_contains($idColumn['type'], 'unsigned')
        ) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: wilayah.id harus berupa BIGINT UNSIGNED NOT NULL.'
            );
        }

        $duplicateIdExists = DB::table('wilayah')
            ->select('id')
            ->groupBy('id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        $nullIdExists = DB::table('wilayah')->whereNull('id')->exists();

        if ($duplicateIdExists || $nullIdExists) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: ditemukan ID wilayah duplikat atau NULL.'
            );
        }

        $primaryKeyColumns = DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'wilayah')
            ->where('INDEX_NAME', 'PRIMARY')
            ->orderBy('SEQ_IN_INDEX')
            ->pluck('COLUMN_NAME')
            ->all();

        if ($primaryKeyColumns !== [] && $primaryKeyColumns !== ['id']) {
            throw new RuntimeException(
                'Perbaikan dibatalkan: primary key tabel wilayah tidak sesuai.'
            );
        }

        if ($primaryKeyColumns === [] || ! $idColumn['auto_increment']) {
            DB::statement(
                'ALTER TABLE `wilayah` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT'
                .($primaryKeyColumns === [] ? ', ADD PRIMARY KEY (`id`)' : '')
            );
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration perbaikan primary key wilayah tidak boleh di-rollback otomatis.'
        );
    }
};
