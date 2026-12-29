<?php

namespace App\Services\Finance;

use App\Models\Master\AsetTetap;
use App\Scopes\EntitasScope;
use App\Services\TenantAkuntansiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PenyusutanAsetService — Mesin perhitungan & posting penyusutan Aset Tetap otomatis (Akuntansi V2).
 *
 * Prinsip kerja:
 *  - Metode Garis Lurus (Straight-Line) bulanan:
 *      Beban / bulan = round((nilai_perolehan - nilai_residu) / umur_bulan)
 *  - Idempoten penuh: setiap pasangan (aset, tahun, bulan) memiliki nomor nota unik
 *    `PNY-YYYYMM-{id_aset}` pada tabel flat `jurnal` tenant (database `kdmp_acc_{id}`).
 *    Menjalankan ulang untuk bulan yang sama tidak pernah menggandakan jurnal maupun akumulasi.
 *  - Otomatis berhenti jika:
 *      - Kategori `tanah` atau `umur_bulan <= 0`
 *      - Status bukan `aktif` (`habis_susut` / `dilepas`)
 *      - Periode lebih awal dari bulan perolehan (`tgl_perolehan > akhir_bulan`)
 *      - Periode sudah ditutup di tabel `periode_tutup` tenant
 *      - Nilai buku sudah mencapai `nilai_residu` (status otomatis diubah ke `habis_susut`)
 *  - Posting dilakukan melalui `JurnalService::postingManual()` yang memanggil
 *    `CALL sp_posting_jurnal_v2(...)` sehingga saldo jurnal, buku_besar 12 bulan,
 *    rollup akun induk (12, 1, 55, 5, 33, 3), dan neraca langsung mutakhir.
 */
class PenyusutanAsetService
{
    public function __construct(private JurnalService $jurnalService) {}

    /**
     * Peta akun Aset Tetap COA V2 (posisi Debet) ke kategori, akun akumulasi kontra, dan akun biaya penyusutan.
     * Tanah (1213) tetap didaftarkan ke Kartu Aset Tetap dengan flag disusutkan = false (umur_bulan = 0).
     *
     * @return array{kategori: string, kode_akun_akum: ?string, kode_akun_biaya: ?string, disusutkan: bool, label_default: string}|null
     */
    public static function metaAkunAset(string $kodeAkun): ?array
    {
        return match ($kodeAkun) {
            '1211' => [
                'kategori'        => 'gedung',
                'kode_akun_akum'  => '1212',
                'kode_akun_biaya' => '551',
                'disusutkan'      => true,
                'label_default'   => 'Gedung & Bangunan',
            ],
            '1213' => [
                'kategori'        => 'tanah',
                'kode_akun_akum'  => null,
                'kode_akun_biaya' => null,
                'disusutkan'      => false,
                'label_default'   => 'Tanah',
            ],
            '1214' => [
                'kategori'        => 'peralatan',
                'kode_akun_akum'  => '1215',
                'kode_akun_biaya' => '552',
                'disusutkan'      => true,
                'label_default'   => 'Komputer & Peralatan',
            ],
            '1216' => [
                'kategori'        => 'kendaraan',
                'kode_akun_akum'  => '1217',
                'kode_akun_biaya' => '553',
                'disusutkan'      => true,
                'label_default'   => 'Kendaraan',
            ],
            default => null,
        };
    }

    /**
     * Daftar kode akun aset tetap yang dapat disusutkan pada COA V2.
     *
     * @return array<int, string>
     */
    public static function kodeAkunDisusutkan(): array
    {
        return ['1211', '1214', '1216'];
    }

    /**
     * Format kode aset deterministik yang terhubung dengan nomor nota transaksi pembelian aset.
     */
    public static function formatKodeAsetTransaksi(string $nomorNota, int $urutanAset = 1): string
    {
        $notaBersih = trim($nomorNota);
        if ($urutanAset <= 1) {
            return substr('AST-' . $notaBersih, 0, 30);
        }

        $suffix = '-' . $urutanAset;
        return substr('AST-' . $notaBersih, 0, 30 - strlen($suffix)) . $suffix;
    }

