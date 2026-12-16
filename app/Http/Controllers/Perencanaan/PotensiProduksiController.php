<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Master\Komoditas;
use App\Models\Perencanaan\KetersediaanKomoditas;
use App\Models\Tenant\Wilayah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PotensiProduksiController extends Controller
{
    use ResolvesWilayahAktif;

    public function index(Request $request): View
    {
        $idWilayahAsal = $this->wilayahAktifId();
        $daftarWilayah = Wilayah::where('tingkat', 'desa')->orderBy('nama')->get();
        if (! $daftarWilayah->contains('id', $idWilayahAsal)) {
            $wilayahAktif = Wilayah::find($idWilayahAsal);
            if ($wilayahAktif) {
                $daftarWilayah->prepend($wilayahAktif);
            }
        }

        $validated = $request->validate([
            'id_wilayah' => ['nullable', 'integer'],
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'kategori' => ['nullable', 'in:pertanian,perkebunan,peternakan,perikanan'],
        ]);

        $idWilayah = $idWilayahAsal;
        if (array_key_exists('id_wilayah', $validated) && $validated['id_wilayah'] !== null) {
            $idWilayahDiminta = (int) $validated['id_wilayah'];
            abort_unless($daftarWilayah->contains('id', $idWilayahDiminta), 404);
            $idWilayah = $idWilayahDiminta;
        }
        $isKomparasi = ($idWilayah !== $idWilayahAsal);
        $wilayah = Wilayah::find($idWilayah);

        $tahun = (int) ($validated['tahun'] ?? 2026);
        $bulan = $request->filled('bulan') ? (int) $request->query('bulan') : null;
        $idKomoditas = $request->filled('id_komoditas') ? (int) $request->query('id_komoditas') : null;
        $search = $request->query('q');
        $kategori = $validated['kategori'] ?? null;

        $query = KetersediaanKomoditas::with(['komoditas', 'sesiSurvei'])
            ->where('id_wilayah', $idWilayah)
            ->where('tahun', $tahun)
            ->when($kategori, fn ($q) => $q->whereHas('komoditas', fn ($komoditas) => $komoditas->where('kategori', $kategori)));

        if ($bulan !== null) {
            $query->where('bulan', $bulan);
        }

        if ($idKomoditas !== null) {
            $query->where('id_komoditas', $idKomoditas);
        }

        if (!empty($search)) {
            $query->whereHas('komoditas', fn ($q) => $q->where('nama', 'like', "%{$search}%"));
        }

        $items = (clone $query)->orderBy('bulan', 'asc')
            ->orderBy('id_komoditas', 'asc')
            ->paginate(15)
            ->withQueryString();

        $daftarTahun = KetersediaanKomoditas::where('id_wilayah', $idWilayah)
            ->distinct()
            ->pluck('tahun')
            ->merge(range(2025, 2030))
            ->push($tahun)
            ->map(fn ($tahunData) => (int) $tahunData)
            ->unique()
            ->sortDesc()
            ->values();

        $baseStat = KetersediaanKomoditas::where('id_wilayah', $idWilayah)
            ->where('tahun', $tahun)
            ->when($kategori, fn ($q) => $q->whereHas('komoditas', fn ($komoditas) => $komoditas->where('kategori', $kategori)));
        $totalCatatan = (clone $baseStat)->when($bulan, fn ($q) => $q->where('bulan', $bulan))->count();
        $totalVolume = (float) (clone $baseStat)->when($bulan, fn ($q) => $q->where('bulan', $bulan))->sum('jumlah_produksi');
        $jumlahKomoditas = (clone $baseStat)->when($bulan, fn ($q) => $q->where('bulan', $bulan))->distinct('id_komoditas')->count('id_komoditas');

        $daftarKomoditas = Komoditas::where('is_active', true)
            ->when($kategori, fn ($q) => $q->where('kategori', $kategori))
            ->orderBy('nama')
            ->get();
        $daftarSatuan = $this->daftarSatuan();

        return view('perencanaan.potensi-produksi.index', [
            'items' => $items,
            'wilayah' => $wilayah,
            'daftarWilayah' => $daftarWilayah,
            'idWilayah' => $idWilayah,
            'idWilayahAsal' => $idWilayahAsal,
            'isKomparasi' => $isKomparasi,
            'tahun' => $tahun,
            'daftarTahun' => $daftarTahun,
            'bulan' => $bulan,
            'idKomoditas' => $idKomoditas,
            'kategori' => $kategori,
            'search' => $search,
            'daftarKategori' => [
                'pertanian' => 'Pertanian',
                'perkebunan' => 'Perkebunan',
                'peternakan' => 'Peternakan',
                'perikanan' => 'Perikanan',
            ],
            'daftarKomoditas' => $daftarKomoditas,
            'daftarSatuan' => $daftarSatuan,
            'totalCatatan' => $totalCatatan,
            'totalVolume' => $totalVolume,
            'jumlahKomoditas' => $jumlahKomoditas,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'id_komoditas' => ['required', 'exists:komoditas,id'],
            'jumlah_produksi' => ['required', 'numeric', 'min:0'],
            'satuan' => ['nullable', 'string', 'max:20'],
        ]);

        $idWilayah = $this->wilayahAktifId();
        $komoditas = Komoditas::findOrFail((int) $validated['id_komoditas']);
        $satuanBaku = $this->satuanBaku($komoditas);
        $satuanDikirim = trim((string) ($validated['satuan'] ?? ''));

        if ($satuanDikirim !== '' && $this->normalisasiSatuan($satuanDikirim) !== $this->normalisasiSatuan($satuanBaku)) {
            throw ValidationException::withMessages([
                'satuan' => "Produksi {$komoditas->nama} harus menggunakan satuan baku {$satuanBaku}.",
            ]);
        }

        $recordSebelumnya = KetersediaanKomoditas::where('id_wilayah', $idWilayah)
            ->where('id_komoditas', (int) $validated['id_komoditas'])
            ->where('tahun', (int) $validated['tahun'])
            ->where('bulan', (int) $validated['bulan'])
            ->first();

        if ($recordSebelumnya && $this->normalisasiSatuan($recordSebelumnya->satuan) !== $this->normalisasiSatuan($satuanBaku)) {
            throw ValidationException::withMessages([
                'satuan' => 'Catatan lama memiliki satuan berbeda. Periksa dan sesuaikan jumlah serta satuannya sebelum menyimpan ulang.',
            ]);
        }

        KetersediaanKomoditas::updateOrCreate(
            [
                'id_wilayah' => $idWilayah,
                'id_komoditas' => (int) $validated['id_komoditas'],
                'tahun' => (int) $validated['tahun'],
                'bulan' => (int) $validated['bulan'],
            ],
            [
                'jumlah_produksi' => (float) $validated['jumlah_produksi'],
                'satuan' => $satuanBaku,
                'created_at' => now(),
            ]
        );

        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ][$validated['bulan']] ?? $validated['bulan'];

        return redirect()->route('perencanaan.potensi-produksi.index', [
            'tahun' => $validated['tahun'],
            'bulan' => $validated['bulan'],
        ])->with('status', "Data potensi produksi panen {$namaBulan} {$validated['tahun']} berhasil disimpan.");
    }

    public function storeKomoditas(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'kategori' => ['required', 'in:pertanian,perkebunan,peternakan,perikanan'],
            'satuan_standar' => ['required', 'string', 'max:20', Rule::in($this->daftarSatuan())],
        ]);

        $nama = trim($validated['nama']);
        $satuanBaku = strtoupper(trim($validated['satuan_standar']));
        $komoditas = Komoditas::firstOrCreate(
            ['nama' => $nama],
            ['kategori' => $validated['kategori'], 'satuan_standar' => $satuanBaku, 'is_active' => true]
        );

        if (trim((string) $komoditas->satuan_standar) === '') {
            $satuanLamaBerbeda = KetersediaanKomoditas::where('id_komoditas', $komoditas->id)
                ->pluck('satuan')
                ->first(fn ($satuan) => $this->normalisasiSatuan($satuan) !== $this->normalisasiSatuan($satuanBaku));

            if ($satuanLamaBerbeda !== null) {
                throw ValidationException::withMessages([
                    'satuan_standar' => "Catatan panen lama masih memakai satuan {$satuanLamaBerbeda}. Samakan catatan tersebut terlebih dahulu; jumlah tidak dikonversi otomatis.",
                ]);
            }

            $komoditas->update(['satuan_standar' => $satuanBaku]);
        }

        if ($this->normalisasiSatuan($komoditas->satuan_standar) !== $this->normalisasiSatuan($satuanBaku)) {
            throw ValidationException::withMessages([
                'satuan_standar' => "Komoditas {$komoditas->nama} sudah menggunakan satuan baku {$komoditas->satuan_standar}.",
            ]);
        }

        return response()->json([
            'id' => $komoditas->id,
            'nama' => $komoditas->nama,
            'kategori' => $komoditas->kategori,
            'satuan_standar' => $komoditas->satuan_standar,
            'created' => $komoditas->wasRecentlyCreated,
        ], $komoditas->wasRecentlyCreated ? 201 : 200);
    }

    public function updateSatuanKomoditas(Request $request, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'satuan_standar' => ['required', 'string', 'max:20', Rule::in($this->daftarSatuan())],
        ]);
        $komoditas = Komoditas::findOrFail($id);
        $satuanBaku = strtoupper(trim($validated['satuan_standar']));
        $satuanSaatIni = $this->normalisasiSatuan($komoditas->satuan_standar);

        if ($satuanSaatIni !== '' && $satuanSaatIni !== $this->normalisasiSatuan($satuanBaku)) {
            throw ValidationException::withMessages([
                'satuan_standar' => "Komoditas {$komoditas->nama} sudah memiliki satuan baku {$komoditas->satuan_standar}.",
            ]);
        }

        $satuanLamaBerbeda = KetersediaanKomoditas::where('id_komoditas', $komoditas->id)
            ->pluck('satuan')
            ->first(fn ($satuan) => $this->normalisasiSatuan($satuan) !== $this->normalisasiSatuan($satuanBaku));

        if ($satuanLamaBerbeda !== null) {
            throw ValidationException::withMessages([
                'satuan_standar' => "Catatan panen lama masih memakai satuan {$satuanLamaBerbeda}. Samakan catatan tersebut terlebih dahulu; jumlah tidak dikonversi otomatis.",
            ]);
        }

        if ($satuanSaatIni === '') {
            $komoditas->update(['satuan_standar' => $satuanBaku]);
        }

        return response()->json([
            'id' => $komoditas->id,
            'satuan_standar' => $komoditas->satuan_standar,
        ]);
    }

    public function update(Request $request, int|string $id): RedirectResponse
    {
        $idWilayah = $this->wilayahAktifId();
        $record = KetersediaanKomoditas::where('id_wilayah', $idWilayah)->findOrFail($id);

        $validated = $request->validate([
            'jumlah_produksi' => ['required', 'numeric', 'min:0'],
            'satuan' => ['required', 'string', 'max:20'],
            'kategori' => ['required', 'in:pertanian,perkebunan,peternakan,perikanan'],
        ]);

        $satuanTersediaUntukRecord = array_merge(
            $this->daftarSatuan(),
            [$this->normalisasiSatuan($record->satuan)]
        );
        if (! in_array($this->normalisasiSatuan($validated['satuan']), $satuanTersediaUntukRecord, true)) {
            throw ValidationException::withMessages([
                'satuan' => 'Pilih satuan dari daftar satuan yang tersedia.',
            ]);
        }

        $satuanBaku = $record->komoditas?->satuan_standar;
        if ($satuanBaku && $this->normalisasiSatuan($validated['satuan']) !== $this->normalisasiSatuan($satuanBaku)) {
            throw ValidationException::withMessages([
                'satuan' => "Komoditas ini menggunakan satuan baku {$satuanBaku}. Sesuaikan jumlah secara manual jika perlu; sistem tidak melakukan konversi.",
            ]);
        }

        $record->update([
            'jumlah_produksi' => (float) $validated['jumlah_produksi'],
            'satuan' => $satuanBaku ?: strtoupper(trim($validated['satuan'])),
        ]);
        $record->komoditas()->update(['kategori' => $validated['kategori']]);

        return back()->with('status', "Data produksi panen komoditas " . ($record->komoditas?->nama ?? '') . " berhasil diperbarui.");
    }

    public function destroy(int|string $id): RedirectResponse
    {
        $idWilayah = $this->wilayahAktifId();
        $record = KetersediaanKomoditas::where('id_wilayah', $idWilayah)->findOrFail($id);
        $namaKomoditas = $record->komoditas?->nama ?? 'Komoditas';

        $record->delete();

        return back()->with('status', "Catatan potensi panen {$namaKomoditas} berhasil dihapus.");
    }

    private function daftarSatuan(): array
    {
        $satuan = DB::table('satuan')
            ->where('is_active', true)
            ->pluck('kode_satuan')
            ->map(fn ($kode) => strtoupper(trim((string) $kode)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $satuan ?: ['KG', 'LTR', 'BUTIR', 'TON', 'IKAT'];
    }

    private function satuanBaku(Komoditas $komoditas): string
    {
        $satuanBaku = trim((string) $komoditas->satuan_standar);
        if ($satuanBaku === '') {
            throw ValidationException::withMessages([
                'id_komoditas' => "Tetapkan satuan baku untuk komoditas {$komoditas->nama} sebelum mencatat hasil panen.",
            ]);
        }

        return $satuanBaku;
    }

    private function normalisasiSatuan(?string $satuan): string
    {
        return strtoupper(trim((string) $satuan));
    }
}
