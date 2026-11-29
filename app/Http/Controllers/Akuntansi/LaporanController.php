<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Akuntansi\Coa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * LaporanController — Menyajikan 4 laporan keuangan standar V2 (Konsep Dosen):
 *
 *   1. neracaSaldo()  — Trial Balance: semua akun + saldo D/K per bulan dari tabel `buku_besar`
 *   2. bukuBesar()    — Ledger: mutasi per akun dari flat `jurnal` + pre-calculated balance
 *   3. labaRugi()     — Income Statement: Pendapatan − HPP − Biaya = Laba Bersih dari `buku_besar`
 *   4. neraca()       — Balance Sheet: Aset = Kewajiban + Modal dari `buku_besar` / `neraca`
 *
 * Semua bersumber dari tabel flat `jurnal` dan `buku_besar` yang sudah dihitung otomatis oleh
 * MySQL Stored Procedure (sp_posting_jurnal_v2 & sp_input_saldo_awal_v2).
 */
class LaporanController extends Controller
{
    // =========================================================================
    // HELPER — parse filter tahun/bulan dari request
    // =========================================================================

    private function parsePeriode(Request $request): array
    {
        $tahun = (int) $request->query('tahun', date('Y'));
        $bulan = (int) $request->query('bulan', date('n'));
        $bulan = max(1, min(12, $bulan));
        return [$tahun, $bulan];
    }

    private function bulanLabel(int $bulan): string
    {
        $labels = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
            4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September',
            10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return $labels[$bulan] ?? '-';
    }

    // =========================================================================
    // 1. BUKU BESAR (General Ledger)
    // =========================================================================

