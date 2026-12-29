<?php

namespace App\Models\Master;

use App\Models\Concerns\BelongsToEntitas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AsetTetap extends Model
{
    use BelongsToEntitas;

    protected $table = 'aset_tetap';
    protected $primaryKey = 'id_aset';
    public $timestamps = false;

    protected $fillable = [
        'id_entitas', 'kode_aset', 'nama_aset', 'kategori', 'tgl_perolehan',
        'nilai_perolehan', 'nilai_residu', 'umur_bulan', 'akum_penyusutan',
        'kode_akun_aset', 'kode_akun_akum', 'kode_akun_biaya', 'status',
    ];

    protected function casts(): array
    {
        return [
            'tgl_perolehan' => 'date',
            'nilai_perolehan' => 'decimal:2',
            'nilai_residu' => 'decimal:2',
            'akum_penyusutan' => 'decimal:2',
        ];
    }

    /**
     * Cek apakah aset sudah pernah disusutkan sehingga tanggal dan nilai perolehan harus dikunci.
     */
    public function sudahDisusutkan(): bool
    {
        if ((float) $this->akum_penyusutan > 0) {
            return true;
        }

        try {
            \App\Services\TenantAkuntansiService::switchToTenant((int) $this->id_entitas);

            return DB::connection('akuntansi')->table('jurnal')
                ->where('status_posting', 1)
                ->where(function ($q) {
                    $q->where('nota', 'like', 'PNY-%-' . $this->id_aset)
                      ->orWhere('keterangan', 'like', '%Penyusutan%' . $this->nama_aset . '%');
                })
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }
}

