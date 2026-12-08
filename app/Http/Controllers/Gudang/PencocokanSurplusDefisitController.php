<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Gudang\PermintaanAntarEntitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $permintaanMasukQuery = PermintaanAntarEntitas::query()
            ->with(['pengaju.wilayah', 'penerima.wilayah'])
            ->where('id_entitas_penerima', $entitasId);

        $permintaanKeluarQuery = PermintaanAntarEntitas::query()
            ->with(['pengaju.wilayah', 'penerima.wilayah'])
            ->where('id_entitas_pengaju', $entitasId);

        if ($statusPermintaan !== null) {
            $permintaanMasukQuery->where('status', $statusPermintaan);
            $permintaanKeluarQuery->where('status', $statusPermintaan);
        }

        $permintaanMasuk = $permintaanMasukQuery->latest()->get();
        $permintaanKeluar = $permintaanKeluarQuery->latest()->get();

        $jumlahMenungguRespons = PermintaanAntarEntitas::query()
            ->where('id_entitas_penerima', $entitasId)
            ->where('status', 'terkirim')
            ->whereNull('tgl_persetujuan_penerima')
            ->count();

        return view('gudang.pencocokan-surplus-defisit', [
            'permintaanMasuk' => $permintaanMasuk,
            'permintaanKeluar' => $permintaanKeluar,
            'jumlahMenungguRespons' => $jumlahMenungguRespons,
            'entitasId' => $entitasId,
            'statusPermintaan' => $statusPermintaan,
            'statusPermintaanLabel' => $statusPermintaan === null ? null : ucfirst($statusPermintaan),
        ]);
    }
}
