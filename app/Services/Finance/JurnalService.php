<?php

namespace App\Services\Finance;

use App\Exceptions\Finance\AkunTidakDitemukanException;
use App\Exceptions\Finance\JurnalSudahDibalikException;
use App\Exceptions\Finance\JurnalTidakBalanceException;
use App\Exceptions\Finance\PeriodeTutupException;
use App\Models\Akuntansi\JurnalDetail;
use App\Models\Akuntansi\JurnalHeader;
use App\Models\Akuntansi\MasterDetailTransaksi;
use App\Models\Master\KasBank;
use App\Scopes\EntitasScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * JurnalService Ã¢â‚¬â€ Satu-satunya pintu resmi untuk menulis ke jurnal_header,
 * jurnal_detail, dan buku_besar_periode.
 *
 * ATURAN: Tidak ada kode lain yang boleh INSERT langsung ke tabel-tabel
 * tersebut. Semua harus lewat service ini.
 *
 * Tiga cara jurnal bisa dibuat:
 *   1. posting()        Ã¢â‚¬â€ dari template (JTW, BTU, TPI, dll)
 *   2. postingManual()  Ã¢â‚¬â€ baris bebas (KSM, KSK, MTK, penyesuaian)
 *   3. balik()          Ã¢â‚¬â€ membuat jurnal pembalik dari jurnal yang sudah POSTED
 *
 * Satu method tambahan untuk maintenance:
 *   4. bangunBukuBesar() Ã¢â‚¬â€ rebuild ringkasan saldo dari jurnal (idempoten)
 *
 * ATURAN TRANSAKSI (revisi 2026-10-11):
 *   Stored procedure TIDAK lagi membuka/menutup transaksi sendiri. Setiap
 *   method penulis di service ini membungkus pekerjaannya dengan DB::transaction():
 *     - Pemanggil SUDAH punya transaksi  -> service ikut transaksi itu
 *       (SAVEPOINT). Data pemanggil + jurnal = satu kesatuan.
 *     - Pemanggil BELUM punya transaksi -> service membuat transaksi sendiri,
 *       sehingga jurnal tetap atomik (header, detail, buku besar, nomor).
 *   Jika pemanggil juga menulis data lain (kas, stok, pelunasan), bungkus
 *   semuanya dalam satu DB::transaction agar ikut batal bersama jurnal.
 */
class JurnalService
{
    // =========================================================================
    // METHOD 1: posting() Ã¢â‚¬â€ Jurnal dari Template
    // =========================================================================

    /**
     * Posting jurnal otomatis berdasarkan template master_detail_transaksi.
     *
     * Alur kerja:
     *   1. Ambil template baris dari master_detail_transaksi
     *   2. Resolve setiap akun dinamis (KAS_BANK, PERSEDIAAN_UNIT, dll)
     *   3. Hitung nilai tiap baris dari $payload
     *   4. Validasi: total Debit harus = total Kredit
     *   5. Validasi: periode akuntansi harus masih OPEN
     *   6. Generate nomor jurnal
     *   7. CALL sp_post_jurnal (MySQL: INSERT + UPDATE dalam 1 transaksi)
     *   8. Return JurnalHeader yang baru dibuat
     *
     * @param  string  $kodeTransaksi  Kode dari master_transaksi (mis: 'JTW')
     * @param  array   $payload        Nilai variabel yang dibutuhkan template + info akun dinamis
     * @param  string  $sourceType     Nama class model sumber (mis: Penjualan::class)
     * @param  int     $sourceId       ID record sumber
     * @param  string  $keterangan     Deskripsi manusiawi
     *
     * @throws AkunTidakDitemukanException   jika akun dinamis gagal di-resolve
     * @throws JurnalTidakBalanceException   jika Debit Ã¢â€°Â  Kredit setelah resolve
     * @throws PeriodeTutupException         jika periode sudah ditutup
     */
    public function posting(
        string $kodeTransaksi,
        array  $payload,
        string $sourceType,
        int    $sourceId,
        string $keterangan = '',
        ?int   $entitasId = null,
    ): JurnalHeader {
        // --- LANGKAH 1: Ambil template dari database ---
        // MasterDetailTransaksi tidak pakai BelongsToEntitas karena tabel
        // ini global (tidak per-koperasi) Ã¢â‚¬â€ semua desa pakai template sama.
        $entitasAktif = $this->getEntitasAktif($entitasId);
        if ($entitasAktif === null) {
            throw new \RuntimeException('Entitas aktif belum dipilih. Pilih entitas sebelum memposting jurnal.');
        }

        \App\Services\TenantAkuntansiService::switchToTenant($entitasAktif);

        // --- LANGKAH 1: Ambil aturan dari setting_jurnal di database tenant ---
        $rules = DB::connection('akuntansi')->table('setting_jurnal')
            ->where('jenis_trx', $kodeTransaksi)
            ->orderBy('urut')
            ->get();

        // Pengaman untuk database tenant lama: jika jenis_trx baru ditambahkan di config
        // (misal RJP), otomatis seed aturan yang belum ada tanpa menimpa aturan custom.
        if ($rules->isEmpty() && array_key_exists($kodeTransaksi, config('akuntansi.setting_jurnal_default', []))) {
            \App\Services\TenantAkuntansiService::seedTenantSettingJurnal();
            $rules = DB::connection('akuntansi')->table('setting_jurnal')
                ->where('jenis_trx', $kodeTransaksi)
                ->orderBy('urut')
                ->get();
        }

        if ($rules->isEmpty()) {
            throw new \InvalidArgumentException(
                "Jenis transaksi [{$kodeTransaksi}] tidak ditemukan di setting_jurnal."
            );
        }

        // --- LANGKAH 2 & 3: Resolve akun & nominal dari payload ---
        $baris = $this->resolveBarisDariSettingJurnal($rules, $payload, $entitasAktif);

        if (empty($baris)) {
            throw new \InvalidArgumentException(
                "Nominal transaksi [{$kodeTransaksi}] bernilai 0 sehingga tidak ada baris jurnal yang terbentuk."
            );
        }

        // --- LANGKAH 4: Validasi balance Debit = Kredit ---
        $totalDebit  = array_sum(array_column($baris, 'debet'));
        $totalKredit = array_sum(array_column($baris, 'kredit'));

        if (abs($totalDebit - $totalKredit) > 0.001) {
            throw new JurnalTidakBalanceException($totalDebit, $totalKredit);
        }

        // --- LANGKAH 5: Validasi periode belum ditutup di periode_tutup tenant ---
        $tanggal = \Carbon\Carbon::parse($payload['tanggal_jurnal'] ?? now())->toDateString();
        [$tahun, $bulan] = $this->parsePeriode($tanggal);
        $this->pastikanPeriodeTerbuka($tahun, $bulan, $entitasAktif);

        // --- LANGKAH 6 & 7: Tulis ke jurnal tenant + CALL sp_posting_jurnal_v2 ---
        return $this->tulisJurnal($tahun, $bulan, [
            'nomor_nota'     => $payload['nomor_nota'] ?? null,
            'tanggal_jurnal' => $tanggal,
            'periode_tahun'  => $tahun,
            'periode_bulan'  => $bulan,
            'kode_transaksi' => $kodeTransaksi,
            'jenis_jurnal'   => 'OTOMATIS',
            'source_type'    => $sourceType,
            'source_id'      => $sourceId,
            'keterangan'     => $keterangan,
        ], $baris, $sourceType, $sourceId, 'OTOMATIS', $entitasAktif);
    }

