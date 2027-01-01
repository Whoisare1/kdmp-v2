<?php

namespace App\Http\Controllers\Pendataan;

use App\Http\Controllers\Concerns\ResolvesEntitasAktif;
use App\Http\Controllers\Controller;
use App\Models\Master\ItemKomoditas;
use App\Models\Master\KategoriKomoditas;
use App\Models\Master\MasterKomoditas;
use App\Models\Pendataan\SurveiPertanyaanCustom;
use App\Models\Pendataan\SurveiPertanyaanKomoditas;
use App\Models\Pendataan\SurveiRespon;
use App\Models\Pendataan\SurveiSesi;
use App\Services\Pendataan\SurveiService;
use App\Support\KomoditasHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class SurveiController extends Controller
{
    use ResolvesEntitasAktif;

    private function authorizeSesi(SurveiSesi $survei): void
    {
        $desaAktif = $this->desaAktif();

        if ($desaAktif && (int) $survei->id_wilayah !== (int) $desaAktif->id) {
            abort(403, 'Anda tidak memiliki hak akses untuk sesi survei desa ini.');
        }
    }

    public function index(Request $request): View
    {
        $desaAktif = $this->desaAktif();
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        $jenis = $request->query('jenis');

        $baseQuery = SurveiSesi::query();
        if ($desaAktif) {
            $baseQuery->where('id_wilayah', $desaAktif->id);
        }

        $totalSesi = (clone $baseQuery)->count();
        $sesiAktifCount = (clone $baseQuery)->where('status', SurveiSesi::STATUS_AKTIF)->count();

        $responBase = SurveiRespon::query();
        if ($desaAktif) {
            $responBase->where('id_wilayah', $desaAktif->id);
        }

        $totalRespon = (clone $responBase)->count();
        $totalResponKomoditas = (clone $responBase)->where('jenis', SurveiSesi::JENIS_KOMODITAS)->count();
        $totalResponPenduduk = (clone $responBase)->where('jenis', SurveiSesi::JENIS_PENDUDUK)->count();

        $query = SurveiSesi::with(['wilayah.parent.parent', 'creator'])
            ->withCount([
                'respon',
                'responKomoditas',
                'responPenduduk',
                'pertanyaanKomoditas',
                'pertanyaanCustom',
            ]);

        if ($desaAktif) {
            $query->where('id_wilayah', $desaAktif->id);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('catatan', 'like', "%{$search}%");
            });
        }

        if ($status && in_array($status, [SurveiSesi::STATUS_AKTIF, SurveiSesi::STATUS_DITUTUP], true)) {
            $query->where('status', $status);
        }

        if ($jenis && in_array($jenis, [
            SurveiSesi::JENIS_KOMODITAS,
            SurveiSesi::JENIS_PENDUDUK,
        ], true)) {
            $query->where('jenis_survei', $jenis);
        }

        $items = $query->latest('id')->paginate(12)->withQueryString();

        return view('pendataan.survei.index', [
            'title' => 'Survei Lapangan: ' . ($desaAktif?->nama ?? 'Desa'),
            'desaAktif' => $desaAktif,
            'items' => $items,
            'search' => $search,
            'statusFilter' => $status,
            'jenisFilter' => $jenis,
            'stats' => [
                'total_sesi' => $totalSesi,
                'sesi_aktif' => $sesiAktifCount,
                'total_respon' => $totalRespon,
                'respon_komoditas' => $totalResponKomoditas,
                'respon_penduduk' => $totalResponPenduduk,
            ],
        ]);
    }

    public function create(): View
    {
        $desaAktif = $this->desaAktif();
        $bulanSekarang = (int) date('n');
        $tahunSekarang = (int) date('Y');
        $defaultJadwal = $bulanSekarang <= 6 ? SurveiSesi::JADWAL_AWAL_TAHUN : SurveiSesi::JADWAL_AKHIR_TAHUN;
        $labelJadwal = $defaultJadwal === SurveiSesi::JADWAL_AWAL_TAHUN ? 'Awal Tahun' : 'Akhir Tahun';

        return view('pendataan.survei.create', [
            'title' => 'Buat Sesi Survei: ' . ($desaAktif?->nama ?? 'Desa'),
            'desaAktif' => $desaAktif,
            'bulanList' => SurveiSesi::BULAN_LIST,
            'defaultJudul' => trim("Survei {$labelJadwal} " . ($desaAktif?->nama ?? 'Desa') . " {$tahunSekarang}"),
            'defaultJadwal' => $defaultJadwal,
            'tipeCustomLabels' => SurveiPertanyaanCustom::TIPE_LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $desaAktif = $this->desaAktif();

        if (! $desaAktif) {
            return back()->with('error', 'Desa aktif tidak ditemukan.');
        }

        $validated = $this->validateSession($request);
        $customQuestions = $this->validateSessionCustomQuestions($request);

        $sesi = DB::transaction(function () use ($desaAktif, $validated, $customQuestions) {
            $sesi = SurveiSesi::create([
                'id_wilayah' => $desaAktif->id,
                'created_by' => auth()->id(),
                'judul' => trim($validated['judul']),
                'tahun' => (int) $validated['tahun'],
                'bulan' => ! empty($validated['bulan']) ? (int) $validated['bulan'] : null,
                'periode_jadwal' => $validated['periode_jadwal'],
                'jenis_survei' => $validated['jenis_survei'],
                'status' => $validated['status'],
                'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
                'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
                'token' => SurveiSesi::generateUniqueToken('token'),
                'token_komoditas' => SurveiSesi::generateUniqueToken('token_komoditas'),
                'token_penduduk' => SurveiSesi::generateUniqueToken('token_penduduk'),
                'catatan' => $validated['catatan'] ?? null,
            ]);

            foreach ($customQuestions as $idx => $q) {
                $sesi->pertanyaanCustom()->create([
                    'teks_pertanyaan' => $q['teks_pertanyaan'],
                    'deskripsi' => $q['deskripsi'],
                    'tipe_jawaban' => $q['tipe_jawaban'],
                    'opsi_pilihan' => $q['opsi_pilihan'],
                    'wajib' => $q['wajib'],
                    'urutan' => $idx + 1,
                ]);
            }

            return $sesi;
        });

        return redirect()
            ->route('pendataan.survei.show', $sesi)
            ->with('success', 'Sesi survei dan tautan publik berhasil dibuat! Anda dapat membagikan tautan atau menambahkan pertanyaan komoditas maupun pertanyaan custom.');
    }

    public function show(Request $request, SurveiSesi $survei, SurveiService $service): View
    {
        return $this->renderManagePage($request, $survei, $service, $request->boolean('edit'));
    }

    public function edit(Request $request, SurveiSesi $survei, SurveiService $service): View
    {
        return $this->renderManagePage($request, $survei, $service, true);
    }

    /**
     * Render halaman tunggal untuk kelola tautan, pertanyaan, respon, sekaligus edit pengaturan sesi survei.
     */
    private function renderManagePage(
        Request $request,
        SurveiSesi $survei,
        SurveiService $service,
        bool $openEditPanel = false
    ): View {
        $this->authorizeSesi($survei);
        $survei->load([
            'wilayah.parent.parent',
            'creator',
            'pertanyaanKomoditas.item.masterKomoditas.kategori',
            'pertanyaanCustom',
        ]);

        $jenisRespon = $request->query('jenis');
        $search = trim((string) $request->query('q', ''));

        $responQuery = $survei->respon()
            ->with(['petani', 'pendudukDesa', 'verifikator'])
            ->latest('id');

        if ($jenisRespon && in_array($jenisRespon, [
            SurveiSesi::JENIS_KOMODITAS,
            SurveiSesi::JENIS_PENDUDUK,
        ], true)) {
            $responQuery->where('jenis', $jenisRespon);
        }

        if ($search !== '') {
            $responQuery->where(function ($q) use ($search) {
                $q->where('nama_pengisi', 'like', "%{$search}%")
                    ->orWhere('kontak_pengisi', 'like', "%{$search}%")
                    ->orWhere('ringkasan', 'like', "%{$search}%");
            });
        }

        $responList = $responQuery->paginate(15)->withQueryString();

        // Hitung rekap per pertanyaan komoditas, pertanyaan custom, & agregasi volume per desa dalam satuan Ton
        $allResponSesi = $survei->respon()->latest('id')->get(['id', 'jenis', 'nama_pengisi', 'data_snapshot']);
        $allKomoditasRespon = $allResponSesi->where('jenis', SurveiSesi::JENIS_KOMODITAS)->values();
        $rekapCustomPertanyaan = $service->hitungRekapCustomPertanyaan($survei, $allResponSesi);
        $rekapPertanyaan = $survei->pertanyaanKomoditas->map(function (SurveiPertanyaanKomoditas $pertanyaan) use ($allKomoditasRespon) {
            $jumlahYa = 0;
            $jumlahTidak = 0;
            $totalVolume = 0.0;

            foreach ($allKomoditasRespon as $res) {
                $pertanyaanList = $res->data_snapshot['pertanyaan'] ?? [];
                foreach ($pertanyaanList as $row) {
                    if ((int) ($row['pertanyaan_id'] ?? 0) === (int) $pertanyaan->id) {
                        if (! empty($row['memproduksi'])) {
                            $jumlahYa++;
                            $totalVolume += (float) ($row['estimasi_volume_panen'] ?? 0);
                        } else {
                            $jumlahTidak++;
                        }
                    }
                }

                // Hitung juga kiriman dari mode list produsen tingkat desa (data_snapshot['komoditas'])
                $komoditasList = $res->data_snapshot['komoditas'] ?? [];
                foreach ($komoditasList as $row) {
                    if ((int) ($row['item_komoditas_id'] ?? 0) === (int) $pertanyaan->item_komoditas_id) {
                        $jumlahYa++;
                        $totalVolume += (float) ($row['estimasi_volume_panen'] ?? 0);
                    }
                }
            }

            $satuan = $pertanyaan->item?->satuan_standar ?: 'kg';

            return [
                'pertanyaan' => $pertanyaan,
                'jumlah_ya' => $jumlahYa,
                'jumlah_tidak' => $jumlahTidak,
                'total_format' => KomoditasHelper::formatTotalDesa($totalVolume, $satuan),
            ];
        });

        // Agregasi total seluruh komoditas masuk pada sesi ini per desa (dalam Ton untuk massa)
        $rekapKomoditasSesi = [];
        foreach ($allKomoditasRespon as $res) {
            $rows = array_merge(
                array_values(array_filter($res->data_snapshot['pertanyaan'] ?? [], fn ($r) => ! empty($r['memproduksi']))),
                $res->data_snapshot['komoditas'] ?? []
            );
            foreach ($rows as $row) {
                $itemId = $row['item_komoditas_id'] ?? null;
                $namaItem = $row['nama_item'] ?? '-';
                $satuan = $row['satuan'] ?? 'kg';
                $key = ($itemId ?: $namaItem) . '|' . $satuan;
                if (! isset($rekapKomoditasSesi[$key])) {
                    $rekapKomoditasSesi[$key] = [
                        'nama_item' => $namaItem,
                        'satuan' => $satuan,
                        'volume' => 0.0,
                        'respon_count' => 0,
                    ];
                }
                $rekapKomoditasSesi[$key]['volume'] += (float) ($row['estimasi_volume_panen'] ?? 0);
                $rekapKomoditasSesi[$key]['respon_count']++;
            }
        }

        $ringkasanTon = collect($rekapKomoditasSesi)->map(function (array $r) {
            $r['total_format'] = KomoditasHelper::formatTotalDesa($r['volume'], $r['satuan']);

            return $r;
        })->sortByDesc('volume')->values();

        $itemList = ItemKomoditas::with('masterKomoditas.kategori')
            ->where('is_active', true)
            ->whereHas('masterKomoditas', fn ($q) => $q->excludeLainnya())
            ->orderBy('nama')
            ->get();
        $masterList = MasterKomoditas::with('kategori')
            ->where('is_active', true)
            ->excludeLainnya()
            ->orderBy('nama')
            ->get();
        $kategoriList = KategoriKomoditas::where('is_active', true)->orderBy('nama')->get();

        return view('pendataan.survei.show', [
            'title' => $survei->judul,
            'sesi' => $survei,
            'desaAktif' => $survei->wilayah,
            'bulanList' => SurveiSesi::BULAN_LIST,
            'openEditPanel' => $openEditPanel,
            'responList' => $responList,
            'rekapPertanyaan' => $rekapPertanyaan,
            'rekapCustomPertanyaan' => $rekapCustomPertanyaan,
            'tipeCustomLabels' => SurveiPertanyaanCustom::TIPE_LABELS,
            'ringkasanTon' => $ringkasanTon,
            'itemList' => $itemList,
            'masterList' => $masterList,
            'kategoriList' => $kategoriList,
            'jenisRespon' => $jenisRespon,
            'search' => $search,
            'totalRespon' => $survei->respon()->count(),
            'totalKomoditas' => $survei->responKomoditas()->count(),
            'totalPenduduk' => $survei->responPenduduk()->count(),
        ]);
    }

    public function update(Request $request, SurveiSesi $survei): RedirectResponse
    {
        $this->authorizeSesi($survei);

        $validated = $this->validateSession($request, $survei);

        $survei->update([
            'judul' => trim($validated['judul']),
            'tahun' => (int) $validated['tahun'],
            'bulan' => ! empty($validated['bulan']) ? (int) $validated['bulan'] : null,
            'periode_jadwal' => $validated['periode_jadwal'],
            'status' => $validated['status'],
            'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
            'catatan' => $validated['catatan'] ?? null,
        ]);

        return redirect()
            ->route('pendataan.survei.show', $survei)
            ->with('success', 'Pengaturan sesi survei berhasil diperbarui.');
    }

    public function toggleStatus(SurveiSesi $survei): RedirectResponse
    {
        $this->authorizeSesi($survei);

        $newStatus = $survei->status === SurveiSesi::STATUS_AKTIF
            ? SurveiSesi::STATUS_DITUTUP
            : SurveiSesi::STATUS_AKTIF;

        $survei->update(['status' => $newStatus]);

        return back()->with(
            'success',
            $newStatus === SurveiSesi::STATUS_AKTIF
                ? 'Tautan survei berhasil dibuka kembali.'
                : 'Tautan survei berhasil ditutup.'
        );
    }

    public function regenerateToken(SurveiSesi $survei): RedirectResponse
    {
        $this->authorizeSesi($survei);

        $survei->update([
            'token' => SurveiSesi::generateUniqueToken('token'),
            'token_komoditas' => SurveiSesi::generateUniqueToken('token_komoditas'),
            'token_penduduk' => SurveiSesi::generateUniqueToken('token_penduduk'),
        ]);

        return back()->with('success', 'Token link publik berhasil diperbarui. Tautan lama tidak lagi berlaku.');
    }

    public function storePertanyaan(
        Request $request,
        SurveiSesi $survei,
        SurveiService $service
    ): RedirectResponse {
        $this->authorizeSesi($survei);

        $validator = Validator::make($request->all(), [
            'is_new_item' => ['nullable', 'boolean'],
            'item_komoditas_id' => ['nullable', 'exists:item_komoditas,id'],
            'new_item_kategori_id' => ['nullable', 'exists:kategori_komoditas,id'],
            'new_item_master_id' => ['nullable', 'exists:master_komoditas,id'],
            'new_master_nama' => ['nullable', 'string', 'max:150'],
            'new_item_nama' => ['nullable', 'string', 'max:150'],
            'new_item_satuan' => ['nullable', 'string', 'max:30'],
            'teks_pertanyaan' => ['required', 'string', 'max:255'],
        ], [
            'teks_pertanyaan.required' => 'Teks pertanyaan untuk responden wajib diisi.',
        ]);

        $validator->after(function ($v) use ($request) {
            $isNew = $request->boolean('is_new_item')
                || (! $request->filled('item_komoditas_id') && $request->filled('new_item_nama'));

            if ($isNew) {
                if (! $request->filled('new_item_nama')) {
                    $v->errors()->add('new_item_nama', 'Nama komoditas baru untuk Master Data wajib diisi.');
                }
                if ($request->filled('new_master_nama')) {
                    if (! $request->filled('new_item_kategori_id')) {
                        $v->errors()->add('new_item_kategori_id', 'Pilih kategori untuk kelompok komoditas baru.');
                    }
                } elseif (! $request->filled('new_item_master_id')) {
                    $v->errors()->add('new_item_master_id', 'Pilih kelompok komoditas atau ketik master baru.');
                }
            } elseif (! $request->filled('item_komoditas_id')) {
                $v->errors()->add('item_komoditas_id', 'Pilih komoditas dari Master Data atau daftarkan komoditas baru.');
            }
        });

        $validated = $validator->validate();
        $item = $service->resolveOrRegisterItemKomoditas($validated);
        $nextUrutan = ((int) $survei->pertanyaanKomoditas()->max('urutan')) + 1;

        SurveiPertanyaanKomoditas::updateOrCreate(
            [
                'survei_sesi_id' => $survei->id,
                'item_komoditas_id' => $item->id,
            ],
            [
                'teks_pertanyaan' => trim($validated['teks_pertanyaan']),
                'urutan' => $nextUrutan,
            ]
        );

        return redirect()
            ->route('pendataan.survei.show', $survei)
            ->with('success', "Pertanyaan komoditas {$item->nama} berhasil ditambahkan ke instrumen survei & Master Data!");
    }

    public function destroyPertanyaan(SurveiPertanyaanKomoditas $pertanyaan): RedirectResponse
    {
        $pertanyaan->load('sesi');
        $this->authorizeSesi($pertanyaan->sesi);
        $pertanyaan->delete();

        return back()->with('success', 'Pertanyaan komoditas berhasil dihapus dari sesi survei.');
    }

    public function storeCustomPertanyaan(Request $request, SurveiSesi $survei): RedirectResponse
    {
        $this->authorizeSesi($survei);

        [$validator, $parsed] = $this->buildCustomQuestionValidator($request, [
            'teks' => 'custom_teks',
            'deskripsi' => 'custom_deskripsi',
            'tipe' => 'custom_tipe',
            'wajib' => 'custom_wajib',
            'opsi' => 'custom_opsi',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $nextUrutan = ((int) $survei->pertanyaanCustom()->max('urutan')) + 1;
        $data = $parsed();

        $survei->pertanyaanCustom()->create([
            'teks_pertanyaan' => $data['teks_pertanyaan'],
            'deskripsi' => $data['deskripsi'],
            'tipe_jawaban' => $data['tipe_jawaban'],
            'opsi_pilihan' => $data['opsi_pilihan'],
            'wajib' => $data['wajib'],
            'urutan' => $nextUrutan,
        ]);

        return redirect()
            ->route('pendataan.survei.show', $survei)
            ->with('success', 'Pertanyaan custom berhasil ditambahkan ke kuesioner.');
    }

    public function updateCustomPertanyaan(
        Request $request,
        SurveiPertanyaanCustom $pertanyaanCustom
    ): RedirectResponse {
        $pertanyaanCustom->load('sesi');
        $this->authorizeSesi($pertanyaanCustom->sesi);

        [$validator, $parsed] = $this->buildCustomQuestionValidator($request, [
            'teks' => 'edit_custom_teks',
            'deskripsi' => 'edit_custom_deskripsi',
            'tipe' => 'edit_custom_tipe',
            'wajib' => 'edit_custom_wajib',
            'opsi' => 'edit_custom_opsi',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('edit_custom_id', $pertanyaanCustom->id);
        }

        $pertanyaanCustom->update($parsed());

        return redirect()
            ->route('pendataan.survei.show', $pertanyaanCustom->sesi)
            ->with('success', 'Pertanyaan custom berhasil diperbarui.');
    }

    public function moveCustomPertanyaan(
        Request $request,
        SurveiPertanyaanCustom $pertanyaanCustom
    ): RedirectResponse {
        $pertanyaanCustom->load('sesi');
        $this->authorizeSesi($pertanyaanCustom->sesi);

        $direction = $request->input('direction');
        $items = $pertanyaanCustom->sesi->pertanyaanCustom()->get()->values();
        $index = $items->search(fn (SurveiPertanyaanCustom $item) => $item->id === $pertanyaanCustom->id);

        if ($index !== false) {
            $swapIndex = $direction === 'up' ? $index - 1 : ($direction === 'down' ? $index + 1 : -1);
            if ($swapIndex >= 0 && $swapIndex < $items->count()) {
                $target = $items[$swapIndex];
                $items[$index] = $target;
                $items[$swapIndex] = $pertanyaanCustom;

                DB::transaction(function () use ($items) {
                    foreach ($items as $i => $item) {
                        $item->update(['urutan' => $i + 1]);
                    }
                });
            }
        }

        return back()->with('success', 'Urutan pertanyaan custom berhasil diperbarui.');
    }

    public function destroyCustomPertanyaan(SurveiPertanyaanCustom $pertanyaanCustom): RedirectResponse
    {
        $pertanyaanCustom->load('sesi');
        $sesi = $pertanyaanCustom->sesi;
        $this->authorizeSesi($sesi);
        $pertanyaanCustom->delete();

        $sesi->pertanyaanCustom()->get()->values()->each(function (SurveiPertanyaanCustom $item, int $i) {
            $item->update(['urutan' => $i + 1]);
        });

        return back()->with('success', 'Pertanyaan custom berhasil dihapus.');
    }

    public function destroy(SurveiSesi $survei): RedirectResponse
    {
        $this->authorizeSesi($survei);
        $survei->delete();

        return redirect()
            ->route('pendataan.survei.index')
            ->with('success', 'Sesi survei berhasil dihapus. Data Petani dan Penduduk yang sudah masuk tetap tersimpan.');
    }

    public function destroyAll(): RedirectResponse
    {
        $desaAktif = $this->desaAktif();

        $query = SurveiSesi::query();
        if ($desaAktif) {
            $query->where('id_wilayah', $desaAktif->id);
        }

        $deleted = $query->count();
        $query->delete();

        return redirect()
            ->route('pendataan.survei.index')
            ->with(
                'success',
                $deleted > 0
                    ? "Berhasil menghapus seluruh {$deleted} sesi survei. Data komoditas dan petani yang sudah masuk tetap tersimpan."
                    : 'Tidak ada sesi survei yang perlu dihapus.'
            );
    }

    public function destroyRespon(SurveiRespon $respon): RedirectResponse
    {
        $desaAktif = $this->desaAktif();

        if ($desaAktif && (int) $respon->id_wilayah !== (int) $desaAktif->id) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus catatan respon desa ini.');
        }

        $respon->delete();

        return back()->with('success', 'Catatan respon survei berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSession(Request $request, ?SurveiSesi $existingSesi = null): array
    {
        return $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'bulan' => ['nullable', 'integer', 'min:1', 'max:12'],
            'periode_jadwal' => ['required', 'in:awal_tahun,akhir_tahun,khusus'],
            'jenis_survei' => [$existingSesi ? 'nullable' : 'required', 'in:komoditas,penduduk'],
            'status' => ['required', 'in:aktif,ditutup'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * Validasi & parsing pertanyaan custom opsional saat membuat sesi baru.
     *
     * @return array<int, array<string, mixed>>
     */
    private function validateSessionCustomQuestions(Request $request): array
    {
        $rows = $request->input('custom_pertanyaan', []);
        if (! is_array($rows) || $rows === []) {
            return [];
        }

        $allowedTipe = array_keys(SurveiPertanyaanCustom::TIPE_LABELS);
        $validator = Validator::make($request->all(), [
            'custom_pertanyaan' => ['nullable', 'array'],
            'custom_pertanyaan.*.teks_pertanyaan' => ['nullable', 'string', 'max:255'],
            'custom_pertanyaan.*.deskripsi' => ['nullable', 'string', 'max:255'],
            'custom_pertanyaan.*.tipe_jawaban' => ['nullable', 'in:' . implode(',', $allowedTipe)],
            'custom_pertanyaan.*.wajib' => ['nullable', 'boolean'],
            'custom_pertanyaan.*.opsi_pilihan' => ['nullable'],
        ]);

        $parsed = [];
        $validator->after(function ($v) use ($rows, &$parsed) {
            foreach ($rows as $idx => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $teks = trim((string) ($row['teks_pertanyaan'] ?? ''));
                $opsi = $this->parseOpsiPilihan($row['opsi_pilihan'] ?? null);

                if ($teks === '' && $opsi === []) {
                    continue;
                }

                $no = $idx + 1;
                if ($teks === '') {
                    $v->errors()->add("custom_pertanyaan.{$idx}.teks_pertanyaan", "Teks pertanyaan custom #{$no} wajib diisi.");
                    continue;
                }

                $tipe = $row['tipe_jawaban'] ?? SurveiPertanyaanCustom::TIPE_TEKS_SINGKAT;
                $needsOpsi = in_array($tipe, [
                    SurveiPertanyaanCustom::TIPE_PILIHAN_GANDA,
                    SurveiPertanyaanCustom::TIPE_KOTAK_CENTANG,
                ], true);

                if ($needsOpsi && count($opsi) < 2) {
                    $v->errors()->add("custom_pertanyaan.{$idx}.opsi_pilihan", "Pertanyaan custom #{$no} butuh minimal 2 pilihan jawaban.");
                    continue;
                }

                $parsed[] = [
                    'teks_pertanyaan' => $teks,
                    'deskripsi' => trim((string) ($row['deskripsi'] ?? '')) ?: null,
                    'tipe_jawaban' => $tipe,
                    'opsi_pilihan' => $needsOpsi ? $opsi : null,
                    'wajib' => filter_var($row['wajib'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            }
        });

        $validator->validate();

        return $parsed;
    }

    /**
     * @param  array{teks: string, deskripsi: string, tipe: string, wajib: string, opsi: string}  $fields
     * @return array{0: \Illuminate\Validation\Validator, 1: \Closure(): array<string, mixed>}
     */
    private function buildCustomQuestionValidator(Request $request, array $fields): array
    {
        $allowedTipe = array_keys(SurveiPertanyaanCustom::TIPE_LABELS);
        $validator = Validator::make($request->all(), [
            $fields['teks'] => ['required', 'string', 'max:255'],
            $fields['deskripsi'] => ['nullable', 'string', 'max:255'],
            $fields['tipe'] => ['required', 'in:' . implode(',', $allowedTipe)],
            $fields['wajib'] => ['nullable', 'boolean'],
            $fields['opsi'] => ['nullable'],
        ], [
            $fields['teks'] . '.required' => 'Teks pertanyaan custom wajib diisi.',
        ]);

        $opsi = $this->parseOpsiPilihan($request->input($fields['opsi']));
        $tipe = (string) $request->input($fields['tipe'], SurveiPertanyaanCustom::TIPE_TEKS_SINGKAT);
        $needsOpsi = in_array($tipe, [
            SurveiPertanyaanCustom::TIPE_PILIHAN_GANDA,
            SurveiPertanyaanCustom::TIPE_KOTAK_CENTANG,
        ], true);

        $validator->after(function ($v) use ($needsOpsi, $opsi, $fields) {
            if ($needsOpsi && count($opsi) < 2) {
                $v->errors()->add($fields['opsi'], 'Pilihan Ganda / Kotak Centang wajib memiliki minimal 2 opsi jawaban.');
            }
        });

        $parsed = fn (): array => [
            'teks_pertanyaan' => trim((string) $request->input($fields['teks'])),
            'deskripsi' => trim((string) ($request->input($fields['deskripsi']) ?? '')) ?: null,
            'tipe_jawaban' => $tipe,
            'opsi_pilihan' => $needsOpsi ? $opsi : null,
            'wajib' => $request->boolean($fields['wajib']),
        ];

        return [$validator, $parsed];
    }

    /**
     * @return array<int, string>
     */
    private function parseOpsiPilihan(mixed $raw): array
    {
        $list = is_array($raw)
            ? $raw
            : (is_string($raw) ? preg_split('/\r\n|\r|\n/', $raw) : []);

        $cleaned = array_map(fn ($v) => trim((string) $v), $list ?: []);
        $cleaned = array_filter($cleaned, fn ($v) => $v !== '');

        return array_values(array_unique($cleaned));
    }
}
