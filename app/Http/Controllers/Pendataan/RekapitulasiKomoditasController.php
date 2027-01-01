<?php

namespace App\Http\Controllers\Pendataan;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Master\KategoriKomoditas;
use App\Models\Pendataan\PendudukDesa;
use App\Models\Pendataan\Petani;
use App\Models\Pendataan\PotensiProduksiPetani;
use App\Support\KomoditasHelper;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RekapitulasiKomoditasController extends Controller
{
    use ResolvesEntitasAktif;

    public function index(Request $request): View
    {
        return view('pendataan.rekapitulasi.index', $this->buildReportData($request));
    }

    public function cetak(Request $request): View
    {
        return view('pendataan.rekapitulasi.cetak', $this->buildReportData($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReportData(Request $request): array
    {
        $desaAktif = $this->desaAktif();
        $kategoriId = $request->query('kategori_id');
        $periodeSurvei = trim((string) $request->query('periode_survei', ''));
        $periodeSurveiOptions = KomoditasHelper::availablePeriodeSurvei($desaAktif?->id);

        $currentYear = (int) date('Y');
        $availableYears = [$currentYear];
        foreach (array_keys($periodeSurveiOptions) as $pKey) {
            if (preg_match('/^(\d{4})-\d{2}$/', $pKey, $m)) {
                $availableYears[] = (int) $m[1];
            }
        }
        $availableYears = array_values(array_unique($availableYears));
        rsort($availableYears);

        $tahunRaw = trim((string) $request->query('tahun', ''));
        $tahunAktif = ($tahunRaw !== '' && ctype_digit($tahunRaw) && in_array((int) $tahunRaw, $availableYears, true))
            ? (int) $tahunRaw
            : null;

        if ($periodeSurvei !== '' && ! array_key_exists($periodeSurvei, $periodeSurveiOptions)) {
            $periodeSurvei = '';
        }
        if ($periodeSurvei !== '' && $tahunAktif !== null && ! str_starts_with($periodeSurvei, sprintf('%04d-', $tahunAktif))) {
            $periodeSurvei = '';
        }
        if ($periodeSurvei !== '' && $tahunAktif === null && preg_match('/^(\d{4})-\d{2}$/', $periodeSurvei, $m)) {
            $tahunAktif = (int) $m[1];
        }

        // === BAGIAN I: REKAPITULASI PENDUDUK DESA ===
        $pendudukRows = PendudukDesa::query()
            ->when($desaAktif, fn ($q) => $q->where('id_wilayah', $desaAktif->id))
            ->orderedWilayahLokal()
            ->get();

        $demografi = [
            'balita' => (int) $pendudukRows->sum('balita'),
            'anak' => (int) $pendudukRows->sum('anak'),
            'remaja' => (int) $pendudukRows->sum('remaja'),
            'dewasa' => (int) $pendudukRows->sum('dewasa'),
            'lansia' => (int) $pendudukRows->sum('lansia'),
            'total' => (int) $pendudukRows->sum('total_penduduk'),
            'jumlah_rt' => $pendudukRows->count(),
        ];

        // === BAGIAN II & III: DATA POTENSI KOMODITAS DESA ===
        $potensiQuery = PotensiProduksiPetani::with(['petani', 'item.masterKomoditas.kategori'])
            ->when($desaAktif, function ($q) use ($desaAktif) {
                $q->whereHas('petani', fn ($qp) => $qp->where('id_wilayah', $desaAktif->id));
            });

        if ($periodeSurvei !== '') {
            KomoditasHelper::applyPeriodeSurveiFilter($potensiQuery, $periodeSurvei, 'tanggal_pendataan');
        } elseif ($tahunAktif !== null) {
            $potensiQuery->whereYear('tanggal_pendataan', $tahunAktif);
        }

        $allPotensiDesa = $potensiQuery->get();

        $filteredPotensi = $allPotensiDesa->when($kategoriId, function ($col) use ($kategoriId) {
            return $col->filter(
                fn (PotensiProduksiPetani $r) => (int) ($r->item?->masterKomoditas?->id_kategori ?? 0) === (int) $kategoriId
            );
        });

        $totalJenisKomoditas = $filteredPotensi->pluck('item_komoditas_id')->filter()->unique()->count();
        $totalProdusenAktif = $filteredPotensi->pluck('petani_id')->filter()->unique()->count();

        $totalKgDesa = 0.0;
        $totalPcsDesa = 0.0;
        $totalNilaiDesa = 0.0;

        foreach ($filteredPotensi as $row) {
            $vol = (float) $row->estimasi_volume_panen;
            $sat = strtolower(trim((string) ($row->satuan ?: ($row->item?->satuan_standar ?: 'kg'))));
            if ($sat === 'pcs') {
                $totalPcsDesa += $vol;
            } else {
                $totalKgDesa += $vol;
            }

            $nilai = (float) $row->total_nilai;
            if ($nilai <= 0 && (float) $row->harga_satuan > 0) {
                $nilai = $vol * (float) $row->harga_satuan;
            }
            $totalNilaiDesa += $nilai;
        }

        $kategoriList = KategoriKomoditas::where('is_active', true)->orderBy('id')->get();

        $rekapKategori = $kategoriList
            ->when($kategoriId, fn ($col) => $col->where('id', (int) $kategoriId))
            ->map(function (KategoriKomoditas $kat) use ($filteredPotensi) {
                $rows = $filteredPotensi->filter(
                    fn (PotensiProduksiPetani $r) => (int) ($r->item?->masterKomoditas?->id_kategori ?? 0) === (int) $kat->id
                );

            $isEkraf = KomoditasHelper::isEkrafKategori($kat->kode, $kat->nama);
            $totalVol = (float) $rows->sum('estimasi_volume_panen');
            $nilaiKat = $rows->sum(function (PotensiProduksiPetani $r) {
                $nl = (float) $r->total_nilai;
                if ($nl <= 0 && (float) $r->harga_satuan > 0) {
                    $nl = (float) $r->estimasi_volume_panen * (float) $r->harga_satuan;
                }

                return $nl;
            });

            return [
                'id' => $kat->id,
                'nama' => $kat->nama,
                'is_ekraf' => $isEkraf,
                'jumlah_komoditas' => $rows->pluck('item_komoditas_id')->filter()->unique()->count(),
                'jumlah_produsen' => $rows->pluck('petani_id')->filter()->unique()->count(),
                'total_produksi_ton' => $totalVol > 0
                    ? KomoditasHelper::formatTonDashboard($totalVol, $isEkraf ? 'pcs' : 'kg')
                    : '-',
                'total_produksi_detail' => $totalVol > 0
                    ? KomoditasHelper::formatVolume($totalVol, $isEkraf ? 'pcs' : 'kg')
                    : '-',
                'total_nilai' => $nilaiKat,
            ];
        });

        // Komoditas dikelompokkan per Kategori
        $komoditasByKategori = $kategoriList
            ->when($kategoriId, fn ($col) => $col->where('id', (int) $kategoriId))
            ->map(function (KategoriKomoditas $kat) use ($filteredPotensi) {
                $katRows = $filteredPotensi->filter(
                    fn (PotensiProduksiPetani $r) => (int) ($r->item?->masterKomoditas?->id_kategori ?? 0) === (int) $kat->id
                );

                $isEkraf = KomoditasHelper::isEkrafKategori($kat->kode, $kat->nama);
                $satuanBaku = $isEkraf ? 'pcs' : 'kg';

                $items = $katRows->groupBy('item_komoditas_id')->map(function ($rows) use ($satuanBaku, $isEkraf) {
                    /** @var PotensiProduksiPetani $first */
                    $first = $rows->first();
                    $item = $first->item;

                    $totalVol = (float) $rows->sum('estimasi_volume_panen');
                    $pricedRows = $rows->filter(fn (PotensiProduksiPetani $r) => (float) $r->harga_satuan > 0);
                    $minPrice = $pricedRows->isNotEmpty() ? (float) $pricedRows->min('harga_satuan') : null;
                    $cheapestRows = $minPrice !== null
                        ? $pricedRows->filter(fn (PotensiProduksiPetani $r) => abs((float) $r->harga_satuan - $minPrice) < 0.01)
                        : collect();
                    $cheapestVol = (float) $cheapestRows->sum('estimasi_volume_panen');
                    $cheapestProdusen = $cheapestRows
                        ->map(fn (PotensiProduksiPetani $r) => $r->petani?->nama_lengkap)
                        ->filter()
                        ->unique()
                        ->implode(', ');

                    $totalNilai = $rows->sum(function (PotensiProduksiPetani $r) {
                        $nl = (float) $r->total_nilai;
                        if ($nl <= 0 && (float) $r->harga_satuan > 0) {
                            $nl = (float) $r->estimasi_volume_panen * (float) $r->harga_satuan;
                        }

                        return $nl;
                    });
                    $periodes = $rows->pluck('periode_panen')->filter()->unique()->implode(', ');

                    return [
                        'item_id' => $item?->id,
                        'nama_item' => $item?->nama ?? '-',
                        'nama_master' => $item?->masterKomoditas?->nama ?? '-',
                        'jumlah_produsen' => $rows->pluck('petani_id')->filter()->unique()->count(),
                        'total_vol_num' => $totalVol,
                        'total_produksi' => KomoditasHelper::formatVolume($totalVol, $satuanBaku),
                        'total_ton' => $isEkraf ? null : KomoditasHelper::formatTonDashboard($totalVol, 'kg'),
                        'harga_termurah' => $minPrice !== null
                            ? 'Rp ' . number_format($minPrice, 0, ',', '.') . '/' . $satuanBaku
                            : '-',
                        'kuantitas_termurah' => $minPrice !== null && $cheapestVol > 0
                            ? KomoditasHelper::formatVolume($cheapestVol, $satuanBaku)
                            : '-',
                        'produsen_termurah' => $cheapestProdusen ?: null,
                        'harga_rata' => $pricedRows->isNotEmpty()
                            ? 'Rp ' . number_format((float) $pricedRows->avg('harga_satuan'), 0, ',', '.') . '/' . $satuanBaku
                            : '-',
                        'total_nilai' => $totalNilai,
                        'periode_produksi' => $periodes ?: '-',
                    ];
                })->sortByDesc('total_vol_num')->values();

                return [
                    'kategori' => $kat,
                    'is_ekraf' => $isEkraf,
                    'items' => $items,
                ];
            })
            ->filter(fn (array $g) => $g['items']->isNotEmpty())
            ->values();

        // === BAGIAN IV: DAFTAR PRODUSEN DESA ===
        $hasAnyFilter = $tahunAktif !== null || $periodeSurvei !== '' || ! empty($kategoriId);
        $produsenIds = $filteredPotensi->pluck('petani_id')->filter()->unique()->all();
        $daftarProdusen = Petani::query()
            ->when($desaAktif, fn ($q) => $q->where('id_wilayah', $desaAktif->id))
            ->when($hasAnyFilter && ! empty($produsenIds), fn ($q) => $q->whereIn('id', $produsenIds))
            ->when($hasAnyFilter && empty($produsenIds), fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('nama_lengkap')
            ->get()
            ->map(function (Petani $p) use ($filteredPotensi) {
                $pRows = $filteredPotensi->where('petani_id', $p->id);
                $komList = $pRows->map(function (PotensiProduksiPetani $r) {
                    $sat = $r->satuan ?: ($r->item?->satuan_standar ?: 'kg');

                    return ($r->item?->nama ?? '-') . ' (' . KomoditasHelper::formatVolume((float) $r->estimasi_volume_panen, $sat) . ')';
                })->values()->all();

                return (object) [
                    'id' => $p->id,
                    'nama_lengkap' => $p->nama_lengkap,
                    'nomor_hp' => $p->nomor_hp ?: '-',
                    'alamat' => $p->alamat ?: '-',
                    'rt_rw' => ($p->rt || $p->rw) ? ('RT ' . ($p->rt ?: '-') . ' / RW ' . ($p->rw ?: '-')) : '-',
                    'komoditas_text' => implode(', ', $komList) ?: '-',
                ];
            });

        $periodeSurveiLabel = $periodeSurvei !== ''
            ? ($periodeSurveiOptions[$periodeSurvei] ?? KomoditasHelper::formatPeriodeSurveiKey($periodeSurvei))
            : ($tahunAktif !== null ? "Tahun {$tahunAktif} (Semua Periode)" : 'Semua Tahun & Periode');

        return [
            'title' => 'Rekapitulasi Data Seluruh Desa: ' . ($desaAktif?->nama ?? 'Desa'),
            'desaAktif' => $desaAktif,
            'tahunAktif' => $tahunAktif,
            'availableYears' => $availableYears,
            'periodeSurvei' => $periodeSurvei,
            'periodeSurveiOptions' => $periodeSurveiOptions,
            'periodeSurveiLabel' => $periodeSurveiLabel,
            'kategoriId' => $kategoriId,
            'kategoriList' => $kategoriList,
            'demografi' => $demografi,
            'pendudukRows' => $pendudukRows,
            'totalJenisKomoditas' => $totalJenisKomoditas,
            'totalProdusenAktif' => $totalProdusenAktif,
            'totalTonDesa' => KomoditasHelper::formatTonDashboard($totalKgDesa, 'kg'),
            'totalPcsDesa' => KomoditasHelper::formatDecimal($totalPcsDesa, 0) . ' pcs',
            'totalNilaiDesa' => $totalNilaiDesa,
            'rekapKategori' => $rekapKategori,
            'komoditasByKategori' => $komoditasByKategori,
            'daftarProdusen' => $daftarProdusen,
            'tanggalCetak' => now()->translatedFormat('d F Y'),
        ];
    }
}
