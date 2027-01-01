<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Perencanaan\PermintaanPengadaan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermintaanPengadaanController extends Controller
{
    use ResolvesWilayahAktif;

    public function updateStatus(Request $request, int|string $id): RedirectResponse
    {
        abort_unless(
            auth()->user()?->hasPeran('admin_gudang'),
            403,
            'Hanya Admin Gudang yang dapat meninjau permintaan pengadaan.',
        );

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

        return redirect()->route('gudang.pencocokan-surplus-defisit.index')
            ->with('status', $pesan)
            ->withFragment('permintaan-pengadaan');
    }
}
