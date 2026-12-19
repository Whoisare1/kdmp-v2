<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('periode_tutup')) {
            Schema::create('periode_tutup', function (Blueprint $table) {
                $table->unsignedSmallInteger('tahun_jurnal');
                $table->unsignedTinyInteger('bulan_jurnal');
                $table->dateTime('tgl_tutup');
                $table->string('user_tutup', 100);
                $table->primary(['tahun_jurnal', 'bulan_jurnal']);
            });
        }

        if (! Schema::hasTable('setting_jurnal')) {
            Schema::create('setting_jurnal', function (Blueprint $table) {
                $table->string('jenis_trx', 20);
                $table->unsignedTinyInteger('urut');
                $table->string('kode_anak', 10);
                $table->char('sisi', 1);
                $table->string('nilai', 10)->default('NILAI');
                $table->primary(['jenis_trx', 'urut']);
                $table->foreign('kode_anak')->references('kode_anak')->on('master_coa');
            });
        }

        if (Schema::hasTable('master_coa') && Schema::hasTable('setting_jurnal')) {
            $akunTersedia = DB::table('master_coa')->pluck('kode_anak')->all();
            $jenisTersedia = DB::table('setting_jurnal')->distinct()->pluck('jenis_trx')->all();
            $barisBaru = [];

            foreach (config('akuntansi.setting_jurnal_default', []) as $jenis => $aturan) {
                if (in_array($jenis, $jenisTersedia, true)) {
                    continue;
                }

                foreach ($aturan as $index => [$kodeAnak, $sisi, $nilai]) {
                    if (! in_array($kodeAnak, $akunTersedia, true)) {
                        continue 2;
                    }

                    $barisBaru[] = [
                        'jenis_trx' => $jenis,
                        'urut' => $index + 1,
                        'kode_anak' => $kodeAnak,
                        'sisi' => $sisi,
                        'nilai' => $nilai,
                    ];
                }
            }

            if ($barisBaru !== []) {
                DB::table('setting_jurnal')->insert($barisBaru);
            }
        }
    }

    public function down(): void
    {
        // Tabel dapat berisi aturan jurnal yang sudah disesuaikan operator.
        // Migration ini sengaja tidak menghapus data saat di-rollback.
    }
};