    // =========================================================================
    // METHOD 2: postingManual() Ã¢â‚¬â€ Jurnal Bebas (tanpa template)
    // =========================================================================

    /**
     * Posting jurnal manual Ã¢â‚¬â€ pengguna tentukan sendiri setiap baris.
     * Dipakai untuk: KSM (kas masuk lain), KSK (kas keluar lain),
     * MTK (mutasi antar kas), dan jurnal penyesuaian.
     *
     * @param  array  $header  Data header jurnal
     *                         Wajib: tanggal_jurnal, jenis_jurnal, keterangan
     *                         Opsional: kode_transaksi, nomor_nota
     * @param  array  $baris   Array baris jurnal
     *                         Setiap baris: ['kode_anak', 'posisi' (D/K), 'nilai', 'id_pihak']
     *
     * @throws JurnalTidakBalanceException
     * @throws PeriodeTutupException
     */
    public function postingManual(array $header, array $baris, ?int $entitasId = null): JurnalHeader
    {
        // Ubah format ['posisi' => 'D', 'nilai' => 100000] menjadi
        // format internal ['debet' => 100000, 'kredit' => 0]
        $barisInternal = array_map(function (array $b, int $idx): array {
            return [
                'urutan'    => $idx + 1,
                'kode_anak' => $b['kode_anak'],
                'debet'     => $b['posisi'] === 'D' ? (float) $b['nilai'] : 0.0,
                'kredit'    => $b['posisi'] === 'K' ? (float) $b['nilai'] : 0.0,
                'id_pihak'  => $b['id_pihak'] ?? null,
                'keterangan'=> $b['keterangan'] ?? null,
            ];
        }, $baris, array_keys($baris));

        // Validasi balance
        $totalDebit  = array_sum(array_column($barisInternal, 'debet'));
        $totalKredit = array_sum(array_column($barisInternal, 'kredit'));

        if (abs($totalDebit - $totalKredit) > 0.001) {
            throw new JurnalTidakBalanceException($totalDebit, $totalKredit);
        }

        // Validasi periode
        $tanggal = \Carbon\Carbon::parse($header['tanggal_jurnal'] ?? now())->toDateString();
        [$tahun, $bulan] = $this->parsePeriode($tanggal);
        $this->pastikanPeriodeTerbuka($tahun, $bulan, $entitasId);

        return $this->tulisJurnal($tahun, $bulan, [
            'nomor_nota'     => $header['nomor_nota'] ?? null,
            'tanggal_jurnal' => $tanggal,
            'periode_tahun'  => $tahun,
            'periode_bulan'  => $bulan,
            'kode_transaksi' => $header['kode_transaksi'] ?? null,
            'jenis_jurnal'   => $header['jenis_jurnal'],  // MANUAL / PENYESUAIAN
            'source_type'    => $header['source_type'] ?? null,
            'source_id'      => $header['source_id'] ?? null,
            'keterangan'     => $header['keterangan'],
        ], $barisInternal, $header['source_type'] ?? null, isset($header['source_id']) ? (int) $header['source_id'] : null, $header['jenis_jurnal'], $entitasId);
    }

