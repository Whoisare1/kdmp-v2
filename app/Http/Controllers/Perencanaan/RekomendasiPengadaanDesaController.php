<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Concerns\ResolvesWilayahAktif;
use App\Http\Controllers\Controller;
use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\PermintaanPengadaan;
use App\Models\Perencanaan\RekomendasiPengadaanDesa;
use App\Models\Master\Gudang;
use App\Models\Pengguna;
use App\Notifications\AppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class RekomendasiPengadaanDesaController extends Controller
{
    use ResolvesWilayahAktif;

    public function store(Request $request): RedirectResponse
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->hasPeran('manajer') || $user->hasPeran('admin_gudang')),
            403,
            'Pengajuan rekomendasi hanya dapat dilakukan Manajer atau Admin Gudang.'
        );

        $multiSend = is_array($request->input('id_hasil_surplus'));
        $rules = [
            'id_hasil_defisit' => ['required', 'integer', 'exists:hasil_kalkulasi,id_hasil'],
            'id_hasil_surplus' => $multiSend
                ? ['required', 'array', 'min:1', 'max:3']
                : ['required', 'integer', 'exists:hasil_kalkulasi,id_hasil'],
        ];
        if ($multiSend) {
            $rules['id_hasil_surplus.*'] = ['required', 'integer', 'distinct', 'exists:hasil_kalkulasi,id_hasil'];
        }
        $validated = $request->validate($rules);
        $idEntitasAktif = $this->entitasAktifId();
        $idWilayah = $this->wilayahAktifId();
        $pengajuId = (int) auth()->id();
        $pasangan = $multiSend
            ? collect($validated['id_hasil_surplus'])
                ->map(fn ($id): array => ['defisit' => (int) $validated['id_hasil_defisit'], 'surplus' => (int) $id])
                ->all()
            : [['defisit' => (int) $validated['id_hasil_defisit'], 'surplus' => (int) $validated['id_hasil_surplus']]];

        $defisit = DB::transaction(function () use ($pasangan, $multiSend, $idEntitasAktif, $idWilayah, $pengajuId): HasilKalkulasi {
            $idHasilPasangan = collect($pasangan)
                ->flatMap(fn (array $pair): array => [$pair['defisit'], $pair['surplus']])
                ->unique()
                ->sort()
                ->values();
            $hasilTerkunci = HasilKalkulasi::query()
                ->with(['komoditas', 'wilayah'])
                ->whereIn('id_hasil', $idHasilPasangan)
                ->orderBy('id_hasil')
                ->lockForUpdate()
                ->get()
                ->keyBy('id_hasil');
            $hasilDefisitPertama = null;
            foreach ($pasangan as $pair) {
                $hasilDefisit = $hasilTerkunci->get($pair['defisit']);
                $hasilSurplus = $hasilTerkunci->get($pair['surplus']);
                abort_unless($hasilDefisit && $hasilSurplus, 404, 'Hasil kalkulasi tidak ditemukan.');
                abort_unless(
                    $this->hasilTerbaruDenganStatus($hasilDefisit, 'defisit'),
                    422,
                    'Hasil defisit bukan kalkulasi terbaru. Muat ulang rekomendasi.'
                );
                abort_unless(
                    $multiSend
                        ? (int) $hasilDefisit->id_wilayah === $idWilayah
                        : (int) $hasilDefisit->id_wilayah === $idWilayah || (int) $hasilSurplus->id_wilayah === $idWilayah,
                    403,
                    'Rekomendasi harus melibatkan hasil kalkulasi dari desa aktif Anda.'
                );
                abort_unless(
                    $this->pasanganSurplusCocok($hasilDefisit, $hasilSurplus),
                    422,
                    'Salah satu desa bukan pasangan surplus terbaru pada periode yang sama. Muat ulang rekomendasi.'
                );

                $sudahAda = RekomendasiPengadaanDesa::query()
                    ->where('id_hasil_defisit', $hasilDefisit->id_hasil)
                    ->where('id_hasil_surplus', $hasilSurplus->id_hasil)
                    ->whereIn('status', ['diajukan', 'disetujui'])
                    ->exists();
                abort_if($sudahAda, 409, 'Salah satu pasangan desa dan komoditas ini sudah direkomendasikan atau disetujui.');

                $rekomendasi = RekomendasiPengadaanDesa::create([
                    'id_hasil_defisit' => $hasilDefisit->id_hasil,
                    'id_hasil_surplus' => $hasilSurplus->id_hasil,
                    'id_pengaju' => $pengajuId,
                    'status' => 'diajukan',
                ]);
                $idEntitasSurplus = DB::table('entitas')
                    ->where('id_wilayah', $hasilSurplus->id_wilayah)
                    ->where('is_active', true)
                    ->where('status', 'APPROVED')
                    ->value('id_entitas');
                if ($idEntitasSurplus && (int) $idEntitasSurplus !== $idEntitasAktif) {
                    Pengguna::query()
                        ->where('id_entitas', $idEntitasSurplus)
                        ->where('is_active', true)
                        ->whereHas('peran', fn ($query) => $query->whereIn('kode', ['manajer', 'admin_gudang']))
                        ->get()
                        ->each(fn (Pengguna $penerima) => $penerima->notify(new AppNotification(
                            title: 'Permintaan rekomendasi masuk',
                            message: 'Desa '.$hasilDefisit->wilayah?->nama.' meminta komoditas '.$hasilDefisit->komoditas?->nama.'.',
                            url: $penerima->hasPeran('admin_gudang')
                                ? route('gudang.rekomendasi-pengadaan.index')
                                : route('perencanaan.rekomendasi-pengadaan.index'),
                            data: ['type' => 'rekomendasi_pengadaan', 'id_rekomendasi' => $rekomendasi->id_rekomendasi],
                        )));
                }
                $hasilDefisitPertama ??= $hasilDefisit;
            }

            return $hasilDefisitPertama;
        });

        $route = $user->hasPeran('admin_gudang')
            ? 'gudang.rekomendasi-pengadaan.kirim'
            : 'perencanaan.rekomendasi-pengadaan.index';

        return redirect()->route($route)
            ->with('status', "Rekomendasi {$defisit->komoditas?->nama} berhasil dikirim ke ".count($pasangan).' desa.');
    }

    public function inbox(Request $request): View
    {
        $this->authorizeAdminGudang();
        $idWilayahAktif = $this->wilayahAktifId();
        $filterStatus = $request->query('status'); // null = semua
        $items = RekomendasiPengadaanDesa::query()
            ->with([
                'hasilDefisit.komoditas',
                'hasilDefisit.wilayah',
                'hasilSurplus.wilayah',
                'pengaju',
                'pemutus',
            ])
            ->where(function ($query) use ($idWilayahAktif): void {
                $query->whereHas('hasilSurplus', fn ($q) => $q->where('id_wilayah', $idWilayahAktif))
                    ->orWhereHas('hasilDefisit', fn ($q) => $q->where('id_wilayah', $idWilayahAktif));
            })
            ->when($filterStatus, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("CASE WHEN status = 'diajukan' THEN 0 ELSE 1 END")
            ->latest('id_rekomendasi')
            ->paginate(20);

        return view('gudang.rekomendasi-pengadaan.index', [
            'items' => $items,
            'filterStatus' => $filterStatus,
            'idWilayahAktif' => $idWilayahAktif,
        ]);
    }

    public function setujui(int|string $id): RedirectResponse
    {
        $item = $this->rekomendasiUntukDitinjau($id);
        $this->pastikanBerhakMenyetujui($item);
        abort_unless($item->status === 'diajukan', 409, 'Rekomendasi ini sudah diproses.');
        abort_unless(
            $this->hasilTerbaruDenganStatus($item->hasilDefisit, 'defisit')
                && $this->pasanganSurplusCocok($item->hasilDefisit, $item->hasilSurplus),
            409,
            'Hasil kalkulasi telah berubah. Rekomendasi perlu diperiksa ulang.'
        );

        $pr = DB::transaction(function () use ($item): PermintaanPengadaan {
            $hasilDefisit = HasilKalkulasi::query()
                ->whereKey($item->id_hasil_defisit)
                ->lockForUpdate()
                ->firstOrFail();
            $hasilSurplus = HasilKalkulasi::query()
                ->whereKey($item->id_hasil_surplus)
                ->lockForUpdate()
                ->firstOrFail();
            $terpilih = RekomendasiPengadaanDesa::query()
                ->whereKey($item->id_rekomendasi)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($terpilih->status === 'diajukan', 409, 'Rekomendasi ini sudah diproses.');
            abort_unless(
                $this->hasilTerbaruDenganStatus($hasilDefisit, 'defisit')
                    && $this->pasanganSurplusCocok($hasilDefisit, $hasilSurplus),
                409,
                'Hasil kalkulasi telah berubah. Rekomendasi perlu diperiksa ulang.'
            );

            $terpilih->update([
                'status' => 'disetujui',
                'diputuskan_oleh' => auth()->id(),
                'diputuskan_pada' => now(),
            ]);

            $permintaan = $this->buatPrMenungguGudang($terpilih, $hasilDefisit, $hasilSurplus);

            // Tutup rekomendasi lain untuk defisit yang sama
            RekomendasiPengadaanDesa::query()
                ->where('id_hasil_defisit', $terpilih->id_hasil_defisit)
                ->where('id_rekomendasi', '!=', $terpilih->id_rekomendasi)
                ->where('status', 'diajukan')
                ->update([
                    'status' => 'ditolak',
                    'diputuskan_oleh' => auth()->id(),
                    'diputuskan_pada' => now(),
                    'catatan_penyetuju' => 'Ditutup otomatis karena rekomendasi desa lain telah disetujui lebih dahulu.',
                ]);

            return $permintaan;
        });

        $this->notifikasiGudang($pr);
        $this->beriNotifikasi($item->id_pengaju, new AppNotification(
            title: 'Rekomendasi disetujui',
            message: 'Desa '.$item->hasilSurplus?->wilayah?->nama
                .' menyetujui rekomendasi Anda. PR '.$pr->kode_permintaan.' menunggu verifikasi Gudang.',
            url: $this->urlRekomendasiUntuk($item->id_pengaju),
            data: ['type' => 'rekomendasi_pengadaan', 'id_rekomendasi' => $item->id_rekomendasi],
        ));

        return back()->with('status', 'Rekomendasi disetujui. Alternatif lain ditutup otomatis dan PR dikirim ke antrean verifikasi Gudang.');
    }

    public function tolak(Request $request, int|string $id): RedirectResponse
    {
        $this->authorizeAdminGudang();
        $validated = $request->validate([
            'catatan_penyetuju' => ['nullable', 'string', 'max:1000'],
        ]);
        $item = $this->rekomendasiUntukDitinjau($id);
        $this->pastikanBerhakMenyetujui($item);
        abort_unless($item->status === 'diajukan', 409, 'Rekomendasi ini sudah diproses.');

        $item->update([
            'status' => 'ditolak',
            'diputuskan_oleh' => auth()->id(),
            'diputuskan_pada' => now(),
            'catatan_penyetuju' => $validated['catatan_penyetuju'] ?? null,
        ]);

        return back()->with('status', 'Rekomendasi ditolak. Tidak ada PR atau transaksi yang dibuat.');
    }

    private function authorizeAdminGudang(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->hasPeran('admin_gudang')),
            403,
            'Akses hanya untuk Admin Gudang.'
        );
    }

    private function rekomendasiUntukDitinjau(int|string $id): RekomendasiPengadaanDesa
    {
        return RekomendasiPengadaanDesa::query()
            ->with(['hasilDefisit.komoditas', 'hasilDefisit.wilayah', 'hasilSurplus.wilayah'])
            ->whereKey($id)
            ->firstOrFail();
    }

    private function pastikanBerhakMenyetujui(RekomendasiPengadaanDesa $item): void
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->hasPeran('admin_gudang') || $user->hasPeran('manajer')),
            403,
            'Akses hanya untuk desa surplus penerima atau Admin Gudang terkait.'
        );
        abort_if((int) $item->id_pengaju === (int) $user->id, 403, 'Pengaju tidak dapat menyetujui rekomendasinya sendiri.');

        $wilayahAktif = $this->wilayahAktifId();
        abort_unless(
            (int) $wilayahAktif === (int) $item->hasilSurplus?->id_wilayah,
            403,
            'Hanya desa surplus penerima yang dapat memutuskan rekomendasi ini.'
        );
    }

    private function beriNotifikasi(int $idPengguna, AppNotification $notification): void
    {
        Pengguna::query()->whereKey($idPengguna)->first()?->notify($notification);
    }

    private function urlRekomendasiUntuk(int $idPengguna): string
    {
        $pengguna = Pengguna::query()->find($idPengguna);

        return $pengguna?->hasPeran('admin_gudang')
            ? route('gudang.rekomendasi-pengadaan.index')
            : route('perencanaan.rekomendasi-pengadaan.index');
    }

    private function hasilTerbaruDenganStatus(HasilKalkulasi $hasil, string $status): bool
    {
        $versiTerbaru = HasilKalkulasi::query()
            ->where('id_wilayah', $hasil->id_wilayah)
            ->where('id_komoditas', $hasil->id_komoditas)
            ->where('tahun', $hasil->tahun)
            ->where('bulan', $hasil->bulan)
            ->max('versi');

        return (int) $hasil->versi === (int) $versiTerbaru
            && $hasil->status === 'resmi'
            && $hasil->status_surplus_defisit === $status;
    }

    private function buatPrMenungguGudang(
        RekomendasiPengadaanDesa $rekomendasi,
        HasilKalkulasi $hasilDefisit,
        HasilKalkulasi $hasilSurplus,
    ): PermintaanPengadaan {
        $idEntitasPembeli = (int) DB::table('entitas')
            ->where('id_wilayah', $hasilDefisit->id_wilayah)
            ->where('is_active', true)
            ->where('status', 'APPROVED')
            ->value('id_entitas');
        abort_unless($idEntitasPembeli > 0, 422, 'Entitas desa defisit tidak ditemukan.');

        $gudang = Gudang::query()
            ->where('id_entitas', $idEntitasPembeli)
            ->where('is_active', true)
            ->orderBy('id_gudang')
            ->first();
        abort_unless($gudang, 422, 'Desa defisit belum memiliki gudang aktif untuk verifikasi PR.');

        $barangQuery = DB::table('master_barang')
            ->where('id_komoditas', $hasilDefisit->id_komoditas)
            ->where('is_active', true);
        if (Schema::hasColumn('master_barang', 'id_entitas')) {
            $barangQuery->where(fn ($query) => $query
                ->where('id_entitas', $idEntitasPembeli)
                ->orWhereNull('id_entitas'))
                ->orderByRaw('CASE WHEN id_entitas = ? THEN 0 ELSE 1 END', [$idEntitasPembeli]);
        }
        $barang = $barangQuery->orderBy('id_barang')->first();
        abort_unless($barang, 422, 'Master barang untuk komoditas ini belum tersedia di desa defisit.');

        $idUnitUsaha = (int) ($hasilDefisit->id_unit_usaha_rekomendasi ?: $barang->id_unit_usaha);
        abort_unless($idUnitUsaha > 0, 422, 'Unit usaha barang untuk PR belum tersedia.');
        $jumlah = abs((float) $hasilDefisit->selisih);
        abort_unless($jumlah > 0, 422, 'Jumlah defisit tidak valid untuk membuat PR.');

        $pr = PermintaanPengadaan::create([
            'id_entitas' => $idEntitasPembeli,
            'kode_permintaan' => PermintaanPengadaan::generateKode($idEntitasPembeli),
            'tgl_pengajuan' => now()->toDateString(),
            'id_unit_usaha' => $idUnitUsaha,
            'id_gudang' => $gudang->id_gudang,
            'id_rekomendasi' => $rekomendasi->id_rekomendasi,
            'total_nilai' => 0,
            'status' => 'diajukan',
            'catatan' => 'Menunggu verifikasi Gudang setelah Desa '
                .($hasilSurplus->wilayah?->nama ?? 'surplus')
                .' menerima rekomendasi #'.$rekomendasi->id_rekomendasi.'.',
            'created_by' => auth()->id(),
        ]);
        $pr->detail()->create([
            'id_barang' => $barang->id_barang,
            'id_hasil' => $hasilDefisit->id_hasil,
            'jumlah_diminta' => $jumlah,
            'harga_perkiraan' => 0,
            'subtotal' => 0,
        ]);

        return $pr;
    }

    private function notifikasiGudang(PermintaanPengadaan $item): void
    {
        Pengguna::query()
            ->where('id_entitas', $item->id_entitas)
            ->where('is_active', true)
            ->whereHas('peran', fn ($query) => $query->where('kode', 'admin_gudang'))
            ->get()
            ->each(fn (Pengguna $pengguna) => $pengguna->notify(new AppNotification(
                title: 'PR rekomendasi menunggu verifikasi',
                message: "PR {$item->kode_permintaan} menunggu pemeriksaan stok Gudang.",
                url: route('gudang.permintaan-pengadaan.show', $item->id_permintaan),
                data: ['type' => 'verifikasi_pr', 'id_permintaan' => $item->id_permintaan],
            )));
    }

    private function pasanganSurplusCocok(HasilKalkulasi $defisit, HasilKalkulasi $surplus): bool
    {
        return (int) $surplus->id_wilayah !== (int) $defisit->id_wilayah
            && DB::table('entitas')
                ->join('wilayah', 'wilayah.id', '=', 'entitas.id_wilayah')
                ->where('entitas.id_wilayah', $surplus->id_wilayah)
                ->where('wilayah.tingkat', 'desa')
                ->where('entitas.is_active', true)
                ->where('entitas.status', 'APPROVED')
                ->exists()
            && (int) $surplus->id_komoditas === (int) $defisit->id_komoditas
            && (int) $surplus->tahun === (int) $defisit->tahun
            && (int) $surplus->bulan === (int) $defisit->bulan
            && $this->hasilTerbaruDenganStatus($surplus, 'surplus');
    }
}
