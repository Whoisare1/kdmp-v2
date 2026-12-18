<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Setelah COA dipindahkan ke database akuntansi tenant, database utama
     * tidak lagi memiliki tabel master_coa. Lepaskan FK legacy yang masih
     * menunjuk ke tabel tersebut agar seeder master dapat berjalan.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite' || Schema::hasTable('master_coa')) {
            return;
        }

        $foreignKeys = DB::select(
            "SELECT TABLE_NAME, CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME = 'master_coa'"
        );

        foreach ($foreignKeys as $foreignKey) {
            DB::statement(sprintf(
                'ALTER TABLE `%s` DROP FOREIGN KEY `%s`',
                str_replace('`', '``', $foreignKey->TABLE_NAME),
                str_replace('`', '``', $foreignKey->CONSTRAINT_NAME),
            ));
        }
    }

    public function down(): void
    {
        // FK legacy tidak dipulihkan karena master_coa sudah berada di database tenant.
    }
};
