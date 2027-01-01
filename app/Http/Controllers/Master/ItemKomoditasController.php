<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Master\ItemKomoditas;
use App\Models\Master\KategoriKomoditas;
use App\Models\Master\MasterKomoditas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ItemKomoditasController extends Controller
{
    public function index(Request $request): View
    {
        $masterId = $request->query('master_id');
        $statusPetani = $request->query('status_petani');
        $search = trim((string) $request->query('q', ''));

        $query = ItemKomoditas::with([
            'masterKomoditas.kategori',
            'petani.wilayah',
        ])->whereHas('masterKomoditas', fn ($q) => $q->excludeLainnya())
            ->withCount('petani');

        if ($masterId) {
            $query->where('id_master_komoditas', $masterId);
        }

        if ($statusPetani === 'ada') {
            $query->has('petani');
        } elseif ($statusPetani === 'belum') {
            $query->doesntHave('petani');
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('kode', 'like', "%{$search}%");
            });
        }

        $items = $query->orderBy('nama')->paginate(15)->withQueryString();
        $masterList = MasterKomoditas::with('kategori')
            ->where('is_active', true)
            ->excludeLainnya()
            ->orderBy('nama')
            ->get();

        $waitingItems = ItemKomoditas::with(['masterKomoditas.kategori'])
            ->whereHas('masterKomoditas', fn ($q) => $q->isLainnya())
            ->withCount('petani')
            ->latest('id')
            ->get();

        $kategoriList = KategoriKomoditas::where('is_active', true)
            ->orderBy('id')
            ->get();

        return view('master.item_komoditas.index', [
            'title' => 'Item / Subjenis Komoditas',
            'items' => $items,
            'masterList' => $masterList,
            'waitingItems' => $waitingItems,
            'kategoriList' => $kategoriList,
            'masterId' => $masterId,
            'statusPetani' => $statusPetani,
            'search' => $search,
        ]);
    }

    public function show(ItemKomoditas $itemKomoditas): View
    {
        $itemKomoditas->load(['masterKomoditas.kategori', 'petani.wilayah.parent.parent']);

        $desaPenghasil = $itemKomoditas->petani->map(function ($p) {
            return [
                'desa' => $p->desa ?: $p->wilayah?->nama,
                'kecamatan' => $p->kecamatan ?: $p->wilayah?->parent?->nama,
                'kabupaten' => $p->kabupaten ?: $p->wilayah?->parent?->parent?->nama,
            ];
        })->filter(fn ($d) => ! empty($d['desa']))
            ->unique(fn ($d) => $d['desa'] . '-' . $d['kecamatan'])
            ->values();

        return view('master.item_komoditas.show', [
            'title' => 'Detail Komoditas: ' . $itemKomoditas->nama,
            'item' => $itemKomoditas,
            'desaPenghasil' => $desaPenghasil,
            'daftarPetani' => $itemKomoditas->petani,
        ]);
    }

    public function create(): View
    {
        $masterList = MasterKomoditas::with('kategori')
            ->where('is_active', true)
            ->excludeLainnya()
            ->orderBy('nama')
            ->get();
        $petaniList = \App\Models\Pendataan\Petani::orderBy('nama_lengkap')->get();

        return view('master.item_komoditas.create', [
            'title' => 'Tambah Item Komoditas',
            'masterList' => $masterList,
            'petaniList' => $petaniList,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id_master_komoditas' => ['required', 'exists:master_komoditas,id'],
            'kode' => ['required', 'string', 'max:30', 'unique:item_komoditas,kode'],
            'nama' => ['required', 'string', 'max:150'],
            'satuan_standar' => ['required', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);

        // Standarisasi satuan: Ekraf (Pangan & Non-Pangan) = 'pcs', selain Ekraf = 'kg'
        $master = MasterKomoditas::with('kategori')->find($validated['id_master_komoditas']);
        $validated['satuan_standar'] = \App\Support\KomoditasHelper::satuanUntukKategori(
            $master?->kategori?->kode,
            $master?->kategori?->nama
        );

        $itemKomoditas = ItemKomoditas::create($validated);

        // Opsi hubungkan petani produsen awal
        $petaniId = $request->input('tambah_petani_id');
        $namaPetaniBaru = trim((string) $request->input('tambah_nama_petani', ''));

        if (! $petaniId && $namaPetaniBaru !== '') {
            $desa = \App\Models\Tenant\Wilayah::where('tingkat', 'desa')->first();
            $alamatBaru = trim((string) ($request->input('tambah_alamat') ?? $request->input('tambah_dusun', '')));
            $newPetani = \App\Models\Pendataan\Petani::create([
                'id_wilayah' => $desa?->id,
                'nama_lengkap' => $namaPetaniBaru,
                'nomor_hp' => $request->input('tambah_nomor_hp'),
                'alamat' => $alamatBaru !== '' ? $alamatBaru : null,
                'rt' => $request->input('tambah_rt'),
                'rw' => $request->input('tambah_rw'),
                'desa' => $desa?->nama,
                'kecamatan' => $desa?->parent?->nama,
                'kabupaten' => $desa?->parent?->parent?->nama,
            ]);
            $petaniId = $newPetani->id;
        }

        if ($petaniId) {
            $volume = (float) $request->input('tambah_estimasi_volume_panen', 0);
            $hargaSatuan = (float) $request->input('tambah_harga_satuan', 0);
            $totalNilai = (float) $request->input('tambah_total_nilai', 0);

            if ($hargaSatuan > 0 && $volume > 0 && $totalNilai <= 0) {
                $totalNilai = round($volume * $hargaSatuan);
            }
            if ($totalNilai > 0 && $volume > 0 && $hargaSatuan <= 0) {
                $hargaSatuan = round($totalNilai / $volume);
            }

            $itemKomoditas->petani()->syncWithoutDetaching([
                $petaniId => [
                    'estimasi_volume_panen' => $volume,
                    'satuan' => $itemKomoditas->satuan_standar,
                    'harga_satuan' => $hargaSatuan,
                    'total_nilai' => $totalNilai,
                    'periode_panen' => $request->input('tambah_periode_panen'),
                    'tanggal_pendataan' => now()->toDateString(),
                    'keterangan' => 'Dihubungkan saat pendaftaran komoditas baru',
                ],
            ]);
        }

        return redirect()->route('master.item-komoditas.index')->with('success', 'Item komoditas berhasil ditambahkan.');
    }

    public function edit(ItemKomoditas $itemKomoditas): RedirectResponse
    {
        return redirect()->route('pendataan.komoditas.edit-item', [
            'itemKomoditas' => $itemKomoditas->id,
            'from' => 'master',
        ]);
    }

    public function update(Request $request, ItemKomoditas $itemKomoditas): RedirectResponse
    {
        $validated = $request->validate([
            'id_master_komoditas' => ['required', 'exists:master_komoditas,id'],
            'kode' => ['required', 'string', 'max:30', 'unique:item_komoditas,kode,' . $itemKomoditas->id],
            'nama' => ['required', 'string', 'max:150'],
            'satuan_standar' => ['required', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        // Standarisasi satuan: Ekraf (Pangan & Non-Pangan) = 'pcs', selain Ekraf = 'kg'
        $master = MasterKomoditas::with('kategori')->find($validated['id_master_komoditas']);
        $validated['satuan_standar'] = \App\Support\KomoditasHelper::satuanUntukKategori(
            $master?->kategori?->kode,
            $master?->kategori?->nama
        );

        $itemKomoditas->update($validated);

        // Cek jika ada penambahan petani baru atau penghubungan petani terdaftar
        $petaniId = $request->input('tambah_petani_id');
        $namaPetaniBaru = trim((string) $request->input('tambah_nama_petani', ''));

        if (! $petaniId && $namaPetaniBaru !== '') {
            $desa = \App\Models\Tenant\Wilayah::where('tingkat', 'desa')->first();
            $alamatBaru = trim((string) ($request->input('tambah_alamat') ?? $request->input('tambah_dusun', '')));
            $newPetani = \App\Models\Pendataan\Petani::create([
                'id_wilayah' => $desa?->id,
                'nama_lengkap' => $namaPetaniBaru,
                'nomor_hp' => $request->input('tambah_nomor_hp'),
                'alamat' => $alamatBaru !== '' ? $alamatBaru : null,
                'rt' => $request->input('tambah_rt'),
                'rw' => $request->input('tambah_rw'),
                'desa' => $desa?->nama,
                'kecamatan' => $desa?->parent?->nama,
                'kabupaten' => $desa?->parent?->parent?->nama,
            ]);
            $petaniId = $newPetani->id;
        }

        if ($petaniId) {
            $volume = (float) $request->input('tambah_estimasi_volume_panen', 0);
            $hargaSatuan = (float) $request->input('tambah_harga_satuan', 0);
            $totalNilai = (float) $request->input('tambah_total_nilai', 0);

            if ($hargaSatuan > 0 && $volume > 0 && $totalNilai <= 0) {
                $totalNilai = round($volume * $hargaSatuan);
            }
            if ($totalNilai > 0 && $volume > 0 && $hargaSatuan <= 0) {
                $hargaSatuan = round($totalNilai / $volume);
            }

            $itemKomoditas->petani()->syncWithoutDetaching([
                $petaniId => [
                    'estimasi_volume_panen' => $volume,
                    'satuan' => $itemKomoditas->satuan_standar,
                    'harga_satuan' => $hargaSatuan,
                    'total_nilai' => $totalNilai,
                    'periode_panen' => $request->input('tambah_periode_panen'),
                    'tanggal_pendataan' => now()->toDateString(),
                    'keterangan' => 'Dihubungkan melalui form edit komoditas',
                ],
            ]);
        }

        return redirect()->route('master.item-komoditas.index')->with('success', 'Item komoditas dan data petani terkait berhasil diperbarui.');
    }

    public function destroy(ItemKomoditas $itemKomoditas): RedirectResponse
    {
        if ($itemKomoditas->petani()->count() > 0) {
            return back()->with('error', 'Item komoditas tidak dapat dihapus karena sudah terhubung dengan data petani/produksi.');
        }

        $itemKomoditas->delete();
        return redirect()->route('master.item-komoditas.index')->with('success', 'Item komoditas berhasil dihapus.');
    }

    public function cleanupTanpaPetani(): RedirectResponse
    {
        return redirect()->route('master.item-komoditas.index');
    }
}
