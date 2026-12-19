<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('setting_jurnal') || ! Schema::hasTable('master_coa')) {
            return;
        }

        if (DB::table('setting_jurnal')->where('jenis_trx', 'BTU')->exists()) {
            return;
        }

        $akunTersedia = DB::table('master_coa')->pluck('kode_anak')->all();
        $aturan = config('akuntansi.setting_jurnal_default.BTU', []);

        foreach ($aturan as [$kodeAnak]) {
            if (! in_array($kodeAnak, $akunTersedia, true)) {
                return;
            }
        }

        $rows = [];
        foreach ($aturan as $index => [$kodeAnak, $sisi, $nilai]) {
            $rows[] = [
                'jenis_trx' => 'BTU',
                'urut' => $index + 1,
                'kode_anak' => $kodeAnak,
                'sisi' => $sisi,
                'nilai' => $nilai,
            ];
        }

        if ($rows !== []) {
            DB::table('setting_jurnal')->insert($rows);
        }
    }

    public function down(): void
    {
        // Aturan dapat diedit sesuai kebijakan entitas; jangan hapus otomatis.
    }
};