    // =========================================================================
    // METHOD 3: balik() Ã¢â‚¬â€ Jurnal Pembalik
    // =========================================================================

    /**
     * Membuat jurnal pembalik dari jurnal yang sudah POSTED.
     * Setiap baris debet menjadi kredit dan sebaliknya.
     * Jurnal asli ditandai REVERSED.
     *
     * @param  int|null  $entitasId  Entitas pemanggil. Default: entitas aktif di session.
     *
     * @throws JurnalSudahDibalikException  jika jurnal sudah pernah dibalik
     * @throws \InvalidArgumentException    jika jurnal bukan berstatus POSTED
     * @throws ModelNotFoundException       jika jurnal tidak ada / milik entitas lain
     */
    public function balik(int $idJurnal, string $alasan, ?int $entitasId = null): JurnalHeader
    {
        $entitasAktif = $this->getEntitasAktif($entitasId);
        if ($entitasAktif === null) {
            throw new \RuntimeException('Entitas aktif belum dipilih.');
        }

        \App\Services\TenantAkuntansiService::switchToTenant($entitasAktif);

        $row = DB::connection('akuntansi')->table('jurnal')
            ->where('id_jurnal', $idJurnal)
            ->first();

        if (! $row) {
            throw (new ModelNotFoundException())->setModel(JurnalHeader::class, [$idJurnal]);
        }

        DB::connection('akuntansi')->transaction(function () use ($row) {
            DB::connection('akuntansi')->statement('CALL sp_batal_v2(?)', [$row->nota]);
        }, 3);

        $hasil = new JurnalHeader();
        $hasil->id_jurnal = $idJurnal;
        $hasil->id_entitas = $entitasAktif;
        $hasil->no_jurnal = $row->nota;
        $hasil->status = 'REVERSED';

        return $hasil;
    }

    // =========================================================================
    // METHOD 4: bangunBukuBesar() Ã¢â‚¬â€ Rebuild ringkasan saldo (idempoten)
    // =========================================================================

    /**
     * Membangun ulang tabel buku_besar_periode untuk satu bulan tertentu.
     * Aman dipanggil berkali-kali Ã¢â‚¬â€ hasil selalu konsisten dengan data jurnal.
     *
     * Kapan dipakai:
     *   - Saat tutup bulan (TutupBulanService memanggil ini)
     *   - Saat ada jurnal backdate yang masuk belakangan
     *   - Saat data buku besar dicurigai tidak konsisten
     */
    public function bangunBukuBesar(int $tahun, int $bulan): void
    {
        // DELETE + INSERT harus atomik: jika proses terhenti di tengah,
        // buku besar bulan ini tidak boleh tertinggal dalam keadaan kosong.
        DB::transaction(fn () => $this->bangunBukuBesarInternal($tahun, $bulan), 3);
    }

