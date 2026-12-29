<?php

namespace App\Http\Controllers\Keuangan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Keuangan\StoreKasTransaksiRequest;
use App\Models\Keuangan\KasTransaksi;
use App\Models\Master\KasBank;
use App\Models\Akuntansi\Coa;
use App\Services\Finance\JurnalService;
use App\Services\Finance\PenyusutanAsetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class KasTransaksiController extends Controller
{
    public function index(Request $request): View
    {
        $idEntitas = app('entitas_aktif');

        // Ambil list semua Kas/Bank yang aktif
        $kasBanks = KasBank::when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))
            ->where('is_active', 1)
            ->get();

        // Baca saldo langsung dari buku_besar tenant (pre-calculated, TANPA SUM / v_saldo_berjalan)
        $saldoMap = $idEntitas
            ? \App\Services\TenantAkuntansiService::getSaldoAkun(
                (int) $idEntitas,
                $kasBanks->pluck('kode_akun')->filter()->unique()->values()->all()
            )
            : [];

        $saldoKas = collect($saldoMap)->map(fn (float $saldo, string $kode) => (object) [
            'kode_anak'   => $kode,
            'total_saldo' => $saldo,
        ]);

        // Siapkan data items untuk tabel riwayat
        $query = KasTransaksi::with(['kasBank'])->when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas));

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('kode_trx', 'like', "%{$search}%")
                  ->orWhere('keterangan', 'like', "%{$search}%");
            });
        }

        $items = $query->latest('id_kas_trx')->paginate(15)->withQueryString();

        return view('keuangan.kas-transaksi.index', compact('items', 'kasBanks', 'saldoKas'));
    }

    public function create(): View
    {
        $idEntitas = app('entitas_aktif');
        $kasBanks = KasBank::when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))->where('is_active', 1)->get();
        // Ambil akun untuk lawan (selain header dan grup kas)
        $akunLawan = Coa::where('is_transaction', 'T')
            ->where('is_active', 1)
            ->orderBy('kode_anak')
            ->get();

        return view('keuangan.kas-transaksi.create', compact('kasBanks', 'akunLawan'));
    }

    public function store(StoreKasTransaksiRequest $request, JurnalService $jurnalService, PenyusutanAsetService $penyusutanService): RedirectResponse|JsonResponse
    {
        $idEntitas = app('entitas_aktif');
        $validated = $request->validated();
        
        $jenis = $validated['jenis'];
        $nilai = (float) $validated['nilai'];
        
        // Dapatkan objek kas bank
        $kasBank = KasBank::findOrFail($validated['id_kas_bank']);
        
        // Buat record KasTransaksi
        $kasTrx = new KasTransaksi();
        $kasTrx->id_entitas = $idEntitas;
        $kasTrx->tanggal = $validated['tanggal'];
        $kasTrx->jenis = $jenis;
        $kasTrx->id_kas_bank = $kasBank->id_kas_bank;
        $kasTrx->nilai = $nilai;
        $kasTrx->keterangan = $validated['keterangan'];
        $kasTrx->created_by = auth()->id();
        
        // Siapkan baris jurnal
        $baris = [];
        $kodeTrxPrefix = '';

        if ($jenis === 'masuk') {
            $kodeTrxPrefix = 'KSM';
            $kasTrx->kode_akun_lawan = $validated['kode_akun_lawan'];
            
            // Kas bertambah (D), Akun lawan bertambah (K)
            $baris[] = ['kode_anak' => $kasBank->kode_akun, 'posisi' => 'D', 'nilai' => $nilai];
            $baris[] = ['kode_anak' => $validated['kode_akun_lawan'], 'posisi' => 'K', 'nilai' => $nilai];
            
        } elseif ($jenis === 'keluar') {
            $kodeTrxPrefix = 'KSK';
            $kasTrx->kode_akun_lawan = $validated['kode_akun_lawan'];
            
            // Kas berkurang (K), Akun lawan bertambah (D - contoh: biaya)
            $baris[] = ['kode_anak' => $kasBank->kode_akun, 'posisi' => 'K', 'nilai' => $nilai];
            $baris[] = ['kode_anak' => $validated['kode_akun_lawan'], 'posisi' => 'D', 'nilai' => $nilai];
            
        } elseif ($jenis === 'mutasi_antar_kas') {
            $kodeTrxPrefix = 'MTK';
            $kasBankTujuan = KasBank::findOrFail($validated['id_kas_bank_tujuan']);
            $kasTrx->id_kas_bank_tujuan = $kasBankTujuan->id_kas_bank;
            
            // Kas Asal berkurang (K), Kas Tujuan bertambah (D)
            $baris[] = ['kode_anak' => $kasBank->kode_akun, 'posisi' => 'K', 'nilai' => $nilai];
            $baris[] = ['kode_anak' => $kasBankTujuan->kode_akun, 'posisi' => 'D', 'nilai' => $nilai];
        }

        // Generate kode_trx
        $countTrx = KasTransaksi::when($idEntitas, fn($q) => $q->where('id_entitas', $idEntitas))
            ->whereMonth('tanggal', date('m', strtotime($validated['tanggal'])))
            ->whereYear('tanggal', date('Y', strtotime($validated['tanggal'])))
            ->where('kode_trx', 'like', $kodeTrxPrefix . '%')
            ->count();
            
        $kasTrx->kode_trx = sprintf('%s-%s-%04d', $kodeTrxPrefix, date('Ym', strtotime($validated['tanggal'])), $countTrx + 1);

        try {
            DB::beginTransaction();
            
            // Simpan transaksi di DB utama
            $kasTrx->save();

            // Jika Kas Keluar untuk pembelian Aset Tetap (1211/1213/1214/1216), daftarkan dulu
            // ke Kartu Aset Tetap SEBELUM posting ke DB akuntansi agar tidak ada jurnal yatim bila gagal.
            $jumlahAsetTerdaftar = 0;
            if ($jenis === 'keluar' && ! empty($validated['kode_akun_lawan'])) {
                $jumlahAsetTerdaftar = $penyusutanService->daftarkanDariTransaksi(
                    (int) $idEntitas,
                    (string) $kasTrx->kode_trx,
                    $kasTrx->tanggal->toDateString(),
                    (string) $kasTrx->keterangan,
                    [[
                        'kode_anak'    => (string) $validated['kode_akun_lawan'],
                        'posisi'       => 'D',
                        'nilai'        => $nilai,
                        'keterangan'   => (string) $kasTrx->keterangan,
                        'umur_bulan'   => $validated['umur_bulan'] ?? 0,
                        'nilai_residu' => $validated['nilai_residu'] ?? 0,
                    ]]
                );
            }

            // Posting Jurnal
            $headerJurnal = [
                'tanggal_jurnal' => $kasTrx->tanggal->toDateString(),
                'jenis_jurnal' => 'MANUAL',
                'kode_transaksi' => $kodeTrxPrefix,
                'nomor_nota' => $kasTrx->kode_trx,
                'keterangan' => $kasTrx->keterangan,
            ];

            $jurnal = $jurnalService->postingManual($headerJurnal, $baris);

            // Update status posting
            $kasTrx->id_jurnal = $jurnal->id_jurnal;
            $kasTrx->status_posting = 'T';
            $kasTrx->save();

            DB::commit();
            $infoAset = $jumlahAsetTerdaftar > 0
                ? ' Aset tetap otomatis tercatat di Kartu Aset Tetap.'
                : '';
            $pesan = "Transaksi kas ({$kasTrx->kode_trx}) berhasil disimpan & diposting ke Buku Besar.{$infoAset}";

            if ($request->expectsJson()) {
                return response()->json([
                    'success'  => true,
                    'message'  => $pesan,
                    'kode_trx' => $kasTrx->kode_trx,
                ]);
            }

            return redirect()->route('keuangan.kas-transaksi.index')->with('success', $pesan);
            
        } catch (\Exception $e) {
            DB::rollBack();
            $errMsg = 'Gagal memposting transaksi: ' . $e->getMessage();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errMsg,
                ], 422);
            }

            return back()->withInput()->with('error', $errMsg);
        }
    }
}



