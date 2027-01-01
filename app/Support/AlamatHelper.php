<?php

namespace App\Support;

class AlamatHelper
{
    private const PHONETIC_MAP = [
        'ratu' => 'satu',
        'batu' => 'satu',
        'sat' => 'satu',
        'setu' => 'satu',
        'katu' => 'satu',
        'atu' => 'satu',
        'sapu' => 'satu',
        'sato' => 'satu',
        'jua' => 'dua',
        'tua' => 'dua',
        'rua' => 'dua',
        'duo' => 'dua',
        'gua' => 'dua',
        'iga' => 'tiga',
        'tiba' => 'tiga',
        'rika' => 'tiga',
        'tika' => 'tiga',
        'ampat' => 'empat',
        'tempat' => 'empat',
        'pat' => 'empat',
        'mpat' => 'empat',
        'gima' => 'lima',
        'ima' => 'lima',
        'rima' => 'lima',
        'nam' => 'enam',
        'nem' => 'enam',
        'inam' => 'enam',
        'tuju' => 'tujuh',
        'kujuh' => 'tujuh',
        'tujo' => 'tujuh',
        'lapan' => 'delapan',
        'dapan' => 'delapan',
        'delap' => 'delapan',
        'sambilan' => 'sembilan',
        'bilan' => 'sembilan',
        'milan' => 'sembilan',
        'song' => 'nol',
        'osong' => 'nol',
    ];

    private const UNIT_WORDS = [
        'nol' => 0,
        'kosong' => 0,
        'satu' => 1,
        'dua' => 2,
        'tiga' => 3,
        'empat' => 4,
        'lima' => 5,
        'enam' => 6,
        'tujuh' => 7,
        'delapan' => 8,
        'sembilan' => 9,
        'sepuluh' => 10,
        'sebelas' => 11,
    ];

    /**
     * Menentukan mode autoformat ('RT', 'RW', 'ALAMAT', atau '') dari teks pertanyaan.
     */
    public static function inferQuestionKind(?string $questionText, ?string $description = null): string
    {
        $combined = mb_strtolower(trim((string) $questionText . ' ' . (string) ($description ?? '')));
        if ($combined === '') {
            return '';
        }

        $hasRt = preg_match('/\brt\b/i', $combined) === 1;
        $hasRw = preg_match('/\brw\b/i', $combined) === 1;
        $hasSpecificAddrContainer = preg_match('/\b(alamat|dusun|dukuh|jalan|gang|blok|nomor\s*rumah|no\.?\s*rumah|kode\s*pos)\b/i', $combined) === 1;
        $hasGeneralLocation = preg_match('/\b(domisili|tempat\s*tinggal)\b/i', $combined) === 1;

        // Jangan menganggap pertanyaan terbuka/nama ("Siapa nama ketua RT?", "Kondisi warga RT?") sebagai kolom angka RT/RW
        $isPersonOrOpenQuestion = preg_match('/\b(siapa|nama|ketua|pengurus|perangkat|petugas|warga|jumlah|kegiatan|program|bagaimana|mengapa|kenapa|apa|kendala|masalah|sarana|fasilitas|kondisi|uraikan|jelaskan)\b/i', $combined) === 1;
        $asksExplicitRtNumber = preg_match('/\b(nomor\s+rt|no\.?\s*rt|rt\s+berapa|berapa\s+rt)\b/i', $combined) === 1
            || preg_match('/^\s*rt\b/i', $combined) === 1;
        $asksExplicitRwNumber = preg_match('/\b(nomor\s+rw|no\.?\s*rw|rw\s+berapa|berapa\s+rw)\b/i', $combined) === 1
            || preg_match('/^\s*rw\b/i', $combined) === 1;

        if ((($hasRt && ! $hasRw && ! $hasSpecificAddrContainer && ! $isPersonOrOpenQuestion) || ($asksExplicitRtNumber && ! $hasRw && ! preg_match('/\b(nama|siapa|ketua)\b/i', $combined)))) {
            return 'RT';
        }
        if ((($hasRw && ! $hasRt && ! $hasSpecificAddrContainer && ! $isPersonOrOpenQuestion) || ($asksExplicitRwNumber && ! $hasRt && ! preg_match('/\b(nama|siapa|ketua)\b/i', $combined)))) {
            return 'RW';
        }
        if ($hasSpecificAddrContainer || $hasGeneralLocation || (($hasRt || $hasRw) && ! $isPersonOrOpenQuestion)) {
            return 'ALAMAT';
        }

        return '';
    }

