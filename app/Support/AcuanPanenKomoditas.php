<?php

namespace App\Support;

use App\Models\Master\ItemKomoditas;
use App\Models\Master\KategoriKomoditas;
use App\Models\Master\MasterKomoditas;
use App\Models\Master\ReferensiKomoditas;
use Illuminate\Support\Facades\Schema;

class AcuanPanenKomoditas
{
    /** @var array<int, ReferensiKomoditas>|null */
    private static ?array $dbCatalogCache = null;

    private static ?bool $tableExistsCache = null;

    public static function clearCache(): void
    {
        self::$dbCatalogCache = null;
        self::$tableExistsCache = null;
    }

    /**
     * Daftar Kelompok / Master Komoditas murni Kabupaten Pati (berdasarkan data BPS, Dispertan,
     * DKP / PPP Bajomulyo, & Disdagperin Kab. Pati), tanpa duplikasi maupun komoditas luar daerah.
     *
     * @return array<int, array{kode: string, nama: string, masters: array<int, array{kode: string, nama: string}>}>
     */
    public static function masterDefinitions(): array
    {
        return [
            [
                'kode' => 'PERTANIAN',
                'nama' => 'Pertanian',
                'masters' => [
                    // Pangan & Palawija (Faktual Kab. Pati)
                    ['kode' => 'BERAS', 'nama' => 'Beras'],
                    ['kode' => 'SEREALIA', 'nama' => 'Serealia'],
                    ['kode' => 'KACANG', 'nama' => 'Kacang'],
                    ['kode' => 'SINGKONG', 'nama' => 'Singkong'],
                    ['kode' => 'PORANG', 'nama' => 'Porang'],
                    // Sayuran, Bumbu & Jamur (Faktual Kab. Pati)
                    ['kode' => 'CABAI', 'nama' => 'Cabai'],
                    ['kode' => 'BAWANG', 'nama' => 'Bawang'],
                    ['kode' => 'TOMAT', 'nama' => 'Tomat'],
                    ['kode' => 'TERONG', 'nama' => 'Terong'],
                    ['kode' => 'MENTIMUN', 'nama' => 'Mentimun'],
                    ['kode' => 'BAYAM', 'nama' => 'Bayam'],
                    ['kode' => 'KANGKUNG', 'nama' => 'Kangkung'],
                    ['kode' => 'JAMUR', 'nama' => 'Jamur'],
                    // Buah (Faktual Kab. Pati)
                    ['kode' => 'PISANG', 'nama' => 'Pisang'],
                    ['kode' => 'MANGGA', 'nama' => 'Mangga'],
                    ['kode' => 'DURIAN', 'nama' => 'Durian'],
                    ['kode' => 'JERUK', 'nama' => 'Jeruk'],
                    ['kode' => 'JAMBU', 'nama' => 'Jambu'],
                    ['kode' => 'SEMANGKA', 'nama' => 'Semangka'],
                    ['kode' => 'PEPAYA', 'nama' => 'Pepaya'],
                    ['kode' => 'RAMBUTAN', 'nama' => 'Rambutan'],
                    ['kode' => 'KELENGKENG', 'nama' => 'Kelengkeng'],
                    ['kode' => 'ALPUKAT', 'nama' => 'Alpukat'],
                    // Biofarmaka, Perkebunan & Hutan Rakyat (Faktual Kab. Pati)
                    ['kode' => 'JAHE', 'nama' => 'Jahe'],
                    ['kode' => 'KUNYIT', 'nama' => 'Kunyit'],
                    ['kode' => 'LENGKUAS', 'nama' => 'Lengkuas & Kencur'],
                    ['kode' => 'REMPAH', 'nama' => 'Rempah'],
                    ['kode' => 'KOPI', 'nama' => 'Kopi'],
                    ['kode' => 'KELAPA', 'nama' => 'Kelapa'],
                    ['kode' => 'GULA', 'nama' => 'Gula'],
                    ['kode' => 'TEMBAKAU', 'nama' => 'Tembakau'],
                    ['kode' => 'KAYU', 'nama' => 'Kayu'],
                ],
            ],
            [
                'kode' => 'PETERNAKAN',
                'nama' => 'Peternakan',
                'masters' => [
                    ['kode' => 'AYAM', 'nama' => 'Ayam'],
                    ['kode' => 'BEBEK', 'nama' => 'Bebek'],
                    ['kode' => 'ENTOK', 'nama' => 'Entok'],
                    ['kode' => 'PUYUH', 'nama' => 'Puyuh'],
                    ['kode' => 'TELUR', 'nama' => 'Telur'],
                    ['kode' => 'SAPI', 'nama' => 'Sapi'],
                    ['kode' => 'KAMBING', 'nama' => 'Kambing'],
                    ['kode' => 'MADU', 'nama' => 'Madu'],
                ],
            ],
            [
                'kode' => 'PERIKANAN',
                'nama' => 'Perikanan dan Kelautan',
                'masters' => [
                    ['kode' => 'IKAN', 'nama' => 'Ikan'],
                    ['kode' => 'UDANG', 'nama' => 'Udang'],
                    ['kode' => 'KEPITING', 'nama' => 'Kepiting'],
                    ['kode' => 'CUMI', 'nama' => 'Cumi & Sotong'],
                    ['kode' => 'GARAM', 'nama' => 'Garam'],
                ],
            ],
            [
                'kode' => 'EKRAF_PANGAN',
                'nama' => 'Ekonomi Kreatif Pangan',
                'masters' => [
                    ['kode' => 'OLAHAN_IKAN', 'nama' => 'Olahan Ikan & Bandeng'],
                    ['kode' => 'TERASI_PETIS', 'nama' => 'Terasi & Petis'],
                    ['kode' => 'TAPIOKA_OLAHAN', 'nama' => 'Tapioka & Olahan Singkong'],
                    ['kode' => 'KACANG_OLAHAN', 'nama' => 'Kacang Olahan'],
                    ['kode' => 'KULINER_TAPE', 'nama' => 'Kuliner Khas & Tape'],
                    ['kode' => 'OLAHAN_KOPYOR', 'nama' => 'Olahan Kelapa Kopyor & Herbal'],
                ],
            ],
            [
                'kode' => 'EKRAF_NON_PANGAN',
                'nama' => 'Ekonomi Kreatif Non-Pangan',
                'masters' => [
                    ['kode' => 'BATIK', 'nama' => 'Batik'],
                    ['kode' => 'KUNINGAN', 'nama' => 'Kuningan & Cor Logam'],
                    ['kode' => 'KAPUK', 'nama' => 'Kapuk Randu & Kasur'],
                    ['kode' => 'ANYAMAN', 'nama' => 'Anyaman'],
                    ['kode' => 'KONVEKSI', 'nama' => 'Konveksi'],
                    ['kode' => 'BATA_GERABAH', 'nama' => 'Bata, Genteng & Gerabah'],
                ],
            ],
        ];
    }