    /**
     * Sinkronkan akun Aset Tetap (1211, 1213, 1214, 1216) dari input Saldo Awal ke tabel `aset_tetap`.
     * Akumulasi penyusutan awal dari akun kontra (1212, 1215, 1217) ikut disinkronkan bila diisi.
     *
     * @param  array<int, array{kode_anak: string, posisi: string, nilai: float, umur_bulan?: ?int, nilai_residu?: ?float}>  $baris
     */
    public function sinkronDariSaldoAwal(int $idEntitas, int $tahun, array $baris): int
    {
        // Kumpulkan saldo awal akumulasi penyusutan (sisi Kredit akun kontra 1212/1215/1217)
        $akumAwalMap = [];
        foreach ($baris as $b) {
            if (($b['posisi'] ?? '') === 'K' && (float) ($b['nilai'] ?? 0) > 0) {
                $kode = (string) $b['kode_anak'];
                $akumAwalMap[$kode] = ($akumAwalMap[$kode] ?? 0.0) + (float) $b['nilai'];
            }
        }

        $terdaftar = 0;
        $adaDisusutkan = false;

        foreach ($baris as $b) {
            if (($b['posisi'] ?? '') !== 'D') {
                continue;
            }
            $nilai = (float) ($b['nilai'] ?? 0);
            if ($nilai <= 0) {
                continue;
            }

            $kodeAnak = (string) $b['kode_anak'];
            $meta = self::metaAkunAset($kodeAnak);
            if (! $meta) {
                continue;
            }

            $kodeAset = sprintf('SA-%d-%s', $tahun, $kodeAnak);
            $existing = AsetTetap::withoutGlobalScope(EntitasScope::class)
                ->where('id_entitas', $idEntitas)
                ->where('kode_aset', $kodeAset)
                ->first();

            $akumAwal = 0.0;
            if ($meta['kode_akun_akum'] && isset($akumAwalMap[$meta['kode_akun_akum']])) {
                $akumAwal = $akumAwalMap[$meta['kode_akun_akum']];
            } elseif ($existing) {
                $akumAwal = (float) $existing->akum_penyusutan;
            }

            $umurInput = isset($b['umur_bulan']) && $b['umur_bulan'] !== '' && $b['umur_bulan'] !== null
                ? max(0, (int) $b['umur_bulan'])
                : null;
            $umurFinal = ! $meta['disusutkan']
                ? 0
                : ($umurInput ?? ($existing ? (int) $existing->umur_bulan : 0));

            $residuInput = isset($b['nilai_residu']) && $b['nilai_residu'] !== '' && $b['nilai_residu'] !== null
                ? max(0.0, (float) $b['nilai_residu'])
                : null;
            $residuFinal = $residuInput ?? ($existing ? (float) $existing->nilai_residu : 0.0);

            $status = 'aktif';
            if ($meta['disusutkan'] && $akumAwal > 0 && ($nilai - $akumAwal) <= $residuFinal) {
                $status = 'habis_susut';
            }

            AsetTetap::withoutGlobalScope(EntitasScope::class)->updateOrCreate(
                [
                    'id_entitas' => $idEntitas,
                    'kode_aset'  => $kodeAset,
                ],
                [
                    'nama_aset'       => $existing?->nama_aset ?: ($meta['label_default'] . " (Saldo Awal {$tahun})"),
                    'kategori'        => $meta['kategori'],
                    'tgl_perolehan'   => sprintf('%04d-01-01', $tahun),
                    'nilai_perolehan' => $nilai,
                    'nilai_residu'    => $residuFinal,
                    'umur_bulan'      => $umurFinal,
                    'akum_penyusutan' => $akumAwal,
                    'kode_akun_aset'  => $kodeAnak,
                    'kode_akun_akum'  => $meta['kode_akun_akum'],
                    'kode_akun_biaya' => $meta['kode_akun_biaya'],
                    'status'          => $status,
                ]
            );

            if ($meta['disusutkan']) {
                $adaDisusutkan = true;
            }
            $terdaftar++;
        }

        if ($adaDisusutkan) {
            try {
                TenantAkuntansiService::ensureCoaPenyusutan($idEntitas);
            } catch (\Throwable $e) {
                // Abaikan jika sedang dalam pengujian non-tenant
            }
        }

        return $terdaftar;
    }

