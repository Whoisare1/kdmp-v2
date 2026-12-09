<?php

namespace App\Services\Perencanaan;

use App\Models\Perencanaan\HasilKalkulasi;
use App\Models\Perencanaan\RekomendasiPengadaanDesa;
use Illuminate\Support\Facades\DB;

/**
 * Menyiapkan draft pembelian di tabel `pembelian` + `detail_pembelian`
 * jika dipanggil secara eksplisit; persetujuan rekomendasi tidak memanggil layanan ini.
 *
 * Draft ini berstatus "draft" — tidak mengubah stok, tidak memposting jurnal.
 * Proses lanjutan (approve, GRN, posting) tetap dilakukan manual oleh modul Pembelian.
 */
class DraftPembelianDariRekomendasiService
{
    /**
     * Buat draft pembelian untuk desa DEFISIT (pembeli) yang membeli dari desa SURPLUS (penjual).
     *
     * Desa defisit = pengaju rekomendasi
     * Desa surplus = yang menyetujui
     *
     * @return int id_pembelian yang baru dibuat
     */
    public function buat(RekomendasiPengadaanDesa $rekomendasi): int
    {
        $hasilDefisit = $rekomendasi->hasilDefisit()->with(['komoditas', 'wilayah'])->first();
        $hasilSurplus = $rekomendasi->hasilSurplus()->with(['wilayah'])->first();

        abort_unless($hasilDefisit && $hasilSurplus, 500, 'Data hasil kalkulasi rekomendasi tidak lengkap.');

        // Entitas pembeli = entitas desa defisit
        $idEntitasPembeli = (int) DB::table('entitas')
            ->where('id_wilayah', $hasilDefisit->id_wilayah)
            ->where('is_active', true)
            ->where('status', 'APPROVED')
            ->value('id_entitas');

        // Entitas penjual = entitas desa surplus
        $idEntitasPenjual = (int) DB::table('entitas')
            ->where('id_wilayah', $hasilSurplus->id_wilayah)
            ->where('is_active', true)
            ->where('status', 'APPROVED')
            ->value('id_entitas');

        abort_unless($idEntitasPembeli && $idEntitasPenjual, 500, 'Entitas pembeli atau penjual tidak ditemukan.');

        // Cari pihak "entitas_lain" yang merepresentasikan desa surplus di sisi desa defisit
        $pihak = DB::table('master_pihak')
            ->where('id_entitas', $idEntitasPembeli)
            ->where('jenis_pihak', 'entitas_lain')
            ->where('id_entitas_mitra', $idEntitasPenjual)
            ->first();
        $idPihak = $pihak ? (int) $pihak->id_pihak : null;
        $namaDesa = $hasilSurplus->wilayah?->nama ?? "Desa id:{$idEntitasPenjual}";

        // Gudang utama desa pembeli
        $idGudang = (int) DB::table('gudang')
            ->where('id_entitas', $idEntitasPembeli)
            ->where('is_active', true)
            ->orderBy('id_gudang')
            ->value('id_gudang');

        abort_unless($idGudang, 500, 'Gudang pembeli tidak ditemukan.');

        // Barang yang sesuai komoditas di sisi entitas pembeli (prioritas milik entitas, fallback katalog global)
        $idKomoditas = (int) $hasilDefisit->id_komoditas;
        $barang = DB::table('master_barang')
            ->where('id_komoditas', $idKomoditas)
            ->where(function ($query) use ($idEntitasPembeli): void {
                $query->where('id_entitas', $idEntitasPembeli)
                    ->orWhereNull('id_entitas');
            })
            ->where('is_active', 1)
            ->orderByRaw('CASE WHEN id_entitas IS NULL THEN 1 ELSE 0 END')
            ->orderBy('id_barang')
            ->first();

        abort_unless($barang !== null, 422, 'Master barang untuk komoditas ini belum tersedia di entitas pembeli.');

        // Unit usaha barang sudah menjadi acuan dari master_barang.
        $idUnitUsaha = (int) $barang->id_unit_usaha;

        abort_unless($idUnitUsaha > 0, 422, 'Unit usaha aktif belum tersedia untuk membuat draft pembelian.');

        // Qty = abs(selisih defisit) & kode satuan dari kebutuhan_komoditas (fallback KG)
        $qty = abs((float) $hasilDefisit->selisih);
        $kodeSatuanKebutuhan = strtoupper(trim((string) (DB::table('kebutuhan_komoditas')
            ->where('id_wilayah', $hasilDefisit->id_wilayah)
            ->where('id_komoditas', $idKomoditas)
            ->where('tahun', $hasilDefisit->tahun)
            ->where('bulan', $hasilDefisit->bulan)
            ->value('satuan') ?: 'KG')));

        // Satuan dari entitas pembeli atau global (fallback ke satuan dasar barang)
        $idSatuan = (int) DB::table('satuan')
            ->where(function ($query) use ($idEntitasPembeli): void {
                $query->where('id_entitas', $idEntitasPembeli)
                    ->orWhereNull('id_entitas');
            })
            ->whereRaw('UPPER(TRIM(kode_satuan)) = ?', [$kodeSatuanKebutuhan])
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN id_entitas IS NULL THEN 1 ELSE 0 END')
            ->value('id');

        if (! $idSatuan && $barang->id_satuan_dasar) {
            $kodeSatuanDasar = DB::table('satuan')
                ->where('id', $barang->id_satuan_dasar)
                ->value('kode_satuan');
            abort_unless(
                strtoupper(trim((string) $kodeSatuanDasar)) === $kodeSatuanKebutuhan,
                422,
                "Satuan {$kodeSatuanKebutuhan} belum tersedia di master satuan."
            );
            $idSatuan = (int) $barang->id_satuan_dasar;
        }

        abort_unless($idSatuan > 0, 422, "Satuan {$kodeSatuanKebutuhan} belum tersedia di master satuan.");

        $faktorKonversi = 1.0;
        if ((int) $barang->id_satuan_dasar !== $idSatuan) {
            $faktor = DB::table('konversi_satuan')
                ->where('id_barang', $barang->id_barang)
                ->where('id_satuan', $idSatuan)
                ->value('faktor_ke_dasar');
            abort_unless(
                $faktor !== null && is_numeric($faktor) && (float) $faktor > 0,
                422,
                "Konversi satuan {$kodeSatuanKebutuhan} untuk barang ini belum tersedia."
            );
            $faktorKonversi = (float) $faktor;
        }
        $qtyDasar = round($qty * $faktorKonversi, 4);
        abort_unless($qty > 0, 422, 'Jumlah kebutuhan defisit tidak valid.');

        // Harga estimasi dari barang_per_koperasi milik PENJUAL (desa surplus), fallback pembeli jika penjual belum isi
        $barangPenjual = DB::table('master_barang')
            ->where('id_komoditas', $idKomoditas)
            ->where(function ($query) use ($idEntitasPenjual): void {
                $query->where('id_entitas', $idEntitasPenjual)
                    ->orWhereNull('id_entitas');
            })
            ->where('is_active', 1)
            ->orderByRaw('CASE WHEN id_entitas IS NULL THEN 1 ELSE 0 END')
            ->orderBy('id_barang')
            ->first();

        $hargaEstimasi = 0.0;
        if ($barangPenjual) {
            $bpkPenjual = DB::table('barang_per_koperasi')
                ->where('id_entitas', $idEntitasPenjual)
                ->where('id_barang', $barangPenjual->id_barang)
                ->first();
            $hargaEstimasi = $bpkPenjual ? (float) $bpkPenjual->harga_jual_standar : 0.0;
        }
        if ($hargaEstimasi <= 0) {
            $bpkPembeli = DB::table('barang_per_koperasi')
                ->where('id_entitas', $idEntitasPembeli)
                ->where('id_barang', $barang->id_barang)
                ->first();
            $hargaEstimasi = $bpkPembeli ? (float) $bpkPembeli->harga_jual_standar : 0.0;
        }
        $subtotal = round($qty * $hargaEstimasi, 2);

        // Generate kode pembelian: PBL-YYYYMM-XXXX
        $prefix = 'PBL-' . now()->format('Ym') . '-';
        $last = DB::table('pembelian')
            ->where('id_entitas', $idEntitasPembeli)
            ->where('kode_pembelian', 'like', $prefix . '%')
            ->orderByDesc('kode_pembelian')
            ->value('kode_pembelian');
        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }
        $kodePembelian = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        return DB::transaction(function () use (
            $idEntitasPembeli, $idEntitasPenjual, $namaDesa, $kodePembelian, $idPihak, $idUnitUsaha, $idGudang,
            $barang, $idSatuan, $qty, $faktorKonversi, $qtyDasar, $hargaEstimasi, $subtotal,
            $rekomendasi, $hasilDefisit, $kodeSatuanKebutuhan
        ): int {
            if ($idPihak === null) {
                $idPihak = DB::table('master_pihak')->insertGetId([
                    'id_entitas' => $idEntitasPembeli,
                    'jenis_pihak' => 'entitas_lain',
                    'id_entitas_mitra' => $idEntitasPenjual,
                    'nama' => $namaDesa,
                    'is_anggota' => 0,
                    'is_active' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $idPembelian = DB::table('pembelian')->insertGetId([
                'id_entitas'         => $idEntitasPembeli,
                'kode_pembelian'     => $kodePembelian,
                'id_permintaan'      => null,
                'sumber_pembelian'   => 'rekomendasi_desa',
                'id_pihak'           => $idPihak,
                'id_unit_usaha'      => $idUnitUsaha,
                'id_gudang'          => $idGudang,
                'tanggal_transaksi'  => now()->toDateString(),
                'jenis_pembayaran'   => 'transfer',
                'id_kas_bank'        => null,
                'tgl_jatuh_tempo'    => now()->addDays(14)->toDateString(),
                'total_pembelian'    => $subtotal,
                'diskon'             => 0,
                'status'             => 'draft',
                'status_posting'     => 'F',
                'id_jurnal'          => null,
                'created_by'         => auth()->id(),
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);

            DB::table('detail_pembelian')->insert([
                'id_pembelian'       => $idPembelian,
                'id_barang'          => $barang->id_barang,
                'id_satuan_input'    => $idSatuan,
                'qty_input'          => $qty,
                'faktor_konversi'    => $faktorKonversi,
                'qty_dasar'          => $qtyDasar,
                'harga_satuan_input' => $hargaEstimasi,
                'subtotal'           => $subtotal,
            ]);

            DB::table('rekomendasi_pengadaan_desa')
                ->where('id_rekomendasi', $rekomendasi->id_rekomendasi)
                ->update(['catatan_penyetuju' =>
                    'Draft pembelian dibuat: '.$kodePembelian.
                    ' | Komoditas: '.($hasilDefisit->komoditas?->nama ?? 'unknown').
                    ' | Qty: '.$qty.' '.$kodeSatuanKebutuhan]);

            return $idPembelian;
        });
    }
}
