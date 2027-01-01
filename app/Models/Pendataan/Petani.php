<?php

namespace App\Models\Pendataan;

use App\Models\Master\ItemKomoditas;
use App\Models\Tenant\Wilayah;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Petani extends Model
{
    use HasFactory;

    protected $table = 'petani';

    protected $fillable = [
        'id_wilayah',
        'nama_lengkap',
        'nomor_hp',
        'dusun',
        'alamat',
        'rt',
        'rw',
        'desa',
        'kecamatan',
        'kabupaten',
    ];

    public function getLokasiDusunAttribute(): string
    {
        $dusun = trim((string) ($this->dusun ?? ''));
        if ($dusun !== '') {
            return $dusun;
        }

        $extracted = \App\Support\AlamatHelper::extractDusunFromAddress($this->alamat);
        if ($extracted !== null && $extracted !== '') {
            return $extracted;
        }

        $alamat = trim((string) ($this->alamat ?? ''));

        return $alamat !== '' ? $alamat : 'Belum tercatat';
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah');
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(ItemKomoditas::class, 'potensi_produksi_petani', 'petani_id', 'item_komoditas_id')
            ->withPivot('id', 'luas_lahan_ha', 'kapasitas_produksi', 'satuan_kapasitas', 'estimasi_volume_panen', 'satuan', 'periode_panen', 'tanggal_pendataan', 'pola_panen', 'frekuensi_per_tahun', 'interval_tahun', 'bulan_panen', 'harga_satuan', 'total_nilai', 'keterangan')
            ->withTimestamps();
    }

    public function potensiProduksi(): HasMany
    {
        return $this->hasMany(PotensiProduksiPetani::class, 'petani_id');
    }
}

