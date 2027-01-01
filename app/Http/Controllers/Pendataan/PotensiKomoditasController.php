<?php

namespace App\Http\Controllers\Pendataan;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Master\ItemKomoditas;
use App\Models\Master\KategoriKomoditas;
use App\Models\Master\MasterKomoditas;
use App\Models\Pendataan\PendudukDesa;
use App\Models\Pendataan\Petani;
use App\Models\Pendataan\PotensiProduksiPetani;
use App\Support\AcuanPanenKomoditas;
use App\Support\AlamatHelper;
use App\Support\KomoditasHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PotensiKomoditasController extends Controller
{
    use ResolvesEntitasAktif;

    public function index(Request $request): View
    {
        $desaAktif = $this->desaAktif();
        $kategoriId = $request->query('kategori_id');
        $masterId = $request->query('master_id');
        $itemId = $request->query('item_id');
        $search = trim((string) $request->query('q', ''));
        $periodeSurvei = trim((string) $request->query('periode_survei', ''));
        $periodeSurveiOptions = KomoditasHelper::availablePeriodeSurvei($desaAktif?->id);
        if ($periodeSurvei !== '' && ! array_key_exists($periodeSurvei, $periodeSurveiOptions)) {
            $periodeSurvei = '';
        }
        $recentItemIds = $periodeSurvei !== ''
            ? []
            : array_values(array_filter(array_map('intval', (array) session('recent_komoditas_ids', []))));

        if ($itemId) {
            $activeItem = ItemKomoditas::with('masterKomoditas.kategori')->find($itemId);
            if ($activeItem) {
                $masterId = $masterId ?: $activeItem->id_master_komoditas;
                $kategoriId = $kategoriId ?: $activeItem->masterKomoditas?->id_kategori;
            }
        } elseif ($masterId && ! $kategoriId) {
            $activeMaster = MasterKomoditas::find($masterId);
            if ($activeMaster) {
                $kategoriId = $activeMaster->id_kategori;
            }
        }

        // Ambil seluruh entri potensi produksi di desa aktif sesuai filter
        $potensiBuilder = PotensiProduksiPetani::with(['petani', 'item.masterKomoditas.kategori'])
            ->when($desaAktif, function ($q) use ($desaAktif) {
                $q->whereHas('petani', fn ($qp) => $qp->where('id_wilayah', $desaAktif->id));
            })
            ->when($itemId, fn ($q) => $q->where('item_komoditas_id', $itemId))
            ->when($masterId, function ($q) use ($masterId) {
                $q->whereHas('item', fn ($qi) => $qi->where('id_master_komoditas', $masterId));
            })
            ->when($kategoriId, function ($q) use ($kategoriId) {
                $q->whereHas('item.masterKomoditas', fn ($qm) => $qm->where('id_kategori', $kategoriId));
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('item', function ($qi) use ($search) {
                        $qi->where('nama', 'like', "%{$search}%")
                            ->orWhereHas('masterKomoditas', fn ($qm) => $qm->where('nama', 'like', "%{$search}%"));
                    })->orWhereHas('petani', function ($qp) use ($search) {
                        $qp->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('alamat', 'like', "%{$search}%");
                    });
                });
            });

        KomoditasHelper::applyPeriodeSurveiFilter($potensiBuilder, $periodeSurvei, 'tanggal_pendataan');

        $potensiQuery = $potensiBuilder
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $potensiByItem = $potensiQuery->groupBy('item_komoditas_id');
        $activeItemIds = $potensiByItem->keys()->map(fn ($id) => (int) $id)->all();
        $mergedIds = array_values(array_unique(array_merge($activeItemIds, $recentItemIds)));

        $itemsCollection = collect();
        if (! empty($mergedIds)) {
            $itemsCollection = ItemKomoditas::with(['masterKomoditas.kategori'])
                ->whereIn('id', $mergedIds)
                ->when($itemId, fn ($q) => $q->where('id', $itemId))
                ->when($masterId, fn ($q) => $q->where('id_master_komoditas', $masterId))
                ->when($kategoriId, function ($q) use ($kategoriId) {
                    $q->whereHas('masterKomoditas', fn ($qm) => $qm->where('id_kategori', $kategoriId));
                })
                ->when($search !== '', function ($q) use ($search, $activeItemIds) {
                    $q->where(function ($sub) use ($search, $activeItemIds) {
                        $sub->whereIn('id', $activeItemIds)
                            ->orWhere('nama', 'like', "%{$search}%");
                    });
                })
                ->orderBy('nama')
                ->get();
        }

        // Hitung metrik ringkas untuk setiap komoditas & kelompokkan berdasarkan Kategori
        $enrichedItems = $itemsCollection->map(function (ItemKomoditas $item) use ($potensiByItem) {
            $rows = $potensiByItem->get($item->id, collect());
            $item->setRelation('potensiList', $rows);

            $produsenCount = $rows->pluck('petani_id')->filter()->unique()->count();

            // Agregasi kapasitas / jumlah ternak / luas lahan per satuan kapasitas
            $kapasitasMap = [];
            foreach ($rows as $r) {
                if ($r->kapasitas_produksi !== null && (float) $r->kapasitas_produksi > 0) {
                    $sk = trim((string) ($r->satuan_kapasitas ?: 'ha'));
                    $kapasitasMap[$sk] = ($kapasitasMap[$sk] ?? 0.0) + (float) $r->kapasitas_produksi;
                } elseif ($r->luas_lahan_ha !== null && (float) $r->luas_lahan_ha > 0) {
                    $kapasitasMap['ha'] = ($kapasitasMap['ha'] ?? 0.0) + (float) $r->luas_lahan_ha;
                }
            }
            $kapasitasParts = [];
            foreach ($kapasitasMap as $sk => $val) {
                $kapasitasParts[] = KomoditasHelper::formatDecimal($val, 2) . ' ' . $sk;
            }

            // Agregasi produksi per satuan produksi
            $produksiMap = [];
            $hargaList = [];
            $satuanUtama = $item->satuan_standar ?: 'kg';
            foreach ($rows as $r) {
                $vol = (float) $r->estimasi_volume_panen;
                $sat = trim((string) ($r->satuan ?: $satuanUtama));
                $produksiMap[$sat] = ($produksiMap[$sat] ?? 0.0) + $vol;

                if ((float) $r->harga_satuan > 0) {
                    $hargaList[] = ['harga' => (float) $r->harga_satuan, 'satuan' => $sat];
                }
            }
            $produksiParts = [];
            foreach ($produksiMap as $sat => $vol) {
                $produksiParts[] = KomoditasHelper::formatVolume($vol, $sat);
            }

            $hargaLabel = '-';
            if (! empty($hargaList)) {
                $prices = array_column($hargaList, 'harga');
                $satHarga = $hargaList[0]['satuan'];
                $minP = min($prices);
                $maxP = max($prices);
                if (abs($maxP - $minP) < 1) {
                    $hargaLabel = 'Rp ' . number_format($minP, 0, ',', '.') . '/' . $satHarga;
                } else {
                    $avgP = array_sum($prices) / count($prices);
                    $hargaLabel = 'Rp ' . number_format($avgP, 0, ',', '.') . '/' . $satHarga;
                }
            }

            $dusunList = $rows->map(fn ($r) => $r->petani?->lokasi_dusun)
                ->filter(fn ($d) => $d && $d !== 'Belum tercatat')
                ->unique()
                ->values()
                ->all();

            $totalNilaiItem = $rows->sum(function ($r) {
                $nl = (float) $r->total_nilai;
                if ($nl <= 0 && (float) $r->harga_satuan > 0) {
                    $nl = (float) $r->estimasi_volume_panen * (float) $r->harga_satuan;
                }

                return $nl;
            });

            $item->setAttribute('jumlah_produsen', $produsenCount);
            $item->setAttribute('ringkasan_produksi', ! empty($produksiParts) ? implode(' + ', $produksiParts) : '0 ' . $satuanUtama);
            $item->setAttribute('ringkasan_harga', $hargaLabel);
            $item->setAttribute('ringkasan_total_nilai', $totalNilaiItem > 0 ? 'Rp ' . number_format($totalNilaiItem, 0, ',', '.') : '-');

            return $item;
        });

        // Hitung jumlah komoditas terdata di desa untuk tab kategori (mengikuti filter periode survei)
        $allVillageCountsQuery = PotensiProduksiPetani::query()
            ->join('petani', 'potensi_produksi_petani.petani_id', '=', 'petani.id')
            ->join('item_komoditas', 'potensi_produksi_petani.item_komoditas_id', '=', 'item_komoditas.id')
            ->join('master_komoditas', 'item_komoditas.id_master_komoditas', '=', 'master_komoditas.id')
            ->when($desaAktif, fn ($q) => $q->where('petani.id_wilayah', $desaAktif->id));

        KomoditasHelper::applyPeriodeSurveiFilter($allVillageCountsQuery, $periodeSurvei, 'potensi_produksi_petani.tanggal_pendataan');

        $allVillageCountsByKategori = $allVillageCountsQuery
            ->select('master_komoditas.id_kategori', DB::raw('COUNT(DISTINCT item_komoditas.id) as total'))
            ->groupBy('master_komoditas.id_kategori')
            ->pluck('total', 'id_kategori');

        $kategoriList = KategoriKomoditas::where('is_active', true)
            ->orderBy('id')
            ->get();

        $groupedByKategori = $kategoriList->map(function (KategoriKomoditas $kat) use ($enrichedItems, $allVillageCountsByKategori) {
            $katItems = $enrichedItems
                ->filter(fn (ItemKomoditas $it) => (int) ($it->masterKomoditas?->id_kategori ?? 0) === (int) $kat->id)
                ->values();

            return [
                'kategori' => $kat,
                'total_desa' => (int) ($allVillageCountsByKategori[$kat->id] ?? 0),
                'items' => $katItems,
            ];
        })->filter(fn (array $g) => $g['items']->isNotEmpty())->values();

        $totalSemuaKategoriDesa = (int) $allVillageCountsByKategori->sum();

        return view('pendataan.potensi.index', [
            'title' => 'Data Komoditas Desa: ' . ($desaAktif?->nama ?? 'Desa'),
            'desaAktif' => $desaAktif,
            'kategoriList' => $kategoriList,
            'allVillageCountsByKategori' => $allVillageCountsByKategori,
            'totalSemuaKategoriDesa' => $totalSemuaKategoriDesa,
            'groupedByKategori' => $groupedByKategori,
            'totalFilteredItems' => $enrichedItems->count(),
            'kategoriId' => $kategoriId,
            'masterId' => $masterId,
            'itemId' => $itemId,
            'search' => $search,
            'periodeSurvei' => $periodeSurvei,
            'periodeSurveiOptions' => $periodeSurveiOptions,
        ]);
    }

    public function showItem(Request $request, ItemKomoditas $itemKomoditas): View
    {
        $desaAktif = $this->desaAktif();
        $itemKomoditas->load(['masterKomoditas.kategori']);
        $sort = (string) $request->query('sort', 'termurah');
        if (! in_array($sort, ['termurah', 'termahal', 'produksi_terbanyak', 'terbaru'], true)) {
            $sort = 'termurah';
        }
        $periodeSurvei = trim((string) $request->query('periode_survei', ''));
        $periodeSurveiOptions = KomoditasHelper::availablePeriodeSurvei($desaAktif?->id);
        if ($periodeSurvei !== '' && ! array_key_exists($periodeSurvei, $periodeSurveiOptions)) {
            $periodeSurvei = '';
        }

        $potensiQuery = PotensiProduksiPetani::with(['petani.wilayah.parent.parent'])
            ->where('item_komoditas_id', $itemKomoditas->id)
            ->when($desaAktif, function ($q) use ($desaAktif) {
                $q->whereHas('petani', fn ($qp) => $qp->where('id_wilayah', $desaAktif->id));
            });

        KomoditasHelper::applyPeriodeSurveiFilter($potensiQuery, $periodeSurvei, 'tanggal_pendataan');

        match ($sort) {
            'termahal' => $potensiQuery->orderByRaw('CASE WHEN harga_satuan IS NULL OR harga_satuan <= 0 THEN 1 ELSE 0 END ASC')
                ->orderByDesc('harga_satuan')
                ->orderByDesc('estimasi_volume_panen'),
            'produksi_terbanyak' => $potensiQuery->orderByDesc('estimasi_volume_panen'),
            'terbaru' => $potensiQuery->orderByDesc('tanggal_pendataan')->orderByDesc('id'),
            default => $potensiQuery->orderByRaw('CASE WHEN harga_satuan IS NULL OR harga_satuan <= 0 THEN 1 ELSE 0 END ASC')
                ->orderBy('harga_satuan')
                ->orderByDesc('estimasi_volume_panen'),
        };

        $potensiRows = $potensiQuery->get();

        $jumlahProdusen = $potensiRows->pluck('petani_id')->filter()->unique()->count();

        $kapasitasMap = [];
        $produksiMap = [];
        $hargaValues = [];
        $totalNilai = 0.0;
        $dusunMap = [];
        $satuanDefault = $itemKomoditas->satuan_standar ?: 'kg';

        foreach ($potensiRows as $row) {
            if ($row->kapasitas_produksi !== null && (float) $row->kapasitas_produksi > 0) {
                $sk = trim((string) ($row->satuan_kapasitas ?: 'ha'));
                $kapasitasMap[$sk] = ($kapasitasMap[$sk] ?? 0.0) + (float) $row->kapasitas_produksi;
            } elseif ($row->luas_lahan_ha !== null && (float) $row->luas_lahan_ha > 0) {
                $kapasitasMap['ha'] = ($kapasitasMap['ha'] ?? 0.0) + (float) $row->luas_lahan_ha;
            }

            $vol = (float) $row->estimasi_volume_panen;
            $sat = trim((string) ($row->satuan ?: $satuanDefault));
            $produksiMap[$sat] = ($produksiMap[$sat] ?? 0.0) + $vol;

            $harga = (float) $row->harga_satuan;
            if ($harga > 0) {
                $hargaValues[] = ['harga' => $harga, 'satuan' => $sat];
            }

            $nilai = (float) $row->total_nilai;
            if ($nilai <= 0 && $harga > 0) {
                $nilai = $vol * $harga;
            }
            $totalNilai += $nilai;

            $dusun = $row->petani?->lokasi_dusun ?? 'Belum tercatat';
            if (! isset($dusunMap[$dusun])) {
                $dusunMap[$dusun] = [
                    'dusun' => $dusun,
                    'produsen_ids' => [],
                    'produksi' => [],
                ];
            }
            if ($row->petani_id) {
                $dusunMap[$dusun]['produsen_ids'][$row->petani_id] = true;
            }
            $dusunMap[$dusun]['produksi'][$sat] = ($dusunMap[$dusun]['produksi'][$sat] ?? 0.0) + $vol;
        }

        $ringkasanKapasitas = collect($kapasitasMap)
            ->map(fn ($v, $s) => KomoditasHelper::formatDecimal((float) $v, 2) . ' ' . $s)
            ->values()
            ->implode(', ') ?: '-';

        $ringkasanProduksi = collect($produksiMap)
            ->map(fn ($v, $s) => KomoditasHelper::formatVolume((float) $v, (string) $s))
            ->values()
            ->implode(' + ') ?: ('0 ' . $satuanDefault);

        $ringkasanHarga = '-';
        $hargaTermurah = null;
        if (! empty($hargaValues)) {
            $prices = array_column($hargaValues, 'harga');
            $avg = array_sum($prices) / count($prices);
            $hargaTermurah = min($prices);
            $satH = $hargaValues[0]['satuan'];
            $ringkasanHarga = 'Rp ' . number_format($avg, 0, ',', '.') . ' / ' . $satH;
        }

        $distribusiDusun = collect($dusunMap)->map(function (array $d) {
            $prodText = collect($d['produksi'])
                ->map(fn ($v, $s) => KomoditasHelper::formatVolume((float) $v, (string) $s))
                ->values()
                ->implode(' + ');

            return [
                'dusun' => $d['dusun'],
                'jumlah_produsen' => count($d['produsen_ids']),
                'total_produksi' => $prodText,
            ];
        })->sortByDesc('jumlah_produsen')->values();

        $profilKategori = KomoditasHelper::detectKategoriProfil(
            $itemKomoditas->masterKomoditas?->kategori?->kode,
            $itemKomoditas->masterKomoditas?->kategori?->nama
        );
        $formConfig = KomoditasHelper::kategoriFormConfigs()[$profilKategori];

        return view('pendataan.potensi.show_item', [
            'title' => 'Detail Komoditas: ' . $itemKomoditas->nama,
            'desaAktif' => $desaAktif,
            'item' => $itemKomoditas,
            'potensiRows' => $potensiRows,
            'jumlahProdusen' => $jumlahProdusen,
            'ringkasanKapasitas' => $ringkasanKapasitas,
            'ringkasanProduksi' => $ringkasanProduksi,
            'ringkasanHarga' => $ringkasanHarga,
            'hargaTermurah' => $hargaTermurah,
            'sort' => $sort,
            'periodeSurvei' => $periodeSurvei,
            'periodeSurveiOptions' => $periodeSurveiOptions,
            'totalNilai' => $totalNilai,
            'distribusiDusun' => $distribusiDusun,
            'formConfig' => $formConfig,
        ]);
    }

    public function createItem(Request $request): View
    {
        $desaAktif = $this->desaAktif();
        $kategoriList = KategoriKomoditas::where('is_active', true)->orderBy('id')->get();
        $masterList = MasterKomoditas::with('kategori')->where('is_active', true)->excludeLainnya()->orderBy('nama')->get();

        return view('pendataan.potensi.form_item', [
            'title' => 'Tambah Komoditas Baru: ' . ($desaAktif?->nama ?? 'Desa'),
            'desaAktif' => $desaAktif,
            'item' => null,
            'kategoriList' => $kategoriList,
            'masterList' => $masterList,
            'prefillKategoriId' => $request->query('kategori_id'),
            'kategoriConfigs' => KomoditasHelper::kategoriFormConfigs(),
            'satuanOptions' => KomoditasHelper::ALL_SATUAN_PRODUKSI,
        ]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kategori_id' => ['required', 'exists:kategori_komoditas,id'],
            'nama' => ['required', 'string', 'max:150', 'not_regex:/\//'],
            'satuan_standar' => ['required', 'string', 'max:30'],
            'id_master_komoditas' => ['nullable', 'exists:master_komoditas,id'],
            'new_master_nama' => ['nullable', 'string', 'max:150'],
        ], [
            'kategori_id.required' => 'Pilih kategori komoditas.',
            'nama.required' => 'Nama komoditas wajib diisi.',
            'nama.not_regex' => 'Nama komoditas hanya untuk 1 jenis komoditas (tanpa tanda "/").',
        ]);

        $item = DB::transaction(function () use ($validated) {
            $masterId = $this->resolveMasterForKategori(
                (int) $validated['kategori_id'],
                $validated['id_master_komoditas'] ?? null,
                $validated['new_master_nama'] ?? null,
                $validated['nama']
            );

            $kategori = KategoriKomoditas::find((int) $validated['kategori_id']);
            $satuanBaku = KomoditasHelper::satuanUntukKategori($kategori?->kode, $kategori?->nama);

            $cleanNama = trim($validated['nama']);
            $existing = ItemKomoditas::where('id_master_komoditas', $masterId)
                ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($cleanNama)])
                ->first();

            if ($existing) {
                $existing->update([
                    'satuan_standar' => $satuanBaku,
                    'is_active' => true,
                ]);

                return $existing;
            }

            return ItemKomoditas::create([
                'id_master_komoditas' => $masterId,
                'kode' => $this->generateUniqueItemKode($cleanNama),
                'nama' => $cleanNama,
                'satuan_standar' => $satuanBaku,
                'is_active' => true,
            ]);
        });

        $recent = array_values(array_unique(array_merge(
            (array) session('recent_komoditas_ids', []),
            [$item->id]
        )));
        session(['recent_komoditas_ids' => $recent]);

        if ($request->boolean('lanjut_input_produsen')) {
            return redirect()
                ->route('pendataan.potensi.create', ['item_id' => $item->id])
                ->with('success', "Komoditas {$item->nama} berhasil ditambahkan. Silakan isi data petani/peternak penghasilnya.");
        }

        return redirect()
            ->route('pendataan.komoditas.show', $item)
            ->with('success', "Komoditas {$item->nama} berhasil ditambahkan ke daftar komoditas desa.");
    }

    public function editItem(ItemKomoditas $itemKomoditas): View
    {
        $desaAktif = $this->desaAktif();
        $itemKomoditas->load('masterKomoditas.kategori');
        $kategoriList = KategoriKomoditas::where('is_active', true)->orderBy('id')->get();
        $masterList = MasterKomoditas::with('kategori')->where('is_active', true)->excludeLainnya()->orderBy('nama')->get();

        $potensiRows = PotensiProduksiPetani::with(['petani.wilayah.parent.parent'])
            ->where('item_komoditas_id', $itemKomoditas->id)
            ->when($desaAktif, function ($q) use ($desaAktif) {
                $q->whereHas('petani', fn ($qp) => $qp->where('id_wilayah', $desaAktif->id));
            })
            ->orderByRaw('CASE WHEN harga_satuan IS NULL OR harga_satuan <= 0 THEN 1 ELSE 0 END ASC')
            ->orderBy('harga_satuan')
            ->orderByDesc('estimasi_volume_panen')
            ->get();

        $jumlahProdusen = $potensiRows->pluck('petani_id')->filter()->unique()->count();
        $satuanDefault = KomoditasHelper::satuanUntukKategori(
            $itemKomoditas->masterKomoditas?->kategori?->kode,
            $itemKomoditas->masterKomoditas?->kategori?->nama
        );
        $totalVol = (float) $potensiRows->sum('estimasi_volume_panen');
        $ringkasanProduksi = KomoditasHelper::formatVolume($totalVol, $satuanDefault);

        $pricedRows = $potensiRows->filter(fn ($r) => (float) $r->harga_satuan > 0);
        $hargaTermurah = $pricedRows->isNotEmpty() ? (float) $pricedRows->min('harga_satuan') : null;
        $ringkasanHarga = $pricedRows->isNotEmpty()
            ? 'Rp ' . number_format((float) $pricedRows->avg('harga_satuan'), 0, ',', '.') . ' / ' . $satuanDefault
            : '-';

        $totalNilai = $potensiRows->sum(function ($r) {
            $nl = (float) $r->total_nilai;
            if ($nl <= 0 && (float) $r->harga_satuan > 0) {
                $nl = (float) $r->estimasi_volume_panen * (float) $r->harga_satuan;
            }

            return $nl;
        });

        $petaniList = Petani::query()
            ->when($desaAktif, fn ($q) => $q->where('id_wilayah', $desaAktif->id))
            ->orderBy('nama_lengkap')
            ->get();

        return view('pendataan.potensi.edit_item', [
            'title' => 'Edit Komoditas: ' . $itemKomoditas->nama,
            'desaAktif' => $desaAktif,
            'item' => $itemKomoditas,
            'kategoriList' => $kategoriList,
            'masterList' => $masterList,
            'potensiRows' => $potensiRows,
            'jumlahProdusen' => $jumlahProdusen,
            'ringkasanProduksi' => $ringkasanProduksi,
            'ringkasanHarga' => $ringkasanHarga,
            'hargaTermurah' => $hargaTermurah,
            'totalNilai' => $totalNilai,
            'satuanDefault' => $satuanDefault,
            'petaniList' => $petaniList,
        ]);
    }

    public function updateItem(Request $request, ItemKomoditas $itemKomoditas): RedirectResponse
    {
        $desaAktif = $this->desaAktif();

        $validated = $request->validate([
            'id_master_komoditas' => ['required', 'exists:master_komoditas,id'],
            'kode' => ['nullable', 'string', 'max:30', 'unique:item_komoditas,kode,' . $itemKomoditas->id],
            'nama' => ['required', 'string', 'max:150', 'not_regex:/\//'],
            'is_active' => ['nullable', 'boolean'],
            'tambah_petani_id' => ['nullable', 'exists:petani,id'],
            'tambah_nama_petani' => ['nullable', 'string', 'max:150'],
            'tambah_nomor_hp' => ['nullable', 'string', 'max:30'],
            'tambah_alamat' => ['nullable', 'string', 'max:500'],
            'tambah_rt' => ['nullable', 'string', 'max:10'],
            'tambah_rw' => ['nullable', 'string', 'max:10'],
            'tambah_estimasi_volume_panen' => ['nullable', 'numeric', 'min:0'],
            'tambah_harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'tambah_total_nilai' => ['nullable', 'numeric', 'min:0'],
            'tambah_periode_panen' => ['nullable', 'string', 'max:150'],
            'tambah_interval_tahun' => ['nullable', 'integer', 'min:1', 'max:50'],
            'tambah_tanggal_pendataan' => ['nullable', 'date'],
        ], [
            'id_master_komoditas.required' => 'Pilih Master Komoditas.',
            'nama.required' => 'Nama komoditas wajib diisi.',
            'nama.not_regex' => 'Nama komoditas hanya untuk 1 jenis komoditas (tanpa tanda "/").',
        ]);

        DB::transaction(function () use ($validated, $itemKomoditas, $desaAktif) {
            $master = MasterKomoditas::with('kategori')->findOrFail((int) $validated['id_master_komoditas']);
            $satuanBaku = KomoditasHelper::satuanUntukKategori(
                $master->kategori?->kode,
                $master->kategori?->nama
            );

            $updateFields = [
                'id_master_komoditas' => $master->id,
                'nama' => trim($validated['nama']),
                'satuan_standar' => $satuanBaku,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $itemKomoditas->is_active,
            ];
            if (! empty($validated['kode'])) {
                $updateFields['kode'] = trim((string) $validated['kode']);
            }
            $itemKomoditas->update($updateFields);

            $petaniId = ! empty($validated['tambah_petani_id']) ? (int) $validated['tambah_petani_id'] : null;
            $namaPetaniBaru = trim((string) ($validated['tambah_nama_petani'] ?? ''));

            if (! $petaniId && $namaPetaniBaru !== '') {
                $existingPetani = Petani::query()
                    ->when($desaAktif, fn ($q) => $q->where('id_wilayah', $desaAktif->id))
                    ->whereRaw('LOWER(TRIM(nama_lengkap)) = ?', [mb_strtolower($namaPetaniBaru)])
                    ->first();

                if ($existingPetani) {
                    $petaniId = $existingPetani->id;
                } else {
                    $newPetani = Petani::create([
                        'id_wilayah' => $desaAktif?->id,
                        'nama_lengkap' => $namaPetaniBaru,
                        'nomor_hp' => trim((string) ($validated['tambah_nomor_hp'] ?? '')) ?: null,
                        'alamat' => trim((string) ($validated['tambah_alamat'] ?? '')) ?: null,
                        'rt' => AlamatHelper::normalizeRtRw($validated['tambah_rt'] ?? null, 'RT'),
                        'rw' => AlamatHelper::normalizeRtRw($validated['tambah_rw'] ?? null, 'RW'),
                        'desa' => $desaAktif?->nama,
                        'kecamatan' => $desaAktif?->parent?->nama,
                        'kabupaten' => $desaAktif?->parent?->parent?->nama,
                    ]);
                    $petaniId = $newPetani->id;
                }
            }

            if ($petaniId) {
                $vol = (float) ($validated['tambah_estimasi_volume_panen'] ?? 0);
                $hargaSat = (float) ($validated['tambah_harga_satuan'] ?? 0);
                $totalNilai = (float) ($validated['tambah_total_nilai'] ?? 0);

                if ($hargaSat > 0 && $vol > 0 && $totalNilai <= 0) {
                    $totalNilai = round($vol * $hargaSat);
                } elseif ($totalNilai > 0 && $vol > 0 && $hargaSat <= 0) {
                    $hargaSat = round($totalNilai / $vol);
                } elseif ($hargaSat > 0 && $totalNilai > 0 && $vol > 0) {
                    $totalNilai = round($vol * $hargaSat);
                }

                $periodeResolved = KomoditasHelper::resolveSimplePeriode(
                    $validated['tambah_periode_panen'] ?? null,
                    $validated['tambah_interval_tahun'] ?? null,
                    $satuanBaku === 'pcs' ? 'Bulanan' : 'Per 3 Bulan'
                );
                $periodePanen = $periodeResolved['periode_panen'];
                $tanggalPendataan = ! empty($validated['tambah_tanggal_pendataan'])
                    ? $validated['tambah_tanggal_pendataan']
                    : date('Y-m-d');

                PotensiProduksiPetani::updateOrCreate(
                    [
                        'petani_id' => $petaniId,
                        'item_komoditas_id' => $itemKomoditas->id,
                    ],
                    [
                        'luas_lahan_ha' => 0.0,
                        'kapasitas_produksi' => null,
                        'satuan_kapasitas' => null,
                        'estimasi_volume_panen' => $vol,
                        'satuan' => $satuanBaku,
                        'periode_panen' => $periodePanen,
                        'pola_panen' => $periodeResolved['pola_panen'],
                        'interval_tahun' => $periodeResolved['interval_tahun'],
                        'tanggal_pendataan' => $tanggalPendataan,
                        'harga_satuan' => $hargaSat,
                        'total_nilai' => $totalNilai,
                    ]
                );
            }
        });

        return redirect()
            ->route('pendataan.komoditas.edit-item', array_filter([
                'itemKomoditas' => $itemKomoditas->id,
                'from' => $request->input('from'),
            ]))
            ->with('success', "Data komoditas {$itemKomoditas->nama} berhasil diperbarui.");
    }

    public function destroyItem(ItemKomoditas $itemKomoditas): RedirectResponse
    {
        $desaAktif = $this->desaAktif();
        $nama = $itemKomoditas->nama;

        $deletedCount = DB::transaction(function () use ($itemKomoditas, $desaAktif) {
            $query = PotensiProduksiPetani::where('item_komoditas_id', $itemKomoditas->id);
            if ($desaAktif) {
                $query->whereHas('petani', fn ($qp) => $qp->where('id_wilayah', $desaAktif->id));
            }
            $count = $query->delete();

            // Hapus item master hanya bila sudah tidak terpakai di desa mana pun maupun di survei
            $stillUsed = PotensiProduksiPetani::where('item_komoditas_id', $itemKomoditas->id)->exists()
                || $itemKomoditas->pertanyaanKomoditas()->exists();

            if (! $stillUsed) {
                $itemKomoditas->delete();
            }

            return $count;
        });

        $recent = array_values(array_diff((array) session('recent_komoditas_ids', []), [$itemKomoditas->id]));
        session(['recent_komoditas_ids' => $recent]);

        return redirect()
            ->route('pendataan.komoditas.index')
            ->with('success', "Data pendataan komoditas {$nama} ({$deletedCount} catatan produsen) berhasil dihapus.");
    }

    public function create(Request $request): View
    {
        return $this->renderInputForm($request, null);
    }

    public function edit(PotensiProduksiPetani $potensi, Request $request): View
    {
        $potensi->load(['petani.wilayah', 'item.masterKomoditas.kategori']);

        return $this->renderInputForm($request, $potensi);
    }

    private function renderInputForm(Request $request, ?PotensiProduksiPetani $potensi = null): View
    {
        $desaAktif = $this->desaAktif();
        $petaniId = $potensi ? $potensi->petani_id : $request->query('petani_id');
        $itemId = $potensi ? $potensi->item_komoditas_id : $request->query('item_id');
        $masterId = $potensi ? $potensi->item?->id_master_komoditas : $request->query('master_id');
        $kategoriId = $potensi ? $potensi->item?->masterKomoditas?->id_kategori : $request->query('kategori_id');

        if ($itemId && ! $masterId) {
            $itemObj = ItemKomoditas::find($itemId);
            if ($itemObj) {
                $masterId = $itemObj->id_master_komoditas;
            }
        }
        if ($masterId && ! $kategoriId) {
            $masterObj = MasterKomoditas::find($masterId);
            if ($masterObj) {
                $kategoriId = $masterObj->id_kategori;
            }
        }

        $petaniList = $desaAktif
            ? Petani::where('id_wilayah', $desaAktif->id)->orderBy('nama_lengkap')->get()
            : Petani::orderBy('nama_lengkap')->get();

        $itemList = ItemKomoditas::with('masterKomoditas.kategori')
            ->where('is_active', true)
            ->orderBy('nama')
            ->get();

        $masterList = MasterKomoditas::with('kategori')
            ->where('is_active', true)
            ->excludeLainnya()
            ->orderBy('nama')
            ->get();

        $kategoriList = KategoriKomoditas::where('is_active', true)
            ->orderBy('id')
            ->get();

        $dusunSuggestions = $this->collectDusunSuggestions($desaAktif?->id);
        $redirectTo = $request->query('redirect_to', '');

        $viewName = $potensi ? 'pendataan.potensi.edit' : 'pendataan.potensi.create';
        $title = $potensi
            ? 'Ubah Data Produksi: ' . ($potensi->item?->nama ?? 'Komoditas') . ' — ' . ($potensi->petani?->nama_lengkap ?? 'Produsen')
            : 'Input Data Komoditas: ' . ($desaAktif?->nama ?? 'Desa');

        return view($viewName, [
            'title' => $title,
            'potensi' => $potensi,
            'desaAktif' => $desaAktif,
            'petaniList' => $petaniList,
            'itemList' => $itemList,
            'masterList' => $masterList,
            'kategoriList' => $kategoriList,
            'dusunSuggestions' => $dusunSuggestions,
            'kategoriConfigs' => KomoditasHelper::kategoriFormConfigs(),
            'prefillPetaniId' => $petaniId,
            'prefillKategoriId' => $kategoriId,
            'prefillMasterId' => $masterId,
            'prefillItemId' => $itemId,
            'redirectTo' => $redirectTo,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->savePotensi($request, null);
    }

    public function update(Request $request, PotensiProduksiPetani $potensi): RedirectResponse
    {
        return $this->savePotensi($request, $potensi);
    }

    private function savePotensi(Request $request, ?PotensiProduksiPetani $potensi = null): RedirectResponse
    {
        if (! $potensi && is_array($request->input('produsen_rows'))) {
            return $this->storeBatchKomoditas($request);
        }

        $desaAktif = $this->desaAktif();
        $isNewPetani = $request->boolean('is_new_petani')
            || (! $request->filled('petani_id') && $request->filled('new_petani_nama'));
        $isNewItem = $request->boolean('is_new_item')
            || (! $request->filled('item_komoditas_id') && $request->filled('new_item_nama'));

        $rules = array_merge([
            'kapasitas_produksi' => ['nullable', 'numeric', 'min:0'],
            'satuan_kapasitas' => ['nullable', 'string', 'max:30'],
            'luas_lahan_ha' => ['nullable', 'numeric', 'min:0'],
            'estimasi_volume_panen' => ['required', 'numeric', 'min:0'],
            'satuan' => ['required', 'string', 'max:30'],
            'harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'total_nilai' => ['nullable', 'numeric', 'min:0'],
            'tanggal_pendataan' => ['nullable', 'date'],
            'dusun_override' => ['nullable', 'string', 'max:100'],
        ], $this->periodeRules());

        if ($isNewPetani) {
            $rules['new_petani_nama'] = ['required', 'string', 'max:150'];
            $rules['new_petani_dusun'] = ['nullable', 'string', 'max:100'];
            $rules['new_petani_nomor_hp'] = ['nullable', 'string', 'max:30'];
            $rules['new_petani_alamat'] = ['nullable', 'string', 'max:500'];
            $rules['new_petani_rt'] = ['nullable', 'string', 'max:10'];
            $rules['new_petani_rw'] = ['nullable', 'string', 'max:10'];
        } else {
            $rules['petani_id'] = ['required', 'exists:petani,id'];
        }

        if ($isNewItem) {
            $rules['new_item_nama'] = ['required', 'string', 'max:150', 'not_regex:/\//'];
            $rules['new_item_satuan'] = ['nullable', 'string', 'max:30'];
            $rules['new_item_kategori_id'] = ['required_without:new_item_master_id', 'nullable', 'exists:kategori_komoditas,id'];
            $rules['new_item_master_id'] = ['nullable', 'exists:master_komoditas,id'];
            $rules['new_master_nama'] = ['nullable', 'string', 'max:150'];
        } else {
            $rules['item_komoditas_id'] = ['required', 'exists:item_komoditas,id'];
        }

        $validated = $request->validate($rules, [
            'petani_id.required' => 'Pilih petani/peternak atau ketik nama produsen baru.',
            'new_petani_nama.required' => 'Nama petani/peternak wajib diisi.',
            'item_komoditas_id.required' => 'Pilih komoditas atau ketik nama komoditas baru.',
            'new_item_nama.required' => 'Nama komoditas baru wajib diisi.',
            'new_item_nama.not_regex' => 'Nama komoditas hanya untuk 1 jenis komoditas (tanpa tanda "/").',
            'estimasi_volume_panen.required' => 'Jumlah produksi / hasil panen wajib diisi.',
        ]);

        $savedItem = null;

        DB::transaction(function () use ($validated, $isNewPetani, $isNewItem, $desaAktif, $potensi, &$savedItem) {
            if ($isNewPetani) {
                $dusunBaru = trim((string) ($validated['new_petani_dusun'] ?? ''));
                $alamatBaru = trim((string) ($validated['new_petani_alamat'] ?? ''));
                if ($dusunBaru === '' && $alamatBaru !== '') {
                    $dusunBaru = AlamatHelper::extractDusunFromAddress($alamatBaru) ?? $alamatBaru;
                }
                if ($alamatBaru === '' && $dusunBaru !== '') {
                    $alamatBaru = $dusunBaru;
                }

                $petani = Petani::create([
                    'id_wilayah' => $desaAktif?->id,
                    'nama_lengkap' => trim($validated['new_petani_nama']),
                    'nomor_hp' => ($validated['new_petani_nomor_hp'] ?? null) ?: null,
                    'dusun' => $dusunBaru !== '' ? $dusunBaru : null,
                    'alamat' => $alamatBaru !== '' ? $alamatBaru : null,
                    'rt' => AlamatHelper::normalizeRtRw($validated['new_petani_rt'] ?? null, 'RT'),
                    'rw' => AlamatHelper::normalizeRtRw($validated['new_petani_rw'] ?? null, 'RW'),
                    'desa' => $desaAktif?->nama,
                    'kecamatan' => $desaAktif?->parent?->nama ?? 'Juwana',
                    'kabupaten' => $desaAktif?->parent?->parent?->nama ?? 'Pati',
                ]);
                $petaniId = $petani->id;
            } else {
                $petaniId = (int) $validated['petani_id'];
                if (! empty($validated['dusun_override'])) {
                    $cleanDusun = trim($validated['dusun_override']);
                    if ($cleanDusun !== '') {
                        Petani::where('id', $petaniId)->update(['dusun' => $cleanDusun]);
                    }
                }
            }

            if ($isNewItem) {
                $cleanName = trim($validated['new_item_nama']);
                $satuanPilihan = trim((string) ($validated['satuan'] ?? ($validated['new_item_satuan'] ?? 'kg'))) ?: 'kg';

                if (! empty($validated['new_item_master_id']) && empty($validated['new_master_nama'])) {
                    $masterId = (int) $validated['new_item_master_id'];
                } else {
                    $masterId = $this->resolveMasterForKategori(
                        (int) $validated['new_item_kategori_id'],
                        $validated['new_item_master_id'] ?? null,
                        $validated['new_master_nama'] ?? null,
                        $cleanName
                    );
                }

                $item = ItemKomoditas::where('id_master_komoditas', $masterId)
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($cleanName)])
                    ->first();

                if (! $item) {
                    $masterObj = MasterKomoditas::with('kategori')->find($masterId);
                    $satuanBakuItem = KomoditasHelper::satuanUntukKategori(
                        $masterObj?->kategori?->kode,
                        $masterObj?->kategori?->nama
                    );
                    $item = ItemKomoditas::create([
                        'id_master_komoditas' => $masterId,
                        'kode' => $this->generateUniqueItemKode($cleanName),
                        'nama' => $cleanName,
                        'satuan_standar' => $satuanBakuItem,
                        'is_active' => true,
                    ]);
                }
                $item->load('masterKomoditas.kategori');
                $itemId = $item->id;
            } else {
                $itemId = (int) $validated['item_komoditas_id'];
                $item = ItemKomoditas::with('masterKomoditas.kategori')->findOrFail($itemId);
            }

            $savedItem = $item;

            $vol = (float) $validated['estimasi_volume_panen'];
            $satuan = KomoditasHelper::satuanUntukKategori(
                $item->masterKomoditas?->kategori?->kode,
                $item->masterKomoditas?->kategori?->nama
            );
            $hargaSatuan = isset($validated['harga_satuan']) && $validated['harga_satuan'] !== ''
                ? (float) $validated['harga_satuan']
                : 0.0;
            $totalNilai = isset($validated['total_nilai']) && $validated['total_nilai'] !== ''
                ? (float) $validated['total_nilai']
                : 0.0;

            if ($hargaSatuan > 0 && $totalNilai <= 0) {
                $totalNilai = $vol * $hargaSatuan;
            } elseif ($totalNilai > 0 && $hargaSatuan <= 0 && $vol > 0) {
                $hargaSatuan = $totalNilai / $vol;
            } elseif ($hargaSatuan > 0 && $totalNilai > 0) {
                $totalNilai = $vol * $hargaSatuan;
            }

            $isEkraf = KomoditasHelper::isEkrafKategori(
                $item->masterKomoditas?->kategori?->kode,
                $item->masterKomoditas?->kategori?->nama
            );

            $periode = KomoditasHelper::extractPeriodePanen(
                $validated,
                AcuanPanenKomoditas::resolveAcuan(
                    $item->nama,
                    $item->masterKomoditas?->nama,
                    $item->masterKomoditas?->kategori?->nama,
                    $isEkraf,
                    $item
                )
            );

            $tanggalPendataan = ! empty($validated['tanggal_pendataan'])
                ? $validated['tanggal_pendataan']
                : ($potensi?->tanggal_pendataan?->format('Y-m-d') ?: date('Y-m-d'));

            $payload = [
                'luas_lahan_ha' => 0.0,
                'kapasitas_produksi' => null,
                'satuan_kapasitas' => null,
                'estimasi_volume_panen' => $vol,
                'satuan' => $satuan,
                'periode_panen' => $periode['periode_panen'],
                'tanggal_pendataan' => $tanggalPendataan,
                'pola_panen' => $periode['pola_panen'],
                'frekuensi_per_tahun' => $periode['frekuensi_per_tahun'],
                'interval_tahun' => $periode['interval_tahun'],
                'bulan_panen' => $periode['bulan_panen'],
                'harga_satuan' => $hargaSatuan,
                'total_nilai' => $totalNilai,
            ];

            if ($potensi) {
                $potensi->update(array_merge([
                    'petani_id' => $petaniId,
                    'item_komoditas_id' => $itemId,
                ], $payload));
            } else {
                PotensiProduksiPetani::updateOrCreate(
                    [
                        'petani_id' => $petaniId,
                        'item_komoditas_id' => $itemId,
                    ],
                    $payload
                );
            }
        });

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', 'Data pendataan komoditas berhasil disimpan!');
        }

        if ($request->boolean('simpan_dan_input_lagi')) {
            return redirect()
                ->route('pendataan.potensi.create', $savedItem ? ['kategori_id' => $savedItem->masterKomoditas?->id_kategori] : [])
                ->with('success', 'Data komoditas berhasil disimpan! Silakan lanjutkan input data berikutnya.');
        }

        return redirect()
            ->route('pendataan.komoditas.index')
            ->with('success', $potensi ? 'Data komoditas produsen berhasil diperbarui!' : 'Data komoditas berhasil dicatat!');
    }

    /**
     * Menyimpan satu komoditas desa beserta satu atau banyak petani/peternak penghasilnya sekaligus dalam 1 kali submit.
     */
    private function storeBatchKomoditas(Request $request): RedirectResponse
    {
        $desaAktif = $this->desaAktif();
        $isNewItem = $request->boolean('is_new_item')
            || (! $request->filled('item_komoditas_id') && $request->filled('new_item_nama'));

        $rules = [
            'tanggal_pendataan' => ['nullable', 'date'],
            'periode_panen' => ['nullable', 'string', 'max:150'],
            'interval_tahun' => ['nullable', 'integer', 'min:1', 'max:50'],
            'satuan_kapasitas' => ['nullable', 'string', 'max:30'],
            'satuan' => ['required', 'string', 'max:30'],
            'produsen_rows' => ['required', 'array', 'min:1'],
            'produsen_rows.*.petani_id' => ['nullable', 'exists:petani,id'],
            'produsen_rows.*.nama_produsen' => ['required_without:produsen_rows.*.petani_id', 'nullable', 'string', 'max:150'],
            'produsen_rows.*.nomor_hp' => ['nullable', 'string', 'max:30'],
            'produsen_rows.*.alamat' => ['nullable', 'string', 'max:500'],
            'produsen_rows.*.rt' => ['nullable', 'string', 'max:10'],
            'produsen_rows.*.rw' => ['nullable', 'string', 'max:10'],
            'produsen_rows.*.estimasi_volume_panen' => ['required', 'numeric', 'min:0'],
            'produsen_rows.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'produsen_rows.*.total_nilai' => ['nullable', 'numeric', 'min:0'],
        ];

        if ($isNewItem) {
            $rules['new_item_nama'] = ['required', 'string', 'max:150', 'not_regex:/\//'];
            $rules['new_item_satuan'] = ['nullable', 'string', 'max:30'];
            $rules['new_item_kategori_id'] = ['required_without:new_item_master_id', 'nullable', 'exists:kategori_komoditas,id'];
            $rules['new_item_master_id'] = ['nullable', 'exists:master_komoditas,id'];
            $rules['new_master_nama'] = ['nullable', 'string', 'max:150'];
        } else {
            $rules['item_komoditas_id'] = ['required', 'exists:item_komoditas,id'];
        }

        $validated = $request->validate($rules, [
            'item_komoditas_id.required' => 'Pilih komoditas atau ketik nama komoditas baru.',
            'new_item_nama.required' => 'Nama komoditas baru wajib diisi.',
            'new_item_nama.not_regex' => 'Nama komoditas hanya untuk 1 jenis komoditas (tanpa tanda "/").',
            'produsen_rows.required' => 'Minimal satu petani/peternak wajib diisi.',
            'produsen_rows.*.nama_produsen.required_without' => 'Nama petani/peternak wajib diisi pada setiap baris.',
            'produsen_rows.*.estimasi_volume_panen.required' => 'Jumlah hasil produksi/panen wajib diisi pada setiap baris.',
        ]);

        $savedItem = null;
        $savedCount = 0;

        DB::transaction(function () use ($validated, $isNewItem, $desaAktif, &$savedItem, &$savedCount) {
            $tanggalPendataan = ! empty($validated['tanggal_pendataan']) ? $validated['tanggal_pendataan'] : date('Y-m-d');
            $periodeResolved = KomoditasHelper::resolveSimplePeriode(
                $validated['periode_panen'] ?? null,
                $validated['interval_tahun'] ?? null,
                'Bulanan'
            );
            $periodePanen = $periodeResolved['periode_panen'];

            if ($isNewItem) {
                $cleanName = trim($validated['new_item_nama']);
                if (! empty($validated['new_item_master_id']) && empty($validated['new_master_nama'])) {
                    $masterId = (int) $validated['new_item_master_id'];
                } else {
                    $masterId = $this->resolveMasterForKategori(
                        (int) $validated['new_item_kategori_id'],
                        $validated['new_item_master_id'] ?? null,
                        $validated['new_master_nama'] ?? null,
                        $cleanName
                    );
                }

                $item = ItemKomoditas::where('id_master_komoditas', $masterId)
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($cleanName)])
                    ->first();

                if (! $item) {
                    $masterObj = MasterKomoditas::with('kategori')->find($masterId);
                    $satuanBakuItem = KomoditasHelper::satuanUntukKategori(
                        $masterObj?->kategori?->kode,
                        $masterObj?->kategori?->nama
                    );
                    $item = ItemKomoditas::create([
                        'id_master_komoditas' => $masterId,
                        'kode' => $this->generateUniqueItemKode($cleanName),
                        'nama' => $cleanName,
                        'satuan_standar' => $satuanBakuItem,
                        'is_active' => true,
                    ]);
                }
                $item->load('masterKomoditas.kategori');
            } else {
                $item = ItemKomoditas::with('masterKomoditas.kategori')->findOrFail((int) $validated['item_komoditas_id']);
            }

            $savedItem = $item;
            $satuan = KomoditasHelper::satuanUntukKategori(
                $item->masterKomoditas?->kategori?->kode,
                $item->masterKomoditas?->kategori?->nama
            );

            foreach ($validated['produsen_rows'] as $row) {
                $hpClean = trim((string) ($row['nomor_hp'] ?? '')) ?: null;
                $alamatClean = trim((string) ($row['alamat'] ?? '')) ?: null;
                $rtClean = AlamatHelper::normalizeRtRw($row['rt'] ?? null, 'RT');
                $rwClean = AlamatHelper::normalizeRtRw($row['rw'] ?? null, 'RW');

                if (! empty($row['petani_id'])) {
                    $petani = Petani::findOrFail((int) $row['petani_id']);
                    $updates = [];
                    if ($hpClean !== null) $updates['nomor_hp'] = $hpClean;
                    if ($alamatClean !== null) $updates['alamat'] = $alamatClean;
                    if ($rtClean !== null) $updates['rt'] = $rtClean;
                    if ($rwClean !== null) $updates['rw'] = $rwClean;
                    if ($updates !== []) {
                        $petani->update($updates);
                    }
                } else {
                    $namaClean = trim((string) ($row['nama_produsen'] ?? ''));
                    if ($namaClean === '') {
                        continue;
                    }
                    $petani = Petani::where('id_wilayah', $desaAktif?->id)
                        ->whereRaw('LOWER(TRIM(nama_lengkap)) = ?', [mb_strtolower($namaClean)])
                        ->first();

                    if ($petani) {
                        $updates = [];
                        if ($hpClean !== null) $updates['nomor_hp'] = $hpClean;
                        if ($alamatClean !== null) $updates['alamat'] = $alamatClean;
                        if ($rtClean !== null) $updates['rt'] = $rtClean;
                        if ($rwClean !== null) $updates['rw'] = $rwClean;
                        if ($updates !== []) {
                            $petani->update($updates);
                        }
                    } else {
                        $petani = Petani::create([
                            'id_wilayah' => $desaAktif?->id,
                            'nama_lengkap' => $namaClean,
                            'nomor_hp' => $hpClean,
                            'alamat' => $alamatClean,
                            'rt' => $rtClean,
                            'rw' => $rwClean,
                            'desa' => $desaAktif?->nama,
                            'kecamatan' => $desaAktif?->parent?->nama ?? 'Juwana',
                            'kabupaten' => $desaAktif?->parent?->parent?->nama ?? 'Pati',
                        ]);
                    }
                }

                $vol = (float) ($row['estimasi_volume_panen'] ?? 0);
                $harga = isset($row['harga_satuan']) && $row['harga_satuan'] !== '' ? (float) $row['harga_satuan'] : 0.0;
                $totalNilai = isset($row['total_nilai']) && $row['total_nilai'] !== '' ? (float) $row['total_nilai'] : 0.0;
                if ($harga > 0 && $totalNilai <= 0) {
                    $totalNilai = $vol * $harga;
                } elseif ($totalNilai > 0 && $harga <= 0 && $vol > 0) {
                    $harga = $totalNilai / $vol;
                } elseif ($harga > 0 && $totalNilai > 0) {
                    $totalNilai = $vol * $harga;
                }

                PotensiProduksiPetani::updateOrCreate(
                    [
                        'petani_id' => $petani->id,
                        'item_komoditas_id' => $item->id,
                    ],
                    [
                        'luas_lahan_ha' => 0.0,
                        'kapasitas_produksi' => null,
                        'satuan_kapasitas' => null,
                        'estimasi_volume_panen' => $vol,
                        'satuan' => $satuan,
                        'periode_panen' => $periodePanen,
                        'pola_panen' => $periodeResolved['pola_panen'],
                        'interval_tahun' => $periodeResolved['interval_tahun'],
                        'tanggal_pendataan' => $tanggalPendataan,
                        'harga_satuan' => $harga,
                        'total_nilai' => $totalNilai,
                    ]
                );
                $savedCount++;
            }
        });

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))
                ->with('success', "Berhasil menyimpan {$savedCount} data produsen untuk komoditas {$savedItem?->nama}!");
        }

        if ($request->boolean('simpan_dan_input_lagi')) {
            return redirect()
                ->route('pendataan.potensi.create', $savedItem ? ['kategori_id' => $savedItem->masterKomoditas?->id_kategori] : [])
                ->with('success', "Berhasil mencatat {$savedCount} produsen untuk {$savedItem?->nama}. Silakan input komoditas berikutnya.");
        }

        return redirect()
            ->route('pendataan.komoditas.show', $savedItem)
            ->with('success', "Berhasil mencatat {$savedCount} produsen untuk komoditas {$savedItem?->nama}! Berikut ringkasan hasil tingkat desa.");
    }

    public function destroy(PotensiProduksiPetani $potensi): RedirectResponse
    {
        $potensi->delete();

        return back()->with('success', 'Catatan produksi komoditas berhasil dihapus!');
    }

    private function resolveMasterForKategori(
        int $kategoriId,
        mixed $masterIdInput,
        ?string $newMasterNama,
        string $itemNama
    ): int {
        $cleanNewMaster = trim((string) ($newMasterNama ?? ''));
        if ($cleanNewMaster !== '') {
            return MasterKomoditas::findOrCreateByNama($kategoriId, $cleanNewMaster, true)->id;
        }

        if (! empty($masterIdInput)) {
            $master = MasterKomoditas::where('id', (int) $masterIdInput)
                ->where('id_kategori', $kategoriId)
                ->first();
            if ($master) {
                return $master->id;
            }
        }

        // Jika Kelompok (Master) tidak dipilih, masukkan ke antrean Master "Lainnya"
        // agar muncul peringatan global untuk dikelompokkan admin di halaman Item Komoditas.
        return MasterKomoditas::findOrCreateLainnyaForKategori($kategoriId)->id;
    }

    private function generateUniqueItemKode(string $nama): string
    {
        $base = Str::limit(strtoupper(Str::slug($nama, '-')) ?: 'KOMODITAS', 24, '');
        $candidate = $base;
        $counter = 2;

        while (ItemKomoditas::where('kode', $candidate)->exists()) {
            $suffix = '-' . $counter++;
            $candidate = Str::limit($base, 30 - strlen($suffix), '') . $suffix;
        }

        return $candidate;
    }

    /**
     * Mengumpulkan daftar nama dusun/dukuh yang sudah tercatat di desa untuk saran autocomplete.
     *
     * @return string[]
     */
    private function collectDusunSuggestions(?int $wilayahId): array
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

    /**
     * @return array<string, array<int, string>>
     */
    private function periodeRules(): array
    {
        return [
            'pola_panen' => ['nullable', 'in:harian,mingguan,bulanan,triwulan,semester,musiman,tahunan'],
            'frekuensi_per_tahun' => ['nullable', 'integer', 'min:1', 'max:365'],
            'interval_tahun' => ['nullable', 'integer', 'min:1', 'max:50'],
            'bulan_panen' => ['nullable', 'array'],
            'bulan_panen.*' => ['integer', 'min:1', 'max:12'],
            'periode_panen' => ['nullable', 'string', 'max:150'],
        ];
    }
}
