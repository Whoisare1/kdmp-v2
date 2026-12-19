<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Concerns\ModuleCrudController;
use App\Models\Gudang\PenerimaanBarang;
use App\Models\Master\Gudang;
use App\Models\Pembelian\Pembelian;
use App\Models\Master\Barang;
use App\Models\Master\KasBank;
use App\Models\Master\Pihak;
use App\Services\Pembelian\PurchaseRecommendation;
use App\Services\Pembelian\PurchaseRecommendationProvider;
use App\Rules\TenantOwnershipRule;
use App\Services\PembelianService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PembelianController extends ModuleCrudController
{
    protected string $model = Pembelian::class;
    protected string $view = 'pembelian.index';
    protected string $title = 'Pembelian';
    protected string $routeBase = 'pembelian.pembelian';
    protected array $withRelations = ['pihak', 'unitUsaha', 'gudang', 'kasBank', 'detail.barang.satuanDasar', 'detail.satuanInput'];

    private const REQUIRE_INITIAL_BALANCE_FOR_PURCHASE = true;

    public function index(Request $request): View
    {
        $idEntitas = auth()->user()->id_entitas
            ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : null)
            ?? session('entitas_aktif_pilihan');

        $hasModalAwal = ! self::REQUIRE_INITIAL_BALANCE_FOR_PURCHASE
            || ! $idEntitas
            || $this->hasSimpananPokokOrSaldoAwal((int) $idEntitas);

        $filters = $request->validate([
            'archive' => ['sometimes', 'in:1'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:9999'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'day' => ['nullable', 'integer', 'between:1,31'],
        ]);
        $query = Pembelian::with(['pihak', 'unitUsaha', 'gudang', 'kasBank']);
        if ($idEntitas) {
            $query->where('id_entitas', $idEntitas);
        }

        if ($search = $request->query('q')) {
            $query->where(function ($builder) use ($search) {
                $builder->where('kode_pembelian', 'like', "%{$search}%")
                    ->orWhereHas('pihak', fn ($pihak) => $pihak->where('nama', 'like', "%{$search}%"));
            });
        }

        foreach (['year' => 'tanggal_transaksi', 'month' => 'tanggal_transaksi', 'day' => 'tanggal_transaksi'] as $filter => $column) {
            if (isset($filters[$filter])) {
                match ($filter) {
                    'year' => $query->whereYear($column, $filters[$filter]),
                    'month' => $query->whereMonth($column, $filters[$filter]),
                    'day' => $query->whereDay($column, $filters[$filter]),
                };
            }
        }

        $archiveActive = isset($filters['archive'])
            || isset($filters['year'])
            || isset($filters['month'])
            || isset($filters['day']);
        $yearlySummary = isset($filters['year']) && !isset($filters['month']) && !isset($filters['day'])
            ? (clone $query)->selectRaw('COUNT(*) as total_transaksi, COALESCE(SUM(total_pembelian), 0) as total_nilai')->first()
            : null;
        $items = $query
            ->orderByDesc('tanggal_transaksi')
            ->orderByDesc('id_pembelian')
            ->when($archiveActive, fn ($builder) => $builder->paginate(15)->withQueryString(), fn ($builder) => $builder->limit(5)->get());

        return view('pembelian.index', [
            'title' => $this->title,
            'routeBase' => $this->routeBase,
            'items' => $items,
            'archiveActive' => $archiveActive,
            'archiveFilters' => $filters,
            'yearlySummary' => $yearlySummary,
            'hasModalAwal' => $hasModalAwal,
        ]);
    }

    /**
     * Memeriksa apakah koperasi telah mencatat transaksi Setoran Simpanan Pokok
     * atau Saldo Awal Kas sebelum diizinkan membuat Order Pembelian.
     */
    protected function hasSimpananPokokOrSaldoAwal(int $idEntitas): bool
    {
        // 1. Cek apakah ada Setoran Simpanan Pokok di simpanan_anggota,
        //    atau jurnal ber-kode SPK, atau transaksi kas masuk ke akun modal simpanan pokok (311)
        try {
            $adaSimpanan = DB::table('simpanan_anggota')
                ->where('id_entitas', $idEntitas)
                ->where('jenis', 'pokok')
                ->exists();

            if ($adaSimpanan) {
                return true;
            }
        } catch (\Throwable) {
        }

        try {
            if (Schema::hasTable('kas_transaksi')) {
                $adaKasSimpanan = DB::table('kas_transaksi')
                    ->where('id_entitas', $idEntitas)
                    ->where('jenis', 'masuk')
                    ->where('kode_akun_lawan', 'like', '31%')
                    ->exists();

                if ($adaKasSimpanan) {
                    return true;
                }
            }
        } catch (\Throwable) {
        }

        // 2. Cek langsung ke database akuntansi tenant (TANPA v_saldo_berjalan / SUM):
        //    - Saldo akun induk 111 (Kas & Bank) di buku_besar > 0 (hasil rollup SP)
        //    - Atau sudah ada jurnal Saldo Awal (sumber = 'SA') / Simpanan Pokok (SPK)
        try {
            $saldoKasInduk = \App\Services\TenantAkuntansiService::getSaldoAkun($idEntitas, ['111'])['111'] ?? 0.0;
            if ($saldoKasInduk > 0) {
                return true;
            }

            $adaJurnalModalAtauSa = DB::connection('akuntansi')->table('jurnal')
                ->where('status_posting', 1)
                ->where(function ($q) {
                    $q->where('sumber', 'SA')
                      ->orWhere('nota', 'like', 'SPK%');
                })
                ->exists();

            if ($adaJurnalModalAtauSa) {
                return true;
            }
        } catch (\Throwable $e) {
            // Jika database tenant belum diinisialisasi
        }

        return false;
    }

    /** Tampilkan form pembelian dari desa lain/warga lokal dan stok konsinyasi. */
    public function create(): View
    {
        return $this->formView(false);
    }

    public function createKonsinyasi(): View
    {
        return $this->formView(true);
    }

    private function formView(bool $isConsignmentForm): View
    {
        $idEntitas = auth()->user()->id_entitas
            ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : null)
            ?? session('entitas_aktif_pilihan')
            ?? \App\Models\Tenant\Entitas::value('id_entitas');

        if (self::REQUIRE_INITIAL_BALANCE_FOR_PURCHASE && $idEntitas && ! $this->hasSimpananPokokOrSaldoAwal((int) $idEntitas)) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                redirect()->route("{$this->routeBase}.index")
                    ->with('error', 'Koperasi baru wajib mencatat transaksi Setoran Simpanan Pokok atau Saldo Awal Kas terlebih dahulu sebelum diizinkan membuat Order Pembelian.')
            );
        }

        $pihaks = Pihak::where('id_entitas', $idEntitas)
            ->where('is_active', true)
            ->whereIn('jenis_pihak', ['entitas_lain', 'petani', 'warga'])
            ->orderBy('nama')
            ->get();
        $barangs = Barang::with(['unitUsaha', 'satuanDasar', 'konversiSatuan.satuan'])
            ->where('is_active', true)
            ->orderBy('nama_barang')
            ->get();
        $barangKgIds = $this->barangKgIds($barangs);
        $gudangs = Gudang::where('id_entitas', $idEntitas)
            ->where('is_active', true)
            ->orderBy('nama_gudang')
            ->get();
        $kasBanks = KasBank::when($idEntitas, fn ($q) => $q->where('id_entitas', $idEntitas))
            ->where('is_active', true)
            ->orderBy('jenis')
            ->orderBy('nama')
            ->get();

        if ($kasBanks->isEmpty()) {
            $kasBanks = KasBank::where('is_active', true)->orderBy('jenis')->orderBy('nama')->get();
        }

        $permintaanPembelianPending = $this->purchaseRequestOptions($barangs, $gudangs, $pihaks, (int) $idEntitas);
        $permintaanPembelian = $permintaanPembelianPending
            ->firstWhere('id_permintaan_pembelian', request()->query('permintaan'));

        return view('pembelian.create', [
            'title' => $isConsignmentForm ? 'Pengambilan Konsinyasi' : 'Tambah Pembelian',
            'routeBase' => $this->routeBase,
            'isConsignmentForm' => $isConsignmentForm,
            'pihaks' => $pihaks,
            'barangs' => $barangs,
            'barangKgIds' => $barangKgIds,
            'gudangs' => $gudangs,
            'kasBanks' => $kasBanks,
            'permintaanPembelian' => $permintaanPembelian,
            'permintaanPembelianPending' => $permintaanPembelianPending,
        ]);
    }

    public function storeKonsinyasi(Request $request): RedirectResponse
    {
        $request->merge(['source' => 'pengambilan_konsinyasi']);

        return $this->store($request);
    }

    /** Simpan pembelian dari desa lain atau warga lokal. */
    public function store(Request $request): RedirectResponse
    {
        try {
            $idEntitas = auth()->user()->id_entitas
                ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : null)
                ?? \App\Models\Tenant\Entitas::value('id_entitas');

            if (!$idEntitas) {
                throw new \RuntimeException('Entitas aktif tidak ditemukan. Masuk menggunakan akun koperasi yang terhubung ke entitas.');
            }

            if (self::REQUIRE_INITIAL_BALANCE_FOR_PURCHASE && ! $this->hasSimpananPokokOrSaldoAwal((int) $idEntitas)) {
                return redirect()->route("{$this->routeBase}.index")
                    ->with('error', 'Koperasi baru wajib mencatat transaksi Setoran Simpanan Pokok atau Saldo Awal Kas terlebih dahulu sebelum diizinkan membuat Order Pembelian.');
            }

            $source = $request->input('source');
            $isConsignmentSubmission = $request->routeIs('pembelian.konsinyasi.store');
            $namaPihakSumber = trim((string) $request->input('nama_pihak_sumber'));
            $jenisPihakDiizinkan = in_array($source, ['desa_lain', 'pengambilan_konsinyasi'], true)
                ? ['entitas_lain']
                : ['petani', 'warga'];
            $pihakMatches = Pihak::query()
                ->where('id_entitas', $idEntitas)
                ->where('is_active', true)
                ->whereIn('jenis_pihak', $jenisPihakDiizinkan)
                ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($namaPihakSumber)])
                ->when($source === 'pengambilan_konsinyasi', fn ($query) => $query->whereNotNull('id_entitas_mitra'))
                ->get();
            $request->merge(['id_pihak' => $pihakMatches->count() === 1 ? $pihakMatches->first()->id_pihak : null]);

            $catalogBarang = Barang::with(['satuanDasar', 'konversiSatuan.satuan'])
                ->where('is_active', true)
                ->get();
            $barangKgIds = $this->barangKgIds($catalogBarang);
            $itemsManual = $request->input('items', []);
            $resolvedUnitUsahaIds = [];
            foreach ($itemsManual as $index => $itemManual) {
                $namaBarang = trim((string) ($itemManual['nama_barang'] ?? ''));
                $barangMatches = $catalogBarang
                    ->filter(fn (Barang $barang) => in_array((int) $barang->id_barang, $barangKgIds, true)
                        && mb_strtolower(trim($barang->nama_barang)) === mb_strtolower($namaBarang));

                if ($request->filled('id_permintaan_pembelian')) {
                    $barangMatches = $barangMatches->where('id_unit_usaha', $request->input('id_unit_usaha'));
                } elseif ($barangMatches->count() > 1 && $request->filled('id_unit_usaha')) {
                    $matchesInSelectedUnit = $barangMatches->where('id_unit_usaha', $request->input('id_unit_usaha'));
                    if ($matchesInSelectedUnit->isNotEmpty()) {
                        $barangMatches = $matchesInSelectedUnit;
                    }
                }

                if ($barangMatches->count() === 1) {
                    /** @var Barang $barangTerpilih */
                    $barangTerpilih = $barangMatches->first();
                    $itemsManual[$index]['id_barang'] = (int) $barangTerpilih->id_barang;
                    $resolvedUnitUsahaIds[] = (int) $barangTerpilih->id_unit_usaha;

                    if (blank($itemsManual[$index]['id_satuan'] ?? null)) {
                        $konversiKg = $barangTerpilih->konversiSatuan
                            ->filter(fn ($conversion) => strtoupper($conversion->satuan?->kode_satuan ?? '') === 'KG');
                        $satuanKg = $konversiKg->first(fn ($conversion) => $conversion->is_default_beli)
                            ?? $konversiKg->first();
                        $itemsManual[$index]['id_satuan'] = strtoupper($barangTerpilih->satuanDasar?->kode_satuan ?? '') === 'KG'
                            ? $barangTerpilih->id_satuan_dasar
                            : $satuanKg?->id_satuan;
                    }
                } else {
                    $itemsManual[$index]['id_barang'] = null;
                }
            }
            $request->merge(['items' => $itemsManual]);

            $resolvedUnitUsahaIds = collect($resolvedUnitUsahaIds)->unique()->values();
            if (! $request->filled('id_permintaan_pembelian') && $resolvedUnitUsahaIds->count() === 1) {
                $request->merge(['id_unit_usaha' => $resolvedUnitUsahaIds->first()]);
            } elseif (! $request->filled('id_permintaan_pembelian') && $resolvedUnitUsahaIds->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Semua barang dalam satu transaksi pembelian harus berasal dari unit usaha yang sama.',
                ]);
            }

            $pihakExistsRule = Rule::exists('master_pihak', 'id_pihak')
                ->where('id_entitas', $idEntitas)
                ->where('is_active', true)
                ->whereIn('jenis_pihak', in_array($source, ['desa_lain', 'pengambilan_konsinyasi'], true)
                    ? ['entitas_lain']
                    : ['petani', 'warga']);
            if ($source === 'pengambilan_konsinyasi') {
                $pihakExistsRule->whereNotNull('id_entitas_mitra');
            }

            if (! $request->filled('id_unit_usaha')) {
                $firstBarangId = data_get($request->input('items'), '0.id_barang');
                $unitUsahaId = $firstBarangId
                    ? Barang::where('id_barang', $firstBarangId)->value('id_unit_usaha')
                    : \App\Models\Master\UnitUsaha::where('kode_unit_usaha', 'SEMBAKO')->value('id_unit_usaha');

                if (! $unitUsahaId) {
                    $unitUsahaId = \App\Models\Master\UnitUsaha::value('id_unit_usaha') ?? 1;
                }
                $request->merge(['id_unit_usaha' => $unitUsahaId]);
            }

            if (! $request->filled('id_gudang')) {
                $gudangId = Gudang::where('id_entitas', $idEntitas)->where('is_active', true)->value('id_gudang');
                if ($gudangId) {
                    $request->merge(['id_gudang' => $gudangId]);
                }
            }

            $validated = $request->validate([
                'source' => ['required', Rule::in($isConsignmentSubmission
                    ? ['pengambilan_konsinyasi']
                    : ['desa_lain', 'warga_lokal'])],
                'nama_pihak_sumber' => ['required', 'string', 'max:150'],
                'id_permintaan_pembelian' => [
                    'nullable',
                    'string',
                    'max:40',
                    Rule::prohibitedIf($request->input('source') === 'pengambilan_konsinyasi'),
                ],
                'id_pihak' => [
                    Rule::requiredIf($request->filled('id_permintaan_pembelian') || $source === 'pengambilan_konsinyasi'),
                    'nullable',
                    'integer',
                    $pihakExistsRule,
                ],
                'jenis_pembayaran' => [
                    'required',
                    Rule::in($request->input('source') === 'pengambilan_konsinyasi'
                        ? ['kredit']
                        : ['tunai', 'transfer', 'kredit']),
                ],
                'id_kas_bank' => [
                    'nullable',
                    Rule::prohibitedIf($request->input('source') === 'pengambilan_konsinyasi'),
                    'exists:master_kas_bank,id_kas_bank',
                    function ($attribute, $value, $fail) use ($idEntitas) {
                        if ($value && ! KasBank::where('id_kas_bank', $value)->where('id_entitas', $idEntitas)->exists()) {
                            $fail('Kas/Bank tidak tersedia untuk entitas aktif.');
                        }
                    },
                ],
                'tgl_jatuh_tempo' => [
                    'nullable',
                    'date_format:Y-m-d',
                    'after_or_equal:today',
                    Rule::requiredIf($request->input('jenis_pembayaran') === 'kredit'),
                ],
                'diskon' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
                'id_unit_usaha' => ['required', 'exists:master_unit_usaha,id_unit_usaha'],
                'id_gudang' => [
                    'required',
                    Rule::exists('gudang', 'id_gudang')->where('id_entitas', $idEntitas)->where('is_active', true),
                ],
                'items' => ['required', 'array', 'min:1'],
                'items.*.nama_barang' => ['required', 'string', 'max:150'],
                'items.*.id_barang' => ['required', 'exists:master_barang,id_barang'],
                'items.*.id_satuan' => ['required', 'exists:satuan,id'],
                'items.*.qty_dasar' => ['required', 'numeric', 'min:0.01'],
                'items.*.total_harga' => [
                    'required',
                    'numeric',
                    'min:' . ($request->input('source') === 'pengambilan_konsinyasi' ? '0.01' : '0'),
                ],
            ], [
                'source.required' => 'Pilih sumber pembelian terlebih dahulu.',
                'nama_pihak_sumber.required' => 'Isi nama pihak sumber pembelian.',
                'nama_pihak_sumber.max' => 'Nama pihak sumber maksimal 150 karakter.',
                'id_pihak.required' => 'Pilih pihak yang sesuai dengan rekomendasi Gudang atau data mitra konsinyasi.',
                'id_pihak.exists' => 'Pihak sumber tidak sesuai dengan entitas atau jenis sumber yang dipilih.',
                'items.*.nama_barang.required' => 'Isi nama barang pada setiap baris.',
                'items.*.id_barang.required' => 'Nama barang harus cocok dengan barang aktif pada katalog untuk unit usaha yang dipilih.',
                'items.*.id_barang.exists' => 'Barang yang dipilih tidak ditemukan pada katalog.',
                'items.*.id_satuan.required' => 'Satuan barang belum terisi. Pilih nama barang yang tersedia pada saran katalog.',
                'items.*.id_satuan.exists' => 'Satuan barang tidak ditemukan.',
                'items.*.qty_dasar.required' => 'Isi jumlah barang yang dibeli.',
                'items.*.qty_dasar.min' => 'Jumlah barang harus lebih besar dari nol.',
                'items.*.total_harga.required' => 'Isi total harga untuk jumlah barang pada baris tersebut.',
            ]);

            if ($pihakMatches->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'nama_pihak_sumber' => 'Nama pihak cocok dengan lebih dari satu data. Gunakan nama yang membedakan atau pilih rekomendasi Gudang.',
                ]);
            }

            $permintaanPembelian = null;
            if (! empty($validated['id_permintaan_pembelian'])) {
                $barangs = Barang::with(['unitUsaha', 'satuanDasar', 'konversiSatuan.satuan'])
                    ->where('is_active', true)
                    ->orderBy('nama_barang')
                    ->get();
                $gudangs = Gudang::where('id_entitas', $idEntitas)
                    ->where('is_active', true)
                    ->orderBy('nama_gudang')
                    ->get();
                $pihaks = Pihak::where('id_entitas', $idEntitas)
                    ->where('is_active', true)
                    ->whereIn('jenis_pihak', ['entitas_lain', 'petani', 'warga'])
                    ->orderBy('nama')
                    ->get();
                $permintaanPembelian = $this->purchaseRequestOptions(
                    $barangs,
                    $gudangs,
                    $pihaks,
                    (int) $idEntitas,
                )->firstWhere('id_permintaan_pembelian', $validated['id_permintaan_pembelian']);

                if (! $permintaanPembelian) {
                    throw new \RuntimeException('Rekomendasi pembelian tidak ditemukan atau sudah diproses.');
                }

                $supplierRecommendation = $permintaanPembelian->supplier_recommendations
                    ->firstWhere('id_pihak', (int) $validated['id_pihak']);
                $requestedItems = array_values($validated['items']);
                if ($permintaanPembelian->is_external_recommendation) {
                    if (! $supplierRecommendation) {
                        throw new \RuntimeException('Pilih pihak sumber yang direkomendasikan Gudang untuk permintaan ini.');
                    }
                    if ($validated['source'] !== $supplierRecommendation->sumber_rekomendasi) {
                        throw new \RuntimeException('Jenis sumber harus sesuai dengan pihak yang direkomendasikan.');
                    }
                    $availableQuantity = $supplierRecommendation->jumlah_tersedia_rekomendasi;
                    if ($availableQuantity !== null
                        && (float) $requestedItems[0]['qty_dasar'] > (float) $availableQuantity + 0.00005) {
                        throw new \RuntimeException('Jumlah tersedia dari pemasok rekomendasi belum mencukupi permintaan.');
                    }
                } elseif ($validated['source'] !== $permintaanPembelian->sumber_pembelian) {
                    throw new \RuntimeException('Sumber pembelian harus sesuai rekomendasi permintaan.');
                }

                if (
                    (int) $validated['id_gudang'] !== (int) $permintaanPembelian->gudang->id_gudang
                    || (int) $validated['id_unit_usaha'] !== (int) ($permintaanPembelian->id_unit_usaha ?? $permintaanPembelian->barang->id_unit_usaha)
                    || count($requestedItems) !== 1
                    || (int) $requestedItems[0]['id_barang'] !== (int) $permintaanPembelian->id_barang
                    || (int) $requestedItems[0]['id_satuan'] !== (int) ($permintaanPembelian->id_satuan ?? $permintaanPembelian->barang->id_satuan_dasar)
                    || abs((float) $requestedItems[0]['qty_dasar'] - (float) $permintaanPembelian->qty_diminta) > 0.00005
                ) {
                    throw new \RuntimeException('Barang, jumlah, unit usaha, dan gudang harus sesuai notifikasi yang dipilih.');
                }

                if (! $supplierRecommendation && ! $permintaanPembelian->is_external_recommendation) {
                    throw new \RuntimeException('Pilih pemasok yang termasuk dalam rekomendasi permintaan.');
                }
                if (
                    $permintaanPembelian->is_external_recommendation
                    && (
                        $validated['source'] !== $supplierRecommendation->sumber_rekomendasi
                        || (
                            $supplierRecommendation->jumlah_tersedia_rekomendasi !== null
                            && (float) $requestedItems[0]['qty_dasar']
                                > (float) $supplierRecommendation->jumlah_tersedia_rekomendasi + 0.00005
                        )
                    )
                ) {
                    throw new \RuntimeException('Sumber atau jumlah pembelian melebihi rekomendasi pemasok Gudang.');
                }
            }

            $idKasBank = $validated['id_kas_bank'] ?? null;
            if (! $idKasBank && in_array($validated['jenis_pembayaran'], ['tunai', 'transfer'], true)) {
                $idKasBank = KasBank::where('id_entitas', $idEntitas)
                    ->where('jenis', $validated['jenis_pembayaran'] === 'tunai' ? 'kas' : 'bank')
                    ->where('is_active', true)
                    ->value('id_kas_bank')
                    ?? KasBank::where('is_active', true)->value('id_kas_bank');
            }

            $items = collect($validated['items'] ?? [])
                ->map(function ($item) {
                    return [
                        'id_barang' => (int) $item['id_barang'],
                        'id_satuan' => (int) $item['id_satuan'],
                        'qty_dasar' => (float) $item['qty_dasar'],
                        'total_harga' => (float) $item['total_harga'],
                    ];
                })
                ->values()
                ->all();

            $pembelian = DB::transaction(function () use ($idEntitas, $validated, $items, $idKasBank, $permintaanPembelian) {
                $idPihak = $validated['id_pihak'] ?? null;
                if (! $idPihak) {
                    $jenisPihak = $validated['source'] === 'desa_lain' ? 'entitas_lain' : 'warga';
                    $namaPihak = trim($validated['nama_pihak_sumber']);
                    $pihak = Pihak::query()
                        ->where('id_entitas', $idEntitas)
                        ->whereIn('jenis_pihak', $jenisPihak === 'entitas_lain' ? ['entitas_lain'] : ['petani', 'warga'])
                        ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($namaPihak)])
                        ->lockForUpdate()
                        ->first();

                    $pihak ??= Pihak::create([
                        'id_entitas' => $idEntitas,
                        'jenis_pihak' => $jenisPihak,
                        'nama' => $namaPihak,
                        'is_anggota' => false,
                        'is_active' => true,
                    ]);
                    $idPihak = (int) $pihak->id_pihak;
                }

                $pembelian = PembelianService::createQuickPurchase(
                    $idEntitas,
                    $idPihak,
                    (int) $validated['id_unit_usaha'],
                    (int) $validated['id_gudang'],
                    $items,
                    $validated['jenis_pembayaran'],
                    $validated['tgl_jatuh_tempo'] ?? null,
                    $idKasBank ? (int) $idKasBank : null,
                    $validated['source'],
                    (float) ($validated['diskon'] ?? 0),
                );

                if ($permintaanPembelian?->is_external_recommendation) {
                    app(PurchaseRecommendationProvider::class)->markProcessed(
                        (int) $idEntitas,
                        (string) $permintaanPembelian->recommendation_id,
                        $pembelian,
                    );
                }

                return $pembelian;
            });

            if ($permintaanPembelian) {
                if ($permintaanPembelian->is_external_recommendation) {
                    $provider = app(PurchaseRecommendationProvider::class);
                    $provider->markProcessed((int) $idEntitas, $permintaanPembelian->recommendation_id, $pembelian);
                } else {
                    $processed = collect(session('pembelian_dummy_requests_processed', []))
                        ->push($permintaanPembelian->id_permintaan_pembelian)
                        ->unique()
                        ->values()
                        ->all();
                    session(['pembelian_dummy_requests_processed' => $processed]);

                    if (str_starts_with((string) $permintaanPembelian->id_permintaan_pembelian, 'PR-')) {
                        $idPr = (int) str_replace('PR-', '', $permintaanPembelian->id_permintaan_pembelian);
                        \App\Models\Perencanaan\PermintaanPengadaan::where('id_permintaan', $idPr)
                            ->update(['status' => 'jadi_pembelian']);
                        $pembelian->update(['id_permintaan' => $idPr]);
                    }
                }
            }

            return redirect()->route("{$this->routeBase}.show", $pembelian)
                ->with('success', "Pembelian {$pembelian->kode_pembelian} berhasil dibuat sebagai draft. Setujui pembelian, lalu posting jurnal secara terpisah.");
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Read-only planning requests retained alongside warehouse recommendations.
     *
     * @param  Collection<int, Barang>  $barangs
     * @param  Collection<int, Gudang>  $gudangs
     * @param  Collection<int, Pihak>  $pihaks
     * @return Collection<int, object>
     */
    private function planningPurchaseRequests(
        Collection $barangs,
        Collection $gudangs,
        Collection $pihaks,
        int $idEntitas,
    ): Collection {
        $barangKgIds = $this->barangKgIds($barangs);
        $barangsKg = $barangs->whereIn('id_barang', $barangKgIds)->values();

        if ($barangsKg->isEmpty() || $gudangs->isEmpty()) {
            return collect();
        }

        $processed = collect(session('pembelian_dummy_requests_processed', []));
        $realItems = collect();

        $realPrs = \App\Models\Perencanaan\PermintaanPengadaan::with([
            'detail.barang.satuanDasar',
            'detail.barang.konversiSatuan.satuan',
            'gudang',
        ])
            ->where('id_entitas', $idEntitas)
            ->where('status', 'disetujui')
            ->orderByDesc('id_permintaan')
            ->get();

        foreach ($realPrs as $pr) {
            foreach ($pr->detail as $detail) {
                $barang = $detail->barang;
                if (! $barang) {
                    continue;
                }
                $idSatuanKg = strtoupper($barang->satuanDasar?->kode_satuan ?? '') === 'KG'
                    ? $barang->id_satuan_dasar
                    : $barang->konversiSatuan
                        ->first(fn ($conversion) => strtoupper($conversion->satuan?->kode_satuan ?? '') === 'KG')
                        ?->id_satuan;

                $realItems->push((object) [
                    'id_permintaan_pembelian' => "PR-{$pr->id_permintaan}",
                    'recommendation_id' => null,
                    'is_external_recommendation' => false,
                    'kode_permintaan' => $pr->kode_permintaan,
                    'sumber_pembelian' => 'warga_lokal',
                    'barang' => $barang,
                    'id_barang' => $barang->id_barang,
                    'id_satuan' => $idSatuanKg ?? $barang->id_satuan_dasar,
                    'id_unit_usaha' => $barang->id_unit_usaha,
                    'gudang' => $pr->gudang ?? $gudangs->first(),
                    'qty_diminta' => (float) $detail->jumlah_diminta,
                    'supplier_recommendations' => $pihaks->take(5)->values(),
                    'pihak_rekomendasi' => null,
                    'harga_total_rekomendasi' => null,
                ]);
            }
        }

        return $realItems
            ->reject(fn (object $requestItem) => $processed->contains($requestItem->id_permintaan_pembelian))
            ->values();
    }

    /**
     * Include both approved planning PRs and recommendations published by Gudang.
     */
    private function purchaseRequestOptions(
        Collection $barangs,
        Collection $gudangs,
        Collection $pihaks,
        int $idEntitas,
    ): Collection {
        $planningRequests = $this->planningPurchaseRequests($barangs, $gudangs, $pihaks, $idEntitas);

        if (! app()->bound(PurchaseRecommendationProvider::class)) {
            return $planningRequests;
        }

        $gudangRecommendations = app(PurchaseRecommendationProvider::class)
            ->pendingForEntity($idEntitas)
            ->filter(fn ($recommendation) => $recommendation instanceof PurchaseRecommendation
                && $recommendation->idEntitasTujuan === $idEntitas)
            ->map(function (PurchaseRecommendation $recommendation): object {
                $supplierCandidates = $recommendation->supplierCandidates->map(function ($candidate) {
                    $party = clone $candidate->pihak;
                    $party->setAttribute('sumber_rekomendasi', $candidate->sourceType);
                    $party->setAttribute('asal_rekomendasi', $candidate->originName);
                    $party->setAttribute('jumlah_tersedia_rekomendasi', $candidate->availableQuantity);
                    $party->setAttribute('satuan_rekomendasi', $candidate->unit);
                    $party->setAttribute('harga_standar_rekomendasi', $candidate->standardSellingPrice);

                    return $party;
                })->values();
                $preferredCandidate = $recommendation->preferredSupplier();
                $preferred = $preferredCandidate
                    ? $supplierCandidates->firstWhere('id_pihak', (int) $preferredCandidate->pihak->id_pihak)
                    : null;

                return (object) [
                    'id_permintaan_pembelian' => 'REK-' . $recommendation->id,
                    'recommendation_id' => $recommendation->id,
                    'is_external_recommendation' => true,
                    'kode_permintaan' => $recommendation->requestCode,
                    'sumber_pembelian' => $preferred?->sumber_rekomendasi ?? 'warga_lokal',
                    'barang' => $recommendation->barang,
                    'id_barang' => $recommendation->barang->id_barang,
                    'id_satuan' => $recommendation->idSatuan,
                    'id_unit_usaha' => $recommendation->unitUsaha->id_unit_usaha,
                    'gudang' => $recommendation->gudang,
                    'qty_diminta' => $recommendation->quantity,
                    'supplier_recommendations' => $supplierCandidates,
                    'pihak_rekomendasi' => $preferred,
                    'harga_total_rekomendasi' => $preferred?->harga_standar_rekomendasi !== null
                        ? round((float) $preferred->harga_standar_rekomendasi * $recommendation->quantity, 2)
                        : null,
                ];
            })
            ->values();

        return $planningRequests->merge($gudangRecommendations)->values();
    }

    /**
     * Tampilkan detail pembelian
     */
    public function show(int|string $id): View
    {
        $pembelian = Pembelian::with($this->withRelations)->findOrFail($id);
        $penerimaanGudang = PenerimaanBarang::query()
            ->where('id_pembelian', $pembelian->id_pembelian)
            ->latest('id_penerimaan')
            ->get();
        $canAccessGudang = auth()->user()?->hasAnyPeran(['admin_gudang']) ?? false;

        return view('pembelian.show', [
            'title' => "Pembelian {$pembelian->kode_pembelian}",
            'routeBase' => $this->routeBase,
            'item' => $pembelian,
            'penerimaanGudang' => $penerimaanGudang,
            'canAccessGudang' => $canAccessGudang,
        ]);
    }

    public function invoice(Pembelian $pembelian): View
    {
        abort_unless(in_array($pembelian->status, ['disetujui', 'diterima', 'selesai'], true), 404);

        $pembelian->load([
            'pihak',
            'unitUsaha',
            'gudang',
            'kasBank',
            'detail.barang.satuanDasar',
            'detail.barang.konversiSatuan.satuan',
            'detail.satuanInput',
        ]);

        $pembelian->detail->each(function ($line) {
            $factor = strtoupper($line->barang?->satuanDasar?->kode_satuan ?? '') === 'KG'
                ? 1
                : (float) ($line->barang?->konversiSatuan
                    ->first(fn ($conversion) => strtoupper($conversion->satuan?->kode_satuan ?? '') === 'KG')
                    ?->faktor_ke_dasar ?? 0);

            $qtyKg = $factor > 0 ? (float) $line->qty_dasar / $factor : null;
            $line->setAttribute('qty_kg', $qtyKg);
            $line->setAttribute('harga_per_kg', $qtyKg > 0 ? (float) $line->subtotal / $qtyKg : null);
        });

        return view('pembelian.invoice', [
            'item' => $pembelian,
        ]);
    }

    /**
     * Form edit pembelian (hanya untuk status draft)
     */
    public function edit(int|string $id): View
    {
        $pembelian = Pembelian::with(['detail.barang.satuanDasar', 'detail.barang.konversiSatuan.satuan', 'detail.satuanInput', 'pihak', 'unitUsaha', 'gudang', 'kasBank'])
            ->findOrFail($id);

        abort_if(
            $pembelian->status !== 'draft',
            403,
            "Pembelian dengan status '{$pembelian->status}' tidak dapat diedit. Menu edit hanya tersedia untuk pembelian berstatus draft."
        );

        $idEntitas = auth()->user()->id_entitas
            ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : null)
            ?? \App\Models\Tenant\Entitas::value('id_entitas');

        $pihaks = Pihak::when($idEntitas, fn ($q) => $q->where('id_entitas', $idEntitas))->get();
        $barangs = Barang::with(['unitUsaha', 'satuanDasar', 'konversiSatuan.satuan'])->forEntitas($idEntitas)
            ->where('is_active', true)
            ->orderBy('nama_barang')
            ->get();
        $barangKgIds = $this->barangKgIds($barangs);
        $editItems = $pembelian->detail->map(function ($detail) {
            $barang = $detail->barang;
            $kgConversion = strtoupper($barang?->satuanDasar?->kode_satuan ?? '') === 'KG'
                ? null
                : $barang?->konversiSatuan
                    ->first(fn ($conversion) => strtoupper($conversion->satuan?->kode_satuan ?? '') === 'KG');
            $factorKg = strtoupper($barang?->satuanDasar?->kode_satuan ?? '') === 'KG'
                ? 1.0
                : (float) ($kgConversion?->faktor_ke_dasar ?? 0);

            if ($factorKg <= 0) {
                return [
                    'id_barang' => $detail->id_barang,
                    'id_satuan' => $detail->id_satuan_input,
                    'qty_dasar' => $detail->qty_input,
                    'harga_satuan' => $detail->harga_satuan_input,
                ];
            }

            $qtyKg = (float) $detail->qty_dasar / $factorKg;

            return [
                'id_barang' => $detail->id_barang,
                'id_satuan' => $kgConversion?->id_satuan ?? $barang->id_satuan_dasar,
                'qty_dasar' => $qtyKg,
                'harga_satuan' => $qtyKg > 0 ? (float) $detail->subtotal / $qtyKg : 0,
            ];
        });

        $kasBanks = KasBank::when($idEntitas, fn ($q) => $q->where('id_entitas', $idEntitas))
            ->where('is_active', true)
            ->orderBy('jenis')
            ->orderBy('nama')
            ->get();

        if ($kasBanks->isEmpty()) {
            $kasBanks = KasBank::where('is_active', true)->orderBy('jenis')->orderBy('nama')->get();
        }

        $gudangs = Gudang::when($idEntitas, fn ($q) => $q->where('id_entitas', $idEntitas))
            ->where('is_active', true)
            ->orderBy('nama_gudang')
            ->get();

        return view('pembelian.edit', [
            'title' => "Edit Pembelian {$pembelian->kode_pembelian}",
            'routeBase' => $this->routeBase,
            'item' => $pembelian,
            'pihaks' => $pihaks,
            'barangs' => $barangs,
            'barangKgIds' => $barangKgIds,
            'editItems' => $editItems,
            'kasBanks' => $kasBanks,
            'gudangs' => $gudangs,
        ]);
    }

    /**
     * Update pembelian (hanya untuk status draft)
     */
    public function update(Request $request, int|string $id): RedirectResponse
    {
        $pembelian = Pembelian::findOrFail($id);

        if ($pembelian->status !== 'draft') {
            return redirect()->route("{$this->routeBase}.show", $pembelian)
                ->with('error', "Pembelian dengan status '{$pembelian->status}' tidak dapat diedit. Menu edit hanya tersedia untuk pembelian berstatus draft.");
        }

        $idEntitas = auth()->user()->id_entitas
            ?? (app()->bound('entitas_aktif') ? app('entitas_aktif') : null)
            ?? \App\Models\Tenant\Entitas::value('id_entitas');
        $isConsignmentIntake = $pembelian->sumber_pembelian === 'pengambilan_konsinyasi';
        $pihakExistsRule = Rule::exists('master_pihak', 'id_pihak')
            ->where('id_entitas', $idEntitas)
            ->where('is_active', true)
            ->whereIn('jenis_pihak', $isConsignmentIntake ? ['entitas_lain'] : ['entitas_lain', 'petani', 'warga']);
        if ($isConsignmentIntake) {
            $pihakExistsRule->whereNotNull('id_entitas_mitra');
        }

        $validated = $request->validate([
            'id_pihak' => [
                'required',
                'integer',
                $pihakExistsRule,
            ],
            'jenis_pembayaran' => [
                'required',
                Rule::in($isConsignmentIntake ? ['kredit'] : ['tunai', 'transfer', 'kredit']),
            ],
            'id_kas_bank' => [
                'nullable',
                Rule::prohibitedIf($isConsignmentIntake),
                Rule::requiredIf(in_array($request->input('jenis_pembayaran'), ['tunai', 'transfer'], true)),
                Rule::exists('master_kas_bank', 'id_kas_bank')
                    ->where('id_entitas', $idEntitas),
            ],
            'tgl_jatuh_tempo' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:today',
                Rule::requiredIf($request->input('jenis_pembayaran') === 'kredit'),
            ],
            'diskon' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'id_unit_usaha' => 'nullable|exists:master_unit_usaha,id_unit_usaha',
            'id_gudang' => ['nullable', 'integer', new TenantOwnershipRule('gudang', 'id_gudang')],
            'items' => 'required|array|min:1',
            'items.*.id_barang' => 'required|exists:master_barang,id_barang',
            'items.*.id_satuan' => 'required|exists:satuan,id',
            'items.*.qty_dasar' => 'required|numeric|min:0.01',
            'items.*.harga_satuan' => [
                'required',
                'numeric',
                'min:' . ($isConsignmentIntake ? '0.01' : '0'),
            ],
        ]);

        try {
            PembelianService::updatePurchase(
                $pembelian,
                $validated,
            );

            return redirect()->route("{$this->routeBase}.show", $pembelian)
                ->with('success', "Pembelian {$pembelian->kode_pembelian} berhasil diperbarui.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /** Setujui pembelian; posting jurnal dilakukan lewat aksi terpisah. */
    public function approve(Pembelian $pembelian): RedirectResponse
    {
        try {
            $approved = PembelianService::approvePembelian($pembelian, auth()->id());

            return redirect()->route("{$this->routeBase}.show", $approved)
                ->with('success', "Pembelian {$approved->kode_pembelian} disetujui. Ajukan jurnal secara terpisah jika sudah siap.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function ajukanAkuntansi(Pembelian $pembelian): RedirectResponse
    {
        try {
            $posted = PembelianService::ajukanPostingAkuntansi($pembelian, auth()->id());

            return redirect()->route("{$this->routeBase}.show", $posted)
                ->with('success', "Jurnal pembelian {$posted->kode_pembelian} berhasil diposting.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * @param  Collection<int, Barang>  $barangs
     * @return list<int>
     */
    private function barangKgIds(Collection $barangs): array
    {
        return $barangs
            ->filter(fn (Barang $barang) => strtoupper($barang->satuanDasar?->kode_satuan ?? '') === 'KG'
                || $barang->konversiSatuan->contains(
                    fn ($conversion) => strtoupper($conversion->satuan?->kode_satuan ?? '') === 'KG',
                ))
            ->pluck('id_barang')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function cancel(Pembelian $pembelian): RedirectResponse
    {
        try {
            PembelianService::cancelPurchase($pembelian);

            return redirect()->route("{$this->routeBase}.index")
                ->with('success', "Pembelian {$pembelian->kode_pembelian} dibatalkan.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Tampilkan form GRN (penerimaan barang)
     */
    public function createGrn(Pembelian $pembelian): RedirectResponse
    {
        if ($pembelian->status !== 'disetujui') {
            return redirect()->route("{$this->routeBase}.show", $pembelian)
                ->with('error', 'GRN hanya dapat dibuat untuk pembelian yang sudah disetujui dan belum diterima.');
        }

        if (! $pembelian->id_jurnal) {
            return redirect()->route("{$this->routeBase}.show", $pembelian)
                ->with('error', 'GRN belum dapat dibuat karena jurnal pembelian belum tersedia.');
        }

        $penerimaanSudahAda = PenerimaanBarang::query()
            ->where('id_pembelian', $pembelian->id_pembelian)
            ->exists();
        if ($penerimaanSudahAda) {
            return redirect()->route("{$this->routeBase}.show", $pembelian)
                ->with('info', 'Penerimaan gudang untuk pembelian ini sudah tercatat.');
        }

        return redirect()->route('gudang.penerimaan.create', [
            'id_pembelian' => $pembelian->id_pembelian,
        ]);
    }

    /**
     * Store GRN
     */
    public function storeGrn(Request $request, Pembelian $pembelian): RedirectResponse
    {
        return redirect()->route("{$this->routeBase}.show", $pembelian)
            ->with('info', 'Penerimaan Gudang belum dihubungkan pada tahap ini.');
    }

    /**
     * Tampilkan retur pembelian
     */
    public function showRetur(Pembelian $pembelian): RedirectResponse
    {
        return redirect()->route('pembelian.retur.index');
    }
}




