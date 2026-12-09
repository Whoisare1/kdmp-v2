<?php

namespace App\Models\Konsinyasi;

use App\Models\Master\KasBank;
use App\Models\Tenant\Entitas;
use Illuminate\Database\Eloquent\Model;

class SetoranKonsinyasi extends Model
{
    protected $table = 'setoran_konsinyasi';
    protected $primaryKey = 'id_setoran';
    const UPDATED_AT = null;

    protected $fillable = [
        'kode_setoran', 'id_entitas_penyetor', 'id_entitas_penerima_dana', 'tanggal',
        'total_nilai', 'id_kas_bank_penyetor', 'id_kas_bank_penerima',
        'status_posting', 'id_jurnal_penyetor', 'id_jurnal_penerima', 'catatan',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'total_nilai' => 'decimal:2'];
    }

    public function koperasiPenyetor()
    {
        return $this->belongsTo(Entitas::class, 'id_entitas_penyetor', 'id_entitas');
    }

    public function koperasiPenerimaDana()
    {
        return $this->belongsTo(Entitas::class, 'id_entitas_penerima_dana', 'id_entitas');
    }

    public function kasBankPenyetor()
    {
        return $this->belongsTo(KasBank::class, 'id_kas_bank_penyetor', 'id_kas_bank')
            ->withoutGlobalScopes();
    }

    public function kasBankPenerima()
    {
        return $this->belongsTo(KasBank::class, 'id_kas_bank_penerima', 'id_kas_bank')
            ->withoutGlobalScopes();
    }
}

