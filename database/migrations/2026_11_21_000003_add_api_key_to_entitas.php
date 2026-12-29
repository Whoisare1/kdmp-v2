<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('entitas', 'api_key')) {
            Schema::table('entitas', function (Blueprint $t) {
                $t->string('api_key', 64)->nullable()->unique()->after('kode_entitas');
                $t->string('database_akuntansi', 64)->nullable()->after('api_key');
            });

            // Berikan API Key default untuk entitas yang sudah ada
            $entities = DB::table('entitas')->get();
            foreach ($entities as $e) {
                $slug = Str::slug($e->nama_entitas, '_');
                $key = 'kdmp_key_' . $slug . '_' . substr(md5($e->id_entitas . 'salt_kdmp'), 0, 8);
                DB::table('entitas')->where('id_entitas', $e->id_entitas)->update([
                    'api_key' => $key,
                    'database_akuntansi' => 'kdmp_akuntansi_v2',
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('entitas', 'api_key')) {
            Schema::table('entitas', function (Blueprint $t) {
                $t->dropColumn(['api_key', 'database_akuntansi']);
            });
        }
    }
};
