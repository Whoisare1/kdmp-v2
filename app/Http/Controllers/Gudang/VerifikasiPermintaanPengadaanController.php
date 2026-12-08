<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Controller;
use App\Models\Perencanaan\PermintaanPengadaan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class VerifikasiPermintaanPengadaanController extends Controller
{
    public function index(): View
    {
        $idEntitas = $this->idEntitasGudang();
        $items = PermintaanPengadaan::query()
            ->with(['detail.barang', 'gudang'])
            ->where('status', 'diajukan')
            ->whereHas('gudang', fn ($query) => $query->where('id_entitas', $idEntitas))
            ->latest('id_permintaan')
            ->paginate(20);

        return view('gudang.permintaan-pengadaan.index', [
            'items' => $items,
            'title' => 'Verifikasi Permintaan Pengadaan',
        ]);
    }

    public function show(int|string $id): View
    {
        $item = $this->permintaanUntukEntitas($id);
        $stokByBarang = [];

        foreach ($item->detail as $detail) {
            $stok = DB::table('stok')
                ->where('id_gudang', $item->id_gudang)
                ->where('id_barang', $detail->id_barang)
                ->first(['qty_on_hand', 'qty_reserved']);
            $stokByBarang[$detail->id_barang] = [
                'tersedia' => max(0, (float) ($stok->qty_on_hand ?? 0) - (float) ($stok->qty_reserved ?? 0)),
                'minimum' => DB::table('barang_per_koperasi')
                    ->where('id_entitas', $item->id_entitas)
                    ->where('id_barang', $detail->id_barang)
                    ->value('stok_minimum'),
                'maksimum' => DB::table('barang_per_koperasi')
                    ->where('id_entitas', $item->id_entitas)
                    ->where('id_barang', $detail->id_barang)
                    ->value('stok_maksimum'),
            ];
        }

        return view('gudang.permintaan-pengadaan.show', [
            'item' => $item,
            'stokByBarang' => $stokByBarang,
            'title' => 'Verifikasi '.$item->kode_permintaan,
        ]);
    }

    public function setujui(int|string $id): RedirectResponse
    {
        $item = DB::transaction(function () use ($id): PermintaanPengadaan {
            $item = $this->permintaanUntukEntitas($id, true);
            abort_unless($item->status === 'diajukan', 409, 'PR ini sudah diproses.');
            $item->update([
                'status' => 'disetujui',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            return $item;
        });

        return redirect()->route('gudang.permintaan-pengadaan.index')
            ->with('status', "PR {$item->kode_permintaan} disetujui dan diteruskan ke antrean Pembelian.");
    }

    public function tolak(Request $request, int|string $id): RedirectResponse
    {
        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = DB::transaction(function () use ($id, $validated): PermintaanPengadaan {
            $item = $this->permintaanUntukEntitas($id, true);
            abort_unless($item->status === 'diajukan', 409, 'PR ini sudah diproses.');
            $catatan = trim((string) ($validated['catatan'] ?? ''));
            $item->update([
                'status' => 'ditolak',
                'catatan' => $catatan === ''
                    ? trim((string) $item->catatan)
                    : trim((string) $item->catatan."\nDitolak Gudang: ".$catatan),
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            return $item;
        });

        return redirect()->route('gudang.permintaan-pengadaan.index')
            ->with('status', "PR {$item->kode_permintaan} ditolak.");
    }

    private function permintaanUntukEntitas(int|string $id, bool $lock = false): PermintaanPengadaan
    {
        $query = PermintaanPengadaan::query()
            ->with(['detail.barang', 'gudang', 'unitUsaha'])
            ->whereKey($id)
            ->whereHas('gudang', fn ($gudang) => $gudang->where('id_entitas', $this->idEntitasGudang()));

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function idEntitasGudang(): int
    {
        $idEntitas = auth()->user()?->id_entitas;
        abort_unless($idEntitas, 403, 'Akun Gudang belum terhubung ke entitas.');

        return (int) $idEntitas;
    }
}