    /**
     * Katalog faktual referensi item/varietas komoditas Indonesia (Kementan & KKP).
     * Tiap entri adalah varietas/jenis spesifik (mis. Pisang Raja, Pisang Kepok, Beras Mentik, Kedelai Kuning)
     * yang menempel ke Master induknya, tersimpan di backend `referensi_komoditas`,
     * dan tidak tampil di `/master/item-komoditas` sebelum petaninya ada.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function catalogDefinitions(): array
    {
        $masterNamaByKode = [];
        foreach (self::masterDefinitions() as $kat) {
            foreach ($kat['masters'] as $m) {
                $masterNamaByKode[$m['kode']] = $m['nama'];
            }
        }

        $def = static function (
            string $slug,
            string $nama,
            string $kategoriKode,
            string $masterKode,
            string $satuanStandar,
            array $aliases,
            string $tipeSiklus,
            ?int $minHari,
            ?int $maxHari,
            int $jedaHari,
            string $lamaTeks,
            string $durasiKeterangan,
            string $sumber,
            ?int $overrideMin = null,
            ?int $overrideMax = null,
            ?string $catatan = null
        ) use ($masterNamaByKode): array {
            $pred = ReferensiKomoditas::hitungPrediksiPanen(
                $minHari,
                $maxHari,
                $jedaHari,
                $tipeSiklus,
                $overrideMin,
                $overrideMax
            );

            return [
                'slug' => $slug,
                'nama' => $nama,
                'kategori_kode' => $kategoriKode,
                'master_kode' => $masterKode,
                'kelompok_nama' => $masterNamaByKode[$masterKode] ?? $masterKode,
                'satuan_standar' => $satuanStandar,
                'alias_kata_kunci' => array_values(array_unique(array_map(
                    fn (string $v) => mb_strtolower(trim($v)),
                    array_merge([$nama], $aliases)
                ))),
                'tipe_siklus' => $tipeSiklus,
                'lama_panen_min_hari' => $minHari,
                'lama_panen_max_hari' => $maxHari,
                'jeda_siklus_hari' => $jedaHari,
                'lama_panen_teks' => $lamaTeks,
                'durasi_keterangan' => $durasiKeterangan,
                'frekuensi_min_tahun' => $pred['min'],
                'frekuensi_max_tahun' => $pred['max'],
                'prediksi_panen_per_tahun' => $pred['prediksi'],
                'rentang_panen_teks' => $pred['rentang'],
                'sumber_referensi' => $sumber,
                'catatan_budidaya' => $catatan,
                'is_active' => true,
            ];
        };

        return [
            // === BERAS ===
            $def('beras-ir64', 'Beras IR64', 'PERTANIAN', 'BERAS', 'kg', ['padi', 'beras', 'padi sawah', 'beras ir64', 'beras ciherang', 'beras lele'], 'siklus', 100, 125, 20, '3–4 bulan (100–125 hari)', '3–4 bulan / 100–125 hari tanam (+ jeda olah tanah ±20 hari)', 'Kementan / BB Padi', 2, 3),
            $def('beras-mentik', 'Beras Mentik Wangi', 'PERTANIAN', 'BERAS', 'kg', ['beras mentik', 'beras pandan wangi', 'beras rojolele'], 'siklus', 110, 125, 20, '3,5–4 bulan (110–125 hari)', '110–125 hari tanam (+ jeda olah tanah ±20 hari)', 'BB Padi Kementan', 2, 3),
            $def('padi-genjah', 'Padi Genjah Inpari', 'PERTANIAN', 'BERAS', 'kg', ['padi inpari', 'padi genjah'], 'siklus', 90, 100, 20, '3–3,5 bulan (90–100 hari)', '90–100 hari setelah tanam (+ jeda ±20 hari)', 'BB Padi Kementan', 2, 3),
            $def('beras-merah-hitam', 'Beras Merah Organik', 'PERTANIAN', 'BERAS', 'kg', ['padi gogo', 'padi ladang', 'beras merah', 'beras hitam'], 'siklus', 110, 130, 30, '3,5–4,5 bulan (110–130 hari)', '110–130 hari lahan tadah hujan', 'BB Padi Kementan', 1, 2),
            $def('beras-ketan', 'Beras Ketan Putih', 'PERTANIAN', 'BERAS', 'kg', ['ketan', 'padi ketan', 'ketan putih'], 'siklus', 115, 135, 20, '4–4,5 bulan (115–135 hari)', '115–135 hari tanam (+ jeda ±20 hari)', 'BB Padi Kementan', 2, 2),
            $def('beras-ketan-hitam', 'Beras Ketan Hitam', 'PERTANIAN', 'BERAS', 'kg', ['ketan hitam', 'padi ketan hitam'], 'siklus', 115, 135, 20, '4–4,5 bulan (115–135 hari)', '115–135 hari tanam (+ jeda ±20 hari)', 'BB Padi Kementan', 2, 2),

            // === SEREALIA ===
            $def('jagung-pipilan', 'Jagung Pipilan', 'PERTANIAN', 'SEREALIA', 'kg', ['jagung', 'jagung kuning', 'jagung hibrida', 'jagung komposit'], 'siklus', 90, 105, 15, '3–3,5 bulan (90–105 hari)', '90–105 hari tanam s.d. pipil kering (+ jeda ±15 hari)', 'Balitsereal Kementan', 2, 3),
            $def('jagung-manis', 'Jagung Manis', 'PERTANIAN', 'SEREALIA', 'kg', ['jagung manis pipil', 'sweet corn'], 'siklus', 65, 75, 14, '2–2,5 bulan (65–75 hari)', '65–75 hari panen tongkol muda', 'Balitsereal Kementan'),
            $def('sorgum', 'Sorgum', 'PERTANIAN', 'SEREALIA', 'kg', ['sorgum', 'sorghum', 'cantel'], 'siklus', 90, 105, 15, '3–3,5 bulan (90–105 hari)', '90–105 hari tanam (bisa ratun setelah panen pertama)', 'Balitsereal Kementan'),
            $def('wijen', 'Wijen', 'PERTANIAN', 'SEREALIA', 'kg', ['biji wijen'], 'siklus', 90, 110, 20, '3–3,5 bulan (90–110 hari)', '90–110 hari lahan palawija', 'Balittas Kementan'),

            // === KACANG (TERMASUK KEDELAI!) ===
            $def('kedelai-kuning', 'Kedelai Kuning', 'PERTANIAN', 'KACANG', 'kg', ['kedelai', 'kedele', 'kedelai anjasmoro', 'kedelai detap'], 'siklus', 75, 90, 15, '2,5–3 bulan (75–90 hari)', '75–90 hari tanam s.d. polong masak kering', 'Balitkabi Kementan', 3, 4),
            $def('kedelai-hitam', 'Kedelai Hitam', 'PERTANIAN', 'KACANG', 'kg', ['kedelai mallika', 'kedelai kecap'], 'siklus', 80, 95, 15, '2,5–3 bulan (80–95 hari)', '80–95 hari tanam s.d. polong tua', 'Balitkabi Kementan', 3, 3),
            $def('kedelai-edamame', 'Kedelai Edamame', 'PERTANIAN', 'KACANG', 'kg', ['edamame'], 'siklus', 65, 75, 14, '2–2,5 bulan (65–75 hari)', '65–75 hari panen polong hijau segar', 'Balitkabi Kementan'),
            $def('kacang-tanah', 'Kacang Tanah', 'PERTANIAN', 'KACANG', 'kg', ['kacang tanah kupas', 'kacang brul'], 'siklus', 90, 100, 15, '±3 bulan (90–100 hari)', '90–100 hari tanam', 'Balitkabi Kementan'),
            $def('kacang-hijau', 'Kacang Hijau', 'PERTANIAN', 'KACANG', 'kg', ['kacang ijo'], 'siklus', 55, 65, 15, '±2 bulan (55–65 hari)', '55–65 hari tanam', 'Balitkabi Kementan'),
            $def('kacang-panjang', 'Kacang Panjang', 'PERTANIAN', 'KACANG', 'kg', ['kacang lanjaran'], 'siklus', 70, 90, 14, '2,5–3 bulan (70–90 hari)', 'Mulai petik hari ke-40 hingga akhir siklus 70–90 hari', 'Balitkabi Kementan'),
            $def('buncis', 'Buncis', 'PERTANIAN', 'KACANG', 'kg', ['buncis tegak', 'baby buncis'], 'siklus', 50, 65, 14, '±2 bulan (50–65 hari)', '50–65 hari siklus panen', 'Balitsa Kementan'),
            $def('kacang-kapri', 'Kacang Kapri', 'PERTANIAN', 'KACANG', 'kg', ['kapri', 'kacang ercis', 'ercis'], 'siklus', 60, 75, 14, '2–2,5 bulan (60–75 hari)', '60–75 hari tanam', 'Balitsa Kementan'),
            $def('kacang-merah', 'Kacang Merah', 'PERTANIAN', 'KACANG', 'kg', ['kacang jago', 'kacang kidney'], 'siklus', 75, 90, 15, '2,5–3 bulan (75–90 hari)', '75–90 hari tanam', 'Balitkabi Kementan'),
            $def('kacang-koro', 'Kacang Koro Pedang', 'PERTANIAN', 'KACANG', 'kg', ['koro', 'koro pedang', 'kacang bogor'], 'siklus', 110, 140, 15, '3,5–4,5 bulan (110–140 hari)', '110–140 hari tanam s.d. biji tua', 'Balitkabi Kementan'),
            $def('kecipir', 'Kecipir', 'PERTANIAN', 'KACANG', 'kg', ['cipir', 'kacang botol'], 'siklus', 90, 120, 15, '3–4 bulan (90–120 hari)', 'Petik polong muda bertahap 60–120 hari', 'Balitsa Kementan', 3, 3),

            // === SINGKONG, UBI JALAR, KENTANG, TALAS, PORANG, WORTEL ===
            $def('singkong-konsumsi', 'Singkong Konsumsi', 'PERTANIAN', 'SINGKONG', 'kg', ['ubi kayu', 'singkong', 'singkong mentega', 'ketela pohon'], 'siklus', 210, 270, 0, '7–9 bulan', '7–9 bulan tanam s.d. panen umbi konsumsi Kab. Pati', 'Balitkabi Kementan', 1, 1),
            $def('singkong-industri', 'Singkong Tapioka', 'PERTANIAN', 'SINGKONG', 'kg', ['singkong racun', 'singkong tapioka', 'singkong industri', 'tapioka', 'ketela industri'], 'siklus', 270, 365, 0, '9–12 bulan', '9–12 bulan untuk rendemen pati tapioka sentra Margoyoso–Tayu', 'Balitkabi / Dispertan Pati', 1, 1),
            $def('ubi-jalar-ungu', 'Ubi Jalar Ungu', 'PERTANIAN', 'UBI_JALAR', 'kg', ['ubi ungu', 'ubi', 'ubi jalar'], 'siklus', 105, 135, 15, '3,5–4,5 bulan', '105–135 hari (3,5–4,5 bulan)', 'Balitkabi Kementan', 2, 3),
            $def('ubi-jalar-kuning', 'Ubi Jalar Kuning', 'PERTANIAN', 'UBI_JALAR', 'kg', ['ubi kuning', 'ubi putih'], 'siklus', 95, 120, 15, '3–4 bulan (95–120 hari)', '95–120 hari tanam', 'Balitkabi Kementan', 2, 3),
            $def('ubi-cilembu', 'Ubi Cilembu (Ubi Madu)', 'PERTANIAN', 'UBI_JALAR', 'kg', ['ubi madu', 'cilembu'], 'siklus', 120, 150, 15, '4–5 bulan', '120–150 hari (4–5 bulan)', 'Balitkabi Kementan', 2, 2),
            $def('kentang-granola', 'Kentang Granola (Sayur)', 'PERTANIAN', 'KENTANG', 'kg', ['kentang', 'kentang granola', 'kentang sayur'], 'siklus', 90, 110, 20, '3–3,5 bulan (90–110 hari)', '90–110 hari di sentra dataran tinggi', 'Balitsa Kementan'),
            $def('kentang-atlantik', 'Kentang Atlantik (Industri)', 'PERTANIAN', 'KENTANG', 'kg', ['kentang atlantik', 'kentang industri', 'kentang hitam', 'kumili'], 'siklus', 100, 125, 20, '3,5–4 bulan (100–125 hari)', '100–125 hari tanam', 'Balitsa Kementan'),
            $def('talas-bogor', 'Talas Bogor', 'PERTANIAN', 'TALAS', 'kg', ['talas', 'talas sutra', 'kimpul', 'keladi'], 'siklus', 180, 270, 0, '6–9 bulan', '6–9 bulan (180–270 hari)', 'Balitkabi Kementan', 1, 1),
            $def('talas-beneng', 'Talas Beneng', 'PERTANIAN', 'TALAS', 'kg', ['talas beneng'], 'siklus', 240, 365, 0, '8–12 bulan', '8–12 bulan umbi besar', 'Balitkabi Kementan', 1, 1),
            $def('talas-jepang', 'Talas Jepang (Satoimo)', 'PERTANIAN', 'TALAS', 'kg', ['satoimo'], 'siklus', 120, 150, 15, '4–5 bulan', '120–150 hari (4–5 bulan)', 'Balitkabi Kementan'),
            $def('porang', 'Porang', 'PERTANIAN', 'PORANG', 'kg', ['iles iles', 'iles-iles', 'porang pati'], 'tahunan', 210, 365, 0, '7–12 bulan (1x/thn)', 'Panen 1 musim/tahun saat tanaman dorman sentra Tlogowungu–Gembong', 'Balitkabi / Dispertan Pati', 1, 1),
            $def('wortel', 'Wortel', 'PERTANIAN', 'WORTEL', 'kg', ['wortel brastagi', 'wortel lokal', 'lobak', 'lobak putih', 'bit', 'bengkuang'], 'siklus', 90, 105, 15, '3–3,5 bulan (90–105 hari)', '90–105 hari tanam', 'Balitsa Kementan'),

            // === CABAI ===
            $def('cabai-rawit-merah', 'Cabai Rawit Merah', 'PERTANIAN', 'CABAI', 'kg', ['cabai', 'cabe', 'cabai rawit', 'cabe rawit', 'cabe rawit merah', 'cabai domba'], 'siklus', 75, 120, 15, '2,5–4 bulan (75–120 hari)', 'Mulai petik 75–90 HST, panen bertahap s.d. 4–5 bulan', 'Balitsa Kementan', 2, 3),
            $def('cabai-rawit-hijau', 'Cabai Rawit Hijau', 'PERTANIAN', 'CABAI', 'kg', ['cabe rawit hijau'], 'siklus', 70, 95, 15, '2,5–3 bulan (70–95 hari)', 'Mulai petik 70–75 HST', 'Balitsa Kementan', 3, 4),
            $def('cabai-merah-besar', 'Cabai Merah Besar', 'PERTANIAN', 'CABAI', 'kg', ['cabai merah', 'cabe merah', 'cabe merah besar', 'cabai hijau besar'], 'siklus', 80, 120, 15, '2,5–4 bulan (80–120 hari)', 'Mulai petik 80–90 HST, siklus petik berulang ±4 bulan', 'Ditjen Hortikultura Kementan', 2, 3),
            $def('cabai-merah-keriting', 'Cabai Merah Keriting', 'PERTANIAN', 'CABAI', 'kg', ['cabai keriting', 'cabe keriting', 'cabe merah keriting'], 'siklus', 80, 120, 15, '2,5–4 bulan (80–120 hari)', 'Mulai petik 80–90 HST, siklus produksi ±4 bulan', 'Ditjen Hortikultura Kementan', 2, 3),
            $def('paprika', 'Paprika', 'PERTANIAN', 'CABAI', 'kg', ['paprika merah', 'paprika hijau'], 'siklus', 90, 110, 15, '3–3,5 bulan (90–110 hari)', '90–110 hari tanam', 'Balitsa Kementan'),

            // === BAWANG ===
            $def('bawang-merah', 'Bawang Merah', 'PERTANIAN', 'BAWANG', 'kg', ['brambang'], 'siklus', 55, 70, 15, '±2 bulan (55–70 hari)', '55–70 HST (+ jeda olah tanah ±15 hari)', 'Balitsa Kementan'),
            $def('bawang-putih', 'Bawang Putih', 'PERTANIAN', 'BAWANG', 'kg', ['bawangputih'], 'siklus', 100, 120, 20, '3,5–4 bulan (100–120 hari)', '100–120 hari di sentra dataran tinggi', 'Balitsa Kementan'),
            $def('bawang-bombay', 'Bawang Bombay', 'PERTANIAN', 'BAWANG', 'kg', ['bombay'], 'siklus', 110, 130, 20, '3,5–4,5 bulan (110–130 hari)', '110–130 hari tanam', 'Balitsa Kementan'),
            $def('bawang-daun', 'Bawang Daun', 'PERTANIAN', 'BAWANG', 'kg', ['daun bawang', 'loncang', 'bawang prei', 'prei'], 'siklus', 60, 75, 10, '2–2,5 bulan (60–75 hari)', '60–75 hari tanam', 'Balitsa Kementan'),
            $def('kucai', 'Kucai', 'PERTANIAN', 'BAWANG', 'kg', ['bawang kucai', 'daun kucai'], 'bulanan', 25, 35, 0, 'Panen tiap ±1 bulan', 'Panen pangkas berulang tiap 25–35 hari', 'Balitsa Kementan', 10, 12),

            // === TOMAT, TERONG, MENTIMUN, BAYAM, KANGKUNG, SAWI, KUBIS, SELADA, LABU, JAMUR ===
            $def('tomat-sayur', 'Tomat Sayur', 'PERTANIAN', 'TOMAT', 'kg', ['tomat'], 'siklus', 60, 90, 15, '2–3 bulan (60–90 hari)', '60–90 HST tergantung varietas dataran', 'Balitsa Kementan'),
            $def('tomat-ceri', 'Tomat Ceri', 'PERTANIAN', 'TOMAT', 'kg', ['tomat cherry'], 'siklus', 60, 80, 15, '2–2,5 bulan (60–80 hari)', '60–80 HST panen bertahap', 'Balitsa Kementan'),
            $def('terong-ungu', 'Terong Ungu', 'PERTANIAN', 'TERONG', 'kg', ['terong', 'terung', 'terong hijau', 'terong lalap'], 'siklus', 70, 90, 15, '2,5–3 bulan (70–90 hari)', 'Mulai petik 70–90 HST (panen bertahap)', 'Balitsa Kementan'),
            $def('mentimun', 'Mentimun Lokal', 'PERTANIAN', 'MENTIMUN', 'kg', ['timun', 'mentimun'], 'siklus', 35, 60, 14, '1,5–2 bulan (35–60 hari)', 'Mulai petik 30–45 HST, selesai siklus ±60 hari', 'Balitsa Kementan', 4, 6),
            $def('bayam', 'Bayam Hijau', 'PERTANIAN', 'BAYAM', 'kg', ['bayam', 'bayam hijau', 'bayam cabut'], 'siklus', 25, 35, 7, '1–1,5 bulan (25–35 hari)', '25–35 hari tanam (+ jeda bedeng ±7 hari)', 'Balitsa Kementan'),
            $def('bayam-merah', 'Bayam Merah', 'PERTANIAN', 'BAYAM', 'kg', ['bayam merah'], 'siklus', 25, 35, 7, '1–1,5 bulan (25–35 hari)', '25–35 hari tanam (+ jeda bedeng ±7 hari)', 'Balitsa Kementan'),
            $def('kangkung', 'Kangkung Darat', 'PERTANIAN', 'KANGKUNG', 'kg', ['kangkung', 'kangkung darat'], 'siklus', 25, 35, 7, '1–1,5 bulan (25–35 hari)', '25–35 hari tanam (+ jeda ±7 hari)', 'Ditjen Hortikultura Kementan'),
            $def('kangkung-air', 'Kangkung Air', 'PERTANIAN', 'KANGKUNG', 'kg', ['kangkung air'], 'siklus', 25, 35, 7, '1–1,5 bulan (25–35 hari)', '25–35 hari tanam (+ jeda ±7 hari)', 'Ditjen Hortikultura Kementan'),
            $def('pakcoy', 'Pakcoy (Sawi Sendok)', 'PERTANIAN', 'SAWI', 'kg', ['sawi sendok', 'pokcoy', 'sawi'], 'siklus', 25, 35, 7, '1–1,5 bulan (25–35 hari)', '25–35 hari tanam (+ jeda ±7 hari)', 'Balitsa Kementan'),
            $def('sawi-hijau', 'Sawi Hijau Caisim', 'PERTANIAN', 'SAWI', 'kg', ['sawi hijau', 'caisim', 'kailan'], 'siklus', 30, 45, 7, '1–1,5 bulan (30–45 hari)', '30–45 hari tanam', 'Balitsa Kementan'),
            $def('sawi-putih', 'Sawi Putih (Petsai)', 'PERTANIAN', 'SAWI', 'kg', ['petsai', 'pecai'], 'siklus', 45, 60, 10, '1,5–2 bulan (45–60 hari)', '45–60 hari tanam', 'Balitsa Kementan'),
            $def('kubis', 'Kubis Kol', 'PERTANIAN', 'KUBIS', 'kg', ['kol', 'kobis', 'kubis kol'], 'siklus', 70, 90, 15, '2,5–3 bulan (70–90 hari)', '70–90 hari tanam', 'Balitsa Kementan'),
            $def('brokoli-kembang-kol', 'Brokoli', 'PERTANIAN', 'KUBIS', 'kg', ['brokoli', 'kembang kol', 'bunga kol'], 'siklus', 55, 70, 10, '2–2,5 bulan (55–70 hari)', '55–70 hari tanam', 'Balitsa Kementan'),
            $def('selada', 'Selada Keriting', 'PERTANIAN', 'SELADA', 'kg', ['selada', 'selada keriting', 'selada air'], 'siklus', 30, 45, 7, '1–1,5 bulan (30–45 hari)', '30–45 hari tanam', 'Balitsa Kementan'),
            $def('seledri', 'Seledri', 'PERTANIAN', 'SELEDRI', 'kg', ['seledri', 'daun seledri', 'kemangi', 'daun singkong', 'daun kelor'], 'siklus', 45, 75, 10, '1,5–2,5 bulan (45–75 hari)', '45–75 hari tanam / pangkas berkala', 'Balitsa Kementan'),
            $def('labu-kuning', 'Labu Kuning (Waluh)', 'PERTANIAN', 'LABU', 'kg', ['waluh', 'labu manis'], 'siklus', 85, 110, 15, '3–3,5 bulan (85–110 hari)', '85–110 hari tanam', 'Balitsa Kementan'),
            $def('labu-siam', 'Labu Siam (Jipang)', 'PERTANIAN', 'LABU', 'kg', ['jipang', 'labu siam'], 'mingguan', 120, 150, 0, 'Petik mingguan (mulai 3–4 bln)', 'Petik buah mingguan setelah umur 3–4 bulan (4 minggu/bln × 12 bln = 48x/thn)', 'Balitsa Kementan', 48, 52),
            $def('pare-oyong', 'Pare Hijau', 'PERTANIAN', 'PARE', 'kg', ['pare', 'peria', 'oyong', 'gambas', 'labu air'], 'siklus', 65, 90, 15, '2,5–3 bulan (65–90 hari)', 'Mulai petik hari ke-40 s.d. siklus 65–90 hari', 'Balitsa Kementan'),
            $def('jamur-tiram', 'Jamur Tiram Putih (Gembong)', 'PERTANIAN', 'JAMUR', 'kg', ['jamur', 'jamur tiram', 'jamur ngembes'], 'siklus', 90, 120, 10, '3–4 bulan (90–120 hari)', 'Masa produktif 90–120 hari per siklus baglog sentra Ngembes Gembong', 'Kementan / Dispertan Pati', 3, 4),
            $def('jamur-merang', 'Jamur Merang', 'PERTANIAN', 'JAMUR', 'kg', ['merang', 'jamur padi'], 'siklus', 20, 28, 7, '20–28 hari/siklus', '20–28 hari per siklus media jerami', 'Kementan'),

            // === BUAH SPESIFIK KABUPATEN PATI ===
            $def('pisang-kepok', 'Pisang Kepok', 'PERTANIAN', 'PISANG', 'kg', ['pisang', 'kepok'], 'siklus', 300, 365, 0, '10–12 bulan/tandan', '10–12 bulan tanam hingga panen tandan sentra Cluwak–Tambakromo', 'Balitbu / BPS Kab. Pati', 1, 1),
            $def('pisang-raja', 'Pisang Raja', 'PERTANIAN', 'PISANG', 'kg', ['pisang raja bulu', 'pisang raja sereh'], 'siklus', 300, 365, 0, '10–12 bulan/tandan', '10–12 bulan tanam hingga panen tandan', 'Balitbu Kementan', 1, 1),
            $def('pisang-cavendish', 'Pisang Ambon', 'PERTANIAN', 'PISANG', 'kg', ['pisang ambon', 'pisang mas', 'pisang cavendish'], 'siklus', 240, 300, 0, '8–10 bulan/tandan', '8–10 bulan tanam hingga panen tandan', 'Balitbu / BPS Kab. Pati', 1, 1),
            $def('pisang-susu', 'Pisang Susu', 'PERTANIAN', 'PISANG', 'kg', ['pisang susu'], 'siklus', 240, 300, 0, '8–10 bulan/tandan', '8–10 bulan tanam hingga panen tandan', 'Balitbu / BPS Kab. Pati', 1, 1),
            $def('mangga-kiojay', 'Mangga Kiojay', 'PERTANIAN', 'MANGGA', 'kg', ['mangga kiojay', 'mangga kiojoy', 'kiojay', 'mangga pati'], 'tahunan', 90, 120, 0, '1x musim raya/tahun', 'Varietas mangga jumbo unggulan Kab. Pati (90–120 hr pasca bunga)', 'Dispertan Kab. Pati', 1, 1),
            $def('mangga-arumanis', 'Mangga Arumanis', 'PERTANIAN', 'MANGGA', 'kg', ['mangga', 'mangga harum manis'], 'tahunan', 90, 120, 0, '1x musim raya/tahun', 'Panen raya musiman 1x setahun sentra Pucakwangi–Jaken', 'Balitbu Tropika / Dispertan Pati', 1, 1),
            $def('mangga-manalagi', 'Mangga Manalagi', 'PERTANIAN', 'MANGGA', 'kg', ['mangga manalagi', 'mangga gadung'], 'tahunan', 90, 120, 0, '1x musim raya/tahun', 'Panen musiman 1x setahun sentra Kab. Pati', 'Balitbu Tropika / Dispertan Pati', 1, 1),
            $def('durian-montong', 'Durian Montong', 'PERTANIAN', 'DURIAN', 'kg', ['durian', 'duren', 'durian montong'], 'tahunan', 110, 140, 0, '1x musim/tahun (4 bln/bunga)', '110–140 hari pasca mekar bunga sentra Gembong–Gunungwungkal–Cluwak', 'Balitbu Tropika / BPS Kab. Pati', 1, 2),
            $def('durian-lokal-muria', 'Durian Lokal Muria', 'PERTANIAN', 'DURIAN', 'kg', ['durian muria', 'durian gembong', 'durian lokal'], 'tahunan', 110, 140, 0, '1x musim/tahun (4 bln/bunga)', '110–140 hari pasca mekar bunga sentra lereng Muria Pati', 'Balitbu Tropika / BPS Kab. Pati', 1, 2),
            $def('jeruk-siam', 'Jeruk Siam', 'PERTANIAN', 'JERUK', 'kg', ['jeruk', 'jeruk manis', 'jeruk keprok'], 'tahunan', 240, 270, 0, '8–9 bulan (1–2x/thn)', '8–9 bulan pembungaan s.d. masak', 'Balitjestro Kementan', 1, 2),
            $def('jeruk-pamelo-bageng', 'Jeruk Pamelo Bageng', 'PERTANIAN', 'JERUK', 'kg', ['jeruk pamelo', 'pamelo', 'jeruk bali', 'jeruk bageng'], 'tahunan', 210, 270, 0, '7–9 bulan (1–2x/thn)', '7–9 bulan pembungaan s.d. panen sentra Bageng Gembong Pati', 'Balitjestro / Pemkab Pati', 1, 2),
            $def('jeruk-nipis', 'Jeruk Nipis', 'PERTANIAN', 'JERUK', 'kg', ['jeruk nipis', 'jeruk pecel'], 'bulanan', 21, 30, 0, 'Petik tiap 2–4 minggu', 'Panen petik berkala sepanjang tahun (BPS Kab. Pati)', 'Balitjestro / BPS Kab. Pati', 12, 24),
            $def('pepaya-california', 'Pepaya California', 'PERTANIAN', 'PEPAYA', 'kg', ['pepaya', 'pepaya calina', 'pepaya lokal'], 'mingguan', 210, 270, 0, 'Petik mingguan (mulai 7–9 bln)', 'Mulai panen 7–9 bulan, dipetik rutin mingguan (48x/thn)', 'Balitbu / BPS Kab. Pati', 48, 52),
            $def('semangka', 'Semangka Merah', 'PERTANIAN', 'SEMANGKA', 'kg', ['semangka', 'semangka merah', 'semangka kuning'], 'siklus', 55, 65, 15, '±2 bulan (55–65 hari)', '55–65 HST (+ jeda olah bedeng ±15 hari)', 'Balitbu / BPS Kab. Pati'),
            $def('semangka-non-biji', 'Semangka Non-Biji', 'PERTANIAN', 'SEMANGKA', 'kg', ['semangka non biji', 'semangka inul'], 'siklus', 55, 65, 15, '±2 bulan (55–65 hari)', '55–65 HST (+ jeda olah bedeng ±15 hari)', 'Balitbu / BPS Kab. Pati'),
            $def('melon', 'Melon', 'PERTANIAN', 'MELON', 'kg', ['melon', 'melon hijau', 'blewah', 'timun suri'], 'siklus', 55, 65, 15, '±2 bulan (55–65 hari)', '55–65 HST (+ jeda ±15 hari)', 'Balitbu Kementan'),
            $def('jambu-kristal', 'Jambu Biji Kristal', 'PERTANIAN', 'JAMBU', 'kg', ['jambu', 'jambu biji', 'jambu kristal'], 'bulanan', 25, 35, 0, 'Petik tiap ±1 bulan', 'Panen petik berkala tiap bulan sentra Kab. Pati (BPS Jateng)', 'Balitbu Tropika / BPS Pati', 10, 12),
            $def('jambu-biji-merah', 'Jambu Biji Merah', 'PERTANIAN', 'JAMBU', 'kg', ['jambu getas merah', 'jambu biji merah'], 'bulanan', 25, 35, 0, 'Petik tiap ±1 bulan', 'Panen petik berkala tiap bulan sentra Kab. Pati', 'Balitbu Tropika / BPS Pati', 10, 12),
            $def('jambu-air', 'Jambu Air Lumut Kayen', 'PERTANIAN', 'JAMBU', 'kg', ['jambu air', 'jambu lumut kayen', 'jambu hijau pati'], 'siklus', 60, 90, 0, '3x musim/tahun', '45–60 hari dari bunga ke petik (~3 gelombang/thn) varietas unggul Kayen', 'Kementan / Dispertan Pati', 3, 4),
            $def('jambu-air-citra', 'Jambu Air Citra', 'PERTANIAN', 'JAMBU', 'kg', ['jambu citra', 'jambu gunungwungkal'], 'siklus', 60, 90, 0, '3x musim/tahun', '45–60 hari dari bunga ke petik (~3 gelombang/thn) sentra Gunungwungkal', 'Kementan / Dispertan Pati', 3, 4),
            $def('alpukat', 'Alpukat Mentega', 'PERTANIAN', 'ALPUKAT', 'kg', ['alpukat', 'avokad', 'alpukat muria'], 'siklus', 180, 210, 0, '6–7 bulan (1–2x/thn)', '6–7 bulan pembungaan s.d. petik lereng Muria Pati', 'Balitbu Tropika / BPS Pati', 1, 2),
            $def('nanas', 'Nanas Madu', 'PERTANIAN', 'NANAS', 'kg', ['nanas', 'nanas madu'], 'siklus', 360, 450, 0, '12–15 bulan', '12–15 bulan per siklus tanam', 'Balitbu Kementan', 1, 1),
            $def('salak', 'Salak Pondoh', 'PERTANIAN', 'SALAK', 'kg', ['salak', 'salak pondoh', 'salak bali'], 'bulanan', 15, 30, 0, 'Petik tiap 2–4 minggu', 'Panen rutin tiap 2–4 minggu (2 puncak panen/thn)', 'Ditjen Hortikultura Kementan', 12, 24),
            $def('rambutan', 'Rambutan Binjai', 'PERTANIAN', 'RAMBUTAN', 'kg', ['rambutan', 'rambutan binjai'], 'tahunan', 90, 120, 0, '1x musim raya/tahun', 'Panen musiman tahunan (±3–4 bulan pasca bunga)', 'Balitbu Tropika Kementan', 1, 1),
            $def('rambutan-rapiah', 'Rambutan Rapiah', 'PERTANIAN', 'RAMBUTAN', 'kg', ['rambutan rapiah'], 'tahunan', 90, 120, 0, '1x musim raya/tahun', 'Panen musiman tahunan (±3–4 bulan pasca bunga)', 'Balitbu Tropika Kementan', 1, 1),
            $def('kelengkeng', 'Kelengkeng Itoh', 'PERTANIAN', 'KELENGKENG', 'kg', ['kelengkeng', 'lengkeng', 'kelengkeng itoh'], 'tahunan', 120, 180, 0, '4–6 bulan pasca bunga (1x/thn)', '4–6 bulan perkembangan buah dari bunga hingga panen', 'Balitbu Tropika Kementan', 1, 1),
            $def('kelengkeng-kateki', 'Kelengkeng Kateki', 'PERTANIAN', 'KELENGKENG', 'kg', ['kelengkeng kateki'], 'tahunan', 120, 180, 0, '4–6 bulan pasca bunga (1x/thn)', '4–6 bulan perkembangan buah dari bunga hingga panen', 'Balitbu Tropika Kementan', 1, 1),
            $def('manggis', 'Manggis', 'PERTANIAN', 'MANGGIS', 'kg', ['manggis'], 'tahunan', 100, 130, 0, '1x musim/tahun', 'Panen musiman tahunan (±3,5–4 bulan pasca bunga)', 'Balitbu Tropika Kementan', 1, 1),
            $def('duku', 'Duku', 'PERTANIAN', 'DUKU', 'kg', ['duku', 'langsat', 'kokosan'], 'tahunan', 150, 180, 0, '5–6 bulan pasca bunga (1x/thn)', '5–6 bulan perkembangan buah pasca penyerbukan', 'Balitbu Tropika Kementan', 1, 1),
            $def('buah-naga', 'Buah Naga Merah', 'PERTANIAN', 'BUAH_NAGA', 'kg', ['buah naga', 'naga merah', 'dragon fruit'], 'siklus', 35, 45, 0, '4–6x gelombang/tahun', '30–35 hari pasca bunga mekar saat musim berbuah', 'Ditjen Hortikultura Kementan', 4, 6),
            $def('nangka', 'Nangka', 'PERTANIAN', 'NANGKA', 'kg', ['nangka', 'cempedak'], 'siklus', 90, 150, 0, '2–3x musim/tahun', 'Panen bertahap 2–3 kali setahun', 'Ditjen Hortikultura Kementan', 2, 3),
            $def('sukun', 'Sukun', 'PERTANIAN', 'SUKUN', 'kg', ['sukun'], 'siklus', 90, 120, 0, '3–4 bulan dari putik (2–3x/thn)', '3–4 bulan perkembangan putik hingga buah siap panen', 'Balitbu Tropika Kementan', 2, 3),
            $def('belimbing', 'Belimbing Manis', 'PERTANIAN', 'BELIMBING', 'kg', ['belimbing', 'belimbing dewa', 'belimbing demak'], 'siklus', 60, 75, 0, '2–3 bulan pasca bunga (3–4x/thn)', '60–75 hari pasca bunga mekar sepanjang tahun', 'Balitbu Tropika Kementan', 3, 4),
            $def('stroberi', 'Stroberi', 'PERTANIAN', 'STROBERI', 'kg', ['stroberi', 'strawberry'], 'siklus', 30, 45, 0, '1–1,5 bulan pasca bunga (4–6x/thn)', '30–45 hari pasca penyerbukan bunga; panen berkala', 'Balitbu Tropika Kementan', 4, 6),
            $def('anggur', 'Anggur Meja', 'PERTANIAN', 'ANGGUR', 'kg', ['anggur', 'markisa'], 'siklus', 90, 120, 0, '3–4 bulan pasca pruning (2–3x/thn)', '90–120 hari pasca pemangkasan pembuahan', 'Balitbu Tropika Kementan', 2, 3),

            // === BIOFARMAKA, REMPAH & PERKEBUNAN KABUPATEN PATI ===
            $def('jahe-konsumsi', 'Jahe Emprit', 'PERTANIAN', 'JAHE', 'kg', ['jahe', 'jahe emprit', 'jahe putih'], 'siklus', 240, 300, 0, '8–10 bulan', '8–10 bulan untuk rimpang bumbu konsumsi (BPS Kab. Pati)', 'Balittro / BPS Kab. Pati', 1, 1),
            $def('jahe-gajah', 'Jahe Gajah', 'PERTANIAN', 'JAHE', 'kg', ['jahe gajah'], 'siklus', 240, 300, 0, '8–10 bulan', '8–10 bulan untuk rimpang bumbu konsumsi (BPS Kab. Pati)', 'Balittro / BPS Kab. Pati', 1, 1),
            $def('jahe-merah', 'Jahe Merah', 'PERTANIAN', 'JAHE', 'kg', ['jahe merah'], 'siklus', 300, 360, 0, '10–12 bulan', '10–12 bulan tanam untuk mutu rimpang optimal', 'Balittro / BPS Kab. Pati', 1, 1),
            $def('kunyit', 'Kunyit Kuning', 'PERTANIAN', 'KUNYIT', 'kg', ['kunyit', 'kunir', 'kunyit putih'], 'siklus', 210, 270, 0, '7–9 bulan', '7–9 bulan panen rimpang (BPS Kab. Pati)', 'Balittro / BPS Kab. Pati', 1, 1),
            $def('lengkuas-temulawak', 'Lengkuas', 'PERTANIAN', 'LENGKUAS', 'kg', ['lengkuas', 'laos', 'serai'], 'siklus', 240, 360, 0, '8–12 bulan', '8–12 bulan panen rimpang lengkuas (BPS Biofarmaka Kab. Pati ~520 ton/thn)', 'Balittro / BPS Kab. Pati', 1, 1),
            $def('kencur', 'Kencur', 'PERTANIAN', 'LENGKUAS', 'kg', ['kencur'], 'siklus', 240, 360, 0, '8–12 bulan', '8–12 bulan panen rimpang kencur (BPS Biofarmaka Kab. Pati ~220 ton/thn)', 'Balittro / BPS Kab. Pati', 1, 1),
            $def('kapulaga-pati', 'Kapulaga Muria', 'PERTANIAN', 'REMPAH', 'kg', ['kapulaga', 'kapulaga lokal'], 'siklus', 180, 240, 0, '6–8 bulan (2x/thn)', 'Panen rimpang/buah kapulaga lereng Muria (BPS Biofarmaka Kab. Pati)', 'Balittro / BPS Kab. Pati', 2, 2),
            $def('cengkeh-pati', 'Cengkeh Muria', 'PERTANIAN', 'REMPAH', 'kg', ['cengkeh', 'cengkih'], 'tahunan', 270, 365, 0, '1x panen raya/tahun', 'Panen bunga cengkeh musiman perkebunan rakyat lereng Muria Pati', 'Ditjenbun / Dispertan Pati', 1, 1),
            $def('lada-cengkeh', 'Lada Putih', 'PERTANIAN', 'REMPAH', 'kg', ['lada', 'merica'], 'tahunan', 270, 365, 0, '1x panen raya/tahun', 'Panen raya musiman 1x setahun', 'Ditjenbun Kementan', 1, 1),
            $def('pala-kemiri-vanili', 'Pala dan Kemiri', 'PERTANIAN', 'REMPAH', 'kg', ['pala', 'kemiri', 'vanili', 'kayu manis', 'ketumbar', 'jambu mete'], 'tahunan', 180, 365, 0, '1–2x panen/tahun', 'Panen musiman tanaman rempah', 'Ditjenbun Kementan', 1, 2),
            $def('kopi-robusta', 'Kopi Robusta Jollong (Gembong)', 'PERTANIAN', 'KOPI', 'kg', ['kopi', 'kopi robusta', 'kopi jolong', 'kopi jollong', 'kopi muria'], 'tahunan', 300, 330, 0, '10–11 bulan (1x/thn)', 'Panen raya tahunan sentra Jollong Sitiluhur Kec. Gembong Kab. Pati', 'Puslitkoka / Dispertan Pati', 1, 1),
            $def('kopi-arabika', 'Kopi Arabika Muria', 'PERTANIAN', 'KOPI', 'kg', ['kopi arabika', 'kopi excelsa'], 'tahunan', 240, 330, 0, '8–11 bulan (1x/thn)', 'Panen raya tahunan lereng atas Muria (Bageng, Gunungsari, Sidomulyo)', 'Puslitkoka / Dispertan Pati', 1, 1),
            $def('pucuk-teh', 'Teh Hijau', 'PERTANIAN', 'TEH', 'kg', ['teh', 'pucuk teh', 'teh hijau', 'teh hitam', 'teh putih'], 'mingguan', 7, 7, 0, 'Petik tiap minggu', 'Rotasi petik pucuk rutin mingguan (48x/thn)', 'PPTK Gambung / Ditjenbun', 48, 52),
            $def('kakao', 'Biji Kakao', 'PERTANIAN', 'KAKAO', 'kg', ['kakao', 'coklat', 'cokelat', 'biji coklat'], 'siklus', 150, 180, 0, '5–6 bulan (2 puncak/thn)', '5–6 bulan bunga ke buah (panen raya + sela)', 'Puslitkoka / Ditjenbun', 2, 2),
            $def('kelapa-butir', 'Kelapa Dalam', 'PERTANIAN', 'KELAPA', 'kg', ['kelapa', 'kelapa dalam', 'kelapa hibrida', 'degan'], 'bulanan', 25, 35, 0, 'Petik tiap ±1 bulan', 'Panen rutin tiap 25–35 hari per tandan masak', 'Balitpalma / Dispertan Pati', 10, 12),
            $def('kelapa-kopyor-tayu', 'Kelapa Kopyor Tayu', 'PERTANIAN', 'KELAPA', 'kg', ['kelapa kopyor', 'kopyor', 'kopyor tayu', 'kopyor dukuhseti'], 'bulanan', 25, 35, 0, 'Petik tiap ±1 bulan', 'Panen berkala tiap 25–35 hari sentra kopyor Tayu–Dukuhseti Kab. Pati', 'Balitpalma / Pemkab Pati', 10, 12),
            $def('kelapa-sawit', 'Kelapa Sawit (TBS)', 'PERTANIAN', 'SAWIT', 'kg', ['sawit', 'kelapa sawit', 'tbs', 'tbs sawit'], 'bulanan', 10, 14, 0, 'Potong TBS tiap 10–14 hari', 'Rotasi potong TBS tiap 10–14 hari pada kebun produktif', 'PPKS / Ditjenbun', 24, 28),
            $def('gula-tebu', 'Gula Pasir Tebu', 'PERTANIAN', 'GULA', 'kg', ['tebu', 'gula putih', 'gula pasir', 'gula tebu'], 'tahunan', 300, 365, 0, '10–12 bulan (1x/thn)', '10–12 bulan siklus tebang giling sentra Trangkil & Pakis Baru Pati', 'P3GI / Dispertan Pati', 1, 1),
            $def('gula-aren', 'Gula Aren', 'PERTANIAN', 'GULA', 'kg', ['gula aren', 'aren', 'nira aren'], 'harian', 1, 2, 0, 'Sadap harian sepanjang tahun', 'Penyadapan nira aren harian sepanjang tahun', 'Ditjenbun Kementan', 250, 365),
            $def('gula-kelapa', 'Gula Kelapa Tumbu', 'PERTANIAN', 'GULA', 'kg', ['gula kelapa', 'gula merah', 'gula jawa', 'gula tumbu'], 'harian', 1, 2, 0, 'Sadap harian sepanjang tahun', 'Penyadapan nira kelapa & cetak gula tumbu tradisional sepanjang tahun', 'Ditjenbun / Pemkab Pati', 250, 365),
            $def('gula-semut', 'Gula Semut (Kristal Nira)', 'PERTANIAN', 'GULA', 'kg', ['gula semut'], 'harian', 1, 2, 0, 'Produksi rutin dari sadapan harian', 'Olahan kristal nira aren/kelapa dari penyadapan harian', 'Ditjenbun Kementan', 200, 300),
            $def('tembakau', 'Tembakau Rajangan Jaken', 'PERTANIAN', 'TEMBAKAU', 'kg', ['tembakau', 'tembakau rajangan', 'tembakau jaken', 'srumpung', 'nori'], 'tahunan', 75, 110, 0, '1 musim/tahun (2,5–3,5 bln)', 'Tanaman semusim lahan tadah hujan Jaken–Winong–Pucakwangi', 'Balittas / Dispertan Pati', 1, 1),
            $def('karet', 'Lateks Karet', 'PERTANIAN', 'KARET', 'kg', ['karet', 'getah karet', 'lateks', 'lump'], 'harian', 2, 3, 0, 'Sadap selang 1–2 hari', 'Hari sadap efektif pohon produktif sepanjang tahun', 'Puslit Karet / Ditjenbun', 120, 180),
            $def('kayu-olahan', 'Kayu Sengon', 'PERTANIAN', 'KAYU', 'kg', ['sengon', 'jabon', 'kayu'], 'tahunan', 365, 1825, 0, 'Tebang tahunan (3–7 thn)', 'Panen tebang pilih hutan rakyat lereng Kendeng & Muria Pati', 'KLHK / CDK Pati', 1, 1),
            $def('kayu-jati', 'Kayu Jati', 'PERTANIAN', 'KAYU', 'kg', ['jati', 'kayu jati'], 'tahunan', 365, 1825, 0, 'Tebang tahunan (3–7 thn)', 'Panen tebang pilih kayu jati rakyat lereng Kendeng & Muria Pati', 'KLHK / CDK Pati', 1, 1),
            $def('bambu-rebung', 'Bambu', 'PERTANIAN', 'BAMBU', 'kg', ['bambu', 'rebung'], 'siklus', 90, 365, 0, 'Panen berkala tiap tahun', 'Tebang batang dewasa atau petik rebung musiman', 'KLHK', 1, 2),
            $def('bunga-potong', 'Bunga Melati', 'PERTANIAN', 'BUNGA', 'kg', ['melati', 'mawar', 'krisan', 'sedap malam', 'anggrek'], 'mingguan', 7, 7, 0, 'Petik rutin mingguan', 'Panen bunga potong rutin mingguan (48x/thn)', 'Balithi Kementan', 48, 52),

            // === PETERNAKAN ===
            $def('daging-ayam-broiler', 'Daging Ayam Broiler', 'PETERNAKAN', 'AYAM', 'kg', ['ayam broiler', 'ayam ras', 'ayam potong', 'ayam negeri', 'daging ayam'], 'siklus', 35, 42, 14, '35–42 hari', '35–42 hari pelihara (+ jeda sanitasi kandang ±14 hari)', 'Ditjen PKH Kementan', null, null, 'Dengan jeda istirahat kandang 14 hari, siklus total ±49–56 hari (6–7x/tahun).'),
            $def('daging-ayam-kampung', 'Daging Ayam Kampung', 'PETERNAKAN', 'AYAM', 'kg', ['ayam kampung', 'daging ayam kampung', 'ayam kampung asli', 'ayam buras', 'ayam jawa'], 'siklus', 240, 365, 0, '8–12 bulan', '8–12 bulan pemeliharaan kampung/umbaran sampai bobot siap konsumsi', 'Praktik Peternakan Rakyat / Balitnak', 1, 1, 'Ayam kampung tradisional/umbaran umumnya dipanen di umur 8–12 bulan (1 siklus/tahun).'),
            $def('daging-ayam-kub', 'Daging Ayam KUB (Kampung Unggul Balitnak)', 'PETERNAKAN', 'AYAM', 'kg', ['ayam kub', 'ayam kampung unggul'], 'siklus', 70, 90, 14, '2,5–3 bulan (70–90 hari)', '70–90 hari pelihara intensif (+ jeda sanitasi ±14 hari)', 'Balitnak Kementan', 3, 4),
            $def('daging-ayam-joper', 'Daging Ayam Joper (Jawa Super)', 'PETERNAKAN', 'AYAM', 'kg', ['ayam joper', 'ayam kampung super', 'jawa super'], 'siklus', 60, 75, 14, '2–2,5 bulan (60–75 hari)', '60–75 hari pelihara intensif (+ jeda sanitasi ±14 hari)', 'Balitnak Kementan', 4, 5),
            $def('daging-ayam-pejantan', 'Daging Ayam Pejantan', 'PETERNAKAN', 'AYAM', 'kg', ['ayam pejantan'], 'siklus', 55, 70, 14, '2–2,5 bulan (55–70 hari)', '55–70 hari pelihara (+ jeda sanitasi ±14 hari)', 'Ditjen PKH Kementan'),
            $def('daging-ayam-afkir', 'Daging Ayam Petelur Afkir', 'PETERNAKAN', 'AYAM', 'kg', ['ayam afkir', 'ayam petelur afkir'], 'tahunan', 540, 720, 0, '18–24 bulan (afkir)', 'Afkir akhir siklus bertelur (18–24 bulan)', 'Ditjen PKH Kementan', 1, 1),
            $def('daging-bebek-hibrida', 'Daging Bebek Hibrida Pedaging', 'PETERNAKAN', 'BEBEK', 'kg', ['bebek hibrida', 'bebek pedaging'], 'siklus', 40, 55, 10, '1,5–2 bulan (40–55 hari)', '40–55 hari pelihara intensif (+ jeda sanitasi ±10 hari)', 'Ditjen PKH / Balitnak Kementan', 6, 7),
            $def('daging-bebek-peking', 'Daging Bebek Peking', 'PETERNAKAN', 'BEBEK', 'kg', ['bebek peking', 'itik peking'], 'siklus', 45, 60, 10, '1,5–2 bulan (45–60 hari)', '45–60 hari pelihara intensif (+ jeda sanitasi ±10 hari)', 'Ditjen PKH / Balitnak Kementan', 5, 7),
            $def('daging-bebek-mojosari', 'Daging Itik Mojosari', 'PETERNAKAN', 'BEBEK', 'kg', ['bebek', 'bebek lokal', 'bebek mojosari', 'daging bebek', 'itik'], 'siklus', 75, 120, 14, '2,5–4 bulan (75–120 hari)', '75–120 hari pemeliharaan itik lokal Pati', 'Balitnak / Dispertan Pati', 2, 4),
            $def('daging-bebek-tegal', 'Daging Itik Tegal', 'PETERNAKAN', 'BEBEK', 'kg', ['itik tegal', 'bebek tegal'], 'siklus', 90, 120, 14, '3–4 bulan (90–120 hari)', '90–120 hari pemeliharaan itik tegal Pati', 'Balitnak / Dispertan Pati', 2, 3),
            $def('daging-bebek-alabio', 'Daging Bebek Alabio', 'PETERNAKAN', 'BEBEK', 'kg', ['bebek alabio', 'itik alabio'], 'siklus', 90, 120, 14, '3–4 bulan (90–120 hari)', '90–120 hari pemeliharaan', 'Balitnak Kementan', 2, 3),
            $def('daging-entok', 'Daging Entok (Itik Manila)', 'PETERNAKAN', 'ENTOK', 'kg', ['entok', 'mentok', 'itik manila'], 'siklus', 90, 150, 0, '3–5 bulan (90–150 hari)', '90–150 hari hingga bobot konsumsi', 'Ditjen PKH Kementan', 2, 4),
            $def('daging-burung-puyuh', 'Daging Burung Puyuh', 'PETERNAKAN', 'PUYUH', 'kg', ['puyuh', 'burung puyuh', 'daging puyuh'], 'siklus', 35, 40, 10, '35–40 hari', '35–40 hari dari DOQ hingga siap potong (+ jeda ±10 hari)', 'Ditjen PKH Kementan', 7, 8),
            $def('telur-ayam-ras', 'Telur Ayam Ras', 'PETERNAKAN', 'TELUR', 'kg', ['telur', 'telur ayam', 'telur ayam horen', 'telur ras'], 'harian', 1, 1, 0, 'Panen harian', 'Pengambilan harian sepanjang masa bertelur (12–18 bulan)', 'Ditjen PKH Kementan', 300, 365),
            $def('telur-ayam-omega', 'Telur Ayam Omega-3', 'PETERNAKAN', 'TELUR', 'kg', ['telur omega'], 'harian', 1, 1, 0, 'Panen harian', 'Pengambilan harian sepanjang masa bertelur dengan pakan kaya omega-3', 'Ditjen PKH Kementan', 300, 365),
            $def('telur-ayam-kampung', 'Telur Ayam Kampung', 'PETERNAKAN', 'TELUR', 'kg', ['telur ayam lokal', 'telur ayam kampung', 'telur buras', 'telur ayam arab'], 'berkala', 2, 7, 0, 'Periodik sepanjang tahun', 'Pengambilan bertahap sepanjang tahun (30–50 btr/thn umbaran; 160–180 intensif)', 'Balitnak Kementan', 50, 150),
            $def('telur-bebek', 'Telur Bebek', 'PETERNAKAN', 'TELUR', 'kg', ['telur bebek', 'telur itik'], 'harian', 1, 1, 0, 'Panen harian', 'Produksi harian itik petelur saat masa bertelur', 'Balitnak Kementan', 220, 300),
            $def('telur-puyuh', 'Telur Burung Puyuh', 'PETERNAKAN', 'TELUR', 'kg', ['telur puyuh'], 'harian', 1, 1, 0, 'Panen harian', 'Produksi harian puyuh petelur', 'Balitnak Kementan', 220, 300),
            $def('telur-asin', 'Telur Asin', 'PETERNAKAN', 'TELUR', 'kg', ['telur asin'], 'mingguan', 7, 7, 0, 'Mingguan (7 hari)', 'Proses pengasinan dan panen batch mingguan (4 minggu/bulan × 12 bulan = 48x/thn)', 'Ditjen PKH Kementan', 48, 52),
            $def('daging-sapi-bali', 'Daging Sapi Bali', 'PETERNAKAN', 'SAPI', 'kg', ['sapi', 'daging sapi', 'sapi bali'], 'siklus', 365, 540, 0, '12–18 bulan', 'Pembesaran sapi Bali rakyat hingga bobot siap potong (jarak beranak 12–14 bln)', 'Ditjen PKH / Balitnak Kementan', 1, 1),
            $def('daging-sapi-po', 'Daging Sapi PO (Peranakan Ongole)', 'PETERNAKAN', 'SAPI', 'kg', ['sapi po', 'peranakan ongole', 'sapi putih', 'sapi ongole'], 'siklus', 365, 730, 0, '12–24 bulan', 'Pembesaran sapi PO rakyat hingga bobot siap potong', 'Ditjen PKH Kementan', 1, 1),
            $def('daging-sapi-madura', 'Daging Sapi Madura', 'PETERNAKAN', 'SAPI', 'kg', ['sapi madura'], 'siklus', 365, 540, 0, '12–18 bulan', 'Pembesaran sapi Madura hingga bobot siap potong', 'Ditjen PKH Kementan', 1, 1),
            $def('daging-sapi-limousin', 'Daging Sapi Limousin', 'PETERNAKAN', 'SAPI', 'kg', ['sapi limousin', 'sapi penggemukan'], 'siklus', 120, 180, 14, '4–6 bulan', '4–6 bulan (120–180 hari) fase penggemukan intensif (+ jeda sanitasi ±14 hari)', 'Ditjen PKH Kementan', 2, 2),
            $def('daging-sapi-simmental', 'Daging Sapi Simmental', 'PETERNAKAN', 'SAPI', 'kg', ['sapi simmental'], 'siklus', 120, 180, 14, '4–6 bulan', '4–6 bulan (120–180 hari) fase penggemukan intensif (+ jeda sanitasi ±14 hari)', 'Ditjen PKH Kementan', 2, 2),
            $def('daging-sapi-afkir', 'Daging Sapi Perah Afkir', 'PETERNAKAN', 'SAPI', 'kg', ['sapi afkir', 'sapi perah afkir'], 'tahunan', 365, 365, 0, 'Akhir masa laktasi (afkir)', 'Sapi perah afkir yang dijual sebagai pedaging akhir masa produksi', 'Ditjen PKH Kementan', 1, 1),
            $def('daging-kerbau', 'Daging Kerbau', 'PETERNAKAN', 'KERBAU', 'kg', ['kerbau', 'kerbau potong'], 'siklus', 365, 540, 0, '12–18 bulan', '12–18 bulan pembesaran ternak kerbau rakyat', 'Balitnak / Ditjen PKH', 1, 1),
            $def('daging-kambing-kacang', 'Daging Kambing Kacang', 'PETERNAKAN', 'KAMBING', 'kg', ['kambing', 'daging kambing', 'kambing kacang', 'kambing kampung'], 'siklus', 180, 300, 0, '6–10 bulan', '6–10 bulan pembesaran kambing lokal dari lepas sapih', 'Ditjen PKH Kementan', 1, 2),
            $def('daging-kambing-etawa', 'Daging Kambing Jawarandu', 'PETERNAKAN', 'KAMBING', 'kg', ['kambing jawarandu'], 'siklus', 240, 365, 0, '8–12 bulan', '8–12 bulan pembesaran kambing Jawarandu unggulan Kab. Pati', 'Ditjen PKH / Dispertan Pati', 1, 2),
            $def('daging-kambing-pe', 'Daging Kambing Peranakan Etawa', 'PETERNAKAN', 'KAMBING', 'kg', ['kambing etawa', 'kambing pe'], 'siklus', 240, 365, 0, '8–12 bulan', '8–12 bulan pembesaran kambing Peranakan Etawa (PE) Kab. Pati', 'Ditjen PKH / Dispertan Pati', 1, 2),
            $def('daging-kambing-boer', 'Daging Kambing Boer (Penggemukan)', 'PETERNAKAN', 'KAMBING', 'kg', ['kambing boer', 'kambing penggemukan'], 'siklus', 90, 120, 10, '3–4 bulan (90–120 hari)', '3–4 bulan penggemukan intensif sebelum jual (+ jeda ±10 hari)', 'Ditjen PKH Kementan', 2, 3),
            $def('daging-domba-garut', 'Daging Domba Garut', 'PETERNAKAN', 'DOMBA', 'kg', ['domba', 'daging domba', 'domba garut', 'biri-biri'], 'siklus', 90, 150, 10, '3–5 bulan (90–150 hari)', '3–5 bulan pembesaran / penggemukan Domba Garut siap potong', 'Ditjen PKH Kementan', 2, 3),
            $def('daging-domba-ekor-gemuk', 'Daging Domba Ekor Gemuk (DEG)', 'PETERNAKAN', 'DOMBA', 'kg', ['domba ekor gemuk', 'domba deg'], 'siklus', 90, 150, 10, '3–5 bulan (90–150 hari)', '3–5 bulan pembesaran / penggemukan Domba Ekor Gemuk', 'Ditjen PKH Kementan', 2, 3),
            $def('susu-sapi', 'Susu Sapi Perah', 'PETERNAKAN', 'SUSU', 'kg', ['susu sapi', 'susu perah', 'susu'], 'harian', 1, 1, 0, 'Pemerahan harian', 'Pemerahan harian sepanjang masa laktasi (±200–305 hari/tahun)', 'Ditjen PKH Kementan', 200, 305),
            $def('susu-kambing-etawa', 'Susu Kambing Etawa', 'PETERNAKAN', 'SUSU', 'kg', ['susu kambing', 'susu etawa'], 'harian', 1, 1, 0, 'Pemerahan harian (4–6 bln laktasi)', 'Pemerahan harian sepanjang masa laktasi induk PE (4–6 bulan per kelahiran)', 'Balitnak Kementan', 150, 240),
            $def('susu-kerbau', 'Susu Kerbau (Dadih)', 'PETERNAKAN', 'SUSU', 'kg', ['susu kerbau', 'dadih'], 'harian', 1, 1, 0, 'Pemerahan harian', 'Pemerahan harian kerbau perah / bahan dadih', 'Balitnak Kementan', 150, 220),
            $def('madu-ternak', 'Madu Lebah Muria', 'PETERNAKAN', 'MADU', 'kg', ['madu', 'madu lebah', 'madu hutan', 'madu muria'], 'siklus', 30, 45, 0, 'Panen tiap 1–1,5 bulan', 'Panen per 30–45 hari kawasan lereng Muria Kab. Pati', 'Ditjenbun / Perhutani Pati', 6, 8),
            $def('madu-klanceng', 'Madu Klanceng (Gunungwungkal)', 'PETERNAKAN', 'MADU', 'kg', ['madu trigona', 'klanceng', 'madu gunungwungkal'], 'siklus', 60, 90, 0, 'Panen tiap 2–3 bulan', 'Panen berkala tiap 2–3 bulan sentra Sampok Gunungwungkal Kab. Pati', 'Ditjenbun / Dispertan Pati', 4, 5),
            $def('daging-kelinci', 'Daging Kelinci Pedaging', 'PETERNAKAN', 'KELINCI', 'kg', ['kelinci', 'kelinci pedaging'], 'siklus', 60, 90, 0, '2–3 bulan (lepas sapih)', '2–3 bulan pembesaran lepas sapih (potong umur 4–5 bulan)', 'Balitnak Kementan', 3, 4),
            $def('sarang-walet', 'Sarang Burung Walet', 'PETERNAKAN', 'WALET', 'kg', ['walet', 'burung walet'], 'siklus', 90, 120, 0, '3–4 bulan (3–4x/thn)', 'Panen sarang teratur tiap 3–4 bulan', 'Ditjen PKH Kementan', 3, 4),

            // === PERIKANAN DAN KELAUTAN MURNI KAB. PATI (KOLAM, TAMBAK, TPI BAJOMULYO & GARAM) ===
            $def('ikan-lele', 'Ikan Lele', 'PERIKANAN', 'IKAN', 'kg', ['lele', 'lele sangkuriang', 'lele dumbo', 'ikan air tawar'], 'siklus', 75, 90, 7, '2,5–3 bulan (75–90 hari)', '2,5–3 bulan pembesaran kolam air tawar (+ jeda kolam ±7 hari)', 'KKP / DKP Kab. Pati', 3, 4),
            $def('ikan-nila', 'Ikan Nila Air Tawar', 'PERIKANAN', 'IKAN', 'kg', ['nila', 'ikan nila', 'nila kolam'], 'siklus', 120, 180, 10, '4–6 bulan (120–180 hari)', '4–6 bulan pembesaran air tawar hingga 300–500 g/ekor', 'KKP', 2, 3),
            $def('ikan-nila-salin', 'Ikan Nila Salin (Tayu–Margoyoso)', 'PERIKANAN', 'IKAN', 'kg', ['nila salin', 'ikan nila salin', 'nila tambak', 'nila tunggulsari'], 'siklus', 120, 150, 15, '4–5 bulan (120–150 hari)', '4–5 bulan pembesaran tambak payau Kampung Perikanan Budidaya Tayu–Margoyoso Pati', 'KKP / DKP Kab. Pati', 2, 3),
            $def('ikan-mujair', 'Ikan Mujair', 'PERIKANAN', 'IKAN', 'kg', ['mujair', 'ikan mujair'], 'siklus', 90, 120, 10, '3–4 bulan (90–120 hari)', '3–4 bulan pembesaran kolam/tambak konsumsi', 'KKP', 2, 3),
            $def('ikan-mas', 'Ikan Mas', 'PERIKANAN', 'IKAN', 'kg', ['ikan mas', 'karper'], 'siklus', 75, 120, 10, '2,5–4 bulan (75–120 hari)', '2,5–4 bulan pembesaran kolam/KJA konsumsi', 'KKP', 2, 3),
            $def('ikan-bawal', 'Ikan Bawal Air Tawar', 'PERIKANAN', 'IKAN', 'kg', ['bawal', 'ikan bawal'], 'siklus', 90, 150, 10, '3–5 bulan (90–150 hari)', '3–5 bulan pembesaran kolam konsumsi', 'KKP', 2, 3),
            $def('ikan-patin', 'Ikan Patin', 'PERIKANAN', 'IKAN', 'kg', ['patin', 'ikan patin'], 'siklus', 180, 210, 14, '6–7 bulan (180–210 hari)', '6–7 bulan pembesaran s.d. 600–700 g/ekor', 'KKP / IPB', 1, 2),
            $def('ikan-gurame', 'Ikan Gurame', 'PERIKANAN', 'IKAN', 'kg', ['gurame', 'ikan gurame'], 'siklus', 300, 365, 0, '10–12 bulan (1x/thn)', '10–12 bulan dari benih kecil (3–4 bln bila bibit besar)', 'KKP', 1, 1),
            $def('ikan-gabus', 'Ikan Gabus', 'PERIKANAN', 'IKAN', 'kg', ['gabus', 'ikan gabus', 'kutuk'], 'siklus', 120, 180, 10, '4–6 bulan (120–180 hari)', '4–6 bulan pembesaran atau tangkap rawa musiman', 'KKP', 2, 2),
            $def('ikan-sidat', 'Ikan Sidat', 'PERIKANAN', 'IKAN', 'kg', ['sidat', 'ikan sidat'], 'siklus', 180, 365, 0, '6–12 bulan', '6–12 bulan pembesaran dari ukuran elver hingga konsumsi', 'KKP', 1, 2),
            $def('ikan-bandeng', 'Ikan Bandeng', 'PERIKANAN', 'IKAN', 'kg', ['bandeng', 'ikan bandeng', 'bandeng juwana'], 'siklus', 90, 120, 15, '3–4 bulan (90–120 hari)', '3–4 bulan pemeliharaan tambak air payau Juwana–Batangan–Trangkil–Tayu', 'KKP / DKP Kab. Pati', 2, 3),
            $def('ikan-kakap-putih', 'Ikan Kakap Putih', 'PERIKANAN', 'IKAN', 'kg', ['kakap putih', 'barramundi'], 'siklus', 120, 180, 14, '4–6 bulan (120–180 hari)', '4–6 bulan budidaya tambak / keramba jaring apung air payau-laut', 'KKP', 2, 2),
            $def('ikan-kerapu', 'Ikan Kerapu Cantang', 'PERIKANAN', 'IKAN', 'kg', ['kerapu', 'ikan kerapu', 'kerapu cantang'], 'siklus', 180, 300, 14, '6–10 bulan', '6–10 bulan pembesaran KJA laut hingga ukuran konsumsi hidup', 'KKP', 1, 2),
            $def('ikan-tongkol', 'Ikan Tongkol', 'PERIKANAN', 'IKAN', 'kg', ['tongkol', 'ikan tongkol', 'ikan laut'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan kapal nelayan PPP Bajomulyo Juwana saat musim ikan', 'KKP / PPP Bajomulyo Pati', 120, 250),
            $def('ikan-tuna-cakalang', 'Ikan Tuna', 'PERIKANAN', 'IKAN', 'kg', ['tuna', 'cakalang', 'ikan tuna'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan kapal/perahu nelayan rutin saat musim tangkap', 'KKP', 100, 220),
            $def('ikan-layang', 'Ikan Layang', 'PERIKANAN', 'IKAN', 'kg', ['ikan layang', 'layang'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan utama kapal purse seine PPP Bajomulyo Juwana Kab. Pati', 'KKP / PPP Bajomulyo Pati', 150, 250),
            $def('ikan-kembung', 'Ikan Banyar', 'PERIKANAN', 'IKAN', 'kg', ['banyar', 'ikan banyar', 'kembung', 'ikan kembung', 'lemuru'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan pelagis kecil armada Juwana harian atau mingguan', 'KKP / PPP Bajomulyo Pati', 120, 250),
            $def('ikan-manyung', 'Ikan Manyung', 'PERIKANAN', 'IKAN', 'kg', ['manyung', 'ikan manyung', 'jambal'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan perairan utara & bahan ikan asap Juwana Kab. Pati', 'KKP / PPP Bajomulyo Pati', 120, 220),
            $def('ikan-kuniran-kurisi', 'Ikan Kuniran', 'PERIKANAN', 'IKAN', 'kg', ['kuniran', 'ikan kuniran'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan demersal jaring cantrang PPP Bajomulyo Juwana Kab. Pati', 'KKP / PPP Bajomulyo Pati', 120, 220),
            $def('ikan-kurisi', 'Ikan Kurisi', 'PERIKANAN', 'IKAN', 'kg', ['kurisi', 'ikan kurisi'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan demersal PPP Bajomulyo Juwana Kab. Pati', 'KKP / PPP Bajomulyo Pati', 120, 220),
            $def('ikan-teri', 'Ikan Teri', 'PERIKANAN', 'IKAN', 'kg', ['teri', 'ikan teri'], 'harian', 1, 7, 0, 'Hasil tangkap bagan/jaring harian', 'Penangkapan bagan atau jaring pesisir harian/mingguan', 'KKP', 120, 240),
            $def('ikan-kakap-merah-tenggiri', 'Ikan Kakap Merah', 'PERIKANAN', 'IKAN', 'kg', ['kakap', 'kakap merah', 'bawal laut'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan ikan karang TPI Bajomulyo Juwana', 'KKP / PPP Bajomulyo Pati', 100, 200),
            $def('ikan-tenggiri', 'Ikan Tenggiri', 'PERIKANAN', 'IKAN', 'kg', ['tenggiri', 'ikan tenggiri'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Tangkapan pelagis besar TPI Bajomulyo Juwana', 'KKP / PPP Bajomulyo Pati', 100, 200),
            $def('udang-vaname', 'Udang Vaname', 'PERIKANAN', 'UDANG', 'kg', ['udang', 'udang vaname'], 'siklus', 90, 120, 20, '3–4 bulan (DOC 90–120)', '90–120 hari budidaya tambak pesisir Pati (+ pengeringan tambak ±20 hari)', 'KKP / DKP Kab. Pati', 2, 3),
            $def('udang-windu', 'Udang Windu Tambak', 'PERIKANAN', 'UDANG', 'kg', ['udang windu', 'udang galah'], 'siklus', 120, 150, 20, '4–5 bulan (120–150 hari)', '4–5 bulan budidaya tambak air payau pesisir Pati (+ pengeringan ±20 hari)', 'KKP / DKP Kab. Pati', 2, 2),
            $def('kepiting-rajungan', 'Rajungan', 'PERIKANAN', 'KEPITING', 'kg', ['rajungan'], 'siklus', 60, 90, 0, '2–3 bulan (60–90 hari)', 'Tangkapan nelayan pesisir & pembesaran tambak Kab. Pati', 'KKP / DKP Kab. Pati', 3, 4),
            $def('kepiting-bakau', 'Kepiting Bakau', 'PERIKANAN', 'KEPITING', 'kg', ['kepiting', 'kepiting bakau'], 'siklus', 60, 90, 0, '2–3 bulan (60–90 hari)', 'Pembesaran kepiting bakau tambak pesisir Kab. Pati', 'KKP / DKP Kab. Pati', 3, 4),
            $def('cumi-sotong', 'Cumi-cumi', 'PERIKANAN', 'CUMI', 'kg', ['cumi', 'cumi-cumi', 'sotong'], 'harian', 1, 7, 0, 'Hasil melaut harian/mingguan', 'Perikanan tangkap PPP Bajomulyo Juwana sesuai musim tangkap', 'KKP / PPP Bajomulyo Pati', 100, 200),
            $def('kerang-hijau', 'Kerang Hijau', 'PERIKANAN', 'KERANG', 'kg', ['kerang', 'kerang hijau', 'kerang darah'], 'siklus', 120, 180, 0, '4–6 bulan (120–180 hari)', '4–6 bulan budidaya bagan/tancap ukuran 6–8 cm', 'KKP', 2, 2),
            $def('rumput-laut', 'Rumput Laut', 'PERIKANAN', 'RUMPUT_LAUT', 'kg', ['rumput laut', 'eucheuma', 'gracilaria'], 'siklus', 45, 55, 5, '1,5–2 bulan (45 hari)', '±45 hari masa tanam laut untuk karagenan optimal', 'KKP', 6, 7),
            $def('garam-rakyat', 'Garam Krosok Tambak', 'PERIKANAN', 'GARAM', 'kg', ['garam', 'garam krosok', 'garam tambak'], 'siklus', 10, 15, 0, 'Panen berkala 10–15 hari (kemarau)', 'Pemanenan berkala tiap 10–15 hari saat kemarau sentra Batangan–Juwana–Wedarijaksa–Trangkil', 'KKP / DKP Kab. Pati', 10, 15),
            $def('garam-konsumsi-halus', 'Garam Konsumsi Beryodium', 'PERIKANAN', 'GARAM', 'kg', ['garam konsumsi', 'garam beryodium', 'garam halus'], 'mingguan', 7, 7, 0, 'Mingguan (7 hari)', 'Pengolahan garam halus konsumsi beryodium rutin mingguan (48x/thn)', 'KKP / Disdagperin Pati', 48, 52),

            // === EKRAF PANGAN MURNI KABUPATEN PATI (SATUAN PCS, SIKLUS PAKEM BULANAN, 1 ITEM = 1 PRODUK) ===
            $def('bandeng-presto-juwana', 'Bandeng Presto Juwana', 'EKRAF_PANGAN', 'OLAHAN_IKAN', 'pcs', ['bandeng presto', 'bandeng duri lunak', 'bandeng juwana presto'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Pengolahan bandeng duri lunak sentra Dukutalit Juwana Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('otak-otak-bandeng', 'Otak-Otak Bandeng Juwana', 'EKRAF_PANGAN', 'OLAHAN_IKAN', 'pcs', ['otak-otak bandeng', 'bandeng cabut duri', 'pepes bandeng'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Olahan ikan bandeng cabut duri berbumbu khas pesisir Juwana (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('ikan-asap-pati', 'Ikan Asap Manyung Juwana', 'EKRAF_PANGAN', 'OLAHAN_IKAN', 'pcs', ['ikan asap', 'iwak pe', 'manyung asap', 'asap manyung'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra pengasapan ikan manyung pesisir Juwana Kab. Pati (rekap kemasan pcs/bulan)', 'Disdagperin / DKP Pati', 12, 12),
            $def('ikan-pindang-juwana', 'Ikan Pindang Juwana', 'EKRAF_PANGAN', 'OLAHAN_IKAN', 'pcs', ['ikan pindang', 'pindang ikan', 'pindang juwana'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra pemindangan ikan pesisir Juwana–Pati (rekap pcs/bulan)', 'Disdagperin / DKP Pati', 12, 12),
            $def('terasi-udang-juwana', 'Terasi Udang Juwana', 'EKRAF_PANGAN', 'TERASI_PETIS', 'pcs', ['terasi', 'terasi udang', 'terasi juwana'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Fermentasi & penjemuran rebon sentra pesisir Juwana–Batangan (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('petis-ikan-juwana', 'Petis Ikan Juwana', 'EKRAF_PANGAN', 'TERASI_PETIS', 'pcs', ['petis ikan', 'petis udang', 'petis juwana'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Olahan sari rebusan pindang & udang khas pesisir Juwana (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('tepung-tapioka-margoyoso', 'Tepung Tapioka Margoyoso', 'EKRAF_PANGAN', 'TAPIOKA_OLAHAN', 'pcs', ['tapioka', 'tepung tapioka', 'aci', 'tapioka margoyoso'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra IKM pengolahan tepung tapioka Margoyoso / Waturoyo–Trangkil Pati (rekap kemasan pcs/bulan)', 'Disdagperin / BPS Kab. Pati', 12, 12),
            $def('getuk-runting', 'Getuk Runting', 'EKRAF_PANGAN', 'TAPIOKA_OLAHAN', 'pcs', ['getuk', 'getuk runting'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Jajanan olahan singkong khas Dukuh Runting Tambaharjo Pati (rekap porsi/pcs per bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('keripik-singkong-karak', 'Kerupuk Panggang Pati', 'EKRAF_PANGAN', 'TAPIOKA_OLAHAN', 'pcs', ['kerupuk panggang', 'kerupuk ampo', 'kerupuk karak'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'IKM kerupuk panggang (tunu) & kerupuk karak khas Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('keripik-singkong-pati', 'Keripik Singkong Pati', 'EKRAF_PANGAN', 'TAPIOKA_OLAHAN', 'pcs', ['keripik singkong'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Olahan camilan keripik singkong IKM Kabupaten Pati (rekap kemasan pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('kacang-atom-pati', 'Kacang Atom Pati', 'EKRAF_PANGAN', 'KACANG_OLAHAN', 'pcs', ['kacang atom', 'kacang sangrai', 'kacang pati', 'kacang oven'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Industri pangan olahan kacang atom khas Kabupaten Pati (rekap kemasan pcs/bulan)', 'Disdagperin / Pemkab Pati', 12, 12),
            $def('kacang-bawang-pati', 'Kacang Garing Pati', 'EKRAF_PANGAN', 'KACANG_OLAHAN', 'pcs', ['kacang bawang', 'kacang garing', 'kacang goreng pati'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'IKM kacang garing & kacang bawang oleh-oleh khas Pati (rekap kemasan pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('tempe-tahu-kedelai', 'Tempe Kedelai', 'EKRAF_PANGAN', 'KACANG_OLAHAN', 'pcs', ['tempe', 'tahu', 'kedelai olahan'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Fermentasi kedelai skala IKM (rekap pcs/bulan)', 'Katalog Ekraf Desa', 12, 12),
            $def('nasi-gandul-kemasan', 'Nasi Gandul Kemasan', 'EKRAF_PANGAN', 'KULINER_TAPE', 'pcs', ['nasi gandul', 'bumbu nasi gandul', 'nasi gandul gajahmati'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Kuliner ikonik khas Desa Gajahmati Kabupaten Pati kemasan siap saji/bumbu (rekap pcs/bulan)', 'Pemkab / Disdagperin Pati', 12, 12),
            $def('petis-runting', 'Petis Kambing Runting', 'EKRAF_PANGAN', 'KULINER_TAPE', 'pcs', ['petis runting', 'petis kambing'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Kuliner berkuah santan-tepung beras & daging kambing khas Dukuh Runting Tambaharjo Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('tape-ketan-singkong', 'Tape Singkong Pati', 'EKRAF_PANGAN', 'KULINER_TAPE', 'pcs', ['tape', 'tape singkong'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Olahan tape singkong IKM rumah tangga Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('emping-melinjo-pati', 'Emping Melinjo Pati', 'EKRAF_PANGAN', 'KULINER_TAPE', 'pcs', ['emping', 'emping melinjo'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Olahan emping melinjo IKM rumah tangga Pati (rekap kemasan pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('emping-rengginang', 'Rengginang Ketan', 'EKRAF_PANGAN', 'KULINER_TAPE', 'pcs', ['rengginang'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Olahan rengginang ketan jemur (rekap kemasan pcs/bulan)', 'Katalog Ekraf Desa', 12, 12),
            $def('minuman-kopyor-tayu', 'Sirup Kelapa Kopyor Tayu', 'EKRAF_PANGAN', 'OLAHAN_KOPYOR', 'pcs', ['olahan kopyor', 'minuman kopyor', 'sirup kopyor', 'es kopyor'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Produk minuman & sirup kelapa kopyor sentra Tayu–Dukuhseti Kab. Pati (rekap botol/pcs per bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('jamu-herbal-pati', 'Jamu Empon Muria', 'EKRAF_PANGAN', 'OLAHAN_KOPYOR', 'pcs', ['jamu', 'empon muria', 'wedang rempah'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Olahan biofarmaka jahe–kunyit–lengkuas lereng Muria Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),

            // === EKRAF NON-PANGAN MURNI KABUPATEN PATI (SATUAN PCS, SIKLUS PAKEM BULANAN, 1 ITEM = 1 PRODUK) ===
            $def('batik-tulis-bakaran', 'Batik Tulis Bakaran Juwana', 'EKRAF_NON_PANGAN', 'BATIK', 'pcs', ['batik', 'batik bakaran', 'batik tulis', 'bakaran juwana'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Batik tulis motif klasik/retak Sentra Bakaran Kulon & Wetan Juwana (rekap lembar/pcs per bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('batik-cap-pati', 'Batik Cap Bakaran', 'EKRAF_NON_PANGAN', 'BATIK', 'pcs', ['batik cap', 'batik pesisir'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Batik cap & kontemporer khas Bakaran–Pati (rekap lembar/pcs per bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('kuningan-juwana-dekor', 'Kerajinan Kuningan Juwana', 'EKRAF_NON_PANGAN', 'KUNINGAN', 'pcs', ['kuningan', 'kuningan juwana', 'kriya logam', 'tembaga'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra pengecoran & ukir kerajinan kuningan Kecamatan Juwana Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('kuningan-komponen', 'Trofi dan Cor Kuningan Juwana', 'EKRAF_NON_PANGAN', 'KUNINGAN', 'pcs', ['cor kuningan', 'trofi kuningan', 'handel kuningan'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Komponen kuningan, aksesori interior, & trofi cor Juwana (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('kapuk-randu-karaban', 'Kapuk Randu Bersihan (Karaban)', 'EKRAF_NON_PANGAN', 'KAPUK', 'pcs', ['kapuk', 'kapuk randu', 'kapuk karaban'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra IKM pengolahan kapuk randu Desa Karaban Kec. Gabus Pati (rekap bal/pcs per bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('kasur-bantal-kapuk', 'Kasur Kapuk Karaban', 'EKRAF_NON_PANGAN', 'KAPUK', 'pcs', ['kasur kapuk', 'bantal kapuk', 'guling kapuk'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Produk kasur, bantal, & guling isi kapuk Karaban Gabus Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('tas-anyaman-plastik-juwana', 'Tas Anyaman Plastik (Karangrejo Juwana)', 'EKRAF_NON_PANGAN', 'ANYAMAN', 'pcs', ['tas anyaman plastik', 'tas karangrejo', 'tas jali juwana', 'anyaman plastik'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra kerajinan ekspor tas anyaman plastik Desa Karangrejo Kec. Juwana & Jakenan Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('anyaman-bambu-pati', 'Anyaman Bambu Pati', 'EKRAF_NON_PANGAN', 'ANYAMAN', 'pcs', ['anyaman', 'anyaman bambu', 'besek', 'bakul bambu'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Kerajinan anyaman bambu & besek pedesaan Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('anyaman-pandan-rotan', 'Anyaman Pandan', 'EKRAF_NON_PANGAN', 'ANYAMAN', 'pcs', ['anyaman pandan', 'rotan', 'tikar pandan'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Kerajinan tas & tikar pandan (rekap pcs/bulan)', 'Katalog Ekraf Desa', 12, 12),
            $def('mebel-jati-mahoni', 'Mebel Kayu Jati', 'EKRAF_NON_PANGAN', 'MEBEL', 'pcs', ['mebel', 'mebel jati', 'furniture kayu', 'lemari kayu'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Industri mebel & pertukangan kayu (rekap pcs/bulan)', 'Disdagperin', 12, 12),
            $def('kriya-ukir-kayu', 'Kriya Ukir Kayu', 'EKRAF_NON_PANGAN', 'MEBEL', 'pcs', ['ukir kayu', 'kriya kayu', 'kerajinan kayu'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Kerajinan bubut & ukir kayu rumah tangga (rekap pcs/bulan)', 'Katalog Ekraf Desa', 12, 12),
            $def('konveksi-seragam', 'Konveksi Busana Muslim Prawoto', 'EKRAF_NON_PANGAN', 'KONVEKSI', 'pcs', ['konveksi', 'konveksi prawoto', 'gamis margorejo', 'busana muslim'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra IKM konveksi busana muslim Desa Prawoto Sukolilo & Jambean Kidul Margorejo (rekap potong/pcs per bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('bordir-busana', 'Konveksi Seragam Pati', 'EKRAF_NON_PANGAN', 'KONVEKSI', 'pcs', ['jahit seragam', 'konveksi gabus', 'konveksi tayu', 'pakaian jadi'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'IKM konveksi seragam sekolah & pakaian harian Mojolawaran Gabus–Tayu Pati (rekap pcs/bulan)', 'Disdagperin Kab. Pati', 12, 12),
            $def('bata-merah-genteng', 'Bata Merah (Ketanen Trangkil)', 'EKRAF_NON_PANGAN', 'BATA_GERABAH', 'pcs', ['bata merah', 'bata ketanen', 'bata trangkil'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'Sentra IKM bata merah Desa Ketanen Kec. Trangkil Kab. Pati (rekap pcs/bulan)', 'Disdagperin / Pemkab Pati', 12, 12),
            $def('gerabah-keramik', 'Gerabah Karangwono Tambakromo', 'EKRAF_NON_PANGAN', 'BATA_GERABAH', 'pcs', ['gerabah', 'genteng', 'gerabah karangwono', 'genteng tanah liat'], 'bulanan', 30, 30, 0, 'Per bulan (12x/thn)', 'IKM kerajinan gerabah & genteng Jurug Karangwono Tambakromo Pati (rekap pcs/bulan)', 'Disdagperin / Pemkab Pati', 12, 12),
        ];
    }

    /**
     * Sinkronisasi Master Komoditas, menyatukan kode master lama/dobel ke master spesifik baru,
     * mengisi `referensi_komoditas`, serta membersihkan item tanpa petani / tanpa pertanyaan survei aktif.
     */
    public static function syncMastersAndReferensi(bool $syncMastersAndOrphans = true): void
    {
        $masterIdByKode = [];

        if ($syncMastersAndOrphans && Schema::hasTable('kategori_komoditas') && Schema::hasTable('master_komoditas')) {
            $perkebunanOld = KategoriKomoditas::where('kode', 'PERKEBUNAN')->first();
            $pertanianCat = KategoriKomoditas::where('kode', 'PERTANIAN')->first();
            if ($perkebunanOld && $pertanianCat) {
                MasterKomoditas::where('id_kategori', $perkebunanOld->id)->update(['id_kategori' => $pertanianCat->id]);
                $perkebunanOld->delete();
            }

            foreach (self::masterDefinitions() as $kat) {
                $kategori = KategoriKomoditas::updateOrCreate(
                    ['kode' => $kat['kode']],
                    ['nama' => $kat['nama'], 'is_active' => true]
                );

                foreach ($kat['masters'] as $m) {
                    $master = MasterKomoditas::updateOrCreate(
                        ['kode' => $m['kode']],
                        ['id_kategori' => $kategori->id, 'nama' => $m['nama'], 'is_active' => true]
                    );
                    $masterIdByKode[$m['kode']] = $master->id;
                }
            }

            // Gabungkan master lama/tumpang tindih ke kode master baru yang bersih
            $mergeMap = [
                'JAGUNG' => 'SEREALIA',
                'KEDELAI' => 'KACANG',
                'TAMBAK' => 'IKAN',
                'HASIL_LAUT' => 'IKAN',
                'UDANG_KEPITING' => 'UDANG',
                'KEPITING_CUMI' => 'KEPITING',
                'SAYURAN_DAUN' => 'BAYAM',
                'SAYURAN_BUAH' => 'TOMAT',
                'SAYURAN' => 'TOMAT',
                'BEBEK_UNGGAS' => 'BEBEK',
                'BEBEK_PUYUH' => 'BEBEK',
                'BUAH' => 'PISANG',
                'UMBI' => 'SINGKONG',
                'PERKEBUNAN_LAIN' => 'REMPAH',
                'SAPI_KERBAU' => 'SAPI',
                'KAMBING_DOMBA' => 'KAMBING',
                'SUSU_MADU' => 'MADU',
                'OLAHAN_PANGAN' => 'TAPIOKA_OLAHAN',
                'KERAJINAN' => 'ANYAMAN',
            ];
            foreach ($mergeMap as $oldKode => $targetKode) {
                if (! isset($masterIdByKode[$targetKode])) {
                    continue;
                }
                foreach (MasterKomoditas::where('kode', $oldKode)->get() as $oldMaster) {
                    if ((int) $oldMaster->id !== (int) $masterIdByKode[$targetKode]) {
                        ItemKomoditas::where('id_master_komoditas', $oldMaster->id)
                            ->update(['id_master_komoditas' => $masterIdByKode[$targetKode]]);
                        if (Schema::hasTable('referensi_komoditas')) {
                            ReferensiKomoditas::where('master_komoditas_id', $oldMaster->id)
                                ->update(['master_komoditas_id' => $masterIdByKode[$targetKode]]);
                        }
                        $oldMaster->delete();
                    }
                }
            }

            // Deduplikasi nama master yang sama persis
            $officialIds = array_flip($masterIdByKode);
            foreach (MasterKomoditas::orderBy('id')->get()->groupBy(fn ($m) => mb_strtolower(trim($m->nama))) as $group) {
                if ($group->count() <= 1) {
                    continue;
                }
                $keeper = $group->first(fn ($m) => isset($officialIds[$m->id])) ?? $group->first();
                foreach ($group as $dup) {
                    if ((int) $dup->id === (int) $keeper->id) {
                        continue;
                    }
                    ItemKomoditas::where('id_master_komoditas', $dup->id)
                        ->update(['id_master_komoditas' => $keeper->id]);
                    if (Schema::hasTable('referensi_komoditas')) {
                        ReferensiKomoditas::where('master_komoditas_id', $dup->id)
                            ->update(['master_komoditas_id' => $keeper->id]);
                    }
                    $dup->delete();
                }
            }
        }

        if (Schema::hasTable('referensi_komoditas')) {
            $validSlugs = array_column(self::catalogDefinitions(), 'slug');
            ReferensiKomoditas::whereNotIn('slug', $validSlugs)
                ->doesntHave('items')
                ->delete();

            $hasMasterCols = Schema::hasColumn('referensi_komoditas', 'master_komoditas_id');
            foreach (self::catalogDefinitions() as $def) {
                $payload = $def;
                if ($hasMasterCols) {
                    $payload['master_komoditas_id'] = $masterIdByKode[$def['master_kode']] ?? null;
                } else {
                    unset($payload['master_kode']);
                }

                ReferensiKomoditas::updateOrCreate(
                    ['slug' => $def['slug']],
                    $payload
                );
            }
            self::clearCache();
        }

        if ($syncMastersAndOrphans && Schema::hasTable('item_komoditas')) {
            ItemKomoditas::doesntHave('potensiProduksi')
                ->doesntHave('pertanyaanKomoditas')
                ->delete();

            if (Schema::hasTable('referensi_komoditas')) {
                ReferensiKomoditas::where('is_active', false)
                    ->doesntHave('items')
                    ->delete();
            }

            ItemKomoditas::with(['masterKomoditas.kategori', 'referensiKomoditas'])->get()->each(function (ItemKomoditas $item): void {
                $item->syncInfoPanen();
                $item->saveQuietly();
            });
        }

        if ($syncMastersAndOrphans && ! empty($masterIdByKode) && Schema::hasTable('master_komoditas')) {
            MasterKomoditas::whereNotIn('kode', array_keys($masterIdByKode))
                ->doesntHave('items')
                ->doesntHave('referensiKomoditas')
                ->delete();
        }
    }

