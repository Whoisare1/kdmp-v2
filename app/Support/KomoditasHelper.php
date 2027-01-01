<?php

namespace App\Support;

use Illuminate\Support\Str;

class KomoditasHelper
{
    public const BULAN_SINGKAT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    public const POLA_PANEN_LABELS = [
        'harian' => 'Setiap Hari (Harian)',
        'mingguan' => 'Setiap Minggu (Mingguan)',
        'bulanan' => 'Setiap Bulan (Bulanan)',
        'triwulan' => 'Per 3–4 Bulan (Musim Tanam)',
        'semester' => 'Per 5–6 Bulan (Tanaman Berjangka)',
        'musiman' => 'Musiman (Berapa Kali / Tahun)',
    ];

    public const PERIODE_PRODUKSI_OPTIONS = [
        'Harian',
        'Mingguan',
        'Bulanan',
        'Per 3 Bulan',
        'Per 6 Bulan',
        'Tahunan',
    ];

    public const BULAN_PANJANG = [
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

    /**
     * Memformat periode survei dari tanggal pendataan tanpa menampilkan tanggal spesifik:
     * - Bulan 1 (Januari)   -> "Survei Awal Tahun {Tahun}"
     * - Bulan 12 (Desember) -> "Survei Akhir Tahun {Tahun}"
     * - Bulan 2..11         -> "Jadwal Khusus ({Bulan} {Tahun})"
     */
    public static function formatPeriodeSurvei(mixed $tanggalPendataan): string
    {
        $key = self::periodeSurveiKey($tanggalPendataan);

        return $key ? self::formatPeriodeSurveiKey($key) : '-';
    }

    public static function periodeSurveiKey(mixed $tanggalPendataan): ?string
    {
        if (empty($tanggalPendataan)) {
            return null;
        }

        try {
            $carbon = $tanggalPendataan instanceof \Carbon\CarbonInterface
                ? $tanggalPendataan
                : \Illuminate\Support\Carbon::parse($tanggalPendataan);
        } catch (\Throwable) {
            return null;
        }

        return sprintf('%04d-%02d', (int) $carbon->year, (int) $carbon->month);
    }

    public static function formatPeriodeSurveiKey(?string $key): string
    {
        if (! $key || ! preg_match('/^(\d{4})-(\d{2})$/', $key, $m)) {
            return '-';
        }

        $tahun = (int) $m[1];
        $bulan = (int) $m[2];

        if ($bulan === 1) {
            return "Survei Awal Tahun {$tahun}";
        }
        if ($bulan === 12) {
            return "Survei Akhir Tahun {$tahun}";
        }

        $namaBulan = self::BULAN_PANJANG[$bulan] ?? '';

        return trim("Jadwal Khusus ({$namaBulan} {$tahun})");
    }

    /**
     * Mengembalikan daftar opsi Periode Survei yang tersedia (key 'YYYY-MM' => label).
     *
     * @return array<string, string>
     */
    public static function availablePeriodeSurvei(?int $desaId = null): array
    {
        $keys = [];

        $years = [(int) date('Y')];

        $potensiDates = \Illuminate\Support\Facades\DB::table('potensi_produksi_petani')
            ->join('petani', 'potensi_produksi_petani.petani_id', '=', 'petani.id')
            ->when($desaId, fn ($q) => $q->where('petani.id_wilayah', $desaId))
            ->whereNotNull('potensi_produksi_petani.tanggal_pendataan')
            ->selectRaw("DISTINCT DATE_FORMAT(potensi_produksi_petani.tanggal_pendataan, '%Y-%m') as periode_key")
            ->pluck('periode_key');

        foreach ($potensiDates as $k) {
            if (is_string($k) && preg_match('/^(\d{4})-(\d{2})$/', $k, $m)) {
                $keys[$k] = self::formatPeriodeSurveiKey($k);
                $years[] = (int) $m[1];
            }
        }

        $sesiList = \App\Models\Pendataan\SurveiSesi::query()
            ->when($desaId, fn ($q) => $q->where('id_wilayah', $desaId))
            ->get(['tahun', 'bulan', 'periode_jadwal']);

        foreach ($sesiList as $sesi) {
            $tahun = (int) ($sesi->tahun ?: date('Y'));
            $years[] = $tahun;
            $bulan = match ($sesi->periode_jadwal) {
                \App\Models\Pendataan\SurveiSesi::JADWAL_AWAL_TAHUN => 1,
                \App\Models\Pendataan\SurveiSesi::JADWAL_AKHIR_TAHUN => 12,
                default => max(2, min(11, (int) ($sesi->bulan ?: date('n')))),
            };
            $k = sprintf('%04d-%02d', $tahun, $bulan);
            $keys[$k] = self::formatPeriodeSurveiKey($k);
        }

        // Pastikan jadwal rutin (Survei Awal Tahun & Survei Akhir Tahun) selalu tersedia untuk tiap tahun aktif
        foreach (array_unique($years) as $y) {
            $kAwal = sprintf('%04d-01', $y);
            $kAkhir = sprintf('%04d-12', $y);
            $keys[$kAwal] = self::formatPeriodeSurveiKey($kAwal);
            $keys[$kAkhir] = self::formatPeriodeSurveiKey($kAkhir);
        }

        krsort($keys);

        return $keys;
    }

    /**
     * Menerapkan filter Periode Survei ('YYYY-MM') pada query builder / Eloquent builder.
     */
    public static function applyPeriodeSurveiFilter($query, ?string $periodeKey, string $column = 'tanggal_pendataan')
    {
        if (! $periodeKey || ! preg_match('/^(\d{4})-(\d{2})$/', $periodeKey, $m)) {
            return $query;
        }

        return $query
            ->whereYear($column, (int) $m[1])
            ->whereMonth($column, (int) $m[2]);
    }

    /**
     * Memformat hasil produksi khusus untuk Dashboard:
     * - Non-Ekraf (kg) SELALU ditampilkan dalam Ton (dilarang kg).
     * - Ekraf (pcs) ditampilkan dalam pcs.
     */
    public static function formatTonDashboard(float $volume, ?string $satuan = 'kg'): string
    {
        $sat = strtolower(trim((string) ($satuan ?: 'kg')));
        if ($sat === 'pcs') {
            return self::formatDecimal($volume, 0) . ' pcs';
        }

        $ton = $volume / 1000.0;
        $decimals = $ton >= 10 ? 2 : ($ton >= 1 ? 2 : 3);

        return self::formatDecimal($ton, $decimals) . ' Ton';
    }

    public const ALL_SATUAN_PRODUKSI = [
        'kg' => 'kg (Kilogram)',
        'pcs' => 'pcs (Pcs — Ekraf)',
    ];

    /**
     * Menentukan satuan standar berdasarkan kategori:
     * 'pcs' untuk Ekonomi Kreatif (Ekraf Pangan & Non-Pangan), 'kg' untuk selain Ekraf.
     */
    public static function isEkrafKategori(?string $kode, ?string $nama = null): bool
    {
        $combined = strtolower(trim((string) $kode . ' ' . (string) $nama));

        return str_contains($combined, 'ekraf')
            || str_contains($combined, 'kreatif')
            || str_contains($combined, 'olahan')
            || str_contains($combined, 'kerajinan');
    }

    public static function satuanUntukKategori(?string $kode, ?string $nama = null): string
    {
        return self::isEkrafKategori($kode, $nama) ? 'pcs' : 'kg';
    }

    /**
     * Mendeteksi profil kategori ('pertanian', 'peternakan', 'perikanan', 'ekraf') untuk formulir dinamis.
     */
    public static function detectKategoriProfil(?string $kode, ?string $nama = null): string
    {
        $combined = strtolower(trim((string) $kode . ' ' . (string) $nama));

        if (str_contains($combined, 'ternak') || str_contains($combined, 'hewan') || str_contains($combined, 'unggas')) {
            return 'peternakan';
        }
        if (str_contains($combined, 'ikan') || str_contains($combined, 'laut') || str_contains($combined, 'tambak') || str_contains($combined, 'nelayan')) {
            return 'perikanan';
        }
        if (str_contains($combined, 'ekraf') || str_contains($combined, 'kreatif') || str_contains($combined, 'olahan') || str_contains($combined, 'kerajinan')) {
            return 'ekraf';
        }

        return 'pertanian';
    }

    /**
     * Konfigurasi kolom dinamis per profil kategori komoditas.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function kategoriFormConfigs(): array
    {
        return [
            'pertanian' => [
                'profil' => 'pertanian',
                'badge' => 'Pertanian & Perkebunan',
                'produsen_label' => 'Nama Petani',
                'show_kapasitas' => false,
                'produksi_label' => 'Jumlah Hasil Panen',
                'produksi_placeholder' => 'Contoh: 2500',
                'produksi_help' => 'Jumlah hasil panen yang diperoleh petani (kg).',
                'satuan_produksi_default' => 'kg',
                'satuan_produksi_options' => [
                    'kg' => 'kg (Kilogram)',
                ],
            ],
            'peternakan' => [
                'profil' => 'peternakan',
                'badge' => 'Peternakan',
                'produsen_label' => 'Nama Peternak',
                'show_kapasitas' => false,
                'produksi_label' => 'Jumlah Hasil Panen / Produksi',
                'produksi_placeholder' => 'Contoh: 120',
                'produksi_help' => 'Jumlah hasil produksi/panen ternak (kg).',
                'satuan_produksi_default' => 'kg',
                'satuan_produksi_options' => [
                    'kg' => 'kg (Kilogram)',
                ],
            ],
            'perikanan' => [
                'profil' => 'perikanan',
                'badge' => 'Perikanan & Kelautan',
                'produsen_label' => 'Nama Pembudidaya / Nelayan',
                'show_kapasitas' => false,
                'produksi_label' => 'Jumlah Hasil Panen / Tangkapan',
                'produksi_placeholder' => 'Contoh: 1000',
                'produksi_help' => 'Total hasil panen ikan/tambak/tangkapan (kg).',
                'satuan_produksi_default' => 'kg',
                'satuan_produksi_options' => [
                    'kg' => 'kg (Kilogram)',
                ],
            ],
            'ekraf' => [
                'profil' => 'ekraf',
                'badge' => 'Ekonomi Kreatif & Olahan',
                'produsen_label' => 'Nama Produsen / Perajin',
                'show_kapasitas' => false,
                'produksi_label' => 'Jumlah Hasil Produksi',
                'produksi_placeholder' => 'Contoh: 300',
                'produksi_help' => 'Jumlah produk yang dihasilkan per periode (pcs).',
                'satuan_produksi_default' => 'pcs',
                'satuan_produksi_options' => [
                    'pcs' => 'pcs (Ekraf)',
                ],
            ],
        ];
    }

    /**
     * Memformat kuantitas beserta satuan aslinya secara rapi (contoh: "5.000 kg", "250 ekor").
     */
    public static function formatVolume(float $volume, ?string $satuan = 'kg', int $maxDecimals = 2): string
    {
        $cleanSatuan = trim((string) ($satuan ?: 'kg'));

        return self::formatDecimal($volume, $maxDecimals) . ' ' . $cleanSatuan;
    }

    /**
     * Memformat angka desimal bergaya Indonesia dengan memangkas nol di belakang koma.
     */
    public static function formatDecimal(float $value, int $maxDecimals = 2): string
    {
        $formatted = number_format($value, $maxDecimals, ',', '.');
        if ($maxDecimals > 0 && str_contains($formatted, ',')) {
            $formatted = rtrim(rtrim($formatted, '0'), ',');
        }

        return $formatted;
    }

    /**
     * Mengonversi agregasi total produksi desa berbasis massa (kg) menjadi satuan Ton.
     *
     * @return array{nilai: float, satuan: string, formatted: string, is_ton: bool}
     */
    public static function formatTotalDesa(float $volume, ?string $satuan = 'kg'): array
    {
        $cleanSatuan = trim((string) ($satuan ?: 'kg'));
        $lower = strtolower($cleanSatuan);

        if (in_array($lower, ['kg', 'kilogram'], true)) {
            $ton = $volume / 1000.0;

            return [
                'nilai' => $ton,
                'satuan' => 'Ton',
                'formatted' => self::formatDecimal($ton, 3) . ' Ton',
                'is_ton' => true,
            ];
        }

        if ($lower === 'ton') {
            return [
                'nilai' => $volume,
                'satuan' => 'Ton',
                'formatted' => self::formatDecimal($volume, 3) . ' Ton',
                'is_ton' => true,
            ];
        }

        return [
            'nilai' => $volume,
            'satuan' => $cleanSatuan,
            'formatted' => self::formatDecimal($volume, 2) . ' ' . $cleanSatuan,
            'is_ton' => false,
        ];
    }

    /**
     * Menormalisasi daftar nomor bulan panen (1..12) yang unik dan terurut.
     *
     * @return int[]
     */
    public static function normalizeBulanPanen(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $items = is_array($decoded) ? $decoded : explode(',', $raw);
        } elseif (is_array($raw)) {
            $items = $raw;
        } else {
            return [];
        }

        $months = [];
        foreach ($items as $val) {
            $num = (int) $val;
            if ($num >= 1 && $num <= 12) {
                $months[$num] = $num;
            }
        }
        ksort($months);

        return array_values($months);
    }

