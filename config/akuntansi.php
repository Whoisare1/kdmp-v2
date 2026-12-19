<?php

/**
 * Template default setting_jurnal per jenis transaksi (konsep dosen).
 *
 * Satu-satunya sumber template di aplikasi. Saat database akuntansi entitas
 * (kdmp_acc_{id}) dibuat/disinkronkan, baris-baris ini otomatis di-seed ke
 * tabel `setting_jurnal` di database tenant tersebut (tanpa menimpa jenis
 * transaksi yang sudah dikustomisasi entitas).
 *
 * Format setiap baris: [kode_anak, sisi ('D'|'K'), nilai ('NILAI'|'HPP')]
 * Seluruh kode_anak wajib merujuk ke master_coa standar dosen (70 akun).
 */
return [
    /*
     * Integrasi cPanel UAPI (opsional, khusus shared hosting cPanel seperti Rumahweb).
     * Jika CPANEL_HOST, CPANEL_USER, dan CPANEL_API_TOKEN diisi di .env, penambahan
     * entitas baru otomatis membuat database fisik + assign ALL PRIVILEGES via cPanel API.
     */
    'cpanel' => [
        'host' => env('CPANEL_HOST', ''),
        'port' => env('CPANEL_PORT', 2083),
        'username' => env('CPANEL_USER', ''),
        'api_token' => env('CPANEL_API_TOKEN', ''),
        'db_user' => env('CPANEL_DB_USER', ''),
        'verify_ssl' => env('CPANEL_VERIFY_SSL'),
        'timeout' => env('CPANEL_TIMEOUT', 20),
    ],

    'setting_jurnal_default' => [
        // ===== PENJUALAN (POS / KASIR) =====
        'JTW' => [ // Jual Tunai Warga
            ['1111',  'D', 'NILAI'], // Kas
            ['41',    'K', 'NILAI'], // Pendapatan Penjualan
            ['431',   'D', 'HPP'],   // HPP Sembako
            ['11231', 'K', 'HPP'],   // Persediaan Bahan Jadi - Sembako
        ],
        'JTFW' => [ // Jual Transfer Warga
            ['11121', 'D', 'NILAI'], // Bank A (diganti kode_kas_bank pilihan kasir)
            ['41',    'K', 'NILAI'], // Pendapatan Penjualan
            ['431',   'D', 'HPP'],   // HPP Sembako
            ['11231', 'K', 'HPP'],   // Persediaan Bahan Jadi - Sembako
        ],
        'JKW' => [ // Jual Kredit Warga
            ['1132',  'D', 'NILAI'], // Piutang Dagang
            ['41',    'K', 'NILAI'], // Pendapatan Penjualan
            ['431',   'D', 'HPP'],   // HPP Sembako
            ['11231', 'K', 'HPP'],   // Persediaan Bahan Jadi - Sembako
        ],
        'RJU' => [ // Retur Penjualan - Diganti Uang
            ['4213',  'D', 'NILAI'], // Retur Penjualan
            ['1111',  'K', 'NILAI'], // Kas
            ['11231', 'D', 'HPP'],   // Persediaan Bahan Jadi - Sembako
            ['431',   'K', 'HPP'],   // HPP Sembako
        ],
        'RJP' => [ // Retur Penjualan - Potong Piutang
            ['4213',  'D', 'NILAI'], // Retur Penjualan
            ['1132',  'K', 'NILAI'], // Piutang Dagang
            ['11231', 'D', 'HPP'],   // Persediaan Bahan Jadi - Sembako
            ['431',   'K', 'HPP'],   // HPP Sembako
        ],

        // ===== PEMBELIAN =====
        'BL' => [ // Pembelian Tunai Umum (alias API)
            ['11231', 'D', 'NILAI'], // Persediaan
            ['1111',  'K', 'NILAI'], // Kas
        ],
        'BTU' => [ // Beli Tunai
            ['1123',  'D', 'NILAI'], // Persediaan Barang Jadi - Sembako
            ['1111',  'K', 'NILAI'], // Kas
        ],
        'BTF' => [ // Beli Transfer
            ['11231', 'D', 'NILAI'], // Persediaan
            ['11121', 'K', 'NILAI'], // Bank A (diganti kode_kas_bank)
        ],
        'BKR' => [ // Beli Kredit
            ['11231', 'D', 'NILAI'], // Persediaan
            ['2111',  'K', 'NILAI'], // Hutang Dagang
        ],
        'BPT' => [ // Beli Tunai dari Petani
            ['11231', 'D', 'NILAI'], // Persediaan
            ['1111',  'K', 'NILAI'], // Kas
        ],
        'KPN' => [ // Terima Konsinyasi dari Desa
            ['11231', 'D', 'NILAI'], // Persediaan
            ['2112',  'K', 'NILAI'], // Hutang Antar Desa (Barter/Konsinyasi)
        ],
        'RBU' => [ // Retur Beli - Diganti Uang
            ['1111',  'D', 'NILAI'], // Kas
            ['11231', 'K', 'NILAI'], // Persediaan
        ],
        'RBH' => [ // Retur Beli - Potong Hutang
            ['2111',  'D', 'NILAI'], // Hutang Dagang
            ['11231', 'K', 'NILAI'], // Persediaan
        ],
        'RBK' => [ // Retur Konsinyasi - Potong Hutang
            ['2112',  'D', 'NILAI'], // Hutang Antar Desa
            ['11231', 'K', 'NILAI'], // Persediaan
        ],

        // ===== KEUANGAN & KEANGGOTAAN =====
        'TPI' => [ // Terima Pelunasan Piutang
            ['1111',  'D', 'NILAI'], // Kas/Bank
            ['1132',  'K', 'NILAI'], // Piutang Dagang
        ],
        'BHU' => [ // Bayar Hutang
            ['2111',  'D', 'NILAI'], // Hutang Dagang
            ['1111',  'K', 'NILAI'], // Kas/Bank
        ],
        'SPK' => [ // Setor Simpanan Pokok / Modal Penyertaan
            ['1111',  'D', 'NILAI'], // Kas/Bank
            ['31',    'K', 'NILAI'], // Modal Awal (Penyertaan)
        ],
        'SWJ' => [ // Setor Simpanan Wajib
            ['1111',  'D', 'NILAI'], // Kas/Bank
            ['31',    'K', 'NILAI'], // Modal Awal (Penyertaan)
        ],
        'SSK' => [ // Setor Simpanan Sukarela
            ['1111',  'D', 'NILAI'], // Kas/Bank
            ['2111',  'K', 'NILAI'], // Hutang Jangka Pendek
        ],
        'TSK' => [ // Tarik Simpanan Sukarela
            ['2111',  'D', 'NILAI'], // Hutang Jangka Pendek
            ['1111',  'K', 'NILAI'], // Kas/Bank
        ],

        // ===== KONSINYASI ANTAR DESA =====
        'KTK' => [ // Kirim Titipan Konsinyasi (Pemilik)
            ['1133',  'D', 'HPP'],   // Piutang Antar Desa (Barter/Titipan)
            ['11231', 'K', 'HPP'],   // Persediaan
        ],
        'KJL' => [ // Jual Barang Titipan (Penerima)
            ['1111',  'D', 'NILAI'], // Kas/Bank
            ['2112',  'K', 'NILAI'], // Hutang Antar Desa
        ],
        'KAP' => [ // Akui Penjualan Titipan (Pemilik)
            ['1133',  'D', 'NILAI'], // Piutang Antar Desa
            ['41',    'K', 'NILAI'], // Pendapatan Penjualan
            ['431',   'D', 'HPP'],   // HPP
            ['11231', 'K', 'HPP'],   // Persediaan
        ],
        'KKM' => [ // Akui Imbalan Komisi (Pemilik)
            ['521',   'D', 'NILAI'], // Biaya Operasional
            ['1133',  'K', 'NILAI'], // Piutang Antar Desa
        ],
        'KST' => [ // Setor Hasil Titipan (Penerima)
            ['2112',  'D', 'NILAI'], // Hutang Antar Desa
            ['1111',  'K', 'NILAI'], // Kas/Bank
        ],
        'KTR' => [ // Terima Setoran Titipan (Pemilik)
            ['1111',  'D', 'NILAI'], // Kas/Bank
            ['1133',  'K', 'NILAI'], // Piutang Antar Desa
        ],
        'KRT' => [ // Retur Titipan ke Pemilik
            ['11231', 'D', 'HPP'],   // Persediaan
            ['1133',  'K', 'HPP'],   // Piutang Antar Desa
        ],
        'KSP' => [ // Susut Titipan - Beban Pemilik
            ['521',   'D', 'NILAI'], // Biaya Operasional
            ['1133',  'K', 'NILAI'], // Piutang Antar Desa
        ],
        'KSN' => [ // Susut Titipan - Beban Penerima
            ['521',   'D', 'NILAI'], // Biaya Operasional
            ['2112',  'K', 'NILAI'], // Hutang Antar Desa
        ],

        // ===== GUDANG & PENYESUAIAN =====
        'KR' => [ // Kerusakan Barang (alias API)
            ['521',   'D', 'NILAI'], // Biaya Operasional / Kerusakan
            ['11231', 'K', 'NILAI'], // Persediaan
        ],
        'KRG' => [ // Kerugian Persediaan
            ['521',   'D', 'NILAI'], // Biaya Operasional / Kerusakan
            ['11231', 'K', 'NILAI'], // Persediaan
        ],
        'OPK' => [ // Opname - Selisih Kurang
            ['521',   'D', 'NILAI'], // Biaya Operasional
            ['11231', 'K', 'NILAI'], // Persediaan
        ],
        'OPL' => [ // Opname - Selisih Lebih
            ['11231', 'D', 'NILAI'], // Persediaan
            ['441',   'K', 'NILAI'], // Pendapatan Lain-lain
        ],
        'PNB' => [ // Penerimaan Barang Non-Pembelian
            ['11231', 'D', 'NILAI'], // Persediaan
            ['441',   'K', 'NILAI'], // Pendapatan Lain-lain
        ],
    ],
];
