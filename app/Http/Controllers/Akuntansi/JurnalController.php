<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Akuntansi\Coa;
use App\Models\Akuntansi\Jurnal;
use App\Models\Keuangan\Hutang;
use App\Models\Keuangan\KasTransaksi;
use App\Models\Keuangan\Pelunasan;
use App\Models\Keuangan\Piutang;
use App\Models\Master\KasBank;
use App\Services\Finance\GudangJurnalService;
use App\Services\Finance\JurnalService;
use App\Services\Finance\PenyusutanAsetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JurnalController extends Controller
{
    public function index(Request $request): View
    {
        $idEntitas = app('entitas_aktif');
        $tahun     = (int) $request->query('tahun', date('Y'));
        $bulan     = $request->query('bulan');
        $q         = $request->query('q', '');
        $status    = $request->query('status', ''); // 'POSTED', 'UNPOSTED', or ''

        $query = Jurnal::query()
            ->when($idEntitas, fn ($q2) => $q2->where('id_entitas', $idEntitas))
            ->where(function ($q2) {
                $q2->where('debet', '>', 0)->orWhere('kredit', '>', 0);
            })
            ->whereYear('tanggal_transaksi', $tahun)
            ->when($bulan, fn ($q2) => $q2->whereMonth('tanggal_transaksi', (int) $bulan))
            ->when($status === 'POSTED', fn ($q2) => $q2->where('status_posting', 1))
            ->when($status === 'UNPOSTED', fn ($q2) => $q2->where('status_posting', 0))
            ->when($q, function ($q2) use ($q) {
                $q2->where(function ($sub) use ($q) {
                    $sub->where('nota', 'like', "%{$q}%")
                        ->orWhere('keterangan', 'like', "%{$q}%")
                        ->orWhere('kode_anak', 'like', "%{$q}%");
                });
            })
            ->with(['akun', 'entitas'])
            ->orderByDesc('tanggal_transaksi')
            ->orderByDesc('id_jurnal');

        $jurnal = $query->paginate(25)->withQueryString();

        // Summary counts
        $totalPosted   = (clone $query)->where('status_posting', 1)->count();
        $totalUnposted = (clone $query)->where('status_posting', 0)->count();
        $totalDebet    = (clone $query)->sum('debet');
        $totalKredit   = (clone $query)->sum('kredit');

        return view('akuntansi.jurnal.index', compact(
            'jurnal', 'tahun', 'bulan', 'q', 'status',
            'idEntitas', 'totalPosted', 'totalUnposted', 'totalDebet', 'totalKredit'
        ));
    }

    public function show(int|string $id): View
    {
        $jurnal = Jurnal::with(['akun', 'induk', 'entitas'])->findOrFail($id);

        // Ambil baris jurnal lain yang satu nota
        $barisSatuNota = Jurnal::with('akun')
            ->where('id_entitas', $jurnal->id_entitas)
            ->where('nota', $jurnal->nota)
            ->orderBy('id_jurnal')
            ->get();

        // Cek apakah nota ini sudah pernah dibuatkan jurnal pembaliknya (nota REV-{nota})
        $notaPembalik = $this->formatNotaPembalik((string) $jurnal->nota);
        $jurnalPembalik = Jurnal::where('id_entitas', $jurnal->id_entitas)
            ->where('nota', $notaPembalik)
            ->orderBy('id_jurnal')
            ->first();

        $isPembalik = str_starts_with((string) $jurnal->nota, 'REV-');
        $isSistemTerkunci = str_starts_with((string) $jurnal->nota, 'SA-')
            || str_starts_with((string) $jurnal->nota, 'TTP-')
            || (isset($jurnal->sumber) && $jurnal->sumber !== 'TRX');

        $bisaDibalik = (bool) $jurnal->status_posting
            && ! $isPembalik
            && ! $isSistemTerkunci
            && ! $jurnalPembalik;

        return view('akuntansi.jurnal.show', compact(
            'jurnal',
            'barisSatuNota',
            'jurnalPembalik',
            'isPembalik',
            'isSistemTerkunci',
            'bisaDibalik'
        ));
    }

    /**
     * Buat Jurnal Pembalik (Reversing Entry) atas 1 nota yang sudah POSTED.
     * Menukar seluruh posisi Debet <-> Kredit pada nota baru (REV-{nota}) agar jejak audit tetap utuh.
     */
    public function balik(Request $request, int|string $id, JurnalService $jurnalService, PenyusutanAsetService $penyusutanService): RedirectResponse
    {
        $jurnal = Jurnal::findOrFail($id);
        $idEntitas = (int) ($jurnal->id_entitas ?: app('entitas_aktif'));

        if (! $idEntitas) {
            return redirect()->back()->with('error', 'Entitas aktif tidak ditemukan.');
        }

        $notaAsli = (string) $jurnal->nota;

        if (! $jurnal->status_posting) {
            return redirect()->back()->with('error', "Nota {$notaAsli} belum diposting sehingga belum bisa dibuatkan jurnal pembalik.");
        }

        if (str_starts_with($notaAsli, 'REV-')) {
            return redirect()->back()->with('error', 'Nota ini sudah merupakan Jurnal Pembalik dan tidak dapat dibalik ulang.');
        }

        if (str_starts_with($notaAsli, 'SA-') || str_starts_with($notaAsli, 'TTP-') || (isset($jurnal->sumber) && $jurnal->sumber !== 'TRX')) {
            return redirect()->back()->with('error', 'Jurnal Saldo Awal / Tutup Buku tidak dapat dibalik melalui menu ini.');
        }

        $validated = $request->validate([
            'alasan'           => ['required', 'string', 'min:3', 'max:200'],
            'tanggal_pembalik' => ['required', 'date'],
        ], [
            'alasan.required'           => 'Alasan pembuatan jurnal pembalik wajib diisi.',
            'alasan.min'                => 'Alasan pembalikan minimal 3 karakter.',
            'tanggal_pembalik.required' => 'Tanggal jurnal pembalik wajib diisi.',
        ]);

        \App\Services\TenantAkuntansiService::switchToTenant($idEntitas);

        $notaPembalik = $this->formatNotaPembalik($notaAsli);
        $sudahDibalik = Jurnal::where('id_entitas', $idEntitas)
            ->where('nota', $notaPembalik)
            ->exists();

        if ($sudahDibalik) {
            return redirect()->back()->with('error', "Nota {$notaAsli} sudah pernah dibalik sebelumnya ({$notaPembalik}).");
        }

        $barisAsli = Jurnal::where('id_entitas', $idEntitas)
            ->where('nota', $notaAsli)
            ->orderBy('id_jurnal')
            ->get();

        if ($barisAsli->isEmpty()) {
            return redirect()->back()->with('error', "Baris transaksi untuk nota {$notaAsli} tidak ditemukan.");
        }

        $alasan = trim($validated['alasan']);
        $barisBalik = [];

        foreach ($barisAsli as $row) {
            $debet = (float) $row->debet;
            $kredit = (float) $row->kredit;

            if ($debet > 0) {
                $barisBalik[] = [
                    'kode_anak'  => (string) $row->kode_anak,
                    'posisi'     => 'K', // Debet dibalik menjadi Kredit
                    'nilai'      => $debet,
                    'keterangan' => "Pembalik {$notaAsli}: {$alasan}",
                ];
            } elseif ($kredit > 0) {
                $barisBalik[] = [
                    'kode_anak'  => (string) $row->kode_anak,
                    'posisi'     => 'D', // Kredit dibalik menjadi Debet
                    'nilai'      => $kredit,
                    'keterangan' => "Pembalik {$notaAsli}: {$alasan}",
                ];
            }
        }

        try {
            $jurnalService->postingManual([
                'tanggal_jurnal' => $validated['tanggal_pembalik'],
                'nomor_nota'     => $notaPembalik,
                'kode_transaksi' => 'REV',
                'jenis_jurnal'   => 'PEMBALIK',
                'keterangan'     => "Jurnal Pembalik atas nota {$notaAsli} — {$alasan}",
            ], $barisBalik);

            // Jika nota asli mendaftarkan Aset Tetap, otomatis hentikan penyusutannya (status = dilepas)
            $asetDilepas = $penyusutanService->lepaskanDariNotaBalik($idEntitas, $notaAsli);
            $infoAsetBalik = $asetDilepas > 0
                ? " {$asetDilepas} aset tetap terkait otomatis ditandai dilepas."
                : '';

            // Jika nota asli berasal dari Pelunasan Piutang/Hutang (TPI-/BHU-),
            // kembalikan nilai_terbayar & status pada buku pembantu agar tetap sinkron dengan Buku Besar.
            $pembantuDikembalikan = $this->kembalikanPelunasanDariNotaBalik($idEntitas, $notaAsli, $notaPembalik, $alasan);
            $infoPelunasanBalik = $pembantuDikembalikan > 0
                ? " {$pembantuDikembalikan} catatan piutang/hutang terkait otomatis dikembalikan statusnya."
                : '';

            $barisBaru = Jurnal::where('id_entitas', $idEntitas)
                ->where('nota', $notaPembalik)
                ->orderBy('id_jurnal')
                ->first();

            if ($barisBaru) {
                return redirect()->route('akuntansi.jurnal.show', $barisBaru->id_jurnal)
                    ->with('success', "Jurnal Pembalik ({$notaPembalik}) berhasil dibuat & diposting! Pengaruh nota {$notaAsli} kini sudah dinetralkan.{$infoAsetBalik}{$infoPelunasanBalik}");
            }

            return redirect()->route('akuntansi.jurnal.index')
                ->with('success', "Jurnal Pembalik ({$notaPembalik}) berhasil dibuat & diposting!{$infoAsetBalik}{$infoPelunasanBalik}");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal membuat jurnal pembalik: ' . $e->getMessage());
        }
    }

    private function formatNotaPembalik(string $notaAsli): string
    {
        return substr('REV-' . $notaAsli, 0, 50);
    }

    /**
     * Kembalikan nilai_terbayar & status buku pembantu piutang/hutang jika nota pelunasan dibalik.
     */
    private function kembalikanPelunasanDariNotaBalik(int $idEntitas, string $notaAsli, string $notaPembalik, string $alasan): int
    {
        return DB::transaction(function () use ($idEntitas, $notaAsli, $notaPembalik, $alasan): int {
            $pelunasan = Pelunasan::withoutGlobalScopes()
                ->with('detail')
                ->where('id_entitas', $idEntitas)
                ->where('kode_pelunasan', $notaAsli)
                ->where('status_posting', 'T')
                ->lockForUpdate()
                ->first();

            if (! $pelunasan) {
                return 0;
            }

            $dikembalikan = 0;

            foreach ($pelunasan->detail as $detail) {
                $nilaiBayar = (float) $detail->nilai_bayar;

                if ($detail->id_piutang) {
                    $piutang = Piutang::withoutGlobalScopes()
                        ->where('id_entitas', $idEntitas)
                        ->where('id_piutang', $detail->id_piutang)
                        ->lockForUpdate()
                        ->first();

                    if ($piutang) {
                        $terbayarBaru = max(0.0, round((float) $piutang->nilai_terbayar - $nilaiBayar, 2));
                        $nilaiAwal = (float) $piutang->nilai_awal;
                        $piutang->update([
                            'nilai_terbayar' => $terbayarBaru,
                            'status' => $terbayarBaru >= $nilaiAwal - 0.001
                                ? 'lunas'
                                : ($terbayarBaru > 0.001 ? 'sebagian' : 'belum_lunas'),
                        ]);
                        $dikembalikan++;
                    }
                }

                if ($detail->id_hutang) {
                    $hutang = Hutang::withoutGlobalScopes()
                        ->where('id_entitas', $idEntitas)
                        ->where('id_hutang', $detail->id_hutang)
                        ->lockForUpdate()
                        ->first();

                    if ($hutang) {
                        $terbayarBaru = max(0.0, round((float) $hutang->nilai_terbayar - $nilaiBayar, 2));
                        $nilaiAwal = (float) $hutang->nilai_awal;
                        $hutang->update([
                            'nilai_terbayar' => $terbayarBaru,
                            'status' => $terbayarBaru >= $nilaiAwal - 0.001
                                ? 'lunas'
                                : ($terbayarBaru > 0.001 ? 'sebagian' : 'belum_lunas'),
                        ]);
                        $dikembalikan++;
                    }
                }
            }

            $catatanBaru = trim(($pelunasan->catatan ? $pelunasan->catatan . ' | ' : '') . "Dibalik via {$notaPembalik}: {$alasan}");
            $pelunasan->update([
                'status_posting' => 'F',
                'catatan' => $catatanBaru,
            ]);

            return $dikembalikan;
        });
    }

    /**
     * Simpan Transaksi & Jurnal Manual multi-baris (Kas Masuk, Kas Keluar, Mutasi Kas, atau Jurnal Manual/Penyesuaian).
     * Otomatis memposting baris Debet/Kredit ke Jurnal & Buku Besar, dan mencatat ringkasan ke kas_transaksi
     * jika jenisnya Kas Masuk / Kas Keluar / Mutasi Kas.
     */
    public function store(Request $request, JurnalService $jurnalService, PenyusutanAsetService $penyusutanService): RedirectResponse|JsonResponse
    {
        $idEntitas = app('entitas_aktif');
        if (! $idEntitas) {
            $msg = 'Pilih entitas aktif terlebih dahulu sebelum mencatat transaksi.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect()->back()->with('error', $msg);
        }

        $validated = $request->validate([
            'jenis_transaksi'    => ['nullable', Rule::in(['masuk', 'keluar', 'mutasi_antar_kas', 'jurnal_manual'])],
            'tanggal_jurnal'     => ['required', 'date'],
            'nomor_nota'         => ['nullable', 'string', 'max:60'],
            'is_penyesuaian'     => ['nullable', 'boolean'],
            'keterangan'         => ['required', 'string', 'max:255'],
            'baris'              => ['required', 'array', 'min:2'],
            'baris.*.kode_anak'  => ['required', 'string', 'max:30'],
            'baris.*.debet'         => ['nullable', 'numeric', 'min:0'],
            'baris.*.kredit'        => ['nullable', 'numeric', 'min:0'],
            'baris.*.memo'          => ['nullable', 'string', 'max:200'],
            'baris.*.umur_bulan'    => ['nullable', 'integer', 'min:0'],
            'baris.*.nilai_residu'  => ['nullable', 'numeric', 'min:0'],
        ], [
            'tanggal_jurnal.required'    => 'Tanggal transaksi wajib diisi.',
            'keterangan.required'        => 'Keterangan / memo utama wajib diisi.',
            'baris.min'                  => 'Minimal harus ada 2 baris jurnal (Debet & Kredit).',
            'baris.*.kode_anak.required' => 'Semua baris wajib memilih akun COA.',
        ]);

        $jenisTransaksi = $validated['jenis_transaksi'] ?? 'jurnal_manual';

        \App\Services\TenantAkuntansiService::switchToTenant((int) $idEntitas);

        $barisManual = [];
        $totalDebet = 0.0;
        $totalKredit = 0.0;

        foreach ($validated['baris'] as $idx => $row) {
            $debet = (float) ($row['debet'] ?? 0);
            $kredit = (float) ($row['kredit'] ?? 0);

            if ($debet <= 0 && $kredit <= 0) {
                $msg = 'Baris #' . ($idx + 1) . ' harus memiliki nilai Debet atau Kredit lebih dari 0.';
                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $msg], 422)
                    : redirect()->back()->withInput()->with('error', $msg);
            }

            if ($debet > 0 && $kredit > 0) {
                $msg = 'Baris #' . ($idx + 1) . ' tidak boleh mengisi Debet dan Kredit sekaligus.';
                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $msg], 422)
                    : redirect()->back()->withInput()->with('error', $msg);
            }

            $akunValid = Coa::where('kode_anak', $row['kode_anak'])
                ->where('is_transaction', 'T')
                ->where('is_active', true)
                ->exists();

            if (! $akunValid) {
                $msg = "Akun COA [{$row['kode_anak']}] tidak ditemukan atau bukan akun transaksi aktif.";
                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $msg], 422)
                    : redirect()->back()->withInput()->with('error', $msg);
            }

            $memoBaris = trim((string) ($row['memo'] ?? ''));
            $ketBaris = $memoBaris !== ''
                ? $validated['keterangan'] . ' — ' . $memoBaris
                : $validated['keterangan'];

            $barisManual[] = [
                'kode_anak'    => $row['kode_anak'],
                'posisi'       => $debet > 0 ? 'D' : 'K',
                'nilai'        => $debet > 0 ? $debet : $kredit,
                'keterangan'   => $ketBaris,
                'memo'         => $memoBaris,
                'umur_bulan'   => isset($row['umur_bulan']) && $row['umur_bulan'] !== '' ? (int) $row['umur_bulan'] : 0,
                'nilai_residu' => isset($row['nilai_residu']) && $row['nilai_residu'] !== '' ? (float) $row['nilai_residu'] : 0.0,
            ];

            $totalDebet += $debet;
            $totalKredit += $kredit;
        }

        if (abs($totalDebet - $totalKredit) >= 0.01) {
            $msg = sprintf(
                'Jurnal tidak seimbang! Total Debet (Rp %s) ≠ Total Kredit (Rp %s).',
                number_format($totalDebet, 0, ',', '.'),
                number_format($totalKredit, 0, ',', '.')
            );
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect()->back()->withInput()->with('error', $msg);
        }

        try {
            $hasilSimpan = DB::transaction(function () use ($validated, $jenisTransaksi, $barisManual, $totalDebet, $idEntitas, $request, $jurnalService, $penyusutanService) {
                $isPenyesuaian = $request->boolean('is_penyesuaian');
                $kodeTransaksi = match ($jenisTransaksi) {
                    'masuk'            => 'KSM',
                    'keluar'           => 'KSK',
                    'mutasi_antar_kas' => 'MTK',
                    default            => null,
                };

                $nomorNota = ! empty($validated['nomor_nota']) ? trim((string) $validated['nomor_nota']) : null;

                // Jika transaksi Kas (Masuk/Keluar/Mutasi), buat nomor transaksi KSM/KSK/MTK bila nomor nota kosong
                if ($kodeTransaksi && ! $nomorNota) {
                    $countTrx = KasTransaksi::where('id_entitas', $idEntitas)
                        ->whereMonth('tanggal', date('m', strtotime($validated['tanggal_jurnal'])))
                        ->whereYear('tanggal', date('Y', strtotime($validated['tanggal_jurnal'])))
                        ->where('kode_trx', 'like', $kodeTransaksi . '%')
                        ->count();

                    $nomorNota = sprintf('%s-%s-%04d', $kodeTransaksi, date('Ym', strtotime($validated['tanggal_jurnal'])), $countTrx + 1);
                }

                // Siapkan & simpan record kas_transaksi di DB utama SEBELUM posting ke DB akuntansi
                // agar bila insert kas_transaksi gagal tidak meninggalkan jurnal yatim.
                $kasTrx = null;
                if (in_array($jenisTransaksi, ['masuk', 'keluar', 'mutasi_antar_kas'], true)) {
                    $kasBanksByKode = KasBank::where('id_entitas', $idEntitas)
                        ->where('is_active', 1)
                        ->get()
                        ->keyBy('kode_akun');

                    $debetBaris = collect($barisManual)->where('posisi', 'D')->values();
                    $kreditBaris = collect($barisManual)->where('posisi', 'K')->values();

                    $kasUtama = null;
                    $kasTujuan = null;
                    $kodeLawan = null;

                    if ($jenisTransaksi === 'masuk') {
                        foreach ($debetBaris as $b) {
                            if ($kasBanksByKode->has($b['kode_anak'])) {
                                $kasUtama = $kasBanksByKode->get($b['kode_anak']);
                                break;
                            }
                        }
                        $kodeLawan = $kreditBaris->first()['kode_anak'] ?? null;
                    } elseif ($jenisTransaksi === 'keluar') {
                        foreach ($kreditBaris as $b) {
                            if ($kasBanksByKode->has($b['kode_anak'])) {
                                $kasUtama = $kasBanksByKode->get($b['kode_anak']);
                                break;
                            }
                        }
                        $kodeLawan = $debetBaris->first()['kode_anak'] ?? null;
                    } elseif ($jenisTransaksi === 'mutasi_antar_kas') {
                        foreach ($kreditBaris as $b) {
                            if ($kasBanksByKode->has($b['kode_anak'])) {
                                $kasUtama = $kasBanksByKode->get($b['kode_anak']);
                                break;
                            }
                        }
                        foreach ($debetBaris as $b) {
                            if ($kasBanksByKode->has($b['kode_anak'])) {
                                $kasTujuan = $kasBanksByKode->get($b['kode_anak']);
                                break;
                            }
                        }
                    }

                    // Fallback ke rekening kas default entitas jika user tidak memilih kode akun kas yang terdaftar di master_kas_bank
                    if (! $kasUtama) {
                        $kasUtama = $kasBanksByKode->first();
                    }

                    if ($kasUtama) {
                        $kasTrx = new KasTransaksi();
                        $kasTrx->id_entitas = $idEntitas;
                        $kasTrx->kode_trx = $nomorNota;
                        $kasTrx->tanggal = $validated['tanggal_jurnal'];
                        $kasTrx->jenis = $jenisTransaksi;
                        $kasTrx->id_kas_bank = $kasUtama->id_kas_bank;
                        $kasTrx->id_kas_bank_tujuan = $kasTujuan?->id_kas_bank;
                        $kasTrx->kode_akun_lawan = $kodeLawan;
                        $kasTrx->nilai = $totalDebet;
                        $kasTrx->keterangan = $validated['keterangan'];
                        $kasTrx->created_by = auth()->id();
                        $kasTrx->status_posting = 'F';
                        $kasTrx->save();
                    }
                }

                // Jika nomor nota sudah pasti, daftarkan aset tetap sebelum posting jurnal
                $jumlahAsetTerdaftar = 0;
                if ($nomorNota) {
                    $jumlahAsetTerdaftar = $penyusutanService->daftarkanDariTransaksi(
                        (int) $idEntitas,
                        (string) $nomorNota,
                        (string) $validated['tanggal_jurnal'],
                        (string) $validated['keterangan'],
                        $barisManual
                    );
                }

                $header = [
                    'tanggal_jurnal' => $validated['tanggal_jurnal'],
                    'nomor_nota'     => $nomorNota,
                    'kode_transaksi' => $kodeTransaksi,
                    'jenis_jurnal'   => $isPenyesuaian ? 'PENYESUAIAN' : 'MANUAL',
                    'keterangan'     => $validated['keterangan'],
                ];

                $hasilJurnal = $jurnalService->postingManual($header, $barisManual);
                $noJurnalFinal = $hasilJurnal->no_jurnal ?? ($nomorNota ?? 'Jurnal');

                if ($kasTrx) {
                    $kasTrx->kode_trx = $noJurnalFinal;
                    $kasTrx->id_jurnal = $hasilJurnal->id_jurnal;
                    $kasTrx->status_posting = 'T';
                    $kasTrx->save();
                }

                if (! $nomorNota) {
                    $jumlahAsetTerdaftar = $penyusutanService->daftarkanDariTransaksi(
                        (int) $idEntitas,
                        (string) $noJurnalFinal,
                        (string) $validated['tanggal_jurnal'],
                        (string) $validated['keterangan'],
                        $barisManual
                    );
                }

                return [
                    'no_nota'        => $noJurnalFinal,
                    'aset_terdaftar' => $jumlahAsetTerdaftar,
                ];
            });

            $hasilNoNota = $hasilSimpan['no_nota'];
            $infoAset = $hasilSimpan['aset_terdaftar'] > 0
                ? " {$hasilSimpan['aset_terdaftar']} aset tetap otomatis tercatat di Kartu Aset Tetap."
                : '';
            $pesanSukses = "Transaksi ({$hasilNoNota}) berhasil dicatat & diposting ke Buku Besar!{$infoAset}";

            if ($request->expectsJson()) {
                return response()->json([
                    'success'   => true,
                    'message'   => $pesanSukses,
                    'no_jurnal' => $hasilNoNota,
                ]);
            }

            return redirect()->back()->with('success', $pesanSukses);
        } catch (\Throwable $e) {
            $msg = 'Gagal menyimpan transaksi: ' . $e->getMessage();
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect()->back()->withInput()->with('error', $msg);
        }
    }

    /**
     * Memproses antrean outbox jurnal gudang (penerimaan, kerusakan, opname) menjadi jurnal resmi V2.
     */
    public function prosesGudang(GudangJurnalService $gudangJurnalService): RedirectResponse
    {
        $idEntitas = app()->bound('entitas_aktif') ? app('entitas_aktif') : null;

        try {
            $sukses = $gudangJurnalService->prosesAntrean(50, $idEntitas ? (int) $idEntitas : null);

            if ($sukses > 0) {
                return redirect()->back()->with('success', "Berhasil memproses {$sukses} antrean jurnal gudang ke Buku Besar!");
            }

            return redirect()->back()->with('info', 'Tidak ada antrean jurnal gudang baru yang perlu diposting.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal memproses antrean jurnal gudang: ' . $e->getMessage());
        }
    }

    /**
     * Memposting seluruh jurnal berstatus false (atau nota tertentu) via Stored Procedure
     */
    public function postingSemua(Request $request): RedirectResponse
    {
        $idEntitas = app('entitas_aktif');
        $nota      = $request->input('nota');

        try {
            DB::connection('akuntansi')->statement('CALL sp_posting_jurnal_v2(?, ?)', [$idEntitas, $nota]);
            return redirect()->back()->with('success', 'Seluruh antrean transaksi jurnal berhasil diposting via Stored Procedure!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal memposting jurnal: ' . $e->getMessage());
        }
    }
}
