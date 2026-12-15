<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AkuntansiV2Controller extends Controller
{
    /**
     * Helper untuk validasi API Key dari Header X-API-KEY (tidak menerima lewat query URL).
     */
    protected function authenticateEntity(Request $request): ?object
    {
        $apiKey = trim((string) $request->header('X-API-KEY', ''));

        if ($apiKey === '' || strlen($apiKey) < 16) {
            return null;
        }

        $entitas = \App\Models\Tenant\Entitas::where('api_key', $apiKey)
            ->where('is_active', 1)
            ->first();

        if (! $entitas || ! is_string($entitas->api_key) || ! hash_equals($entitas->api_key, $apiKey)) {
            return null;
        }

        \App\Services\TenantAkuntansiService::switchToTenant($entitas);

        return $entitas;
    }

    /**
     * POST /api/v1/akuntansi/transaksi
     * Menerima payload transaksi dari Kasir (POS) atau Gudang,
     * menerjemahkannya ke baris jurnal, dan mempostingnya via Stored Procedure.
     */
    public function catatTransaksi(Request $request): JsonResponse
    {
        $entitas = $this->authenticateEntity($request);
        if (!$entitas) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Autentikasi gagal: Header X-API-KEY tidak valid atau entitas tidak aktif.',
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'kode_transaksi' => 'required|string|max:10',
            'nomor_nota'     => 'required|string|max:50',
            'tanggal'        => 'required|string',
            'keterangan'     => 'nullable|string|max:255',
            'variables'      => 'required|array',
            'auto_post'      => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $kodeTransaksi = strtoupper(trim($request->input('kode_transaksi')));
        $nomorNota     = trim($request->input('nomor_nota'));
        $keterangan    = $request->input('keterangan', "Transaksi {$kodeTransaksi} - {$nomorNota}");
        $variables     = $request->input('variables');
        $autoPost      = $request->boolean('auto_post', true);

        // Format tanggal transaksi
        try {
            $tanggalTransaksi = Carbon::parse($request->input('tanggal'))->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            $tanggalTransaksi = now()->format('Y-m-d H:i:s');
        }

        // Ambil aturan jurnal dari setting_jurnal di database tenant
        $rules = DB::connection('akuntansi')->table('setting_jurnal')
            ->where('jenis_trx', $kodeTransaksi)
            ->orderBy('urut')
            ->get();

        if ($rules->isEmpty()) {
            return response()->json([
                'status'  => 'error',
                'message' => "Jenis transaksi '{$kodeTransaksi}' belum terdaftar di setting_jurnal.",
            ], 404);
        }

        // Cek apakah periode bulan transaksi sudah ditutup di periode_tutup tenant
        $dtTrx = Carbon::parse($tanggalTransaksi);
        $sudahTutup = DB::connection('akuntansi')->table('periode_tutup')
            ->where('tahun_jurnal', $dtTrx->year)
            ->where('bulan_jurnal', $dtTrx->month)
            ->exists();

        if ($sudahTutup) {
            return response()->json([
                'status'  => 'error',
                'message' => "Periode {$dtTrx->format('Y-m')} sudah ditutup di periode_tutup.",
            ], 422);
        }

        $nilaiUtama = (float) (
            $variables['nilai']
            ?? $variables['total_bayar']
            ?? $variables['total_pembelian']
            ?? $variables['total_beli']
            ?? $variables['total_nilai']
            ?? $variables['nilai_rusak']
            ?? $variables['nilai_kerugian']
            ?? $variables['nilai_selisih']
            ?? 0
        );
        $nilaiHpp = (float) ($variables['nilai_hpp'] ?? $variables['total_hpp'] ?? 0);
        $kodeKasOverride = $variables['kode_kas_bank'] ?? null;

        $insertedRows = [];

        DB::connection('akuntansi')->beginTransaction();
        try {
            foreach ($rules as $rule) {
                $kodeAnak = $rule->kode_anak;
                $coa = DB::connection('akuntansi')->table('master_coa')->where('kode_anak', $kodeAnak)->first();

                // Jika kasir mengirim kode_kas_bank spesifik & akun setting adalah kas/bank, ganti dengan pilihan kasir
                if ($kodeKasOverride && $coa && in_array($coa->kode_induk, ['111', '1112'], true)) {
                    $coaOverride = DB::connection('akuntansi')->table('master_coa')->where('kode_anak', $kodeKasOverride)->first();
                    if ($coaOverride) {
                        $kodeAnak = $coaOverride->kode_anak;
                        $coa = $coaOverride;
                    }
                }

                $kodeInduk = $coa ? $coa->kode_induk : null;
                $nominal = ($rule->nilai === 'HPP') ? $nilaiHpp : $nilaiUtama;

                if ($nominal <= 0) {
                    continue;
                }

                $debet  = ($rule->sisi === 'D') ? $nominal : 0.00;
                $kredit = ($rule->sisi === 'K') ? $nominal : 0.00;

                $idJurnal = DB::connection('akuntansi')->table('jurnal')->insertGetId([
                    'id_entitas'        => $entitas->id_entitas,
                    'nota'              => $nomorNota,
                    'keterangan'        => $keterangan,
                    'tanggal_transaksi' => $tanggalTransaksi,
                    'kode_induk'        => $kodeInduk,
                    'kode_anak'         => $kodeAnak,
                    'debet'             => $debet,
                    'kredit'            => $kredit,
                    'saldo'             => 0.00,
                    'status_posting'    => 0,
                    'sumber'            => 'TRX',
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);

                $insertedRows[] = [
                    'id_jurnal' => $idJurnal,
                    'kode_anak' => $kodeAnak,
                    'nama_akun' => $coa ? $coa->nama_rekening : '',
                    'posisi'    => $rule->sisi,
                    'debet'     => $debet,
                    'kredit'    => $kredit,
                ];
            }

            // Jika auto_post = true, panggil Stored Procedure untuk langsung posting & rollup
            if ($autoPost && count($insertedRows) > 0) {
                DB::connection('akuntansi')->statement('CALL sp_posting_jurnal_v2(?, ?)', [$entitas->id_entitas, $nomorNota]);
            }

            DB::connection('akuntansi')->commit();

            return response()->json([
                'status'       => 'success',
                'message'      => $autoPost ? 'Transaksi berhasil dicatat dan langsung diposting via SP!' : 'Transaksi berhasil dicatat ke antrean jurnal.',
                'entitas'      => $entitas->nama_entitas,
                'nomor_nota'   => $nomorNota,
                'posted'       => $autoPost,
                'baris_jurnal' => $insertedRows,
            ], 201);

        } catch (\Exception $e) {
            DB::connection('akuntansi')->rollBack();
            Log::error('API AkuntansiV2 catatTransaksi gagal', [
                'id_entitas' => $entitas->id_entitas,
                'nomor_nota' => $nomorNota,
                'error'      => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => config('app.debug')
                    ? 'Gagal memproses transaksi jurnal: ' . $e->getMessage()
                    : 'Gagal memproses transaksi jurnal. Silakan periksa log server.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/akuntansi/posting
     * Menjalankan proses posting Stored Procedure untuk entitas ini.
     */
    public function posting(Request $request): JsonResponse
    {
        $entitas = $this->authenticateEntity($request);
        if (!$entitas) {
            return response()->json(['status' => 'error', 'message' => 'Autentikasi gagal.'], 401);
        }

        $nomorNota = $request->input('nomor_nota');

        try {
            DB::connection('akuntansi')->statement('CALL sp_posting_jurnal_v2(?, ?)', [$entitas->id_entitas, $nomorNota]);

            $totalPosted = DB::connection('akuntansi')->table('jurnal')
                ->where('id_entitas', $entitas->id_entitas)
                ->where('status_posting', 1)
                ->when($nomorNota, fn($q) => $q->where('nota', $nomorNota))
                ->count();

            return response()->json([
                'status'       => 'success',
                'message'      => 'Proses posting berhasil dijalankan via Stored Procedure!',
                'entitas'      => $entitas->nama_entitas,
                'total_posted' => $totalPosted,
            ]);
        } catch (\Exception $e) {
            Log::error('API AkuntansiV2 posting gagal', [
                'id_entitas' => $entitas->id_entitas,
                'nomor_nota' => $nomorNota,
                'error'      => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => config('app.debug')
                    ? 'Gagal menjalankan posting SP: ' . $e->getMessage()
                    : 'Gagal menjalankan posting jurnal. Silakan periksa log server.',
            ], 500);
        }
    }

    /**
     * GET /api/v1/akuntansi/jurnal
     * Melihat riwayat jurnal entitas.
     */
    public function getJurnal(Request $request): JsonResponse
    {
        $entitas = $this->authenticateEntity($request);
        if (!$entitas) {
            return response()->json(['status' => 'error', 'message' => 'Autentikasi gagal.'], 401);
        }

        $query = DB::connection('akuntansi')->table('jurnal as j')
            ->leftJoin('master_coa as c', 'c.kode_anak', '=', 'j.kode_anak')
            ->where('j.id_entitas', $entitas->id_entitas)
            ->select('j.*', 'c.nama_rekening')
            ->orderByDesc('j.tanggal_transaksi')
            ->orderByDesc('j.id_jurnal');

        if ($request->has('nota')) {
            $query->where('j.nota', $request->input('nota'));
        }

        if ($request->has('tanggal')) {
            $query->whereDate('j.tanggal_transaksi', $request->input('tanggal'));
        }

        $jurnal = $query->paginate(30);

        return response()->json([
            'status'  => 'success',
            'entitas' => $entitas->nama_entitas,
            'data'    => $jurnal,
        ]);
    }

    /**
     * GET /api/v1/akuntansi/buku-besar
     * Mengambil laporan Buku Besar bulanan (12 bulan) hasil pre-calculated Stored Procedure.
     */
    public function getBukuBesar(Request $request): JsonResponse
    {
        $entitas = $this->authenticateEntity($request);
        if (!$entitas) {
            return response()->json(['status' => 'error', 'message' => 'Autentikasi gagal.'], 401);
        }

        $tahun = (int) $request->input('tahun', date('Y'));
        $bulan = $request->input('bulan');

        $query = DB::connection('akuntansi')->table('buku_besar as b')
            ->join('master_coa as c', 'c.kode_anak', '=', 'b.kode_anak')
            ->where('b.id_entitas', $entitas->id_entitas)
            ->where('b.tahun_jurnal', $tahun)
            ->select('b.*', 'c.nama_rekening', 'c.posisi_normal', 'c.is_transaction', 'c.kelompok')
            ->orderBy('c.urutan_laporan')
            ->orderBy('b.bulan_jurnal');

        if ($bulan) {
            $query->where('b.bulan_jurnal', (int) $bulan);
        }

        $data = $query->get();

        return response()->json([
            'status'  => 'success',
            'entitas' => $entitas->nama_entitas,
            'tahun'   => $tahun,
            'data'    => $data,
        ]);
    }

    /**
     * GET /api/v1/akuntansi/neraca
     * Mengambil laporan Neraca tahunan langsung dari tabel neraca.
     */
    public function getNeraca(Request $request): JsonResponse
    {
        $entitas = $this->authenticateEntity($request);
        if (!$entitas) {
            return response()->json(['status' => 'error', 'message' => 'Autentikasi gagal.'], 401);
        }

        $tahun = (int) $request->input('tahun', date('Y'));

        $data = DB::connection('akuntansi')->table('neraca as n')
            ->join('master_coa as c', 'c.kode_anak', '=', 'n.kode_anak')
            ->where('n.id_entitas', $entitas->id_entitas)
            ->where('n.tahun_jurnal', $tahun)
            ->select('n.*', 'c.nama_rekening', 'c.posisi_normal', 'c.is_transaction', 'c.kelompok')
            ->orderBy('c.urutan_laporan')
            ->get();

        return response()->json([
            'status'  => 'success',
            'entitas' => $entitas->nama_entitas,
            'tahun'   => $tahun,
            'data'    => $data,
        ]);
    }
}
