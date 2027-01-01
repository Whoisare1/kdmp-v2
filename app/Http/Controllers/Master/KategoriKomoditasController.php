<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Master\KategoriKomoditas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class KategoriKomoditasController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $query = KategoriKomoditas::withCount(['masterKomoditas']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('kode', 'like', "%{$search}%");
            });
        }

        $items = $query->orderBy('nama')->paginate(15)->withQueryString();

        return view('master.kategori_komoditas.index', [
            'title' => 'Kategori Komoditas',
            'items' => $items,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('master.kategori_komoditas.create', [
            'title' => 'Tambah Kategori Komoditas',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:kategori_komoditas,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        KategoriKomoditas::create($validated);

        return redirect()->route('master.kategori-komoditas.index')->with('success', 'Kategori komoditas berhasil ditambahkan.');
    }

    public function edit(KategoriKomoditas $kategoriKomoditas): View
    {
        return view('master.kategori_komoditas.edit', [
            'title' => 'Edit Kategori Komoditas',
            'item' => $kategoriKomoditas,
        ]);
    }

    public function update(Request $request, KategoriKomoditas $kategoriKomoditas): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:kategori_komoditas,kode,' . $kategoriKomoditas->id],
            'nama' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');
        $kategoriKomoditas->update($validated);

        return redirect()->route('master.kategori-komoditas.index')->with('success', 'Kategori komoditas berhasil diperbarui.');
    }

    public function destroy(KategoriKomoditas $kategoriKomoditas): RedirectResponse
    {
        DB::transaction(function () use ($kategoriKomoditas) {
            $masterIds = $kategoriKomoditas->masterKomoditas()->pluck('id')->all();

            if (! empty($masterIds)) {
                $itemIds = DB::table('item_komoditas')->whereIn('id_master_komoditas', $masterIds)->pluck('id')->all();

                if (! empty($itemIds)) {
                    DB::table('potensi_produksi_petani')->whereIn('item_komoditas_id', $itemIds)->delete();
                    if (Schema::hasTable('survei_pertanyaan_komoditas')) {
                        DB::table('survei_pertanyaan_komoditas')->whereIn('item_komoditas_id', $itemIds)->delete();
                    }
                    if (Schema::hasTable('referensi_komoditas')) {
                        DB::table('referensi_komoditas')->whereIn('item_komoditas_id', $itemIds)->delete();
                    }
                    DB::table('item_komoditas')->whereIn('id', $itemIds)->delete();
                }

                DB::table('master_komoditas')->whereIn('id', $masterIds)->delete();
            }

            $kategoriKomoditas->delete();
        });

        return redirect()->route('master.kategori-komoditas.index')->with('success', 'Kategori beserta master dan item terkait berhasil dihapus.');
    }
}
