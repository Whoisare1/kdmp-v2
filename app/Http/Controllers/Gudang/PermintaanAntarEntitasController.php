<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Gudang\PermintaanAntarEntitas;
use App\Models\Gudang\RekomendasiSurplusDefisit;
use App\Models\Master\Barang;
use App\Models\Master\Gudang;
use App\Models\Master\UnitUsaha;
use App\Models\Pengguna;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\KebutuhanKomoditas;
use App\Models\Perencanaan\PermintaanPengadaan;
use App\Models\Tenant\Entitas;
use App\Notifications\AppNotification;
use App\Services\Gudang\StokPerencanaanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PermintaanAntarEntitasController extends Controller
{
    use ResolvesWilayahAktif;

    public function __construct(private StokPerencanaanService $stokPerencanaan) {}

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id_hasil_pengaju' => ['required', 'integer', 'exists:hasil_kalkulasi,id_hasil'],
            'id_hasil_penerima' => ['required', 'integer', 'different:id_hasil_pengaju', 'exists:hasil_kalkulasi,id_hasil'],
        ]);

        $entitasId = $this->entitasAktifId();
        $wilayahId = $this->wilayahAktifId();

        $permintaan = DB::transaction(function () use ($validated, $entitasId, $wilayahId): PermintaanAntarEntitas {
                $hasilTerkunci = HasilKalkulasi::query()
                    ->with(['wilayah', 'komoditas'])
                    ->whereIn('id_hasil', [
                        (int) $validated['id_hasil_pengaju'],
                        (int) $validated['id_hasil_penerima'],
                    ])
                    ->orderBy('id_hasil')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id_hasil');
                $hasilPengaju = $hasilTerkunci->get((int) $validated['id_hasil_pengaju']);
                $hasilPenerima = $hasilTerkunci->get((int) $validated['id_hasil_penerima']);

                abort_unless($hasilPengaju && $hasilPenerima, 404, 'Hasil kalkulasi tidak ditemukan.');

                if ((int) $hasilPengaju->id_wilayah !== $wilayahId) {
                    throw ValidationException::withMessages([
                        'id_hasil_pengaju' => 'Hasil kalkulasi pengaju bukan milik entitas aktif.',
                    ]);
                }

                if (! $this->hasilResmiTerbaru($hasilPengaju) || ! $this->hasilResmiTerbaru($hasilPenerima)) {
                    throw ValidationException::withMessages([
                        'id_hasil_penerima' => 'Permintaan hanya dapat dibuat dari hasil kalkulasi terbaru.',
                    ]);
                }

                $entitasPenerima = DB::table('entitas')
                    ->where('id_wilayah', $hasilPenerima->id_wilayah)
                    ->where('is_active', true)
                    ->first();

                if (! $entitasPenerima || (int) $entitasPenerima->id_entitas === $entitasId) {
                    throw ValidationException::withMessages([
                        'id_hasil_penerima' => 'Entitas tujuan tidak aktif atau sama dengan entitas pengaju.',
                    ]);
                }

                $statusPengaju = (string) $hasilPengaju->status_surplus_defisit;
                $statusPenerima = (string) $hasilPenerima->status_surplus_defisit;

                if (
                    ! in_array($statusPengaju, ['surplus', 'defisit'], true)
                    || $statusPenerima === $statusPengaju
                    || ! in_array($statusPenerima, ['surplus', 'defisit'], true)
                    || (int) $hasilPengaju->id_komoditas !== (int) $hasilPenerima->id_komoditas
                    || (int) $hasilPengaju->tahun !== (int) $hasilPenerima->tahun
                    || (int) $hasilPengaju->bulan !== (int) $hasilPenerima->bulan
                ) {
                    throw ValidationException::withMessages([
                        'id_hasil_penerima' => 'Hasil kalkulasi tujuan tidak cocok dengan komoditas dan periode pengaju.',
                    ]);
                }

                $satuanPengaju = $this->satuanHasil($hasilPengaju);
                $satuanPenerima = $this->satuanHasil($hasilPenerima);

                if ($satuanPengaju === null || $satuanPenerima === null || $satuanPengaju !== $satuanPenerima) {
                    throw ValidationException::withMessages([
                        'id_hasil_penerima' => 'Satuan perencanaan kedua desa belum tersedia atau belum sama; jumlah belum dapat diajukan.',
                    ]);
                }

                $pengajuSebagaiPenjual = $statusPengaju === 'surplus';
                $hasilPenjual = $pengajuSebagaiPenjual ? $hasilPengaju : $hasilPenerima;
                $hasilPembeli = $pengajuSebagaiPenjual ? $hasilPenerima : $hasilPengaju;
                $komoditasId = (int) $hasilPengaju->id_komoditas;
                $idEntitasPenjual = $pengajuSebagaiPenjual
                    ? $entitasId
                    : (int) $entitasPenerima->id_entitas;
                $idEntitasPembeli = $pengajuSebagaiPenjual
                    ? (int) $entitasPenerima->id_entitas
                    : $entitasId;

                // Tahap ini adalah pengajuan rekomendasi, bukan reservasi stok.
                // Stok fisik dapat belum tercatat karena justru menunggu
                // pemeriksaan Admin Gudang desa tujuan. Kuantitas awal memakai
                // neraca resmi; validasi dan reservasi stok dilakukan saat
                // rekomendasi disetujui/dilempar oleh Gudang.
                $stokPenjual = $this->stokPerencanaan->tersedia(
                    $idEntitasPenjual,
                    $komoditasId,
                    $satuanPengaju,
                );
                $stokDapatDijual = $this->stokPerencanaan->tersedia(
                    $idEntitasPenjual,
                    $komoditasId,
                    $satuanPengaju,
                    hanyaDapatDijual: true,
                );
                $stokPembeli = $this->stokPerencanaan->tersedia(
                    $idEntitasPembeli,
                    $komoditasId,
                    $satuanPengaju,
                );

                // Jika saldo sudah tersedia, gunakan saldo terkonversi agar
                // pengajuan tidak melebihi stok nyata. Jika saldo masih 0,
                // izinkan rekomendasi berdasarkan neraca agar notifikasi tetap
                // sampai ke Gudang untuk diverifikasi.
                $qtyPenjual = $stokPenjual > 0
                    ? $this->stokPerencanaan->jumlahTindakLanjut('surplus', (float) $hasilPenjual->selisih, $stokPenjual, $stokDapatDijual)
                    : abs((float) $hasilPenjual->selisih);
                $qtyPembeli = $stokPembeli > 0
                    ? $this->stokPerencanaan->jumlahTindakLanjut('defisit', (float) $hasilPembeli->selisih, $stokPembeli, 0)
                    : abs((float) $hasilPembeli->selisih);
                $qtyRekomendasi = min($qtyPenjual, $qtyPembeli);

                if ($qtyRekomendasi <= 0) {
                    throw ValidationException::withMessages([
                        'id_hasil_penerima' => 'Tidak ada jumlah yang dapat diajukan setelah dicocokkan dengan stok Gudang kedua entitas.',
                    ]);
                }

                $sudahAda = PermintaanAntarEntitas::query()
                    ->whereIn('status', ['terkirim', 'disetujui', 'dilempar'])
                    ->where(fn ($query) => $query
                        ->where(fn ($pair) => $pair
                            ->where('id_hasil_pengaju', $hasilPengaju->id_hasil)
                            ->where('id_hasil_penerima', $hasilPenerima->id_hasil))
                        ->orWhere(fn ($pair) => $pair
                            ->where('id_hasil_pengaju', $hasilPenerima->id_hasil)
                            ->where('id_hasil_penerima', $hasilPengaju->id_hasil)))
                    ->exists();

                if ($sudahAda) {
                    throw ValidationException::withMessages([
                        'id_hasil_penerima' => 'Permintaan untuk pasangan desa dan hasil kalkulasi ini sudah pernah dikirim.',
                    ]);
                }

            $permintaan = PermintaanAntarEntitas::query()->create([
                    'id_entitas_pengaju' => $entitasId,
                    'id_entitas_penerima' => (int) $entitasPenerima->id_entitas,
                    'id_hasil_pengaju' => $hasilPengaju->id_hasil,
                    'id_hasil_penerima' => $hasilPenerima->id_hasil,
                    'jenis_permintaan' => $pengajuSebagaiPenjual ? 'tawaran_jual' : 'permintaan_beli',
                    'nama_komoditas' => (string) $hasilPengaju->komoditas?->nama,
                    'tahun' => $hasilPengaju->tahun,
                    'bulan' => $hasilPengaju->bulan,
                    'qty_rekomendasi' => number_format($qtyRekomendasi, 4, '.', ''),
                    'satuan' => $satuanPengaju,
                    'status' => 'terkirim',
                    'id_persetujuan_pengaju' => auth()->id(),
                    'tgl_persetujuan_pengaju' => now(),
                    'created_by' => auth()->id(),
            ]);

            // Pengajuan manual dan siaran memakai jalur bisnis yang sama:
            // selalu buat PR resmi ke Gudang desa pengaju secara idempoten.
            $this->buatPermintaanPengadaanOtomatis($hasilPengaju);

            return $permintaan;
        });

        $namaPengaju = Entitas::query()->whereKey($entitasId)->value('nama_entitas') ?? 'Desa mitra';
        $namaPenerima = Entitas::query()->whereKey($permintaan->id_entitas_penerima)->value('nama_entitas') ?? 'Desa mitra';
        $jenisLabel = $permintaan->jenis_permintaan === 'tawaran_jual' ? 'tawaran jual' : 'permintaan beli';
        $qtyFormatted = rtrim(rtrim(number_format((float) $permintaan->qty_rekomendasi, 4, ',', '.'), '0'), ',');
        $this->kirimNotifikasiEntitas(
            entitasId: (int) $permintaan->id_entitas_penerima,
            kodePeran: ['admin_gudang', 'manajer'],
            notifikasi: new AppNotification(
                title: "Permintaan Antar Desa Baru: {$permintaan->nama_komoditas}",
                message: "{$namaPengaju} mengirim {$jenisLabel} {$qtyFormatted} {$permintaan->satuan} {$permintaan->nama_komoditas} ({$permintaan->bulan}/{$permintaan->tahun}).",
                url: route('gudang.pencocokan-surplus-defisit.index'),
                data: [
                    'type' => 'gudang_permintaan_masuk',
                    'id_entitas' => (int) $permintaan->id_entitas_penerima,
                    'id_permintaan_gudang' => (int) $permintaan->id_permintaan_gudang,
                ],
            ),
        );
        $this->kirimNotifikasiEntitas(
            entitasId: (int) $permintaan->id_entitas_pengaju,
            kodePeran: ['admin_gudang', 'manajer'],
            notifikasi: new AppNotification(
                title: "Permintaan Antar Desa Menunggu Persetujuan Gudang: {$permintaan->nama_komoditas}",
                message: "Perencanaan mengirim {$jenisLabel} {$qtyFormatted} {$permintaan->satuan} {$permintaan->nama_komoditas} ({$permintaan->bulan}/{$permintaan->tahun}) ke {$namaPenerima}. Menunggu persetujuan Gudang Anda dan desa mitra.",
                url: route('gudang.pencocokan-surplus-defisit.index'),
                data: [
                    'type' => 'gudang_permintaan_masuk',
                    'id_entitas' => (int) $permintaan->id_entitas_pengaju,
                    'id_permintaan_gudang' => (int) $permintaan->id_permintaan_gudang,
                ],
            ),
        );

        return redirect()->back()->with('success', 'Permintaan Gudang berhasil dikirim sebagai informasi tindak lanjut. Tidak ada stok atau transaksi yang diubah.');
    }

    /**
     * Siarkan satu kebutuhan ke seluruh desa yang mempunyai status berlawanan.
     * Masing-masing pasangan tetap menjadi permintaan terpisah agar persetujuan
     * dan audit antar-entitas tetap tercatat.
     */
    public function broadcast(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id_hasil' => ['required', 'integer', 'exists:hasil_kalkulasi,id_hasil'],
        ]);

        $wilayahId = $this->wilayahAktifId();
        $hasil = HasilKalkulasi::query()->findOrFail((int) $validated['id_hasil']);
        abort_unless((int) $hasil->id_wilayah === $wilayahId, 403, 'Hasil kalkulasi bukan milik desa aktif.');

        $statusLawan = $hasil->status_surplus_defisit === 'surplus' ? 'defisit' : 'surplus';
        $calon = HasilKalkulasi::query()
            ->where('id_wilayah', '!=', $wilayahId)
            ->where('id_komoditas', $hasil->id_komoditas)
            ->where('tahun', $hasil->tahun)
            ->where('bulan', $hasil->bulan)
            ->where('status_surplus_defisit', $statusLawan)
            ->where('status', 'disetujui')
            ->whereRaw('hasil_kalkulasi.versi = (SELECT MAX(h2.versi) FROM hasil_kalkulasi h2 WHERE h2.id_wilayah = hasil_kalkulasi.id_wilayah AND h2.id_komoditas = hasil_kalkulasi.id_komoditas AND h2.tahun = hasil_kalkulasi.tahun AND h2.bulan = hasil_kalkulasi.bulan)')
            ->whereHas('wilayah', fn ($query) => $query
                ->where('tingkat', 'desa')
                ->whereHas('entitas', fn ($entitas) => $entitas
                    ->where('is_active', true)
                    ->where('status', 'APPROVED')))
            ->orderByDesc('selisih')
            ->get();

        if ($calon->isEmpty()) {
            return redirect()->back()->with('error', 'Belum ada desa lain yang cocok untuk komoditas dan periode ini. PR belum dibuat.');
        }

        // PR dibuat setelah pasangan desa terbukti tersedia. PR hanya dibuat
        // sekali untuk hasil kalkulasi yang sama; siaran antar-desa tetap
        // dicatat terpisah sebagai kandidat pemasok.
        $prOtomatis = $this->buatPermintaanPengadaanOtomatis($hasil);

        $terkirim = 0;
        foreach ($calon as $pasangan) {
            try {
                $this->store(Request::create('/', 'POST', [
                    'id_hasil_pengaju' => $hasil->id_hasil,
                    'id_hasil_penerima' => $pasangan->id_hasil,
                ]));
                $terkirim++;
            } catch (ValidationException|NotFoundHttpException) {
                // Stok atau pasangan dapat berubah saat siaran berjalan;
                // pasangan lain tetap dicoba tanpa membatalkan seluruh siaran.
            }
        }

        return redirect()->back()->with(
            $terkirim > 0 ? 'success' : 'error',
            $terkirim > 0
                ? "PR {$prOtomatis->kode_permintaan} otomatis masuk ke Gudang dan dikirim ke {$terkirim} desa yang cocok. Gudang harus menyetujui PR terlebih dahulu."
                : 'Tidak ada desa yang dapat menerima rekomendasi pada periode ini.',
        );
    }

    private function buatPermintaanPengadaanOtomatis(HasilKalkulasi $hasil): PermintaanPengadaan
    {
        $entitasId = $this->entitasAktifId();
        $barang = Barang::query()
            ->where('id_komoditas', $hasil->id_komoditas)
            ->where('is_active', true)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('master_barang', 'id_entitas'), function ($query) use ($entitasId): void {
                $query->where(fn ($q) => $q->where('id_entitas', $entitasId)->orWhereNull('id_entitas'));
            })
            ->orderByDesc('id_barang')
            ->first();
        $gudang = Gudang::query()
            ->where('id_entitas', $entitasId)
            ->where('is_active', true)
            ->orderBy('id_gudang')
            ->first();
        $unitUsahaId = $hasil->id_unit_usaha_rekomendasi
            ?? $barang?->id_unit_usaha
            ?? UnitUsaha::where('kode_unit_usaha', 'SEMBAKO')->value('id_unit_usaha')
            ?? UnitUsaha::value('id_unit_usaha');

        if (! $barang || ! $gudang || ! $unitUsahaId) {
            throw ValidationException::withMessages([
                'id_hasil' => 'PR otomatis belum dapat dibuat karena master barang, gudang, atau unit usaha belum lengkap.',
            ]);
        }

        $existing = PermintaanPengadaan::query()
            ->where('id_entitas', $entitasId)
            ->whereHas('detail', fn ($query) => $query->where('id_hasil', $hasil->id_hasil))
            ->whereNotIn('status', ['ditolak', 'dibatalkan'])
            ->latest('id_permintaan')
            ->first();
        if ($existing) {
            return $existing;
        }

        $jumlah = abs((float) $hasil->selisih);
        if ($jumlah <= 0) {
            throw ValidationException::withMessages([
                'id_hasil' => 'Jumlah rekomendasi pengadaan tidak valid.',
            ]);
        }

        $pr = DB::transaction(function () use ($entitasId, $hasil, $barang, $gudang, $unitUsahaId, $jumlah): PermintaanPengadaan {
            $pr = PermintaanPengadaan::create([
                'id_entitas' => $entitasId,
                'kode_permintaan' => PermintaanPengadaan::generateKode($entitasId),
                'tgl_pengajuan' => now()->toDateString(),
                'id_unit_usaha' => $unitUsahaId,
                'id_gudang' => $gudang->id_gudang,
                'total_nilai' => 0,
                'status' => 'diajukan',
                'catatan' => 'PR otomatis dari rekomendasi surplus/defisit Perencanaan. Menunggu persetujuan Gudang.',
                'created_by' => auth()->id(),
            ]);
            $pr->detail()->create([
                'id_barang' => $barang->id_barang,
                'id_hasil' => $hasil->id_hasil,
                'jumlah_diminta' => $jumlah,
                'harga_perkiraan' => 0,
                'subtotal' => 0,
            ]);

            return $pr;
        });

        $penerima = Pengguna::query()
            ->where('id_entitas', $entitasId)
            ->where('is_active', true)
            ->whereHas('peran', fn ($query) => $query->whereIn('kode', ['admin_gudang', 'manajer']))
            ->get();
        $notifikasi = new AppNotification(
            title: "PR {$pr->kode_permintaan} menunggu persetujuan Gudang",
            message: 'Rekomendasi Perencanaan otomatis masuk sebagai Permintaan Pengadaan dan menunggu pemeriksaan Gudang.',
            url: route('gudang.pencocokan-surplus-defisit.index').'#permintaan-pengadaan',
            data: [
                'type' => 'permintaan_pengadaan_diajukan',
                'id_entitas' => $entitasId,
                'id_permintaan' => $pr->id_permintaan,
            ],
        );
        $penerima->each(fn (Pengguna $pengguna) => $pengguna->notify($notifikasi));

        return $pr;
    }

    public function respond(Request $request, int $id): RedirectResponse
    {
        abort_unless(
            auth()->user()?->hasPeran('admin_gudang'),
            403,
            'Hanya Admin Gudang yang dapat menyetujui atau menolak permintaan antar-desa.',
        );

        $validated = $request->validate([
            'status' => ['required', 'in:disetujui,ditolak'],
        ]);

        $entitasId = $this->entitasAktifId();
        $permintaan = DB::transaction(function () use ($id, $entitasId, $validated): PermintaanAntarEntitas {
            $permintaan = PermintaanAntarEntitas::query()
                ->where('id_permintaan_gudang', $id)
                ->where('id_entitas_penerima', $entitasId)
                ->lockForUpdate()
                ->first();

            if (! $permintaan) {
                throw new NotFoundHttpException('Permintaan tidak ditemukan untuk entitas aktif.');
            }

            if ($permintaan->status !== 'terkirim') {
                throw ValidationException::withMessages([
                    'status' => 'Permintaan ini sudah ditindaklanjuti.',
                ]);
            }

            if ($validated['status'] === 'ditolak') {
                $permintaan->update([
                    'status' => 'ditolak',
                    'id_persetujuan_penerima' => auth()->id(),
                    'tgl_persetujuan_penerima' => now(),
                ]);

                return $permintaan;
            }

            if ($permintaan->tgl_persetujuan_penerima !== null) {
                throw ValidationException::withMessages([
                    'status' => 'Entitas aktif sudah memberikan persetujuan untuk permintaan ini.',
                ]);
            }

            $permintaan->id_persetujuan_penerima = auth()->id();
            $permintaan->tgl_persetujuan_penerima = now();
            $permintaan->disetujui_penuh_pada = now();
            $permintaan->status = 'disetujui';

            $permintaan->save();

            return $permintaan;
        });

        $this->notifikasiRespond($permintaan, $entitasId);

        $pesan = match ($permintaan->status) {
            'disetujui' => 'Permintaan telah disetujui Gudang kedua entitas. Stok belum berubah; rekomendasi siap dilempar sebagai tindak lanjut.',
            'ditolak' => 'Permintaan ditolak.',
            default => 'Persetujuan Gudang Anda tersimpan. Menunggu keputusan Gudang desa mitra.',
        };

        return redirect()->back()->with('success', $pesan);
    }

    public function dispatch(Request $request, int $id): RedirectResponse
    {
        abort_unless(
            auth()->user()?->hasPeran('admin_gudang'),
            403,
            'Hanya Admin Gudang yang dapat melempar rekomendasi ke Penjualan/Pembelian.',
        );

        $entitasId = $this->entitasAktifId();
        $permintaan = null;
        $sudahDilempar = DB::transaction(function () use ($id, $entitasId, &$permintaan): bool {
            $permintaan = PermintaanAntarEntitas::query()
                ->where('id_permintaan_gudang', $id)
                ->where(fn ($query) => $query
                    ->where('id_entitas_pengaju', $entitasId)
                    ->orWhere('id_entitas_penerima', $entitasId))
                ->lockForUpdate()
                ->first();

            if (! $permintaan) {
                throw new NotFoundHttpException('Permintaan tidak ditemukan untuk entitas aktif.');
            }

            if ($permintaan->status === 'dilempar') {
                return true;
            }

            if (
                $permintaan->tgl_persetujuan_pengaju === null
                || $permintaan->tgl_persetujuan_penerima === null
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Persetujuan pengaju saat pengiriman dan keputusan penerima belum lengkap.',
                ]);
            }

            if ($permintaan->status !== 'disetujui') {
                throw ValidationException::withMessages([
                    'status' => 'Status permintaan saat ini tidak dapat dilempar.',
                ]);
            }

            $adaRekomendasi = RekomendasiSurplusDefisit::query()
                ->where('id_pengajuan_gudang', $permintaan->id_permintaan_gudang)
                ->exists();
            if (! $adaRekomendasi) {
                $hasilPengaju = HasilKalkulasi::query()->find($permintaan->id_hasil_pengaju);
                $hasilPenerima = HasilKalkulasi::query()->find($permintaan->id_hasil_penerima);
                if (
                    ! $hasilPengaju || ! $hasilPenerima
                    || ! $this->hasilResmiTerbaru($hasilPengaju)
                    || ! $this->hasilResmiTerbaru($hasilPenerima)
                ) {
                    throw ValidationException::withMessages([
                        'status' => 'Hasil kalkulasi resmi telah berubah. Buat pengajuan baru berdasarkan hasil resmi terbaru.',
                    ]);
                }
                $this->buatRekomendasiTransaksi($permintaan, $hasilPengaju, $hasilPenerima);
                $permintaan->save();
            }

            $rekomendasi = RekomendasiSurplusDefisit::query()
                ->where('id_pengajuan_gudang', $permintaan->id_permintaan_gudang)
                ->where('status', 'siap_dilempar')
                ->where('tgl_berlaku_sampai', '>', now());
            $jenisTersedia = (clone $rekomendasi)->distinct()->pluck('jenis_rekomendasi');

            if (! $jenisTersedia->contains('penjualan') || ! $jenisTersedia->contains('pembelian')) {
                throw ValidationException::withMessages([
                    'status' => 'Rekomendasi sudah kedaluwarsa atau belum lengkap. Periksa stok dan ajukan pencocokan baru.',
                ]);
            }

            $rekomendasi->update(['status' => 'menunggu']);
            $permintaan->update(['status' => 'dilempar']);

            // Pola lelang: pemenang ditetapkan setelah rekomendasi pertama
            // berhasil dibuat dan reservasi stok berhasil dilakukan. Persetujuan
            // saja belum cukup karena belum menjamin komoditas tersedia.
            PermintaanAntarEntitas::query()
                ->where('id_permintaan_gudang', '!=', $permintaan->id_permintaan_gudang)
                ->whereIn('status', ['terkirim', 'disetujui'])
                ->where(function ($query) use ($permintaan): void {
                    $query->where('id_hasil_pengaju', $permintaan->id_hasil_pengaju)
                        ->orWhere('id_hasil_penerima', $permintaan->id_hasil_pengaju)
                        ->orWhere('id_hasil_pengaju', $permintaan->id_hasil_penerima)
                        ->orWhere('id_hasil_penerima', $permintaan->id_hasil_penerima);
                })
                ->update([
                    'status' => 'ditolak',
                    'updated_at' => now(),
                ]);

            return false;
        });

        if (! $sudahDilempar && $permintaan) {
            $this->notifikasiDispatch($permintaan);
        }

        $pesan = $sudahDilempar
            ? 'Rekomendasi sudah pernah dilempar; tidak ada transaksi yang dibuat.'
            : 'Rekomendasi berhasil dilempar ke daftar Penjualan dan Pembelian. Transaksi tetap dipilih dan disimpan oleh masing-masing modul.';

        return redirect()->back()->with('success', $pesan);
    }

    private function hasilResmiTerbaru(HasilKalkulasi $hasil): bool
    {
        if ($hasil->status !== 'disetujui') {
            return false;
        }

        $versiTerbaru = HasilKalkulasi::query()
            ->where('id_wilayah', $hasil->id_wilayah)
            ->where('id_komoditas', $hasil->id_komoditas)
            ->where('tahun', $hasil->tahun)
            ->where('bulan', $hasil->bulan)
            ->where('status', 'disetujui')
            ->max('versi');

        return (int) $hasil->versi === (int) $versiTerbaru;
    }

    private function satuanHasil(HasilKalkulasi $hasil): ?string
    {
        $satuan = KebutuhanKomoditas::query()
            ->where('id_wilayah', $hasil->id_wilayah)
            ->where('id_komoditas', $hasil->id_komoditas)
            ->where('tahun', $hasil->tahun)
            ->where('bulan', $hasil->bulan)
            ->pluck('satuan')
            ->map(fn ($value): string => strtoupper(trim((string) $value)))->unique();

        if ($satuan->count() === 1) {
            return $satuan->first();
        }

        // Hasil kalkulasi dapat sudah tersedia dari sinkronisasi/seed lama,
        // sementara snapshot kebutuhan desa tujuan belum dibuat. Gunakan
        // satuan standar komoditas sebagai fallback resmi agar pengajuan tidak
        // hanya berhasil untuk komoditas yang sudah memiliki snapshot lokal.
        if ($satuan->isEmpty()) {
            $satuanStandar = DB::table('standar_kebutuhan_komoditas')
                ->where('id_komoditas', $hasil->id_komoditas)
                ->orderByDesc('berlaku_mulai')
                ->value('satuan');

            return $satuanStandar ? strtoupper(trim((string) $satuanStandar)) : null;
        }

        return null;
    }

    /** Siapkan rekomendasi Penjualan dan Pembelian saat permintaan yang disetujui dilempar. */
    private function buatRekomendasiTransaksi(
        PermintaanAntarEntitas $permintaan,
        HasilKalkulasi $hasilPengaju,
        HasilKalkulasi $hasilPenerima,
    ): void {
        $pengajuMenjual = $permintaan->jenis_permintaan === 'tawaran_jual';
        $idPenjual = $pengajuMenjual
            ? (int) $permintaan->id_entitas_pengaju
            : (int) $permintaan->id_entitas_penerima;
        $idPembeli = $pengajuMenjual
            ? (int) $permintaan->id_entitas_penerima
            : (int) $permintaan->id_entitas_pengaju;
        $hasilPenjual = $pengajuMenjual ? $hasilPengaju : $hasilPenerima;
        $satuan = $this->satuanHasil($hasilPenjual);
        $adaMasterSatuan = $satuan !== null
            && DB::table('satuan')
                ->whereRaw('UPPER(TRIM(kode_satuan)) = ?', [$satuan])
                ->exists();

        if (! $adaMasterSatuan) {
            throw ValidationException::withMessages([
                'status' => 'Satuan perencanaan belum terhubung ke master satuan; rekomendasi belum dapat diteruskan.',
            ]);
        }

        $pihakPenjual = $this->idPihakEntitasMitra($idPenjual, $idPembeli);
        $pihakPembeli = $this->idPihakEntitasMitra($idPembeli, $idPenjual);
        if (! $pihakPenjual || ! $pihakPembeli) {
            throw ValidationException::withMessages([
                'status' => 'Data rekanan antardesa belum lengkap di kedua entitas; rekomendasi belum dapat diteruskan.',
            ]);
        }

        $idGudangPenjual = DB::table('gudang')
            ->where('id_entitas', $idPenjual)
            ->where('is_active', true)
            ->orderBy('id_gudang')
            ->value('id_gudang');
        $idGudangPembeli = DB::table('gudang')
            ->where('id_entitas', $idPembeli)
            ->where('is_active', true)
            ->orderBy('id_gudang')
            ->value('id_gudang');

        if (! $idGudangPenjual || ! $idGudangPembeli) {
            throw ValidationException::withMessages([
                'status' => 'Kedua entitas harus memiliki gudang aktif sebelum stok dapat direservasi.',
            ]);
        }

        $batchTersedia = DB::table('stok_batch')
            ->select('id_gudang', 'id_barang')
            ->selectRaw('SUM(qty_on_hand) as qty_batch_belum_kedaluwarsa')
            ->where('qty_on_hand', '>', 0)
            ->where(fn ($query) => $query->whereNull('tanggal_kedaluwarsa')
                ->orWhereDate('tanggal_kedaluwarsa', '>=', now()->toDateString()))
            ->groupBy('id_gudang', 'id_barang');

        $konversiPerencanaan = DB::table('konversi_satuan as k')
            ->join('satuan as s', 's.id', '=', 'k.id_satuan')
            ->whereRaw('UPPER(TRIM(s.kode_satuan)) = ?', [$satuan])
            ->where('k.faktor_ke_dasar', '>', 0)
            ->groupBy('k.id_barang')
            ->select('k.id_barang')
            ->selectRaw('MIN(k.faktor_ke_dasar) as faktor_ke_dasar');

        $faktor = 'CASE WHEN UPPER(TRIM(satuan_dasar.kode_satuan)) = ? THEN 1 ELSE NULLIF(konversi.faktor_ke_dasar, 0) END';
        $qtyLayak = 'CASE WHEN gudang.id_gudang IS NULL THEN 0 '
            .'WHEN COALESCE(pengaturan_penjual.lacak_batch, 0) = 1 '
            .'THEN COALESCE(batch.qty_batch_belum_kedaluwarsa, 0) '
            .'ELSE COALESCE(stok.qty_on_hand, 0) END';

        $barangTersedia = DB::table('master_barang as barang')
            ->join('barang_per_koperasi as pengaturan_penjual', function ($join) use ($idPenjual): void {
                $join->on('pengaturan_penjual.id_barang', '=', 'barang.id_barang')
                    ->where('pengaturan_penjual.id_entitas', $idPenjual)
                    ->where('pengaturan_penjual.is_dijual', true)
                    ->where('pengaturan_penjual.harga_jual_standar', '>', 0);
            })
            ->join('barang_per_koperasi as pengaturan_pembeli', function ($join) use ($idPembeli): void {
                $join->on('pengaturan_pembeli.id_barang', '=', 'barang.id_barang')
                    ->where('pengaturan_pembeli.id_entitas', $idPembeli);
            })
            ->join('satuan as satuan_dasar', 'satuan_dasar.id', '=', 'barang.id_satuan_dasar')
            ->leftJoinSub($konversiPerencanaan, 'konversi', function ($join): void {
                $join->on('konversi.id_barang', '=', 'barang.id_barang');
            })
            ->leftJoin('stok', 'stok.id_barang', '=', 'barang.id_barang')
            ->join('gudang', function ($join) use ($idPenjual): void {
                $join->on('gudang.id_gudang', '=', 'stok.id_gudang')
                    ->where('gudang.id_entitas', $idPenjual)
                    ->where('gudang.is_active', true);
            })
            ->leftJoinSub($batchTersedia, 'batch', function ($join): void {
                $join->on('batch.id_gudang', '=', 'stok.id_gudang')
                    ->on('batch.id_barang', '=', 'stok.id_barang');
            })
            ->where('barang.is_active', true)
            ->where('barang.id_komoditas', $hasilPenjual->id_komoditas)
            ->where('gudang.is_active', true)
            ->where(fn ($query) => $query
                ->whereRaw('UPPER(TRIM(satuan_dasar.kode_satuan)) = ?', [$satuan])
                ->orWhere('konversi.faktor_ke_dasar', '>', 0))
            ->groupBy(
                'barang.id_barang', 'barang.nama_barang', 'barang.id_unit_usaha',
                'barang.id_satuan_dasar', 'satuan_dasar.kode_satuan', 'pengaturan_penjual.harga_jual_standar',
                'pengaturan_penjual.lacak_batch', 'konversi.faktor_ke_dasar', 'gudang.id_gudang',
            )
            ->select([
                'gudang.id_gudang', 'barang.id_barang', 'barang.nama_barang', 'barang.id_unit_usaha',
                'barang.id_satuan_dasar', 'pengaturan_penjual.harga_jual_standar',
                'pengaturan_penjual.lacak_batch',
            ])
            ->selectRaw($faktor.' as faktor_ke_dasar', [$satuan])
            ->selectRaw(
                'SUM(GREATEST(('.$qtyLayak.') - COALESCE(stok.qty_reserved, 0), 0) / '
                .$faktor.') as qty_tersedia_satuan_perencanaan',
                [$satuan],
            )
            ->orderBy('barang.id_barang')
            ->orderBy('gudang.id_gudang')
            ->get();

        $sisa = (float) $permintaan->qty_rekomendasi;
        $jumlahDialokasikan = 0.0;
        $alokasiPerBarang = [];
        $berlakuSampai = Carbon::parse($permintaan->disetujui_penuh_pada)->addHours(48);

        if (RekomendasiSurplusDefisit::query()
            ->where('id_pengajuan_gudang', $permintaan->id_permintaan_gudang)
            ->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Rekomendasi untuk permintaan ini sudah tersedia; periksa statusnya sebelum melanjutkan.',
            ]);
        }

        foreach ($barangTersedia as $barang) {
            if ($sisa <= 0.00005) {
                break;
            }

            $stok = DB::table('stok')
                ->where('id_gudang', $barang->id_gudang)
                ->where('id_barang', $barang->id_barang)
                ->lockForUpdate()
                ->first();

            if (! $stok) {
                continue;
            }

            $qtyLayak = (float) $stok->qty_on_hand;
            if ((bool) $barang->lacak_batch) {
                $qtyLayak = (float) DB::table('stok_batch')
                    ->where('id_gudang', $barang->id_gudang)
                    ->where('id_barang', $barang->id_barang)
                    ->where('qty_on_hand', '>', 0)
                    ->where(fn ($query) => $query->whereNull('tanggal_kedaluwarsa')
                        ->orWhereDate('tanggal_kedaluwarsa', '>=', now()->toDateString()))
                    ->sum('qty_on_hand');
            }

            $qtyTersediaDasar = max(0, $qtyLayak - (float) $stok->qty_reserved);
            $faktorKeDasar = (float) $barang->faktor_ke_dasar;
            $qtyTersediaPerencanaan = $faktorKeDasar > 0
                ? $qtyTersediaDasar / $faktorKeDasar
                : 0;
            $qtyItem = min($sisa, $qtyTersediaPerencanaan);
            $qtyItem = (float) number_format($qtyItem, 4, '.', '');
            if ($qtyItem <= 0) {
                continue;
            }

            $hargaStandar = (float) $barang->harga_jual_standar;
            $qtySatuanDasar = (float) bcmul(
                number_format($qtyItem, 4, '.', ''),
                number_format($faktorKeDasar, 6, '.', ''),
                4,
            );
            if ($hargaStandar <= 0 || ! $barang->id_unit_usaha) {
                continue;
            }

            DB::table('stok')
                ->where('id_gudang', $barang->id_gudang)
                ->where('id_barang', $barang->id_barang)
                ->update([
                    'qty_reserved' => bcadd((string) $stok->qty_reserved, (string) $qtySatuanDasar, 4),
                    'updated_at' => now(),
                ]);

            $alokasiPerBarang[$barang->id_barang]['barang'] = $barang;
            $alokasiPerBarang[$barang->id_barang]['jumlah_dasar'] =
                ($alokasiPerBarang[$barang->id_barang]['jumlah_dasar'] ?? 0.0) + $qtySatuanDasar;
            $alokasiPerBarang[$barang->id_barang]['alokasi'][] = [
                'id_gudang' => (int) $barang->id_gudang,
                'qty_dasar' => $qtySatuanDasar,
            ];
            $sisa -= $qtyItem;
            $jumlahDialokasikan += $qtyItem;
        }

        if ($jumlahDialokasikan <= 0.00005) {
            throw ValidationException::withMessages([
                'status' => 'Tidak ada stok layak yang dapat dialokasikan. Periksa stok, barang jual, harga standar, dan pengaturan kedua entitas.',
            ]);
        }

        foreach ($alokasiPerBarang as $idBarang => $alokasiBarang) {
            $barang = $alokasiBarang['barang'];
            foreach ($alokasiBarang['alokasi'] as $alokasi) {
                $this->simpanRekomendasi(
                    $permintaan,
                    $idPenjual,
                    $idPembeli,
                    (int) $idBarang,
                    (int) $alokasi['id_gudang'],
                    (string) $barang->nama_barang,
                    (int) $barang->id_satuan_dasar,
                    (float) $alokasi['qty_dasar'],
                    (float) $barang->harga_jual_standar,
                    (int) $barang->id_unit_usaha,
                    $berlakuSampai,
                    'penjualan',
                    $pihakPenjual,
                );
            }

            $this->simpanRekomendasi(
                $permintaan,
                $idPenjual,
                $idPembeli,
                (int) $idBarang,
                (int) $idGudangPembeli,
                (string) $barang->nama_barang,
                (int) $barang->id_satuan_dasar,
                (float) $alokasiBarang['jumlah_dasar'],
                (float) $barang->harga_jual_standar,
                (int) $barang->id_unit_usaha,
                $berlakuSampai,
                'pembelian',
                $pihakPembeli,
            );
        }

        $permintaan->qty_dialokasikan = number_format($jumlahDialokasikan, 4, '.', '');
    }

    private function simpanRekomendasi(
        PermintaanAntarEntitas $permintaan,
        int $idPenjual,
        int $idPembeli,
        int $idBarang,
        int $idGudang,
        string $namaBarang,
        int $idSatuan,
        float $qtyDasar,
        float $hargaStandar,
        int $idUnitUsaha,
        Carbon $berlakuSampai,
        string $jenis,
        int $idPihakMitra,
    ): void {
        RekomendasiSurplusDefisit::query()->firstOrCreate(
            [
                'id_pengajuan_gudang' => $permintaan->id_permintaan_gudang,
                'jenis_rekomendasi' => $jenis,
                'id_barang' => $idBarang,
                'id_gudang' => $idGudang,
            ],
            [
                'id_entitas_asal' => $idPenjual,
                'id_entitas_tujuan' => $idPembeli,
                'id_pihak_mitra' => $idPihakMitra,
                'id_barang' => $idBarang,
                'nama_barang' => $namaBarang,
                'id_satuan' => $idSatuan,
                'qty_disetujui' => number_format($qtyDasar, 4, '.', ''),
                'harga_satuan_kesepakatan' => number_format($hargaStandar, 2, '.', ''),
                'id_unit_usaha' => $idUnitUsaha,
                'tgl_berlaku_sampai' => $berlakuSampai,
                'status' => 'siap_dilempar',
            ],
        );
    }

    private function idPihakEntitasMitra(int $idEntitas, int $idMitra): ?int
    {
        $id = DB::table('master_pihak')
            ->where('id_entitas', $idEntitas)
            ->where('id_entitas_mitra', $idMitra)
            ->where('jenis_pihak', 'entitas_lain')
            ->where('is_active', true)
            ->value('id_pihak');

        return $id === null ? null : (int) $id;
    }

    private function notifikasiRespond(PermintaanAntarEntitas $permintaan, int $entitasAktifId): void
    {
        $entitasLawanId = (int) $permintaan->id_entitas_pengaju === $entitasAktifId
            ? (int) $permintaan->id_entitas_penerima
            : (int) $permintaan->id_entitas_pengaju;

        $namaAktif = Entitas::query()->whereKey($entitasAktifId)->value('nama_entitas') ?? 'Desa mitra';
        $qtyFormatted = rtrim(rtrim(number_format((float) $permintaan->qty_rekomendasi, 4, ',', '.'), '0'), ',');

        if ($permintaan->status === 'ditolak') {
            $this->kirimNotifikasiEntitas(
                entitasId: $entitasLawanId,
                kodePeran: ['admin_gudang', 'manajer'],
                notifikasi: new AppNotification(
                    title: "Permintaan Antar Desa Ditolak: {$permintaan->nama_komoditas}",
                    message: "{$namaAktif} menolak pencocokan {$permintaan->nama_komoditas} ({$qtyFormatted} {$permintaan->satuan}).",
                    url: route('gudang.pencocokan-surplus-defisit.index'),
                    data: [
                        'type' => 'gudang_permintaan_ditolak',
                        'id_entitas' => $entitasLawanId,
                        'id_permintaan_gudang' => (int) $permintaan->id_permintaan_gudang,
                    ],
                ),
            );

            return;
        }

        if ($permintaan->status === 'disetujui') {
            $this->kirimNotifikasiEntitas(
                entitasId: $entitasLawanId,
                kodePeran: ['admin_gudang', 'manajer'],
                notifikasi: new AppNotification(
                    title: "Permintaan Antar Desa Disetujui Penuh: {$permintaan->nama_komoditas}",
                    message: "Entitas penerima menyetujui permintaan {$permintaan->nama_komoditas} ({$qtyFormatted} {$permintaan->satuan}). Stok belum berubah; permintaan siap ditindaklanjuti.",
                    url: route('gudang.pencocokan-surplus-defisit.index'),
                    data: [
                        'type' => 'gudang_permintaan_disetujui',
                        'id_entitas' => $entitasLawanId,
                        'id_permintaan_gudang' => (int) $permintaan->id_permintaan_gudang,
                    ],
                ),
            );

            return;
        }

        $this->kirimNotifikasiEntitas(
            entitasId: $entitasLawanId,
            kodePeran: ['admin_gudang', 'manajer'],
            notifikasi: new AppNotification(
                title: "Menunggu Persetujuan Anda: {$permintaan->nama_komoditas}",
                message: "{$namaAktif} memperbarui permintaan {$permintaan->nama_komoditas} ({$qtyFormatted} {$permintaan->satuan}).",
                url: route('gudang.pencocokan-surplus-defisit.index'),
                data: [
                    'type' => 'gudang_permintaan_menunggu_persetujuan',
                    'id_entitas' => $entitasLawanId,
                    'id_permintaan_gudang' => (int) $permintaan->id_permintaan_gudang,
                ],
            ),
        );
    }

    private function notifikasiDispatch(PermintaanAntarEntitas $permintaan): void
    {
        $pengajuMenjual = $permintaan->jenis_permintaan === 'tawaran_jual';
        $idPenjual = $pengajuMenjual ? (int) $permintaan->id_entitas_pengaju : (int) $permintaan->id_entitas_penerima;
        $idPembeli = $pengajuMenjual ? (int) $permintaan->id_entitas_penerima : (int) $permintaan->id_entitas_pengaju;
        $qtyFormatted = rtrim(rtrim(number_format((float) $permintaan->qty_rekomendasi, 4, ',', '.'), '0'), ',');

        $this->kirimNotifikasiEntitas(
            entitasId: $idPenjual,
            kodePeran: ['kasir', 'manajer'],
            notifikasi: new AppNotification(
                title: "Rekomendasi Penjualan Antar Desa: {$permintaan->nama_komoditas}",
                message: "Rekomendasi penjualan {$qtyFormatted} {$permintaan->satuan} {$permintaan->nama_komoditas} sudah masuk ke daftar antrean Penjualan.",
                url: route('penjualan.penjualan.index'),
                data: [
                    'type' => 'gudang_rekomendasi_dilempar',
                    'arah' => 'penjualan',
                    'id_entitas' => $idPenjual,
                    'id_permintaan_gudang' => (int) $permintaan->id_permintaan_gudang,
                ],
            ),
        );

        $this->kirimNotifikasiEntitas(
            entitasId: $idPembeli,
            kodePeran: ['pembelian', 'admin_gudang', 'manajer'],
            notifikasi: new AppNotification(
                title: "Rekomendasi Pembelian Antar Desa: {$permintaan->nama_komoditas}",
                message: "Rekomendasi pembelian {$qtyFormatted} {$permintaan->satuan} {$permintaan->nama_komoditas} sudah masuk ke daftar antrean Pembelian.",
                url: route('pembelian.pembelian.index'),
                data: [
                    'type' => 'gudang_rekomendasi_dilempar',
                    'arah' => 'pembelian',
                    'id_entitas' => $idPembeli,
                    'id_permintaan_gudang' => (int) $permintaan->id_permintaan_gudang,
                ],
            ),
        );
    }

    private function isPersetujuanAdminGudang(?int $idPengguna, int $idEntitas): bool
    {
        if (! $idPengguna || $idEntitas <= 0) {
            return false;
        }

        return DB::table('pengguna_peran')
            ->join('peran', 'peran.id_peran', '=', 'pengguna_peran.id_peran')
            ->join('pengguna', 'pengguna.id', '=', 'pengguna_peran.id_pengguna')
            ->where('pengguna.id', $idPengguna)
            ->where('pengguna.id_entitas', $idEntitas)
            ->where('peran.kode', 'admin_gudang')
            ->exists();
    }

    private function kirimNotifikasiEntitas(int $entitasId, array $kodePeran, AppNotification $notifikasi): void
    {
        $penerima = Pengguna::query()
            ->where('id_entitas', $entitasId)
            ->where('is_active', true)
            ->whereHas('peran', fn ($query) => $query->whereIn('kode', $kodePeran))
            ->get();

        $penerima->each(fn (Pengguna $pengguna) => $pengguna->notify($notifikasi));
    }

}