    private function bangunBukuBesarInternal(int $tahun, int $bulan, ?int $entitasId = null): void
    {
        $idEntitas = $this->getEntitasAktif($entitasId);

        // Hapus ringkasan periode ini Ã¢â‚¬â€ akan dibangun ulang dari nol
        DB::table('buku_besar_periode')
            ->where('id_entitas', $idEntitas)
            ->where('periode_tahun', $tahun)
            ->where('periode_bulan', $bulan)
            ->delete();

        // Ambil saldo_akhir dari periode terakhir sebelum periode ini (< $bulan di tahun yang sama)
        $subLatestPrior = DB::table('buku_besar_periode as b2')
            ->select('b2.kode_anak', DB::raw('MAX(b2.periode_bulan) as max_bulan'))
            ->where('b2.id_entitas', $idEntitas)
            ->where('b2.periode_tahun', $tahun)
            ->where('b2.periode_bulan', '<', $bulan)
            ->groupBy('b2.kode_anak');

        $saldoAwalBulanLalu = DB::table('buku_besar_periode as bbp')
            ->joinSub($subLatestPrior, 'prior', function ($join) {
                $join->on('bbp.kode_anak', '=', 'prior.kode_anak')
                     ->on('bbp.periode_bulan', '=', 'prior.max_bulan');
            })
            ->where('bbp.id_entitas', $idEntitas)
            ->where('bbp.periode_tahun', $tahun)
            ->get()
            ->keyBy('kode_anak');

        // Jika bulan 1 atau belum ada saldo di tahun ini, cari dari akhir tahun sebelumnya
        if ($saldoAwalBulanLalu->isEmpty()) {
            $priorTahun = $tahun - 1;
            $subPriorYear = DB::table('buku_besar_periode as b2')
                ->select('b2.kode_anak', DB::raw('MAX(b2.periode_bulan) as max_bulan'))
                ->where('b2.id_entitas', $idEntitas)
                ->where('b2.periode_tahun', $priorTahun)
                ->groupBy('b2.kode_anak');

            $saldoAwalBulanLalu = DB::table('buku_besar_periode as bbp')
                ->joinSub($subPriorYear, 'prior', function ($join) {
                    $join->on('bbp.kode_anak', '=', 'prior.kode_anak')
                         ->on('bbp.periode_bulan', '=', 'prior.max_bulan');
                })
                ->where('bbp.id_entitas', $idEntitas)
                ->where('bbp.periode_tahun', $priorTahun)
                ->get()
                ->keyBy('kode_anak');
        }

        // Hitung mutasi bulan ini dari jurnal yang POSTED dan REVERSED
        // (Jurnal yang dibalik harus tetap dihitung karena jurnal pembaliknya juga dicatat sebagai POSTED)
        $mutasi = DB::table('jurnal_detail as jd')
            ->join('jurnal_header as jh', 'jh.id_jurnal', '=', 'jd.id_jurnal')
            ->where('jh.id_entitas', $idEntitas)
            ->where('jh.periode_tahun', $tahun)
            ->where('jh.periode_bulan', $bulan)
            ->whereIn('jh.status', ['POSTED', 'REVERSED'])
            ->selectRaw('jd.kode_anak, SUM(jd.debet) as mutasi_debet, SUM(jd.kredit) as mutasi_kredit')
            ->groupBy('jd.kode_anak')
            ->get();

        // Kumpulkan semua akun (dari saldo_awal DAN dari mutasi)
        $semuaAkun = collect($saldoAwalBulanLalu->keys())
            ->merge($mutasi->pluck('kode_anak'))
            ->unique();

        // Bangun ulang baris buku_besar_periode
        $rows = $semuaAkun->map(function ($kodeAnak) use ($saldoAwalBulanLalu, $mutasi, $idEntitas, $tahun, $bulan) {
            $saldoAwal = $saldoAwalBulanLalu->get($kodeAnak);
            $m         = $mutasi->firstWhere('kode_anak', $kodeAnak);

            $saldoAwalD = $saldoAwal ? (float) $saldoAwal->saldo_akhir_debet  : 0.0;
            $saldoAwalK = $saldoAwal ? (float) $saldoAwal->saldo_akhir_kredit : 0.0;

            $mutasiD    = $m ? (float) $m->mutasi_debet  : 0.0;
            $mutasiK    = $m ? (float) $m->mutasi_kredit : 0.0;

            return [
                'id_entitas'       => $idEntitas,
                'periode_tahun'     => $tahun,
                'periode_bulan'     => $bulan,
                'kode_anak'         => $kodeAnak,
                'saldo_awal_debet'  => $saldoAwalD,
                'saldo_awal_kredit' => $saldoAwalK,
                'mutasi_debet'      => $mutasiD,
                'mutasi_kredit'     => $mutasiK,
                'saldo_akhir_debet' => $saldoAwalD + $mutasiD,
                'saldo_akhir_kredit'=> $saldoAwalK + $mutasiK,
                'dihitung_pada'     => now(),
            ];
        })->values()->toArray();

        if (!empty($rows)) {
            DB::table('buku_besar_periode')->insert($rows);
        }
    }

    // =========================================================================
    // PRIVATE HELPERS Ã¢â‚¬â€ Logika internal, tidak dipanggil dari luar
    // =========================================================================

    /**
     * Mengubah template baris (dari master_detail_transaksi) menjadi array
     * baris jurnal konkret dengan kode_anak dan nilai yang sudah diisi.
     *
     * Ini adalah inti logika "resolver akun dinamis".
     */
    private function resolveBarisJurnal($template, array $payload, ?int $entitasId = null): array
    {
        // Cache unit usaha dan kas bank agar tidak query berulang di setiap baris
        $unitUsaha = null;
        $kasBank   = null;

        if (isset($payload['kode_unit'])) {
            $unitUsaha = DB::table('master_unit_usaha')
                ->where('kode_unit_usaha', $payload['kode_unit'])
                ->first();

            if (!$unitUsaha) {
                throw new AkunTidakDitemukanException(
                    'UNIT_USAHA',
                    "Kode unit usaha [{$payload['kode_unit']}] tidak ditemukan"
                );
            }
        }

        if (isset($payload['id_kas_bank'])) {
            // Kas/bank WAJIB milik entitas yang jurnalnya sedang diposting.
            // Tidak memakai EntitasScope (yang mengikuti entitas session) karena
            // entitas posting bisa berbeda, mis. konsinyasi diposting ke desa pemilik.
            $kasBank = KasBank::withoutGlobalScope(EntitasScope::class)
                ->where('id_kas_bank', $payload['id_kas_bank'])
                ->when($entitasId !== null, fn ($q) => $q->where('id_entitas', $entitasId))
                ->first();

            if (!$kasBank) {
                throw new AkunTidakDitemukanException(
                    'KAS_BANK',
                    "id_kas_bank [{$payload['id_kas_bank']}] tidak ditemukan atau bukan milik entitas [{$entitasId}]"
                );
            }
        }

        $baris = [];

        foreach ($template as $idx => $t) {
            // Tentukan kode akun: dinamis atau sudah tetap?
            $kodeAkun = match ($t->akun_dinamis) {
                'KAS_BANK'        => $this->resolveKasBank($kasBank, $payload),
                'PERSEDIAAN_UNIT' => $this->resolveUnitField($unitUsaha, 'kode_akun_persediaan'),
                'PENDAPATAN_UNIT' => $this->resolvePendapatan($unitUsaha, $payload),
                'HPP_UNIT'        => $this->resolveUnitField($unitUsaha, 'kode_akun_hpp'),
                default           => $t->kode_anak,  // null Ã¢â€ â€™ kode_anak tetap
            };

            // Ambil nilai dari payload berdasarkan sumber_variabel
            // Contoh: sumber_variabel = 'total_bayar' Ã¢â€ â€™ $payload['total_bayar']
            $nilai = (float) ($payload[$t->sumber_variabel] ?? 0);

            $baris[] = [
                'urutan'    => $idx + 1,
                'kode_anak' => $kodeAkun,
                'debet'     => $t->posisi === 'D' ? $nilai : 0.0,
                'kredit'    => $t->posisi === 'K' ? $nilai : 0.0,
                'id_pihak'  => $payload['id_pihak'] ?? null,
                'keterangan'=> null,
            ];
        }

        return $baris;
    }

