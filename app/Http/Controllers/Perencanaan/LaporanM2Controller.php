<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Master\Komoditas;
use App\Models\Perencanaan\DemografiDesa;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KebutuhanKomoditas;
use App\Models\Tenant\Wilayah;
use App\Support\Perencanaan\PeriodeKalkulasi;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LaporanM2Controller extends Controller
{
    use ResolvesWilayahAktif;

    public function index(Request $request): View
    {
        $idWilayahAsal = $this->wilayahAktifId();
        $daftarWilayah = Wilayah::where('tingkat', 'desa')->orderBy('nama')->get();
        if (! $daftarWilayah->contains('id', $idWilayahAsal)) {
            $wilayahAktif = Wilayah::find($idWilayahAsal);
            if ($wilayahAktif) {
                $daftarWilayah->prepend($wilayahAktif);
            }
        }

        $idWilayah = $idWilayahAsal;
        if ($request->filled('id_wilayah')) {
            $idWilayahDiminta = (int) $request->query('id_wilayah');
            abort_unless($daftarWilayah->contains('id', $idWilayahDiminta), 404);
            $idWilayah = $idWilayahDiminta;
        }

        $wilayah = Wilayah::find($idWilayah);
        $isKomparasi = ($idWilayah !== $idWilayahAsal);

        $tahun = (int) $request->query('tahun', 2026);
        $bulanQuery = $request->query('bulan');
        $validatedQuery = $request->validate([
            'periode' => ['nullable', 'in:ganjil,genap'],
        ]);
        $periode = $validatedQuery['periode'] ?? 'ganjil';
        $detailPeriode = PeriodeKalkulasi::detail($periode);
        $bulan = $bulanQuery ? (int) $bulanQuery : null;
        $kategori = $request->query('kategori');
        $status = $request->query('status');

        $query = HasilKalkulasi::with(['komoditas', 'wilayah'])
            ->whereHas('komoditas', fn ($q) => $q->where('is_active', true))
            ->where('id_wilayah', $idWilayah)
            ->where('tahun', $tahun)
            ->where('status', 'disetujui')
            ->whereRaw(
                "hasil_kalkulasi.versi = (SELECT MAX(h2.versi) FROM hasil_kalkulasi h2 WHERE h2.id_wilayah = hasil_kalkulasi.id_wilayah AND h2.id_komoditas = hasil_kalkulasi.id_komoditas AND h2.tahun = hasil_kalkulasi.tahun AND h2.bulan = hasil_kalkulasi.bulan AND h2.status = 'disetujui')"
            );

        if ($bulan !== null) {
            $query->where('bulan', $bulan);
        } else {
            $query->whereIn('bulan', $detailPeriode['bulan']);
        }

        if (!empty($kategori)) {
            $query->whereHas('komoditas', fn ($q) => $q->where('kategori', $kategori));
        }

        if (!empty($status) && in_array($status, ['surplus', 'defisit', 'seimbang'], true)) {
            $query->where('status_surplus_defisit', $status);
        }

        $items = $query->orderBy('bulan')->orderBy('id_komoditas')->get();

        // Cari satuan per komoditas dari kebutuhan_komoditas
        $satuanMap = KebutuhanKomoditas::where('id_wilayah', $idWilayah)
            ->where('tahun', $tahun)
            ->when($bulan, fn ($q) => $q->where('bulan', $bulan))
            ->pluck('satuan', 'id_komoditas')
            ->toArray();

        // Agregasi
        $totalSurplus = $items->where('status_surplus_defisit', 'surplus')->count();
        $totalDefisit = $items->where('status_surplus_defisit', 'defisit')->count();
        $totalSeimbang = $items->where('status_surplus_defisit', 'seimbang')->count();

        $totalKebutuhan = (float) $items->sum('total_kebutuhan');
        $totalKetersediaan = (float) $items->sum('total_ketersediaan');
        $totalDefisitVolume = (float) $items->where('status_surplus_defisit', 'defisit')->sum(fn ($i) => abs((float) $i->selisih));
        $totalSurplusVolume = (float) $items->where('status_surplus_defisit', 'surplus')->sum(fn ($i) => (float) $i->selisih);

        $totalPenduduk = DemografiDesa::where('id_wilayah', $idWilayah)
            ->where('tahun', $tahun)
            ->sum('jumlah_penduduk');

        $daftarKategori = Komoditas::where('is_active', true)
            ->whereNotNull('kategori')
            ->select('kategori')
            ->distinct()
            ->pluck('kategori');

        // Pengelompokan Defisit & Surplus per Sektor (Pertanian, Peternakan, Perkebunan, Perikanan, dll)
        $daftarDefisitPerSektor = $items->where('status_surplus_defisit', 'defisit')
            ->groupBy(fn ($item) => ucwords(str_replace('_', ' ', $item->komoditas?->kategori ?? 'Lainnya')));

        $daftarSurplusPerSektor = $items->where('status_surplus_defisit', 'surplus')
            ->groupBy(fn ($item) => ucwords(str_replace('_', ' ', $item->komoditas?->kategori ?? 'Lainnya')));

        return view('perencanaan.laporan.index', [
            'items' => $items,
            'daftarDefisitPerSektor' => $daftarDefisitPerSektor,
            'daftarSurplusPerSektor' => $daftarSurplusPerSektor,
            'satuanMap' => $satuanMap,
            'wilayah' => $wilayah,
            'daftarWilayah' => $daftarWilayah,
            'idWilayahAsal' => $idWilayahAsal,
            'idWilayah' => $idWilayah,
            'isKomparasi' => $isKomparasi,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'periode' => $periode,
            'kategori' => $kategori,
            'statusFilter' => $status,
            'daftarKategori' => $daftarKategori,
            'totalSurplus' => $totalSurplus,
            'totalDefisit' => $totalDefisit,
            'totalSeimbang' => $totalSeimbang,
            'totalKebutuhan' => $totalKebutuhan,
            'totalKetersediaan' => $totalKetersediaan,
            'totalDefisitVolume' => $totalDefisitVolume,
            'totalSurplusVolume' => $totalSurplusVolume,
            'totalPenduduk' => $totalPenduduk,
        ]);
    }
}
