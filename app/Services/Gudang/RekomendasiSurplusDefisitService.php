<?php

namespace App\Services\Gudang;

use App\Models\Gudang\PermintaanAntarEntitas;
use App\Models\Gudang\RekomendasiSurplusDefisit;
use App\Models\Master\Barang;
use App\Models\Master\Gudang;
use App\Models\Master\Pihak;
use App\Models\Pembelian\Pembelian;
use App\Models\Pendataan\PotensiProduksiPetani;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class RekomendasiSurplusDefisitService
{
    /**
     * Memverifikasi penawaran siap beli milik warga/petani lokal pada entitas tertentu.
     * Qty dan harga disimpan dalam satuan dasar barang; tidak mengambil dari estimasi_volume_panen
     * maupun stok_konsinyasi.
     */
    public function verifikasiPotensiWarga(
        int $idEntitas,
        int $idPotensiPetani,
        int $idBarang,
        int $idSatuan,
        string $qtySiapBeli,
        string $hargaDisetujui,
        ?int $diverifikasiOleh = null,
    ): PotensiProduksiPetani {
        if ($idEntitas < 1 || $idPotensiPetani < 1 || $idBarang < 1 || $idSatuan < 1) {
            throw new InvalidArgumentException('Parameter verifikasi potensi warga harus valid.');
        }
        if (bccomp($qtySiapBeli, '0', 4) <= 0) {
            throw new InvalidArgumentException('Jumlah siap beli harus lebih besar dari nol.');
        }
        if (bccomp($hargaDisetujui, '0', 2) <= 0) {
            throw new InvalidArgumentException('Harga disetujui harus lebih besar dari nol.');
        }

        return DB::transaction(function () use (
            $idEntitas,
            $idPotensiPetani,
            $idBarang,
            $idSatuan,
            $qtySiapBeli,
            $hargaDisetujui,
            $diverifikasiOleh,
        ): PotensiProduksiPetani {
            $potensi = PotensiProduksiPetani::query()
                ->with('petani')
                ->whereKey($idPotensiPetani)
                ->lockForUpdate()
                ->firstOrFail();

            if (bccomp((string) ($potensi->qty_reserved ?? '0'), '0', 4) > 0) {
                throw new RuntimeException('Potensi warga sedang memiliki reservasi aktif. Lepaskan reservasi sebelum verifikasi ulang.');
            }

            $idPihak = (int) ($potensi->petani?->id_pihak ?? 0);
            if ($idPihak < 1) {
                throw new RuntimeException('Data petani belum terhubung ke master_pihak.');
            }

            $pihakValid = Pihak::query()
                ->where('id_pihak', $idPihak)
                ->where('id_entitas', $idEntitas)
                ->whereIn('jenis_pihak', ['warga', 'petani'])
                ->where('is_active', true)
                ->exists();

            if (! $pihakValid) {
                throw new RuntimeException('Pemasok warga/petani tidak aktif atau bukan milik entitas pembeli.');
            }

            $barang = Barang::with(['satuanDasar', 'konversiSatuan.satuan'])
                ->where('id_barang', $idBarang)
                ->where('is_active', true)
                ->first();

            if (! $barang || ! $barang->id_unit_usaha) {
                throw new RuntimeException('Barang tidak aktif atau belum terhubung ke unit usaha.');
            }

            $this->pastikanMemilikiKonversiKg($barang);

            $faktorKeDasar = $this->faktorKeSatuanDasar($barang, $idSatuan);
            $qtyDasar = bcmul($qtySiapBeli, $faktorKeDasar, 4);
            $hargaDasar = bcdiv($hargaDisetujui, $faktorKeDasar, 2);

            if (bccomp($qtyDasar, '0', 4) <= 0 || bccomp($hargaDasar, '0', 2) <= 0) {
                throw new RuntimeException('Hasil konversi qty atau harga ke satuan dasar harus lebih besar dari nol.');
            }

            $potensi->update([
                'id_barang' => (int) $barang->id_barang,
                'id_satuan' => (int) $barang->id_satuan_dasar,
                'qty_siap_beli' => $qtyDasar,
                'qty_reserved' => '0.0000',
                'harga_disetujui' => $hargaDasar,
                'status_verifikasi' => 'terverifikasi',
                'diverifikasi_oleh' => $diverifikasiOleh,
                'diverifikasi_pada' => now(),
            ]);

            return $potensi->fresh();
        });
    }

    /**
     * Menerbitkan rekomendasi pembelian dari warga/petani lokal yang sudah diverifikasi Gudang.
     * Tidak menyentuh tabel stok milik sendiri maupun stok_konsinyasi, dan tidak membuat PO otomatis.
     */
    public function buatRekomendasiWargaLokal(
        int $idEntitasTujuan,
        int $idPotensiPetani,
        int $idGudang,
        string $qtyDasar,
        CarbonInterface $tglBerlakuSampai,
        ?int $idPengajuanGudang = null,
        string $sumberPengajuan = 'verifikasi_warga',
    ): RekomendasiSurplusDefisit {
        if ($idEntitasTujuan < 1 || $idPotensiPetani < 1 || $idGudang < 1) {
            throw new InvalidArgumentException('Entitas tujuan, potensi warga, dan gudang tujuan harus valid.');
        }
        if (bccomp($qtyDasar, '0', 4) <= 0) {
            throw new InvalidArgumentException('Qty rekomendasi harus lebih besar dari nol.');
        }
        if ($tglBerlakuSampai->lessThanOrEqualTo(now())) {
            throw new InvalidArgumentException('Masa berlaku rekomendasi harus lebih besar dari waktu sekarang.');
        }
        if (! in_array($sumberPengajuan, ['verifikasi_warga', 'permintaan_pengadaan'], true)) {
            throw new InvalidArgumentException('Sumber pengajuan warga lokal tidak valid.');
        }

        return DB::transaction(function () use (
            $idEntitasTujuan,
            $idPotensiPetani,
            $idGudang,
            $qtyDasar,
            $tglBerlakuSampai,
            $idPengajuanGudang,
            $sumberPengajuan,
        ): RekomendasiSurplusDefisit {
            $potensi = PotensiProduksiPetani::query()
                ->with('petani')
                ->whereKey($idPotensiPetani)
                ->lockForUpdate()
                ->firstOrFail();

            if ($potensi->status_verifikasi !== 'terverifikasi') {
                throw new RuntimeException('Data potensi warga belum diverifikasi Gudang.');
            }
            if ($potensi->qty_siap_beli === null || bccomp((string) $potensi->qty_siap_beli, '0', 4) <= 0) {
                throw new RuntimeException('Jumlah siap beli warga belum tersedia atau tidak valid.');
            }
            if ($potensi->harga_disetujui === null || bccomp((string) $potensi->harga_disetujui, '0', 2) <= 0) {
                throw new RuntimeException('Harga disetujui warga belum tersedia atau tidak valid.');
            }
            if (! $potensi->id_barang || ! $potensi->id_satuan) {
                throw new RuntimeException('Potensi warga belum terhubung ke barang dan satuan baku.');
            }

            $idPihak = (int) ($potensi->petani?->id_pihak ?? 0);
            $pihak = Pihak::query()
                ->where('id_pihak', $idPihak)
                ->where('id_entitas', $idEntitasTujuan)
                ->whereIn('jenis_pihak', ['warga', 'petani'])
                ->where('is_active', true)
                ->first();

            if (! $pihak) {
                throw new RuntimeException('Pemasok warga/petani tidak aktif atau bukan milik entitas pembeli.');
            }

            $gudang = Gudang::query()
                ->where('id_gudang', $idGudang)
                ->where('id_entitas', $idEntitasTujuan)
                ->where('is_active', true)
                ->first();

            if (! $gudang) {
                throw new RuntimeException('Gudang tujuan tidak aktif atau bukan milik entitas pembeli.');
            }

            $barang = Barang::with(['satuanDasar', 'konversiSatuan.satuan'])
                ->where('id_barang', $potensi->id_barang)
                ->where('is_active', true)
                ->first();

            if (! $barang || ! $barang->id_unit_usaha) {
                throw new RuntimeException('Barang pada potensi warga tidak aktif atau belum memiliki unit usaha.');
            }

            $this->pastikanMemilikiKonversiKg($barang);

            $duplikatAktif = RekomendasiSurplusDefisit::query()
                ->where('jenis_rekomendasi', 'pembelian')
                ->where('sumber_rekomendasi', 'warga_lokal')
                ->where('id_entitas_tujuan', $idEntitasTujuan)
                ->where('id_potensi_petani', $potensi->id)
                ->where('id_pihak_mitra', $pihak->id_pihak)
                ->where('status', 'menunggu')
                ->where('tgl_berlaku_sampai', '>', now())
                ->exists();

            if ($duplikatAktif) {
                throw new RuntimeException('Rekomendasi warga lokal aktif untuk potensi dan pemasok ini sudah ada.');
            }

            $qtySiapBeli = (string) $potensi->qty_siap_beli;
            $qtyReserved = (string) ($potensi->qty_reserved ?? '0');
            $qtyTersedia = bcsub($qtySiapBeli, $qtyReserved, 4);

            if (bccomp($qtyTersedia, $qtyDasar, 4) < 0) {
                throw new RuntimeException("Jumlah siap beli warga tidak mencukupi. Tersedia {$qtyTersedia}, diminta {$qtyDasar}.");
            }

            $potensi->update([
                'qty_reserved' => bcadd($qtyReserved, $qtyDasar, 4),
            ]);

            return RekomendasiSurplusDefisit::query()->create([
                'id_pengajuan_gudang' => $idPengajuanGudang,
                'sumber_pengajuan' => $sumberPengajuan,
                'id_gudang' => (int) $gudang->id_gudang,
                'jenis_rekomendasi' => 'pembelian',
                'sumber_rekomendasi' => 'warga_lokal',
                'id_entitas_asal' => null,
                'id_entitas_tujuan' => $idEntitasTujuan,
                'id_pihak_mitra' => (int) $pihak->id_pihak,
                'id_potensi_petani' => (int) $potensi->id,
                'id_barang' => (int) $barang->id_barang,
                'nama_barang' => (string) $barang->nama_barang,
                'id_satuan' => (int) $barang->id_satuan_dasar,
                'qty_disetujui' => $qtyDasar,
                'harga_satuan_kesepakatan' => (string) $potensi->harga_disetujui,
                'id_unit_usaha' => (int) $barang->id_unit_usaha,
                'tgl_berlaku_sampai' => $tglBerlakuSampai,
                'status' => 'menunggu',
            ]);
        });
    }

    /**
     * Membatalkan rekomendasi warga_lokal yang masih 'menunggu' secara idempoten.
     * Melepas qty_reserved tanpa mengurangi qty_siap_beli.
     */
    public function batalkanRekomendasiWarga(int $idEntitasTujuan, int $idRekomendasi): void
    {
        DB::transaction(function () use ($idEntitasTujuan, $idRekomendasi): void {
            $rekomendasi = RekomendasiSurplusDefisit::query()
                ->where('id_rekomendasi', $idRekomendasi)
                ->where('jenis_rekomendasi', 'pembelian')
                ->where('sumber_rekomendasi', 'warga_lokal')
                ->where('id_entitas_tujuan', $idEntitasTujuan)
                ->lockForUpdate()
                ->firstOrFail();

            if ($rekomendasi->status === 'dibatalkan') {
                return;
            }

            if ($rekomendasi->status !== 'menunggu') {
                throw new RuntimeException("Rekomendasi berstatus '{$rekomendasi->status}' tidak dapat dibatalkan dari antrean menunggu.");
            }

            if ($rekomendasi->id_potensi_petani) {
                $potensi = PotensiProduksiPetani::query()
                    ->whereKey($rekomendasi->id_potensi_petani)
                    ->lockForUpdate()
                    ->first();

                if ($potensi) {
                    $qtyReservedBaru = bcsub(
                        (string) ($potensi->qty_reserved ?? '0'),
                        (string) $rekomendasi->qty_disetujui,
                        4,
                    );
                    $potensi->update([
                        'qty_reserved' => bccomp($qtyReservedBaru, '0', 4) < 0 ? '0.0000' : $qtyReservedBaru,
                    ]);
                }
            }

            $rekomendasi->update(['status' => 'dibatalkan']);
        });
    }

    /**
     * Memulihkan qty_siap_beli warga_lokal secara idempoten saat PO draft/disetujui dibatalkan.
     * Tidak menyentuh rekomendasi desa_lain.
     */
    public function pulihkanDariPembelianDibatalkan(Pembelian $pembelian): int
    {
        if (! $pembelian->getKey()) {
            return 0;
        }

        return DB::transaction(function () use ($pembelian): int {
            $rekomendasiList = RekomendasiSurplusDefisit::query()
                ->where('jenis_rekomendasi', 'pembelian')
                ->where('sumber_rekomendasi', 'warga_lokal')
                ->where('id_entitas_tujuan', (int) $pembelian->id_entitas)
                ->where('id_transaksi_terbentuk', (int) $pembelian->getKey())
                ->orderBy('id_rekomendasi')
                ->lockForUpdate()
                ->get();

            $dipulihkan = 0;

            foreach ($rekomendasiList as $rekomendasi) {
                if ($rekomendasi->status === 'dibatalkan') {
                    continue;
                }

                if ($rekomendasi->status !== 'diproses') {
                    continue;
                }

                if ($rekomendasi->id_potensi_petani) {
                    $potensi = PotensiProduksiPetani::query()
                        ->whereKey($rekomendasi->id_potensi_petani)
                        ->lockForUpdate()
                        ->first();

                    if ($potensi) {
                        $qtySiapBeliBaru = bcadd(
                            (string) ($potensi->qty_siap_beli ?? '0'),
                            (string) $rekomendasi->qty_disetujui,
                            4,
                        );
                        $potensi->update([
                            'qty_siap_beli' => $qtySiapBeliBaru,
                        ]);
                    }
                }

                $rekomendasi->update(['status' => 'dibatalkan']);
                $dipulihkan++;
            }

            return $dipulihkan;
        });
    }

    public function lepaskanReservasiKedaluwarsa(): int
    {
        return DB::transaction(function (): int {
            $reservasiKedaluwarsa = RekomendasiSurplusDefisit::query()
                ->where('jenis_rekomendasi', 'penjualan')
                ->whereIn('status', ['siap_dilempar', 'menunggu'])
                ->where('tgl_berlaku_sampai', '<=', now())
                ->orderBy('id_rekomendasi')
                ->lockForUpdate()
                ->get();

            foreach ($reservasiKedaluwarsa as $reservasi) {
                $stok = DB::table('stok')
                    ->where('id_gudang', $reservasi->id_gudang)
                    ->where('id_barang', $reservasi->id_barang)
                    ->lockForUpdate()
                    ->first();

                if ($stok) {
                    $qtyReserved = bcsub(
                        (string) $stok->qty_reserved,
                        (string) $reservasi->qty_disetujui,
                        4,
                    );

                    DB::table('stok')
                        ->where('id_gudang', $reservasi->id_gudang)
                        ->where('id_barang', $reservasi->id_barang)
                        ->update([
                            'qty_reserved' => bccomp($qtyReserved, '0', 4) < 0 ? '0' : $qtyReserved,
                            'updated_at' => now(),
                        ]);
                }

                RekomendasiSurplusDefisit::query()
                    ->where('id_pengajuan_gudang', $reservasi->id_pengajuan_gudang)
                    ->where('id_barang', $reservasi->id_barang)
                    ->whereIn('status', ['siap_dilempar', 'menunggu'])
                    ->update(['status' => 'kadaluarsa']);

                PermintaanAntarEntitas::query()
                    ->where('id_permintaan_gudang', $reservasi->id_pengajuan_gudang)
                    ->whereIn('status', ['disetujui', 'dilempar'])
                    ->update(['status' => 'kadaluarsa']);
            }

            $reservasiWargaKedaluwarsa = RekomendasiSurplusDefisit::query()
                ->where('jenis_rekomendasi', 'pembelian')
                ->where('sumber_rekomendasi', 'warga_lokal')
                ->where('status', 'menunggu')
                ->where('tgl_berlaku_sampai', '<=', now())
                ->orderBy('id_rekomendasi')
                ->lockForUpdate()
                ->get();

            foreach ($reservasiWargaKedaluwarsa as $reservasiWarga) {
                if ($reservasiWarga->id_potensi_petani) {
                    $potensi = PotensiProduksiPetani::query()
                        ->whereKey($reservasiWarga->id_potensi_petani)
                        ->lockForUpdate()
                        ->first();

                    if ($potensi) {
                        $qtyReservedBaru = bcsub(
                            (string) ($potensi->qty_reserved ?? '0'),
                            (string) $reservasiWarga->qty_disetujui,
                            4,
                        );
                        $potensi->update([
                            'qty_reserved' => bccomp($qtyReservedBaru, '0', 4) < 0 ? '0.0000' : $qtyReservedBaru,
                        ]);
                    }
                }

                $reservasiWarga->update(['status' => 'kadaluarsa']);
            }

            return $reservasiKedaluwarsa->count() + $reservasiWargaKedaluwarsa->count();
        });
    }

    private function pastikanMemilikiKonversiKg(Barang $barang): void
    {
        if (strtoupper($barang->satuanDasar?->kode_satuan ?? '') === 'KG') {
            return;
        }

        $punyaKg = $barang->konversiSatuan->contains(
            fn ($item): bool => strtoupper($item->satuan?->kode_satuan ?? '') === 'KG'
                && (float) $item->faktor_ke_dasar > 0,
        );

        if (! $punyaKg) {
            throw new RuntimeException("Barang {$barang->nama_barang} belum memiliki konversi satuan KG.");
        }
    }

    private function faktorKeSatuanDasar(Barang $barang, int $idSatuan): string
    {
        if ((int) $barang->id_satuan_dasar === $idSatuan) {
            return '1.000000';
        }

        $conversion = $barang->konversiSatuan->first(
            fn ($item): bool => (int) $item->id_satuan === $idSatuan
                && (float) $item->faktor_ke_dasar > 0,
        );

        if (! $conversion) {
            throw new RuntimeException('Satuan yang dipilih tidak cocok dengan satuan dasar maupun konversi barang.');
        }

        return number_format((float) $conversion->faktor_ke_dasar, 6, '.', '');
    }
}