    /**
     * Memuat seluruh referensi komoditas dari DB (`referensi_komoditas`) atau fallback definisi bawaan bila tabel belum siap.
     *
     * @return array<int, ReferensiKomoditas>
     */
    public static function allCatalogModels(): array
    {
        if (self::$dbCatalogCache !== null) {
            return self::$dbCatalogCache;
        }

        try {
            if (self::$tableExistsCache === null) {
                self::$tableExistsCache = Schema::hasTable('referensi_komoditas');
            }
            if (self::$tableExistsCache) {
                $rows = ReferensiKomoditas::where('is_active', true)->orderBy('id')->get();
                if ($rows->isNotEmpty()) {
                    return self::$dbCatalogCache = $rows->all();
                }
            }
        } catch (\Throwable) {
            // Fallback bila DB belum siap saat boot awal
        }

        $fallback = [];
        foreach (self::catalogDefinitions() as $def) {
            $fallback[] = new ReferensiKomoditas($def);
        }

        return self::$dbCatalogCache = $fallback;
    }

    /**
     * Peta seluruh kata kunci (nama + alias) -> array acuan terstruktur (untuk Sesi 2 Produsen lama & helper JS).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function petaUntukJs(): array
    {
        $out = [];
        foreach (self::allCatalogModels() as $ref) {
            $acuan = $ref->toAcuanArray();
            $keys = array_merge([mb_strtolower(trim($ref->nama))], $ref->alias_kata_kunci ?? []);
            foreach ($keys as $k) {
                $clean = mb_strtolower(trim((string) $k));
                if ($clean !== '' && ! isset($out[$clean])) {
                    $out[$clean] = $acuan;
                }
            }
        }

        return $out;
    }

    public static function petaUntukProdusen(): array
    {
        return self::petaUntukJs();
    }

    /**
     * Daftar slug referensi di luar komoditas khas/utama Kabupaten Pati (tetap disimpan sebagai
     * katalog acuan backend, tetapi disembunyikan dari daftar aktif & dropdown Kabupaten Pati).
     *
     * @return array<int, string>
     */
    public static function nonPatiSlugs(): array
    {
        return [
            'beras-merah-hitam', 'sorgum', 'wijen',
            'kedelai-edamame', 'buncis', 'kacang-kapri', 'kacang-merah', 'kacang-koro', 'kecipir',
            'ubi-jalar-ungu', 'ubi-jalar-kuning', 'ubi-cilembu', 'kentang-granola', 'kentang-atlantik',
            'talas-bogor', 'talas-beneng', 'talas-jepang', 'wortel',
            'paprika', 'bawang-putih', 'bawang-bombay', 'bawang-daun', 'kucai', 'tomat-ceri',
            'pakcoy', 'sawi-hijau', 'sawi-putih', 'kubis', 'brokoli-kembang-kol', 'selada', 'seledri',
            'labu-kuning', 'labu-siam', 'pare-oyong', 'jamur-merang',
            'jeruk-siam', 'melon', 'nanas', 'salak', 'manggis', 'duku', 'buah-naga', 'nangka', 'sukun', 'belimbing', 'stroberi', 'anggur',
            'lada-cengkeh', 'pala-kemiri-vanili', 'pucuk-teh', 'kakao', 'kelapa-sawit',
            'gula-aren', 'gula-semut', 'karet', 'bambu-rebung', 'bunga-potong',
            'daging-sapi-bali', 'daging-sapi-madura', 'daging-sapi-afkir',
            'daging-bebek-alabio', 'telur-ayam-omega', 'daging-kerbau', 'daging-kambing-boer',
            'daging-domba-garut', 'daging-domba-ekor-gemuk', 'susu-sapi', 'susu-kambing-etawa', 'susu-kerbau',
            'daging-kelinci', 'sarang-walet',
            'ikan-mujair', 'ikan-mas', 'ikan-bawal', 'ikan-gabus', 'ikan-sidat',
            'ikan-kakap-putih', 'ikan-kerapu', 'ikan-tuna-cakalang', 'ikan-teri',
            'kerang-hijau', 'rumput-laut',
            'tempe-tahu-kedelai', 'emping-rengginang', 'anyaman-pandan-rotan',
            'mebel-jati-mahoni', 'kriya-ukir-kayu',
        ];
    }

