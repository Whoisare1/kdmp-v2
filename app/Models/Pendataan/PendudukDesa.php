<?php

namespace App\Models\Pendataan;

use App\Models\Tenant\Wilayah;
use App\Support\AlamatHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendudukDesa extends Model
{
    use HasFactory;

    protected $table = 'penduduk_desa';

    protected $fillable = [
        'id_wilayah',
        'tahun',
        'dusun',
        'rt',
        'rw',
        'balita',
        'anak',
        'remaja',
        'dewasa',
        'lansia',
        'total_penduduk',
        'sumber_data',
        'keterangan',
    ];

    /**
     * Menormalisasi kombinasi dusun/dukuh, RT, dan RW (termasuk hasil dikte suara).
     *
     * @return array{dusun: ?string, rt: ?string, rw: ?string}
     */
    public static function normalizeWilayahLokal(?string $dusun, ?string $rt, ?string $rw): array
    {
        return [
            'dusun' => AlamatHelper::normalizeAddress($dusun),
            'rt' => AlamatHelper::normalizeRtRw($rt, 'RT'),
            'rw' => AlamatHelper::normalizeRtRw($rw, 'RW'),
        ];
    }

    /**
     * Mencari baris penduduk desa yang cocok pada wilayah, dusun, RT, dan RW yang sama.
     */
    public static function findMatchingEntry(
        int $idWilayah,
        ?string $dusun,
        ?string $rt,
        ?string $rw,
        ?int $excludeId = null
    ): ?self {
        $norm = self::normalizeWilayahLokal($dusun, $rt, $rw);

        $query = self::query()
            ->where('id_wilayah', $idWilayah);

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        if ($norm['dusun'] === null) {
            $query->whereNull('dusun');
        } else {
            $query->whereRaw('LOWER(TRIM(dusun)) = ?', [mb_strtolower($norm['dusun'])]);
        }

        if ($norm['rt'] === null) {
            $query->whereNull('rt');
        } else {
            $query->where('rt', $norm['rt']);
        }

        if ($norm['rw'] === null) {
            $query->whereNull('rw');
        } else {
            $query->where('rw', $norm['rw']);
        }

        return $query->latest('id')->first();
    }

    /**
     * Menyimpan atau memperbarui data penduduk per Dusun/Dukuh + RT + RW.
     * Jika kombinasi Dusun/RT/RW sudah ada di desa tersebut, baris lama langsung diperbarui.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function upsertPerWilayahLokal(
        int $idWilayah,
        ?string $dusun,
        ?string $rt,
        ?string $rw,
        array $attributes
    ): self {
        $norm = self::normalizeWilayahLokal($dusun, $rt, $rw);
        $existing = self::findMatchingEntry($idWilayah, $norm['dusun'], $norm['rt'], $norm['rw']);

        $payload = array_merge($attributes, [
            'id_wilayah' => $idWilayah,
            'tahun' => (int) ($attributes['tahun'] ?? ($existing?->tahun ?? date('Y'))),
            'dusun' => $norm['dusun'],
            'rt' => $norm['rt'],
            'rw' => $norm['rw'],
        ]);

        if ($existing) {
            if (
                $existing->dusun !== null
                && $norm['dusun'] !== null
                && mb_strtolower(trim($existing->dusun)) === mb_strtolower($norm['dusun'])
                && preg_match('/\p{Lu}/u', $norm['dusun']) !== 1
            ) {
                $payload['dusun'] = $existing->dusun;
            }

            $existing->update($payload);

            return $existing->fresh();
        }

        return self::create($payload);
    }

    public function labelRtRw(): string
    {
        $parts = array_filter([
            $this->rt ? 'RT ' . $this->rt : null,
            $this->rw ? 'RW ' . $this->rw : null,
        ]);

        return $parts !== [] ? implode(' / ', $parts) : '-';
    }

    public function labelWilayahLokal(): string
    {
        $rtRw = $this->labelRtRw();
        $hasRtRw = $rtRw !== '-';

        if ($this->dusun && $hasRtRw) {
            return "{$this->dusun} ({$rtRw})";
        }
        if ($this->dusun) {
            return $this->dusun;
        }
        if ($hasRtRw) {
            return $rtRw;
        }

        return 'Rekap Umum Desa';
    }

    /**
     * Urutkan data penduduk per wilayah lokal secara rapi berdasarkan RW, RT, lalu Dusun.
     */
    public function scopeOrderedWilayahLokal(Builder $query): Builder
    {
        return $query
            ->orderByRaw("COALESCE(NULLIF(TRIM(rw), ''), '999') asc")
            ->orderByRaw("COALESCE(NULLIF(TRIM(rt), ''), '999') asc")
            ->orderByRaw("COALESCE(NULLIF(TRIM(dusun), ''), 'zzzz') asc")
            ->latest('id');
    }

    protected $casts = [
        'tahun' => 'integer',
        'balita' => 'integer',
        'anak' => 'integer',
        'remaja' => 'integer',
        'dewasa' => 'integer',
        'lansia' => 'integer',
        'total_penduduk' => 'integer',
    ];

    protected static function booted()
    {
        static::saving(function ($model) {
            $model->total_penduduk = (int)$model->balita + (int)$model->anak + (int)$model->remaja + (int)$model->dewasa + (int)$model->lansia;
        });
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah');
    }
}

