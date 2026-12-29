<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survei_respon_pendataan', function (Blueprint $table) {
            if (! Schema::hasColumn('survei_respon_pendataan', 'status_verifikasi')) {
                $table->string('status_verifikasi', 20)->default('disetujui')->after('jenis');
            }
            if (! Schema::hasColumn('survei_respon_pendataan', 'diverifikasi_oleh')) {
                $table->foreignId('diverifikasi_oleh')->nullable()->after('status_verifikasi')->constrained('pengguna')->nullOnDelete();
            }
            if (! Schema::hasColumn('survei_respon_pendataan', 'diverifikasi_at')) {
                $table->timestamp('diverifikasi_at')->nullable()->after('diverifikasi_oleh');
            }
            if (! Schema::hasColumn('survei_respon_pendataan', 'catatan_verifikasi')) {
                $table->string('catatan_verifikasi', 255)->nullable()->after('diverifikasi_at');
            }

            $table->index(['id_wilayah', 'jenis', 'status_verifikasi'], 'survei_respon_verifikasi_idx');
        });
    }

    public function down(): void
    {
        Schema::table('survei_respon_pendataan', function (Blueprint $table) {
            $table->dropIndex('survei_respon_verifikasi_idx');
            $table->dropConstrainedForeignId('diverifikasi_oleh');
            $table->dropColumn(['status_verifikasi', 'diverifikasi_at', 'catatan_verifikasi']);
        });
    }
};
