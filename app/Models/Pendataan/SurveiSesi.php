<?php

namespace App\Models\Pendataan;

use App\Models\Pengguna;
use App\Models\Tenant\Wilayah;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class SurveiSesi extends Model
{
    use HasFactory;

    protected $table = 'survei_sesi';

    public const JENIS_KOMODITAS = 'komoditas';
    public const JENIS_PENDUDUK = 'penduduk';

    public const JADWAL_AWAL_TAHUN = 'awal_tahun';
    public const JADWAL_AKHIR_TAHUN = 'akhir_tahun';
    public const JADWAL_KHUSUS = 'khusus';

    public const STATUS_AKTIF = 'aktif';
    public const STATUS_DITUTUP = 'ditutup';

    protected $fillable = [
        'id_wilayah',
        'created_by',
        'judul',
        'tahun',
        'bulan',
        'periode_jadwal',
        'jenis_survei',
        'status',
        'tanggal_mulai',
        'tanggal_selesai',
        'token',
        'token_komoditas',
        'token_penduduk',
        'catatan',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'bulan' => 'integer',
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
    ];

    public const BULAN_LIST = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'created_by');
    }

    public function pertanyaanKomoditas(): HasMany
    {
        return $this->hasMany(SurveiPertanyaanKomoditas::class, 'survei_sesi_id')
            ->orderBy('urutan')
            ->orderBy('id');
    }

    public function pertanyaanCustom(): HasMany
    {
        return $this->hasMany(SurveiPertanyaanCustom::class, 'survei_sesi_id')
            ->orderBy('urutan')
            ->orderBy('id');
    }

    public function respon(): HasMany
    {
        return $this->hasMany(SurveiRespon::class, 'survei_sesi_id');
    }

    public function responKomoditas(): HasMany
    {
        return $this->hasMany(SurveiRespon::class, 'survei_sesi_id')
            ->where('jenis', self::JENIS_KOMODITAS);
    }

    public function responPenduduk(): HasMany
    {
        return $this->hasMany(SurveiRespon::class, 'survei_sesi_id')
            ->where('jenis', self::JENIS_PENDUDUK);
    }

    public function mengizinkanKomoditas(): bool
    {
        return $this->jenis_survei === self::JENIS_KOMODITAS;
    }

    public function mengizinkanPenduduk(): bool
    {
        return $this->jenis_survei === self::JENIS_PENDUDUK;
    }

    public function isTerbuka(): bool
    {
        if ($this->status !== self::STATUS_AKTIF) {
            return false;
        }

        $today = Carbon::today();

        if ($this->tanggal_mulai && $today->lt($this->tanggal_mulai)) {
            return false;
        }

        if ($this->tanggal_selesai && $today->gt($this->tanggal_selesai)) {
            return false;
        }

        return true;
    }

    public function statusLabel(): string
    {
        if ($this->status !== self::STATUS_AKTIF) {
            return 'Ditutup';
        }

        $today = Carbon::today();

        if ($this->tanggal_mulai && $today->lt($this->tanggal_mulai)) {
            return 'Belum Dibuka';
        }

        if ($this->tanggal_selesai && $today->gt($this->tanggal_selesai)) {
            return 'Berakhir';
        }

        return 'Aktif';
    }

    public function jenisLabel(): string
    {
        return match ($this->jenis_survei) {
            self::JENIS_PENDUDUK => 'Survei Jumlah Warga Desa',
            default => 'Survei Komoditas Desa',
        };
    }

    public function jadwalLabel(): string
    {
        return match ($this->periode_jadwal) {
            self::JADWAL_AWAL_TAHUN => 'Survei Awal Tahun',
            self::JADWAL_AKHIR_TAHUN => 'Survei Akhir Tahun',
            default => 'Jadwal Khusus',
        };
    }

    public function periodeLabel(): string
    {
        $tahun = (int) ($this->tahun ?: date('Y'));

        return match ($this->periode_jadwal) {
            self::JADWAL_AWAL_TAHUN => "Survei Awal Tahun {$tahun}",
            self::JADWAL_AKHIR_TAHUN => "Survei Akhir Tahun {$tahun}",
            default => trim('Jadwal Khusus (' . ($this->namaBulan() ? $this->namaBulan() . ' ' : '') . "{$tahun})"),
        };
    }

    public function namaBulan(): string
    {
        return self::BULAN_LIST[$this->bulan] ?? '';
    }

    public static function generateUniqueToken(string $column = 'token'): string
    {
        do {
            $token = Str::random(32);
        } while (self::where($column, $token)->exists());

        return $token;
    }
}
