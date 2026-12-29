<?php

namespace App\Http\Controllers\Pendataan;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Pendataan\PendudukDesa;
use App\Models\Pendataan\SurveiRespon;
use App\Models\Pendataan\SurveiSesi;
use App\Services\Pendataan\SurveiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PendudukDesaController extends Controller
{
    use ResolvesEntitasAktif;

    private function authorizePenduduk(PendudukDesa $penduduk): void
    {
        $desaAktif = $this->desaAktif();

        if ($desaAktif && (int) $penduduk->id_wilayah !== (int) $desaAktif->id) {
            abort(403, 'Anda tidak memiliki hak akses untuk data penduduk desa ini.');
        }
    }

    private function authorizeResponPenduduk(SurveiRespon $respon): void
    {
        if ($respon->jenis !== SurveiSesi::JENIS_PENDUDUK) {
            abort(404);
        }

        $desaAktif = $this->desaAktif();

        if ($desaAktif && (int) $respon->id_wilayah !== (int) $desaAktif->id) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyetujui data penduduk desa ini.');
        }
    }

    public function index(Request $request): View
    {
        $desaAktif = $this->desaAktif();
        $search = trim((string) $request->query('q', ''));

        $query = PendudukDesa::with('wilayah.parent.parent');

        if ($desaAktif) {
            $query->where('id_wilayah', $desaAktif->id);
        }

        if ($search !== '') {
            $query->where('sumber_data', 'like', "%{$search}%");
        }

        $rekapAgg = (clone $query)->selectRaw('
            COUNT(*) as total_entri,
            COALESCE(SUM(balita), 0) as total_balita,
            COALESCE(SUM(anak), 0) as total_anak,
            COALESCE(SUM(remaja), 0) as total_remaja,
            COALESCE(SUM(dewasa), 0) as total_dewasa,
            COALESCE(SUM(lansia), 0) as total_lansia,
            COALESCE(SUM(total_penduduk), 0) as total_jiwa
        ')->first();

        $items = $query
            ->orderedWilayahLokal()
            ->paginate(15)
            ->withQueryString();

        $pendingRespon = SurveiRespon::with('sesi')
            ->where('jenis', SurveiSesi::JENIS_PENDUDUK)
            ->where('status_verifikasi', SurveiRespon::STATUS_MENUNGGU)
            ->when($desaAktif, fn ($q) => $q->where('id_wilayah', $desaAktif->id))
            ->latest('id')
            ->get()
            ->map(function (SurveiRespon $respon) {
                $snap = is_array($respon->data_snapshot) ? $respon->data_snapshot : [];
                $preview = new PendudukDesa([
                    'dusun' => null,
                    'rt' => $snap['rt'] ?? null,
                    'rw' => $snap['rw'] ?? null,
                ]);
                $existing = PendudukDesa::findMatchingEntry(
                    (int) $respon->id_wilayah,
                    null,
                    $snap['rt'] ?? null,
                    $snap['rw'] ?? null
                );

                return (object) [
                    'respon' => $respon,
                    'rt_rw_label' => $preview->labelRtRw(),
                    'balita' => (int) ($snap['balita'] ?? 0),
                    'anak' => (int) ($snap['anak'] ?? 0),
                    'remaja' => (int) ($snap['remaja'] ?? 0),
                    'dewasa' => (int) ($snap['dewasa'] ?? 0),
                    'lansia' => (int) ($snap['lansia'] ?? 0),
                    'total' => (int) ($snap['total_penduduk'] ?? 0),
                    'existing' => $existing,
                ];
            });

        return view('pendataan.penduduk.index', [
            'title' => 'Data Penduduk: ' . ($desaAktif?->nama ?? 'Desa'),
            'items' => $items,
            'desaAktif' => $desaAktif,
            'search' => $search,
            'pendingRespon' => $pendingRespon,
            'rekap' => [
                'totalEntri' => (int) ($rekapAgg->total_entri ?? 0),
                'totalBalita' => (int) ($rekapAgg->total_balita ?? 0),
                'totalAnak' => (int) ($rekapAgg->total_anak ?? 0),
                'totalRemaja' => (int) ($rekapAgg->total_remaja ?? 0),
                'totalDewasa' => (int) ($rekapAgg->total_dewasa ?? 0),
                'totalLansia' => (int) ($rekapAgg->total_lansia ?? 0),
                'totalJiwa' => (int) ($rekapAgg->total_jiwa ?? 0),
            ],
        ]);
    }

    public function approveRespon(SurveiRespon $respon, SurveiService $service): RedirectResponse
    {
        $this->authorizeResponPenduduk($respon);

        $penduduk = $service->approveResponPenduduk($respon, (int) auth()->id());

        if (! $penduduk) {
            return back()->with('info', 'Kiriman data penduduk ini sudah diproses sebelumnya.');
        }

        return back()->with(
            'success',
            'Data penduduk desa berhasil disetujui dan diperbarui di Data Penduduk!'
        );
    }

    public function rejectRespon(Request $request, SurveiRespon $respon, SurveiService $service): RedirectResponse
    {
        $this->authorizeResponPenduduk($respon);

        $validated = $request->validate([
            'catatan_verifikasi' => ['nullable', 'string', 'max:255'],
        ]);

        $rejected = $service->rejectResponPenduduk(
            $respon,
            (int) auth()->id(),
            $validated['catatan_verifikasi'] ?? null
        );

        if (! $rejected) {
            return back()->with('info', 'Kiriman data penduduk ini sudah diproses sebelumnya.');
        }

        return back()->with('success', "Kiriman survei penduduk dari {$respon->nama_pengisi} telah ditolak.");
    }

    public function create(): View
    {
        $desaAktif = $this->desaAktif();

        return view('pendataan.penduduk.create', [
            'title' => 'Input Penduduk: ' . ($desaAktif?->nama ?? 'Desa'),
            'desaAktif' => $desaAktif,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $desaAktif = $this->desaAktif();

        if (! $desaAktif) {
            return back()->with('error', 'Desa aktif tidak ditemukan.');
        }

        $validated = $request->validate([
            'rt' => ['required', 'string', 'max:10'],
            'rw' => ['required', 'string', 'max:10'],
            'balita' => ['required', 'integer', 'min:0'],
            'anak' => ['required', 'integer', 'min:0'],
            'remaja' => ['required', 'integer', 'min:0'],
            'dewasa' => ['required', 'integer', 'min:0'],
            'lansia' => ['required', 'integer', 'min:0'],
            'sumber_data' => ['nullable', 'string', 'max:100'],
        ], [
            'rt.required' => 'Nomor RT wajib diisi.',
            'rw.required' => 'Nomor RW wajib diisi.',
        ]);

        $wilayahLokal = PendudukDesa::normalizeWilayahLokal(
            null,
            $validated['rt'] ?? null,
            $validated['rw'] ?? null
        );
        $total = (int) $validated['balita'] + (int) $validated['anak'] + (int) $validated['remaja'] + (int) $validated['dewasa'] + (int) $validated['lansia'];

        $penduduk = PendudukDesa::upsertPerWilayahLokal(
            (int) $desaAktif->id,
            null,
            $wilayahLokal['rt'],
            $wilayahLokal['rw'],
            [
                'balita' => (int) $validated['balita'],
                'anak' => (int) $validated['anak'],
                'remaja' => (int) $validated['remaja'],
                'dewasa' => (int) $validated['dewasa'],
                'lansia' => (int) $validated['lansia'],
                'total_penduduk' => $total,
                'sumber_data' => trim((string) ($validated['sumber_data'] ?? '')) ?: 'Input Petugas',
            ]
        );

        return redirect()
            ->route('pendataan.penduduk.index')
            ->with('success', "Data penduduk {$penduduk->labelRtRw()} berhasil disimpan!");
    }

    public function edit(PendudukDesa $penduduk): View
    {
        $this->authorizePenduduk($penduduk);
        $desaAktif = $this->desaAktif();

        return view('pendataan.penduduk.edit', [
            'title' => 'Edit Data Penduduk: ' . ($penduduk->labelRtRw() !== '-' ? $penduduk->labelRtRw() : ($desaAktif?->nama ?? 'Desa')),
            'penduduk' => $penduduk,
            'desaAktif' => $desaAktif,
        ]);
    }

    public function update(Request $request, PendudukDesa $penduduk): RedirectResponse
    {
        $this->authorizePenduduk($penduduk);

        $validated = $request->validate([
            'rt' => ['required', 'string', 'max:10'],
            'rw' => ['required', 'string', 'max:10'],
            'balita' => ['required', 'integer', 'min:0'],
            'anak' => ['required', 'integer', 'min:0'],
            'remaja' => ['required', 'integer', 'min:0'],
            'dewasa' => ['required', 'integer', 'min:0'],
            'lansia' => ['required', 'integer', 'min:0'],
            'sumber_data' => ['nullable', 'string', 'max:100'],
        ], [
            'rt.required' => 'Nomor RT wajib diisi.',
            'rw.required' => 'Nomor RW wajib diisi.',
        ]);

        $wilayahLokal = PendudukDesa::normalizeWilayahLokal(
            null,
            $validated['rt'] ?? null,
            $validated['rw'] ?? null
        );

        $duplicate = PendudukDesa::findMatchingEntry(
            (int) $penduduk->id_wilayah,
            null,
            $wilayahLokal['rt'],
            $wilayahLokal['rw'],
            (int) $penduduk->id
        );

        if ($duplicate) {
            return back()
                ->withInput()
                ->withErrors([
                    'rt' => 'Data penduduk untuk RT/RW tersebut sudah tercatat di baris lain.',
                ]);
        }

        $total = (int) $validated['balita'] + (int) $validated['anak'] + (int) $validated['remaja'] + (int) $validated['dewasa'] + (int) $validated['lansia'];

        $updateData = [
            'dusun' => null,
            'rt' => $wilayahLokal['rt'],
            'rw' => $wilayahLokal['rw'],
            'balita' => (int) $validated['balita'],
            'anak' => (int) $validated['anak'],
            'remaja' => (int) $validated['remaja'],
            'dewasa' => (int) $validated['dewasa'],
            'lansia' => (int) $validated['lansia'],
            'total_penduduk' => $total,
        ];

        if (isset($validated['sumber_data']) && trim((string) $validated['sumber_data']) !== '') {
            $updateData['sumber_data'] = trim((string) $validated['sumber_data']);
        }

        $penduduk->update($updateData);

        return redirect()
            ->route('pendataan.penduduk.index')
            ->with('success', "Data penduduk {$penduduk->labelRtRw()} berhasil diperbarui!");
    }

    public function destroy(PendudukDesa $penduduk): RedirectResponse
    {
        $this->authorizePenduduk($penduduk);
        $penduduk->delete();

        return redirect()->route('pendataan.penduduk.index')->with('success', 'Data penduduk berhasil dihapus!');
    }
}
