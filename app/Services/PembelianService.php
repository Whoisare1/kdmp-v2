<?php

namespace App\Services;

use App\Models\Pembelian\Pembelian;
use App\Models\Pembelian\DetailPembelian;
use App\Models\Pembelian\ReturPembelian;
use App\Models\Pembelian\ReturPembelianDetail;
use App\Models\Perencanaan\PermintaanPengadaan;
use App\Models\Master\Barang;
use App\Models\Master\KasBank;
use App\Models\Keuangan\Hutang;
use App\Services\Finance\JurnalService;
use Illuminate\Support\Facades\DB;

class PembelianService
{
    /**
     * Create Purchase Order (PO) from approved PR.
     *
     * @param PermintaanPengadaan $pr Approved PR
     * @param int $idPihak Supplier ID
     * @param string $jenisPembayaran 'tunai', 'transfer', or 'kredit'
     * @param string|null $tglJatuhTempo For kredit
     * @return Pembelian
     * @throws \Exception
     */
    public static function createFromPR(
        PermintaanPengadaan $pr,
        int $idPihak,
        string $jenisPembayaran,
        ?string $tglJatuhTempo = null,
        ?int $idKasBank = null,
    ): Pembelian {
        if ($pr->status !== 'disetujui') {
            throw new \Exception('PR harus berstatus "disetujui" sebelum dibuat PO.');
        }

        if (!$pr->id_unit_usaha || !$pr->id_gudang) {
            throw new \Exception('PR harus memiliki unit usaha dan gudang tujuan.');
        }

        if ($jenisPembayaran === 'kredit' && !$tglJatuhTempo) {
            throw new \Exception('Jatuh tempo harus diisi untuk pembayaran kredit.');
        }

        DB::beginTransaction();

        try {
            $kodePembelian = self::generatePurchaseCode(
                $pr->id_entitas,
                $pr->tgl_pengajuan->toDateString(),
            );

            $totalPembelian = 0;

            foreach ($pr->detail as $item) {
                $totalPembelian += $item->subtotal ?? 0;
            }

            $pembelian = Pembelian::create([
                'id_entitas' => $pr->id_entitas,
                'kode_pembelian' => $kodePembelian,
                'id_permintaan' => $pr->id_permintaan,
                'id_pihak' => $idPihak,
                'id_unit_usaha' => $pr->id_unit_usaha,
                'id_gudang' => $pr->id_gudang,
                'tanggal_transaksi' => now()->toDateString(),
                'jenis_pembayaran' => $jenisPembayaran,
                'id_kas_bank' => $idKasBank,
                'tgl_jatuh_tempo' => $tglJatuhTempo,
                'total_pembelian' => $totalPembelian,
                'status' => 'draft',
                'status_posting' => 'F',
                'created_by' => auth()->id(),
            ]);

            foreach ($pr->detail as $prDetail) {
                $faktorKonversi = self::conversionFactor(
                    (int) $prDetail->id_barang,
                    (int) $prDetail->barang->id_satuan_dasar,
                );

                DetailPembelian::create([
                    'id_pembelian' => $pembelian->id_pembelian,
                    'id_barang' => $prDetail->id_barang,
                    'id_satuan_input' => $prDetail->barang->id_satuan_dasar,
                    'qty_input' => $prDetail->jumlah_diminta,
                    'faktor_konversi' => $faktorKonversi,
                    'qty_dasar' => $prDetail->jumlah_diminta * $faktorKonversi,
                    'harga_satuan_input' => $prDetail->harga_perkiraan ?? 0,
                    'subtotal' => $prDetail->subtotal ?? 0,
                ]);
            }

            DB::commit();

            return $pembelian;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Create quick purchase.
     *
    * Payment terms are recorded locally without Finance posting.
     *
     * @param int $idEntitas
     * @param int $idPihak Farmer ID
     * @param int $idUnitUsaha
     * @param int $idGudang
     * @param array $items
    * @param string $jenisPembayaran 'tunai', 'transfer', or 'kredit'
    * @param string|null $tglJatuhTempo
     * @return Pembelian
     * @throws \Exception
     */
    public static function createQuickPurchase(
        int $idEntitas,
        int $idPihak,
        int $idUnitUsaha,
        int $idGudang,
        array $items,
        string $jenisPembayaran,
        ?string $tglJatuhTempo = null,
        ?int $idKasBank = null,
        string $sumberPembelian = 'warga_lokal',
        float $diskon = 0,
    ): Pembelian {
        if (! in_array($sumberPembelian, ['desa_lain', 'warga_lokal', 'pengambilan_konsinyasi'], true)) {
            throw new \Exception('Sumber pembelian tidak valid.');
        }

        if (!in_array($jenisPembayaran, ['tunai', 'transfer', 'kredit'], true)) {
            throw new \Exception('Jenis pembayaran pembelian tidak valid.');
        }

        if ($sumberPembelian === 'pengambilan_konsinyasi' && $jenisPembayaran !== 'kredit') {
            throw new \Exception('Pengambilan konsinyasi dicatat sebagai hutang, tanpa pembayaran kas atau bank.');
        }

        if ($sumberPembelian === 'pengambilan_konsinyasi' && $idKasBank !== null) {
            throw new \Exception('Pengambilan konsinyasi tidak menggunakan kas atau rekening bank.');
        }

        if ($jenisPembayaran === 'kredit'
            && (! $tglJatuhTempo || \Carbon\Carbon::parse($tglJatuhTempo)->startOfDay()->lt(today()))) {
            throw new \Exception('Tanggal jatuh tempo wajib diisi dan tidak boleh sebelum hari ini untuk pembayaran kredit.');
        }

        if (empty($items)) {
            throw new \Exception('Minimal satu item harus ditambahkan.');
        }

        if ($sumberPembelian === 'pengambilan_konsinyasi'
            && collect($items)->contains(fn (array $item) => (float) ($item['total_harga'] ?? 0) <= 0)) {
            throw new \Exception('Harga yang ditetapkan desa pengirim harus lebih besar dari nol.');
        }

        $totalBruto = 0;
        foreach ($items as $item) {
            $qty = (float) ($item['qty_dasar'] ?? 0);
            if ($qty <= 0) {
                throw new \Exception('Jumlah barang harus lebih besar dari nol.');
            }

            $totalBruto += round((float) ($item['total_harga'] ?? 0), 2);
        }
        $totalBruto = round($totalBruto, 2);
        $diskon = round($diskon, 2);
        if ($diskon < 0 || $diskon > $totalBruto) {
            throw new \Exception('Diskon pembelian tidak boleh melebihi total harga barang.');
        }

        DB::beginTransaction();

        try {
            $kodePembelian = self::generatePurchaseCode(
                $idEntitas,
                now()->toDateString(),
            );

            $pembelian = Pembelian::create([
                'id_entitas' => $idEntitas,
                'kode_pembelian' => $kodePembelian,
                'id_permintaan' => null,
                'sumber_pembelian' => $sumberPembelian,
                'id_pihak' => $idPihak,
                'id_unit_usaha' => $idUnitUsaha,
                'id_gudang' => $idGudang,
                'tanggal_transaksi' => now()->toDateString(),
                'jenis_pembayaran' => $jenisPembayaran,
                'id_kas_bank' => $idKasBank,
                'tgl_jatuh_tempo' => $tglJatuhTempo,
                'total_pembelian' => round($totalBruto - $diskon, 2),
                'diskon' => $diskon,
                'status' => 'draft',
                'status_posting' => 'F',
                'created_by' => auth()->id(),
            ]);

            foreach ($items as $item) {
                $faktorKonversi = self::kilogramConversionFactor(
                    (int) $item['id_barang'],
                    (int) $item['id_satuan'],
                );
                $qtyInput = (float) $item['qty_dasar'];
                $totalHarga = round((float) $item['total_harga'], 2);
                $hargaPerKg = round($totalHarga / $qtyInput, 2);

                DetailPembelian::create([
                    'id_pembelian' => $pembelian->id_pembelian,
                    'id_barang' => $item['id_barang'],
                    'id_satuan_input' => $item['id_satuan'],
                    'qty_input' => $qtyInput,
                    'faktor_konversi' => $faktorKonversi,
                    'qty_dasar' => $qtyInput * $faktorKonversi,
                    'harga_satuan_input' => $hargaPerKg,
                    'subtotal' => $totalHarga,
                ]);
            }

            DB::commit();

            return $pembelian;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** Approve a purchase and immediately post its accounting journal (+ create Hutang if kredit). */
    public static function approvePembelian(Pembelian $pembelian, ?int $userId = null): Pembelian
    {
        return DB::transaction(function () use ($pembelian, $userId) {
            $pembelian = Pembelian::query()
                ->whereKey($pembelian->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($pembelian->status !== 'draft') {
                throw new \Exception('Hanya pembelian draft yang bisa disetujui.');
            }

            $pembelian->update([
                'status' => 'disetujui',
                'diajukan_jurnal_pada' => $pembelian->diajukan_jurnal_pada ?? now(),
                'diajukan_jurnal_oleh' => $pembelian->diajukan_jurnal_oleh ?? $userId ?? auth()->id(),
            ]);

            return self::postPembelian($pembelian->fresh());
        });
    }

    /** Submit and immediately post an approved purchase journal. */
    public static function ajukanPostingAkuntansi(Pembelian $pembelian, ?int $userId): Pembelian
    {
        $submitted = DB::transaction(function () use ($pembelian, $userId) {
            $pembelian = Pembelian::query()
                ->whereKey($pembelian->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($pembelian->status !== 'disetujui') {
                throw new \Exception('Hanya pembelian yang sudah disetujui yang dapat diajukan ke Akuntansi.');
            }

            if ($pembelian->id_jurnal) {
                return $pembelian;
            }

            if (! $pembelian->diajukan_jurnal_pada) {
                $pembelian->update([
                    'diajukan_jurnal_pada' => now(),
                    'diajukan_jurnal_oleh' => $userId,
                ]);
            }

            return $pembelian->fresh();
        });

        return $submitted->id_jurnal ? $submitted : self::postPembelian($submitted);
    }

    /** Post an approved purchase to accounting as a separate action. */
    public static function postPembelian(Pembelian $pembelian): Pembelian
    {
        return DB::transaction(function () use ($pembelian) {
            $pembelian = Pembelian::query()
                ->whereKey($pembelian->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($pembelian->status !== 'disetujui') {
                throw new \Exception('Jurnal hanya dapat diposting untuk pembelian yang sudah disetujui.');
            }

            if (! $pembelian->diajukan_jurnal_pada) {
                throw new \Exception('Pembelian ini belum diajukan ke Akuntansi.');
            }

            if ($pembelian->id_jurnal) {
                return $pembelian;
            }

            $pembelian->loadMissing(['unitUsaha', 'pihak']);
            $isConsignmentIntake = $pembelian->sumber_pembelian === 'pengambilan_konsinyasi';
            $isPetani = $pembelian->pihak?->jenis_pihak === 'petani';
            $transactionCode = $isConsignmentIntake ? 'KPN' : match (true) {
                $isPetani && $pembelian->jenis_pembayaran === 'tunai' => 'BPT',
                $pembelian->jenis_pembayaran === 'tunai' => 'BTU',
                $pembelian->jenis_pembayaran === 'transfer' => 'BTF',
                $pembelian->jenis_pembayaran === 'kredit' => 'BKR',
                default => throw new \Exception('Jenis pembayaran pembelian tidak valid.'),
            };

            $idKasBank = $isConsignmentIntake ? null : ($pembelian->id_kas_bank
                ?? DB::table('master_kas_bank')
                    ->where('id_entitas', $pembelian->id_entitas)
                    ->where('jenis', $pembelian->jenis_pembayaran === 'tunai' ? 'kas' : 'bank')
                    ->where('is_active', true)
                    ->value('id_kas_bank')
                ?? DB::table('master_kas_bank')->where('is_active', true)->value('id_kas_bank'));

            if (! class_exists(JurnalService::class)) {
                throw new \RuntimeException('Layanan jurnal tidak tersedia untuk mem-posting pembelian.');
            }

            // Simpan/perbarui buku pembantu hutang di DB utama SEBELUM posting ke DB akuntansi tenant
            // agar jika penulisan hutang gagal tidak meninggalkan jurnal yatim.
            if ($pembelian->jenis_pembayaran === 'kredit') {
                Hutang::updateOrCreate(
                    ['sumber_tipe' => 'PEMBELIAN', 'sumber_id' => $pembelian->id_pembelian],
                    [
                        'id_entitas' => $pembelian->id_entitas,
                        'id_pihak' => $pembelian->id_pihak,
                        'kode_akun' => $isConsignmentIntake ? '2112' : '2111',
                        'tanggal' => $pembelian->tanggal_transaksi,
                        'tgl_jatuh_tempo' => $pembelian->tgl_jatuh_tempo,
                        'nilai_awal' => $pembelian->total_pembelian,
                        'nilai_terbayar' => 0,
                        'status' => 'belum_lunas',
                    ],
                );
            }

            $jurnal = app(JurnalService::class)->posting(
                $transactionCode,
                [
                    'tanggal_jurnal' => \Carbon\Carbon::parse($pembelian->tanggal_transaksi)->toDateString(),
                    'nomor_nota' => $pembelian->kode_pembelian,
                    'total_pembelian' => (float) $pembelian->total_pembelian,
                    'id_kas_bank' => $idKasBank,
                    'kode_unit' => $pembelian->unitUsaha?->kode_unit_usaha,
                    'id_pihak' => $pembelian->id_pihak,
                ],
                Pembelian::class,
                (int) $pembelian->id_pembelian,
                "Pembelian {$pembelian->kode_pembelian} (" . ($pembelian->pihak?->nama ?? 'Supplier') . ")",
                $pembelian->id_entitas,
            );

            if (! $jurnal?->id_jurnal) {
                throw new \RuntimeException('Jurnal pembelian tidak berhasil dibuat.');
            }

            $pembelian->update([
                'status_posting' => 'T',
                'id_jurnal' => $jurnal->id_jurnal,
                'id_kas_bank' => $isConsignmentIntake ? null : $idKasBank,
            ]);

            return $pembelian->fresh();
        });
    }

    public static function updatePurchase(Pembelian $pembelian, array $data): Pembelian
    {
        if ($pembelian->status !== 'draft') {
            throw new \Exception('Hanya pembelian draft yang dapat diubah.');
        }

        if ($pembelian->sumber_pembelian === 'pengambilan_konsinyasi'
            && ($data['jenis_pembayaran'] !== 'kredit'
                || ! empty($data['id_kas_bank'])
                || collect($data['items'])->contains(fn (array $item) => (float) ($item['harga_satuan'] ?? 0) <= 0))) {
            throw new \Exception('Pengambilan konsinyasi harus dicatat sebagai hutang tanpa kas/bank, dengan harga satuan dari desa pengirim.');
        }

        $totalBruto = 0;
        foreach ($data['items'] as $item) {
            $totalBruto += round((float) ($item['qty_dasar'] ?? 0) * (float) ($item['harga_satuan'] ?? 0), 2);
        }
        $totalBruto = round($totalBruto, 2);
        $diskon = round((float) ($data['diskon'] ?? 0), 2);
        if ($diskon < 0 || $diskon > $totalBruto) {
            throw new \Exception('Diskon pembelian tidak boleh melebihi total harga barang.');
        }

        DB::beginTransaction();

        try {
            $updateData = [
                'id_pihak' => $data['id_pihak'],
                'jenis_pembayaran' => $data['jenis_pembayaran'],
                'id_kas_bank' => in_array($data['jenis_pembayaran'], ['tunai', 'transfer'], true)
                    ? ($data['id_kas_bank'] ?? $pembelian->id_kas_bank)
                    : null,
                'tgl_jatuh_tempo' => $data['jenis_pembayaran'] === 'kredit'
                    ? ($data['tgl_jatuh_tempo'] ?? null)
                    : null,
                'total_pembelian' => round($totalBruto - $diskon, 2),
                'diskon' => $diskon,
            ];

            if (!empty($data['id_unit_usaha'])) {
                $updateData['id_unit_usaha'] = $data['id_unit_usaha'];
            }
            if (!empty($data['id_gudang'])) {
                $updateData['id_gudang'] = $data['id_gudang'];
            }

            $pembelian->update($updateData);

            // Recreate detail pembelian
            $pembelian->detail()->delete();

            foreach ($data['items'] as $item) {
                $faktorKonversi = self::kilogramConversionFactor(
                    (int) $item['id_barang'],
                    (int) $item['id_satuan'],
                );

                DetailPembelian::create([
                    'id_pembelian' => $pembelian->id_pembelian,
                    'id_barang' => $item['id_barang'],
                    'id_satuan_input' => $item['id_satuan'],
                    'qty_input' => $item['qty_dasar'],
                    'faktor_konversi' => $faktorKonversi,
                    'qty_dasar' => (float) $item['qty_dasar'] * $faktorKonversi,
                    'harga_satuan_input' => $item['harga_satuan'],
                    'subtotal' => round((float) $item['qty_dasar'] * (float) $item['harga_satuan'], 2),
                ]);
            }

            DB::commit();

            return $pembelian->fresh(['detail.barang', 'pihak', 'unitUsaha', 'gudang', 'kasBank']);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public static function cancelPurchase(Pembelian $pembelian): Pembelian
    {
        if (!in_array($pembelian->status, ['draft', 'disetujui'], true)) {
            throw new \Exception('Hanya pembelian draft atau disetujui yang bisa dibatalkan.');
        }

        if ($pembelian->returs()->exists()) {
            throw new \Exception('Pembelian yang sudah memiliki catatan retur tidak bisa dibatalkan.');
        }

        DB::beginTransaction();

        try {
            $hutang = null;
            if ($pembelian->jenis_pembayaran === 'kredit') {
                $hutang = Hutang::where('sumber_tipe', 'PEMBELIAN')
                    ->where('sumber_id', $pembelian->id_pembelian)
                    ->lockForUpdate()
                    ->first();

                if ($hutang && (float) $hutang->nilai_terbayar > 0.001) {
                    throw new \Exception('Pembelian tidak dapat dibatalkan karena hutangnya sudah memiliki catatan pelunasan.');
                }
            }

            $pembelian->update(['status' => 'dibatalkan']);

            app(\App\Services\Gudang\RekomendasiSurplusDefisitService::class)
                ->pulihkanDariPembelianDibatalkan($pembelian);

            if ($pembelian->id_jurnal) {
                app(JurnalService::class)->balik(
                    (int) $pembelian->id_jurnal,
                    "Pembatalan pembelian {$pembelian->kode_pembelian}",
                    (int) $pembelian->id_entitas,
                );
            }

            if ($hutang) {
                $hutang->delete();
            }

            DB::commit();

            return $pembelian->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private static function conversionFactor(int $idBarang, int $idSatuan): float
    {
        $factor = DB::table('konversi_satuan')
            ->where('id_barang', $idBarang)
            ->where('id_satuan', $idSatuan)
            ->value('faktor_ke_dasar');

        if ($factor === null || (float) $factor <= 0) {
            $idSatuanDasar = DB::table('master_barang')
                ->where('id_barang', $idBarang)
                ->value('id_satuan_dasar');

            if ((int) $idSatuanDasar === $idSatuan) {
                return 1.0;
            }

            // Fallback multi-entitas: Jika kode satuan input sama dengan kode satuan dasar barang (misal sama-sama 'KG')
            $kodeInput = DB::table('satuan')->where('id', $idSatuan)->value('kode_satuan');
            $kodeDasar = DB::table('satuan')->where('id', $idSatuanDasar)->value('kode_satuan');
            if ($kodeInput && $kodeDasar && strtoupper(trim($kodeInput)) === strtoupper(trim($kodeDasar))) {
                return 1.0;
            }

            // Fallback pencocokan konversi berdasarkan kode satuan jika ID berbeda
            if ($kodeInput) {
                $factorByCode = DB::table('konversi_satuan as ks')
                    ->join('satuan as s', 's.id', '=', 'ks.id_satuan')
                    ->where('ks.id_barang', $idBarang)
                    ->whereRaw('UPPER(s.kode_satuan) = ?', [strtoupper(trim($kodeInput))])
                    ->value('ks.faktor_ke_dasar');

                if ($factorByCode !== null && (float) $factorByCode > 0) {
                    return (float) $factorByCode;
                }
            }

            throw new \Exception('Konversi satuan untuk barang dan satuan yang dipilih tidak ditemukan. Pilih satuan yang tersedia untuk barang tersebut.');
        }

        return (float) $factor;
    }

    private static function kilogramConversionFactor(int $idBarang, int $idSatuan): float
    {
        $isKilogram = DB::table('satuan')
            ->where('id', $idSatuan)
            ->whereRaw('UPPER(kode_satuan) = ?', ['KG'])
            ->exists();

        if (! $isKilogram) {
            throw new \Exception('Satuan pembelian harus KG.');
        }

        return self::conversionFactor($idBarang, $idSatuan);
    }

    /**
     * Create purchase return.
     *
     * @param Pembelian $pembelian
     * @param array $items
     * @param string $jenisPenyelesaian
     * @param string $alasan
     * @return ReturPembelian
     * @throws \Exception
     */
    public static function createRetur(
        Pembelian $pembelian,
        array $items,
        string $jenisPenyelesaian,
        string $alasan,
        ?int $idPenerimaan = null,
    ): ReturPembelian {
        if (!in_array($pembelian->status, [
            'disetujui',
            'diterima',
            'selesai',
        ], true)) {
            throw new \Exception(
                'Hanya pembelian yang sudah disetujui atau diterima bisa di-retur.'
            );
        }

        if (empty($items)) {
            throw new \Exception('Minimal satu item harus di-retur.');
        }

        if (!in_array($jenisPenyelesaian, [
            'uang',
            'potong_hutang',
            'ganti_barang',
        ], true)) {
            throw new \Exception('Jenis penyelesaian tidak valid.');
        }

        if ($jenisPenyelesaian === 'potong_hutang' && $pembelian->jenis_pembayaran !== 'kredit') {
            throw new \Exception('Penyelesaian potong hutang hanya berlaku untuk transaksi pembelian kredit.');
        }

        DB::beginTransaction();

        try {
            $pembelian = Pembelian::with(['detail', 'returs.detail'])
                ->whereKey($pembelian->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $idSatuanKg = DB::table('satuan')
                ->where('id_entitas', $pembelian->id_entitas)
                ->whereRaw('UPPER(kode_satuan) = ?', ['KG'])
                ->value('id')
                ?? DB::table('satuan')
                    ->whereRaw('UPPER(kode_satuan) = ?', ['KG'])
                    ->value('id');

            if (! $idSatuanKg) {
                throw new \Exception('Master satuan KG belum tersedia.');
            }

            $items = array_map(function (array $item) use ($idSatuanKg) {
                $satuanId = isset($item['id_satuan']) && (int) $item['id_satuan'] > 0
                    ? (int) $item['id_satuan']
                    : (int) $idSatuanKg;

                $factor = self::conversionFactor(
                    (int) $item['id_barang'],
                    $satuanId,
                );
                $item['qty_dasar'] = (float) $item['qty_dasar'] * $factor;

                return $item;
            }, $items);

            $returnedByBarang = $pembelian->returs
                ->flatMap(fn ($retur) => $retur->detail)
                ->groupBy('id_barang')
                ->map(fn ($details) => (float) $details->sum('qty_dasar'));
            $requestedByBarang = collect($items)
                ->groupBy('id_barang')
                ->map(fn ($rows) => (float) $rows->sum('qty_dasar'));

            foreach ($requestedByBarang as $idBarang => $qtyDiminta) {
                $qtyDibeli = (float) $pembelian->detail
                    ->where('id_barang', (int) $idBarang)
                    ->sum('qty_dasar');
                $qtySudahDiretur = (float) $returnedByBarang->get($idBarang, 0);

                if ($qtyDibeli <= 0) {
                    throw new \Exception("Barang {$idBarang} tidak ditemukan pada pembelian.");
                }

                if ($qtySudahDiretur + $qtyDiminta > $qtyDibeli + 0.0000001) {
                    throw new \Exception(
                        "Jumlah retur barang {$idBarang} melebihi sisa kuantitas pembelian."
                    );
                }
            }

            $kodeRetur = self::generateReturnCode(
                $pembelian->id_entitas,
                now()->toDateString(),
            );

            $totalNilai = 0;
            $itemsWithHpp = [];

            foreach ($items as $item) {
                $detailPembelian = $pembelian->detail
                    ->where('id_barang', (int) $item['id_barang']);

                if ($detailPembelian->isEmpty()) {
                    throw new \Exception(
                        "Barang {$item['id_barang']} tidak ditemukan pada pembelian."
                    );
                }

                $qtyRetur = (float) $item['qty_dasar'];
                $qtyDibeli = (float) $detailPembelian->sum('qty_dasar');
                $nilaiBeli = $detailPembelian->sum(function ($detail) {
                    $faktorKonversi = (float) $detail->faktor_konversi;
                    $hargaSatuanDasar = $faktorKonversi > 0
                        ? (float) $detail->harga_satuan_input / $faktorKonversi
                        : (float) $detail->harga_satuan_input;

                    return (float) $detail->qty_dasar * $hargaSatuanDasar;
                });
                $hargaBeliDasar = $qtyDibeli > 0 ? $nilaiBeli / $qtyDibeli : 0;

                $item['hpp_rata2'] = $hargaBeliDasar;
                $itemsWithHpp[] = $item;
                $totalNilai +=
                    $qtyRetur * $hargaBeliDasar;
            }

            $retur = ReturPembelian::create([
                'id_entitas' => $pembelian->id_entitas,
                'kode_retur' => $kodeRetur,
                'id_pembelian' => $pembelian->id_pembelian,
                'id_penerimaan' => $idPenerimaan,
                'tgl_retur' => now()->toDateString(),
                'jenis_penyelesaian' => $jenisPenyelesaian,
                'total_nilai' => $totalNilai,
                'alasan' => $alasan,
                'status' => 'diajukan',
                'status_posting' => 'F',
            ]);

            foreach ($itemsWithHpp as $item) {
                ReturPembelianDetail::create([
                    'id_retur' => $retur->id_retur,
                    'id_barang' => $item['id_barang'],
                    'qty_dasar' => $item['qty_dasar'],
                    'hpp_rata2' => $item['hpp_rata2'],
                    'nilai' =>
                        $item['qty_dasar'] * $item['hpp_rata2'],
                ]);
            }

            DB::commit();

            return $retur;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** Submit and immediately process a purchase return journal. */
    public static function ajukanReturAkuntansi(ReturPembelian $retur, ?int $userId): ReturPembelian
    {
        $submitted = DB::transaction(function () use ($retur, $userId) {
            $retur = ReturPembelian::query()
                ->whereKey($retur->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $returSelesaiTanpaJurnal = $retur->status === 'selesai'
                && ! $retur->id_jurnal
                && $retur->status_posting !== 'T'
                && $retur->jenis_penyelesaian !== 'ganti_barang';

            if ($retur->status !== 'diajukan' && ! $returSelesaiTanpaJurnal) {
                throw new \Exception('Hanya retur yang menunggu proses atau retur selesai tanpa jurnal yang dapat diajukan.');
            }

            if ($retur->id_jurnal) {
                return $retur;
            }

            if (! $retur->diajukan_jurnal_pada) {
                $retur->update([
                    'diajukan_jurnal_pada' => now(),
                    'diajukan_jurnal_oleh' => $userId,
                ]);
            }

            return $retur->fresh();
        });

        return $submitted->id_jurnal ? $submitted : self::postReturPembelian($submitted);
    }

    /** Mark a return complete and post relevant journals & hutang reduction (Option A). */
    public static function postReturPembelian(
        ReturPembelian $retur,
        ?int $idKasBank = null,
    ): ReturPembelian {
        $returSelesaiTanpaJurnal = $retur->status === 'selesai'
            && ! $retur->id_jurnal
            && $retur->status_posting !== 'T'
            && $retur->jenis_penyelesaian !== 'ganti_barang';

        if ($retur->status !== 'diajukan' && ! $returSelesaiTanpaJurnal) {
            throw new \Exception('Retur ini tidak menunggu proses Akuntansi.');
        }

        DB::beginTransaction();

        try {
            $retur = ReturPembelian::query()
                ->whereKey($retur->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $returSelesaiTanpaJurnal = $retur->status === 'selesai'
                && ! $retur->id_jurnal
                && $retur->status_posting !== 'T'
                && $retur->jenis_penyelesaian !== 'ganti_barang';

            if ($retur->status !== 'diajukan' && ! $returSelesaiTanpaJurnal) {
                throw new \Exception('Retur ini tidak menunggu proses Akuntansi.');
            }

            if (! $retur->diajukan_jurnal_pada) {
                throw new \Exception('Retur ini belum diajukan ke Akuntansi.');
            }

            $retur->loadMissing(['pembelian.unitUsaha', 'pembelian.pihak']);
            $pembelian = $retur->pembelian;

            if (!$pembelian) {
                throw new \Exception('Pembelian untuk retur tidak ditemukan.');
            }

            $isConsignmentIntake = $pembelian->sumber_pembelian === 'pengambilan_konsinyasi';
            $transactionCode = match ($retur->jenis_penyelesaian) {
                'uang' => 'RBU',
                'potong_hutang' => $isConsignmentIntake ? 'RBK' : 'RBH',
                'ganti_barang' => null,
                default => throw new \Exception('Jenis penyelesaian tidak dikenal.'),
            };

            $jurnal = null;

            if (! $returSelesaiTanpaJurnal && $retur->jenis_penyelesaian === 'ganti_barang') {
                foreach ($retur->detail as $detail) {
                    StokService::keluarBarang(
                        $pembelian->id_entitas,
                        $pembelian->id_gudang,
                        $detail->id_barang,
                        (float) $detail->qty_dasar,
                        (int) $retur->id_retur,
                    );
                    StokService::masukBarang(
                        $pembelian->id_entitas,
                        $pembelian->id_gudang,
                        $detail->id_barang,
                        (float) $detail->qty_dasar,
                        (float) $detail->hpp_rata2,
                        (int) $retur->id_retur,
                        'RETUR_PEMBELIAN_GANTI',
                    );
                }
            } elseif ($transactionCode) {
                $hutangTerkait = null;
                if (! $returSelesaiTanpaJurnal && $retur->jenis_penyelesaian === 'potong_hutang') {
                    $hutangTerkait = Hutang::where('sumber_tipe', 'PEMBELIAN')
                        ->where('sumber_id', $pembelian->id_pembelian)
                        ->lockForUpdate()
                        ->first();

                    if (! $hutangTerkait) {
                        throw new \Exception('Catatan hutang untuk transaksi pembelian ini tidak ditemukan.');
                    }

                    $sisaHutang = (float) $hutangTerkait->sisa();
                    if ((float) $retur->total_nilai > $sisaHutang + 0.001) {
                        throw new \Exception(
                            'Nilai retur Rp ' . number_format((float) $retur->total_nilai, 0, ',', '.')
                            . ' melebihi sisa hutang Rp ' . number_format($sisaHutang, 0, ',', '.')
                            . '. Gunakan penyelesaian ganti uang atau ganti barang.'
                        );
                    }
                }

                $kasBankId = $idKasBank;
                if ($retur->jenis_penyelesaian === 'uang' && !$kasBankId) {
                    $kasBankId = KasBank::where('id_entitas', $pembelian->id_entitas)
                        ->where('is_active', true)
                        ->value('id_kas_bank');
                }

                // Kurangi saldo hutang di DB utama SEBELUM posting ke DB akuntansi tenant
                // agar jika gagal tidak meninggalkan jurnal yatim (jika jurnal gagal, DB utama ikut rollback).
                if (! $returSelesaiTanpaJurnal && $retur->jenis_penyelesaian === 'potong_hutang') {
                    $hutang = $hutangTerkait ?? Hutang::where('sumber_tipe', 'PEMBELIAN')
                        ->where('sumber_id', $pembelian->id_pembelian)
                        ->first();

                    if ($hutang) {
                        $nilaiAwal = max(0, round((float) $hutang->nilai_awal - (float) $retur->total_nilai, 2));
                        $terbayar = (float) $hutang->nilai_terbayar;
                        $hutang->update([
                            'nilai_awal' => $nilaiAwal,
                            'status' => $terbayar >= $nilaiAwal - 0.001
                                ? 'lunas'
                                : ($terbayar > 0 ? 'sebagian' : 'belum_lunas'),
                        ]);
                    }
                }

                if ($kasBankId || $retur->jenis_penyelesaian === 'potong_hutang') {
                    $payload = [
                        'tanggal_jurnal' => $retur->tgl_retur,
                        'nomor_nota' => $retur->kode_retur,
                        'total_nilai' => (float) $retur->total_nilai,
                        'id_kas_bank' => $kasBankId,
                        'kode_unit' => $pembelian->unitUsaha?->kode_unit_usaha,
                        'id_pihak' => $pembelian->id_pihak,
                    ];

                    $jurnal = app(JurnalService::class)->posting(
                        $transactionCode,
                        $payload,
                        ReturPembelian::class,
                        (int) $retur->id_retur,
                        "Retur {$retur->jenis_penyelesaian} untuk {$pembelian->kode_pembelian}",
                        $pembelian->id_entitas,
                    );
                }
            }

            $retur->update([
                'status' => 'selesai',
                'status_posting' => $jurnal ? 'T' : 'F',
                'id_jurnal' => $jurnal?->id_jurnal,
            ]);

            DB::commit();

            return $retur->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private static function generatePurchaseCode(
        int $idEntitas,
        string $tanggal
    ): string {
        $tahun = date('Y', strtotime($tanggal));
        $bulan = date('m', strtotime($tanggal));

        $last = Pembelian::where('id_entitas', $idEntitas)
            ->whereYear('created_at', $tahun)
            ->whereMonth('created_at', $bulan)
            ->orderByDesc('id_pembelian')
            ->first();

        $seq = 1;

        if (
            $last
            && preg_match(
                '/(\d+)$/',
                $last->kode_pembelian,
                $matches
            )
        ) {
            $seq = (int) $matches[1] + 1;
        }

        return sprintf(
            'PO/%04d%02d/%04d',
            $tahun,
            $bulan,
            $seq
        );
    }

    private static function generateReturnCode(
        int $idEntitas,
        string $tanggal
    ): string {
        $tahun = date('Y', strtotime($tanggal));
        $bulan = date('m', strtotime($tanggal));

        $last = ReturPembelian::where('id_entitas', $idEntitas)
            ->whereYear('created_at', $tahun)
            ->whereMonth('created_at', $bulan)
            ->orderByDesc('id_retur')
            ->first();

        $seq = 1;

        if (
            $last
            && preg_match(
                '/(\d+)$/',
                $last->kode_retur,
                $matches
            )
        ) {
            $seq = (int) $matches[1] + 1;
        }

        return sprintf(
            'RET/%04d%02d/%04d',
            $tahun,
            $bulan,
            $seq
        );
    }
}

