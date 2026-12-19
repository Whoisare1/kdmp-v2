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

        // Jangan menimpa aturan BTF yang sudah diatur secara manual oleh entitas.
        if (DB::table('setting_jurnal')->where('jenis_trx', 'BTF')->exists()) {
            return;
        }

        $akunTersedia = DB::table('master_coa')->pluck('kode_anak')->all();
        $aturan = config('akuntansi.setting_jurnal_default.BTF', []);

        // COA SQLite yang dipakai proyek ini memiliki 1123, tetapi belum memiliki 11231.
        // Gunakan akun persediaan yang tersedia agar aturan transfer dapat diposting.
        foreach ($aturan as &$baris) {
            if ($baris[0] === '11231' && ! in_array('11231', $akunTersedia, true)) {
                if (! in_array('1123', $akunTersedia, true)) {
                    return;
                }
                $baris[0] = '1123';
            }
        }
        unset($baris);

        foreach ($aturan as [$kodeAkun]) {
            if (! in_array($kodeAkun, $akunTersedia, true)) {
                return;
            }
        }

        $rows = [];
        foreach ($aturan as $index => [$kodeAkun, $sisi, $nilai]) {
            $rows[] = [
                'jenis_trx' => 'BTF',
                'urut' => $index + 1,
                'kode_anak' => $kodeAkun,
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
        // Aturan jurnal dapat dikustomisasi; jangan hapus otomatis saat rollback.
    }
};