    /** Resolve akun KAS_BANK dari objek KasBank */
    private function resolveKasBank(?object $kasBank, array $payload): string
    {
        if (!$kasBank) {
            throw new AkunTidakDitemukanException(
                'KAS_BANK',
                'id_kas_bank tidak ada di payload'
            );
        }
        return $kasBank->kode_akun;
    }

    /** Resolve akun unit usaha (PERSEDIAAN atau HPP) */
    private function resolveUnitField(?object $unitUsaha, string $field): string
    {
        if (!$unitUsaha) {
            throw new AkunTidakDitemukanException(
                strtoupper($field),
                'kode_unit tidak ada di payload'
            );
        }
        return $unitUsaha->$field;
    }

    /** Resolve PENDAPATAN_UNIT Ã¢â‚¬â€ berbeda berdasarkan status anggota */
    private function resolvePendapatan(?object $unitUsaha, array $payload): string
    {
        if (!$unitUsaha) {
            throw new AkunTidakDitemukanException(
                'PENDAPATAN_UNIT',
                'kode_unit tidak ada di payload'
            );
        }

        // is_anggota harus ada di payload Ã¢â‚¬â€ Controller yang menentukannya
        // berdasarkan data master_pihak (apakah pembeli adalah anggota koperasi)
        $isAnggota = $payload['is_anggota'] ?? false;

        return $isAnggota
            ? $unitUsaha->kode_akun_pendapatan_anggota
            : $unitUsaha->kode_akun_pendapatan_non_anggota;
    }

    /**
     * Terjemahkan aturan `setting_jurnal` tenant + payload transaksi menjadi baris jurnal konkret.
     */
    private function resolveBarisDariSettingJurnal($rules, array $payload, int $entitasId): array
    {
        $connAcc = DB::connection('akuntansi');
        $kasBank = null;
        if (isset($payload['id_kas_bank'])) {
            $kasBank = KasBank::withoutGlobalScope(EntitasScope::class)
                ->where('id_kas_bank', $payload['id_kas_bank'])
                ->where('id_entitas', $entitasId)
                ->first();
        }

        $unitUsaha = null;
        if (isset($payload['kode_unit'])) {
            $unitUsaha = DB::table('master_unit_usaha')
                ->where('kode_unit_usaha', $payload['kode_unit'])
                ->first();
        }

        $nilaiUtama = (float) (
            $payload['nilai']
            ?? $payload['total_bayar']
            ?? $payload['total_pembelian']
            ?? $payload['total_nilai']
            ?? $payload['nilai_hak_pemilik']
            ?? $payload['nilai_imbalan']
            ?? $payload['nilai_susut']
            ?? $payload['nilai_kerugian']
            ?? $payload['nilai_selisih']
            ?? $payload['nilai_penerimaan']
            ?? 0
        );
        $nilaiHpp = (float) ($payload['total_hpp'] ?? $payload['nilai_hpp'] ?? 0);

        $coaMap = $connAcc->table('master_coa')->get()->keyBy('kode_anak');
        $baris = [];

        foreach ($rules as $idx => $rule) {
            $kodeAkun = $rule->kode_anak;
            $coa = $coaMap->get($kodeAkun);

            // Override kas/bank pilihan kasir jika baris setting merujuk akun kas/bank (induk 111 / 1112)
            if ($kasBank && $coa && in_array($coa->kode_induk, ['111', '1112'], true) && $coaMap->has($kasBank->kode_akun)) {
                $kodeAkun = $kasBank->kode_akun;
            } elseif ($unitUsaha) {
                if ($kodeAkun === '11231' && $unitUsaha->kode_akun_persediaan && $coaMap->has($unitUsaha->kode_akun_persediaan)) {
                    $coaOverride = $coaMap->get($unitUsaha->kode_akun_persediaan);
                    if ($coaOverride->is_transaction === 'T' && $coaOverride->kelompok === 'Aktiva') {
                        $kodeAkun = $unitUsaha->kode_akun_persediaan;
                    }
                } elseif ($kodeAkun === '431' && $unitUsaha->kode_akun_hpp && $coaMap->has($unitUsaha->kode_akun_hpp)) {
                    $coaOverride = $coaMap->get($unitUsaha->kode_akun_hpp);
                    if ($coaOverride->is_transaction === 'T' && $coaOverride->kelompok === 'HPP') {
                        $kodeAkun = $unitUsaha->kode_akun_hpp;
                    }
                }
            }

            $nilai = ($rule->nilai === 'HPP') ? $nilaiHpp : $nilaiUtama;
            if ($nilai <= 0) {
                continue;
            }

            $baris[] = [
                'urutan'     => $idx + 1,
                'kode_anak'  => $kodeAkun,
                'debet'      => $rule->sisi === 'D' ? $nilai : 0.0,
                'kredit'     => $rule->sisi === 'K' ? $nilai : 0.0,
                'id_pihak'   => $payload['id_pihak'] ?? null,
                'keterangan' => null,
            ];
        }

        return $baris;
    }

