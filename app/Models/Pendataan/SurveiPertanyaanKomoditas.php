<?php

namespace App\Models\Pendataan;

use App\Models\Master\ItemKomoditas;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveiPertanyaanKomoditas extends Model
{
    use HasFactory;

    protected $table = 'survei_pertanyaan_komoditas';

    protected $fillable = [
        'survei_sesi_id',
        'item_komoditas_id',
        'teks_pertanyaan',
        'urutan',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SurveiSesi::class, 'survei_sesi_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemKomoditas::class, 'item_komoditas_id');
    }
}
