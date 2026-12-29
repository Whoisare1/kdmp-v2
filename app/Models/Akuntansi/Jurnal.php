<?php

namespace App\Models\Akuntansi;

use App\Models\Concerns\BelongsToEntitas;
use App\Models\Tenant\Entitas;
use Illuminate\Database\Eloquent\Model;

class Jurnal extends Model
{
    use BelongsToEntitas;

    protected $connection = 'akuntansi';
    protected $table = 'jurnal';
    protected $primaryKey = 'id_jurnal';

    protected $fillable = [
        'id_entitas',
        'nota',
        'keterangan',
        'tanggal_transaksi',
        'kode_induk',
        'kode_anak',
        'debet',
        'kredit',
        'saldo',
        'status_posting',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_transaksi' => 'datetime',
            'debet'             => 'decimal:2',
            'kredit'            => 'decimal:2',
            'saldo'             => 'decimal:2',
            'status_posting'    => 'boolean',
        ];
    }

    public function akun()
    {
        return $this->belongsTo(Coa::class, 'kode_anak', 'kode_anak');
    }

    public function induk()
    {
        return $this->belongsTo(Coa::class, 'kode_induk', 'kode_anak');
    }

    public function entitas()
    {
        return $this->belongsTo(Entitas::class, 'id_entitas', 'id_entitas');
    }
}
