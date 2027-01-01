<?php

namespace App\Services\Gudang;

use App\Models\Gudang\RekomendasiSurplusDefisit;
use App\Models\Master\Barang;
use App\Models\Master\Gudang;
use App\Models\Master\Pihak;
use App\Models\Pembelian\Pembelian;
use App\Models\Pendataan\PotensiProduksiPetani;
use App\Models\Tenant\Entitas as TenantEntitas;
use App\Services\Pembelian\PurchaseRecommendation;
use App\Services\Pembelian\PurchaseRecommendationProvider;
use App\Services\Pembelian\PurchaseSupplierCandidate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class GudangPurchaseRecommendationProvider implements PurchaseRecommendationProvider
{
    public function pendingForEntity(int $idEntitas): Collection
    {
        if ($idEntitas < 1) {
            throw new InvalidArgumentException('Entitas tujuan rekomendasi harus valid.');
        }

        $rows = RekomendasiSurplusDefisit::query()
            ->where('jenis_rekomendasi', 'pembelian')
            ->where('id_entitas_tujuan', $idEntitas)
            ->where('status', 'menunggu')
            ->where('tgl_berlaku_sampai', '>', now())
            ->orderBy('id_rekomendasi')
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $barangs = Barang::with(['satuanDasar', 'konversiSatuan.satuan', 'unitUsaha'])
            ->where('is_active', true)
            ->whereIn('id_barang', $rows->pluck('id_barang')->unique())
            ->get()
            ->keyBy('id_barang');
        $gudangs = Gudang::query()
            ->where('id_entitas', $idEntitas)
            ->where('is_active', true)
            ->whereIn('id_gudang', $rows->pluck('id_gudang')->unique())
            ->get()
            ->keyBy('id_gudang');
        $pihaks = Pihak::query()
            ->where('id_entitas', $idEntitas)
            ->whereIn('jenis_pihak', ['entitas_lain', 'warga', 'petani'])
            ->where('is_active', true)
            ->whereIn('id_pihak', $rows->pluck('id_pihak_mitra')->unique())
            ->get()
            ->keyBy('id_pihak');
        $entitasAsal = TenantEntitas::query()
            ->whereIn('id_entitas', $rows->pluck('id_entitas_asal')->filter()->unique())
            ->get()
            ->keyBy('id_entitas');
        $potensiWarga = PotensiProduksiPetani::with('petani')
            ->whereIn('id', $rows->pluck('id_potensi_petani')->filter()->unique())
            ->get()
            ->keyBy('id');

        return $rows->map(function (RekomendasiSurplusDefisit $row) use ($barangs, $gudangs, $pihaks, $entitasAsal, $potensiWarga, $idEntitas): PurchaseRecommendation {
            $barang = $barangs->get($row->id_barang);
            $gudang = $gudangs->get($row->id_gudang);
            $pihak = $pihaks->get($row->id_pihak_mitra);
            $sumber = $row->sumber_rekomendasi ?: 'desa_lain';

            if (! $barang || ! $gudang || ! $pihak) {
                throw new RuntimeException("Rekomendasi Gudang {$row->id_rekomendasi} memiliki barang, gudang, atau pemasok yang tidak tersedia.");
            }
            if ((int) $barang->id_unit_usaha !== (int) $row->id_unit_usaha || ! $barang->unitUsaha) {
                throw new RuntimeException("Unit usaha barang pada rekomendasi Gudang {$row->id_rekomendasi} tidak cocok.");
            }

            [$idSatuanKg, $faktorKeDasarKg] = $this->kgConversion($barang, (int) $row->id_rekomendasi);
            $quantityKg = round((float) $row->qty_disetujui / $faktorKeDasarKg, 4);
            $pricePerKg = round((float) $row->harga_satuan_kesepakatan * $faktorKeDasarKg, 2);

            if ($sumber === 'warga_lokal') {
                if ($row->id_entitas_asal !== null) {
                    throw new RuntimeException("Rekomendasi warga lokal {$row->id_rekomendasi} tidak boleh memiliki id_entitas_asal.");
                }
                if (! in_array($pihak->jenis_pihak, ['warga', 'petani'], true)) {
                    throw new RuntimeException("Pemasok rekomendasi warga lokal {$row->id_rekomendasi} harus bertipe warga atau petani.");
                }

                $potensi = $potensiWarga->get($row->id_potensi_petani);
                if (! $potensi || $potensi->status_verifikasi !== 'terverifikasi') {
                    throw new RuntimeException("Potensi warga pada rekomendasi {$row->id_rekomendasi} belum terverifikasi.");
                }
                if ((int) ($potensi->petani?->id_pihak ?? 0) !== (int) $pihak->id_pihak) {
                    throw new RuntimeException("Pemasok rekomendasi warga lokal {$row->id_rekomendasi} tidak cocok dengan data petani.");
                }
                if ((int) $potensi->id_barang !== (int) $row->id_barang) {
                    throw new RuntimeException("Barang pada potensi warga rekomendasi {$row->id_rekomendasi} tidak cocok.");
                }
                if ($potensi->qty_siap_beli === null || (float) $potensi->qty_siap_beli <= 0
                    || $potensi->harga_disetujui === null || (float) $potensi->harga_disetujui <= 0) {
                    throw new RuntimeException("Jumlah siap beli dan harga disetujui pada rekomendasi warga lokal {$row->id_rekomendasi} belum valid.");
                }

                $candidate = new PurchaseSupplierCandidate(
                    $pihak,
                    'warga_lokal',
                    (string) $pihak->nama,
                    $quantityKg,
                    'KG',
                    $pricePerKg,
                );

                return new PurchaseRecommendation(
                    (string) $row->id_rekomendasi,
                    $idEntitas,
                    "RW-{$row->id_rekomendasi}",
                    $row->id_pengajuan_gudang ?? $row->id_rekomendasi,
                    $barang,
                    $idSatuanKg,
                    $quantityKg,
                    $barang->unitUsaha,
                    $gudang,
                    collect([$candidate]),
                );
            }

            $asal = $entitasAsal->get($row->id_entitas_asal);
            if (! $asal || $pihak->jenis_pihak !== 'entitas_lain') {
                throw new RuntimeException("Rekomendasi Gudang {$row->id_rekomendasi} memiliki entitas asal atau pemasok desa mitra yang tidak tersedia.");
            }
            if ((int) $pihak->id_entitas_mitra !== (int) $row->id_entitas_asal) {
                throw new RuntimeException("Pemasok rekomendasi Gudang {$row->id_rekomendasi} tidak cocok dengan entitas asal.");
            }

            $candidate = new PurchaseSupplierCandidate(
                $pihak,
                'desa_lain',
                (string) $asal->nama_entitas,
                $quantityKg,
                'KG',
                $pricePerKg,
            );

            return new PurchaseRecommendation(
                (string) $row->id_rekomendasi,
                $idEntitas,
                "RSD-{$row->id_pengajuan_gudang}-{$row->id_rekomendasi}",
                (int) $row->id_pengajuan_gudang,
                $barang,
                $idSatuanKg,
                $quantityKg,
                $barang->unitUsaha,
                $gudang,
                collect([$candidate]),
            );
        })->values();
    }

    public function markProcessed(int $idEntitas, string $recommendationId, Pembelian $pembelian): void
    {
        $idRekomendasi = filter_var($recommendationId, FILTER_VALIDATE_INT);
        if ($idEntitas < 1 || $idRekomendasi === false || $idRekomendasi < 1) {
            throw new InvalidArgumentException('Entitas dan ID rekomendasi harus valid.');
        }
        if ((int) $pembelian->id_entitas !== $idEntitas || ! $pembelian->getKey()) {
            throw new InvalidArgumentException('Pembelian harus memiliki ID dan milik entitas tujuan rekomendasi.');
        }

        DB::transaction(function () use ($idEntitas, $idRekomendasi, $pembelian): void {
            $row = RekomendasiSurplusDefisit::query()
                ->where('id_rekomendasi', $idRekomendasi)
                ->where('jenis_rekomendasi', 'pembelian')
                ->where('id_entitas_tujuan', $idEntitas)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $row->status === 'diproses'
                && (int) $row->id_transaksi_terbentuk === (int) $pembelian->getKey()
            ) {
                return;
            }

            if ($row->status !== 'menunggu' || now()->greaterThanOrEqualTo($row->tgl_berlaku_sampai)) {
                throw new RuntimeException('Rekomendasi Gudang tidak lagi menunggu transaksi atau sudah kedaluwarsa.');
            }

            if (($row->sumber_rekomendasi ?: 'desa_lain') === 'warga_lokal') {
                if (! $row->id_potensi_petani) {
                    throw new RuntimeException('Rekomendasi warga lokal tidak memiliki referensi potensi petani.');
                }

                $potensi = PotensiProduksiPetani::query()
                    ->whereKey($row->id_potensi_petani)
                    ->lockForUpdate()
                    ->firstOrFail();

                $qty = (string) $row->qty_disetujui;
                $qtySiapBeli = (string) ($potensi->qty_siap_beli ?? '0');
                $qtyReserved = (string) ($potensi->qty_reserved ?? '0');

                if (bccomp($qtyReserved, $qty, 4) < 0) {
                    throw new RuntimeException('Reservasi potensi warga tidak mencukupi untuk memproses rekomendasi ini.');
                }
                if (bccomp($qtySiapBeli, $qty, 4) < 0) {
                    throw new RuntimeException('Jumlah siap beli potensi warga tidak mencukupi untuk memproses rekomendasi ini.');
                }

                $potensi->update([
                    'qty_siap_beli' => bcsub($qtySiapBeli, $qty, 4),
                    'qty_reserved' => bcsub($qtyReserved, $qty, 4),
                ]);
            }

            $row->update([
                'status' => 'diproses',
                'id_transaksi_terbentuk' => (int) $pembelian->getKey(),
            ]);
        });
    }

    /**
     * @return array{int, float}
     */
    private function kgConversion(Barang $barang, int $idRekomendasi): array
    {
        if (strtoupper($barang->satuanDasar?->kode_satuan ?? '') === 'KG') {
            return [(int) $barang->id_satuan_dasar, 1.0];
        }

        $conversion = $barang->konversiSatuan->first(
            fn ($item) => strtoupper($item->satuan?->kode_satuan ?? '') === 'KG'
                && (float) $item->faktor_ke_dasar > 0,
        );

        if (! $conversion) {
            throw new RuntimeException("Barang pada rekomendasi Gudang {$idRekomendasi} tidak memiliki konversi KG.");
        }

        return [(int) $conversion->id_satuan, (float) $conversion->faktor_ke_dasar];
    }
}