    /**
     * Tampilkan mutasi per akun: saldo awal → baris transaksi dari flat `jurnal` → saldo akhir.
     * Saldo berjalan sudah tersimpan fisik per baris di tabel `jurnal`.
     */
    public function bukuBesar(Request $request): View
    {
        $idEntitas = app('entitas_aktif');
        [$tahun, $bulan] = $this->parsePeriode($request);

        if ($idEntitas) {
            \App\Services\TenantAkuntansiService::pastikanTahunTersedia((int) $idEntitas, $tahun);
        }
        $kodeAnak = $request->query('kode_anak', '');

        // Dropdown akun
        $akunList = Coa::where('is_transaction', 'T')
            ->where('is_active', true)
            ->where('kode_anak', '<>', '0')
            ->orderBy('urutan_laporan')
            ->orderBy('kode_anak')
            ->get(['kode_anak', 'nama_rekening', 'kelompok', 'posisi_normal'])
            ->map(function ($akun) use ($idEntitas) {
                $bankMap = Coa::bankMapForEntitas($idEntitas);
                if (isset($bankMap[$akun->kode_anak])) {
                    $akun->nama_rekening = $bankMap[$akun->kode_anak]->nama;
                }
                return $akun;
            });

        // Default otomatis pilih akun pertama (1111 — Kas) agar halaman langsung menampilkan data
        if ($kodeAnak === '' && $akunList->isNotEmpty()) {
            $kodeAnak = (string) ($akunList->firstWhere('kode_anak', '1111')?->kode_anak ?? $akunList->first()->kode_anak);
        }

        $mutasi        = collect();
        $saldoAwal     = 0.0;
        $totalDebet    = 0.0;
        $totalKredit   = 0.0;
        $saldoAkhir    = 0.0;
        $adaBukuBesar  = false;
        $akunDipilih   = null;

        if ($kodeAnak) {
            $connAcc = DB::connection('akuntansi');
            $akunDipilih = $akunList->firstWhere('kode_anak', $kodeAnak);

            // Cek apakah periode bulan/tahun ini sudah dibentuk di buku_besar
            $bbRow = $connAcc->table('buku_besar')
                ->where('tahun_jurnal', $tahun)
                ->where('bulan_jurnal', $bulan)
                ->where('kode_anak', $kodeAnak)
                ->first();

            $adaBukuBesar = $bbRow !== null;

            // 1. Saldo Awal bulan ini: dari buku_besar.saldo - mutasi bulan ini (sesuai latih dosen)
            //    atau dari baris SA-YYYYMM di jurnal
            if ($bbRow) {
                $totalDebet  = (float) $bbRow->debet;
                $totalKredit = (float) $bbRow->kredit;
                $saldoAkhir  = (float) $bbRow->saldo;
                $mutasiBulan = $akunDipilih?->posisi_normal === 'D'
                    ? ($totalDebet - $totalKredit)
                    : ($totalKredit - $totalDebet);
                $saldoAwal = $saldoAkhir - $mutasiBulan;
            } else {
                $saBulanIni = $connAcc->table('jurnal')
                    ->where('sumber', 'SA')
                    ->where('kode_anak', $kodeAnak)
                    ->whereYear('tanggal_transaksi', $tahun)
                    ->whereMonth('tanggal_transaksi', $bulan)
                    ->orderBy('id_jurnal')
                    ->first();

                if ($saBulanIni) {
                    $saldoAwal = (float) $saBulanIni->saldo;
                } elseif ($bulan > 1) {
                    $saldoAwal = (float) ($connAcc->table('buku_besar')
                        ->where('tahun_jurnal', $tahun)
                        ->where('bulan_jurnal', $bulan - 1)
                        ->where('kode_anak', $kodeAnak)
                        ->value('saldo') ?? 0);
                }
            }

            // 2. Ambil mutasi bulan ini dari flat jurnal (selain baris SA pembuka bulan)
            $mutasi = $connAcc->table('jurnal')
                ->where('kode_anak', $kodeAnak)
                ->where('status_posting', 1)
                ->where('sumber', '<>', 'SA')
                ->whereYear('tanggal_transaksi', $tahun)
                ->whereMonth('tanggal_transaksi', $bulan)
                ->orderBy('tanggal_transaksi')
                ->orderBy('id_jurnal')
                ->select([
                    'id_jurnal',
                    'tanggal_transaksi as tanggal_jurnal',
                    'nota as no_jurnal',
                    'sumber as kode_transaksi',
                    DB::raw("COALESCE(NULLIF(keterangan, ''), CONCAT('Transaksi #', nota)) as keterangan"),
                    'debet',
                    'kredit',
                    'saldo as saldo_berjalan',
                ])
                ->get();

            if (! $bbRow) {
                $saldoAkhir = (float) ($mutasi->last()->saldo_berjalan ?? $saldoAwal);
            }
        }

        return view('akuntansi.laporan.buku-besar', compact(
            'akunList', 'kodeAnak', 'akunDipilih',
            'mutasi', 'saldoAwal', 'totalDebet', 'totalKredit', 'saldoAkhir', 'adaBukuBesar', 'tahun', 'bulan'
        ));
    }

    // =========================================================================
    // 3. LABA / RUGI (Income Statement)
    // =========================================================================

