<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class Entitas extends Model
{
    /**
     * Tabel entitas selalu berada di database utama. Ditetapkan eksplisit agar
     * relasi dari model berkoneksi 'akuntansi' (mis. Jurnal) tidak ikut mencari
     * tabel ini di database tenant ent_acc_*.
     */
    protected $connection = 'mysql';
    protected $table = 'entitas';
    protected $primaryKey = 'id_entitas';

    protected $fillable = [
        'kode_entitas', 'nama_entitas', 'jenis_entitas', 'id_wilayah', 'badan_hukum_no',
        'tgl_berdiri', 'tahun_buku_awal', 'is_active', 'status'
    ];

    /**
     * Sembunyikan kredensial API & nama database internal saat model diserialisasi ke JSON/array
     * agar tidak pernah bocor ke sisi browser.
     *
     * @var list<string>
     */
    protected $hidden = [
        'api_key',
        'database_akuntansi',
    ];

    /**
     * Hasilkan API key acak secara kriptografis (61 karakter, 224-bit entropi).
     */
    public static function generateSecureApiKey(): string
    {
        return 'kdmp_' . bin2hex(random_bytes(28));
    }

    protected static function booted(): void
    {
        static::created(function (self $entitas) {
            $dirty = false;
            if (!$entitas->api_key) {
                $entitas->api_key = static::generateSecureApiKey();
                $dirty = true;
            }
            if (!$entitas->database_akuntansi) {
                $entitas->database_akuntansi = \App\Services\TenantAkuntansiService::defaultDatabaseNameForEntitas($entitas->id_entitas);
                $dirty = true;
            }
            if ($dirty) {
                $entitas->saveQuietly();
            }

            // Jangan buat database fisik MySQL / cPanel untuk pendaftaran publik berstatus PENDING/REJECTED.
            // Database fisik akan dibuat otomatis saat Super Admin menyetujui entitas (APPROVED).
            $status = strtoupper((string) ($entitas->status ?? ''));
            if ($status === 'PENDING' || $status === 'REJECTED') {
                return;
            }

            try {
                \App\Services\TenantAkuntansiService::provisionTenantDatabase($entitas);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Auto-provision DB akuntansi entitas {$entitas->id_entitas} gagal: " . $e->getMessage());
            }
        });
    }

    protected function casts(): array
    {
        return ['tgl_berdiri' => 'date', 'is_active' => 'boolean'];
    }

    public function setJenisEntitasAttribute($value): void
    {
        $map = [
            'koperasi' => 'Koperasi Desa',
            'koperasi desa' => 'Koperasi Desa',
            'bumdes' => 'BUMDes',
            'poktan' => 'Kelompok Tani',
            'kelompok tani' => 'Kelompok Tani',
            'gapoktan' => 'Gapoktan',
            'perorangan' => 'Perorangan',
            'umkm' => 'Lainnya',
            'lainnya' => 'Lainnya',
        ];

        $normalized = strtolower(trim((string) $value));
        $this->attributes['jenis_entitas'] = $map[$normalized] ?? $value;
    }

    public function wilayah()
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah');
    }

    public function pengguna()
    {
        return $this->hasMany(\App\Models\Pengguna::class, 'id_entitas', 'id_entitas');
    }
}

