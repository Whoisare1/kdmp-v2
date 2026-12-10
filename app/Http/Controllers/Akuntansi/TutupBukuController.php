<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Services\Finance\PenyusutanAsetService;
use App\Services\TenantAkuntansiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * TutupBukuController — Mengelola penutupan buku akhir tahun (Algoritma 5 Konsep Dosen).
 *
 * Filosofi:
 *   Tidak ada istilah tutup bulan terpisah dalam konsep V2 dosen.
 *   Yang ada adalah TUTUP BUKU yang dilakukan di akhir tahun, namun secara praktis
 *   bisa molor ke awal tahun berikutnya (grace period hingga Maret) tanpa mengganggu
 *   operasional transaksi kasir di tahun baru.
 */
class TutupBukuController extends Controller
{
    public function index(Request $request): View
    {
        // Default: tahun lalu jika saat ini sudah bulan 1-3, atau tahun berjalan
        $defaultTahun = (now()->month <= 3) ? now()->subYear()->year : now()->year;
        $tahun = (int) $request->query('tahun', $defaultTahun);

        $idEntitas = app()->bound('entitas_aktif') ? app('entitas_aktif') : null;
        if ($idEntitas === null) {
            $idEntitas = session('entitas_aktif_pilihan')
                ?? \App\Models\Tenant\Entitas::where('status', 'APPROVED')->value('id_entitas')
                ?? \App\Models\Tenant\Entitas::value('id_entitas');

            if ($idEntitas) {
                app()->bind('entitas_aktif', fn() => $idEntitas);
            }
        }

        if ($idEntitas === null) {
            return view('akuntansi.tutup-buku', [
                'tahun' => $tahun,
                'praKondisi' => [],
                'semuaLulus' => false,
                'isLocked' => false,
                'ringkasan' => ['total_pendapatan' => 0, 'total_hpp' => 0, 'total_biaya' => 0, 'laba_bersih' => 0],
                'message' => 'Harap pilih Entitas terlebih dahulu di pengaturan atas untuk melakukan Tutup Buku.'
            ]);
        }

        TenantAkuntansiService::switchToTenant($idEntitas);

        // Cek status apakah tahun ini sudah ditutup (di tabel periode_tutup atau jurnal penutup TTP-{tahun})
        $isLocked = DB::connection('akuntansi')->table('periode_tutup')
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', 12)
            ->exists()
            || DB::connection('akuntansi')->table('jurnal')
                ->whereIn('nota', ['TTP-' . $tahun, 'TUTUP-' . $tahun])
                ->exists();

        // Ringkasan Laba Rugi dari tabel buku_besar bulan 12 (karena saldo di bln 12 adalah akumulasi tahun berjalan)
        $totalPendapatan = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', 12)
            ->where('c.kelompok', 'Pendapatan')
            ->where('c.is_transaction', 'T')
            ->sum(DB::raw("CASE WHEN c.posisi_normal = 'K' THEN b.saldo ELSE -b.saldo END"));

        $totalHpp = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', 12)
            ->where('c.kelompok', 'HPP')
            ->where('c.is_transaction', 'T')
            ->sum(DB::raw("CASE WHEN c.posisi_normal = 'D' THEN b.saldo ELSE -b.saldo END"));

        $totalBiaya = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->when($idEntitas, fn($q) => $q->where('b.id_entitas', $idEntitas))
            ->where('b.tahun_jurnal', $tahun)
            ->where('b.bulan_jurnal', 12)
            ->where('c.kelompok', 'Biaya')
            ->where('c.is_transaction', 'T')
            ->sum(DB::raw("CASE WHEN c.posisi_normal = 'D' THEN b.saldo ELSE -b.saldo END"));

        $labaBersih = (float) $totalPendapatan - (float) $totalHpp - (float) $totalBiaya;

        $ringkasan = [
            'total_pendapatan' => (float) $totalPendapatan,
            'total_hpp'        => (float) $totalHpp,
            'total_biaya'      => (float) $totalBiaya,
            'laba_bersih'      => $labaBersih,
        ];

        // Cek Pra-Kondisi Tutup Buku
        // 1. Tahun buku belum di-LOCKED
        // 2. Data Buku Besar tahun berjalan tersedia
        $adaBukuBesar = DB::connection('akuntansi')->table('buku_besar')
            ->when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))
            ->where('tahun_jurnal', $tahun)
            ->exists();

        // 3. Keseimbangan Jurnal Flat (Total Debet = Total Kredit)
        $totalDebetJurnal = DB::connection('akuntansi')->table('jurnal')
            ->when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))
            ->whereYear('tanggal_transaksi', $tahun)
            ->sum('debet');
        $totalKreditJurnal = DB::connection('akuntansi')->table('jurnal')
            ->when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))
            ->whereYear('tanggal_transaksi', $tahun)
            ->sum('kredit');

        $isBalance = abs((float) $totalDebetJurnal - (float) $totalKreditJurnal) < 0.01;

        // 4. Rekonsiliasi Piutang Dagang (Buku Besar V2 akun 1132 = Buku Pembantu piutang 1132)
        $saldoBbPiutang = (float) DB::connection('akuntansi')->table('buku_besar')
            ->when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', 12)
            ->where('kode_anak', '1132')
            ->sum('saldo');

        $saldoPembantuPiutang = (float) DB::table('piutang')
            ->where('id_entitas', $idEntitas)
            ->where('kode_akun', '1132')
            ->whereIn('status', ['belum_lunas', 'sebagian'])
            ->whereYear('tanggal', '<=', $tahun)
            ->sum(DB::raw('nilai_awal - nilai_terbayar'));

        $selisihPiutang = abs($saldoBbPiutang - $saldoPembantuPiutang);
        $piutangCocok = $selisihPiutang < 1.0;

        // 5. Rekonsiliasi Hutang Dagang (Buku Besar V2 akun 2111 = Buku Pembantu hutang 2111)
        $saldoBbHutang = (float) DB::connection('akuntansi')->table('buku_besar')
            ->when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', 12)
            ->where('kode_anak', '2111')
            ->sum('saldo');

        $saldoPembantuHutang = (float) DB::table('hutang')
            ->where('id_entitas', $idEntitas)
            ->where('kode_akun', '2111')
            ->whereIn('status', ['belum_lunas', 'sebagian'])
            ->whereYear('tanggal', '<=', $tahun)
            ->sum(DB::raw('nilai_awal - nilai_terbayar'));

        $selisihHutang = abs($saldoBbHutang - $saldoPembantuHutang);
        $hutangCocok = $selisihHutang < 1.0;

        $praKondisi = [
            [
                'no'     => 1,
                'label'  => 'Status Periode Buku Belum Difinalisasi',
                'lulus'  => !$isLocked,
                'detail' => $isLocked
                    ? "Tahun buku {$tahun} sudah pernah di-LOCKED permanen."
                    : "Tahun buku {$tahun} masih terbuka (OPEN) untuk difinalisasi.",
            ],
            [
                'no'     => 2,
                'label'  => 'Distribusi 12 Bulan Buku Besar Tersedia',
                'lulus'  => $adaBukuBesar,
                'detail' => $adaBukuBesar
                    ? "Tabel buku besar 12 bulan tahun {$tahun} sudah siap."
                    : "Saldo awal tahun {$tahun} belum diinput.",
            ],
            [
                'no'     => 3,
                'label'  => 'Keseimbangan Transaksi Jurnal (Debet = Kredit)',
                'lulus'  => $isBalance,
                'detail' => $isBalance
                    ? "Total Debet (Rp " . number_format($totalDebetJurnal, 0, ',', '.') . ") seimbang dengan Total Kredit (Rp " . number_format($totalKreditJurnal, 0, ',', '.') . ")."
                    : "Selisih Debet vs Kredit sebesar Rp " . number_format(abs($totalDebetJurnal - $totalKreditJurnal), 0, ',', '.'),
            ],
            [
                'no'     => 4,
                'label'  => 'Rekonsiliasi Piutang Dagang (1132): Buku Besar = Buku Pembantu',
                'lulus'  => $piutangCocok,
                'detail' => $piutangCocok
                    ? "Cocok: Buku Besar & Buku Pembantu sama-sama Rp " . number_format($saldoBbPiutang, 0, ',', '.') . "."
                    : "Selisih Rp " . number_format($selisihPiutang, 0, ',', '.') . " (Buku Besar: Rp " . number_format($saldoBbPiutang, 0, ',', '.') . " | Buku Pembantu: Rp " . number_format($saldoPembantuPiutang, 0, ',', '.') . ").",
            ],
            [
                'no'     => 5,
                'label'  => 'Rekonsiliasi Hutang Dagang (2111): Buku Besar = Buku Pembantu',
                'lulus'  => $hutangCocok,
                'detail' => $hutangCocok
                    ? "Cocok: Buku Besar & Buku Pembantu sama-sama Rp " . number_format($saldoBbHutang, 0, ',', '.') . "."
                    : "Selisih Rp " . number_format($selisihHutang, 0, ',', '.') . " (Buku Besar: Rp " . number_format($saldoBbHutang, 0, ',', '.') . " | Buku Pembantu: Rp " . number_format($saldoPembantuHutang, 0, ',', '.') . ").",
            ],
        ];

        $semuaLulus = collect($praKondisi)->every(fn($v) => $v['lulus']);

        return view('akuntansi.tutup-buku', compact(
            'tahun', 'praKondisi', 'semuaLulus', 'isLocked', 'ringkasan'
        ));
    }

    public function store(Request $request, PenyusutanAsetService $penyusutanService): RedirectResponse
    {
        $request->validate([
            'tahun'      => ['required', 'integer', 'min:2000', 'max:2099'],
            'konfirmasi' => ['required', 'accepted'],
        ]);

        $tahun = (int) $request->input('tahun');

        $idEntitas = app()->bound('entitas_aktif') ? app('entitas_aktif') : null;
        if ($idEntitas === null) {
            $idEntitas = session('entitas_aktif_pilihan')
                ?? \App\Models\Tenant\Entitas::where('status', 'APPROVED')->value('id_entitas')
                ?? \App\Models\Tenant\Entitas::value('id_entitas');

            if ($idEntitas) {
                app()->bind('entitas_aktif', fn() => $idEntitas);
            }
        }

        if ($idEntitas === null) {
            return back()->with('error', 'Harap pilih Entitas terlebih dahulu untuk melakukan Tutup Buku.');
        }

        TenantAkuntansiService::switchToTenant($idEntitas);

        // Cek apakah sudah pernah ditutup di database tenant
        $sudahLocked = DB::connection('akuntansi')->table('periode_tutup')
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', 12)
            ->exists()
            || DB::connection('akuntansi')->table('jurnal')
                ->whereIn('nota', ['TTP-' . $tahun, 'TUTUP-' . $tahun])
                ->exists();

        if ($sudahLocked) {
            return back()->with('error', "Tahun buku {$tahun} sudah pernah difinalisasi dan tidak dapat diulang.");
        }

        try {
            // Pengaman otomatis: lengkapi penyusutan aset tetap bulan 1..12 yang belum tercatat
            // sebelum jurnal penutup akhir tahun dibuat (idempoten, aman bila cron bulanan sudah jalan).
            $ringkasanSusut = $penyusutanService->prosesTahun((int) $idEntitas, $tahun);

            DB::connection('akuntansi')->transaction(function () use ($idEntitas, $tahun) {
                $conn = DB::connection('akuntansi');
                $notaTutup = 'TTP-' . $tahun;
                $tglTutup = "{$tahun}-12-31 23:59:59";
                $userTutup = Auth::user()?->nama ?? Auth::user()?->email ?? 'system';

                // 1. Pastikan seluruh jurnal tahun ini sudah diposting sebelum ditutup
                $conn->statement('CALL sp_posting_jurnal_v2(?, NULL)', [$idEntitas]);

                // 2. Perpanjang buku_besar & neraca untuk tahun berikutnya (N+1)
                $conn->statement('CALL sp_perpanjang_v2(?, ?)', [$idEntitas, $tahun + 1]);

                // 3. Buat jurnal penutup (sumber = 'TTP') menolkan akun Pendapatan, HPP, & Biaya
                $akunLabaRugi = $conn->table('buku_besar as b')
                    ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
                    ->where('b.tahun_jurnal', $tahun)
                    ->where('b.bulan_jurnal', 12)
                    ->where('c.is_transaction', 'T')
                    ->whereIn('c.kelompok', ['Pendapatan', 'HPP', 'Biaya'])
                    ->where('b.saldo', '<>', 0)
                    ->select('c.kode_induk', 'c.kode_anak', 'c.posisi_normal', 'b.saldo')
                    ->get();

                $selisih = 0.0;
                foreach ($akunLabaRugi as $row) {
                    $saldo = (float) $row->saldo;
                    $debet  = $row->posisi_normal === 'D' ? max(-$saldo, 0.0) : max($saldo, 0.0);
                    $kredit = $row->posisi_normal === 'D' ? max($saldo, 0.0)  : max(-$saldo, 0.0);
                    $selisih += ($debet - $kredit);

                    $conn->table('jurnal')->insert([
                        'id_entitas'        => $idEntitas,
                        'nota'              => $notaTutup,
                        'keterangan'        => "Jurnal Penutup Tahun {$tahun}",
                        'tanggal_transaksi' => $tglTutup,
                        'kode_induk'        => $row->kode_induk,
                        'kode_anak'         => $row->kode_anak,
                        'debet'             => $debet,
                        'kredit'            => $kredit,
                        'saldo'             => 0,
                        'status_posting'    => 0,
                        'sumber'            => 'TTP',
                        'created_at'        => now(),
                        'updated_at'        => now(),
                    ]);
                }

                // 4. Selisih Laba/Rugi ke akun Modal / Laba Ditahan (31)
                if (abs($selisih) > 0.001) {
                    $coaModal = $conn->table('master_coa')->where('kode_anak', '31')->first();
                    if ($coaModal) {
                        $conn->table('jurnal')->insert([
                            'id_entitas'        => $idEntitas,
                            'nota'              => $notaTutup,
                            'keterangan'        => "Jurnal Penutup Laba/Rugi Tahun {$tahun}",
                            'tanggal_transaksi' => $tglTutup,
                            'kode_induk'        => $coaModal->kode_induk,
                            'kode_anak'         => $coaModal->kode_anak,
                            'debet'             => max(-$selisih, 0.0),
                            'kredit'            => max($selisih, 0.0),
                            'saldo'             => 0,
                            'status_posting'    => 0,
                            'sumber'            => 'TTP',
                            'created_at'        => now(),
                            'updated_at'        => now(),
                        ]);
                    }
                }

                // 5. Posting jurnal penutup -> akun Laba/Rugi tahun N+1 otomatis nol
                if ($akunLabaRugi->isNotEmpty()) {
                    $conn->statement('CALL sp_posting_jurnal_v2(?, ?)', [$idEntitas, $notaTutup]);
                }

                // 6. Catat bulan 1..12 di tabel periode_tutup tenant
                for ($bulan = 1; $bulan <= 12; $bulan++) {
                    $conn->table('periode_tutup')->updateOrInsert(
                        ['tahun_jurnal' => $tahun, 'bulan_jurnal' => $bulan],
                        ['tgl_tutup' => now(), 'user_tutup' => $userTutup]
                    );
                }
            });

            $infoSusut = $ringkasanSusut['diproses'] > 0
                ? " ({$ringkasanSusut['diproses']} jurnal penyusutan aset tetap otomatis dilengkapi)."
                : '.';

            return redirect()
                ->route('akuntansi.tutup-buku.index', ['tahun' => $tahun])
                ->with('success', "Tutup Buku tahun {$tahun} berhasil difinalisasi{$infoSusut} Saldo akhir tercatat di Neraca, tahun " . ($tahun + 1) . " siap, dan periode {$tahun} dikunci di periode_tutup.");

        } catch (\Exception $e) {
            return back()->with('error', 'Gagal memproses Tutup Buku: ' . $e->getMessage());
        }
    }
}
