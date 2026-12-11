<?php

namespace App\Services\Perencanaan;

use App\Models\Perencanaan\RekomendasiPengadaanDesa;
use Illuminate\Support\Facades\DB;

class DraftPembelianDariRekomendasiService
{
    public function buat(RekomendasiPengadaanDesa $rekomendasi): int
    {
        $hasilDefisit = $rekomendasi->hasilDefisit()->with(['komoditas', 'wilayah'])->first();
        $hasilSurplus = $rekomendasi->hasilSurplus()->with(['wilayah'])->first();
        abort_unless($hasilDefisit && $hasilSurplus, 500, 'Data tidak lengkap.');

        $idEntitasPembeli = (int) DB::table('entitas')->where('id_wilayah', $hasilDefisit->id_wilayah)->where('is_active', true)->where('status', 'APPROVED')->value('id_entitas');
        $idEntitasPenjual = (int) DB::table('entitas')->where('id_wilayah', $hasilSurplus->id_wilayah)->where('is_active', true)->where('status', 'APPROVED')->value('id_entitas');
        abort_unless($idEntitasPembeli && $idEntitasPenjual, 500, 'Entitas tidak ditemukan.');

        $pihak = DB::table('master_pihak')->where('id_entitas', $idEntitasPembeli)->where('jenis_pihak', 'entitas_lain')->where('id_entitas_mitra', $idEntitasPenjual)->first();
        if (! $pihak) {
            $idPihak = DB::table('master_pihak')->insertGetId(['id_entitas' => $idEntitasPembeli, 'jenis_pihak' => 'entitas_lain', 'id_entitas_mitra' => $idEntitasPenjual, 'nama' => $hasilSurplus->wilayah?->nama ?? "Desa id:{$idEntitasPenjual}", 'is_anggota' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $idPihak = $pihak->id_pihak;
        }

        $idGudang = (int) DB::table('gudang')->where('id_entitas', $idEntitasPembeli)->value('id_gudang');
        abort_unless($idGudang, 500, 'Gudang tidak ditemukan.');

        $barang = DB::table('master_barang')->where('id_komoditas', $hasilDefisit->id_komoditas)->where('id_entitas', $idEntitasPembeli)->where('is_active', 1)->first();
        $qty = abs((float) $hasilDefisit->selisih);
        $idSatuan = (int) DB::table('satuan')->where('id_entitas', $idEntitasPembeli)->where('kode_satuan', 'KG')->value('id');
        $hargaEstimasi = $barang ? (float) (DB::table('barang_per_koperasi')->where('id_entitas', $idEntitasPembeli)->where('id_barang', $barang->id_barang)->value('harga_jual_standar') ?? 0) : 0;
        $subtotal = $qty * $hargaEstimasi;

        $prefix = 'PBL-' . now()->format('Ym') . '-';
        $last = DB::table('pembelian')->where('id_entitas', $idEntitasPembeli)->where('kode_pembelian', 'like', $prefix . '%')->orderByDesc('kode_pembelian')->value('kode_pembelian');
        $seq = $last && preg_match('/-(\d+)$/', $last, $m) ? ((int) $m[1]) + 1 : 1;
        $kodePembelian = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        return DB::transaction(function () use ($idEntitasPembeli, $kodePembelian, $idPihak, $idGudang, $barang, $idSatuan, $qty, $hargaEstimasi, $subtotal, $rekomendasi, $hasilDefisit): int {
            $idPembelian = DB::table('pembelian')->insertGetId(['id_entitas' => $idEntitasPembeli, 'kode_pembelian' => $kodePembelian, 'sumber_pembelian' => 'rekomendasi_desa', 'id_pihak' => $idPihak, 'id_unit_usaha' => 1, 'id_gudang' => $idGudang, 'tanggal_transaksi' => now()->toDateString(), 'jenis_pembayaran' => 'transfer', 'tgl_jatuh_tempo' => now()->addDays(14)->toDateString(), 'total_pembelian' => $subtotal, 'diskon' => 0, 'status' => 'draft', 'status_posting' => 'F', 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);

            if ($barang && $idSatuan) {
                DB::table('detail_pembelian')->insert(['id_pembelian' => $idPembelian, 'id_barang' => $barang->id_barang, 'id_satuan_input' => $idSatuan, 'qty_input' => $qty, 'faktor_konversi' => 1.0, 'qty_dasar' => $qty, 'harga_satuan_input' => $hargaEstimasi, 'subtotal' => $subtotal]);
            }

            DB::table('rekomendasi_pengadaan_desa')->where('id_rekomendasi', $rekomendasi->id_rekomendasi)->update(['catatan_penyetuju' => "Draft pembelian dibuat: {$kodePembelian} | Komoditas: ".($hasilDefisit->komoditas?->nama ?? 'unknown')." | Qty: {$qty} KG"]);

            return $idPembelian;
        });
    }
}