    /**
     * Tampilkan Pendapatan − HPP − Biaya = Laba Bersih untuk periode bulan terpilih.
     * Sumber data: SUM(debet & kredit) dari tabel `buku_besar`.
     */
    public function labaRugi(Request $request): View
    {
        $idEntitas    = app('entitas_aktif');
        $tahun        = (int) $request->query('tahun', date('Y'));
        $bulanDari    = (int) $request->query('bulan_dari', 1);
        $bulanSampai  = (int) $request->query('bulan_sampai', (int) date('n'));

        if ($idEntitas) {
            \App\Services\TenantAkuntansiService::pastikanTahunTersedia((int) $idEntitas, $tahun);
        }
        $bulanDari    = max(1, min(12, $bulanDari));
        $bulanSampai  = max($bulanDari, min(12, $bulanSampai));

        $rows = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->whereBetween('b.bulan_jurnal', [$bulanDari, $bulanSampai])
            ->whereIn('c.kelompok', ['Pendapatan', 'HPP', 'Biaya'])
            ->where('c.is_transaction', 'T')
            ->groupBy('b.kode_anak', 'c.nama_rekening', 'c.kelompok', 'c.posisi_normal', 'c.urutan_laporan')
            ->orderBy('c.urutan_laporan')
            ->select([
                'b.kode_anak',
                'c.nama_rekening',
                'c.kelompok',
                'c.posisi_normal',
                DB::raw('SUM(b.debet)  as mutasi_debet'),
                DB::raw('SUM(b.kredit) as mutasi_kredit'),
            ])
            ->get()
            ->map(function ($row) use ($idEntitas) {
                $bankMap = Coa::bankMapForEntitas($idEntitas);
                if (isset($bankMap[$row->kode_anak])) {
                    $row->nama_rekening = $bankMap[$row->kode_anak]->nama;
                }
                if ($row->kelompok === 'Pendapatan') {
                    $row->nilai = ($row->posisi_normal === 'K')
                        ? (float) $row->mutasi_kredit - (float) $row->mutasi_debet
                        : (float) $row->mutasi_debet  - (float) $row->mutasi_kredit;
                } else {
                    // HPP & Biaya
                    $row->nilai = ($row->posisi_normal === 'D')
                        ? (float) $row->mutasi_debet  - (float) $row->mutasi_kredit
                        : (float) $row->mutasi_kredit - (float) $row->mutasi_debet;
                }
                return $row;
            });

        $pendapatan     = $rows->where('kelompok', 'Pendapatan');
        $hpp            = $rows->where('kelompok', 'HPP');
        $biaya          = $rows->where('kelompok', 'Biaya');
        $nonOperasional = collect();

        $totalPendapatan = $pendapatan->sum('nilai');
        $totalHPP        = $hpp->sum('nilai');
        $labaKotor       = $totalPendapatan - $totalHPP;
        $totalBiaya      = $biaya->sum('nilai');
        $labaOperasi     = $labaKotor - $totalBiaya;
        $netNonOp        = 0;
        $labaBersih      = $labaOperasi;

        return view('akuntansi.laporan.laba-rugi', compact(
            'pendapatan', 'hpp', 'biaya', 'nonOperasional',
            'totalPendapatan', 'totalHPP', 'labaKotor',
            'totalBiaya', 'labaOperasi', 'netNonOp', 'labaBersih',
            'tahun', 'bulanDari', 'bulanSampai'
        ));
    }

    public function exportLabaRugiCsv(Request $request)
    {
        $idEntitas   = app('entitas_aktif');
        $tahun       = (int) $request->query('tahun', date('Y'));
        $bulanDari   = max(1, min(12, (int) $request->query('bulan_dari', 1)));
        $bulanSampai = max(1, min(12, (int) $request->query('bulan_sampai', date('n'))));

        $rows = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->whereBetween('b.bulan_jurnal', [$bulanDari, $bulanSampai])
            ->whereIn('c.kelompok', ['Pendapatan', 'HPP', 'Biaya'])
            ->where('c.is_transaction', 'T')
            ->groupBy('b.kode_anak', 'c.nama_rekening', 'c.kelompok', 'c.posisi_normal', 'c.urutan_laporan')
            ->select([
                'b.kode_anak',
                'c.nama_rekening',
                'c.kelompok',
                'c.posisi_normal',
                DB::raw('SUM(b.debet)  as sum_debet'),
                DB::raw('SUM(b.kredit) as sum_kredit'),
            ])
            ->orderBy('c.urutan_laporan')
            ->orderBy('b.kode_anak')
            ->get()
            ->map(function ($row) {
                if ($row->kelompok === 'Pendapatan') {
                    $row->nilai = ($row->posisi_normal === 'K')
                        ? (float) $row->sum_kredit - (float) $row->sum_debet
                        : (float) $row->sum_debet  - (float) $row->sum_kredit;
                } else {
                    $row->nilai = ($row->posisi_normal === 'D')
                        ? (float) $row->sum_debet  - (float) $row->sum_kredit
                        : (float) $row->sum_kredit - (float) $row->sum_debet;
                }
                return $row;
            });

        $pendapatan      = $rows->where('kelompok', 'Pendapatan');
        $hpp             = $rows->where('kelompok', 'HPP');
        $biaya           = $rows->where('kelompok', 'Biaya');
        $nonOperasional  = collect();

        $totalPendapatan = $pendapatan->sum('nilai');
        $totalHPP        = $hpp->sum('nilai');
        $labaKotor       = $totalPendapatan - $totalHPP;
        $totalBiaya      = $biaya->sum('nilai');
        $labaOperasi     = $labaKotor - $totalBiaya;
        $netNonOp        = 0;
        $labaBersih      = $labaOperasi;

        $filename = "Laba_Rugi_{$tahun}_bln_{$bulanDari}-{$bulanSampai}.csv";

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($pendapatan, $hpp, $biaya, $totalPendapatan, $totalHPP, $labaKotor, $totalBiaya, $labaOperasi, $labaBersih, $tahun, $bulanDari, $bulanSampai) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['LAPORAN LABA / RUGI']);
            fputcsv($handle, ["Periode: Tahun {$tahun} (Bulan {$bulanDari} s.d. {$bulanSampai})"]);
            fputcsv($handle, []);
            fputcsv($handle, ['Uraian Akun', 'Kode Akun', 'Nilai (Rp)']);