    /** Validasi bahwa periode akuntansi belum ditutup di tabel `periode_tutup` tenant */
    private function pastikanPeriodeTerbuka(int $tahun, int $bulan, ?int $entitasId = null): void
    {
        $entitasId = $this->getEntitasAktif($entitasId);
        if ($entitasId === null) {
            return;
        }

        \App\Services\TenantAkuntansiService::switchToTenant($entitasId);

        $sudahTutup = DB::connection('akuntansi')->table('periode_tutup')
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', $bulan)
            ->exists();

        if ($sudahTutup) {
            throw new PeriodeTutupException($tahun, $bulan);
        }
    }
    /** Ubah string tanggal menjadi [tahun, bulan] */
    private function parsePeriode(string $tanggal): array
    {
        $dt = \Carbon\Carbon::parse($tanggal);
        return [$dt->year, $dt->month];
    }

    /**
     * Generate nomor jurnal unik untuk periode ini.
     * Format: JRN-{tahun}-{bulan_2digit}-{sequence_4digit}
     * Contoh: JRN-2026-08-0042
     *
     * Memakai counter di tabel penomoran_jurnal dengan SATU statement atomik:
     *   INSERT ... ON DUPLICATE KEY UPDATE nomor = LAST_INSERT_ID(nomor + 1)
     * - Dua posting bersamaan antre di satu baris counter -> nomor tidak kembar.
     * - Tidak memakai gap lock -> tidak ada deadlock antar posting.
     * - Wajib dipanggil di dalam transaksi: jika posting gagal, kenaikan
     *   counter ikut di-rollback sehingga nomor tidak loncat.
     */
    private function generateNomorJurnal(int $tahun, int $bulan, ?int $entitasId = null): string
    {
        $entitasId = $this->getEntitasAktif($entitasId);
        $prefix = sprintf('JRN-%d-%02d-', $tahun, $bulan);

        // Nilai awal jika counter prefix ini belum ada: lanjutkan dari nomor tertinggi di jurnal tenant
        \App\Services\TenantAkuntansiService::switchToTenant($entitasId);
        $nomorLama = DB::connection('akuntansi')->table('jurnal')
            ->where('nota', 'like', $prefix . '%')
            ->pluck('nota')
            ->map(fn (string $nota) => (int) substr($nota, strlen($prefix)))
            ->max() ?? 0;
        $nomorAwal = $nomorLama + 1;

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                'INSERT INTO penomoran_jurnal (id_entitas, prefix, nomor_terakhir)
                 VALUES (?, ?, ?)
                 ON CONFLICT (id_entitas, prefix) DO UPDATE
                 SET nomor_terakhir = penomoran_jurnal.nomor_terakhir + 1',
                [$entitasId, $prefix, $nomorAwal],
            );

            $nomor = (int) DB::table('penomoran_jurnal')
                ->where('id_entitas', $entitasId)
                ->where('prefix', $prefix)
                ->value('nomor_terakhir');