    /**
     * Menormalisasi input RT atau RW (termasuk salah dengar voice-to-text seperti "Rt satu." / "Perw satu.")
     * menjadi angka 2 digit ("01", "02", ...).
     */
    public static function normalizeRtRw(?string $raw, ?string $targetKind = null): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $s = mb_strtolower($trimmed);
        $kind = strtoupper((string) ($targetKind ?? ''));

        $rtMarkerRe = '/(?:^|[\s,.\/-])(?:pak\s+rt|bu\s+rt|ketua\s+rt|pe\s*er\s*te|er\s*te|pe\s*rt|pert|part|arti|r[\s.\-]*t)\b/i';
        $rwMarkerRe = '/(?:^|[\s,.\/-])(?:pak\s+rw|bu\s+rw|ketua\s+rw|pe\s*er\s*we|er\s*e?\s*we|perw(?:e)?|prw|pe\s*rw|r[\s.\-]*w)\b/i';

        $hasRt = preg_match($rtMarkerRe, $s, $rtMatch, PREG_OFFSET_CAPTURE) === 1;
        $hasRw = preg_match($rwMarkerRe, $s, $rwMatch, PREG_OFFSET_CAPTURE) === 1;

        if ($hasRt && $hasRw) {
            $rtPos = (int) $rtMatch[0][1];
            $rwPos = (int) $rwMatch[0][1];
            if ($kind === 'RT' && $rtPos < $rwPos) {
                $s = substr($s, $rtPos, $rwPos - $rtPos);
            } elseif ($kind === 'RW' && $rwPos > $rtPos) {
                $s = substr($s, $rwPos);
            }
        }

        $s = preg_replace('/[.,!?;:\'"()\/\-]+/', ' ', $s) ?? $s;
        $s = preg_replace('/\b(?:pak|bu|ketua)\s+(?:rt|rw|erte|erwe|perw)\b/i', ' ', $s) ?? $s;
        $s = preg_replace('/\b(?:pe\s+er\s+we|pe\s+er\s+te|er\s+te|er\s+we|pe\s+rw|pe\s+rt|r\s+t|r\s+w)\b/i', ' ', $s) ?? $s;
        $s = preg_replace('/\b(?:rt|rw|erte|erwe|erewe|perw|perwe|prw|pert|part|arti|nomor|nomer|no|angka|ke)\b/i', ' ', $s) ?? $s;
        $s = preg_replace('/\b(?:rt|rw|perw|erte|erwe)(\d+)\b/i', '$1', $s) ?? $s;
        $s = trim((string) preg_replace('/\s+/', ' ', $s));

        if ($s !== '') {
            if (preg_match('/\b(\d{1,3})\b/', $s, $m)) {
                return str_pad((string) ((int) $m[1]), 2, '0', STR_PAD_LEFT);
            }

            $split = self::splitCompoundNumberWords($s);
            $words = array_values(array_filter(preg_split('/\s+/', $split) ?: []));
            $mapped = array_map(fn (string $w) => self::PHONETIC_MAP[$w] ?? $w, $words);
            $normalized = implode(' ', $mapped);

            if ($normalized !== '') {
                if (preg_match('/^(?:nol|kosong)(?:\s+(?:nol|kosong))*$/', $normalized)) {
                    return '00';
                }

                $num = self::parseSpokenInt($normalized);
                if ($num !== null && $num >= 0 && $num <= 999) {
                    return str_pad((string) $num, 2, '0', STR_PAD_LEFT);
                }
            }
        }

        $cleanFallback = preg_replace('/^(?:rt|rw)\s+/i', '', $trimmed) ?? $trimmed;
        $cleanFallback = rtrim(trim($cleanFallback), '.,!?;:');

