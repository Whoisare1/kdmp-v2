<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Akuntansi\Coa;
use App\Services\Finance\PenyusutanAsetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SaldoAwalController extends Controller
{
    public function index(Request $request): View
    {
        $idEntitas = app('entitas_aktif');
        $tahun     = (int) $request->query('tahun', date('Y'));

        // Semua akun transaksi aktif untuk dropdown input saldo awal
        $akunList = Coa::where('is_transaction', 'T')
            ->where('is_active', true)
            ->where('kode_anak', '<>', '0')
            ->orderBy('urutan_laporan')
            ->orderBy('kode_anak')
            ->get(['kode_anak', 'nama_rekening', 'kelompok', 'posisi_normal']);

        $saldoTersimpan  = collect();
        $sudahAdaJurnal  = false;
        $totalDebet      = 0;
        $totalKredit     = 0;
        $isBalance       = false;

        $notaSaldoAwalList = ['SA-' . $tahun, 'SA-' . $tahun . '01'];

        // Ambil data saldo awal bulan 1 yang sudah ada di tabel jurnal
        $jurnalPembuka = DB::connection('akuntansi')->table('jurnal as j')
            ->join('master_coa as c', 'c.kode_anak', '=', 'j.kode_anak')
            ->whereIn('j.nota', $notaSaldoAwalList)
            ->when($idEntitas, fn($q) => $q->where('j.id_entitas', $idEntitas))
            ->select([
                'j.id_jurnal',
                'j.kode_anak',
                'c.nama_rekening',
                'c.kelompok',
                'c.posisi_normal',
                'j.debet',
                'j.kredit',
                'j.saldo',
            ])
            ->orderBy('c.urutan_laporan')
            ->get();

        if ($jurnalPembuka->isNotEmpty()) {
            $sudahAdaJurnal = true;
            $saldoTersimpan = $jurnalPembuka;
            $totalDebet     = $saldoTersimpan->sum('debet');
            $totalKredit    = $saldoTersimpan->sum('kredit');
            $isBalance      = abs($totalDebet - $totalKredit) < 0.01;
        }

        return view('akuntansi.saldo-awal', compact(
            'akunList', 'tahun', 'saldoTersimpan',
            'sudahAdaJurnal', 'totalDebet', 'totalKredit', 'isBalance',
            'idEntitas'
        ));
    }

    public function store(Request $request, PenyusutanAsetService $penyusutanService): RedirectResponse
    {
        $idEntitas = app('entitas_aktif');
        if (! $idEntitas) {
            return back()->with('error', 'Pilih Entitas terlebih dahulu sebelum input saldo awal.');
        }

        $validated = $request->validate([
            'tahun'                 => ['required', 'integer', 'min:2000', 'max:2099'],
            'baris'                 => ['required', 'array', 'min:1'],
            'baris.*.kode_anak'     => ['required', 'string'],
            'baris.*.posisi'        => ['required', 'in:D,K'],
            'baris.*.nilai'         => ['required', 'numeric', 'min:0'],
            'baris.*.umur_bulan'    => ['nullable', 'integer', 'min:0'],
            'baris.*.nilai_residu'  => ['nullable', 'numeric', 'min:0'],
        ], [
            'baris.required'           => 'Minimal 1 baris akun harus diisi.',
            'baris.*.kode_anak.exists' => 'Kode akun tidak ditemukan di COA.',
            'baris.*.nilai.min'        => 'Nilai saldo tidak boleh negatif.',
        ]);

        $tahun = (int) $validated['tahun'];

        // Filter baris yang bernilai > 0
        $baris = [];
        foreach ($validated['baris'] as $b) {
            if ((float) $b['nilai'] <= 0) {
                continue;
            }
            $baris[] = [
                'kode_anak'    => $b['kode_anak'],
                'posisi'       => $b['posisi'],
                'nilai'        => (float) $b['nilai'],
                'umur_bulan'   => isset($b['umur_bulan']) && $b['umur_bulan'] !== '' ? (int) $b['umur_bulan'] : null,
                'nilai_residu' => isset($b['nilai_residu']) && $b['nilai_residu'] !== '' ? (float) $b['nilai_residu'] : null,
            ];
        }

        if (empty($baris)) {
            return back()->withInput()->with('error', 'Tidak ada baris saldo yang bernilai > 0.');
        }

        // Validasi balance sebelum posting
        $totalD = array_sum(array_map(fn($b) => $b['posisi'] === 'D' ? $b['nilai'] : 0, $baris));
        $totalK = array_sum(array_map(fn($b) => $b['posisi'] === 'K' ? $b['nilai'] : 0, $baris));

        if (abs($totalD - $totalK) > 0.01) {
            return back()
                ->withInput()
                ->with('error', sprintf(
                    'Jurnal tidak balance: Total Debet Rp %s ≠ Total Kredit Rp %s (selisih Rp %s). Pastikan jumlah sisi Debet sama dengan sisi Kredit.',
                    number_format($totalD, 0, ',', '.'),
                    number_format($totalK, 0, ',', '.'),
                    number_format(abs($totalD - $totalK), 0, ',', '.')
                ));
        }

        try {
            DB::connection('akuntansi')->transaction(function () use ($idEntitas, $tahun, $baris) {
                // 1. Hapus seluruh salinan saldo awal lama untuk tahun ini di tabel jurnal jika ada
                DB::connection('akuntansi')->table('jurnal')
                    ->where('sumber', 'SA')
                    ->whereYear('tanggal_transaksi', $tahun)
                    ->delete();

                // Reset saldo buku_besar & neraca tahun ini sebelum ditulis ulang
                DB::connection('akuntansi')->table('buku_besar')
                    ->where('tahun_jurnal', $tahun)
                    ->delete();
                DB::connection('akuntansi')->table('neraca')
                    ->whereIn('tahun_jurnal', [$tahun - 1, $tahun])
                    ->delete();

                // 2. Inisialisasi ulang buku besar untuk tahun tersebut
                DB::connection('akuntansi')->statement('CALL sp_inisialisasi_buku_besar_v2(?, ?)', [$idEntitas, $tahun]);

                // 3. Masukkan setiap akun via Stored Procedure
                foreach ($baris as $b) {
                    $debet = ($b['posisi'] === 'D') ? $b['nilai'] : 0.00;
                    $kredit = ($b['posisi'] === 'K') ? $b['nilai'] : 0.00;
                    DB::connection('akuntansi')->statement('CALL sp_input_saldo_awal_v2(?, ?, ?, ?, ?, ?)', [
                        $idEntitas,
                        $tahun,
                        $b['kode_anak'],
                        $debet,
                        $kredit,
                        'Saldo Awal Tahun ' . $tahun
                    ]);
                }
            });

            // Sinkronkan akun Aset Tetap (1211/1213/1214/1216) dari Saldo Awal ke Kartu Aset Tetap
            $jumlahAsetTerdaftar = $penyusutanService->sinkronDariSaldoAwal((int) $idEntitas, $tahun, $baris);
            $infoAset = $jumlahAsetTerdaftar > 0
                ? " {$jumlahAsetTerdaftar} aset tetap otomatis tercatat di Kartu Aset Tetap."
                : '';

            return redirect()
                ->route('akuntansi.saldo-awal.index', ['tahun' => $tahun])
                ->with('success', "✅ Saldo awal tahun {$tahun} berhasil disimpan dan didistribusikan ke 12 bulan Buku Besar!{$infoAset}");

        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menyimpan saldo awal: ' . $e->getMessage());
        }
    }
}