            return $prefix . sprintf('%04d', $nomor);
        }

        DB::statement(
            'INSERT INTO penomoran_jurnal (id_entitas, prefix, nomor_terakhir)
             VALUES (?, ?, LAST_INSERT_ID(?))
             ON DUPLICATE KEY UPDATE nomor_terakhir = LAST_INSERT_ID(nomor_terakhir + 1)',
            [$entitasId, $prefix, $nomorAwal]
        );

        $nomor = (int) DB::selectOne('SELECT LAST_INSERT_ID() AS n')->n;

        return $prefix . sprintf('%04d', $nomor);
    }

    /** Gabungkan header dan baris menjadi JSON string untuk dikirim ke SP */
    private function susunJsonPayload(array $header, array $baris): string
    {
        return json_encode([...$header, 'baris' => $baris], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Generate nomor + CALL sp_post_jurnal di dalam SATU transaksi, lalu
     * kembalikan JurnalHeader.
     *
     * Menangani dua kasus:
     *   a. INSERT baru berhasil -> kembalikan jurnal yang baru dibuat
     *   b. UniqueConstraintViolation pada jurnal_idempoten ->
     *      berarti jurnal sumber ini sudah pernah diposting.
     *      Kembalikan jurnal yang sudah ada (idempoten, aman diulang).
     *
     * DB::transaction(..., 3):
     *   - Pemanggil sudah punya transaksi -> ikut (SAVEPOINT); gagal = rollback
     *     ke savepoint, lalu error diteruskan ke pemanggil.
     *   - Tidak ada transaksi -> transaksi baru; deadlock/lock timeout diulang
     *     otomatis hingga 3x oleh Laravel.
     */
    private function tulisJurnal(
        int     $tahun,
        int     $bulan,
        array   $header,
        array   $baris,
        ?string $sourceType,
        ?int    $sourceId,
        string  $jenisJurnal,
        ?int    $entitasId = null,
    ): JurnalHeader {
        $entitasId = $this->getEntitasAktif($entitasId);

        // Jurnal tanpa entitas tidak boleh ditulis (mis. superadmin mode
        // konsolidasi yang belum memilih entitas).
        if ($entitasId === null) {
            throw new \RuntimeException('Entitas aktif belum dipilih. Pilih entitas sebelum memposting jurnal.');
        }

        $notaTarget = ! empty($header['nomor_nota']) ? (string) $header['nomor_nota'] : null;

        try {
            return DB::transaction(function () use ($tahun, $bulan, $header, $baris, $entitasId, &$notaTarget) {
                $noJurnal    = $this->generateNomorJurnal($tahun, $bulan, $entitasId);
                $notaTarget  = $header['nomor_nota'] ?: $noJurnal;
                $jsonPayload = $this->susunJsonPayload([
                    'no_jurnal' => $noJurnal,
                    'id_entitas' => $entitasId,
                    ...$header,
                ], $baris);

                if (DB::getDriverName() === 'sqlite') {
                    return $this->postingSqlite($jsonPayload);
                }

                // Tulis langsung ke tabel `jurnal` di database akuntansi tenant & posting via SP dosen
                \App\Services\TenantAkuntansiService::switchToTenant($entitasId);
                $connAcc = DB::connection('akuntansi');

                $nota = $notaTarget;
                $tgl = $header['tanggal_jurnal'] ?? now()->toDateString();
                $tglFull = (strlen($tgl) <= 10) ? $tgl . ' ' . date('H:i:s') : $tgl;

                // Idempotency: jika nota ini sudah tercatat di jurnal tenant, kembalikan saja
                $existingId = $connAcc->table('jurnal')->where('nota', $nota)->value('id_jurnal');
                if ($existingId) {
                    $existing = new JurnalHeader();
                    $existing->id_jurnal = (int) $existingId;
                    $existing->id_entitas = $entitasId;
                    $existing->no_jurnal = $nota;
                    $existing->status = 'POSTED';
                    return $existing;
                }

                $firstId = $connAcc->transaction(function () use ($connAcc, $entitasId, $nota, $tglFull, $header, $baris) {
                    $first = null;
                    foreach ($baris as $b) {
                        $debet = (float) ($b['debet'] ?? 0);
                        $kredit = (float) ($b['kredit'] ?? 0);
                        if ($debet == 0 && $kredit == 0) {
                            continue;
                        }
                        $kodeAnak = $b['kode_anak'];
                        $kodeInduk = $connAcc->table('master_coa')->where('kode_anak', $kodeAnak)->value('kode_induk');
                        $idJ = $connAcc->table('jurnal')->insertGetId([
                            'id_entitas'        => $entitasId,
                            'nota'              => $nota,
                            'keterangan'        => $b['keterangan'] ?? ($header['keterangan'] ?? 'Transaksi'),
                            'tanggal_transaksi' => $tglFull,
                            'kode_induk'        => $kodeInduk,
                            'kode_anak'         => $kodeAnak,
                            'debet'             => $debet,
                            'kredit'            => $kredit,
                            'saldo'             => 0,
                            'status_posting'    => 0,
                            'sumber'            => 'TRX',
                            'created_at'        => now(),
                            'updated_at'        => now(),
                        ]);
                        if (! $first) {
                            $first = $idJ;
                        }
                    }

                    $connAcc->statement('CALL sp_posting_jurnal_v2(?, ?)', [$entitasId, $nota]);

                    return $first;
                });

                $hasil = new JurnalHeader();
                $hasil->id_jurnal = (int) $firstId;
                $hasil->id_entitas = $entitasId;
                $hasil->no_jurnal = $nota;
                $hasil->status = 'POSTED';

                return $hasil;
            }, 3);


        } catch (UniqueConstraintViolationException $e) {
            // Idempotency guard: jurnal untuk source ini sudah ada.
            // Kembalikan yang sudah ada tanpa error Ã¢â‚¬â€ aman untuk retry.
            // Idempotency guard (V2): bila terjadi race-condition unique constraint,
            // cek ulang apakah nota sudah tercatat pada tabel `jurnal` di database tenant.
            if (DB::getDriverName() !== 'sqlite' && $notaTarget) {
                \App\Services\TenantAkuntansiService::switchToTenant($entitasId);
                $existingId = DB::connection('akuntansi')
                    ->table('jurnal')
                    ->where('id_entitas', $entitasId)
                    ->where('nota', $notaTarget)
                    ->value('id_jurnal');

                if ($existingId) {
                    $existing = new JurnalHeader();
                    $existing->id_jurnal = (int) $existingId;
                    $existing->id_entitas = $entitasId;
                    $existing->no_jurnal = $notaTarget;
                    $existing->status = 'POSTED';

                    return $existing;
                }
            } elseif (DB::getDriverName() === 'sqlite' && $sourceType && $sourceId) {
                $existing = JurnalHeader::where('source_type', $sourceType)
                    ->where('source_id', $sourceId)
                    ->where('jenis_jurnal', $jenisJurnal)
                    ->where('id_entitas', $entitasId)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            // Jika bukan idempotency (no_jurnal duplikat, dsb) Ã¢â€ â€™ lempar ulang
            throw $e;
        }
    }

    private function postingSqlite(string $jsonPayload): JurnalHeader
    {
        $payload = json_decode($jsonPayload, true, 512, JSON_THROW_ON_ERROR);
        $baris = $payload['baris'] ?? [];
        $idEntitas = (int) ($payload['id_entitas'] ?? $this->getEntitasAktif() ?? 1);
        // Gunakan koneksi default yang sedang berada dalam transaksi posting.
        // Koneksi akuntansi menunjuk file SQLite yang sama, tetapi koneksi PDO
        // terpisah dapat mengunci file ketika transaksi induk masih terbuka.
        $conn = DB::connection();
        $tanggal = \Carbon\Carbon::parse($payload['tanggal_jurnal'])->format('Y-m-d H:i:s');
        $nota = (string) (($payload['nomor_nota'] ?? null) ?: $payload['no_jurnal']);

        return $conn->transaction(function () use ($conn, $payload, $baris, $idEntitas, $tanggal, $nota) {
            $existingId = $conn->table('jurnal')
                ->where('id_entitas', $idEntitas)
                ->where('nota', $nota)
                ->value('id_jurnal');

            if ($existingId) {
                $existing = new JurnalHeader();
                $existing->id_jurnal = (int) $existingId;
                $existing->id_entitas = $idEntitas;
                $existing->no_jurnal = $nota;
                $existing->status = 'POSTED';

                return $existing;
            }

            $firstId = null;
            $saldoPerAkun = [];

            foreach ($baris as $line) {
                $kodeAnak = (string) $line['kode_anak'];
                $debet = (float) ($line['debet'] ?? 0);
                $kredit = (float) ($line['kredit'] ?? 0);
                if ($debet == 0.0 && $kredit == 0.0) {
                    continue;
                }

                $akun = $conn->table('master_coa')->where('kode_anak', $kodeAnak)->first();
                if (! $akun) {
                    throw new \RuntimeException("Akun {$kodeAnak} tidak ditemukan di master COA.");
                }

                if (! array_key_exists($kodeAnak, $saldoPerAkun)) {
                    $saldoPerAkun[$kodeAnak] = (float) $conn->table('jurnal')
                        ->where('id_entitas', $idEntitas)
                        ->where('kode_anak', $kodeAnak)
                        ->orderByDesc('id_jurnal')
                        ->value('saldo');
                }

                $saldoPerAkun[$kodeAnak] += ($akun->posisi_normal ?? 'D') === 'D'
                    ? $debet - $kredit
                    : $kredit - $debet;

                $row = [
                    'id_entitas' => $idEntitas,
                    'nota' => $nota,
                    'keterangan' => $line['keterangan'] ?? ($payload['keterangan'] ?? 'Transaksi'),
                    'tanggal_transaksi' => $tanggal,
                    'kode_induk' => $akun->kode_induk,
                    'kode_anak' => $kodeAnak,
                    'debet' => $debet,
                    'kredit' => $kredit,
                    'saldo' => $saldoPerAkun[$kodeAnak],
                    'status_posting' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if (\Illuminate\Support\Facades\Schema::connection('akuntansi')->hasColumn('jurnal', 'sumber')) {
                    $row['sumber'] = 'TRX';
                }

                $id = $conn->table('jurnal')->insertGetId($row, 'id_jurnal');
                $firstId ??= $id;
            }

            $header = new JurnalHeader();
            $header->id_jurnal = (int) $firstId;
            $header->id_entitas = $idEntitas;
            $header->no_jurnal = $nota;
            $header->nomor_nota = $payload['nomor_nota'] ?? null;
            $header->tanggal_jurnal = $payload['tanggal_jurnal'];
            $header->kode_transaksi = $payload['kode_transaksi'] ?? null;
            $header->keterangan = $payload['keterangan'] ?? null;
            $header->status = 'POSTED';

            return $header;
        });
    }

    private function getEntitasAktif(?int $entitasId = null): ?int
    {
        if ($entitasId !== null) {
            return $entitasId;
        }

        // SetEntitasAktif selalu bind 'entitas_aktif' walau nilainya null
        // (superadmin mode konsolidasi). Jangan di-cast: (int) null = 0 akan
        // terlihat seperti ID entitas yang valid.
        foreach (['entitas_aktif', 'koperasi_aktif'] as $binding) {
            if (app()->bound($binding) && app($binding) !== null) {
                return (int) app($binding);
            }
        }

        return null;
    }
}