    /**
     * Daftarkan otomatis baris pembelian Aset Tetap (Debet 1211/1213/1214/1216) dari
     * transaksi Kas Keluar maupun Jurnal Manual ke tabel `aset_tetap`.
     *
     * @param  array<int, array{kode_anak: string, posisi?: string, nilai?: float, debet?: float, keterangan?: ?string, memo?: ?string, umur_bulan?: ?int, nilai_residu?: ?float}>  $baris
     */
    public function daftarkanDariTransaksi(
        int $idEntitas,
        string $nomorNota,
        string $tanggal,
        string $keteranganUtama,
        array $baris,
    ): int {
        $terdaftar = 0;
        $urutanAset = 0;
        $adaDisusutkan = false;

        foreach ($baris as $b) {
            $posisi = $b['posisi'] ?? (((float) ($b['debet'] ?? 0) > 0) ? 'D' : 'K');
            if ($posisi !== 'D') {
                continue;
            }

            $nilai = (float) ($b['nilai'] ?? $b['debet'] ?? 0);
            if ($nilai <= 0) {
                continue;
            }

            $kodeAnak = (string) ($b['kode_anak'] ?? '');
            $meta = self::metaAkunAset($kodeAnak);
            if (! $meta) {
                continue;
            }

            $urutanAset++;
            $kodeAset = self::formatKodeAsetTransaksi($nomorNota, $urutanAset);

            $memoBaris = trim((string) ($b['memo'] ?? ''));
            $namaMentah = $memoBaris !== ''
                ? $memoBaris
                : trim((string) ($b['keterangan'] ?? $keteranganUtama));
            if ($namaMentah === '') {
                $namaMentah = $meta['label_default'] . ' (' . $nomorNota . ')';
            }

            $umurFinal = $meta['disusutkan']
                ? max(0, (int) ($b['umur_bulan'] ?? 0))
                : 0;
            $residuFinal = max(0.0, (float) ($b['nilai_residu'] ?? 0));

            AsetTetap::withoutGlobalScope(EntitasScope::class)->updateOrCreate(
                [
                    'id_entitas' => $idEntitas,
                    'kode_aset'  => $kodeAset,
                ],
                [
                    'nama_aset'       => mb_substr($namaMentah, 0, 150),
                    'kategori'        => $meta['kategori'],
                    'tgl_perolehan'   => Carbon::parse($tanggal)->toDateString(),
                    'nilai_perolehan' => $nilai,
                    'nilai_residu'    => $residuFinal,
                    'umur_bulan'      => $umurFinal,
                    'akum_penyusutan' => 0,
                    'kode_akun_aset'  => $kodeAnak,
                    'kode_akun_akum'  => $meta['kode_akun_akum'],
                    'kode_akun_biaya' => $meta['kode_akun_biaya'],
                    'status'          => 'aktif',
                ]
            );

            if ($meta['disusutkan']) {
                $adaDisusutkan = true;
            }
            $terdaftar++;
        }

        if ($adaDisusutkan) {
            try {
                TenantAkuntansiService::ensureCoaPenyusutan($idEntitas);
            } catch (\Throwable $e) {
                // Abaikan jika sedang dalam pengujian non-tenant
            }
        }

        return $terdaftar;
    }

    /**
     * Hentikan penyusutan (status = `dilepas`) untuk aset tetap yang berasal dari nota
     * yang dibatalkan melalui Jurnal Pembalik (`REV-{nota}`).
     */
    public function lepaskanDariNotaBalik(int $idEntitas, string $notaAsli): int
    {
        $baseKode   = self::formatKodeAsetTransaksi($notaAsli, 1);
        $prefixMulti = substr('AST-' . trim($notaAsli), 0, 26);

        return AsetTetap::withoutGlobalScope(EntitasScope::class)
            ->where('id_entitas', $idEntitas)
            ->where('status', '!=', 'dilepas')
            ->where(function ($q) use ($baseKode, $prefixMulti) {
                $q->where('kode_aset', $baseKode)
                  ->orWhere('kode_aset', 'like', $prefixMulti . '-%');
            })
            ->update(['status' => 'dilepas']);
    }

    /**
     * Format nomor nota penyusutan yang deterministik per aset & periode.
     */
    public static function formatNota(int $idAset, int $tahun, int $bulan): string
    {
        return sprintf('PNY-%04d%02d-%d', $tahun, $bulan, $idAset);
    }