            fputcsv($handle, ['PENDAPATAN', '', '']);
            foreach ($pendapatan as $r) {
                fputcsv($handle, [$r->nama_rekening, $r->kode_anak, number_format((float) $r->nilai, 2, '.', '')]);
            }
            fputcsv($handle, ['Total Pendapatan', '', number_format((float) $totalPendapatan, 2, '.', '')]);
            fputcsv($handle, []);

            fputcsv($handle, ['HARGA POKOK PENJUALAN (HPP)', '', '']);
            foreach ($hpp as $r) {
                fputcsv($handle, [$r->nama_rekening, $r->kode_anak, number_format((float) $r->nilai, 2, '.', '')]);
            }
            fputcsv($handle, ['Total HPP', '', number_format((float) $totalHPP, 2, '.', '')]);
            fputcsv($handle, ['LABA KOTOR', '', number_format((float) $labaKotor, 2, '.', '')]);
            fputcsv($handle, []);

            fputcsv($handle, ['BIAYA OPERASIONAL', '', '']);
            foreach ($biaya as $r) {
                fputcsv($handle, [$r->nama_rekening, $r->kode_anak, number_format((float) $r->nilai, 2, '.', '')]);
            }
            fputcsv($handle, ['Total Biaya', '', number_format((float) $totalBiaya, 2, '.', '')]);
            fputcsv($handle, ['LABA OPERASI', '', number_format((float) $labaOperasi, 2, '.', '')]);
            fputcsv($handle, []);
            fputcsv($handle, ['LABA BERSIH', '', number_format((float) $labaBersih, 2, '.', '')]);

