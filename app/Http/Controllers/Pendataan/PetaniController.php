<?php

namespace App\Http\Controllers\Pendataan;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Master\KategoriKomoditas;
use App\Models\Pendataan\PendudukDesa;
use App\Models\Pendataan\Petani;
use App\Support\AlamatHelper;
use App\Support\KomoditasHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PetaniController extends Controller
{
    use ResolvesEntitasAktif;

    public function hub(): RedirectResponse
    {
        return redirect()->route('pendataan.komoditas.index');
    }

    public function index(Request $request): View
    {
        $desaAktif = $this->desaAktif();
        $search = trim((string) $request->query('q', ''));
        $kategoriId = $request->query('kategori_id');
        $periodeSurvei = trim((string) $request->query('periode_survei', ''));
        $periodeSurveiOptions = KomoditasHelper::availablePeriodeSurvei($desaAktif?->id);
        if ($periodeSurvei !== '' && ! array_key_exists($periodeSurvei, $periodeSurveiOptions)) {
            $periodeSurvei = '';
        }

        $query = Petani::with([
            'wilayah.parent.parent',
            'items' => function ($qi) use ($periodeSurvei) {
                $qi->with('masterKomoditas.kategori');
                if ($periodeSurvei !== '' && preg_match('/^(\d{4})-(\d{2})$/', $periodeSurvei, $m)) {
                    $qi->whereYear('potensi_produksi_petani.tanggal_pendataan', (int) $m[1])
                        ->whereMonth('potensi_produksi_petani.tanggal_pendataan', (int) $m[2]);
                }
            },
        ])->withCount('items');

        if ($desaAktif) {
            $query->where('id_wilayah', $desaAktif->id);
        }

        if ($kategoriId) {
            $query->whereHas('items.masterKomoditas', function ($q) use ($kategoriId) {
                $q->where('master_komoditas.id_kategori', $kategoriId);
            });
        }

        if ($periodeSurvei !== '' && preg_match('/^(\d{4})-(\d{2})$/', $periodeSurvei, $m)) {
            $query->whereHas('potensiProduksi', function ($qp) use ($m) {
                $qp->whereYear('tanggal_pendataan', (int) $m[1])
                    ->whereMonth('tanggal_pendataan', (int) $m[2]);
            });
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%")
                    ->orWhere('nomor_hp', 'like', "%{$search}%")
                    ->orWhereHas('items', function ($qi) use ($search) {
                        $qi->where('nama', 'like', "%{$search}%");
                    });
            });
        }

        $items = $query->latest('petani.id')->paginate(15)->withQueryString();

        $kategoriList = KategoriKomoditas::where('is_active', true)->orderBy('id')->get();

        return view('pendataan.petani.index', [
            'title' => 'Data Produsen Desa: ' . ($desaAktif?->nama ?? 'Desa'),
            'items' => $items,
            'desaAktif' => $desaAktif,
            'kategoriList' => $kategoriList,
            'kategoriId' => $kategoriId,
            'periodeSurvei' => $periodeSurvei,
            'periodeSurveiOptions' => $periodeSurveiOptions,
            'search' => $search,
        ]);
    }

    public function show(Request $request, Petani $petani): View
    {
        $periodeSurvei = trim((string) $request->query('periode_survei', ''));
        $periodeSurveiOptions = KomoditasHelper::availablePeriodeSurvei($petani->id_wilayah);
        if ($periodeSurvei !== '' && ! array_key_exists($periodeSurvei, $periodeSurveiOptions)) {
            $periodeSurvei = '';
        }

        $petani->load([
            'wilayah.parent.parent',
            'items' => function ($qi) use ($periodeSurvei) {
                $qi->with('masterKomoditas.kategori');
                if ($periodeSurvei !== '' && preg_match('/^(\d{4})-(\d{2})$/', $periodeSurvei, $m)) {
                    $qi->whereYear('potensi_produksi_petani.tanggal_pendataan', (int) $m[1])
                        ->whereMonth('potensi_produksi_petani.tanggal_pendataan', (int) $m[2]);
                }
            },
        ]);

        return view('pendataan.petani.show', [
            'title' => 'Detail Produsen: ' . $petani->nama_lengkap,
            'petani' => $petani,
            'komoditasList' => $petani->items,
            'periodeSurvei' => $periodeSurvei,
            'periodeSurveiOptions' => $periodeSurveiOptions,
        ]);
    }

    public function create(): View
    {
        $desaAktif = $this->desaAktif();

        return view('pendataan.petani.create', [
            'title' => 'Tambah Produsen: ' . ($desaAktif?->nama ?? 'Desa'),
            'desaAktif' => $desaAktif,
            'dusunSuggestions' => $this->collectDusunList($desaAktif?->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $desaAktif = $this->desaAktif();

        if (! $desaAktif) {
            return back()->with('error', 'Desa aktif tidak ditemukan.');
        }

        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'nomor_hp' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'rt' => ['nullable', 'string', 'max:10'],
            'rw' => ['nullable', 'string', 'max:10'],
        ], [
            'nama_lengkap.required' => 'Nama petani / pelaku usaha wajib diisi.',
        ]);

        $alamat = trim((string) ($validated['alamat'] ?? ''));

        $petani = Petani::create([
            'id_wilayah' => $desaAktif->id,
            'nama_lengkap' => trim($validated['nama_lengkap']),
            'nomor_hp' => ($validated['nomor_hp'] ?? null) ?: null,
            'alamat' => $alamat !== '' ? $alamat : null,
            'rt' => AlamatHelper::normalizeRtRw($validated['rt'] ?? null, 'RT'),
            'rw' => AlamatHelper::normalizeRtRw($validated['rw'] ?? null, 'RW'),
            'desa' => $desaAktif->nama,
            'kecamatan' => $desaAktif->parent?->nama ?? 'Juwana',
            'kabupaten' => $desaAktif->parent?->parent?->nama ?? 'Pati',
        ]);

        if ($request->boolean('lanjut_input_komoditas')) {
            return redirect()
                ->route('pendataan.potensi.create', [
                    'petani_id' => $petani->id,
                    'redirect_to' => route('pendataan.petani.show', $petani),
                ])
                ->with('success', "Produsen {$petani->nama_lengkap} berhasil ditambahkan. Silakan input komoditas yang dihasilkannya.");
        }

        return redirect()
            ->route('pendataan.petani.show', $petani)
            ->with('success', "Data produsen {$petani->nama_lengkap} berhasil disimpan!");
    }

    public function edit(Petani $petani): View
    {
        $desaAktif = $this->desaAktif();
        $petani->load(['wilayah', 'items.masterKomoditas.kategori']);

        return view('pendataan.petani.edit', [
            'title' => 'Ubah Produsen: ' . $petani->nama_lengkap,
            'petani' => $petani,
            'desaAktif' => $desaAktif,
            'dusunSuggestions' => $this->collectDusunList($desaAktif?->id),
        ]);
    }

    public function update(Request $request, Petani $petani): RedirectResponse
    {
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'nomor_hp' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'rt' => ['nullable', 'string', 'max:10'],
            'rw' => ['nullable', 'string', 'max:10'],
        ], [
            'nama_lengkap.required' => 'Nama petani / pelaku usaha wajib diisi.',
        ]);

        $alamat = trim((string) ($validated['alamat'] ?? ''));

        $petani->update([
            'nama_lengkap' => trim($validated['nama_lengkap']),
            'nomor_hp' => ($validated['nomor_hp'] ?? null) ?: null,
            'alamat' => $alamat !== '' ? $alamat : null,
            'rt' => AlamatHelper::normalizeRtRw($validated['rt'] ?? null, 'RT'),
            'rw' => AlamatHelper::normalizeRtRw($validated['rw'] ?? null, 'RW'),
        ]);

        return redirect()
            ->route('pendataan.petani.show', $petani)
            ->with('success', 'Data produsen berhasil diperbarui!');
    }

    public function destroy(Petani $petani): RedirectResponse
    {
        $petani->items()->detach();
        $petani->delete();

        return redirect()
            ->route('pendataan.petani.index')
            ->with('success', 'Data produsen berhasil dihapus!');
    }

    /**
     * @return string[]
     */
    private function collectDusunList(?int $wilayahId): array
    {
        $petaniDusuns = Petani::query()
            ->when($wilayahId, fn ($q) => $q->where('id_wilayah', $wilayahId))
            ->whereNotNull('dusun')
            ->where('dusun', '!=', '')
            ->distinct()
            ->pluck('dusun')
            ->all();

        $pendudukDusuns = PendudukDesa::query()
            ->when($wilayahId, fn ($q) => $q->where('id_wilayah', $wilayahId))
            ->whereNotNull('dusun')
            ->where('dusun', '!=', '')
            ->distinct()
            ->pluck('dusun')
            ->all();

        $merged = array_values(array_unique(array_filter(array_map('trim', array_merge($petaniDusuns, $pendudukDusuns)))));
        sort($merged);

        return $merged;
    }
}
