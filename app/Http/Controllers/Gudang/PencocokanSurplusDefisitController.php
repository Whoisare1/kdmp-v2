<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Gudang\PermintaanAntarEntitas;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PencocokanSurplusDefisitController extends Controller
{
    use ResolvesWilayahAktif;

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status_permintaan' => ['nullable', 'in:terkirim,disetujui,ditolak,dilempar,kadaluarsa'],
        ]);
        $statusPermintaan = $validated['status_permintaan'] ?? null;
        $idWilayah = $this->wilayahAktifId();

        $user = auth()->user();
        $entitasId = (int) ($user?->id_entitas
            ?? session('entitas_aktif_pilihan')
            ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : 0));

        if ($entitasId <= 0 && $idWilayah) {
            $entitasId = (int) (DB::table('entitas')->where('id_wilayah', $idWilayah)->value('id_entitas') ?? 1);
        }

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

        $permintaan = $permintaanMasuk->merge($permintaanKeluar);
        $idPenggunaPenyetuju = $permintaan
            ->flatMap(fn (PermintaanAntarEntitas $item): array => [
                $item->id_persetujuan_pengaju,
                $item->id_persetujuan_penerima,
            ])
            ->filter()
            ->unique()
            ->values();
        $entitasPenyetujuGudang = $idPenggunaPenyetuju->isNotEmpty()
            ? Pengguna::query()
                ->whereIn('id', $idPenggunaPenyetuju)
                ->whereHas('peran', fn ($query) => $query->where('kode', 'admin_gudang'))
                ->pluck('id_entitas', 'id')
                ->map(fn ($idEntitas): int => (int) $idEntitas)
            : collect();

        $isAdminGudang = $user?->hasPeran('admin_gudang') ?? false;
        $jumlahMenungguRespons = $isAdminGudang
            ? $permintaan->filter(function (PermintaanAntarEntitas $item) use ($entitasId, $entitasPenyetujuGudang): bool {
                $pengajuAktif = (int) $item->id_entitas_pengaju === $entitasId;
                $idPenyetuju = $pengajuAktif
                    ? $item->id_persetujuan_pengaju
                    : $item->id_persetujuan_penerima;
                $tglPersetujuan = $pengajuAktif
                    ? $item->tgl_persetujuan_pengaju
                    : $item->tgl_persetujuan_penerima;

                return $item->status === 'terkirim'
                    && ($tglPersetujuan === null
                        || (int) $entitasPenyetujuGudang->get($idPenyetuju, 0) !== $entitasId);
            })->count()
            : 0;

        return view('gudang.pencocokan-surplus-defisit', [
            'permintaanMasuk' => $permintaanMasuk,
            'permintaanKeluar' => $permintaanKeluar,
            'jumlahMenungguRespons' => $jumlahMenungguRespons,
            'entitasPenyetujuGudang' => $entitasPenyetujuGudang,
            'isAdminGudang' => $isAdminGudang,
            'entitasId' => $entitasId,
            'statusPermintaan' => $statusPermintaan,
        ]);
    }
}
