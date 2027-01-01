<?php

namespace App\Models\Master;

use App\Models\Pendataan\Petani;
use App\Models\Pendataan\PotensiProduksiPetani;
use App\Models\Pendataan\SurveiPertanyaanKomoditas;
use App\Support\AcuanPanenKomoditas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ItemKomoditas extends Model
{
    use HasFactory;

    protected $table = 'item_komoditas';

    private const RULE_KEYS = [
        'lama_panen_min_hari',
        'lama_panen_max_hari',
        'jeda_siklus_hari',
        'lama_panen_teks',
        'tipe_siklus',
        'prediksi_panen_per_tahun',
        'sumber_referensi',
    ];

    private static ?bool $separatedRuleSchema = null;

    /** @var array<string, mixed> */
    protected array $pendingRuleInputs = [];

    protected $fillable = [
        'id_master_komoditas',
        'referensi_komoditas_id',
        'kode',
        'nama',
        'satuan_standar',
        'lama_panen_min_hari',
        'lama_panen_max_hari',
        'jeda_siklus_hari',
        'lama_panen_teks',
        'tipe_siklus',
        'prediksi_panen_per_tahun',
        'sumber_referensi',
        'is_active',
    ];

    protected $casts = [
        'referensi_komoditas_id' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $item->syncInfoPanen();
        });
    }

    public static function clearSchemaCache(): void
    {
        self::$separatedRuleSchema = null;
    }

    /**
     * Aturan siklus/lama panen dipisah di tabel `referensi_komoditas`, tidak digabung ke tabel `item_komoditas`.
     */
    public static function usesSeparatedRules(): bool
    {
        if (self::$separatedRuleSchema === true) {
            return true;
        }

        try {
            if (! Schema::hasColumn('item_komoditas', 'lama_panen_min_hari')) {
                return self::$separatedRuleSchema = true;
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    public function setAttribute($key, $value)
    {
        if (in_array($key, self::RULE_KEYS, true) && self::usesSeparatedRules()) {
            $this->pendingRuleInputs[$key] = $value;

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    public function getLamaPanenMinHariAttribute(mixed $value = null): ?int
    {
        $resolved = $this->resolveRuleValue('lama_panen_min_hari', $value);

        return $resolved !== null ? (int) $resolved : null;
    }

    public function getLamaPanenMaxHariAttribute(mixed $value = null): ?int
    {
        $resolved = $this->resolveRuleValue('lama_panen_max_hari', $value);

        return $resolved !== null ? (int) $resolved : null;
    }

    public function getJedaSiklusHariAttribute(mixed $value = null): int
    {
        $resolved = $this->resolveRuleValue('jeda_siklus_hari', $value);

        return $resolved !== null ? (int) $resolved : 0;
    }

    public function getLamaPanenTeksAttribute(mixed $value = null): ?string
    {
        $resolved = $this->resolveRuleValue('lama_panen_teks', $value);

        return $resolved !== null ? (string) $resolved : null;
    }

    public function getTipeSiklusAttribute(mixed $value = null): ?string
    {
        $resolved = $this->resolveRuleValue('tipe_siklus', $value);

        return $resolved !== null ? (string) $resolved : null;
    }

    public function getPrediksiPanenPerTahunAttribute(mixed $value = null): ?int
    {
        $resolved = $this->resolveRuleValue('prediksi_panen_per_tahun', $value);

        return $resolved !== null ? (int) $resolved : null;
    }

    public function getSumberReferensiAttribute(mixed $value = null): ?string
    {
        $resolved = $this->resolveRuleValue('sumber_referensi', $value);

        return $resolved !== null ? (string) $resolved : null;
    }

    private function resolveRuleValue(string $key, mixed $legacyValue = null): mixed
    {
        if (array_key_exists($key, $this->pendingRuleInputs)) {
            return $this->pendingRuleInputs[$key];
        }

        if (! self::usesSeparatedRules() && $legacyValue !== null) {
            return $legacyValue;
        }

        return $this->referensiKomoditas?->{$key};
    }

    public function masterKomoditas(): BelongsTo
    {
        return $this->belongsTo(MasterKomoditas::class, 'id_master_komoditas');
    }

    public function referensiKomoditas(): BelongsTo
    {
        return $this->belongsTo(ReferensiKomoditas::class, 'referensi_komoditas_id');
    }

    public function petani(): BelongsToMany
    {
        return $this->belongsToMany(Petani::class, 'potensi_produksi_petani', 'item_komoditas_id', 'petani_id')
            ->withPivot('id', 'luas_lahan_ha', 'kapasitas_produksi', 'satuan_kapasitas', 'estimasi_volume_panen', 'satuan', 'periode_panen', 'tanggal_pendataan', 'pola_panen', 'frekuensi_per_tahun', 'interval_tahun', 'bulan_panen', 'harga_satuan', 'total_nilai', 'keterangan')
            ->withTimestamps();
    }

    public function potensiProduksi(): HasMany
    {
        return $this->hasMany(PotensiProduksiPetani::class, 'item_komoditas_id');
    }

    public function pertanyaanKomoditas(): HasMany
    {
        return $this->hasMany(SurveiPertanyaanKomoditas::class, 'item_komoditas_id');
    }

    /**
     * Scope item komoditas yang masih berada di master sementara "Lainnya".
     */
    public function scopeMenungguPengelompokan(Builder $query): Builder
    {
        return $query->whereHas('masterKomoditas', fn (Builder $m) => $m->isLainnya());
    }

    /**
     * Jumlah item yang masih menunggu pengelompokan master oleh admin.
     */
    public static function waitingLainnyaCount(): int
    {
        try {
            return (int) static::query()->menungguPengelompokan()->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Menghitung prediksi panen per tahun (berapa kali setahun) berdasarkan aturan siklus di `referensi_komoditas`.
     */
    public function hitungPrediksiPanenPerTahun(): ?int
    {
        $minHari = $this->lama_panen_min_hari;
        $maxHari = $this->lama_panen_max_hari;
        $jedaHari = (int) ($this->jeda_siklus_hari ?? 0);
        $tipeSiklus = $this->tipe_siklus;
        $prediksi = $this->prediksi_panen_per_tahun;

        if (! $minHari && ! $prediksi) {
            return null;
        }

        if (
            in_array($tipeSiklus, ['harian', 'mingguan', 'bulanan', 'berkala', 'tahunan'], true)
            && $prediksi
        ) {
            return (int) $prediksi;
        }

        if ($minHari && $minHari > 0) {
            $pred = ReferensiKomoditas::hitungPrediksiPanen(
                $minHari,
                $maxHari,
                $jedaHari,
                $tipeSiklus ?: 'siklus'
            );

            return $pred['prediksi'];
        }

        return $prediksi ? (int) $prediksi : null;
    }

    /**
     * Menghubungkan item ke aturan siklus terpisah pada `referensi_komoditas` tanpa menggabungkan kolom aturan ke `item_komoditas`.
     */
    public function syncInfoPanen(): void
    {
        if (! self::usesSeparatedRules()) {
            $this->syncLegacyColumnsInfoPanen();

            return;
        }

        try {
            if (! Schema::hasTable('referensi_komoditas') || ! Schema::hasColumn($this->getTable(), 'referensi_komoditas_id')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        $minHari = isset($this->pendingRuleInputs['lama_panen_min_hari']) && $this->pendingRuleInputs['lama_panen_min_hari'] !== ''
            ? (int) $this->pendingRuleInputs['lama_panen_min_hari']
            : null;
        $maxHari = isset($this->pendingRuleInputs['lama_panen_max_hari']) && $this->pendingRuleInputs['lama_panen_max_hari'] !== ''
            ? (int) $this->pendingRuleInputs['lama_panen_max_hari']
            : null;
        $jedaHari = isset($this->pendingRuleInputs['jeda_siklus_hari'])
            ? max(0, (int) $this->pendingRuleInputs['jeda_siklus_hari'])
            : 0;
        $teksInput = trim((string) ($this->pendingRuleInputs['lama_panen_teks'] ?? ''));
        $tipeInput = trim((string) ($this->pendingRuleInputs['tipe_siklus'] ?? ''));
        $predInput = isset($this->pendingRuleInputs['prediksi_panen_per_tahun']) && $this->pendingRuleInputs['prediksi_panen_per_tahun'] !== ''
            ? (int) $this->pendingRuleInputs['prediksi_panen_per_tahun']
            : null;
        $sumberInput = trim((string) ($this->pendingRuleInputs['sumber_referensi'] ?? ''));

        $hasManualRule = ($minHari !== null && $minHari > 0) || $teksInput !== '' || $predInput !== null;

        if ($hasManualRule) {
            if ($minHari !== null && $minHari > 0 && (! $maxHari || $maxHari < $minHari)) {
                $maxHari = $minHari;
            }
            $teks = $teksInput !== ''
                ? $teksInput
                : (AcuanPanenKomoditas::formatHariTeks($minHari, $maxHari) ?: 'Siklus khusus');
            $tipe = $tipeInput !== '' ? $tipeInput : 'siklus';

            $pred = ReferensiKomoditas::hitungPrediksiPanen(
                $minHari,
                $maxHari,
                $jedaHari,
                $tipe,
                $predInput,
                $predInput
            );

            $master = $this->id_master_komoditas ? ($this->masterKomoditas?->loadMissing('kategori')) : null;
            $existingRef = $this->referensi_komoditas_id ? ReferensiKomoditas::find($this->referensi_komoditas_id) : null;

            $rulePayload = [
                'master_komoditas_id' => $this->id_master_komoditas,
                'master_kode' => $master?->kode ?: 'CUSTOM',
                'nama' => $this->nama ?: 'Komoditas Khusus',
                'kategori_kode' => $master?->kategori?->kode ?: 'PERTANIAN',
                'kelompok_nama' => $master?->nama ?: 'Komoditas Desa',
                'satuan_standar' => $this->satuan_standar ?: 'kg',
                'alias_kata_kunci' => [mb_strtolower((string) ($this->nama ?: 'komoditas khusus'))],
                'tipe_siklus' => $tipe,
                'lama_panen_min_hari' => $minHari,
                'lama_panen_max_hari' => $maxHari,
                'jeda_siklus_hari' => $jedaHari,
                'lama_panen_teks' => $teks,
                'durasi_keterangan' => $teks,
                'frekuensi_min_tahun' => $pred['min'],
                'frekuensi_max_tahun' => $pred['max'],
                'prediksi_panen_per_tahun' => $pred['prediksi'],
                'rentang_panen_teks' => $pred['rentang'],
                'sumber_referensi' => $sumberInput !== '' ? $sumberInput : 'Aturan Item Khusus',
                'is_active' => false,
            ];

            if ($existingRef && ! $existingRef->is_active && str_starts_with($existingRef->slug, 'custom-')) {
                $existingRef->update($rulePayload);
                $rule = $existingRef;
            } else {
                $rulePayload['slug'] = 'custom-' . substr(Str::slug($this->nama ?: 'item'), 0, 50) . '-' . strtolower(Str::random(6));
                $rule = ReferensiKomoditas::create($rulePayload);
            }

            $this->referensi_komoditas_id = $rule->id;
            $this->setRelation('referensiKomoditas', $rule);
            $this->pendingRuleInputs = [];

            return;
        }

        if (! $this->referensi_komoditas_id || $this->isDirty('nama')) {
            $masterNama = $this->id_master_komoditas ? ($this->masterKomoditas?->nama ?? null) : null;
            $ref = AcuanPanenKomoditas::matchReferensiModel($this->nama, $masterNama);
            if ($ref) {
                $this->referensi_komoditas_id = $ref->id;
                $this->setRelation('referensiKomoditas', $ref);
            }
        }

        $this->pendingRuleInputs = [];
    }

    private function syncLegacyColumnsInfoPanen(): void
    {
        try {
            if (! Schema::hasColumn($this->getTable(), 'lama_panen_min_hari')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        $rawMin = $this->getRawOriginal('lama_panen_min_hari');
        $attrMin = $this->attributes['lama_panen_min_hari'] ?? $rawMin;
        $attrMax = $this->attributes['lama_panen_max_hari'] ?? null;
        $attrTeks = trim((string) ($this->attributes['lama_panen_teks'] ?? ''));

        $hasDurationInput = $attrMin !== null && (int) $attrMin > 0;
        $hasTextInput = $attrTeks !== '';

        if (! $hasDurationInput && ! $hasTextInput) {
            $masterNama = $this->id_master_komoditas ? ($this->masterKomoditas?->nama ?? null) : null;
            $ref = AcuanPanenKomoditas::matchReferensiModel($this->nama, $masterNama);
            if ($ref) {
                $this->attributes['referensi_komoditas_id'] = $ref->id ?: ($this->attributes['referensi_komoditas_id'] ?? null);
                $this->attributes['lama_panen_min_hari'] = $ref->lama_panen_min_hari;
                $this->attributes['lama_panen_max_hari'] = $ref->lama_panen_max_hari;
                $this->attributes['jeda_siklus_hari'] = (int) ($ref->jeda_siklus_hari ?? 0);
                $this->attributes['lama_panen_teks'] = $ref->lama_panen_teks;
                $this->attributes['tipe_siklus'] = $ref->tipe_siklus ?: 'siklus';
                $this->attributes['prediksi_panen_per_tahun'] = $ref->prediksi_panen_per_tahun;
                $this->attributes['sumber_referensi'] = $ref->sumber_referensi;
                $this->setRelation('referensiKomoditas', $ref);

                return;
            }
        }

        if ($hasDurationInput) {
            $minHari = (int) $attrMin;
            $maxHari = ($attrMax && (int) $attrMax >= $minHari) ? (int) $attrMax : $minHari;
            $this->attributes['lama_panen_max_hari'] = $maxHari;

            if (! $hasTextInput) {
                $this->attributes['lama_panen_teks'] = AcuanPanenKomoditas::formatHariTeks($minHari, $maxHari);
            }
            if (empty($this->attributes['tipe_siklus'])) {
                $this->attributes['tipe_siklus'] = 'siklus';
            }

            $durationDirty = $this->isDirty(['lama_panen_min_hari', 'lama_panen_max_hari', 'jeda_siklus_hari', 'tipe_siklus']);
            if (empty($this->attributes['prediksi_panen_per_tahun']) || ($durationDirty && ! $this->isDirty('prediksi_panen_per_tahun'))) {
                $pred = ReferensiKomoditas::hitungPrediksiPanen(
                    $minHari,
                    $maxHari,
                    (int) ($this->attributes['jeda_siklus_hari'] ?? 0),
                    (string) $this->attributes['tipe_siklus']
                );
                $this->attributes['prediksi_panen_per_tahun'] = $pred['prediksi'];
            }
        }
    }
}