    /**
     * Proses penyusutan seluruh aset tetap eligible untuk 1 entitas pada 1 periode (tahun, bulan).
     *
     * @return array{diproses: int, dilewati: int, total_nilai: float, periode_tutup: bool}
     */
    public function prosesPeriode(int $idEntitas, int $tahun, int $bulan): array
    {
        $hasil = [
            'diproses'      => 0,
            'dilewati'      => 0,
            'total_nilai'   => 0.0,
            'periode_tutup' => false,
        ];

        $isSqlite = DB::getDriverName() === 'sqlite';

        if (! $isSqlite) {
            TenantAkuntansiService::switchToTenant($idEntitas);
            TenantAkuntansiService::ensureCoaPenyusutan($idEntitas);

            $connAcc = DB::connection('akuntansi');

            // Lewati bila periode sudah ditutup di database tenant
            $sudahTutup = $connAcc->table('periode_tutup')
                ->where('tahun_jurnal', $tahun)
                ->where('bulan_jurnal', $bulan)
                ->exists();

            if ($sudahTutup) {
                $hasil['periode_tutup'] = true;
                return $hasil;
            }
        }

        $asetList = AsetTetap::withoutGlobalScope(EntitasScope::class)
            ->where('id_entitas', $idEntitas)
            ->whereIn('status', ['aktif', 'AKTIF'])
            ->where('umur_bulan', '>', 0)
            ->whereRaw('LOWER(kategori) != ?', ['tanah'])
            ->whereRaw('(nilai_perolehan - akum_penyusutan) > nilai_residu')
            ->orderBy('id_aset')
            ->get();

        if ($asetList->isEmpty()) {
            return $hasil;
        }

        $tanggalAkhirBulan = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();
        $sourceType        = sprintf('ASET_TETAP_%04d_%02d', $tahun, $bulan);

        foreach ($asetList as $aset) {
            if (strtolower((string) $aset->kategori) === 'tanah' || (int) $aset->umur_bulan <= 0) {
                $hasil['dilewati']++;
                continue;
            }

            if (! $aset->kode_akun_akum || ! $aset->kode_akun_biaya) {
                $hasil['dilewati']++;
                continue;
            }

            if ($aset->tgl_perolehan && Carbon::parse($aset->tgl_perolehan)->gt($tanggalAkhirBulan)) {
                $hasil['dilewati']++;
                continue;
            }

            $nota = self::formatNota((int) $aset->id_aset, $tahun, $bulan);

            if ($this->sudahDisusutkanPadaPeriode($idEntitas, (int) $aset->id_aset, $tahun, $bulan, $nota, $sourceType, $isSqlite)) {
                $hasil['dilewati']++;
                continue;
            }

            // Validasi keberadaan akun di COA tenant agar tidak memicu FK error saat insert jurnal
            if (! $isSqlite && ! $this->akunValidDiTenant((string) $aset->kode_akun_biaya, (string) $aset->kode_akun_akum)) {
                Log::warning("Penyusutan aset #{$aset->id_aset} ({$aset->kode_aset}) entitas #{$idEntitas} dilewati: akun {$aset->kode_akun_biaya}/{$aset->kode_akun_akum} tidak aktif di master_coa tenant.");
                $hasil['dilewati']++;
                continue;
            }

            $nilaiPerolehan = (float) $aset->nilai_perolehan;
            $nilaiResidu    = (float) $aset->nilai_residu;
            $akumSekarang   = (float) $aset->akum_penyusutan;
            $nilaiSisa      = $nilaiPerolehan - $akumSekarang;

            if ($nilaiSisa <= $nilaiResidu) {
                $hasil['dilewati']++;
                continue;
            }

            $maksSusut     = max(0.0, round($nilaiSisa - $nilaiResidu, 2));
            $bebanBulanIni = round(($nilaiPerolehan - $nilaiResidu) / (int) $aset->umur_bulan);

            if ($bebanBulanIni > $maksSusut) {
                $bebanBulanIni = $maksSusut;
            }

            if ($bebanBulanIni <= 0) {
                $hasil['dilewati']++;
                continue;
            }

            $header = [
                'nomor_nota'     => $nota,
                'tanggal_jurnal' => $tanggalAkhirBulan,
                'kode_transaksi' => 'PNY',
                'jenis_jurnal'   => 'PENYESUAIAN',
                'source_type'    => $sourceType,
                'source_id'      => $aset->id_aset,
                'keterangan'     => sprintf('Penyusutan Aset Tetap: %s (%s) Periode %02d/%04d', $aset->nama_aset, $aset->kode_aset, $bulan, $tahun),
            ];

            $baris = [
                [
                    'kode_anak'  => (string) $aset->kode_akun_biaya,
                    'posisi'     => 'D',
                    'nilai'      => $bebanBulanIni,
                    'keterangan' => sprintf('Beban Penyusutan %s (%02d/%04d)', $aset->nama_aset, $bulan, $tahun),
                ],
                [
                    'kode_anak'  => (string) $aset->kode_akun_akum,
                    'posisi'     => 'K',
                    'nilai'      => $bebanBulanIni,
                    'keterangan' => sprintf('Akum. Penyusutan %s (%02d/%04d)', $aset->nama_aset, $bulan, $tahun),
                ],
            ];

            $this->jurnalService->postingManual($header, $baris, $idEntitas);

            $aset->akum_penyusutan = $akumSekarang + $bebanBulanIni;
            if (($nilaiPerolehan - (float) $aset->akum_penyusutan) <= $nilaiResidu) {
                $aset->status = 'habis_susut';
            }
            $aset->save();

            $hasil['diproses']++;
            $hasil['total_nilai'] += $bebanBulanIni;
        }

        return $hasil;
    }