    /**
     * Menyusun ringkasan label periode panen yang konsisten dari field terstruktur.
     *
     * @param  int[]  $bulanPanen
     */
    public static function buildPeriodePanenLabel(
        ?string $polaPanen,
        ?int $frekuensiPerTahun = null,
        ?int $intervalTahun = null,
        array $bulanPanen = [],
        ?string $fallback = null,
        ?array $acuanKomoditas = null,
        bool $explicitMusiman = false
    ): string {
        $months = self::normalizeBulanPanen($bulanPanen);
        $monthNames = array_map(fn (int $m) => self::BULAN_SINGKAT[$m] ?? (string) $m, $months);
        $monthText = count($monthNames) === 12
            ? 'Jan–Des'
            : implode(', ', $monthNames);

        if ($polaPanen === 'harian') {
            return 'Harian' . ($monthText !== '' && count($monthNames) < 12 ? " ({$monthText})" : ' (Setiap Hari)');
        }
        if ($polaPanen === 'mingguan') {
            return 'Mingguan' . ($monthText !== '' && count($monthNames) < 12 ? " ({$monthText})" : ' (Setiap Minggu)');
        }
        if ($polaPanen === 'bulanan') {
            return 'Bulanan' . ($monthText !== '' ? " ({$monthText})" : ' (Setiap Bulan)');
        }

        if ($explicitMusiman && $polaPanen === 'musiman') {
            return 'Musiman (' . max(1, (int) ($frekuensiPerTahun ?: 1)) . 'x/tahun' . ($monthText !== '' ? ": {$monthText}" : '') . ')';
        }

        if (is_array($acuanKomoditas) && ! empty($acuanKomoditas['lama_panen_teks'])) {
            $durasiTeks = (string) $acuanKomoditas['lama_panen_teks'];
            $rentang = trim((string) ($acuanKomoditas['rentang'] ?? ''));
            $freqVal = max(1, (int) ($acuanKomoditas['frekuensi'] ?? ($frekuensiPerTahun ?: 1)));
            $freqBadge = $rentang !== ''
                ? (str_contains($rentang, 'x') ? $rentang : "{$rentang}x/thn")
                : "{$freqVal}x/thn";

            if ($monthText !== '') {
                return "Siklus {$durasiTeks} ({$monthText})";
            }

            return "Siklus {$durasiTeks} ({$freqBadge})";
        }

        return match ($polaPanen) {
            'musiman' => 'Musiman (' . max(1, (int) ($frekuensiPerTahun ?: 1)) . 'x/tahun' . ($monthText !== '' ? ": {$monthText}" : '') . ')',
            'tahunan' => 'Tahunan (per ' . max(1, (int) ($intervalTahun ?: 1)) . ' tahun' . ($monthText !== '' ? ": {$monthText}" : '') . ')',
            'triwulan', 'semester' => count($months) > 0
                ? count($months) . 'x/tahun' . ($monthText !== '' ? " ({$monthText})" : '')
                : trim((string) ($fallback ?: 'Sesuai Jadwal Panen')),
            default => trim((string) ($fallback ?: (count($months) > 0 ? count($months) . "x/tahun ({$monthText})" : 'Sesuai Jadwal Panen'))),
        };
    }

