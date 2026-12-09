<?php

namespace App\Http\Controllers\Konsinyasi;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Konsinyasi\SetoranKonsinyasi;
use App\Models\Konsinyasi\StokKonsinyasi;
use App\Models\Tenant\Entitas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RekonsiliasiController extends Controller
{
    use ResolvesEntitasAktif;

    public function index(Request $request): View
    {
        $entitasId = $this->requireEntitasAktifId();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'peran' => ['nullable', 'in:semua,pemilik,penerima'],
            'hanya_selisih' => ['nullable', 'in:0,1'],
        ]);

        $peran = $filters['peran'] ?? 'semua';
        $search = trim((string) ($filters['q'] ?? ''));
        $hanyaSelisih = ($filters['hanya_selisih'] ?? '0') === '1';

        $stokRekonsiliasi = $this->bangunRekonsiliasiStok($entitasId, $peran, $search);
        $setoranRekonsiliasi = $this->bangunRekonsiliasiSetoran($entitasId, $peran, $search);
        $selisihBukuPembantu = $this->ambilSelisihBukuPembantu($entitasId, $peran, $search);

        $ringkasan = [
            'total_stok' => $stokRekonsiliasi->count(),
            'stok_selisih' => $stokRekonsiliasi->where('cocok', false)->count(),
            'total_mitra' => $setoranRekonsiliasi->count(),
            'mitra_belum_cocok' => $setoranRekonsiliasi->filter(fn (array $row): bool => ! $row['cocok_total'])->count(),
            'selisih_keuangan' => $selisihBukuPembantu->count(),
        ];

        if ($hanyaSelisih) {
            $stokRekonsiliasi = $stokRekonsiliasi->where('cocok', false)->values();
            $setoranRekonsiliasi = $setoranRekonsiliasi->filter(
                fn (array $row): bool => ! $row['cocok_total'] || ! $row['cocok_posting']
            )->values();
        }

        return view('konsinyasi.rekonsiliasi', [
            'entitasId' => $entitasId,
            'filters' => [
                'q' => $search,
                'peran' => $peran,
                'hanya_selisih' => $hanyaSelisih ? '1' : '0',
            ],
            'ringkasan' => $ringkasan,
            'stokRekonsiliasi' => $stokRekonsiliasi,
            'setoranRekonsiliasi' => $setoranRekonsiliasi,
            'selisih' => $selisihBukuPembantu,
            'title' => 'Rekonsiliasi Konsinyasi',
        ]);
    }

    private function bangunRekonsiliasiStok(int $entitasId, string $peran, string $search): Collection
    {
        $query = StokKonsinyasi::query()
            ->with([
                'barang.satuanDasar',
                'kiriman.koperasiPemilik',
                'kiriman.pihakPemilik',
                'kiriman.koperasiPenerima',
            ]);

        $this->terapkanFilterPeran($query, 'id_entitas_pemilik', 'id_entitas_penerima', $entitasId, $peran);

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->whereHas('barang', fn ($barang) => $barang->where('nama_barang', 'like', "%{$search}%"))
                    ->orWhereHas('kiriman', fn ($kiriman) => $kiriman->where('kode_kiriman', 'like', "%{$search}%"))
                    ->orWhereHas('kiriman.koperasiPemilik', fn ($pemilik) => $pemilik->where('nama_entitas', 'like', "%{$search}%"))
                    ->orWhereHas('kiriman.pihakPemilik', fn ($pemilik) => $pemilik->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('kiriman.koperasiPenerima', fn ($penerima) => $penerima->where('nama_entitas', 'like', "%{$search}%"));
            });
        }

        $stokRows = $query->orderByDesc('id_stok_konsinyasi')->get();
        $stokIds = $stokRows->pluck('id_stok_konsinyasi')->all();

        $kartuPerStok = collect();
        $saldoTerakhirPerStok = collect();

        if ($stokIds !== []) {
            $kartuPerStok = DB::table('kartu_konsinyasi')
                ->whereIn('id_stok_konsinyasi', $stokIds)
                ->selectRaw('id_stok_konsinyasi, jenis_mutasi, SUM(qty) as total_qty')
                ->groupBy('id_stok_konsinyasi', 'jenis_mutasi')
                ->get()
                ->groupBy('id_stok_konsinyasi');

            $latestIds = DB::table('kartu_konsinyasi')
                ->whereIn('id_stok_konsinyasi', $stokIds)
                ->selectRaw('MAX(id_kartu_kons) as max_id')
                ->groupBy('id_stok_konsinyasi')
                ->pluck('max_id');

            if ($latestIds->isNotEmpty()) {
                $saldoTerakhirPerStok = DB::table('kartu_konsinyasi')
                    ->whereIn('id_kartu_kons', $latestIds)
                    ->get()
                    ->keyBy('id_stok_konsinyasi');
            }
        }

        return $stokRows->map(function (StokKonsinyasi $row) use ($kartuPerStok, $saldoTerakhirPerStok): array {
            $qtyTitip = number_format((float) $row->qty_titip, 4, '.', '');
            $qtyTerjual = number_format((float) $row->qty_terjual, 4, '.', '');
            $qtyRetur = number_format((float) $row->qty_retur, 4, '.', '');
            $qtySusut = number_format((float) $row->qty_susut, 4, '.', '');
            $qtySisa = number_format((float) $row->qty_sisa, 4, '.', '');

            $totalTerpakai = bcadd(bcadd(bcadd($qtyTerjual, $qtyRetur, 4), $qtySusut, 4), $qtySisa, 4);
            $selisihRumus = bcsub($qtyTitip, $totalTerpakai, 4);
            $rumusCocok = bccomp($selisihRumus, '0', 4) === 0;

            $mutasi = $kartuPerStok->get($row->id_stok_konsinyasi, collect())->keyBy('jenis_mutasi');
            $kartuTerakhir = $saldoTerakhirPerStok->get($row->id_stok_konsinyasi);
            $adaKartu = $mutasi->isNotEmpty();

            $kartuTitip = number_format((float) ($mutasi->get('TITIP')->total_qty ?? 0), 4, '.', '');
            $kartuJual = number_format((float) ($mutasi->get('JUAL')->total_qty ?? 0), 4, '.', '');
            $kartuRetur = number_format((float) ($mutasi->get('RETUR')->total_qty ?? 0), 4, '.', '');
            $kartuSusut = number_format((float) ($mutasi->get('SUSUT')->total_qty ?? 0), 4, '.', '');
            $kartuSaldo = $kartuTerakhir ? number_format((float) $kartuTerakhir->saldo_qty, 4, '.', '') : '0.0000';

            $catatanSelisih = [];
            if (! $rumusCocok) {
                $catatanSelisih[] = "Selisih rumus qty_titip - (terjual+retur+susut+sisa) = {$selisihRumus}";
            }

            if (! $adaKartu && bccomp($qtyTitip, '0', 4) > 0) {
                $catatanSelisih[] = 'Belum ada mutasi pada kartu_konsinyasi';
                $kartuCocok = false;
            } else {
                $kartuCocok = bccomp($kartuTitip, $qtyTitip, 4) === 0
                    && bccomp($kartuJual, $qtyTerjual, 4) === 0
                    && bccomp($kartuRetur, $qtyRetur, 4) === 0
                    && bccomp($kartuSusut, $qtySusut, 4) === 0
                    && bccomp($kartuSaldo, $qtySisa, 4) === 0;

                if (! $kartuCocok) {
                    $catatanSelisih[] = 'Mutasi/saldo kartu_konsinyasi tidak sama dengan posisi stok_konsinyasi';
                }
            }

            $kiriman = $row->kiriman;
            $pemilik = $kiriman?->jenis_pemilik === 'pihak'
                ? ($kiriman->pihakPemilik?->nama ?? 'Penitip')
                : ($kiriman?->koperasiPemilik?->nama_entitas ?? '-');

            return [
                'id_stok_konsinyasi' => (int) $row->id_stok_konsinyasi,
                'id_entitas_penerima' => (int) $row->id_entitas_penerima,
                'kode_kiriman' => $kiriman?->kode_kiriman ?? '-',
                'nama_barang' => $row->barang?->nama_barang ?? '-',
                'satuan' => $row->barang?->satuanDasar?->kode_satuan ?? '',
                'pemilik' => $pemilik,
                'penerima' => $kiriman?->koperasiPenerima?->nama_entitas ?? '-',
                'qty_titip' => (float) $qtyTitip,
                'qty_terjual' => (float) $qtyTerjual,
                'qty_retur' => (float) $qtyRetur,
                'qty_susut' => (float) $qtySusut,
                'qty_sisa' => (float) $qtySisa,
                'selisih_rumus' => (float) $selisihRumus,
                'kartu_saldo' => (float) $kartuSaldo,
                'ada_kartu' => $adaKartu,
                'rumus_cocok' => $rumusCocok,
                'kartu_cocok' => $kartuCocok,
                'cocok' => $rumusCocok && $kartuCocok,
                'catatan' => $catatanSelisih,
            ];
        });
    }

    private function bangunRekonsiliasiSetoran(int $entitasId, string $peran, string $search): Collection
    {
        $stokQuery = StokKonsinyasi::query()
            ->with(['kiriman.koperasiPemilik', 'kiriman.koperasiPenerima'])
            ->whereNotNull('id_entitas_pemilik');

        $this->terapkanFilterPeran($stokQuery, 'id_entitas_pemilik', 'id_entitas_penerima', $entitasId, $peran);
        $stokEntitas = $stokQuery->get();

        $setoranQuery = SetoranKonsinyasi::query()
            ->with(['koperasiPenyetor', 'koperasiPenerimaDana']);

        $this->terapkanFilterPeran($setoranQuery, 'id_entitas_penerima_dana', 'id_entitas_penyetor', $entitasId, $peran);
        $setoranRows = $setoranQuery->get();

        $pasangan = [];

        foreach ($stokEntitas as $stok) {
            $pemilikId = (int) $stok->id_entitas_pemilik;
            $penerimaId = (int) $stok->id_entitas_penerima;
            $key = $pemilikId.':'.$penerimaId;

            if (! isset($pasangan[$key])) {
                $pasangan[$key] = [
                    'id_entitas_pemilik' => $pemilikId,
                    'id_entitas_penerima' => $penerimaId,
                    'nama_pemilik' => $stok->kiriman?->koperasiPemilik?->nama_entitas ?? 'Entitas #'.$pemilikId,
                    'nama_penerima' => $stok->kiriman?->koperasiPenerima?->nama_entitas ?? 'Entitas #'.$penerimaId,
                    'nilai_titip_awal' => '0.00',
                    'nilai_terjual' => '0.00',
                    'nilai_retur' => '0.00',
                    'nilai_susut' => '0.00',
                    'nilai_sisa' => '0.00',
                    'setoran_diposting' => '0.00',
                    'setoran_draft' => '0.00',
                    'jumlah_setoran' => 0,
                ];
            }

            $hargaTitip = (string) $stok->harga_titip_satuan;
            $pasangan[$key]['nilai_titip_awal'] = bcadd($pasangan[$key]['nilai_titip_awal'], bcmul((string) $stok->qty_titip, $hargaTitip, 2), 2);
            $pasangan[$key]['nilai_terjual'] = bcadd($pasangan[$key]['nilai_terjual'], bcmul((string) $stok->qty_terjual, $hargaTitip, 2), 2);
            $pasangan[$key]['nilai_retur'] = bcadd($pasangan[$key]['nilai_retur'], bcmul((string) $stok->qty_retur, $hargaTitip, 2), 2);
            $pasangan[$key]['nilai_susut'] = bcadd($pasangan[$key]['nilai_susut'], bcmul((string) $stok->qty_susut, $hargaTitip, 2), 2);
            $pasangan[$key]['nilai_sisa'] = bcadd($pasangan[$key]['nilai_sisa'], bcmul((string) $stok->qty_sisa, $hargaTitip, 2), 2);
        }

        foreach ($setoranRows as $setoran) {
            $pemilikId = (int) $setoran->id_entitas_penerima_dana;
            $penerimaId = (int) $setoran->id_entitas_penyetor;
            $key = $pemilikId.':'.$penerimaId;

            if (! isset($pasangan[$key])) {
                $pasangan[$key] = [
                    'id_entitas_pemilik' => $pemilikId,
                    'id_entitas_penerima' => $penerimaId,
                    'nama_pemilik' => $setoran->koperasiPenerimaDana?->nama_entitas ?? 'Entitas #'.$pemilikId,
                    'nama_penerima' => $setoran->koperasiPenyetor?->nama_entitas ?? 'Entitas #'.$penerimaId,
                    'nilai_titip_awal' => '0.00',
                    'nilai_terjual' => '0.00',
                    'nilai_retur' => '0.00',
                    'nilai_susut' => '0.00',
                    'nilai_sisa' => '0.00',
                    'setoran_diposting' => '0.00',
                    'setoran_draft' => '0.00',
                    'jumlah_setoran' => 0,
                ];
            }

            if ($setoran->status_posting === 'T') {
                $pasangan[$key]['setoran_diposting'] = bcadd($pasangan[$key]['setoran_diposting'], (string) $setoran->total_nilai, 2);
            } else {
                $pasangan[$key]['setoran_draft'] = bcadd($pasangan[$key]['setoran_draft'], (string) $setoran->total_nilai, 2);
            }
            $pasangan[$key]['jumlah_setoran']++;
        }

        return collect($pasangan)
            ->filter(function (array $row) use ($search): bool {
                if ($search === '') {
                    return true;
                }

                $needle = mb_strtolower($search);

                return str_contains(mb_strtolower($row['nama_pemilik']), $needle)
                    || str_contains(mb_strtolower($row['nama_penerima']), $needle);
            })
            ->map(function (array $row): array {
                $totalSetoran = bcadd($row['setoran_diposting'], $row['setoran_draft'], 2);
                $selisihTotal = bcsub($row['nilai_terjual'], $totalSetoran, 2);
                $selisihPosting = bcsub($row['nilai_terjual'], $row['setoran_diposting'], 2);

                return [
                    'id_entitas_pemilik' => $row['id_entitas_pemilik'],
                    'id_entitas_penerima' => $row['id_entitas_penerima'],
                    'nama_pemilik' => $row['nama_pemilik'],
                    'nama_penerima' => $row['nama_penerima'],
                    'nilai_titip_awal' => (float) $row['nilai_titip_awal'],
                    'nilai_terjual' => (float) $row['nilai_terjual'],
                    'nilai_retur' => (float) $row['nilai_retur'],
                    'nilai_susut' => (float) $row['nilai_susut'],
                    'nilai_sisa' => (float) $row['nilai_sisa'],
                    'setoran_diposting' => (float) $row['setoran_diposting'],
                    'setoran_draft' => (float) $row['setoran_draft'],
                    'total_setoran' => (float) $totalSetoran,
                    'selisih_total' => (float) $selisihTotal,
                    'selisih_posting' => (float) $selisihPosting,
                    'jumlah_setoran' => $row['jumlah_setoran'],
                    'cocok_total' => bccomp($selisihTotal, '0', 2) === 0,
                    'cocok_posting' => bccomp($selisihPosting, '0', 2) === 0,
                ];
            })
            ->values();
    }

    private function ambilSelisihBukuPembantu(int $entitasId, string $peran, string $search): Collection
    {
        $query = DB::table('v_rekonsiliasi_konsinyasi');

        if ($peran === 'pemilik') {
            $query->where('id_entitas_pemilik', $entitasId);
        } elseif ($peran === 'penerima') {
            $query->where('id_entitas_penerima', $entitasId);
        } else {
            $query->where(function ($builder) use ($entitasId): void {
                $builder->where('id_entitas_pemilik', $entitasId)
                    ->orWhere('id_entitas_penerima', $entitasId);
            });
        }

        if ($search !== '') {
            $query->where('kode_kiriman', 'like', "%{$search}%");
        }

        $rows = $query->get();

        $entitasIds = $rows->pluck('id_entitas_pemilik')
            ->merge($rows->pluck('id_entitas_penerima'))
            ->filter()
            ->unique()
            ->values();

        $namaEntitas = $entitasIds->isNotEmpty()
            ? Entitas::query()->whereIn('id_entitas', $entitasIds)->pluck('nama_entitas', 'id_entitas')
            : collect();

        return $rows->map(function (object $row) use ($namaEntitas): array {
            return [
                'id_kiriman' => (int) $row->id_kiriman,
                'kode_kiriman' => $row->kode_kiriman,
                'nama_pemilik' => $namaEntitas->get($row->id_entitas_pemilik, 'Entitas #'.$row->id_entitas_pemilik),
                'nama_penerima' => $namaEntitas->get($row->id_entitas_penerima, 'Entitas #'.$row->id_entitas_penerima),
                'sisa_piutang_pemilik' => (float) $row->sisa_piutang_pemilik,
                'sisa_hutang_penerima' => (float) $row->sisa_hutang_penerima,
                'selisih' => (float) $row->selisih,
            ];
        });
    }

    private function terapkanFilterPeran($query, string $kolomPemilik, string $kolomPenerima, int $entitasId, string $peran): void
    {
        if ($peran === 'pemilik') {
            $query->where($kolomPemilik, $entitasId);

            return;
        }

        if ($peran === 'penerima') {
            $query->where($kolomPenerima, $entitasId);

            return;
        }

        $query->where(function ($builder) use ($kolomPemilik, $kolomPenerima, $entitasId): void {
            $builder->where($kolomPemilik, $entitasId)
                ->orWhere($kolomPenerima, $entitasId);
        });
    }
}
