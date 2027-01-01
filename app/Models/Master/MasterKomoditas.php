<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MasterKomoditas extends Model
{
    use HasFactory;

    public const LAINNYA_OPTION = '__LAINNYA__';

    public const LAINNYA_CODE_PREFIX = 'LAINNYA_';

    protected $table = 'master_komoditas';

    protected $fillable = [
        'id_kategori',
        'kode',
        'nama',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriKomoditas::class, 'id_kategori');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemKomoditas::class, 'id_master_komoditas');
    }

    public function referensiKomoditas(): HasMany
    {
        return $this->hasMany(ReferensiKomoditas::class, 'master_komoditas_id');
    }

    /**
     * Filter master sementara berkategori "Lainnya" (antrean pengelompokan admin).
     */
    public function scopeIsLainnya(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereRaw("UPPER(COALESCE(kode, '')) LIKE ?", [self::LAINNYA_CODE_PREFIX . '%'])
                ->orWhereRaw("UPPER(TRIM(COALESCE(kode, ''))) = ?", ['LAINNYA'])
                ->orWhereRaw("LOWER(TRIM(COALESCE(nama, ''))) = ?", ['lainnya']);
        });
    }

    /**
     * Kecualikan master sementara "Lainnya" dari daftar master normal.
     */
    public function scopeExcludeLainnya(Builder $query): Builder
    {
        return $query->whereRaw("UPPER(COALESCE(kode, '')) NOT LIKE ?", [self::LAINNYA_CODE_PREFIX . '%'])
            ->whereRaw("UPPER(TRIM(COALESCE(kode, ''))) != ?", ['LAINNYA'])
            ->whereRaw("LOWER(TRIM(COALESCE(nama, ''))) != ?", ['lainnya']);
    }

    /**
     * Cek apakah baris master ini merupakan penampung sementara "Lainnya".
     */
    public function isLainnyaMaster(): bool
    {
        $kode = strtoupper(trim((string) $this->kode));
        $nama = mb_strtolower(trim((string) $this->nama));

        return str_starts_with($kode, self::LAINNYA_CODE_PREFIX)
            || $kode === 'LAINNYA'
            || $nama === 'lainnya';
    }

    /**
     * Ambil atau buat master penampung sementara "Lainnya" untuk kategori tertentu.
     */
    public static function findOrCreateLainnyaForKategori(int $kategoriId): self
    {
        $existing = static::query()
            ->where('id_kategori', $kategoriId)
            ->isLainnya()
            ->first();

        if ($existing) {
            if (! $existing->is_active) {
                $existing->update(['is_active' => true]);
            }

            return $existing;
        }

        $kategori = KategoriKomoditas::findOrFail($kategoriId);
        $baseKode = substr(self::LAINNYA_CODE_PREFIX . strtoupper(Str::slug((string) $kategori->kode, '_')), 0, 26);
        if ($baseKode === self::LAINNYA_CODE_PREFIX) {
            $baseKode = self::LAINNYA_CODE_PREFIX . $kategori->id;
        }

        $kode = $baseKode;
        $counter = 1;
        while (static::where('kode', $kode)->exists()) {
            $suffix = '_' . $counter++;
            $kode = substr($baseKode, 0, 30 - strlen($suffix)) . $suffix;
        }

        return static::create([
            'id_kategori' => $kategori->id,
            'kode' => $kode,
            'nama' => 'Lainnya',
            'is_active' => true,
        ]);
    }

    /**
     * Ambil master non-Lainnya berdasarkan kategori dan nama, atau buat master baru dengan kode unik.
     */
    public static function findOrCreateByNama(int $kategoriId, string $nama, bool $uppercaseKode = true): self
    {
        $cleanNama = trim($nama);
        $existing = static::query()
            ->where('id_kategori', $kategoriId)
            ->excludeLainnya()
            ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($cleanNama)])
            ->first();

        if ($existing) {
            return $existing;
        }

        $slug = Str::slug($cleanNama, $uppercaseKode ? '_' : '-') ?: 'master';
        $base = substr($uppercaseKode ? strtoupper($slug) : $slug, 0, 24);
        $candidate = $base;
        $counter = 2;

        while (static::where('kode', $candidate)->exists()) {
            $suffix = ($uppercaseKode ? '_' : '-') . $counter++;
            $candidate = substr($base, 0, 30 - strlen($suffix)) . $suffix;
        }

        return static::create([
            'id_kategori' => $kategoriId,
            'kode' => $candidate,
            'nama' => $cleanNama,
            'is_active' => true,
        ]);
    }

    /**
     * Hapus master "Lainnya" yang sudah kosong setelah seluruh itemnya dikelompokkan.
     */
    public static function pruneEmptyLainnya(): int
    {
        return static::query()
            ->isLainnya()
            ->doesntHave('items')
            ->doesntHave('referensiKomoditas')
            ->delete();
    }
}

