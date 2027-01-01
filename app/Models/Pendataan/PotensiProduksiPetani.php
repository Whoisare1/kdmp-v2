<?php

namespace App\Models\Pendataan;

use App\Models\Master\Barang;
use App\Models\Master\ItemKomoditas;
use App\Models\Master\Satuan;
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
        'id_barang',
        'id_satuan',
        'luas_lahan_ha',
        'estimasi_volume_panen',
        'qty_siap_beli',
        'qty_reserved',
        'satuan',
        'periode_panen',
        'harga_satuan',
        'harga_disetujui',
        'status_verifikasi',
        'diverifikasi_oleh',
        'diverifikasi_pada',
        'total_nilai',
        'keterangan',
    ];

    protected $casts = [
        'luas_lahan_ha' => 'decimal:2',
        'estimasi_volume_panen' => 'decimal:2',
        'qty_siap_beli' => 'decimal:4',
        'qty_reserved' => 'decimal:4',
        'harga_satuan' => 'decimal:2',
        'harga_disetujui' => 'decimal:2',
        'total_nilai' => 'decimal:2',
        'diverifikasi_pada' => 'datetime',
    ];

    public function petani(): BelongsTo
    {
        return $this->belongsTo(Petani::class, 'petani_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemKomoditas::class, 'item_komoditas_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'id_barang', 'id_barang');
    }

    public function satuanRef(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'id_satuan', 'id');
    }
}

