<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Gudang\PermintaanAntarEntitas;
use App\Models\Perencanaan\PermintaanPengadaan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PencocokanSurplusDefisitController extends Controller
{
    use ResolvesWilayahAktif;

    public function index(): View
    {
        $idWilayah = $this->wilayahAktifId();
        $statusValid = ['terkirim', 'disetujui', 'ditolak', 'dilempar', 'kadaluarsa'];
        $statusPermintaan = request()->query('status_permintaan');
        if (! in_array($statusPermintaan, $statusValid, true)) {
            $statusPermintaan = null;
        }

        $user = auth()->user();
        $entitasId = (int) ($user?->id_entitas
            ?? session('entitas_aktif_pilihan')
            ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : 0));

        if ($entitasId <= 0 && $idWilayah) {
            $entitasId = (int) (DB::table('entitas')->where('id_wilayah', $idWilayah)->value('id_entitas') ?? 0);
        }
        abort_if($entitasId <= 0, 403, 'Pilih entitas aktif untuk mengakses halaman ini.');

        $permintaanMasuk = PermintaanAntarEntitas::query()
            ->with(['pengaju.wilayah', 'penerima.wilayah'])
            ->where('id_entitas_penerima', $entitasId)
            ->when($statusPermintaan, fn ($query) => $query->where('status', $statusPermintaan))
            ->latest()
            ->get();

        $permintaanKeluar = PermintaanAntarEntitas::query()
            ->with(['pengaju.wilayah', 'penerima.wilayah'])
            ->where('id_entitas_pengaju', $entitasId)
            ->when($statusPermintaan, fn ($query) => $query->where('status', $statusPermintaan))
            ->latest()
            ->get();

        $idAdminGudang = DB::table('peran')->where('kode', 'admin_gudang')->value('id_peran');
        $entitasPenyetujuGudang = collect();
        if ($idAdminGudang) {
            $idPenyetuju = $permintaanMasuk->pluck('id_persetujuan_pengaju')
                ->merge($permintaanMasuk->pluck('id_persetujuan_penerima'))
                ->merge($permintaanKeluar->pluck('id_persetujuan_pengaju'))
                ->merge($permintaanKeluar->pluck('id_persetujuan_penerima'))
                ->filter()->unique()->values();

            $entitasPenyetujuGudang = DB::table('pengguna_peran')
                ->join('pengguna', 'pengguna.id', '=', 'pengguna_peran.id_pengguna')
                ->where('pengguna_peran.id_peran', $idAdminGudang)
                ->whereIn('pengguna.id', $idPenyetuju)
                ->pluck('pengguna.id_entitas', 'pengguna.id');
        }

        $jumlahMenungguRespons = $permintaanMasuk
            ->where('status', 'terkirim')
            ->whereNull('tgl_persetujuan_penerima')
            ->count();

        $permintaanPengadaan = PermintaanPengadaan::query()
            ->with(['detail.barang.satuanDasar', 'gudang'])
            ->where('id_entitas', $entitasId)
            ->whereIn('status', ['diajukan', 'disetujui', 'ditolak', 'jadi_pembelian'])
            ->latest('id_permintaan')
            ->get();

        $jumlahMenungguRespons += $permintaanPengadaan->where('status', 'diajukan')->count();

        $stokPermintaan = [];
        foreach ($permintaanPengadaan as $pr) {
            foreach ($pr->detail as $detail) {
                $stok = DB::table('stok')
                    ->where('id_gudang', $pr->id_gudang)
                    ->where('id_barang', $detail->id_barang)
                    ->first(['qty_on_hand', 'qty_reserved']);
                $qtyOnHand = (float) ($stok->qty_on_hand ?? 0);
                $qtyReserved = (float) ($stok->qty_reserved ?? 0);
                $stokPermintaan[$detail->id_detail] = [
                    'qty_on_hand' => $qtyOnHand,
                    'qty_tersedia' => max(0, $qtyOnHand - $qtyReserved),
                ];
            }
        }

        return view('gudang.pencocokan-surplus-defisit', [
            'permintaanMasuk' => $permintaanMasuk,
            'permintaanKeluar' => $permintaanKeluar,
            'jumlahMenungguRespons' => $jumlahMenungguRespons,
            'permintaanPengadaan' => $permintaanPengadaan,
            'stokPermintaan' => $stokPermintaan,
            'entitasId' => $entitasId,
            'statusPermintaan' => $statusPermintaan,
            'isAdminGudang' => $user?->hasPeran('admin_gudang') ?? false,
            'entitasPenyetujuGudang' => $entitasPenyetujuGudang,
        ]);
    }
}
