<?php

namespace App\Http\Controllers\Konsinyasi;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Konsinyasi\SetoranKonsinyasi;
use App\Models\Konsinyasi\StokKonsinyasi;
use App\Models\Master\KasBank;
use App\Models\Tenant\Entitas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SetoranKonsinyasiController extends Controller
{
    use ResolvesEntitasAktif;

    public function index(Request $request): View
    {
        $entitasId = $this->requireEntitasAktifId();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'status' => ['nullable', 'in:F,T'],
        ]);

        $query = $this->querySetoranEntitasAktif($entitasId);

        if ($search = trim((string) ($filters['q'] ?? ''))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('kode_setoran', 'like', "%{$search}%")
                    ->orWhere('catatan', 'like', "%{$search}%")
                    ->orWhereHas('koperasiPenyetor', fn ($entitas) => $entitas->where('nama_entitas', 'like', "%{$search}%"))
                    ->orWhereHas('koperasiPenerimaDana', fn ($entitas) => $entitas->where('nama_entitas', 'like', "%{$search}%"));
            });
        }

        $query->when($filters['bulan'] ?? null, fn ($builder, $bulan) => $builder->whereMonth('tanggal', $bulan))
            ->when($filters['tahun'] ?? null, fn ($builder, $tahun) => $builder->whereYear('tanggal', $tahun))
            ->when($filters['status'] ?? null, fn ($builder, $status) => $builder->where('status_posting', $status));

        $items = $query->latest('id_setoran')->paginate(15)->withQueryString();

        $totalDisetor = (float) SetoranKonsinyasi::query()
            ->where('id_entitas_penyetor', $entitasId)
            ->sum('total_nilai');
        $totalDiterima = (float) SetoranKonsinyasi::query()
            ->where('id_entitas_penerima_dana', $entitasId)
            ->sum('total_nilai');
        $jumlahBelumPosting = SetoranKonsinyasi::query()
            ->where(function ($builder) use ($entitasId): void {
                $builder->where('id_entitas_penyetor', $entitasId)
                    ->orWhere('id_entitas_penerima_dana', $entitasId);
            })
            ->where('status_posting', 'F')
            ->count();

        return view('konsinyasi.setoran.index', [
            'items' => $items,
            'filters' => $filters,
            'entitasId' => $entitasId,
            'ringkasan' => [
                'total_disetor' => $totalDisetor,
                'total_diterima' => $totalDiterima,
                'belum_posting' => $jumlahBelumPosting,
            ],
            'title' => 'Setoran Hasil Konsinyasi',
        ]);
    }

    public function create(Request $request): View
    {
        $entitasId = $this->requireEntitasAktifId();

        return view('konsinyasi.setoran.create', $this->formOptions($entitasId) + [
            'selectedPenerimaId' => (int) $request->query('penerima', 0),
            'title' => 'Catat Setoran Konsinyasi',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $entitasId = $this->requireEntitasAktifId();
        $data = $this->validateData($request);
        $this->validateOwnership($data, $entitasId);

        $setoran = DB::transaction(function () use ($data, $entitasId): SetoranKonsinyasi {
            return SetoranKonsinyasi::query()->create([
                'kode_setoran' => trim($data['kode_setoran']),
                'id_entitas_penyetor' => $entitasId,
                'id_entitas_penerima_dana' => (int) $data['id_entitas_penerima_dana'],
                'tanggal' => $data['tanggal'],
                'total_nilai' => number_format((float) $data['total_nilai'], 2, '.', ''),
                'id_kas_bank_penyetor' => (int) $data['id_kas_bank_penyetor'],
                'id_kas_bank_penerima' => (int) $data['id_kas_bank_penerima'],
                'status_posting' => 'F',
                'catatan' => $data['catatan'] ?? null,
                'created_at' => now(),
            ]);
        });

        return redirect()
            ->route('konsinyasi.setoran.show', $setoran->id_setoran)
            ->with('success', "Setoran {$setoran->kode_setoran} berhasil dicatat (Belum diposting). Posting jurnal tetap diproses melalui modul Keuangan.");
    }

    public function show(int|string $id): View
    {
        $entitasId = $this->requireEntitasAktifId();
        $item = $this->querySetoranEntitasAktif($entitasId)->findOrFail($id);

        return view('konsinyasi.setoran.show', [
            'item' => $item,
            'entitasId' => $entitasId,
            'bolehUbah' => (int) $item->id_entitas_penyetor === $entitasId && $item->status_posting !== 'T',
            'title' => 'Detail Setoran Konsinyasi',
        ]);
    }

    public function edit(int|string $id): View
    {
        $entitasId = $this->requireEntitasAktifId();
        $item = $this->querySetoranEntitasAktif($entitasId)->findOrFail($id);

        abort_unless((int) $item->id_entitas_penyetor === $entitasId, 403);
        abort_if($item->status_posting === 'T', 403, 'Setoran yang sudah diposting tidak dapat diubah.');

        return view('konsinyasi.setoran.create', $this->formOptions($entitasId) + [
            'item' => $item,
            'selectedPenerimaId' => (int) $item->id_entitas_penerima_dana,
            'title' => 'Ubah Setoran Konsinyasi',
        ]);
    }

    public function update(Request $request, int|string $id): RedirectResponse
    {
        $entitasId = $this->requireEntitasAktifId();
        $data = $this->validateData($request, (int) $id);
        $this->validateOwnership($data, $entitasId);

        $updated = DB::transaction(function () use ($data, $id, $entitasId): bool {
            $setoran = $this->querySetoranEntitasAktif($entitasId)
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless((int) $setoran->id_entitas_penyetor === $entitasId, 403);

            if ($setoran->status_posting === 'T') {
                return false;
            }

            $setoran->update([
                'kode_setoran' => trim($data['kode_setoran']),
                'id_entitas_penerima_dana' => (int) $data['id_entitas_penerima_dana'],
                'tanggal' => $data['tanggal'],
                'total_nilai' => number_format((float) $data['total_nilai'], 2, '.', ''),
                'id_kas_bank_penyetor' => (int) $data['id_kas_bank_penyetor'],
                'id_kas_bank_penerima' => (int) $data['id_kas_bank_penerima'],
                'catatan' => $data['catatan'] ?? null,
            ]);

            return true;
        });

        if (! $updated) {
            return redirect()
                ->route('konsinyasi.setoran.show', $id)
                ->withErrors(['edit' => 'Setoran yang sudah diposting tidak dapat diubah.']);
        }

        return redirect()
            ->route('konsinyasi.setoran.show', $id)
            ->with('success', 'Draft setoran konsinyasi berhasil diperbarui.');
    }

    public function destroy(int|string $id): RedirectResponse
    {
        $entitasId = $this->requireEntitasAktifId();

        $kodeSetoran = DB::transaction(function () use ($id, $entitasId): string {
            $setoran = $this->querySetoranEntitasAktif($entitasId)
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless((int) $setoran->id_entitas_penyetor === $entitasId, 403);
            abort_if($setoran->status_posting === 'T', 403, 'Setoran yang sudah diposting tidak dapat dihapus.');

            $kode = $setoran->kode_setoran;
            $setoran->delete();

            return $kode;
        });

        return redirect()
            ->route('konsinyasi.setoran.index')
            ->with('success', "Draft setoran {$kodeSetoran} berhasil dihapus.");
    }

    private function querySetoranEntitasAktif(int $entitasId)
    {
        return SetoranKonsinyasi::query()
            ->with(['koperasiPenyetor', 'koperasiPenerimaDana', 'kasBankPenyetor', 'kasBankPenerima'])
            ->where(function ($query) use ($entitasId): void {
                $query->where('id_entitas_penyetor', $entitasId)
                    ->orWhere('id_entitas_penerima_dana', $entitasId);
            });
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        $kodeRule = Rule::unique('setoran_konsinyasi', 'kode_setoran');
        if ($id !== null) {
            $kodeRule->ignore($id, 'id_setoran');
        }

        return $request->validate([
            'kode_setoran' => ['required', 'string', 'max:30', $kodeRule],
            'id_entitas_penerima_dana' => ['required', 'integer', 'exists:entitas,id_entitas'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'total_nilai' => ['required', 'numeric', 'regex:/^\\d{1,16}(?:\\.\\d{1,2})?$/', 'gt:0'],
            'id_kas_bank_penyetor' => ['required', 'integer', 'exists:master_kas_bank,id_kas_bank'],
            'id_kas_bank_penerima' => ['required', 'integer', 'exists:master_kas_bank,id_kas_bank'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function validateOwnership(array $data, int $entitasId): void
    {
        $penerimaId = (int) $data['id_entitas_penerima_dana'];
        if ($penerimaId === $entitasId) {
            throw ValidationException::withMessages([
                'id_entitas_penerima_dana' => 'Desa penerima dana harus berbeda dengan desa penyetor.',
            ]);
        }

        $penerimaAktif = Entitas::query()
            ->where('id_entitas', $penerimaId)
            ->where('is_active', true)
            ->exists();

        if (! $penerimaAktif) {
            throw ValidationException::withMessages([
                'id_entitas_penerima_dana' => 'Desa penerima dana harus merupakan entitas yang aktif.',
            ]);
        }

        $kasPenyetorValid = KasBank::query()
            ->withoutGlobalScopes()
            ->where('id_kas_bank', $data['id_kas_bank_penyetor'])
            ->where('id_entitas', $entitasId)
            ->where('is_active', true)
            ->exists();

        if (! $kasPenyetorValid) {
            throw ValidationException::withMessages([
                'id_kas_bank_penyetor' => 'Akun kas/bank penyetor harus aktif dan milik desa penyetor.',
            ]);
        }

        $kasPenerimaValid = KasBank::query()
            ->withoutGlobalScopes()
            ->where('id_kas_bank', $data['id_kas_bank_penerima'])
            ->where('id_entitas', $penerimaId)
            ->where('is_active', true)
            ->exists();

        if (! $kasPenerimaValid) {
            throw ValidationException::withMessages([
                'id_kas_bank_penerima' => 'Akun kas/bank penerima harus aktif dan milik desa penerima dana.',
            ]);
        }
    }

    private function formOptions(int $entitasId): array
    {
        $entitasPenyetor = Entitas::query()->findOrFail($entitasId);
        $entitasPenerima = Entitas::query()
            ->where('is_active', true)
            ->where('id_entitas', '!=', $entitasId)
            ->orderBy('nama_entitas')
            ->get();

        $kasBankPenyetor = KasBank::query()
            ->withoutGlobalScopes()
            ->where('id_entitas', $entitasId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('jenis')
            ->orderBy('nama')
            ->get();

        $kasBankPenerima = KasBank::query()
            ->withoutGlobalScopes()
            ->where('id_entitas', '!=', $entitasId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('jenis')
            ->orderBy('nama')
            ->get();

        $stokTerjualPerPemilik = StokKonsinyasi::query()
            ->with('kiriman.koperasiPemilik')
            ->where('id_entitas_penerima', $entitasId)
            ->whereNotNull('id_entitas_pemilik')
            ->where('qty_terjual', '>', 0)
            ->get()
            ->groupBy('id_entitas_pemilik');

        $setoranPerPenerima = SetoranKonsinyasi::query()
            ->where('id_entitas_penyetor', $entitasId)
            ->get()
            ->groupBy('id_entitas_penerima_dana');

        $ringkasanMitra = $stokTerjualPerPemilik->map(function ($rows, $pemilikId) use ($setoranPerPenerima): array {
            $nilaiTerjual = '0.00';
            foreach ($rows as $row) {
                $nilaiBaris = bcmul((string) $row->qty_terjual, (string) $row->harga_titip_satuan, 2);
                $nilaiTerjual = bcadd($nilaiTerjual, $nilaiBaris, 2);
            }

            $setoranMitra = $setoranPerPenerima->get($pemilikId, collect());
            $totalSetoran = '0.00';
            foreach ($setoranMitra as $setoran) {
                $totalSetoran = bcadd($totalSetoran, (string) $setoran->total_nilai, 2);
            }

            return [
                'id_entitas' => (int) $pemilikId,
                'nama_entitas' => $rows->first()?->kiriman?->koperasiPemilik?->nama_entitas ?? 'Entitas #'.$pemilikId,
                'nilai_terjual' => (float) $nilaiTerjual,
                'total_setoran' => (float) $totalSetoran,
                'sisa_belum_disetor' => (float) bcsub($nilaiTerjual, $totalSetoran, 2),
            ];
        })->values();

        return [
            'entitasPenyetor' => $entitasPenyetor,
            'entitasPenerima' => $entitasPenerima,
            'kasBankPenyetor' => $kasBankPenyetor,
            'kasBankPenerimaData' => $kasBankPenerima->map(fn (KasBank $kas) => [
                'id' => $kas->id_kas_bank,
                'entitas' => $kas->id_entitas,
                'nama' => $kas->nama,
                'jenis' => $kas->jenis,
                'no_rekening' => $kas->no_rekening,
            ])->values(),
            'ringkasanMitra' => $ringkasanMitra,
        ];
    }
}
