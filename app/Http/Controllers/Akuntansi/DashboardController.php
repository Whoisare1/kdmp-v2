<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Akuntansi\Coa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $idEntitas = app('entitas_aktif');
        $tahun = (int) $request->query('tahun', date('Y'));
        $bulan = max(1, min(12, (int) $request->query('bulan', date('n'))));

        if ($idEntitas) {
            \App\Services\TenantAkuntansiService::pastikanTahunTersedia((int) $idEntitas, $tahun);
        }

        $bulanLabels = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
            4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September',
            10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $namaBulan = $bulanLabels[$bulan] ?? '-';

        $bankMap = Coa::bankMapForEntitas($idEntitas ? (int) $idEntitas : null);

        // 1. Posisi Saldo Akhir per Bulan dari buku_besar
        $saldoRows = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn ($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', $bulan)
            ->where('c.is_transaction', 'T')
            ->select([
                'b.kode_anak',
                'c.kode_induk',
                'c.nama_rekening',
                'c.kelompok',
                'c.posisi_normal',
                'c.urutan_laporan',
                DB::raw('SUM(b.saldo) as saldo'),
            ])
            ->groupBy('b.kode_anak', 'c.kode_induk', 'c.nama_rekening', 'c.kelompok', 'c.posisi_normal', 'c.urutan_laporan')
            ->orderBy('c.urutan_laporan')
            ->orderBy('b.kode_anak')
            ->get()
            ->map(function ($row) use ($bankMap) {
                if (isset($bankMap[$row->kode_anak])) {
                    $row->nama_rekening = $bankMap[$row->kode_anak]->nama;
                }
                $row->saldo = (float) $row->saldo;
                return $row;
            });

        $aktivaRows    = $saldoRows->where('kelompok', 'Aktiva');
        $kewajibanRows = $saldoRows->where('kelompok', 'Kewajiban');
        $modalRows     = $saldoRows->where('kelompok', 'Modal');

        // Akun Kas & Bank (kode 111x)
        $kasBankRows = $aktivaRows->filter(function ($r) {
            return str_starts_with((string) $r->kode_anak, '111')
                || str_contains(strtolower((string) $r->nama_rekening), 'kas')
                || str_contains(strtolower((string) $r->nama_rekening), 'bank');
        })->values();

        // Akun Piutang (hanya rekening yang memang mengandung kata piutang)
        $piutangRows = $aktivaRows->filter(function ($r) {
            return str_contains(strtolower((string) $r->nama_rekening), 'piutang');
        });

        $totalKasBank  = (float) $kasBankRows->sum('saldo');
        $totalPiutang  = (float) $piutangRows->sum('saldo');
        $totalAktiva   = (float) $aktivaRows->sum('saldo');
        $totalKewajiban = (float) $kewajibanRows->sum('saldo');
        $totalModal    = (float) $modalRows->sum('saldo');

        // 2. Laba/Rugi Tahun Berjalan (s.d. bulan dipilih)
        $lrRows = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn ($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->whereBetween('b.bulan_jurnal', [1, $bulan])
            ->whereIn('c.kelompok', ['Pendapatan', 'HPP', 'Biaya'])
            ->where('c.is_transaction', 'T')
            ->groupBy('c.kelompok', 'c.posisi_normal')
            ->select([
                'c.kelompok',
                'c.posisi_normal',
                DB::raw('SUM(b.debet) as sum_debet'),
                DB::raw('SUM(b.kredit) as sum_kredit'),
            ])
            ->get();

        $totalPendapatan = 0.0;
        $totalHpp        = 0.0;
        $totalBiaya      = 0.0;

        foreach ($lrRows as $lr) {
            if ($lr->kelompok === 'Pendapatan') {
                $totalPendapatan += ($lr->posisi_normal === 'K')
                    ? ((float) $lr->sum_kredit - (float) $lr->sum_debet)
                    : ((float) $lr->sum_debet - (float) $lr->sum_kredit);
            } elseif ($lr->kelompok === 'HPP') {
                $totalHpp += ($lr->posisi_normal === 'D')
                    ? ((float) $lr->sum_debet - (float) $lr->sum_kredit)
                    : ((float) $lr->sum_kredit - (float) $lr->sum_debet);
            } elseif ($lr->kelompok === 'Biaya') {
                $totalBiaya += ($lr->posisi_normal === 'D')
                    ? ((float) $lr->sum_debet - (float) $lr->sum_kredit)
                    : ((float) $lr->sum_kredit - (float) $lr->sum_debet);
            }
        }

        $labaBersih   = $totalPendapatan - $totalHpp - $totalBiaya;
        $totalPassiva = $totalKewajiban + $totalModal + $labaBersih;
        $selisihNeraca = $totalAktiva - $totalPassiva;
        $isBalance    = abs($selisihNeraca) < 0.01;

        // 3. Statistik Jurnal & Aktivitas Terbaru (hanya baris transaksi nyata yang memiliki nilai Debet/Kredit > 0)
        $jurnalBase = DB::connection('akuntansi')->table('jurnal')
            ->when($idEntitas, fn ($q) => $q->where('id_entitas', $idEntitas))
            ->where(function ($q) {
                $q->where('debet', '>', 0)->orWhere('kredit', '>', 0);
            });

        $totalPosted   = (clone $jurnalBase)->where('status_posting', true)->count();
        $totalUnposted = (clone $jurnalBase)->where('status_posting', false)->count();
        $jurnalPeriodeCount = (clone $jurnalBase)
            ->whereYear('tanggal_transaksi', $tahun)
            ->whereMonth('tanggal_transaksi', $bulan)
            ->count();

        $recentJurnal = DB::connection('akuntansi')->table('jurnal as j')
            ->leftJoin('master_coa as c', 'c.kode_anak', '=', 'j.kode_anak')
            ->when($idEntitas, fn ($q) => $q->where('j.id_entitas', $idEntitas))
            ->where(function ($q) {
                $q->where('j.debet', '>', 0)->orWhere('j.kredit', '>', 0);
            })
            ->orderByDesc('j.tanggal_transaksi')
            ->orderByDesc('j.id_jurnal')
            ->limit(10)
            ->select([
                'j.id_jurnal',
                'j.nota',
                'j.tanggal_transaksi',
                'j.kode_anak',
                'c.nama_rekening',
                'j.keterangan',
                'j.debet',
                'j.kredit',
                'j.status_posting',
            ])
            ->get()
            ->map(function ($row) use ($bankMap) {
                if (isset($bankMap[$row->kode_anak])) {
                    $row->nama_rekening = $bankMap[$row->kode_anak]->nama;
                }
                return $row;
            });

        $totalCoaAktif = Coa::where('is_active', true)->where('is_transaction', 'T')->count();

        return view('akuntansi.dashboard', compact(
            'tahun',
            'bulan',
            'namaBulan',
            'bulanLabels',
            'totalKasBank',
            'totalPiutang',
            'totalAktiva',
            'totalKewajiban',
            'totalModal',
            'totalPendapatan',
            'totalHpp',
            'totalBiaya',
            'labaBersih',
            'totalPassiva',
            'selisihNeraca',
            'isBalance',
            'kasBankRows',
            'totalPosted',
            'totalUnposted',
            'jurnalPeriodeCount',
            'recentJurnal',
            'totalCoaAktif'
        ));
    }
}