            fclose($handle);
        }, 200, $headers);
    }

    // =========================================================================
    // 4. NERACA (Balance Sheet)
    // =========================================================================

    /**
     * Tampilkan posisi Aset = Kewajiban + Modal per akhir bulan yang dipilih.
     * Sumber data: saldo dari tabel `buku_besar` per bulan_jurnal = $bulan.
     */
    public function neraca(Request $request): View
    {
        $idEntitas = app('entitas_aktif');
        [$tahun, $bulan] = $this->parsePeriode($request);

        if ($idEntitas) {
            \App\Services\TenantAkuntansiService::pastikanTahunTersedia((int) $idEntitas, $tahun);
        }

        $allGroups = ['Aktiva', 'Kewajiban', 'Modal', 'Pendapatan', 'HPP', 'Biaya'];

        $rows = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', $bulan)
            ->whereIn('c.kelompok', $allGroups)
            ->where('c.is_transaction', 'T')
            ->orderBy('c.urutan_laporan')
            ->select([
                'b.kode_anak',
                'c.kode_induk',
                'c.nama_rekening',
                'c.kelompok',
                'c.posisi_normal',
                'c.level',
                'c.urutan_laporan',
                'b.saldo',
            ])
            ->get()
            ->map(function ($row) use ($idEntitas) {
                $bankMap = Coa::bankMapForEntitas($idEntitas);
                if (isset($bankMap[$row->kode_anak])) {
                    $row->nama_rekening = $bankMap[$row->kode_anak]->nama;
                }
                // Akun kontra (mis. Akumulasi Penyusutan 1212/1215/1217, Retur/Diskon 4212/4213)
                // tersimpan positif sesuai posisi normalnya di buku_besar, namun mengurangi kelompok induknya.
                $posisiNormalKelompok = match ($row->kelompok) {
                    'Aktiva', 'HPP', 'Biaya' => 'D',
                    default => 'K',
                };
                $saldo = (float) $row->saldo;
                $row->saldo = ($row->posisi_normal !== $posisiNormalKelompok) ? -$saldo : $saldo;
                return $row;
            });

        $aktiva    = $rows->where('kelompok', 'Aktiva');
        $kewajiban = $rows->where('kelompok', 'Kewajiban');
        $modal     = clone $rows->where('kelompok', 'Modal');

        // Hitung Laba/Rugi Tahun Berjalan (Pendapatan - HPP - Biaya)
        $pendapatan = $rows->where('kelompok', 'Pendapatan')->sum('saldo');
        $hpp        = $rows->where('kelompok', 'HPP')->sum('saldo');
        $biaya      = $rows->where('kelompok', 'Biaya')->sum('saldo');
        $labaBersih = $pendapatan - $hpp - $biaya;

        if (abs($labaBersih) > 0.001) {
            $modal->push((object)[
                'kode_anak'     => '32',
                'kode_induk'    => '3',
                'nama_rekening' => 'R/L Tahun Berjalan (SHU)',
                'kelompok'      => 'Modal',
                'posisi_normal' => 'K',
                'level'         => 2,
                'urutan_laporan'=> 9999,
                'saldo'         => $labaBersih,
            ]);
        }

        $totalAktiva    = $aktiva->sum('saldo');
        $totalKewajiban = $kewajiban->sum('saldo');
        $totalModal     = $modal->sum('saldo');
        $totalPassiva   = $totalKewajiban + $totalModal;
        $isBalance      = abs($totalAktiva - $totalPassiva) < 0.01;

        return view('akuntansi.laporan.neraca', compact(
            'aktiva', 'kewajiban', 'modal',
            'totalAktiva', 'totalKewajiban', 'totalModal', 'totalPassiva',
            'isBalance', 'tahun', 'bulan'
        ));
    }

    public function exportNeracaCsv(Request $request)
    {
        $idEntitas = app('entitas_aktif');
        [$tahun, $bulan] = $this->parsePeriode($request);

        if ($idEntitas) {
            \App\Services\TenantAkuntansiService::pastikanTahunTersedia((int) $idEntitas, $tahun);
        }

        $allGroups = ['Aktiva', 'Kewajiban', 'Modal', 'Pendapatan', 'HPP', 'Biaya'];

        $rows = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', $bulan)
            ->whereIn('c.kelompok', $allGroups)
            ->where('c.is_transaction', 'T')
            ->select([
                'b.kode_anak',
                'c.kode_induk',
                'c.nama_rekening',
                'c.kelompok',
                'c.posisi_normal',
                'c.level',
                'c.urutan_laporan',
                'b.saldo',
            ])
            ->get();

        $bankMap = Coa::bankMapForEntitas($idEntitas);
        $rows = $rows->map(function ($row) use ($bankMap) {
            if (isset($bankMap[$row->kode_anak])) {
                $row->nama_rekening = $bankMap[$row->kode_anak]->nama;
            }
            $posisiNormalKelompok = match ($row->kelompok) {
                'Aktiva', 'HPP', 'Biaya' => 'D',
                default => 'K',
            };
            $saldo = (float) $row->saldo;
            $row->saldo = ($row->posisi_normal !== $posisiNormalKelompok) ? -$saldo : $saldo;
            return $row;
        });

        $aktiva    = $rows->where('kelompok', 'Aktiva');
        $kewajiban = $rows->where('kelompok', 'Kewajiban');
        $modal     = clone $rows->where('kelompok', 'Modal');

        $pendapatan = $rows->where('kelompok', 'Pendapatan')->sum('saldo');
        $hpp        = $rows->where('kelompok', 'HPP')->sum('saldo');
        $biaya      = $rows->where('kelompok', 'Biaya')->sum('saldo');
        $labaBersih = $pendapatan - $hpp - $biaya;

        if (abs($labaBersih) > 0.001) {
            $modal->push((object)[
                'kode_anak'     => '32',
                'kode_induk'    => '3',
                'nama_rekening' => 'R/L Tahun Berjalan (SHU)',
                'kelompok'      => 'Modal',
                'saldo'         => $labaBersih,
            ]);
        }

        $totalAktiva    = $aktiva->sum('saldo');
        $totalKewajiban = $kewajiban->sum('saldo');
        $totalModal     = $modal->sum('saldo');
        $totalPassiva   = $totalKewajiban + $totalModal;

        $namaBulan = $this->bulanLabel($bulan);
        $filename  = "Neraca_{$namaBulan}_{$tahun}.csv";

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($aktiva, $kewajiban, $modal, $totalAktiva, $totalKewajiban, $totalModal, $totalPassiva, $namaBulan, $tahun) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['LAPORAN NERACA (BALANCE SHEET)']);
            fputcsv($handle, ["Per: Akhir {$namaBulan} {$tahun}"]);
            fputcsv($handle, []);
            fputcsv($handle, ['Kelompok / Akun', 'Kode Akun', 'Saldo (Rp)']);

            fputcsv($handle, ['AKTIVA / ASET', '', '']);
            foreach ($aktiva as $r) {
                fputcsv($handle, [$r->nama_rekening, $r->kode_anak, number_format((float) $r->saldo, 2, '.', '')]);
            }
            fputcsv($handle, ['TOTAL AKTIVA', '', number_format((float) $totalAktiva, 2, '.', '')]);
            fputcsv($handle, []);

            fputcsv($handle, ['KEWAJIBAN / HUTANG', '', '']);
            foreach ($kewajiban as $r) {
                fputcsv($handle, [$r->nama_rekening, $r->kode_anak, number_format((float) $r->saldo, 2, '.', '')]);
            }
            fputcsv($handle, ['TOTAL KEWAJIBAN', '', number_format((float) $totalKewajiban, 2, '.', '')]);
            fputcsv($handle, []);

            fputcsv($handle, ['MODAL / EKUITAS', '', '']);
            foreach ($modal as $r) {
                fputcsv($handle, [$r->nama_rekening, $r->kode_anak, number_format((float) $r->saldo, 2, '.', '')]);
            }
            fputcsv($handle, ['TOTAL MODAL', '', number_format((float) $totalModal, 2, '.', '')]);
            fputcsv($handle, []);
            fputcsv($handle, ['TOTAL PASSIVA (KEWAJIBAN + MODAL)', '', number_format((float) $totalPassiva, 2, '.', '')]);

            fclose($handle);
        }, 200, $headers);
    }

    // =========================================================================
    // 5. ARUS KAS
    // =========================================================================

    public function arusKas(Request $request): View
    {
        $idEntitas = app('entitas_aktif');
        [$tahun, $bulan] = $this->parsePeriode($request);

        if ($idEntitas) {
            \App\Services\TenantAkuntansiService::pastikanTahunTersedia((int) $idEntitas, $tahun);
        }

        // 1. Dapatkan Laba Bersih Bulan Ini
        $mutasiLR = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', $bulan)
            ->whereIn('c.kelompok', ['Pendapatan', 'HPP', 'Biaya'])
            ->where('c.is_transaction', 'T')
            ->select([
                'c.kelompok',
                'c.posisi_normal',
                DB::raw('SUM(b.debet)  as m_debet'),
                DB::raw('SUM(b.kredit) as m_kredit'),
            ])
            ->groupBy('c.kelompok', 'c.posisi_normal')
            ->get();

        $labaBersih = 0;
        foreach ($mutasiLR as $row) {
            if ($row->kelompok === 'Pendapatan') {
                $labaBersih += ($row->posisi_normal === 'K') ? ($row->m_kredit - $row->m_debet) : ($row->m_debet - $row->m_kredit);
            } else {
                $labaBersih -= ($row->posisi_normal === 'D') ? ($row->m_debet - $row->m_kredit) : ($row->m_kredit - $row->m_debet);
            }
        }

        // 2. Bandingkan Saldo Bulan Ini vs Bulan Lalu untuk pos Neraca
        $prevTahun = ($bulan === 1) ? $tahun - 1 : $tahun;
        $prevBulan = ($bulan === 1) ? 12 : $bulan - 1;

        $saldoSekarang = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', $bulan)
            ->where('c.is_transaction', 'T')
            ->groupBy('b.kode_anak', 'c.posisi_normal')
            ->select('b.kode_anak', 'c.posisi_normal', DB::raw('SUM(b.saldo) as saldo'))
            ->get()->keyBy('kode_anak');

        $saldoLalu = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $prevTahun)
            ->where('b.bulan_jurnal', $prevBulan)
            ->where('c.is_transaction', 'T')
            ->groupBy('b.kode_anak', 'c.posisi_normal')
            ->select('b.kode_anak', 'c.posisi_normal', DB::raw('SUM(b.saldo) as saldo'))
            ->get()->keyBy('kode_anak');

        $delta = function ($kodeAnakList) use ($saldoSekarang, $saldoLalu) {
            $selisih = 0;
            foreach ($kodeAnakList as $kode) {
                $now  = $saldoSekarang->get($kode);
                $past = $saldoLalu->get($kode);
                $valNow  = $now  ? (float) $now->saldo  : 0;
                $valPast = $past ? (float) $past->saldo : 0;
                $selisih += ($valNow - $valPast);
            }
            return $selisih;
        };

        // WAJIB filter is_transaction = 'T' agar akun header/induk tidak dihitung ganda (rollup)
        $semuaCoa = Coa::where('is_transaction', 'T')
            ->where('is_active', true)
            ->get();

        $akunKas            = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '111'))->pluck('kode_anak');
        $akunPiutang        = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '113') || str_contains(strtolower($c->nama_rekening), 'piutang'))->pluck('kode_anak');
        $akunPersediaan     = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '112') && !str_contains(strtolower($c->nama_rekening), 'piutang'))->pluck('kode_anak');
        $akunAsetTetap      = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '12') && $c->posisi_normal === 'D')->pluck('kode_anak');
        $akunAkumPenyusutan = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '12') && $c->posisi_normal === 'K')->pluck('kode_anak');

        $akunHutangLancar  = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '21'))->pluck('kode_anak');
        $akunHutangPanjang = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '22'))->pluck('kode_anak');
        $akunModal         = $semuaCoa->filter(fn($c) => str_starts_with($c->kode_anak, '3') && !str_contains(strtolower($c->nama_rekening), 'laba') && !str_contains(strtolower($c->nama_rekening), 'shu'))->pluck('kode_anak');

        // Arus Kas Operasi
        $penyusutan            = $delta($akunAkumPenyusutan);
        $perubahanPiutang      = -$delta($akunPiutang);
        $perubahanPersediaan   = -$delta($akunPersediaan);
        $perubahanHutangLancar = $delta($akunHutangLancar);

        $arusKasOperasi = $labaBersih + $penyusutan + $perubahanPiutang + $perubahanPersediaan + $perubahanHutangLancar;

        // Arus Kas Investasi
        $perubahanAsetTetap = -$delta($akunAsetTetap);
        $arusKasInvestasi   = $perubahanAsetTetap;

        // Arus Kas Pendanaan
        $perubahanHutangPanjang = $delta($akunHutangPanjang);
        $perubahanModal         = $delta($akunModal);
        $arusKasPendanaan       = $perubahanHutangPanjang + $perubahanModal;

        $netCashFlow = $arusKasOperasi + $arusKasInvestasi + $arusKasPendanaan;

        $kasAwal = 0;
        foreach ($akunKas as $kode) {
            $past = $saldoLalu->get($kode);
            if ($past) {
                $kasAwal += (float) $past->saldo;
            }
        }
        $kasAkhir = $kasAwal + $netCashFlow;

        return view('akuntansi.laporan.arus-kas', compact(
            'tahun', 'bulan',
            'labaBersih', 'penyusutan', 'perubahanPiutang', 'perubahanPersediaan', 'perubahanHutangLancar',
            'arusKasOperasi',
            'perubahanAsetTetap', 'arusKasInvestasi',
            'perubahanHutangPanjang', 'perubahanModal', 'arusKasPendanaan',
            'netCashFlow', 'kasAwal', 'kasAkhir'
        ));
    }
}
