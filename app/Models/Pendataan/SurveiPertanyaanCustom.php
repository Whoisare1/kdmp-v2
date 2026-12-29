<?php

namespace App\Models\Pendataan;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveiPertanyaanCustom extends Model
{
    use HasFactory;

    protected $table = 'survei_pertanyaan_custom';

    public const TIPE_TEKS_SINGKAT = 'teks_singkat';
    public const TIPE_PARAGRAF = 'paragraf';
    public const TIPE_ANGKA = 'angka';
    public const TIPE_YA_TIDAK = 'ya_tidak';
    public const TIPE_PILIHAN_GANDA = 'pilihan_ganda';
    public const TIPE_KOTAK_CENTANG = 'kotak_centang';

    public const TIPE_LABELS = [
        self::TIPE_TEKS_SINGKAT => 'Teks Singkat',
        self::TIPE_PARAGRAF => 'Paragraf / Uraian',
        self::TIPE_ANGKA => 'Angka',
        self::TIPE_YA_TIDAK => 'Ya / Tidak',
        self::TIPE_PILIHAN_GANDA => 'Pilihan Ganda (Pilih Satu)',
        self::TIPE_KOTAK_CENTANG => 'Kotak Centang (Pilih Banyak)',
    ];

    protected $fillable = [
        'survei_sesi_id',
        'teks_pertanyaan',
        'deskripsi',
        'tipe_jawaban',
        'opsi_pilihan',
        'wajib',
        'urutan',
    ];

    protected $casts = [
        'opsi_pilihan' => 'array',
        'wajib' => 'boolean',
        'urutan' => 'integer',
    ];

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SurveiSesi::class, 'survei_sesi_id');
    }

    public function requiresOptions(): bool
    {
        return in_array($this->tipe_jawaban, [
            self::TIPE_PILIHAN_GANDA,
            self::TIPE_KOTAK_CENTANG,
        ], true);
    }

    public function tipeLabel(): string
    {
        return self::TIPE_LABELS[$this->tipe_jawaban] ?? 'Teks Singkat';
    }
}
