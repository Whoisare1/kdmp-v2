<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder Chart of Accounts (COA) V2
 * Struktur rekening hierarkis Induk-Anak (Bagan Akun Standar V2)
 */
class CoaV2Seeder extends Seeder
{
    public function run(): void
    {
        // [kode_anak, kode_induk, nama_rekening, posisi_normal, is_transaction, kelompok, is_kontra, level]
        $rows = [
            // ---------- ROOT INDUK UTAMA ----------
            ['0', null, 'BAGAN AKUN UTAMA', 'D', 'F', 'Aktiva', 0, 0],

            // ---------- 1. AKTIVA ----------
            ['1', '0', 'AKTIVA', 'D', 'F', 'Aktiva', 0, 1],
            ['11', '1', 'Aktiva Lancar', 'D', 'F', 'Aktiva', 0, 2],
            ['111', '11', 'Kas & Bank', 'D', 'F', 'Aktiva', 0, 3],
            ['1111', '111', 'Kas', 'D', 'T', 'Aktiva', 0, 4],
            ['1112', '111', 'Bank', 'D', 'F', 'Aktiva', 0, 4],
            ['11121', '1112', 'Bank A', 'D', 'T', 'Aktiva', 0, 5],
            ['11122', '1112', 'Bank B', 'D', 'T', 'Aktiva', 0, 5],
            ['11123', '1112', 'Bank C', 'D', 'T', 'Aktiva', 0, 5],

            ['112', '11', 'Persediaan', 'D', 'F', 'Aktiva', 0, 3],
            ['1121', '112', 'Bahan Mentah', 'D', 'F', 'Aktiva', 0, 4],
            ['11211', '1121', 'Bahan Mentah - Sembako / Tani', 'D', 'T', 'Aktiva', 0, 5],
            ['1122', '112', 'Bahan 1/2 Jadi', 'D', 'F', 'Aktiva', 0, 4],
            ['11221', '1122', 'Bahan 1/2 Jadi - Proses Kemas', 'D', 'T', 'Aktiva', 0, 5],
            ['1123', '112', 'Bahan Jadi', 'D', 'F', 'Aktiva', 0, 4],
            ['11231', '1123', 'Bahan Jadi - Sembako', 'D', 'T', 'Aktiva', 0, 5],
            ['11232', '1123', 'Bahan Jadi - Apotek (Obat)', 'D', 'T', 'Aktiva', 0, 5],

            ['113', '11', 'Piutang', 'D', 'F', 'Aktiva', 0, 3],
            ['1131', '113', 'Piutang Karyawan', 'D', 'T', 'Aktiva', 0, 4],
            ['1132', '113', 'Piutang Dagang', 'D', 'T', 'Aktiva', 0, 4],
            ['1133', '113', 'Piutang Antar Desa (Barter)', 'D', 'T', 'Aktiva', 0, 4],

            ['114', '11', 'Pajak Dibayar Dimuka', 'D', 'F', 'Aktiva', 0, 3],
            ['1141', '114', 'PPN Masukan (pembelian)', 'D', 'T', 'Aktiva', 0, 4],
            ['1142', '114', 'PPN Keluaran (penjualan)', 'K', 'T', 'Aktiva', 0, 4],
            ['1143', '114', 'Hutang PPH (pajak Penghasilan)', 'K', 'T', 'Aktiva', 0, 4],

            ['12', '1', 'Aktiva Tetap', 'D', 'F', 'Aktiva', 0, 2],
            ['1211', '12', 'Gedung', 'D', 'T', 'Aktiva', 0, 3],
            ['1212', '12', 'Penyusutan Gedung', 'K', 'T', 'Aktiva', 1, 3],
            ['1213', '12', 'Tanah', 'D', 'T', 'Aktiva', 0, 3],
            ['1214', '12', 'Komputer', 'D', 'T', 'Aktiva', 0, 3],
            ['1215', '12', 'Penyusutan Komputer', 'K', 'T', 'Aktiva', 1, 3],
            ['1216', '12', 'Kendaraan', 'D', 'T', 'Aktiva', 0, 3],
            ['1217', '12', 'Penyusutan Kendaraan', 'K', 'T', 'Aktiva', 1, 3],

            // ---------- 2. KEWAJIBAN ----------
            ['2', '0', 'KEWAJIBAN', 'K', 'F', 'Kewajiban', 0, 1],
            ['21', '2', 'Hutang Jk Pendek', 'K', 'F', 'Kewajiban', 0, 2],
            ['2111', '21', 'Hutang Dagang', 'K', 'T', 'Kewajiban', 0, 3],
            ['2112', '21', 'Hutang Antar Desa (Barter)', 'K', 'T', 'Kewajiban', 0, 3],
            ['2113', '21', 'Hutang Pajak', 'K', 'F', 'Kewajiban', 0, 3],
            ['22', '2', 'Hutang JK Panjang', 'K', 'F', 'Kewajiban', 0, 2],
            ['2211', '22', 'Hutang Bank (Modal KDMP)', 'K', 'T', 'Kewajiban', 0, 3],

            // ---------- 3. MODAL ----------
            ['3', '0', 'MODAL', 'K', 'F', 'Modal', 0, 1],
            ['31', '3', 'Modal Awal (Penyertaan)', 'K', 'T', 'Modal', 0, 2],
            ['32', '3', 'R/L Tahun Berjalan (SHU)', 'K', 'F', 'Modal', 0, 2],
            ['33', '3', 'R/L Tahun Lalu (SHU Ditahan)', 'K', 'F', 'Modal', 0, 2],

            // ---------- 4. PENDAPATAN (Menginduk ke R/L) ----------
            ['4', '33', 'PENDAPATAN', 'K', 'F', 'Pendapatan', 0, 3],
            ['41', '4', 'Pendapatan Penjualan', 'K', 'T', 'Pendapatan', 0, 4],
            ['42', '4', 'Potongan & Retur', 'D', 'F', 'Pendapatan', 1, 4],
            ['4211', '42', 'Potongan Pembelian', 'K', 'T', 'Pendapatan', 0, 5],
            ['4212', '42', 'Potongan Disc (Diskon Jual)', 'D', 'T', 'Pendapatan', 1, 5],
            ['4213', '42', 'Retur Penjualan (Barang Rusak)', 'D', 'T', 'Pendapatan', 1, 5],
            ['4214', '42', 'Retur Pembelian (Ke Supplier)', 'K', 'T', 'Pendapatan', 0, 5],

            ['43', '4', 'HARGA POKOK PENJUALAN', 'D', 'F', 'HPP', 0, 4],
            ['431', '43', 'HPP Sembako', 'D', 'T', 'HPP', 0, 5],
            ['432', '43', 'HPP Apotek', 'D', 'T', 'HPP', 0, 5],

            ['44', '4', 'PENDAPATAN LAIN', 'K', 'F', 'Pendapatan', 0, 4],
            ['441', '44', 'Pendapatan Lain-lain', 'K', 'T', 'Pendapatan', 0, 5],

            // ---------- 5. BIAYA (Menginduk ke R/L) ----------
            ['5', '33', 'BIAYA', 'D', 'F', 'Biaya', 0, 3],
            ['51', '5', 'Biaya Tetap', 'D', 'F', 'Biaya', 0, 4],
            ['511', '51', 'Gaji', 'D', 'T', 'Biaya', 0, 5],
            ['512', '51', 'Tunjangan', 'D', 'T', 'Biaya', 0, 5],

            ['52', '5', 'Biaya Operasional & Kantor', 'D', 'F', 'Biaya', 0, 4],
            ['521', '52', 'Biaya Kantor', 'D', 'T', 'Biaya', 0, 5],
            ['522', '52', 'Telp', 'D', 'T', 'Biaya', 0, 5],
            ['523', '52', 'Listrik', 'D', 'T', 'Biaya', 0, 5],
            ['524', '52', 'PAM', 'D', 'T', 'Biaya', 0, 5],
            ['525', '52', 'Bensin', 'D', 'T', 'Biaya', 0, 5],
            ['526', '52', 'Konsumsi', 'D', 'T', 'Biaya', 0, 5],

            ['53', '5', 'Biaya Lain-Lain', 'D', 'F', 'Biaya', 0, 4],
            ['531', '53', 'Entertain', 'D', 'T', 'Biaya', 0, 5],

            ['54', '5', 'Pajak', 'D', 'T', 'Biaya', 0, 4],

            ['55', '5', 'Biaya Penyusutan', 'D', 'F', 'Biaya', 0, 4],
            ['551', '55', 'Biaya Penyusutan Gedung', 'D', 'T', 'Biaya', 0, 5],
            ['552', '55', 'Biaya Penyusutan Komputer & Peralatan', 'D', 'T', 'Biaya', 0, 5],
            ['553', '55', 'Biaya Penyusutan Kendaraan', 'D', 'T', 'Biaya', 0, 5],
        ];

        $data = array_map(fn($r, $idx) => [
            'kode_anak'      => $r[0],
            'kode_induk'     => $r[1],
            'nama_rekening'  => $r[2],
            'posisi_normal'  => $r[3],
            'is_transaction' => $r[4],
            'kelompok'       => $r[5],
            'is_kontra'      => $r[6],
            'level'          => $r[7],
            'urutan_laporan' => $idx + 1,
            'is_active'      => 1,
        ], $rows, array_keys($rows));

        // Matikan foreign key checks agar bisa insert hierarkis dengan aman
        DB::statement('SET foreign_key_checks = 0');
        DB::table('master_coa')->truncate();
        DB::table('master_coa')->insert($data);
        DB::statement('SET foreign_key_checks = 1');
    }
}
