<?php

namespace App\Services\Pendataan;

use App\Models\Master\ItemKomoditas;
use App\Models\Master\MasterKomoditas;
use App\Models\Pendataan\PendudukDesa;
use App\Models\Pendataan\Petani;
use App\Models\Pendataan\PotensiProduksiPetani;
use App\Models\Pendataan\SurveiPertanyaanCustom;
use App\Models\Pendataan\SurveiRespon;
use App\Models\Pendataan\SurveiSesi;
use App\Models\Tenant\Wilayah;
use App\Support\AcuanPanenKomoditas;
use App\Support\AlamatHelper;
use App\Support\KomoditasHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as ValidationValidator;

class SurveiService
{
    /**
     * Menyimpan hasil survei komoditas tingkat desa (bukan perorangan):
     * mencatat satu atau banyak komoditas beserta daftar produsen (petani/peternak) dan hasil panennya.
     *
     * @param  array<int, array<string, mixed>>  $entriKomoditas
     * @param  array<int|string, mixed>  $customInputs
     */
    public function simpanResponKomoditasDesa(
        SurveiSesi $sesi,
        array $entriKomoditas,
        ?string $ipAddress = null,
        array $customInputs = []
    ): SurveiRespon {
        return DB::transaction(function () use ($sesi, $entriKomoditas, $ipAddress, $customInputs) {
            $wilayah = $sesi->wilayah()->with('parent.parent')->first();
            $snapshotKomoditas = [];
            $ringkasanParts = [];
            $firstPetaniId = null;
            $totalProdusenBaris = 0;

            foreach ($entriKomoditas as $block) {
                $produsenRows = is_array($block['produsen'] ?? null) ? $block['produsen'] : [];
                $validProdusen = array_values(array_filter($produsenRows, function ($r) {
                    return is_array($r)
                        && trim((string) ($r['nama_lengkap'] ?? '')) !== ''
                        && isset($r['estimasi_volume_panen'])
                        && $r['estimasi_volume_panen'] !== '';
                }));

                if ($validProdusen === []) {
                    continue;
                }

                $item = $this->resolveOrRegisterItemKomoditasDesa($block);
                $satuan = KomoditasHelper::satuanUntukKategori(
                    $item->masterKomoditas?->kategori?->kode,
                    $item->masterKomoditas?->kategori?->nama
                );
                $periodeResolved = KomoditasHelper::resolveSimplePeriode(
                    $block['periode_panen'] ?? null,
                    $block['interval_tahun'] ?? null,
                    $satuan === 'pcs' ? 'Bulanan' : 'Per 3 Bulan'
                );
                $periodePanen = $periodeResolved['periode_panen'];
                $totalVolItem = 0.0;

                foreach ($validProdusen as $pRow) {
                    $petani = $this->resolveOrCreatePetani($wilayah, [
                        'nama_lengkap' => trim((string) $pRow['nama_lengkap']),
                        'nomor_hp' => isset($pRow['nomor_hp']) ? trim((string) $pRow['nomor_hp']) : null,
                        'alamat' => isset($pRow['alamat']) ? trim((string) $pRow['alamat']) : null,
                        'rt' => AlamatHelper::normalizeRtRw($pRow['rt'] ?? null, 'RT'),
                        'rw' => AlamatHelper::normalizeRtRw($pRow['rw'] ?? null, 'RW'),
                    ]);

                    if ($firstPetaniId === null) {
                        $firstPetaniId = $petani->id;
                    }

                    $vol = (float) ($pRow['estimasi_volume_panen'] ?? 0);
                    [$harga, $totalNilai] = $this->hitungHargaDanNilai(
                        $vol,
                        $pRow['harga_satuan'] ?? null,
                        $pRow['total_nilai'] ?? null
                    );

                    $tahunSesi = (int) ($sesi->tahun ?: date('Y'));
                    $bulanSesi = match ($sesi->periode_jadwal) {
                        SurveiSesi::JADWAL_AWAL_TAHUN => 1,
                        SurveiSesi::JADWAL_AKHIR_TAHUN => 12,
                        default => max(2, min(11, (int) ($sesi->bulan ?: date('n')))),
                    };
                    $tanggalPendataanSesi = sprintf('%04d-%02d-01', $tahunSesi, $bulanSesi);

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
                            'tanggal_pendataan' => $tanggalPendataanSesi,
                            'harga_satuan' => $harga,
                            'total_nilai' => $totalNilai,
                        ]
                    );

                    $totalVolItem += $vol;
                    $totalProdusenBaris++;

                    $snapshotKomoditas[] = [
                        'item_komoditas_id' => $item->id,
                        'nama_item' => $item->nama,
                        'nama_master' => $item->masterKomoditas?->nama,
                        'nama_kategori' => $item->masterKomoditas?->kategori?->nama,
                        'nama_produsen' => $petani->nama_lengkap,
                        'estimasi_volume_panen' => $vol,
                        'satuan' => $satuan,
                        'periode_panen' => $periodePanen,
                        'harga_satuan' => $harga,
                        'total_nilai' => $totalNilai,
                    ];
                }

                $ringkasanParts[] = $item->nama . ' (' . count($validProdusen) . ' produsen, ' . KomoditasHelper::formatVolume($totalVolItem, $satuan) . ')';
            }

            $snapshotCustom = $this->normalizeCustomAnswers($sesi, $customInputs);
            $namaPengisi = 'Pendataan ' . ($wilayah?->nama ?? 'Desa') . ' (' . $totalProdusenBaris . ' produsen)';
            $ringkasanText = implode(', ', $ringkasanParts) ?: 'Pendataan komoditas desa';

            return SurveiRespon::create([
                'survei_sesi_id' => $sesi->id,
                'id_wilayah' => $sesi->id_wilayah,
                'jenis' => SurveiSesi::JENIS_KOMODITAS,
                'nama_pengisi' => Str::limit($namaPengisi, 150, ''),
                'kontak_pengisi' => null,
                'petani_id' => $firstPetaniId,
                'ringkasan' => Str::limit($ringkasanText, 255),
                'data_snapshot' => [
                    'mode' => 'komoditas_desa',
                    'komoditas' => $snapshotKomoditas,
                    'pertanyaan' => [],
                    'custom' => $snapshotCustom,
                ],
                'ip_address' => $ipAddress,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function resolveOrRegisterItemKomoditasDesa(array $block): ItemKomoditas
    {
        if (! empty($block['item_komoditas_id'])) {
            return ItemKomoditas::with('masterKomoditas.kategori')->findOrFail((int) $block['item_komoditas_id']);
        }

        $kategoriId = (int) ($block['new_item_kategori_id'] ?? 0);
        $cleanName = trim((string) ($block['new_item_nama'] ?? ''));
        $kategori = \App\Models\Master\KategoriKomoditas::find($kategoriId);
        $satuan = KomoditasHelper::satuanUntukKategori($kategori?->kode, $kategori?->nama);

        $master = MasterKomoditas::findOrCreateLainnyaForKategori($kategoriId);

        $item = ItemKomoditas::where('id_master_komoditas', $master->id)
            ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($cleanName)])
            ->first();

        if (! $item) {
            $item = ItemKomoditas::create([
                'id_master_komoditas' => $master->id,
                'kode' => $this->generateUniqueKode('item_komoditas', $cleanName),
                'nama' => $cleanName,
                'satuan_standar' => $satuan,
                'is_active' => true,
            ]);
        }

        return $item->load(['masterKomoditas.kategori', 'referensiKomoditas']);
    }

    /**
     * Menyimpan hasil survei komoditas & jadwal panen responden ke data utama Petani & Potensi Produksi,
     * sekaligus mencatat log respon pada sesi survei terkait.
     *
     * @param  array<string, mixed>  $biodata
     * @param  array<int|string, array<string, mixed>>  $pertanyaanAnswers
     * @param  array<int, array<string, mixed>>  $komoditasTambahan
     * @param  array<int|string, mixed>  $customInputs
     */
    public function simpanResponKomoditas(
        SurveiSesi $sesi,
        array $biodata,
        array $pertanyaanAnswers,
        array $komoditasTambahan,
        ?string $ipAddress = null,
        array $customInputs = []
    ): SurveiRespon {
        return DB::transaction(function () use ($sesi, $biodata, $pertanyaanAnswers, $komoditasTambahan, $ipAddress, $customInputs) {
            $biodata['rt'] = AlamatHelper::normalizeRtRw(isset($biodata['rt']) ? (string) $biodata['rt'] : null, 'RT');
            $biodata['rw'] = AlamatHelper::normalizeRtRw(isset($biodata['rw']) ? (string) $biodata['rw'] : null, 'RW');
            $biodata['alamat'] = AlamatHelper::normalizeAddress(isset($biodata['alamat']) ? (string) $biodata['alamat'] : null);

            $wilayah = $sesi->wilayah()->with('parent.parent')->first();
            $pertanyaans = $sesi->pertanyaanKomoditas()->with('item.masterKomoditas.kategori')->get()->keyBy('id');

            $entriesToPersist = [];
            $snapshotPertanyaan = [];

            foreach ($pertanyaans as $pertanyaan) {
                $ans = $pertanyaanAnswers[$pertanyaan->id] ?? null;
                if (! is_array($ans)) {
                    continue;
                }

                $memproduksi = filter_var($ans['memproduksi'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $item = $pertanyaan->item;

                if ($memproduksi && $item) {
                    $entry = $this->normalizeEntryPayload($item, $ans);
                    $entriesToPersist[] = ['item' => $item, 'entry' => $entry];
                    $snapshotPertanyaan[] = [
                        'pertanyaan_id' => $pertanyaan->id,
                        'item_komoditas_id' => $item->id,
                        'nama_item' => $item->nama,
                        'teks_pertanyaan' => $pertanyaan->teks_pertanyaan,
                        'memproduksi' => true,
                        'estimasi_volume_panen' => $entry['estimasi_volume_panen'],
                        'satuan' => $entry['satuan'],
                        'periode_panen' => $entry['periode_panen'],
                        'harga_satuan' => $entry['harga_satuan'],
                        'total_nilai' => $entry['total_nilai'],
                    ];
                } else {
                    $snapshotPertanyaan[] = [
                        'pertanyaan_id' => $pertanyaan->id,
                        'item_komoditas_id' => $item?->id,
                        'nama_item' => $item?->nama ?? '-',
                        'teks_pertanyaan' => $pertanyaan->teks_pertanyaan,
                        'memproduksi' => false,
                        'estimasi_volume_panen' => 0,
                        'satuan' => $item?->satuan_standar ?: 'kg',
                        'periode_panen' => null,
                        'harga_satuan' => 0,
                        'total_nilai' => 0,
                    ];
                }
            }

            $snapshotKomoditas = [];

            foreach ($komoditasTambahan as $row) {
                if (
                    empty($row['item_komoditas_id'])
                    && empty(trim((string) ($row['new_item_nama'] ?? '')))
                ) {
                    continue;
                }

                $item = $this->resolveOrRegisterItemKomoditas($row);
                $entry = $this->normalizeEntryPayload($item, $row);
                $entriesToPersist[] = ['item' => $item, 'entry' => $entry];
                $snapshotKomoditas[] = $entry;
            }

            $petani = count($entriesToPersist) > 0
                ? $this->resolveOrCreatePetani($wilayah, $biodata)
                : null;

            if ($petani) {
                foreach ($entriesToPersist as $pack) {
                    /** @var ItemKomoditas $item */
                    $item = $pack['item'];
                    $entry = $pack['entry'];

                    PotensiProduksiPetani::updateOrCreate(
                        [
                            'petani_id' => $petani->id,
                            'item_komoditas_id' => $item->id,
                        ],
                        [
                            'luas_lahan_ha' => 0.0,
                            'kapasitas_produksi' => null,
                            'satuan_kapasitas' => null,
                            'estimasi_volume_panen' => $entry['estimasi_volume_panen'],
                            'satuan' => $entry['satuan'],
                            'periode_panen' => $entry['periode_panen'],
                            'tanggal_pendataan' => date('Y-m-d'),
                            'pola_panen' => $entry['pola_panen'],
                            'frekuensi_per_tahun' => $entry['frekuensi_per_tahun'],
                            'interval_tahun' => $entry['interval_tahun'],
                            'bulan_panen' => $entry['bulan_panen'],
                            'harga_satuan' => $entry['harga_satuan'],
                            'total_nilai' => $entry['total_nilai'],
                        ]
                    );
                }
            }

            $namaPengisi = $petani?->nama_lengkap ?? trim((string) $biodata['nama_lengkap']);
            $kontakPengisi = $petani?->nomor_hp ?? (
                isset($biodata['nomor_hp']) && trim((string) $biodata['nomor_hp']) !== ''
                    ? trim((string) $biodata['nomor_hp'])
                    : null
            );

            $ringkasanParts = collect($entriesToPersist)
                ->map(fn (array $p) => $p['item']->nama . ' (' . KomoditasHelper::formatDecimal((float) $p['entry']['estimasi_volume_panen'], 2) . ' ' . $p['entry']['satuan'] . ')');

            $snapshotCustom = $this->normalizeCustomAnswers($sesi, $customInputs);
            $answeredCustomCount = count(array_filter($snapshotCustom, fn (array $c) => $c['tampilan'] !== null));

            if ($ringkasanParts->isEmpty()) {
                $ringkasanText = $namaPengisi . ' — Belum menghasilkan komoditas yang ditanyakan';
            } else {
                $ringkasanText = $namaPengisi . ' — ' . $ringkasanParts->implode(', ');
            }

            if ($answeredCustomCount > 0) {
                $ringkasanText .= " (+{$answeredCustomCount} jawaban custom)";
            }

            return SurveiRespon::create([
                'survei_sesi_id' => $sesi->id,
                'id_wilayah' => $sesi->id_wilayah,
                'jenis' => SurveiSesi::JENIS_KOMODITAS,
                'nama_pengisi' => $namaPengisi,
                'kontak_pengisi' => $kontakPengisi,
                'petani_id' => $petani?->id,
                'ringkasan' => Str::limit($ringkasanText, 255),
                'data_snapshot' => [
                    'biodata' => [
                        'nama_lengkap' => $namaPengisi,
                        'nomor_hp' => $kontakPengisi,
                        'alamat' => $biodata['alamat'] ?? null,
                        'rt' => $biodata['rt'] ?? null,
                        'rw' => $biodata['rw'] ?? null,
                    ],
                    'pertanyaan' => $snapshotPertanyaan,
                    'komoditas' => $snapshotKomoditas,
                    'custom' => $snapshotCustom,
                ],
                'ip_address' => $ipAddress,
            ]);
        });
    }

    /**
     * Menyimpan hasil survei jumlah warga 5 kelompok umur (tanpa konsumsi & tanpa keterangan)
     * ke log respon dengan status menunggu persetujuan admin sebelum masuk ke tabel `penduduk_desa`.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int|string, mixed>  $customInputs
     */
    public function simpanResponPenduduk(
        SurveiSesi $sesi,
        array $data,
        ?string $ipAddress = null,
        array $customInputs = []
    ): SurveiRespon {
        return DB::transaction(function () use ($sesi, $data, $ipAddress, $customInputs) {
            $balita = (int) $data['balita'];
            $anak = (int) $data['anak'];
            $remaja = (int) $data['remaja'];
            $dewasa = (int) $data['dewasa'];
            $lansia = (int) $data['lansia'];
            $total = $balita + $anak + $remaja + $dewasa + $lansia;

            $namaPengisi = trim((string) $data['nama_pengisi']);
            $kontakPengisi = isset($data['kontak_pengisi']) && trim((string) $data['kontak_pengisi']) !== ''
                ? trim((string) $data['kontak_pengisi'])
                : null;
            $rt = AlamatHelper::normalizeRtRw(isset($data['rt']) ? (string) $data['rt'] : null, 'RT');
            $rw = AlamatHelper::normalizeRtRw(isset($data['rw']) ? (string) $data['rw'] : null, 'RW');

            $snapshotCustom = $this->normalizeCustomAnswers($sesi, $customInputs);
            $answeredCustomCount = count(array_filter($snapshotCustom, fn (array $c) => $c['tampilan'] !== null));
            $rtRwParts = array_filter([$rt ? "RT {$rt}" : null, $rw ? "RW {$rw}" : null]);
            $rtRwText = $rtRwParts !== [] ? ' (' . implode(' / ', $rtRwParts) . ')' : '';

            $ringkasan = Str::limit(
                "{$namaPengisi}{$rtRwText}: " . number_format($total, 0, ',', '.') . ' Jiwa'
                    . ($answeredCustomCount > 0 ? " (+{$answeredCustomCount} jawaban custom)" : ''),
                255
            );

            return SurveiRespon::create([
                'survei_sesi_id' => $sesi->id,
                'id_wilayah' => $sesi->id_wilayah,
                'jenis' => SurveiSesi::JENIS_PENDUDUK,
                'status_verifikasi' => SurveiRespon::STATUS_MENUNGGU,
                'nama_pengisi' => $namaPengisi,
                'kontak_pengisi' => $kontakPengisi,
                'penduduk_desa_id' => null,
                'ringkasan' => $ringkasan,
                'data_snapshot' => [
                    'dusun' => null,
                    'rt' => $rt,
                    'rw' => $rw,
                    'balita' => $balita,
                    'anak' => $anak,
                    'remaja' => $remaja,
                    'dewasa' => $dewasa,
                    'lansia' => $lansia,
                    'total_penduduk' => $total,
                    'custom' => $snapshotCustom,
                ],
                'ip_address' => $ipAddress,
            ]);
        });
    }

    /**
     * Menyetujui kiriman survei penduduk dan menerapkannya ke tabel resmi `penduduk_desa`.
     */
    public function approveResponPenduduk(SurveiRespon $respon, int $userId): ?PendudukDesa
    {
        return DB::transaction(function () use ($respon, $userId) {
            $locked = SurveiRespon::with('sesi')
                ->whereKey($respon->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->jenis !== SurveiSesi::JENIS_PENDUDUK) {
                throw new \InvalidArgumentException('Hanya respon survei penduduk yang memerlukan persetujuan penduduk.');
            }

            if ($locked->status_verifikasi !== SurveiRespon::STATUS_MENUNGGU) {
                return null;
            }

            $snap = is_array($locked->data_snapshot) ? $locked->data_snapshot : [];
            $balita = (int) ($snap['balita'] ?? 0);
            $anak = (int) ($snap['anak'] ?? 0);
            $remaja = (int) ($snap['remaja'] ?? 0);
            $dewasa = (int) ($snap['dewasa'] ?? 0);
            $lansia = (int) ($snap['lansia'] ?? 0);
            $total = $balita + $anak + $remaja + $dewasa + $lansia;

            $sumberData = Str::limit(
                'Survei: ' . ($locked->sesi?->judul ?? 'Survei Penduduk') . ' (' . $locked->nama_pengisi . ')',
                100,
                ''
            );

            $penduduk = PendudukDesa::upsertPerWilayahLokal(
                (int) $locked->id_wilayah,
                null,
                $snap['rt'] ?? null,
                $snap['rw'] ?? null,
                [
                    'tahun' => (int) ($locked->sesi?->tahun ?? date('Y')),
                    'balita' => $balita,
                    'anak' => $anak,
                    'remaja' => $remaja,
                    'dewasa' => $dewasa,
                    'lansia' => $lansia,
                    'total_penduduk' => $total,
                    'sumber_data' => $sumberData,
                ]
            );

            $locked->update([
                'penduduk_desa_id' => $penduduk->id,
                'status_verifikasi' => SurveiRespon::STATUS_DISETUJUI,
                'diverifikasi_oleh' => $userId,
                'diverifikasi_at' => now(),
                'catatan_verifikasi' => null,
            ]);

            return $penduduk;
        });
    }

    /**
     * Menolak kiriman survei penduduk agar tidak masuk ke data resmi `penduduk_desa`.
     */
    public function rejectResponPenduduk(SurveiRespon $respon, int $userId, ?string $catatan = null): bool
    {
        return DB::transaction(function () use ($respon, $userId, $catatan) {
            $locked = SurveiRespon::whereKey($respon->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->jenis !== SurveiSesi::JENIS_PENDUDUK) {
                throw new \InvalidArgumentException('Hanya respon survei penduduk yang dapat ditolak lewat menu ini.');
            }

            if ($locked->status_verifikasi !== SurveiRespon::STATUS_MENUNGGU) {
                return false;
            }

            $cleanCatatan = trim((string) ($catatan ?? ''));

            $locked->update([
                'status_verifikasi' => SurveiRespon::STATUS_DITOLAK,
                'diverifikasi_oleh' => $userId,
                'diverifikasi_at' => now(),
                'catatan_verifikasi' => $cleanCatatan !== '' ? Str::limit($cleanCatatan, 255, '') : null,
            ]);

            return true;
        });
    }

    /**
     * Validasi jawaban pertanyaan custom untuk form publik (komoditas maupun penduduk).
     *
     * @param  array<int|string, mixed>  $customInputs
     */
    public function validateCustomAnswers(
        SurveiSesi $sesi,
        array $customInputs,
        ValidationValidator $validator
    ): void {
        $questions = $sesi->pertanyaanCustom()->get();

        foreach ($questions as $q) {
            $key = "custom.{$q->id}";
            $raw = $customInputs[$q->id] ?? null;
            $allowed = is_array($q->opsi_pilihan) ? $q->opsi_pilihan : [];

            if ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_KOTAK_CENTANG) {
                $selected = is_array($raw)
                    ? array_values(array_filter(array_map(fn ($v) => trim((string) $v), $raw), fn ($v) => $v !== ''))
                    : [];

                if ($q->wajib && count($selected) === 0) {
                    $validator->errors()->add($key, "Pilih minimal satu jawaban untuk pertanyaan \"{$q->teks_pertanyaan}\".");
                    continue;
                }

                if ($allowed !== [] && count(array_diff($selected, $allowed)) > 0) {
                    $validator->errors()->add($key, "Terdapat pilihan tidak valid pada pertanyaan \"{$q->teks_pertanyaan}\".");
                }
                continue;
            }

            $val = is_array($raw) ? '' : trim((string) ($raw ?? ''));

            if ($q->wajib && $val === '') {
                $validator->errors()->add($key, "Pertanyaan \"{$q->teks_pertanyaan}\" wajib dijawab.");
                continue;
            }

            if ($val === '') {
                continue;
            }

            if ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_ANGKA && ! is_numeric($val)) {
                $validator->errors()->add($key, "Jawaban untuk \"{$q->teks_pertanyaan}\" harus berupa angka.");
            } elseif (
                $q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_YA_TIDAK
                && ! in_array(mb_strtolower($val), ['ya', 'tidak', '1', '0', 'true', 'false'], true)
            ) {
                $validator->errors()->add($key, "Pilih Ya atau Tidak untuk \"{$q->teks_pertanyaan}\".");
            } elseif (
                $q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_PILIHAN_GANDA
                && $allowed !== []
                && ! in_array($val, $allowed, true)
            ) {
                $validator->errors()->add($key, "Pilihan tidak valid untuk pertanyaan \"{$q->teks_pertanyaan}\".");
            }
        }
    }

    /**
     * Normalisasi jawaban pertanyaan custom untuk disimpan di snapshot respon.
     *
     * @param  array<int|string, mixed>  $customInputs
     * @return array<int, array<string, mixed>>
     */
    public function normalizeCustomAnswers(SurveiSesi $sesi, array $customInputs): array
    {
        $questions = $sesi->pertanyaanCustom()->get();
        $result = [];

        foreach ($questions as $q) {
            $raw = $customInputs[$q->id] ?? null;
            $nilai = null;
            $tampilan = null;

            if ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_KOTAK_CENTANG) {
                $selected = is_array($raw)
                    ? array_values(array_filter(array_map(fn ($v) => trim((string) $v), $raw), fn ($v) => $v !== ''))
                    : [];
                if ($selected !== []) {
                    $nilai = $selected;
                    $tampilan = implode(', ', $selected);
                }
            } else {
                $str = is_array($raw) ? '' : trim((string) ($raw ?? ''));
                if ($str !== '') {
                    if ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_ANGKA && is_numeric($str)) {
                        $num = (float) $str;
                        $nilai = $num == (int) $num ? (int) $num : $num;
                        $tampilan = KomoditasHelper::formatDecimal($num, $num == (int) $num ? 0 : 2);
                    } elseif ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_YA_TIDAK) {
                        $lower = mb_strtolower($str);
                        $ya = in_array($lower, ['ya', '1', 'true'], true);
                        $nilai = $ya ? 'Ya' : 'Tidak';
                        $tampilan = $nilai;
                    } else {
                        if (in_array($q->tipe_jawaban, [
                            SurveiPertanyaanCustom::TIPE_TEKS_SINGKAT,
                            SurveiPertanyaanCustom::TIPE_PARAGRAF,
                        ], true)) {
                            $addrKind = AlamatHelper::inferQuestionKind($q->teks_pertanyaan, $q->deskripsi);
                            if ($addrKind === 'RT' || $addrKind === 'RW') {
                                $str = AlamatHelper::normalizeRtRw($str, $addrKind) ?? $str;
                            } elseif ($addrKind === 'ALAMAT') {
                                $str = AlamatHelper::normalizeAddress($str) ?? $str;
                            }
                        }
                        $nilai = $str;
                        $tampilan = $str;
                    }
                }
            }

