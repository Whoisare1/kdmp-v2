<?php

namespace App\Models\Pendataan;

use App\Models\Pengguna;
use App\Models\Tenant\Wilayah;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveiRespon extends Model
{
    use HasFactory;

    protected $table = 'survei_respon_pendataan';

    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_DITOLAK = 'ditolak';

    protected $fillable = [
        'survei_sesi_id',
        'id_wilayah',
        'jenis',
        'status_verifikasi',
        'diverifikasi_oleh',
        'diverifikasi_at',
        'catatan_verifikasi',
        'nama_pengisi',
        'kontak_pengisi',
        'petani_id',
        'penduduk_desa_id',
        'ringkasan',
        'data_snapshot',
        'ip_address',
    ];

    protected $casts = [
        'data_snapshot' => 'array',
        'diverifikasi_at' => 'datetime',
    ];

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SurveiSesi::class, 'survei_sesi_id');
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah');
    }

    public function petani(): BelongsTo
    {
        return $this->belongsTo(Petani::class, 'petani_id');
    }

    public function pendudukDesa(): BelongsTo
    {
        return $this->belongsTo(PendudukDesa::class, 'penduduk_desa_id');
    }

    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diverifikasi_oleh');
    }

    public function isMenungguVerifikasi(): bool
    {
        return ($this->status_verifikasi ?: self::STATUS_DISETUJUI) === self::STATUS_MENUNGGU;
    }

    public function isDisetujui(): bool
    {
        return ($this->status_verifikasi ?: self::STATUS_DISETUJUI) === self::STATUS_DISETUJUI;
    }

    public function isDitolak(): bool
    {
        return $this->status_verifikasi === self::STATUS_DITOLAK;
    }

    public function statusVerifikasiLabel(): string
    {
        return match ($this->status_verifikasi ?: self::STATUS_DISETUJUI) {
            self::STATUS_MENUNGGU => 'Menunggu Persetujuan',
            self::STATUS_DITOLAK => 'Ditolak',
            default => 'Disetujui',
        };
    }

    public function jenisLabel(): string
    {
        return match ($this->jenis) {
            SurveiSesi::JENIS_PENDUDUK => 'Jumlah Warga Desa',
            default => 'Produksi & Komoditas',
        };
    }
}
