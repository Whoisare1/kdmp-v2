<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $reconciliationViewSql = null;
        if (DB::getDriverName() === 'sqlite') {
            $reconciliationViewSql = DB::table('sqlite_master')
                ->where('type', 'view')
                ->where('name', 'v_rekonsiliasi_konsinyasi')
                ->value('sql');

            if ($reconciliationViewSql) {
                DB::statement('DROP VIEW IF EXISTS v_rekonsiliasi_konsinyasi');
            }
        }

        $this->ensurePartyPrimaryKey();

        $this->addMissingColumns('pengiriman_konsinyasi', [
            'jenis_pemilik' => fn (Blueprint $table) => $table->string('jenis_pemilik', 20)->default('entitas')->after('id_penawaran_barter'),
            'id_pihak_pemilik' => fn (Blueprint $table) => $table->foreignId('id_pihak_pemilik')->nullable()->after('id_entitas_pemilik'),
            'alamat_asal' => fn (Blueprint $table) => $table->text('alamat_asal')->nullable()->after('id_gudang_asal'),
        ]);
        $this->addMissingColumns('stok_konsinyasi', [
            'id_pihak_pemilik' => fn (Blueprint $table) => $table->foreignId('id_pihak_pemilik')->nullable()->after('id_entitas_pemilik'),
        ]);

        $this->setNullable('pengiriman_konsinyasi', 'id_entitas_pemilik');
        $this->setNullable('pengiriman_konsinyasi', 'id_gudang_asal');
        $this->setNullable('stok_konsinyasi', 'id_entitas_pemilik');
        $this->addPartyForeignKey('pengiriman_konsinyasi');
        $this->addPartyForeignKey('stok_konsinyasi');

        if ($reconciliationViewSql) {
            DB::unprepared($reconciliationViewSql);
        }
    }

    public function down(): void
    {
        if (
            DB::table('pengiriman_konsinyasi')->where('jenis_pemilik', 'pihak')->exists()
            || DB::table('stok_konsinyasi')->whereNotNull('id_pihak_pemilik')->exists()
        ) {
            throw new RuntimeException('Pengiriman dengan pemilik perorangan masih ada; data harus ditangani sebelum rollback.');
        }

        if (
            DB::table('pengiriman_konsinyasi')->whereNull('id_entitas_pemilik')->exists()
            || DB::table('pengiriman_konsinyasi')->whereNull('id_gudang_asal')->exists()
            || DB::table('stok_konsinyasi')->whereNull('id_entitas_pemilik')->exists()
        ) {
            throw new RuntimeException('Data pemilik atau gudang asal kosong; skema tidak dapat dikembalikan dengan aman.');
        }

        Schema::table('stok_konsinyasi', function (Blueprint $table): void {
            $table->dropForeign(['id_pihak_pemilik']);
            $table->dropColumn('id_pihak_pemilik');
            $table->foreignId('id_entitas_pemilik')->nullable(false)->change();
        });

        Schema::table('pengiriman_konsinyasi', function (Blueprint $table): void {
            $table->dropForeign(['id_pihak_pemilik']);
            $table->dropColumn(['jenis_pemilik', 'id_pihak_pemilik', 'alamat_asal']);
            $table->foreignId('id_entitas_pemilik')->nullable(false)->change();
            $table->foreignId('id_gudang_asal')->nullable(false)->change();
        });
    }

    private function ensurePartyPrimaryKey(): void
    {
        $hasPrimaryKey = collect(Schema::getIndexes('master_pihak'))
            ->contains(fn (array $index): bool => (bool) ($index['primary'] ?? false));

        if ($hasPrimaryKey) {
            return;
        }

        $hasNullIds = DB::table('master_pihak')->whereNull('id_pihak')->exists();
        $hasDuplicateIds = DB::table('master_pihak')
            ->select('id_pihak')
            ->groupBy('id_pihak')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasNullIds || $hasDuplicateIds) {
            throw new RuntimeException('master_pihak.id_pihak harus unik dan tidak kosong sebelum primary key dibuat.');
        }

        Schema::table('master_pihak', function (Blueprint $table): void {
            $table->primary('id_pihak');
        });
    }

    private function addMissingColumns(string $tableName, array $columns): void
    {
        foreach ($columns as $columnName => $definition) {
            if (Schema::hasColumn($tableName, $columnName)) {
                continue;
            }

            Schema::table($tableName, $definition);
        }
    }

    private function setNullable(string $tableName, string $columnName): void
    {
        $column = collect(Schema::getColumns($tableName))->firstWhere('name', $columnName);

        if ($column === null || $column['nullable']) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columnName): void {
            $table->foreignId($columnName)->nullable()->change();
        });
    }

    private function addPartyForeignKey(string $tableName): void
    {
        $hasForeignKey = collect(Schema::getForeignKeys($tableName))->contains(
            fn (array $foreignKey): bool => $foreignKey['columns'] === ['id_pihak_pemilik']
                && $foreignKey['foreign_table'] === 'master_pihak'
                && $foreignKey['foreign_columns'] === ['id_pihak'],
        );

        if ($hasForeignKey) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->foreign('id_pihak_pemilik')
                ->references('id_pihak')
                ->on('master_pihak');
        });
    }
};
