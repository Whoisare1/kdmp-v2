<?php

namespace App\Http\Controllers\Pendataan;

use App\Http\Controllers\Controller;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Models\Master\ItemKomoditas;
use App\Models\Master\KategoriKomoditas;
use App\Models\Master\MasterKomoditas;
use App\Models\Pendataan\PendudukDesa;
use App\Models\Pendataan\Petani;
use App\Models\Pendataan\PotensiProduksiPetani;
use App\Support\KomoditasHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PendataanDashboardController extends Controller
{
    use ResolvesEntitasAktif;

    public function index(Request $request): View
    {
        $desaAktif = $this->desaAktif();
        $periodeSurvei = trim((string) $request->query('periode_survei', ''));
        $kategoriId = $request->query('kategori_id');
        $periodeSurveiOptions = KomoditasHelper::availablePeriodeSurvei($desaAktif?->id);

        // Daftar tahun yang tersedia untuk dropdown Tahun (default: tahun saat ini)
        $currentYear = (int) date('Y');
        $availableYears = [$currentYear];
        foreach (array_keys($periodeSurveiOptions) as $pKey) {
            if (preg_match('/^(\d{4})-\d{2}$/', $pKey, $m)) {
                $availableYears[] = (int) $m[1];
            }
        }
        $availableYears = array_values(array_unique($availableYears));
        rsort($availableYears);

        $tahunAktif = (int) $request->query('tahun', $currentYear);
        if (! in_array($tahunAktif, $availableYears, true)) {
            $tahunAktif = $currentYear;
        }

        if ($periodeSurvei !== '' && ! array_key_exists($periodeSurvei, $periodeSurveiOptions)) {
            $periodeSurvei = '';
        }
        if ($periodeSurvei !== '' && ! str_starts_with($periodeSurvei, sprintf('%04d-', $tahunAktif))) {
            $periodeSurvei = '';
        }

        // 1. Total Penduduk & 5 Kelompok Umur untuk Desa Ini
        $pendudukAggQuery = PendudukDesa::selectRaw('
            SUM(balita) as total_balita,
            SUM(anak) as total_anak,
            SUM(remaja) as total_remaja,
            SUM(dewasa) as total_dewasa,
            SUM(lansia) as total_lansia,
            SUM(total_penduduk) as total_semua
        ');

        if ($desaAktif) {
            $pendudukAggQuery->where('id_wilayah', $desaAktif->id);
        }

        $pendudukAgg = $pendudukAggQuery->first();

        $demografi = [
            'total_penduduk' => (int) ($pendudukAgg->total_semua ?? 0),
            'balita' => (int) ($pendudukAgg->total_balita ?? 0),
            'anak' => (int) ($pendudukAgg->total_anak ?? 0),
            'remaja' => (int) ($pendudukAgg->total_remaja ?? 0),
            'dewasa' => (int) ($pendudukAgg->total_dewasa ?? 0),
            'lansia' => (int) ($pendudukAgg->total_lansia ?? 0),
        ];

        // 2. Metrik Komoditas & Petani Desa Ini
        $jumlahPetani = $desaAktif ? Petani::where('id_wilayah', $desaAktif->id)->count() : Petani::count();
        $jumlahKategori = KategoriKomoditas::where('is_active', true)->count();
        $jumlahMaster = MasterKomoditas::where('is_active', true)->count();
        $jumlahItem = ItemKomoditas::where('is_active', true)->count();

        // 3. Grafik Perbandingan Hasil Produksi per Periode Survei (Ton & pcs)
        //    Mendukung filter Kategori Komoditas agar bisa membandingkan antar periode survei
        $selectedKategori = $kategoriId ? KategoriKomoditas::find($kategoriId) : null;
        $isSelectedEkraf = $selectedKategori
            ? KomoditasHelper::isEkrafKategori($selectedKategori->kode, $selectedKategori->nama)
            : false;

        $periodeStatsByKey = PotensiProduksiPetani::join('petani', 'potensi_produksi_petani.petani_id', '=', 'petani.id')
            ->join('item_komoditas', 'potensi_produksi_petani.item_komoditas_id', '=', 'item_komoditas.id')
            ->join('master_komoditas', 'item_komoditas.id_master_komoditas', '=', 'master_komoditas.id')
            ->when($desaAktif, fn ($q) => $q->where('petani.id_wilayah', $desaAktif->id))
            ->when($selectedKategori, fn ($q) => $q->where('master_komoditas.id_kategori', $selectedKategori->id))
            ->whereNotNull('potensi_produksi_petani.tanggal_pendataan')
            ->selectRaw("
                DATE_FORMAT(potensi_produksi_petani.tanggal_pendataan, '%Y-%m') as periode_key,
                SUM(CASE WHEN LOWER(COALESCE(potensi_produksi_petani.satuan, 'kg')) = 'pcs' THEN 0 ELSE potensi_produksi_petani.estimasi_volume_panen END) as total_kg,
                SUM(CASE WHEN LOWER(COALESCE(potensi_produksi_petani.satuan, 'kg')) = 'pcs' THEN potensi_produksi_petani.estimasi_volume_panen ELSE 0 END) as total_pcs,
                COUNT(DISTINCT potensi_produksi_petani.item_komoditas_id) as jumlah_komoditas,
                COUNT(DISTINCT potensi_produksi_petani.petani_id) as jumlah_produsen
            ")
            ->groupByRaw("DATE_FORMAT(potensi_produksi_petani.tanggal_pendataan, '%Y-%m')")
            ->get()
            ->keyBy('periode_key');

        $orderedKeys = $periodeSurvei !== ''
            ? [$periodeSurvei]
            : array_values(array_filter(
                array_keys($periodeSurveiOptions),
                fn (string $k) => str_starts_with($k, sprintf('%04d-', $tahunAktif))
            ));
        sort($orderedKeys);

        $rowsForChart = collect($orderedKeys)->map(function (string $k) use ($periodeStatsByKey) {
            $row = $periodeStatsByKey->get($k);

            return (object) [
                'periode_key' => $k,
                'total_kg' => (float) ($row->total_kg ?? 0),
                'total_pcs' => (float) ($row->total_pcs ?? 0),
                'jumlah_komoditas' => (int) ($row->jumlah_komoditas ?? 0),
                'jumlah_produsen' => (int) ($row->jumlah_produsen ?? 0),
            ];
        });

        $periodsWithData = $rowsForChart->filter(fn ($r) => $r->total_kg > 0 || $r->total_pcs > 0)->count();
        $rawMaxTon = (float) $rowsForChart->max(fn ($r) => $r->total_kg / 1000.0);
        $rawMaxPcs = (float) $rowsForChart->max(fn ($r) => $r->total_pcs);
        $maxTon = max(1.0, $rawMaxTon);
        $maxPcs = max(1.0, $rawMaxPcs);

        $topKey = null;
        if ($periodsWithData >= 2) {
            $topKey = $isSelectedEkraf
                ? $rowsForChart->sortByDesc('total_pcs')->first()?->periode_key
                : $rowsForChart->sortByDesc('total_kg')->first()?->periode_key;
        }

        $barMaxPx = 160;
        $grafikPeriode = $rowsForChart->map(function ($row) use ($maxTon, $maxPcs, $topKey, $isSelectedEkraf, $barMaxPx) {
            $ton = $row->total_kg / 1000.0;
            $pcs = $row->total_pcs;

            return (object) [
                'key' => $row->periode_key,
                'label' => KomoditasHelper::formatPeriodeSurveiKey($row->periode_key),
                'total_ton' => $ton,
                'total_ton_formatted' => KomoditasHelper::formatDecimal($ton, $ton >= 10 ? 2 : 3) . ' Ton',
                'total_pcs' => $pcs,
                'total_pcs_formatted' => KomoditasHelper::formatDecimal($pcs, 0) . ' pcs',
                'bar_px_ton' => $ton > 0 ? max(12, (int) round(($ton / $maxTon) * $barMaxPx)) : 4,
                'bar_px_pcs' => $pcs > 0 ? max(12, (int) round(($pcs / $maxPcs) * $barMaxPx)) : 4,
                'jumlah_komoditas' => $row->jumlah_komoditas,
                'jumlah_produsen' => $row->jumlah_produsen,
                'has_data' => $ton > 0 || $pcs > 0,
                'is_tertinggi' => $topKey !== null && $row->periode_key === $topKey && ($isSelectedEkraf ? $pcs > 0 : $ton > 0),
            ];
        })->values();

        // Skala Y-axis (4 garis horizontal)
        $chartAxisUnit = $isSelectedEkraf ? 'pcs' : 'Ton';
        $chartAxisMax = $isSelectedEkraf ? $maxPcs : $maxTon;
        $chartYTicks = [
            KomoditasHelper::formatDecimal($chartAxisMax, $isSelectedEkraf ? 0 : ($chartAxisMax >= 10 ? 1 : 2)),
            KomoditasHelper::formatDecimal($chartAxisMax * 0.66, $isSelectedEkraf ? 0 : ($chartAxisMax >= 10 ? 1 : 2)),
            KomoditasHelper::formatDecimal($chartAxisMax * 0.33, $isSelectedEkraf ? 0 : ($chartAxisMax >= 10 ? 1 : 2)),
            '0',
        ];

        // 4. Komoditas Unggulan Desa Ini (mengikuti filter Periode Survei)
        $komoditasDesaQuery = PotensiProduksiPetani::join('petani', 'potensi_produksi_petani.petani_id', '=', 'petani.id')
            ->join('item_komoditas', 'potensi_produksi_petani.item_komoditas_id', '=', 'item_komoditas.id')
            ->join('master_komoditas', 'item_komoditas.id_master_komoditas', '=', 'master_komoditas.id')
            ->join('kategori_komoditas', 'master_komoditas.id_kategori', '=', 'kategori_komoditas.id');

        if ($desaAktif) {
            $komoditasDesaQuery->where('petani.id_wilayah', $desaAktif->id);
        }

        if ($selectedKategori) {
            $komoditasDesaQuery->where('master_komoditas.id_kategori', $selectedKategori->id);
        }

        if ($periodeSurvei !== '') {
            KomoditasHelper::applyPeriodeSurveiFilter($komoditasDesaQuery, $periodeSurvei, 'potensi_produksi_petani.tanggal_pendataan');
        } else {
            $komoditasDesaQuery->whereYear('potensi_produksi_petani.tanggal_pendataan', $tahunAktif);
        }

        $daftarKomoditasUnggulan = $komoditasDesaQuery->select(
            'item_komoditas.id as item_id',
            'item_komoditas.nama as nama_item',
            'master_komoditas.nama as nama_master',
            'kategori_komoditas.nama as nama_kategori',
            DB::raw('COUNT(DISTINCT petani.id) as total_petani'),
            DB::raw('SUM(potensi_produksi_petani.estimasi_volume_panen) as total_volume'),
            'potensi_produksi_petani.satuan'
        )
            ->groupBy('item_komoditas.id', 'item_komoditas.nama', 'master_komoditas.nama', 'kategori_komoditas.nama', 'potensi_produksi_petani.satuan')
            ->orderByDesc('total_volume')
            ->get();

        // 5. Sebaran Kategori Komoditas
        $sebaranKategori = KategoriKomoditas::withCount('masterKomoditas')
            ->where('is_active', true)
            ->get();

        $periodeSurveiLabel = $periodeSurvei !== ''
            ? ($periodeSurveiOptions[$periodeSurvei] ?? KomoditasHelper::formatPeriodeSurveiKey($periodeSurvei))
            : "Tahun {$tahunAktif} (Semua Periode)";

        return view('pendataan.dashboard', compact(
            'desaAktif',
            'demografi',
            'jumlahPetani',
            'jumlahKategori',
            'jumlahMaster',
            'jumlahItem',
            'grafikPeriode',
            'chartYTicks',
            'chartAxisUnit',
            'isSelectedEkraf',
            'selectedKategori',
            'kategoriId',
            'daftarKomoditasUnggulan',
            'sebaranKategori',
            'tahunAktif',
            'availableYears',
            'periodeSurvei',
            'periodeSurveiOptions',
            'periodeSurveiLabel'
        ));
    }
}