    /**
     * Mengekstrak dan menyusun struktur periode panen dari input array.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $acuanKomoditas
     * @return array{pola_panen: ?string, frekuensi_per_tahun: ?int, interval_tahun: ?int, bulan_panen: int[], periode_panen: string}
     */
    public static function extractPeriodePanen(array $row, ?array $acuanKomoditas = null): array
    {
        $bulanPanen = self::normalizeBulanPanen($row['bulan_panen'] ?? []);
        $rawPola = isset($row['pola_panen']) ? trim((string) $row['pola_panen']) : '';
        $pola = $rawPola !== ''
            ? $rawPola
            : ($acuanKomoditas['pola_panen'] ?? null);
        if (! $pola && count($bulanPanen) > 0) {
            $pola = match (true) {
                count($bulanPanen) >= 12 => 'bulanan',
                count($bulanPanen) >= 3 => 'triwulan',
                count($bulanPanen) === 2 => 'semester',
                default => 'musiman',
            };
        }

        $acuanMatchesPola = is_array($acuanKomoditas)
            && isset($acuanKomoditas['frekuensi'], $acuanKomoditas['pola_panen'])
            && ($pola === $acuanKomoditas['pola_panen']);

        $hasExplicitFrek = isset($row['frekuensi_per_tahun']) && $row['frekuensi_per_tahun'] !== '';
        $explicitMusiman = ($rawPola === 'musiman') && $hasExplicitFrek;

        $frekuensi = $hasExplicitFrek
            ? max(1, (int) $row['frekuensi_per_tahun'])
            : ($acuanMatchesPola ? max(1, (int) $acuanKomoditas['frekuensi']) : null);
        $interval = isset($row['interval_tahun']) && $row['interval_tahun'] !== ''
            ? max(1, (int) $row['interval_tahun'])
            : null;
        $fallback = isset($row['periode_panen']) && trim((string) $row['periode_panen']) !== ''
            ? trim((string) $row['periode_panen'])
            : 'Sesuai Jadwal Panen';

        $label = $pola
            ? self::buildPeriodePanenLabel($pola, $frekuensi, $interval, $bulanPanen, $fallback, $acuanKomoditas, $explicitMusiman)
            : $fallback;

        $frekuensiAuto = match ($pola) {
            'harian' => $frekuensi ?: 300,
            'mingguan' => $frekuensi ?: 48,
            'bulanan' => $frekuensi ?: 12,
            'triwulan' => $frekuensi ?: ($acuanKomoditas['frekuensi'] ?? 3),
            'semester' => $frekuensi ?: ($acuanKomoditas['frekuensi'] ?? 2),
            'musiman' => $frekuensi ?: (count($bulanPanen) > 0 ? count($bulanPanen) : 1),
            default => $frekuensi,
        };

        return [
            'pola_panen' => $pola,
            'frekuensi_per_tahun' => $frekuensiAuto,
            'interval_tahun' => $pola === 'tahunan' ? ($interval ?: 1) : null,
            'bulan_panen' => $bulanPanen,
            'periode_panen' => Str::limit($label, 150, ''),
        ];
    }

    /**
     * Normalisasi input periode produksi sederhana (termasuk interval tahun untuk pola "Tahunan").
     *
     * @return array{periode_panen: string, pola_panen: ?string, interval_tahun: ?int}
     */
    public static function resolveSimplePeriode(?string $periodePanen, mixed $intervalTahun = null, string $default = 'Per 3 Bulan'): array
    {
        $periode = trim((string) $periodePanen) ?: $default;

        if (strcasecmp($periode, 'Tahunan') === 0) {
            $interval = max(1, min(50, (int) ($intervalTahun ?: 1)));

            return [
                'periode_panen' => $interval > 1 ? "Per {$interval} Tahun" : 'Tahunan',
                'pola_panen' => 'tahunan',
                'interval_tahun' => $interval,
            ];
        }

        return [
            'periode_panen' => $periode,
            'pola_panen' => null,
            'interval_tahun' => null,
        ];
    }
}
