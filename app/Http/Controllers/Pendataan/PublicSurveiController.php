<?php

namespace App\Http\Controllers\Pendataan;

use App\Http\Controllers\Controller;
use App\Models\Master\ItemKomoditas;
use App\Models\Master\KategoriKomoditas;
use App\Models\Master\MasterKomoditas;
use App\Models\Pendataan\SurveiRespon;
use App\Models\Pendataan\SurveiSesi;
use App\Services\Pendataan\SurveiService;
use App\Support\AlamatHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class PublicSurveiController extends Controller
{
    public function portal(string $token): View|RedirectResponse
    {
        $sesi = SurveiSesi::with('wilayah.parent.parent')
            ->where('token', $token)
            ->firstOrFail();

        if (! $sesi->isTerbuka()) {
            return view('survei_publik.tutup', [
                'title' => 'Survei Ditutup',
                'sesi' => $sesi,
            ]);
        }

        if ($sesi->jenis_survei === SurveiSesi::JENIS_PENDUDUK) {
            return redirect()->route('survei-publik.penduduk.create', $sesi->token_penduduk);
        }

        return redirect()->route('survei-publik.komoditas.create', $sesi->token_komoditas);
    }

    public function formKomoditas(string $token): View
    {
        $sesi = SurveiSesi::with([
            'wilayah.parent.parent',
            'pertanyaanKomoditas.item.masterKomoditas.kategori',
            'pertanyaanKomoditas.item.referensiKomoditas',
            'pertanyaanCustom',
        ])
            ->where('token_komoditas', $token)
            ->firstOrFail();

        if (! $sesi->isTerbuka() || ! $sesi->mengizinkanKomoditas()) {
            return view('survei_publik.tutup', [
                'title' => 'Survei Ditutup',
                'sesi' => $sesi,
            ]);
        }

        $itemList = ItemKomoditas::with(['masterKomoditas.kategori', 'referensiKomoditas'])
            ->where('is_active', true)
            ->orderBy('nama')
            ->get();
        $masterList = MasterKomoditas::with('kategori')
            ->where('is_active', true)
            ->excludeLainnya()
            ->orderBy('nama')
            ->get();
        $kategoriList = KategoriKomoditas::where('is_active', true)
            ->orderBy('nama')
            ->get();

        $petaniList = \App\Models\Pendataan\Petani::where('id_wilayah', $sesi->id_wilayah)
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap', 'nomor_hp', 'alamat', 'rt', 'rw']);

        return view('survei_publik.komoditas', [
            'title' => 'Survei Komoditas Desa — ' . ($sesi->wilayah?->nama ?? 'Desa'),
            'sesi' => $sesi,
            'desa' => $sesi->wilayah,
            'pertanyaans' => $sesi->pertanyaanKomoditas,
            'pertanyaanCustom' => $sesi->pertanyaanCustom,
            'itemList' => $itemList,
            'masterList' => $masterList,
            'kategoriList' => $kategoriList,
            'petaniList' => $petaniList,
            'kategoriConfigs' => \App\Support\KomoditasHelper::kategoriFormConfigs(),
        ]);
    }

    public function storeKomoditas(
        Request $request,
        string $token,
        SurveiService $service
    ): RedirectResponse {
        $sesi = SurveiSesi::with(['wilayah.parent.parent', 'pertanyaanKomoditas.item', 'pertanyaanCustom'])
            ->where('token_komoditas', $token)
            ->firstOrFail();

        if (! $sesi->isTerbuka() || ! $sesi->mengizinkanKomoditas()) {
            return redirect()->route('survei-publik.komoditas.create', $sesi->token_komoditas)
                ->with('error', 'Maaf, sesi survei ini sudah ditutup atau di luar jadwal pengisian.');
        }

        // Mode survei komoditas tingkat desa (bukan perorangan): langsung pilih/tambah komoditas + daftar produsen & hasil panennya
        if (is_array($request->input('entri'))) {
            $validator = Validator::make($request->all(), [
                'entri' => ['required', 'array', 'min:1'],
                'entri.*.item_komoditas_id' => ['nullable', 'exists:item_komoditas,id'],
                'entri.*.new_item_kategori_id' => ['nullable', 'exists:kategori_komoditas,id'],
                'entri.*.new_item_nama' => ['nullable', 'string', 'max:150', 'not_regex:/\//'],
                'entri.*.satuan' => ['nullable', 'in:kg,pcs'],
                'entri.*.periode_panen' => ['nullable', 'string', 'max:150'],
                'entri.*.interval_tahun' => ['nullable', 'integer', 'min:1', 'max:50'],
                'entri.*.produsen' => ['required', 'array', 'min:1'],
                'entri.*.produsen.*.nama_lengkap' => ['nullable', 'string', 'max:150'],
                'entri.*.produsen.*.nomor_hp' => ['nullable', 'string', 'max:30'],
                'entri.*.produsen.*.alamat' => ['nullable', 'string', 'max:500'],
                'entri.*.produsen.*.rt' => ['nullable', 'string', 'max:10'],
                'entri.*.produsen.*.rw' => ['nullable', 'string', 'max:10'],
                'entri.*.produsen.*.estimasi_volume_panen' => ['nullable', 'numeric', 'min:0'],
                'entri.*.produsen.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
                'entri.*.produsen.*.total_nilai' => ['nullable', 'numeric', 'min:0'],
                'custom' => ['nullable', 'array'],
            ], [
                'entri.*.new_item_nama.not_regex' => 'Nama komoditas baru hanya untuk 1 jenis komoditas (tanpa tanda "/").',
            ]);

            $validator->after(function ($v) use ($request, $sesi, $service) {
                $entries = $request->input('entri', []);
                $filledTotal = 0;

                foreach ($entries as $idx => $block) {
                    if (! is_array($block)) {
                        continue;
                    }
                    $prodRows = is_array($block['produsen'] ?? null) ? $block['produsen'] : [];
                    $hasAnyProducer = false;
                    foreach ($prodRows as $pIdx => $pRow) {
                        $nama = trim((string) ($pRow['nama_lengkap'] ?? ''));
                        $vol = $pRow['estimasi_volume_panen'] ?? '';
                        if ($nama === '' && $vol === '') {
                            continue;
                        }
                        $hasAnyProducer = true;
                        $filledTotal++;
                        if ($nama === '') {
                            $v->errors()->add("entri.{$idx}.produsen.{$pIdx}.nama_lengkap", 'Nama petani/peternak wajib diisi.');
                        }
                        if ($vol === '') {
                            $v->errors()->add("entri.{$idx}.produsen.{$pIdx}.estimasi_volume_panen", 'Jumlah hasil panen/produksi wajib diisi.');
                        }
                    }

                    if ($hasAnyProducer && empty($block['item_komoditas_id'])) {
                        if (trim((string) ($block['new_item_nama'] ?? '')) === '') {
                            $v->errors()->add("entri.{$idx}.new_item_nama", 'Pilih komoditas atau ketik nama komoditas baru.');
                        }
                        if (empty($block['new_item_kategori_id'])) {
                            $v->errors()->add("entri.{$idx}.new_item_kategori_id", 'Pilih kategori untuk komoditas baru.');
                        }
                    }
                }

                if ($filledTotal === 0) {
                    $v->errors()->add('entri.0.produsen.0.nama_lengkap', 'Isi minimal satu data produsen dan hasil panennya.');
                }

                $service->validateCustomAnswers($sesi, $request->input('custom', []), $v);
            });

            $validated = $validator->validate();

            $respon = $service->simpanResponKomoditasDesa(
                $sesi,
                $validated['entri'] ?? [],
                $request->ip(),
                $validated['custom'] ?? []
            );

            return redirect()
                ->route('survei-publik.selesai', $sesi->token)
                ->with([
                    'respon_id' => $respon->id,
                    'jenis_terakhir' => SurveiSesi::JENIS_KOMODITAS,
                ]);
        }

        $hasPertanyaan = $sesi->pertanyaanKomoditas->isNotEmpty();

        $inputPayload = $this->normalizeWilayahInputs($request->all(), 'alamat');

        $validator = Validator::make($inputPayload, array_merge(
            [
                'nama_lengkap' => ['required', 'string', 'max:150'],
                'nomor_hp' => ['nullable', 'regex:/^[0-9]+$/', 'max:30'],
                'alamat' => ['nullable', 'string', 'max:500'],
                'rt' => ['nullable', 'regex:/^[0-9]{1,3}$/'],
                'rw' => ['nullable', 'regex:/^[0-9]{1,3}$/'],

                'pertanyaan' => ['nullable', 'array'],
                'pertanyaan.*.memproduksi' => ['nullable', 'in:0,1,true,false'],
                'pertanyaan.*.estimasi_volume_panen' => ['nullable', 'numeric', 'min:0'],
                'pertanyaan.*.satuan' => ['nullable', 'in:kg,pcs'],
                'pertanyaan.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
                'pertanyaan.*.total_nilai' => ['nullable', 'numeric', 'min:0'],

                'komoditas' => ['nullable', 'array'],
                'komoditas.*.is_new_item' => ['nullable', 'boolean'],
                'komoditas.*.item_komoditas_id' => ['nullable', 'exists:item_komoditas,id'],
                'komoditas.*.new_item_kategori_id' => ['nullable', 'exists:kategori_komoditas,id'],
                'komoditas.*.new_item_master_id' => [
                    'nullable',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $val = trim((string) $value);
                        if ($val === '' || $val === MasterKomoditas::LAINNYA_OPTION) {
                            return;
                        }
                        if (! MasterKomoditas::where('id', $val)->exists()) {
                            $fail('Kelompok komoditas yang dipilih tidak valid.');
                        }
                    },
                ],
                'komoditas.*.new_master_nama' => ['nullable', 'string', 'max:150'],
                'komoditas.*.new_item_nama' => ['nullable', 'string', 'max:150', 'not_regex:/\//'],
                'komoditas.*.new_item_satuan' => ['nullable', 'in:kg,pcs'],
                'komoditas.*.estimasi_volume_panen' => ['nullable', 'numeric', 'min:0'],
                'komoditas.*.satuan' => ['nullable', 'in:kg,pcs'],
                'komoditas.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
                'komoditas.*.total_nilai' => ['nullable', 'numeric', 'min:0'],
                'custom' => ['nullable', 'array'],
            ],
            $this->periodePanenRules('pertanyaan.*.'),
            $this->periodePanenRules('komoditas.*.')
        ), [
            'nama_lengkap.required' => 'Nama lengkap petani / responden wajib diisi.',
            'nomor_hp.regex' => 'Nomor HP / WhatsApp hanya boleh berisi angka.',
            'rt.regex' => 'Nomor RT harus berupa angka.',
            'rw.regex' => 'Nomor RW harus berupa angka.',
            'komoditas.*.new_item_nama.not_regex' => 'Nama komoditas baru hanya boleh 1 item saja (dilarang menggunakan tanda "/").',
        ]);

        $validator->after(function ($v) use ($request, $sesi, $hasPertanyaan, $service) {
            $pertanyaanInputs = $request->input('pertanyaan', []);
            if (is_array($pertanyaanInputs)) {
                foreach ($sesi->pertanyaanKomoditas as $p) {
                    $ans = $pertanyaanInputs[$p->id] ?? null;
                    $namaItem = $p->item?->nama ?? $p->teks_pertanyaan;

                    if (! is_array($ans) || ! array_key_exists('memproduksi', $ans) || $ans['memproduksi'] === '' || $ans['memproduksi'] === null) {
                        $v->errors()->add("pertanyaan.{$p->id}.memproduksi", "Pilih jawaban Ya atau Tidak untuk {$namaItem}.");
                        continue;
                    }

                    if (filter_var($ans['memproduksi'], FILTER_VALIDATE_BOOLEAN)) {
                        if (! isset($ans['estimasi_volume_panen']) || $ans['estimasi_volume_panen'] === '') {
                            $v->errors()->add("pertanyaan.{$p->id}.estimasi_volume_panen", "Perkiraan hasil panen {$namaItem} wajib diisi jika memilih Ya.");
                        }
                    }
                }
            }

            $rows = $request->input('komoditas', []);
            $filledTambahanCount = 0;

            if (is_array($rows)) {
                foreach ($rows as $idx => $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $hasAnyInput = ! empty($row['item_komoditas_id'])
                        || ! empty(trim((string) ($row['new_item_nama'] ?? '')))
                        || (isset($row['estimasi_volume_panen']) && $row['estimasi_volume_panen'] !== '');

                    if (! $hasAnyInput) {
                        continue;
                    }

                    $filledTambahanCount++;
                    $no = $idx + 1;
                    $isNew = filter_var($row['is_new_item'] ?? false, FILTER_VALIDATE_BOOLEAN)
                        || (empty($row['item_komoditas_id']) && ! empty($row['new_item_nama']));

                    if ($isNew) {
                        if (empty(trim((string) ($row['new_item_nama'] ?? '')))) {
                            $v->errors()->add("komoditas.{$idx}.new_item_nama", "Nama komoditas baru pada baris #{$no} wajib diisi.");
                        }
                        $hasNewMasterText = ! empty(trim((string) ($row['new_master_nama'] ?? '')));
                        $pickedLainnya = trim((string) ($row['new_item_master_id'] ?? '')) === MasterKomoditas::LAINNYA_OPTION;

                        if ($hasNewMasterText || $pickedLainnya) {
                            if (empty($row['new_item_kategori_id'])) {
                                $v->errors()->add("komoditas.{$idx}.new_item_kategori_id", "Pilih kategori komoditas pada baris #{$no}.");
                            }
                        } elseif (empty($row['new_item_master_id'])) {
                            $v->errors()->add("komoditas.{$idx}.new_item_master_id", "Pilih kelompok komoditas atau pilih 'Lainnya' pada baris #{$no}.");
                        }
                    } elseif (empty($row['item_komoditas_id'])) {
                        $v->errors()->add("komoditas.{$idx}.item_komoditas_id", "Pilih komoditas terdaftar atau daftarkan komoditas baru pada baris #{$no}.");
                    }

                    if (! isset($row['estimasi_volume_panen']) || $row['estimasi_volume_panen'] === '') {
                        $v->errors()->add("komoditas.{$idx}.estimasi_volume_panen", "Estimasi volume panen pada baris #{$no} wajib diisi.");
                    }
                }
            }

            if (! $hasPertanyaan && $filledTambahanCount === 0) {
                $v->errors()->add('komoditas.0.item_komoditas_id', 'Minimal satu komoditas harus diisi.');
            }

            $service->validateCustomAnswers($sesi, $request->input('custom', []), $v);
        });

        $validated = $validator->validate();

        $respon = $service->simpanResponKomoditas(
            $sesi,
            [
                'nama_lengkap' => $validated['nama_lengkap'],
                'nomor_hp' => $validated['nomor_hp'] ?? null,
                'alamat' => $validated['alamat'] ?? null,
                'rt' => $validated['rt'] ?? null,
                'rw' => $validated['rw'] ?? null,
            ],
            $validated['pertanyaan'] ?? [],
            $validated['komoditas'] ?? [],
            $request->ip(),
            $validated['custom'] ?? []
        );

        return redirect()
            ->route('survei-publik.selesai', $sesi->token)
            ->with([
                'respon_id' => $respon->id,
                'jenis_terakhir' => SurveiSesi::JENIS_KOMODITAS,
            ]);
    }

    public function formPenduduk(string $token): View
    {
        $sesi = SurveiSesi::with(['wilayah.parent.parent', 'pertanyaanCustom'])
            ->where('token_penduduk', $token)
            ->firstOrFail();

        if (! $sesi->isTerbuka() || ! $sesi->mengizinkanPenduduk()) {
            return view('survei_publik.tutup', [
                'title' => 'Survei Ditutup',
                'sesi' => $sesi,
            ]);
        }

        return view('survei_publik.penduduk', [
            'title' => 'Survei Jumlah Warga Desa — ' . ($sesi->wilayah?->nama ?? 'Desa'),
            'sesi' => $sesi,
            'desa' => $sesi->wilayah,
            'pertanyaanCustom' => $sesi->pertanyaanCustom,
        ]);
    }

    public function storePenduduk(
        Request $request,
        string $token,
        SurveiService $service
    ): RedirectResponse {
        $sesi = SurveiSesi::with(['wilayah.parent.parent', 'pertanyaanCustom'])
            ->where('token_penduduk', $token)
            ->firstOrFail();

        if (! $sesi->isTerbuka() || ! $sesi->mengizinkanPenduduk()) {
            return redirect()->route('survei-publik.penduduk.create', $sesi->token_penduduk)
                ->with('error', 'Maaf, sesi survei ini sudah ditutup atau di luar jadwal pengisian.');
        }

        $inputPayload = $request->all();
        $inputPayload['rt'] = AlamatHelper::normalizeRtRw(isset($inputPayload['rt']) ? (string) $inputPayload['rt'] : null, 'RT');
        $inputPayload['rw'] = AlamatHelper::normalizeRtRw(isset($inputPayload['rw']) ? (string) $inputPayload['rw'] : null, 'RW');

        $validator = Validator::make($inputPayload, [
            'nama_pengisi' => ['required', 'string', 'max:150'],
            'kontak_pengisi' => ['nullable', 'regex:/^[0-9]+$/', 'max:30'],
            'tahun' => ['nullable', 'integer', 'min:2000', 'max:' . (date('Y') + 1)],
            'rt' => ['required', 'regex:/^[0-9]{1,3}$/'],
            'rw' => ['required', 'regex:/^[0-9]{1,3}$/'],
            'balita' => ['required', 'integer', 'min:0'],
            'anak' => ['required', 'integer', 'min:0'],
            'remaja' => ['required', 'integer', 'min:0'],
            'dewasa' => ['required', 'integer', 'min:0'],
            'lansia' => ['required', 'integer', 'min:0'],
            'custom' => ['nullable', 'array'],
        ], [
            'nama_pengisi.required' => 'Nama petugas yang mendata wajib diisi.',
            'kontak_pengisi.regex' => 'Nomor HP / WhatsApp hanya boleh berisi angka.',
            'rt.required' => 'Nomor RT wajib diisi.',
            'rt.regex' => 'Nomor RT harus berupa angka.',
            'rw.required' => 'Nomor RW wajib diisi.',
            'rw.regex' => 'Nomor RW harus berupa angka.',
        ]);

        $validator->after(function ($v) use ($request, $sesi, $service) {
            $service->validateCustomAnswers($sesi, $request->input('custom', []), $v);
        });

        $validated = $validator->validate();

        $respon = $service->simpanResponPenduduk(
            $sesi,
            $validated,
            $request->ip(),
            $validated['custom'] ?? []
        );

        return redirect()
            ->route('survei-publik.selesai', $sesi->token)
            ->with([
                'respon_id' => $respon->id,
                'jenis_terakhir' => SurveiSesi::JENIS_PENDUDUK,
            ]);
    }

    public function selesai(string $token): View
    {
        $sesi = SurveiSesi::with('wilayah.parent.parent')
            ->where('token', $token)
            ->firstOrFail();

        $respon = null;
        if (session('respon_id')) {
            $respon = SurveiRespon::where('survei_sesi_id', $sesi->id)
                ->find(session('respon_id'));
        }

        return view('survei_publik.selesai', [
            'title' => 'Terima Kasih — Survei Terkirim',
            'sesi' => $sesi,
            'desa' => $sesi->wilayah,
            'respon' => $respon,
            'jenisTerakhir' => session('jenis_terakhir'),
        ]);
    }

    /**
     * Normalisasi input lokasi (alamat/dusun, RT, RW) sebelum validasi.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeWilayahInputs(array $payload, string $addressField): array
    {
        $payload['rt'] = AlamatHelper::normalizeRtRw(isset($payload['rt']) ? (string) $payload['rt'] : null, 'RT');
        $payload['rw'] = AlamatHelper::normalizeRtRw(isset($payload['rw']) ? (string) $payload['rw'] : null, 'RW');
        $payload[$addressField] = AlamatHelper::normalizeAddress(isset($payload[$addressField]) ? (string) $payload[$addressField] : null);

        return $payload;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function periodePanenRules(string $prefix): array
    {
        return [
            $prefix . 'pola_panen' => ['nullable', 'in:harian,mingguan,bulanan,triwulan,semester,musiman'],
            $prefix . 'frekuensi_per_tahun' => ['nullable', 'integer', 'min:1', 'max:50'],
            $prefix . 'interval_tahun' => ['nullable', 'integer', 'min:1', 'max:50'],
            $prefix . 'bulan_panen' => ['nullable', 'array'],
            $prefix . 'bulan_panen.*' => ['integer', 'min:1', 'max:12'],
            $prefix . 'periode_panen' => ['nullable', 'string', 'max:150'],
        ];
    }
}
