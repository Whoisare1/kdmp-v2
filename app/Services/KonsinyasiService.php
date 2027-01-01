<?php

namespace App\Services;

use App\Models\Konsinyasi\KartuKonsinyasi;
use App\Models\Konsinyasi\StokKonsinyasi;
use App\Services\Finance\JurnalService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Memproses konsinyasi antar desa atau titipan pihak perorangan.
 */
class KonsinyasiService
{
    public function __construct(
        private JurnalService $jurnal,
        private StokService $stok,
    ) {}

    /**
     * Mem-posting pengiriman titipan: stok normal pemilik berkurang,
     * stok konsinyasi penerima bertambah. Pemilik entitas juga mendapat jurnal KTK;
     * titipan perorangan tidak mengurangi stok maupun membuat jurnal pemilik.
     */
    public function kirim(int $idKiriman): bool
    {
        // Sejak revisi 2026-10-11 sp_post_jurnal tidak lagi COMMIT sendiri, sehingga
        // seluruh proses (stok keluar, stok konsinyasi, jurnal KTK, status kiriman)
        // dibungkus SATU transaksi: berhasil semua atau batal semua.
        return DB::transaction(function () use ($idKiriman): bool {
            $persiapan = DB::transaction(function () use ($idKiriman): array|false {
            $kiriman = DB::table('pengiriman_konsinyasi')
                ->where('id_kiriman', $idKiriman)
                ->lockForUpdate()
                ->first();

            if (! $kiriman) {
                throw new RuntimeException("Pengiriman {$idKiriman} tidak ditemukan.");
            }

            if ($kiriman->status_posting === 'T') {
                throw new RuntimeException('Pengiriman ini sudah diposting.');
            }

            if ($kiriman->jenis_pemilik === 'entitas' && $kiriman->id_entitas_pemilik === $kiriman->id_entitas_penerima) {
                throw new RuntimeException('Pemilik dan penerima harus merupakan koperasi yang berbeda.');
            }

            if (
                $kiriman->jenis_pemilik === 'pihak'
                && ! DB::table('master_pihak')
                    ->where('id_pihak', $kiriman->id_pihak_pemilik)
                    ->where('id_entitas', $kiriman->id_entitas_penerima)
                    ->where('is_active', true)
                    ->whereIn('jenis_pihak', ['warga', 'petani'])
                    ->exists()
            ) {
                throw new RuntimeException('Penitip harus merupakan warga atau petani aktif pada desa penerima.');
            }

            $detail = DB::table('pengiriman_konsinyasi_detail as d')
                ->join('master_barang as b', 'b.id_barang', '=', 'd.id_barang')
                ->join('master_unit_usaha as u', 'u.id_unit_usaha', '=', 'b.id_unit_usaha')
                ->where('d.id_kiriman', $idKiriman)
                ->select('d.*', 'u.kode_unit_usaha')
                ->get();

            if ($detail->isEmpty()) {
                throw new RuntimeException('Pengiriman tanpa detail barang.');
            }

            $kodeUnit = $detail->first()->kode_unit_usaha;
            $totalHpp = '0';
            $totalTitip = '0';
            $kekurangan = [];

            foreach ($detail as $item) {
                $mutasiStokAda = $kiriman->jenis_pemilik === 'entitas' && DB::table('kartu_stok')
                    ->where('ref_tipe', 'KIRIM_KONSINYASI')
                    ->where('ref_id', $idKiriman)
                    ->where('id_barang', $item->id_barang)
                    ->where('jenis_mutasi', 'OUT')
                    ->exists();

                if ($mutasiStokAda) {
                    continue;
                }

                if ($kiriman->jenis_pemilik === 'entitas') {
                    $tersedia = $this->stok->tersedia((int) $kiriman->id_gudang_asal, (int) $item->id_barang);
                    if (bccomp($tersedia, (string) $item->qty_dasar, 4) < 0) {
                        $kekurangan[] = "barang {$item->id_barang}: tersedia {$tersedia}, diminta {$item->qty_dasar}";
                    }
                }
            }

            if ($kekurangan !== []) {
                DB::table('pengiriman_konsinyasi')
                    ->where('id_kiriman', $idKiriman)
                    ->update([
                        'status' => 'menunggu_stok',
                        'catatan_pengiriman' => 'Menunggu stok: '.implode('; ', $kekurangan),
                        'updated_at' => now(),
                    ]);

                return false;
            }

            foreach ($detail as $item) {
                if ($item->kode_unit_usaha !== $kodeUnit) {
                    throw new RuntimeException('Semua barang dalam satu pengiriman harus berasal dari unit usaha yang sama.');
                }

                if (bccomp((string) $item->qty_dasar, '0', 4) <= 0) {
                    throw new RuntimeException('Qty pengiriman harus lebih besar dari nol.');
                }

                if (bccomp((string) $item->harga_titip_satuan, '0', 2) < 0) {
                    throw new RuntimeException('Harga titip tidak boleh negatif.');
                }

                $kartuStok = $kiriman->jenis_pemilik === 'entitas' ? DB::table('kartu_stok')
                    ->where('ref_tipe', 'KIRIM_KONSINYASI')
                    ->where('ref_id', $idKiriman)
                    ->where('id_barang', $item->id_barang)
                    ->where('jenis_mutasi', 'OUT')
                    ->first() : null;

                if ($kiriman->jenis_pemilik === 'pihak') {
                    $hpp = '0';
                    $nilaiHpp = '0';
                } elseif ($kartuStok) {
                    // Retry setelah kegagalan jurnal: mutasi stok sudah tersimpan.
                    $hpp = (string) $kartuStok->harga_satuan;
                    $nilaiHpp = (string) $kartuStok->nilai_mutasi;
                } else {
                    $hpp = $this->stok->hppSaatIni((int) $kiriman->id_gudang_asal, (int) $item->id_barang);
                    $kartuStok = $this->stok->keluar(
                        entitasId: (int) $kiriman->id_entitas_pemilik,
                        gudangId: (int) $kiriman->id_gudang_asal,
                        barangId: (int) $item->id_barang,
                        qty: (string) $item->qty_dasar,
                        refTipe: 'KIRIM_KONSINYASI',
                        refId: $idKiriman,
                        tanggal: (string) $kiriman->tgl_kirim,
                    );
                    $nilaiHpp = (string) $kartuStok->nilai_mutasi;
                }

                $nilaiTitip = bcmul((string) $item->qty_dasar, (string) $item->harga_titip_satuan, 2);
                $totalHpp = bcadd($totalHpp, $nilaiHpp, 2);
                $totalTitip = bcadd($totalTitip, $nilaiTitip, 2);

                DB::table('pengiriman_konsinyasi_detail')
                    ->where('id_detail', $item->id_detail)
                    ->update([
                        'hpp_pemilik' => $hpp,
                        'total_nilai_titip' => $nilaiTitip,
                        'total_hpp' => $nilaiHpp,
                    ]);

                $stokKonsinyasi = DB::table('stok_konsinyasi')
                    ->where('id_kiriman', $idKiriman)
                    ->where('id_barang', $item->id_barang)
                    ->first();

                if (! $stokKonsinyasi) {
                    $stokKonsinyasiId = DB::table('stok_konsinyasi')->insertGetId([
                        'id_kiriman' => $idKiriman,
                        'id_entitas_pemilik' => $kiriman->id_entitas_pemilik,
                        'id_pihak_pemilik' => $kiriman->id_pihak_pemilik,
                        'id_entitas_penerima' => $kiriman->id_entitas_penerima,
                        'id_gudang_penerima' => $kiriman->id_gudang_tujuan,
                        'id_barang' => $item->id_barang,
                        'qty_titip' => $item->qty_dasar,
                        'qty_sisa' => $item->qty_dasar,
                        'harga_titip_satuan' => $item->harga_titip_satuan,
                        'harga_jual_satuan' => $item->harga_jual_saran,
                        'hpp_pemilik' => $hpp,
                        'status' => 'aktif',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $stokKonsinyasiId = (int) $stokKonsinyasi->id_stok_konsinyasi;
                }

                $kartuKonsinyasiAda = DB::table('kartu_konsinyasi')
                    ->where('ref_tipe', 'KIRIM_KONSINYASI')
                    ->where('ref_id', $idKiriman)
                    ->where('id_stok_konsinyasi', $stokKonsinyasiId)
                    ->where('jenis_mutasi', 'TITIP')
                    ->exists();

                if (! $kartuKonsinyasiAda) {
                    DB::table('kartu_konsinyasi')->insert([
                        'id_stok_konsinyasi' => $stokKonsinyasiId,
                        'tanggal' => $kiriman->tgl_kirim,
                        'jenis_mutasi' => 'TITIP',
                        'ref_tipe' => 'KIRIM_KONSINYASI',
                        'ref_id' => $idKiriman,
                        'qty' => $item->qty_dasar,
                        'harga_titip_satuan' => $item->harga_titip_satuan,
                        'harga_jual_satuan' => $item->harga_jual_saran,
                        'saldo_qty' => $item->qty_dasar,
                        'created_at' => now(),
                    ]);
                }
            }

            return [
                'kiriman' => $kiriman,
                'kode_unit' => $kodeUnit,
                'total_hpp' => $totalHpp,
                'total_titip' => $totalTitip,
            ];
        });

        if ($persiapan === false) {
            return false;
        }

        $kiriman = $persiapan['kiriman'];
        if ($kiriman->jenis_pemilik === 'pihak') {
            DB::table('pengiriman_konsinyasi')
                ->where('id_kiriman', $idKiriman)
                ->update([
                    'status' => 'diterima',
                    'status_posting' => 'T',
                    'total_nilai_titip' => $persiapan['total_titip'],
                    'total_hpp_pemilik' => 0,
                    'id_jurnal_kirim' => null,
                    'tgl_terima' => now()->toDateString(),
                    'updated_at' => now(),
                ]);

            return true;
        }

        $jurnal = $this->jurnal->posting(
            kodeTransaksi: 'KTK',
            payload: [
                'tanggal_jurnal' => (string) $kiriman->tgl_kirim,
                'total_hpp' => $persiapan['total_hpp'],
                'kode_unit' => $persiapan['kode_unit'],
                'nomor_nota' => $kiriman->kode_kiriman,
            ],
            sourceType: 'pengiriman_konsinyasi',
            sourceId: $idKiriman,
            keterangan: "Kirim titipan {$kiriman->kode_kiriman}",
            entitasId: (int) $kiriman->id_entitas_pemilik,
        );

        DB::table('pengiriman_konsinyasi')
            ->where('id_kiriman', $idKiriman)
            ->update([
                'status' => 'dikirim',
                'status_posting' => 'T',
                'total_nilai_titip' => $persiapan['total_titip'],
                'total_hpp_pemilik' => $persiapan['total_hpp'],
                'id_jurnal_kirim' => $jurnal->id_jurnal,
                'updated_at' => now(),
            ]);

            return true;
        }, 3);
    }

    /**
     * Mencatat penjualan barang titipan dari stok konsinyasi (dipanggil oleh Penjualan/POS).
     * Hanya memperbarui stok_konsinyasi dan kartu_konsinyasi — tidak menyentuh stok milik sendiri
     * dan tidak memanggil JurnalService.
     */
    public function jual(
        int $entitasPenerimaId,
        int $idStokKonsinyasi,
        string $qty,
        string $refTipe,
        int $refId,
        ?string $hargaJualSatuan = null,
        ?string $tanggal = null,
    ): KartuKonsinyasi {
        if (bccomp($qty, '0', 4) <= 0) {
            throw new InvalidArgumentException('Qty penjualan konsinyasi harus lebih besar dari nol.');
        }

        $refTipe = trim($refTipe);
        if ($refTipe === '' || strlen($refTipe) > 30) {
            throw new InvalidArgumentException('ref_tipe harus diisi dan maksimal 30 karakter.');
        }

        if ($refId <= 0) {
            throw new InvalidArgumentException('ref_id harus lebih besar dari nol.');
        }

        if ($hargaJualSatuan !== null && bccomp($hargaJualSatuan, '0', 2) < 0) {
            throw new InvalidArgumentException('Harga jual satuan konsinyasi tidak boleh negatif.');
        }

        return DB::transaction(function () use (
            $entitasPenerimaId,
            $idStokKonsinyasi,
            $qty,
            $refTipe,
            $refId,
            $hargaJualSatuan,
            $tanggal,
        ): KartuKonsinyasi {
            $stok = StokKonsinyasi::query()
                ->with('kiriman')
                ->whereKey($idStokKonsinyasi)
                ->lockForUpdate()
                ->first();

            if (! $stok) {
                throw new RuntimeException("Stok konsinyasi {$idStokKonsinyasi} tidak ditemukan.");
            }

            if ((int) $stok->id_entitas_penerima !== $entitasPenerimaId) {
                throw new RuntimeException('Stok konsinyasi bukan milik gudang penerima pada entitas aktif.');
            }

            if ($stok->kiriman?->status_posting !== 'T') {
                throw new RuntimeException('Penjualan hanya dapat dicatat untuk barang titipan yang sudah diposting.');
            }

            if ($stok->status !== 'aktif') {
                throw new RuntimeException("Stok konsinyasi berstatus '{$stok->status}' dan tidak dapat dijual.");
            }

            $sudahTercatat = KartuKonsinyasi::query()
                ->where('ref_tipe', $refTipe)
                ->where('ref_id', $refId)
                ->where('id_stok_konsinyasi', $idStokKonsinyasi)
                ->where('jenis_mutasi', 'JUAL')
                ->exists();

            if ($sudahTercatat) {
                throw new RuntimeException('Mutasi penjualan konsinyasi untuk referensi ini sudah tercatat.');
            }

            if (bccomp((string) $stok->qty_sisa, $qty, 4) < 0) {
                throw new RuntimeException("Stok konsinyasi tidak mencukupi. Tersedia {$stok->qty_sisa}, diminta {$qty}.");
            }

            $qtyTerjual = bcadd((string) $stok->qty_terjual, $qty, 4);
            $qtySisa = bcsub((string) $stok->qty_sisa, $qty, 4);
            $statusBaru = bccomp($qtySisa, '0', 4) === 0 ? 'habis' : 'aktif';

            $stok->update([
                'qty_terjual' => $qtyTerjual,
                'qty_sisa' => $qtySisa,
                'status' => $statusBaru,
            ]);

            return KartuKonsinyasi::query()->create([
                'id_stok_konsinyasi' => $stok->id_stok_konsinyasi,
                'tanggal' => $tanggal ?? now()->toDateString(),
                'jenis_mutasi' => 'JUAL',
                'ref_tipe' => $refTipe,
                'ref_id' => $refId,
                'qty' => $qty,
                'harga_titip_satuan' => $stok->harga_titip_satuan,
                'harga_jual_satuan' => $hargaJualSatuan ?? $stok->harga_jual_satuan,
                'saldo_qty' => $qtySisa,
            ]);
        });
    }
}
