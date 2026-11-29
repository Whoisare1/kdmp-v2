<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class Entitas extends Model
{
    protected $connection = 'mysql';
    protected $table = 'entitas';
    protected $primaryKey = 'id_entitas';

    protected $fillable = [
        'kode_entitas', 'api_key', 'database_akuntansi', 'nama_entitas', 'jenis_entitas', 'id_wilayah', 'badan_hukum_no',
        'tgl_berdiri', 'tahun_buku_awal', 'is_active', 'status'
    ];

    protected static function booted(): void
    {
        static::created(function (self $entitas) {
            $dirty = false;
            if (!$entitas->api_key) {
                $slug = \Illuminate\Support\Str::slug($entitas->nama_entitas, '_');
                $entitas->api_key = 'kdmp_key_' . $slug . '_' . substr(md5($entitas->id_entitas . 'salt_kdmp'), 0, 8);
                $dirty = true;
            }
            if (!$entitas->database_akuntansi) {
                $entitas->database_akuntansi = \App\Services\TenantAkuntansiService::defaultDatabaseNameForEntitas($entitas->id_entitas);
                $dirty = true;
            }
            if ($dirty) {
                $entitas->saveQuietly();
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

