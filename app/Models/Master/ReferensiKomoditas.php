<?php

namespace App\Models\Master;

use App\Support\AcuanPanenKomoditas;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReferensiKomoditas extends Model
{
    use HasFactory;

    protected $table = 'referensi_komoditas';

    protected $fillable = [
        'master_komoditas_id',
        'master_kode',
        'slug',
        'nama',
        'kategori_kode',
        'kelompok_nama',
        'satuan_standar',
        'alias_kata_kunci',
        'tipe_siklus',
        'lama_panen_min_hari',
        'lama_panen_max_hari',
        'jeda_siklus_hari',
        'lama_panen_teks',
        'durasi_keterangan',
        'frekuensi_min_tahun',
        'frekuensi_max_tahun',
        'prediksi_panen_per_tahun',
        'rentang_panen_teks',
        'sumber_referensi',
        'catatan_budidaya',
        'is_active',
    ];

    protected $casts = [
        'master_komoditas_id' => 'integer',
        'alias_kata_kunci' => 'array',
        'lama_panen_min_hari' => 'integer',
        'lama_panen_max_hari' => 'integer',
        'jeda_siklus_hari' => 'integer',
        'frekuensi_min_tahun' => 'integer',
        'frekuensi_max_tahun' => 'integer',
        'prediksi_panen_per_tahun' => 'integer',
        'is_active' => 'boolean',
    ];

    public function masterKomoditas(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MasterKomoditas::class, 'master_komoditas_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemKomoditas::class, 'referensi_komoditas_id');
    }

    /**
     * Menghitung prediksi jumlah panen per tahun secara matematis dari durasi siklus tanam/pelihara (hari)
     * ditambah jeda istirahat kandang/kolam/olah tanah antar siklus.
     *
     * @return array{min: int, max: int, prediksi: int, rentang: string}
     */
    public static function hitungPrediksiPanen(
        ?int $minHari,
        ?int $maxHari,
        int $jedaHari = 0,
        string $tipeSiklus = 'siklus',
        ?int $overrideMinFreq = null,
        ?int $overrideMaxFreq = null
    ): array {
        $isContinuous = in_array($tipeSiklus, ['harian', 'mingguan', 'bulanan', 'berkala', 'tahunan'], true);

        if ($tipeSiklus === 'mingguan' && $overrideMinFreq === null) {
            return [
                'min' => 48,
                'max' => 52,
                'prediksi' => 48,
                'rentang' => '48–52',
            ];
        }

        if ($overrideMinFreq !== null && ($isContinuous || $minHari === null || $minHari <= 0)) {
            $minF = max(1, $overrideMinFreq);
            $maxF = max($minF, $overrideMaxFreq ?? $minF);
            $rentang = $minF === $maxF ? (string) $minF : "{$minF}–{$maxF}";

            return [
                'min' => $minF,
                'max' => $maxF,
                'prediksi' => $minF,
                'rentang' => $rentang,
            ];
        }

        if ($minHari !== null && $minHari > 0) {
            $effectiveMin = $minHari + max(0, $jedaHari);
            $effectiveMax = max($minHari, $maxHari ?: $minHari) + max(0, $jedaHari);

            $calcMin = max(1, (int) floor(365 / max(1, $effectiveMax)));
            $calcMax = max($calcMin, (int) floor(365 / max(1, $effectiveMin)));

            // Jika override kalibrasi lapangan disediakan untuk komoditas musiman/pohon tahunan (mis. mangga berbuah 1x/thn
            // meski pembungaan s.d. petik hanya 90-120 hari), pakai batas musiman alami agar prediksi tidak berlebihan.
            $minF = $overrideMinFreq !== null ? max(1, $overrideMinFreq) : $calcMin;
            $maxF = $overrideMaxFreq !== null ? max($minF, $overrideMaxFreq) : $calcMax;

            $rentang = $minF === $maxF
                ? ($minF === 1 ? '1' : "±{$minF}")
                : "±{$minF}–{$maxF}";

            return [
                'min' => $minF,
                'max' => $maxF,
                'prediksi' => $minF,
                'rentang' => $rentang,
            ];
        }

        $fallbackMin = max(1, $overrideMinFreq ?? 1);
        $fallbackMax = max($fallbackMin, $overrideMaxFreq ?? $fallbackMin);

        return [
            'min' => $fallbackMin,
            'max' => $fallbackMax,
            'prediksi' => $fallbackMin,
            'rentang' => $fallbackMin === $fallbackMax ? (string) $fallbackMin : "±{$fallbackMin}–{$fallbackMax}",
        ];
    }

    /**
     * Menghitung jarak bulan antar-panen untuk fitur rekomendasi bulan panen berikutnya.
     */
    public function estimasiStepBulan(): int
    {
        $freq = max(1, (int) ($this->prediksi_panen_per_tahun ?: 1));
        if ($freq <= 1) {
            return 12;
        }
        if ($freq >= 10) {
            return 1;
        }
        if ($this->lama_panen_min_hari && $this->lama_panen_min_hari > 0) {
            $midHari = ($this->lama_panen_min_hari + ($this->lama_panen_max_hari ?: $this->lama_panen_min_hari)) / 2;
            $siklusHari = $midHari + max(0, (int) $this->jeda_siklus_hari);
            $months = (int) round($siklusHari / 30);

            return max(1, min(11, $months));
        }

        return AcuanPanenKomoditas::stepMonthsDariFrekuensi($freq);
    }

    /**
     * @return array<string, mixed>
     */
    public function toAcuanArray(): array
    {
        $freq = max(1, (int) ($this->prediksi_panen_per_tahun ?: 1));
        $pola = in_array($this->tipe_siklus, ['harian', 'mingguan', 'bulanan'], true)
            ? $this->tipe_siklus
            : AcuanPanenKomoditas::polaDariFrekuensi($freq);

        return [
            'referensi_id' => $this->id,
            'master_komoditas_id' => $this->master_komoditas_id,
            'master_kode' => $this->master_kode,
            'item' => $this->nama,
            'kategori_kode' => $this->kategori_kode,
            'kelompok_nama' => $this->kelompok_nama,
            'satuan_standar' => $this->satuan_standar ?: 'kg',
            'frekuensi' => $freq,
            'frekuensi_min' => max(1, (int) ($this->frekuensi_min_tahun ?: $freq)),
            'frekuensi_max' => max(1, (int) ($this->frekuensi_max_tahun ?: $freq)),
            'rentang' => $this->rentang_panen_teks ?: (string) $freq,
            'lama_panen_min_hari' => $this->lama_panen_min_hari,
            'lama_panen_max_hari' => $this->lama_panen_max_hari,
            'jeda_siklus_hari' => (int) ($this->jeda_siklus_hari ?? 0),
            'lama_panen_teks' => $this->lama_panen_teks,
            'durasi' => $this->durasi_keterangan ?: $this->lama_panen_teks,
            'sumber' => $this->sumber_referensi ?: 'Kementan / KKP',
            'catatan' => $this->catatan_budidaya,
            'tipe_siklus' => $this->tipe_siklus ?: 'siklus',
            'pola_panen' => $pola,
            'step_months' => $this->estimasiStepBulan(),
            'is_routine' => in_array($pola, ['harian', 'mingguan', 'bulanan'], true) || $freq >= 10,
        ];
    }
}