            $result[] = [
                'pertanyaan_custom_id' => $q->id,
                'teks_pertanyaan' => $q->teks_pertanyaan,
                'tipe_jawaban' => $q->tipe_jawaban,
                'nilai' => $nilai,
                'tampilan' => $tampilan,
            ];
        }

        return $result;
    }

    /**
     * Menghitung ringkasan distribusi jawaban pertanyaan custom untuk halaman detail admin.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function hitungRekapCustomPertanyaan(SurveiSesi $sesi, Collection $allRespon): Collection
    {
        return $sesi->pertanyaanCustom->map(function (SurveiPertanyaanCustom $q) use ($allRespon) {
            $terjawabCount = 0;
            $opsiCounts = [];
            $contohJawaban = [];
            $angkaValues = [];

            if ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_YA_TIDAK) {
                $opsiCounts = ['Ya' => 0, 'Tidak' => 0];
            } elseif ($q->requiresOptions() && is_array($q->opsi_pilihan)) {
                foreach ($q->opsi_pilihan as $opt) {
                    $opsiCounts[$opt] = 0;
                }
            }

            foreach ($allRespon as $res) {
                foreach (($res->data_snapshot['custom'] ?? []) as $row) {
                    if ((int) ($row['pertanyaan_custom_id'] ?? 0) !== (int) $q->id) {
                        continue;
                    }

                    $tampilan = $row['tampilan'] ?? null;
                    if ($tampilan === null || $tampilan === '') {
                        continue;
                    }

                    $terjawabCount++;
                    $nilai = $row['nilai'] ?? $tampilan;

                    if ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_KOTAK_CENTANG && is_array($nilai)) {
                        foreach ($nilai as $picked) {
                            $opsiCounts[$picked] = ($opsiCounts[$picked] ?? 0) + 1;
                        }
                    } elseif (in_array($q->tipe_jawaban, [
                        SurveiPertanyaanCustom::TIPE_YA_TIDAK,
                        SurveiPertanyaanCustom::TIPE_PILIHAN_GANDA,
                    ], true)) {
                        $label = (string) $nilai;
                        $opsiCounts[$label] = ($opsiCounts[$label] ?? 0) + 1;
                    } elseif ($q->tipe_jawaban === SurveiPertanyaanCustom::TIPE_ANGKA && is_numeric($nilai)) {
                        $angkaValues[] = (float) $nilai;
                    } elseif (count($contohJawaban) < 5) {
                        $contohJawaban[] = [
                            'pengisi' => $res->nama_pengisi,
                            'jawaban' => (string) $tampilan,
                        ];
                    }
                }
            }

            return [
                'pertanyaan' => $q,
                'terjawab_count' => $terjawabCount,
                'opsi_counts' => $opsiCounts,
                'contoh_jawaban' => $contohJawaban,
                'angka_total' => count($angkaValues) > 0 ? array_sum($angkaValues) : null,
                'angka_rata' => count($angkaValues) > 0 ? array_sum($angkaValues) / count($angkaValues) : null,
            ];
        });
    }

    /**
     * Mengambil item komoditas existing atau mendaftarkan item/kelompok baru langsung ke Master Data.
     *
     * @param  array<string, mixed>  $row
     */
    public function resolveOrRegisterItemKomoditas(array $row): ItemKomoditas
    {
        $isNewItem = filter_var($row['is_new_item'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || (empty($row['item_komoditas_id']) && ! empty($row['new_item_nama']));

        if (! $isNewItem && ! empty($row['item_komoditas_id'])) {
            return ItemKomoditas::with('masterKomoditas.kategori')->findOrFail($row['item_komoditas_id']);
        }

        $cleanMaster = trim((string) ($row['new_master_nama'] ?? ''));
        $rawMasterId = trim((string) ($row['new_item_master_id'] ?? ''));
        $isLainnya = $rawMasterId === MasterKomoditas::LAINNYA_OPTION
            || ($cleanMaster !== '' && mb_strtolower($cleanMaster) === 'lainnya');

        if ($isLainnya) {
            $masterId = MasterKomoditas::findOrCreateLainnyaForKategori((int) $row['new_item_kategori_id'])->id;
        } elseif ($cleanMaster !== '') {
            $masterId = MasterKomoditas::findOrCreateByNama((int) $row['new_item_kategori_id'], $cleanMaster, false)->id;
        } else {
            $masterId = (int) $rawMasterId;
        }

        $cleanItem = trim((string) $row['new_item_nama']);
        $item = ItemKomoditas::where('id_master_komoditas', $masterId)
            ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($cleanItem)])
            ->first();

        if (! $item) {
            $masterObj = MasterKomoditas::with('kategori')->find($masterId);
            $satuanStandar = KomoditasHelper::satuanUntukKategori(
                $masterObj?->kategori?->kode,
                $masterObj?->kategori?->nama
            );
            $item = ItemKomoditas::create([
                'id_master_komoditas' => $masterId,
                'kode' => $this->generateUniqueKode('item_komoditas', $cleanItem),
                'nama' => $cleanItem,
                'satuan_standar' => $satuanStandar,
                'is_active' => true,
            ]);
        }

        return $item->load(['masterKomoditas.kategori', 'referensiKomoditas']);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeEntryPayload(ItemKomoditas $item, array $row): array
    {
        $isEkraf = $this->isEkrafItem($item);
        $volume = (float) ($row['estimasi_volume_panen'] ?? 0);
        [$hargaSatuan, $totalNilai] = $this->hitungHargaDanNilai(
            $volume,
            $row['harga_satuan'] ?? null,
            $row['total_nilai'] ?? null
        );
        $satuan = $isEkraf ? 'pcs' : 'kg';
        $acuanKomoditas = AcuanPanenKomoditas::resolveAcuan(
            $item->nama,
            $item->masterKomoditas?->nama,
            $item->masterKomoditas?->kategori?->nama,
            $isEkraf,
            $item
        );
        $periode = KomoditasHelper::extractPeriodePanen($row, $acuanKomoditas);

        return [
            'item_komoditas_id' => $item->id,
            'nama_item' => $item->nama,
            'nama_master' => $item->masterKomoditas?->nama,
            'nama_kategori' => $item->masterKomoditas?->kategori?->nama,
            'luas_lahan_ha' => 0.0,
            'estimasi_volume_panen' => $volume,
            'satuan' => $satuan,
            'periode_panen' => $periode['periode_panen'],
            'pola_panen' => $periode['pola_panen'],
            'frekuensi_per_tahun' => $periode['frekuensi_per_tahun'],
            'interval_tahun' => $periode['interval_tahun'],
            'bulan_panen' => $periode['bulan_panen'],
            'harga_satuan' => $hargaSatuan,
            'total_nilai' => $totalNilai,
        ];
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function hitungHargaDanNilai(float $volume, mixed $rawHargaSatuan, mixed $rawTotalNilai): array
    {
        $hargaSatuan = $rawHargaSatuan !== null && $rawHargaSatuan !== '' ? (float) $rawHargaSatuan : 0.0;
        $totalNilai = $rawTotalNilai !== null && $rawTotalNilai !== '' ? (float) $rawTotalNilai : 0.0;

        if ($hargaSatuan > 0 && $totalNilai <= 0) {
            $totalNilai = $volume * $hargaSatuan;
        } elseif ($totalNilai > 0 && $hargaSatuan <= 0 && $volume > 0) {
            $hargaSatuan = $totalNilai / $volume;
        } elseif ($hargaSatuan > 0 && $totalNilai > 0) {
            $totalNilai = $volume * $hargaSatuan;
        }

        return [$hargaSatuan, $totalNilai];
    }

    /**
     * Mencocokkan petani existing di wilayah yang sama agar tidak dobel,
     * atau membuat data petani baru bila berbeda orang.
     *
     * @param  array<string, mixed>  $biodata
     */
    private function resolveOrCreatePetani(Wilayah $wilayah, array $biodata): Petani
    {
        $namaClean = trim((string) $biodata['nama_lengkap']);
        $hpClean = isset($biodata['nomor_hp']) && trim((string) $biodata['nomor_hp']) !== ''
            ? trim((string) $biodata['nomor_hp'])
            : null;
        $hpDigits = $hpClean ? preg_replace('/\D/', '', $hpClean) : '';

        $kandidat = Petani::where('id_wilayah', $wilayah->id)
            ->whereRaw('LOWER(TRIM(nama_lengkap)) = ?', [mb_strtolower($namaClean)])
            ->get();

        $matched = null;
        foreach ($kandidat as $existing) {
            $existingDigits = $existing->nomor_hp ? preg_replace('/\D/', '', $existing->nomor_hp) : '';
            if ($hpDigits === '' || $existingDigits === '' || $existingDigits === $hpDigits) {
                $matched = $existing;
                break;
            }
        }

        $dusunExtracted = AlamatHelper::extractDusunFromAddress($biodata['alamat'] ?? null);

        if ($matched) {
            $matched->update([
                'nomor_hp' => $hpClean ?? $matched->nomor_hp,
                'dusun' => $dusunExtracted ?: $matched->dusun,
                'alamat' => ($biodata['alamat'] ?? null) ?: $matched->alamat,
                'rt' => ($biodata['rt'] ?? null) ?: $matched->rt,
                'rw' => ($biodata['rw'] ?? null) ?: $matched->rw,
            ]);

            return $matched;
        }

        return Petani::create([
            'id_wilayah' => $wilayah->id,
            'nama_lengkap' => $namaClean,
            'nomor_hp' => $hpClean,
            'dusun' => $dusunExtracted,
            'alamat' => ($biodata['alamat'] ?? null) ?: null,
            'rt' => ($biodata['rt'] ?? null) ?: null,
            'rw' => ($biodata['rw'] ?? null) ?: null,
            'desa' => $wilayah->nama,
            'kecamatan' => $wilayah->parent?->nama ?? 'Juwana',
            'kabupaten' => $wilayah->parent?->parent?->nama ?? 'Pati',
        ]);
    }

    private function isEkrafItem(ItemKomoditas $item): bool
    {
        $kode = strtolower($item->masterKomoditas?->kategori?->kode ?? '');
        $nama = strtolower($item->masterKomoditas?->kategori?->nama ?? '');

        return str_contains($kode, 'ekraf') || str_contains($nama, 'ekraf');
    }

    private function generateUniqueKode(string $table, string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'item', 24, '');
        $candidate = $base;
        $counter = 2;

        while (DB::table($table)->where('kode', $candidate)->exists()) {
            $suffix = '-' . $counter;
            $candidate = Str::limit($base, 30 - strlen($suffix), '') . $suffix;
            $counter++;
        }

        return $candidate;
    }
}
