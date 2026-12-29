<?php

namespace App\Models\Pendataan;

use App\Models\Master\ItemKomoditas;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PotensiProduksiPetani extends Model
{
    use HasFactory;

    protected $table = 'potensi_produksi_petani';

    protected $fillable = [
        'petani_id',
        'item_komoditas_id',
        'luas_lahan_ha',
        'kapasitas_produksi',
        'satuan_kapasitas',
        'estimasi_volume_panen',
        'satuan',
        'periode_panen',
        'tanggal_pendataan',
        'pola_panen',
        'frekuensi_per_tahun',
        'interval_tahun',
        'bulan_panen',
        'harga_satuan',
        'total_nilai',
        'keterangan',
    ];

    protected $casts = [
        'luas_lahan_ha' => 'decimal:2',
        'kapasitas_produksi' => 'decimal:2',
        'estimasi_volume_panen' => 'decimal:2',
        'tanggal_pendataan' => 'date',
        'frekuensi_per_tahun' => 'integer',
        'interval_tahun' => 'integer',
        'bulan_panen' => 'array',
        'harga_satuan' => 'decimal:2',
        'total_nilai' => 'decimal:2',
    ];

    public function formattedKapasitas(): ?string
    {
        if ($this->kapasitas_produksi !== null && (float) $this->kapasitas_produksi > 0) {
            $sat = trim((string) ($this->satuan_kapasitas ?: 'ha'));

            return \App\Support\KomoditasHelper::formatDecimal((float) $this->kapasitas_produksi, 2) . ' ' . $sat;
        }

        if ($this->luas_lahan_ha !== null && (float) $this->luas_lahan_ha > 0) {
            return \App\Support\KomoditasHelper::formatDecimal((float) $this->luas_lahan_ha, 2) . ' ha';
        }

        return null;
    }

    public function petani(): BelongsTo
    {
        return $this->belongsTo(Petani::class, 'petani_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemKomoditas::class, 'item_komoditas_id');
    }
}