        return $cleanFallback !== '' ? $cleanFallback : null;
    }

    /**
     * Menormalisasi teks alamat agar penyebutan RT/RW dan kata angka menjadi angka baku.
     */
    public static function normalizeAddress(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $s = trim((string) preg_replace('/\s+/', ' ', $raw));
        if ($s === '') {
            return null;
        }

        $s = trim(rtrim($s, '.,'));
        $spokenNumToken = '(?:kosong|nol|seribu|seratus|sebelas|sepuluh|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|ratu|batu|sat|setu|atu|jua|tua|iga|ampat|pat|mpat|gima|ima|nam|nem|tuju|lapan|sambilan|bilan|belas|puluh|ratus|ribu|\d+)';
        $numSeq = $spokenNumToken . '(?:\s+' . $spokenNumToken . '){0,4}';

        $rtPrefixRe = '/(?:^|\b)(?:pak\s+rt|bu\s+rt|pe\s+er\s+te|er\s+te|pe\s+rt|r\s*\.?\s*t|rt|erte|pert|arti)(?:\s+(?:nomor|nomer|no|angka|ke))?\.?\s*(?:\/\s*)?(' . $numSeq . ')\b/i';
        $rwPrefixRe = '/(?:^|\b)(?:pak\s+rw|bu\s+rw|pe\s+er\s+we|er\s+e?\s+we|pe\s+rw|r\s*\.?\s*w|rw|erwe|erewe|perw(?:e)?|prw)(?:\s+(?:nomor|nomer|no|angka|ke))?\.?\s*(?:\/\s*)?(' . $numSeq . ')\b/i';

        $s = preg_replace_callback($rtPrefixRe, function (array $m): string {
            $norm = self::normalizeRtRw($m[1], 'RT');
            return $norm !== null && preg_match('/^\d+$/', $norm) ? 'RT ' . $norm : $m[0];
        }, $s) ?? $s;

        $s = preg_replace_callback($rwPrefixRe, function (array $m): string {
            $norm = self::normalizeRtRw($m[1], 'RW');
            return $norm !== null && preg_match('/^\d+$/', $norm) ? 'RW ' . $norm : $m[0];
        }, $s) ?? $s;

        $s = preg_replace_callback('/\bRT\s+(\d{1,3})\s*\/\s*(\d{1,3})\b/i', function (array $m): string {
            return 'RT ' . str_pad((string) ((int) $m[1]), 2, '0', STR_PAD_LEFT)
                . ' RW ' . str_pad((string) ((int) $m[2]), 2, '0', STR_PAD_LEFT);
        }, $s) ?? $s;

        $s = preg_replace_callback('/\bkode\s*pos\s+(' . $numSeq . ')\b/i', function (array $m): string {
            $tokens = preg_split('/\s+/', mb_strtolower(trim($m[1]))) ?: [];
            $digits = [];
            foreach ($tokens as $tok) {
                if (preg_match('/^\d$/', $tok)) {
                    $digits[] = $tok;
                } elseif (isset(self::UNIT_WORDS[$tok]) && self::UNIT_WORDS[$tok] <= 9) {
                    $digits[] = (string) self::UNIT_WORDS[$tok];
                } else {
                    $digits = [];
                    break;
                }
            }
            if (count($tokens) >= 4 && count($digits) === count($tokens)) {
                return 'Kode Pos ' . implode('', $digits);
            }
            $parsed = self::parseSpokenInt(self::splitCompoundNumberWords(mb_strtolower(trim($m[1]))));
            return $parsed !== null ? 'Kode Pos ' . $parsed : $m[0];
        }, $s) ?? $s;

        $s = self::splitCompoundNumberWords($s);
        $singleOrCompoundRe = '/\b(?:(?:kosong|nol)\s+)?(?:seribu|seratus|sebelas|sepuluh|(?:dua|tiga|empat|lima|enam|tujuh|delapan|sembilan)\s+(?:belas|puluh(?:\s+(?:satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan))?|ratus(?:\s+(?:sebelas|sepuluh|(?:dua|tiga|empat|lima|enam|tujuh|delapan|sembilan)\s+(?:belas|puluh(?:\s+(?:satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan))?)|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan))?|ribu)|(?:seratus\s+(?:sebelas|sepuluh|(?:dua|tiga|empat|lima|enam|tujuh|delapan|sembilan)\s+(?:belas|puluh(?:\s+(?:satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan))?)|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan))|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan)\b/i';

        $s = preg_replace_callback($singleOrCompoundRe, function (array $m): string {
            $clean = mb_strtolower(trim($m[0]));
            $hasZeroPrefix = preg_match('/^(?:kosong|nol)\s+/', $clean) === 1;
            $parsed = self::parseSpokenInt($clean);
            if ($parsed === null) {
                return $m[0];
            }
            if ($hasZeroPrefix && $parsed >= 0 && $parsed < 10) {
                return '0' . $parsed;
            }
            return (string) $parsed;
        }, $s) ?? $s;

        $s = preg_replace('/\b(?:rt|Rt|rT)\b/', 'RT', $s) ?? $s;
        $s = preg_replace('/\b(?:rw|Rw|rW)\b/', 'RW', $s) ?? $s;

        return trim((string) preg_replace('/\s+/', ' ', $s));
    }

    /**
     * Mengekstrak nama Dusun / Dukuh dari teks alamat lengkap tanpa merusak alamat asli.
     */
    public static function extractDusunFromAddress(?string $alamat): ?string
    {
        if ($alamat === null) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/', ' ', $alamat));
        if ($clean === '') {
            return null;
        }

        if (preg_match('/\b((?:Dusun|Dukuh|Kampung)\s+[A-Za-z0-9\s\-]+?)(?=\s+(?:Jl\.?|Jalan|Gang|Gg\.?|RT\b|RW\b|No\.?|Nomor|Blok)\b|[,\/]|$)/iu', $clean, $m)) {
            $extracted = trim($m[1], " \t\n\r\0\x0B.,;-/");
            if ($extracted !== '') {
                return mb_substr($extracted, 0, 100);
            }
        }

        // Jika teks pendek dan tidak memuat penanda jalan/nomor rumah, anggap sebagai nama dusun/lokasi
        if (mb_strlen($clean) <= 45 && ! preg_match('/\b(?:Jl\.?|Jalan|Gang|Gg\.?|RT\b|RW\b|No\.?|Nomor)\b/iu', $clean)) {
            return $clean;
        }

        return null;
    }

    private static function splitCompoundNumberWords(string $text): string
    {
        return preg_replace('/\b(dua|tiga|empat|lima|enam|tujuh|delapan|sembilan)(belas|puluh|ratus|ribu|juta)\b/i', '$1 $2', $text) ?? $text;
    }

    private static function parseSpokenInt(string $str): ?int
    {
        $s = trim(mb_strtolower($str));
        if ($s === '') {
            return null;
        }
        if (preg_match('/^\d+$/', $s)) {
            return (int) $s;
        }
        if ($s === 'nol' || $s === 'kosong') {
            return 0;
        }

        // Ucapan dua digit berurutan ("dua lima" -> 25)
        $s = preg_replace_callback('/\b(satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan)\s+(satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan)\b/i', function (array $m): string {
            return (string) (self::UNIT_WORDS[$m[1]] * 10 + self::UNIT_WORDS[$m[2]]);
        }, $s) ?? $s;

        if (preg_match('/^\d+$/', $s)) {
            return (int) $s;
        }

        $parseUpTo999 = function (string $sub): int {
            $sub = trim($sub);
            if ($sub === '') {
                return 0;
            }
            if (is_numeric($sub)) {
                return (int) $sub;
            }

            $total = 0;
            if (str_starts_with($sub, 'seratus')) {
                $total += 100;
                $sub = trim(substr($sub, 7));
            } elseif (preg_match('/^(.*?)\s*ratus\s*(.*)$/i', $sub, $rm)) {
                $rPart = trim($rm[1]);
                $rCount = is_numeric($rPart) ? (int) $rPart : (self::UNIT_WORDS[$rPart] ?? 1);
                $total += $rCount * 100;
                $sub = trim($rm[2]);
            }

            $numMap = [
                'sembilan puluh' => 90, 'delapan puluh' => 80, 'tujuh puluh' => 70,
                'enam puluh' => 60, 'lima puluh' => 50, 'empat puluh' => 40,
                'tiga puluh' => 30, 'dua puluh' => 20, 'sepuluh' => 10,
                'sembilan belas' => 19, 'delapan belas' => 18, 'tujuh belas' => 17,
                'enam belas' => 16, 'lima belas' => 15, 'empat belas' => 14,
                'tiga belas' => 13, 'dua belas' => 12, 'sebelas' => 11,
                'sembilan' => 9, 'delapan' => 8, 'tujuh' => 7, 'enam' => 6,
                'lima' => 5, 'empat' => 4, 'tiga' => 3, 'dua' => 2, 'satu' => 1,
                'nol' => 0, 'kosong' => 0,
            ];

            foreach ($numMap as $w => $val) {
                if (preg_match('/\b' . preg_quote($w, '/') . '\b/i', $sub)) {
                    $total += $val;
                    $sub = trim(preg_replace('/\b' . preg_quote($w, '/') . '\b/i', '', $sub, 1) ?? '');
                }
            }

            if ($sub !== '' && is_numeric($sub)) {
                $total += (int) $sub;
            }

            return $total;
        };

        $grand = 0;
        $rem = $s;

        if (preg_match('/^(.*?)\s*seribu\s*(.*)$/i', $rem, $m)) {
            $grand += 1000;
            $rem = trim($m[2]);
        } elseif (preg_match('/^(.*?)\s*ribu\s*(.*)$/i', $rem, $m)) {
            $rPart = trim($m[1]);
            $grand += ($rPart === '' || $rPart === 'se') ? 1000 : max(1, $parseUpTo999($rPart)) * 1000;
            $rem = trim($m[2]);
        }

        if ($rem !== '') {
            $grand += $parseUpTo999($rem);
        }

        return $grand > 0 ? $grand : null;
    }
}
