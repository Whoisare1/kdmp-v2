<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Perencanaan\PermintaanPengadaan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PermintaanPengadaanController extends Controller
{
    use ResolvesWilayahAktif;

    public function index(): View
    {
        $permintaan = PermintaanPengadaan::query()
            ->with(['detail.barang.satuanDasar', 'gudang'])
            ->where('id_entitas', $this->entitasAktifId())
            ->whereIn('status', ['diajukan', 'disetujui', 'ditolak', 'jadi_pembelian'])
            ->latest('id_permintaan')
            ->paginate(20);

        return view('gudang.permintaan-pengadaan.index', [
            'permintaan' => $permintaan,
        ]);
    }

    public function show(int|string $id): View
    {
        $entitasId = $this->entitasAktifId();
        $item = PermintaanPengadaan::query()
            ->with(['detail.barang.satuanDasar', 'gudang'])
            ->where('id_entitas', $entitasId)
            ->findOrFail($id);

        $stokPerDetail = [];
        foreach ($item->detail as $detail) {
            $stok = DB::table('stok')
                ->where('id_gudang', $item->id_gudang)
                ->where('id_barang', $detail->id_barang)
                ->first(['qty_on_hand', 'qty_reserved']);
            $pengaturan = DB::table('barang_per_koperasi')
                ->where('id_entitas', $entitasId)
                ->where('id_barang', $detail->id_barang)
                ->first(['stok_minimum', 'stok_maksimum']);
            $qtyOnHand = (float) ($stok->qty_on_hand ?? 0);
            $qtyReserved = (float) ($stok->qty_reserved ?? 0);

            $stokPerDetail[$detail->id_detail] = [
                'qty_on_hand' => $qtyOnHand,
                'qty_reserved' => $qtyReserved,
                'qty_tersedia' => max(0, $qtyOnHand - $qtyReserved),
                'stok_minimum' => $pengaturan?->stok_minimum,
                'stok_maksimum' => $pengaturan?->stok_maksimum,
            ];
        }

        return view('gudang.permintaan-pengadaan.show', [
            'item' => $item,
            'stokPerDetail' => $stokPerDetail,
        ]);
    }

    public function updateStatus(Request $request, int|string $id): RedirectResponse
    {
        abort_unless(auth()->user()?->hasPeran('admin_gudang'), 403, 'Hanya petugas Gudang yang dapat meninjau PR.');

        $validated = $request->validate([
            'status' => ['required', 'in:disetujui,ditolak'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);
        $entitasId = $this->entitasAktifId();

        DB::transaction(function () use ($validated, $id, $entitasId): void {
            $item = PermintaanPengadaan::query()
                ->where('id_entitas', $entitasId)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($item->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'status' => 'PR ini sudah ditinjau atau tidak sedang menunggu persetujuan Gudang.',
                ]);
            }

            $catatan = trim((string) ($validated['catatan'] ?? ''));
            if ($validated['status'] === 'ditolak' && $catatan !== '') {
                $catatan = trim((string) $item->catatan) === ''
                    ? 'Ditolak Gudang: '.$catatan
                    : trim((string) $item->catatan)."\nDitolak Gudang: ".$catatan;
            } else {
                $catatan = $item->catatan;
            }

            $item->update([
                'status' => $validated['status'],
                'catatan' => $catatan,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);
        });

        $pesan = $validated['status'] === 'disetujui'
            ? 'PR disetujui Gudang dan tersedia pada antrean Pembelian.'
            : 'PR ditolak Gudang.';

        return redirect()->route('gudang.permintaan-pengadaan.show', $id)->with('status', $pesan);
    }
}
