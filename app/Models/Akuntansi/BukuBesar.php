<?php

namespace App\Models\Akuntansi;

use App\Models\Concerns\BelongsToEntitas;
use App\Models\Tenant\Entitas;
use Illuminate\Database\Eloquent\Model;

class BukuBesar extends Model
{
    use BelongsToEntitas;

    protected $connection = 'akuntansi';
    protected $table = 'buku_besar';
    protected $primaryKey = 'id_bukubesar';

    protected $fillable = [
        'id_entitas',
        'tahun_jurnal',
        'bulan_jurnal',
        'kode_induk',
        'kode_anak',
        'debet',
        'kredit',
        'saldo',
    ];

    protected function casts(): array
    {
        return [
            'tahun_jurnal' => 'integer',
            'bulan_jurnal' => 'integer',
            'debet'        => 'decimal:2',
            'kredit'       => 'decimal:2',
            'saldo'        => 'decimal:2',
        ];
    }

    public function akun()
    {
        return $this->belongsTo(Coa::class, 'kode_anak', 'kode_anak');
    }

    public function entitas()
    {
        return $this->belongsTo(Entitas::class, 'id_entitas', 'id_entitas');
    }
}
