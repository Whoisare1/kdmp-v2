<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\RekomendasiPengadaanDesa;
use App\Models\Pengguna;
use App\Notifications\AppNotification;
use App\Services\Perencanaan\DraftPembelianDariRekomendasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RekomendasiPengadaanDesaController extends Controller
{
    use ResolvesWilayahAktif;

    public function index(Request $request): View
    {
        $user = auth()->user();
        $this->authorizeAdminGudang();
        $wilayah = $this->resolveWilayahAktif();
        
        $items = RekomendasiPengadaanDesa::query()
            ->with([
                'hasilDefisit.komoditas',
                'hasilDefisit.wilayah',
                'hasilSurplus.komoditas',
                'hasilSurplus.wilayah',
                'pengaju',
                'pemutus',
            ])
            ->whereHas('hasilSurplus', function ($query) use ($wilayah) {
                $query->where('id_wilayah', $wilayah->id);
            })
            ->orderByDesc('dibuat_pada')
            ->paginate(15);

        return view('gudang.rekomendasi-pengadaan.index', ['title' => 'Rekomendasi Pengadaan', 'items' => $items]);
    }

    public function setujui(int|string $id): RedirectResponse
    {
        $item = $this->rekomendasiUntukDitinjau($id);
        $this->pastikanBerhakMenyetujui($item);
        abort_unless($item->status === 'diajukan', 409, 'Sudah diproses.');

        $idPembelian = null;
        $kodePembelian = null;

        DB::transaction(function () use ($item, &$idPembelian, &$kodePembelian): void {
            $terpilih = RekomendasiPengadaanDesa::query()->whereKey($item->id_rekomendasi)->lockForUpdate()->firstOrFail();
            abort_unless($terpilih->status === 'diajukan', 409, 'Sudah diproses.');

            $terpilih->update(['status' => 'disetujui', 'diputuskan_oleh' => auth()->id(), 'diputuskan_pada' => now()]);

            RekomendasiPengadaanDesa::query()
                ->where('id_hasil_defisit', $terpilih->id_hasil_defisit)
                ->where('id_rekomendasi', '!=', $terpilih->id_rekomendasi)
                ->where('status', 'diajukan')
                ->update(['status' => 'ditolak', 'diputuskan_oleh' => auth()->id(), 'diputuskan_pada' => now(), 'catatan_penyetuju' => 'Ditutup otomatis.']);

            try {
                $service = app(DraftPembelianDariRekomendasiService::class);
                $idPembelian = $service->buat($terpilih->fresh(['hasilDefisit.komoditas', 'hasilDefisit.wilayah', 'hasilSurplus.wilayah']));
                $kodePembelian = DB::table('pembelian')->where('id_pembelian', $idPembelian)->value('kode_pembelian');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Draft pembelian gagal', ['id_rekomendasi' => $item->id_rekomendasi, 'error' => $e->getMessage()]);
            }
        });

        $this->beriNotifikasi($item->id_pengaju, new AppNotification(
            title: 'Rekomendasi disetujui',
            message: 'Desa menyetujui permintaan Anda.' . ($kodePembelian ? " Draft: {$kodePembelian}" : ''),
            url: route('perencanaan.rekomendasi-pengadaan.index'),
            data: ['type' => 'rekomendasi_pengadaan', 'id_rekomendasi' => $item->id_rekomendasi],
        ));

        $msg = 'Disetujui.';
        if ($kodePembelian) $msg .= " Draft <strong>{$kodePembelian}</strong> dibuat.";
        return back()->with('status', $msg);
    }

    public function tolak(Request $request, int|string $id): RedirectResponse
    {
        $this->authorizeAdminGudang();
        $validated = $request->validate(['catatan_penyetuju' => ['nullable', 'string', 'max:1000']]);
        $item = $this->rekomendasiUntukDitinjau($id);
        abort_unless($item->status === 'diajukan', 409, 'Sudah diproses.');

        $item->update(['status' => 'ditolak', 'diputuskan_oleh' => auth()->id(), 'diputuskan_pada' => now(), 'catatan_penyetuju' => $validated['catatan_penyetuju'] ?? null]);
        return back()->with('status', 'Ditolak.');
    }

    private function authorizeAdminGudang(): void
    {
        abort_unless(auth()->user()?->hasPeran('admin_gudang'), 403, 'Admin gudang only.');
    }

    private function rekomendasiUntukDitinjau(int|string $id): RekomendasiPengadaanDesa
    {
        return RekomendasiPengadaanDesa::query()->with(['hasilDefisit.komoditas', 'hasilDefisit.wilayah', 'hasilSurplus.wilayah'])->whereKey($id)->firstOrFail();
    }

    private function pastikanBerhakMenyetujui(RekomendasiPengadaanDesa $item): void
    {
        $user = auth()->user();
        if ($user?->hasPeran('admin_gudang')) {
            abort_if((int) $item->id_pengaju === (int) $user->id, 403, 'Tidak bisa approve sendiri.');
            return;
        }
        abort_unless($user?->hasPeran('manajer'), 403, 'Manajer only.');
        $wilayahPenerima = DB::table('entitas')->where('id_entitas', $user->id_entitas)->where('is_active', true)->where('status', 'APPROVED')->value('id_wilayah');
        abort_unless($wilayahPenerima && (int) $wilayahPenerima === (int) $item->hasilSurplus?->id_wilayah, 403, 'Manajer desa surplus only.');
        abort_if((int) $item->id_pengaju === (int) $user->id, 403, 'Tidak bisa approve sendiri.');
    }

    private function beriNotifikasi(int $idPengguna, AppNotification $notification): void
    {
        Pengguna::query()->whereKey($idPengguna)->first()?->notify($notification);
    }
}
