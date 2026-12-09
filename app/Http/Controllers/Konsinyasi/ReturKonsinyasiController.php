<?php

namespace App\Http\Controllers\Konsinyasi;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Konsinyasi\KartuKonsinyasi;
use App\Models\Konsinyasi\ReturKonsinyasi;
use App\Models\Konsinyasi\StokKonsinyasi;
use App\Services\StokBatchService;
use App\Services\StokService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReturKonsinyasiController extends Controller
{
    use ResolvesEntitasAktif;

    public function index(Request $request): View
    {
        $entitasId = $this->requireEntitasAktifId();
        $filters = $request->validate([
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        $query = ReturKonsinyasi::query()
            ->where(function ($query) use ($entitasId): void {
                $query->where('id_entitas_pemilik', $entitasId)
                    ->orWhere('id_entitas_pencatat', $entitasId);
            })
            ->with([
                'stokKonsinyasi.barang.satuanDasar',
                'stokKonsinyasi.kiriman.koperasiPemilik',
                'stokKonsinyasi.kiriman.pihakPemilik',
                'stokKonsinyasi.kiriman.koperasiPenerima',
            ])
            ->when($filters['bulan'] ?? null, fn ($query, $bulan) => $query->whereMonth('tanggal', $bulan))
            ->when($filters['tahun'] ?? null, fn ($query, $tahun) => $query->whereYear('tanggal', $tahun));
        $items = $query->latest('id_retur_konsinyasi')->paginate(15)->withQueryString();

        return view('konsinyasi.retur.index', [
            'items' => $items,
            'title' => 'Retur Konsinyasi',
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        $entitasId = $this->requireEntitasAktifId();
        $stok = $this->stokYangBolehDiretur($entitasId)
            ->with([
                'barang.satuanDasar',
                'kiriman.koperasiPemilik',
                'kiriman.pihakPemilik',
                'kiriman.koperasiPenerima',
            ])
            ->orderBy('id_stok_konsinyasi')
            ->get();

        return view('konsinyasi.retur.create', [
            'items' => $stok,
            'selectedId' => (int) $request->query('stok', 0),
            'title' => 'Catat Retur Konsinyasi',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id_stok_konsinyasi' => ['required', 'integer', 'exists:stok_konsinyasi,id_stok_konsinyasi'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'qty_dikembalikan' => ['required', 'numeric', 'gt:0'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);
        $entitasId = $this->requireEntitasAktifId();

        $retur = DB::transaction(function () use ($validated, $entitasId): ReturKonsinyasi {
            $stok = StokKonsinyasi::query()
                ->with('kiriman')
                ->whereKey($validated['id_stok_konsinyasi'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->pastikanBerwenangMencatat($stok, $entitasId);

            if ($stok->kiriman?->status_posting !== 'T') {
                throw ValidationException::withMessages([
                    'id_stok_konsinyasi' => 'Retur hanya dapat dicatat untuk barang titipan yang sudah diposting.',
                ]);
            }

            if (bccomp((string) $stok->qty_sisa, (string) $validated['qty_dikembalikan'], 4) < 0) {
                throw ValidationException::withMessages([
                    'qty_dikembalikan' => 'Jumlah retur melebihi sisa stok konsinyasi.',
                ]);
            }

            $qtySisa = bcsub((string) $stok->qty_sisa, (string) $validated['qty_dikembalikan'], 4);
            $qtyRetur = bcadd((string) $stok->qty_retur, (string) $validated['qty_dikembalikan'], 4);
            $retur = ReturKonsinyasi::query()->create([
                'kode_retur' => 'RKN-'.Str::ulid(),
                'id_stok_konsinyasi' => $stok->id_stok_konsinyasi,
                'id_entitas_pemilik' => $stok->id_entitas_pemilik,
                'id_entitas_pencatat' => $entitasId,
                'id_pengguna' => auth()->id(),
                'tanggal' => $validated['tanggal'],
                'qty_dikembalikan' => $validated['qty_dikembalikan'],
                'catatan' => $validated['catatan'] ?? null,
            ]);

            $stok->update([
                'qty_retur' => $qtyRetur,
                'qty_sisa' => $qtySisa,
                'status' => bccomp($qtySisa, '0', 4) === 0
                    ? (bccomp($qtyRetur, '0', 4) > 0 ? 'dikembalikan' : 'habis')
                    : 'aktif',
            ]);

            KartuKonsinyasi::query()->create([
                'id_stok_konsinyasi' => $stok->id_stok_konsinyasi,
                'tanggal' => $validated['tanggal'],
                'jenis_mutasi' => 'RETUR',
                'ref_tipe' => 'RETUR_KONSINYASI',
                'ref_id' => $retur->id_retur_konsinyasi,
                'qty' => $validated['qty_dikembalikan'],
                'harga_titip_satuan' => $stok->harga_titip_satuan,
                'harga_jual_satuan' => $stok->harga_jual_satuan,
                'saldo_qty' => $qtySisa,
                'created_at' => now(),
            ]);

            if (
                $stok->kiriman?->jenis_pemilik === 'entitas'
                && $stok->id_entitas_pemilik
                && $stok->kiriman?->id_gudang_asal
            ) {
                $entitasPemilik = (int) $stok->id_entitas_pemilik;
                $gudangAsal = (int) $stok->kiriman->id_gudang_asal;
                $qtyMasuk = number_format((float) $validated['qty_dikembalikan'], 4, '.', '');
                $hargaSatuan = number_format((float) $stok->hpp_pemilik, 4, '.', '');

                $kartuPemilik = app(StokService::class)->masuk(
                    entitasId: $entitasPemilik,
                    gudangId: $gudangAsal,
                    barangId: (int) $stok->id_barang,
                    qty: $qtyMasuk,
                    hargaSatuan: $hargaSatuan,
                    refTipe: 'RETUR_KONSINYASI',
                    refId: (int) $retur->id_retur_konsinyasi,
                    createdBy: auth()->id(),
                    tanggal: $validated['tanggal'],
                );

                $stokBatch = app(StokBatchService::class);
                if ($stokBatch->pelacakanAktif($entitasPemilik, (int) $stok->id_barang)) {
                    $stokBatch->catatPenerimaanTanpaRincian(
                        gudangId: $gudangAsal,
                        barangId: (int) $stok->id_barang,
                        qty: $qtyMasuk,
                        idKartu: (int) $kartuPemilik->id_kartu,
                        refId: (int) $retur->id_retur_konsinyasi,
                    );
                }
            }

            return $retur;
        });

        return redirect()->route('konsinyasi.retur.index')
            ->with('success', "Retur {$retur->kode_retur} berhasil dicatat.");
    }

    private function stokYangBolehDiretur(int $entitasId)
    {
        return StokKonsinyasi::query()
            ->where('status', 'aktif')
            ->where('qty_sisa', '>', 0)
            ->whereHas('kiriman', function ($query) use ($entitasId): void {
                $query->where('status_posting', 'T')
                    ->where(function ($owner) use ($entitasId): void {
                        $owner->where(function ($entityOwner) use ($entitasId): void {
                            $entityOwner->where('jenis_pemilik', 'entitas')
                                ->where('id_entitas_pemilik', $entitasId);
                        })->orWhere(function ($personOwner) use ($entitasId): void {
                            $personOwner->where('jenis_pemilik', 'pihak')
                                ->where('id_entitas_penerima', $entitasId);
                        });
                    });
            });
    }

    private function pastikanBerwenangMencatat(StokKonsinyasi $stok, int $entitasId): void
    {
        $kiriman = $stok->kiriman;
        $isPemilikEntitas = $kiriman?->jenis_pemilik === 'entitas'
            && (int) $kiriman->id_entitas_pemilik === $entitasId;
        $isTitipanPeroranganYangDikembalikan = $kiriman?->jenis_pemilik === 'pihak'
            && (int) $kiriman->id_entitas_penerima === $entitasId;

        abort_unless($isPemilikEntitas || $isTitipanPeroranganYangDikembalikan, 403);

        if (bccomp((string) $stok->qty_sisa, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'id_stok_konsinyasi' => 'Tidak ada sisa stok konsinyasi yang dapat diretur.',
            ]);
        }
    }
}