    /**
     * Daftar ringkas komoditas aktif Kabupaten Pati dari tabel `referensi_komoditas` (tanpa duplikasi alias per objek) untuk UI survei.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function referensiUntukDropdown(): array
    {
        $patiMasterCodes = [];
        foreach (self::masterDefinitions() as $kat) {
            foreach ($kat['masters'] as $m) {
                $patiMasterCodes[$m['kode']] = true;
            }
        }
        $nonPati = array_flip(self::nonPatiSlugs());

        $list = [];
        foreach (self::allCatalogModels() as $ref) {
            if (! isset($patiMasterCodes[$ref->master_kode]) || isset($nonPati[$ref->slug])) {
                continue;
            }

            $acuan = $ref->toAcuanArray();
            $aliases = array_values(array_unique(array_map(
                fn ($a) => mb_strtolower(trim((string) $a)),
                array_merge([$ref->nama], $ref->alias_kata_kunci ?? [])
            )));

            $list[] = [
                'referensi_id' => $ref->id,
                'master_komoditas_id' => $ref->master_komoditas_id,
                'master_kode' => $ref->master_kode,
                'slug' => $ref->slug,
                'nama' => $ref->nama,
                'kategori_kode' => $ref->kategori_kode,
                'kelompok_nama' => $ref->kelompok_nama,
                'satuan_standar' => $ref->satuan_standar ?: 'kg',
                'is_ekraf' => str_contains(strtoupper((string) $ref->kategori_kode), 'EKRAF'),
                'lama_panen_teks' => $ref->lama_panen_teks,
                'prediksi_panen_per_tahun' => (int) ($ref->prediksi_panen_per_tahun ?: 1),
                'rentang_panen_teks' => $ref->rentang_panen_teks,
                'aliases' => $aliases,
                'alias_teks' => implode(' ', $aliases),
                'acuan' => $acuan,
            ];
        }

        return $list;
    }

    /**
     * Mencari model ReferensiKomoditas terbaik berdasarkan nama item dan kelompok master.
     */
    public static function matchReferensiModel(?string $itemName, ?string $masterName = null): ?ReferensiKomoditas
    {
        $models = self::allCatalogModels();
        $candidates = array_values(array_filter([
            $itemName ? mb_strtolower(trim($itemName)) : '',
            $masterName ? mb_strtolower(trim($masterName)) : '',
        ]));

        if (empty($candidates)) {
            return null;
        }

        $index = [];
        foreach ($models as $ref) {
            $keys = array_merge([mb_strtolower(trim($ref->nama))], $ref->alias_kata_kunci ?? []);
            foreach ($keys as $key) {
                $cleanKey = mb_strtolower(trim((string) $key));
                if ($cleanKey !== '' && ! isset($index[$cleanKey])) {
                    $index[$cleanKey] = $ref;
                }
            }
        }

        foreach ($candidates as $cand) {
            if (isset($index[$cand])) {
                return $index[$cand];
            }
        }

        $keysByLength = array_keys($index);
        usort($keysByLength, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($candidates as $cand) {
            foreach ($keysByLength as $key) {
                if (preg_match('/\b' . preg_quote($key, '/') . '\b/i', $cand) === 1) {
                    return $index[$key];
                }
            }
        }

        return null;
    }

    /**
     * Mencari acuan siklus tumbuh / panen berdasarkan item DB, nama item, master komoditas, atau kategori.
     *
     * @return array<string, mixed>|null
     */
    public static function resolveAcuan(
        ?string $itemName,
        ?string $masterName = null,
        ?string $kategoriName = null,
        bool $isEkraf = false,
        ?ItemKomoditas $itemModel = null
    ): ?array {
        if ($itemModel && ($itemModel->lama_panen_min_hari || $itemModel->lama_panen_teks)) {
            $freq = max(1, (int) ($itemModel->prediksi_panen_per_tahun ?: 1));
            $pola = in_array($itemModel->tipe_siklus, ['harian', 'mingguan', 'bulanan'], true)
                ? $itemModel->tipe_siklus
                : self::polaDariFrekuensi($freq);
            $stepMonths = self::stepMonthsDariItem($itemModel, $freq);
            $matchedRef = $itemModel->referensiKomoditas;

            $predRange = ReferensiKomoditas::hitungPrediksiPanen(
                $itemModel->lama_panen_min_hari,
                $itemModel->lama_panen_max_hari,
                (int) ($itemModel->jeda_siklus_hari ?? 0),
                $itemModel->tipe_siklus ?: 'siklus',
                $matchedRef?->frekuensi_min_tahun ?? $freq,
                $matchedRef?->frekuensi_max_tahun ?? $freq
            );

            return [
                'referensi_id' => $itemModel->referensi_komoditas_id,
                'master_komoditas_id' => $matchedRef?->master_komoditas_id,
                'master_kode' => $matchedRef?->master_kode,
                'item' => $itemModel->nama,
                'frekuensi' => $freq,
                'frekuensi_min' => $predRange['min'],
                'frekuensi_max' => $predRange['max'],
                'rentang' => $matchedRef?->rentang_panen_teks ?: $predRange['rentang'],
                'lama_panen_min_hari' => $itemModel->lama_panen_min_hari,
                'lama_panen_max_hari' => $itemModel->lama_panen_max_hari,
                'jeda_siklus_hari' => (int) ($itemModel->jeda_siklus_hari ?? 0),
                'lama_panen_teks' => $itemModel->lama_panen_teks ?: self::formatHariTeks($itemModel->lama_panen_min_hari, $itemModel->lama_panen_max_hari),
                'durasi' => $matchedRef?->durasi_keterangan ?: ($itemModel->lama_panen_teks ?: self::formatHariTeks($itemModel->lama_panen_min_hari, $itemModel->lama_panen_max_hari)),
                'sumber' => $itemModel->sumber_referensi ?: ($matchedRef?->sumber_referensi ?: 'Master Komoditas Desa'),
                'tipe_siklus' => $itemModel->tipe_siklus ?: 'siklus',
                'pola_panen' => $pola,
                'step_months' => $stepMonths,
                'is_routine' => in_array($pola, ['harian', 'mingguan', 'bulanan'], true) || $freq >= 10,
            ];
        }

        $ref = self::matchReferensiModel($itemName, $masterName);
        if ($ref && (! $isEkraf || in_array($ref->kategori_kode, ['EKRAF_PANGAN', 'EKRAF_NON_PANGAN'], true))) {
            return $ref->toAcuanArray();
        }

        if ($isEkraf || ($kategoriName && str_contains(mb_strtolower($kategoriName), 'kreatif'))) {
            return [
                'referensi_id' => null,
                'item' => $itemName ?: 'Produk Ekraf',
                'frekuensi' => 12,
                'frekuensi_min' => 12,
                'frekuensi_max' => 12,
                'rentang' => '12',
                'lama_panen_min_hari' => 30,
                'lama_panen_max_hari' => 30,
                'jeda_siklus_hari' => 0,
                'lama_panen_teks' => 'Per bulan (12x/thn)',
                'durasi' => 'Rekap kapasitas produksi per bulan (pcs/bulan, 12x/tahun)',
                'sumber' => 'Katalog Ekraf',
                'tipe_siklus' => 'bulanan',
                'pola_panen' => 'bulanan',
                'step_months' => 1,
                'is_routine' => true,
            ];
        }

        return null;
    }

    public static function formatHariTeks(?int $minHari, ?int $maxHari): ?string
    {
        if (! $minHari || $minHari <= 0) {
            return null;
        }
        $max = $maxHari && $maxHari > $minHari ? $maxHari : $minHari;

        if ($minHari >= 180) {
            $minBln = max(1, (int) round($minHari / 30));
            $maxBln = max($minBln, (int) round($max / 30));

            return $minBln === $maxBln ? "{$minBln} bulan" : "{$minBln}–{$maxBln} bulan";
        }

        return $minHari === $max ? "{$minHari} hari" : "{$minHari}–{$max} hari";
    }

    public static function stepMonthsDariItem(ItemKomoditas $item, int $freq): int
    {
        if ($freq <= 1) {
            return 12;
        }
        if ($freq >= 10) {
            return 1;
        }
        if ($item->lama_panen_min_hari && $item->lama_panen_min_hari > 0) {
            $midHari = ($item->lama_panen_min_hari + ($item->lama_panen_max_hari ?: $item->lama_panen_min_hari)) / 2;
            $siklusHari = $midHari + max(0, (int) ($item->jeda_siklus_hari ?? 0));

            return max(1, min(11, (int) round($siklusHari / 30)));
        }

        return self::stepMonthsDariFrekuensi($freq);
    }

    public static function polaDariFrekuensi(int $frekuensi): string
    {
        if ($frekuensi >= 180) {
            return 'harian';
        }
        if ($frekuensi >= 40) {
            return 'mingguan';
        }
        if ($frekuensi >= 10) {
            return 'bulanan';
        }
        if ($frekuensi >= 3) {
            return 'triwulan';
        }
        if ($frekuensi === 2) {
            return 'semester';
        }

        return 'musiman';
    }

    public static function stepMonthsDariFrekuensi(int $frekuensi): int
    {
        if ($frekuensi >= 10) {
            return 1;
        }
        if ($frekuensi >= 5) {
            return 2;
        }
        if ($frekuensi === 4) {
            return 3;
        }
        if ($frekuensi === 3) {
            return 4;
        }
        if ($frekuensi === 2) {
            return 5;
        }

        return 12;
    }
}