    /**
     * Lengkapi seluruh penyusutan bulanan yang terlewat sejak bulan perolehan aset paling awal
     * sampai periode target (tahunSampai, bulanSampai).
     *
     * Aman dipanggil setiap hari/bulan karena setiap periode bersifat idempoten.
     *
     * @return array{diproses: int, dilewati: int, total_nilai: float, jumlah_periode: int}
     */
    public function prosesCatchUpSampai(int $idEntitas, int $tahunSampai, int $bulanSampai, ?int $tahunMulaiMin = null): array
    {
        $ringkasan = [
            'diproses'       => 0,
            'dilewati'       => 0,
            'total_nilai'    => 0.0,
            'jumlah_periode' => 0,
        ];

        $tglPalingAwal = AsetTetap::withoutGlobalScope(EntitasScope::class)
            ->where('id_entitas', $idEntitas)
            ->whereIn('status', ['aktif', 'AKTIF'])
            ->where('umur_bulan', '>', 0)
            ->whereRaw('LOWER(kategori) != ?', ['tanah'])
            ->whereRaw('(nilai_perolehan - akum_penyusutan) > nilai_residu')
            ->min('tgl_perolehan');

        if (! $tglPalingAwal) {
            return $ringkasan;
        }

        $mulai  = Carbon::parse($tglPalingAwal)->startOfMonth();
        $sampai = Carbon::create($tahunSampai, $bulanSampai, 1)->startOfMonth();

        if ($tahunMulaiMin !== null) {
            $batasBawah = Carbon::create($tahunMulaiMin, 1, 1)->startOfMonth();
            if ($mulai->lt($batasBawah)) {
                $mulai = $batasBawah;
            }
        }

        if ($mulai->gt($sampai)) {
            return $ringkasan;
        }

        $cursor = $mulai->copy();
        while ($cursor->lte($sampai)) {
            $res = $this->prosesPeriode($idEntitas, $cursor->year, $cursor->month);
            $ringkasan['diproses']    += $res['diproses'];
            $ringkasan['dilewati']    += $res['dilewati'];
            $ringkasan['total_nilai'] += $res['total_nilai'];
            $ringkasan['jumlah_periode']++;

            $cursor->addMonth();
        }

        return $ringkasan;
    }

    /**
     * Proses penyusutan seluruh bulan (Januari s.d. Desember) dalam satu tahun buku.
     * Dipakai sebagai pengaman otomatis tepat sebelum Tutup Buku akhir tahun.
     *
     * @return array{diproses: int, dilewati: int, total_nilai: float, jumlah_periode: int}
     */
    public function prosesTahun(int $idEntitas, int $tahun): array
    {
        return $this->prosesCatchUpSampai($idEntitas, $tahun, 12, $tahun);
    }

    private function sudahDisusutkanPadaPeriode(
        int $idEntitas,
        int $idAset,
        int $tahun,
        int $bulan,
        string $nota,
        string $sourceType,
        bool $isSqlite,
    ): bool {
        if ($isSqlite) {
            return DB::table('jurnal_header')
                ->where('id_entitas', $idEntitas)
                ->where('periode_tahun', $tahun)
                ->where('periode_bulan', $bulan)
                ->where('kode_transaksi', 'PNY')
                ->where('source_id', $idAset)
                ->whereIn('source_type', [$sourceType, 'ASET_TETAP'])
                ->where('status', 'POSTED')
                ->exists();
        }

        return DB::connection('akuntansi')->table('jurnal')
            ->where('nota', $nota)
            ->exists();
    }

    private function akunValidDiTenant(string $kodeBiaya, string $kodeAkum): bool
    {
        $jumlah = DB::connection('akuntansi')->table('master_coa')
            ->whereIn('kode_anak', [$kodeBiaya, $kodeAkum])
            ->where('is_transaction', 'T')
            ->where('is_active', 1)
            ->count();

        return $jumlah === 2;
    }
}
