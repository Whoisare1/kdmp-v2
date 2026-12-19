<?php

namespace App\Services;

use App\Models\Tenant\Entitas;
use Database\Seeders\CoaV2Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TenantAkuntansiService — Mengelola isolasi Database-per-Tenant untuk modul Akuntansi V2.
 *
 * Filosofi Dosen:
 *   Setiap Entitas / Koperasi / Toko memiliki database fisik akuntansi sendiri (kdmp_acc_{id}).
 *   Database tersebut HANYA memuat 6 tabel (sesuai akunting_tables.sql dosen):
 *     1. master_coa      — bagan akun (dosen: coa)
 *     2. jurnal          — jurnal flat + saldo berjalan per baris
 *     3. buku_besar      — 12 bulan per akun (anak + induk), saldo pre-calculated
 *     4. neraca          — saldo tahunan N-1 dan N
 *     5. periode_tutup   — bulan yang sudah ditutup
 *     6. setting_jurnal  — aturan jurnal otomatis per jenis transaksi
 *   ditambah Stored Procedure. Tidak ada VIEW saldo berjalan dan tidak ada
 *   master_transaksi / master_detail_transaksi (digantikan setting_jurnal).
 */
class TenantAkuntansiService
{
    /**
     * Prefix nama database akuntansi per tenant.
     * Lokal default: `kdmp_acc_` -> `kdmp_acc_1`, `kdmp_acc_2`, ...
     * cPanel Rumahweb: set `DB_AKUNTANSI_PREFIX=usercpanel_kdmp_acc_` di .env
     * sehingga menjadi `usercpanel_kdmp_acc_1`, `usercpanel_kdmp_acc_2`, ...
     */
    public static function databasePrefix(): string
    {
        $prefix = (string) config('database.connections.akuntansi.tenant_prefix', 'kdmp_acc_');

        return $prefix !== '' ? $prefix : 'kdmp_acc_';
    }

    /**
     * Nama database akuntansi default (config:cache-safe).
     */
    public static function defaultDatabase(): string
    {
        if (config('database.connections.akuntansi.driver') === 'sqlite') {
            return (string) config('database.connections.sqlite.database');
        }

        $db = (string) config('database.connections.akuntansi.default_database', '');

        return $db !== '' ? $db : self::databasePrefix() . '1';
    }

    /**
     * Nama database akuntansi standar untuk ID entitas tertentu.
     */
    public static function defaultDatabaseNameForEntitas(int|string $idEntitas): string
    {
        if (config('database.connections.akuntansi.driver') === 'sqlite') {
            return self::defaultDatabase();
        }

        return self::databasePrefix() . $idEntitas;
    }

    /**
     * Cek apakah nama database tersimpan boleh dipakai langsung atau perlu mengikuti prefix aktif.
     */
    protected static function normalizeStoredDatabaseName(?string $storedName, int|string $idEntitas): string
    {
        $storedName = trim((string) $storedName);
        $legacyNames = ['', 'kdmp', 'kdmp_akuntansi_v2', 'kdmp_test'];
        $prefix = self::databasePrefix();

        // Jika masih kosong, legacy, atau bekas lokal `kdmp_acc_{id}` padahal hosting memakai prefix cPanel
        if (
            in_array($storedName, $legacyNames, true)
            || ($prefix !== 'kdmp_acc_' && $storedName === 'kdmp_acc_' . $idEntitas)
        ) {
            return self::defaultDatabaseNameForEntitas($idEntitas);
        }

        return $storedName;
    }

    /**
     * Tentukan nama database akuntansi untuk entitas tertentu.
     */
    public static function resolveDatabaseName(mixed $entitasOrId): string
    {
        if ($entitasOrId instanceof Entitas) {
            $entitas = $entitasOrId;
        } elseif (is_object($entitasOrId)) {
            if (isset($entitasOrId->id_entitas)) {
                return self::normalizeStoredDatabaseName($entitasOrId->database_akuntansi ?? null, $entitasOrId->id_entitas);
            }
            if (!empty($entitasOrId->database_akuntansi) && !in_array($entitasOrId->database_akuntansi, ['kdmp', 'kdmp_akuntansi_v2', 'kdmp_test'], true)) {
                return $entitasOrId->database_akuntansi;
            }
            $entitas = null;
        } elseif (is_numeric($entitasOrId)) {
            $entitas = Entitas::find($entitasOrId);
        } elseif (is_string($entitasOrId)) {
            $entitas = Entitas::where('api_key', $entitasOrId)
                ->orWhere('kode_entitas', $entitasOrId)
                ->first();
        } else {
            $entitas = null;
        }

        if ($entitas) {
            return self::normalizeStoredDatabaseName($entitas->database_akuntansi, $entitas->id_entitas);
        }

        return self::defaultDatabase();
    }

    /**
     * Beralih koneksi 'akuntansi' ke database fisik milik entitas aktif.
     */
    public static function switchToTenant(mixed $entitasOrId): string
    {
        if (config('database.connections.akuntansi.driver') === 'sqlite') {
            $dbName = self::defaultDatabase();
            Config::set('database.connections.akuntansi.database', $dbName);
            DB::purge('akuntansi');

            return $dbName;
        }

        $dbName = self::resolveDatabaseName($entitasOrId);

        Config::set('database.connections.akuntansi.database', $dbName);
        DB::purge('akuntansi');

        return $dbName;
    }

    /**
     * Kembalikan koneksi akuntansi ke default.
     */
    public static function resetConnection(): void
    {
        Config::set('database.connections.akuntansi.database', self::defaultDatabase());
        DB::purge('akuntansi');
    }

    /**
     * Validasi ketat nama database fisik (mencegah SQL injection / karakter ilegal di DDL & cPanel UAPI).
     */
    protected static function assertValidDatabaseName(string $dbName): string
    {
        if (! preg_match('/^[a-zA-Z0-9_]{1,64}$/', $dbName)) {
            throw new \InvalidArgumentException("Nama database akuntansi tidak valid: {$dbName}");
        }

        return $dbName;
    }

    /**
     * Buat dan inisialisasi database fisik akuntansi baru untuk entitas tertentu.
     */
    public static function provisionTenantDatabase(Entitas $entitas): string
    {
        // Dalam mode SQLite semua entitas memakai satu file yang sama. Skema
        // akuntansi dibuat melalui migration, bukan database-per-entitas MySQL.
        if (config('database.connections.akuntansi.driver') === 'sqlite') {
            self::switchToTenant($entitas);

            return self::defaultDatabase();
        }

        $dbName = self::assertValidDatabaseName(self::resolveDatabaseName($entitas));

        // 1. Buat database fisik di MySQL:
        //    - Jika cPanel UAPI dikonfigurasi (Rumahweb/shared hosting), buat DB + assign ALL PRIVILEGES otomatis via API cPanel.
        //    - Jika tidak (lokal XAMPP / VPS), gunakan CREATE DATABASE IF NOT EXISTS (aman bila dibatasi shared hosting).
        if (CpanelDatabaseService::isConfigured()) {
            CpanelDatabaseService::ensureDatabaseAndPrivileges($dbName);
        } else {
            try {
                DB::statement("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Lewati CREATE DATABASE {$dbName}: " . $e->getMessage());
            }
        }

        // 2. Simpan nama database ke tabel entitas di database utama
        if ($entitas->database_akuntansi !== $dbName) {
            $entitas->database_akuntansi = $dbName;
            $entitas->save();
        }

        // 3. Switch koneksi ke database baru tersebut
        self::switchToTenant($entitas);

        // 4. Buat 6 tabel akuntansi di database tenant (+ bersihkan objek lama)
        self::createTenantSchema($dbName);

        // 5. Buat Stored Procedures di database tenant
        self::createTenantStoredProcedures();

        // 6. Seed COA standar dosen jika tabel masih kosong
        self::seedTenantCoa();

        // 6b. Pastikan akun Biaya Penyusutan (55, 551-553) tersedia untuk tenant baru maupun lama
        self::ensureCoaPenyusutan((int) $entitas->id_entitas);

        // 7. Seed setting_jurnal default (jenis transaksi yang belum ada saja)
        self::seedTenantSettingJurnal();

        return $dbName;
    }

    /**
     * Buat seluruh database akuntansi untuk semua entitas terdaftar.
     * Pada shared hosting (cPanel), jika salah satu DB belum dibuat manual,
     * entitas lain yang DB-nya sudah tersedia tetap diproses.
     *
     * @return array<int, string>
     */
    public static function provisionAllTenants(): array
    {
        $entities = Entitas::all();
        $results = [];

        foreach ($entities as $entitas) {
            try {
                $results[$entitas->id_entitas] = self::provisionTenantDatabase($entitas);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning(
                    "Provisioning tenant akuntansi entitas {$entitas->id_entitas} gagal: " . $e->getMessage()
                );
            }
        }

        return $results;
    }

    /**
     * DDL 6 tabel akuntansi di database tenant.
     */
    protected static function createTenantSchema(string $dbName): void
    {
        // 0. Bersihkan objek konsep lama yang TIDAK dipakai lagi
        DB::connection('akuntansi')->statement('DROP VIEW IF EXISTS v_saldo_berjalan');
        DB::connection('akuntansi')->statement('DROP TABLE IF EXISTS master_detail_transaksi');
        DB::connection('akuntansi')->statement('DROP TABLE IF EXISTS master_transaksi');

        // 1. master_coa
        DB::connection('akuntansi')->statement("
            CREATE TABLE IF NOT EXISTS master_coa (
                kode_anak VARCHAR(10) NOT NULL PRIMARY KEY,
                kode_induk VARCHAR(10) NULL,
                nama_rekening VARCHAR(100) NOT NULL,
                posisi_normal ENUM('D', 'K') NOT NULL,
                is_transaction ENUM('T', 'F') NOT NULL DEFAULT 'T',
                kelompok VARCHAR(30) NOT NULL,
                is_kontra TINYINT(1) NOT NULL DEFAULT 0,
                level TINYINT NOT NULL DEFAULT 1,
                urutan_laporan SMALLINT NOT NULL DEFAULT 1,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                INDEX idx_coa_induk (kode_induk)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 2. jurnal (flat table). sumber: SA = saldo awal, TRX = transaksi, TTP = jurnal penutup
        DB::connection('akuntansi')->statement("
            CREATE TABLE IF NOT EXISTS jurnal (
                id_jurnal BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                id_entitas BIGINT UNSIGNED NULL,
                nota VARCHAR(50) NOT NULL,
                keterangan VARCHAR(255) NULL,
                tanggal_transaksi DATETIME NOT NULL,
                kode_induk VARCHAR(10) NULL,
                kode_anak VARCHAR(10) NOT NULL,
                debet DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                kredit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                saldo DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                status_posting TINYINT(1) NOT NULL DEFAULT 0,
                sumber VARCHAR(5) NOT NULL DEFAULT 'TRX',
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_jurnal_nota (nota),
                INDEX idx_jurnal_tgl (tanggal_transaksi),
                INDEX idx_jurnal_anak (kode_anak),
                INDEX idx_jurnal_posting (id_entitas, status_posting, tanggal_transaksi),
                CONSTRAINT fk_jurnal_coa FOREIGN KEY (kode_anak) REFERENCES master_coa (kode_anak)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Pastikan kolom sumber ada pada database tenant yang sudah terbuat sebelumnya
        if (! Schema::connection('akuntansi')->hasColumn('jurnal', 'sumber')) {
            DB::connection('akuntansi')->statement("
                ALTER TABLE jurnal ADD COLUMN sumber VARCHAR(5) NOT NULL DEFAULT 'TRX' AFTER status_posting
            ");
            DB::connection('akuntansi')->statement("UPDATE jurnal SET sumber = 'SA' WHERE nota LIKE 'SA-%'");
            DB::connection('akuntansi')->statement("UPDATE jurnal SET sumber = 'TTP' WHERE nota LIKE 'TTP-%' OR nota LIKE 'TUTUP-%'");
        }

        // 3. buku_besar (12 bulan, pre-calculated saldo + rollup induk)
        DB::connection('akuntansi')->statement("
            CREATE TABLE IF NOT EXISTS buku_besar (
                id_bukubesar BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                id_entitas BIGINT UNSIGNED NULL,
                tahun_jurnal YEAR NOT NULL,
                bulan_jurnal TINYINT UNSIGNED NOT NULL,
                kode_induk VARCHAR(10) NULL,
                kode_anak VARCHAR(10) NOT NULL,
                debet DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                kredit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                saldo DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY idx_bb_unique (id_entitas, tahun_jurnal, bulan_jurnal, kode_anak),
                INDEX idx_bb_periode (id_entitas, tahun_jurnal, bulan_jurnal),
                CONSTRAINT fk_bb_coa FOREIGN KEY (kode_anak) REFERENCES master_coa (kode_anak)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 4. neraca (tahunan N-1 & N)
        DB::connection('akuntansi')->statement("
            CREATE TABLE IF NOT EXISTS neraca (
                id_neraca BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                id_entitas BIGINT UNSIGNED NULL,
                tahun_jurnal YEAR NOT NULL,
                kode_induk VARCHAR(10) NULL,
                kode_anak VARCHAR(10) NOT NULL,
                debet DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                kredit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                saldo DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY idx_neraca_unique (id_entitas, tahun_jurnal, kode_anak),
                CONSTRAINT fk_neraca_coa FOREIGN KEY (kode_anak) REFERENCES master_coa (kode_anak)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 5. periode_tutup (hanya mencatat bulan yang sudah ditutup)
        DB::connection('akuntansi')->statement("
            CREATE TABLE IF NOT EXISTS periode_tutup (
                tahun_jurnal YEAR NOT NULL,
                bulan_jurnal TINYINT UNSIGNED NOT NULL,
                tgl_tutup DATETIME NOT NULL,
                user_tutup VARCHAR(100) NOT NULL,
                PRIMARY KEY (tahun_jurnal, bulan_jurnal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 6. setting_jurnal (aturan jurnal otomatis per jenis transaksi)
        DB::connection('akuntansi')->statement("
            CREATE TABLE IF NOT EXISTS setting_jurnal (
                jenis_trx VARCHAR(20) NOT NULL,
                urut TINYINT UNSIGNED NOT NULL,
                kode_anak VARCHAR(10) NOT NULL,
                sisi CHAR(1) NOT NULL,
                nilai VARCHAR(10) NOT NULL DEFAULT 'NILAI',
                PRIMARY KEY (jenis_trx, urut),
                CONSTRAINT fk_set_coa FOREIGN KEY (kode_anak) REFERENCES master_coa (kode_anak)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    }

    /**
     * Pastikan buku_besar & baris SA tahun $tahun tersedia bila tahun sebelumnya ($tahun - 1)
     * sudah terbentuk (mendukung operasional & grace period Jan-Mar tahun baru sebelum Tutup Buku).
     */
    public static function pastikanTahunTersedia(int $idEntitas, int $tahun): bool
    {
        self::switchToTenant($idEntitas);
        $conn = DB::connection('akuntansi');

        if ($conn->table('buku_besar')->where('tahun_jurnal', $tahun)->exists()) {
            return true;
        }

        // Hanya auto-perpanjang jika tahun sebelumnya (N-1) sudah ada datanya
        if ($conn->table('buku_besar')->where('tahun_jurnal', $tahun - 1)->exists()) {
            $conn->statement('CALL sp_perpanjang_v2(?, ?)', [$idEntitas, $tahun]);
            return true;
        }

        return false;
    }

    /**
     * Baca saldo berjalan akun langsung dari tabel buku_besar (TANPA SUM / VIEW).
     *
     * Mengembalikan array asosiatif [kode_anak => float saldo].
     */
    public static function getSaldoAkun(int $idEntitas, array $kodeAnaks, ?int $tahun = null, ?int $bulan = null): array
    {
        if (empty($kodeAnaks)) {
            return [];
        }

        self::switchToTenant($idEntitas);

        $tahun = $tahun ?? (int) date('Y');
        $bulan = $bulan ?? (int) date('n');

        $rows = DB::connection('akuntansi')->table('buku_besar')
            ->where('tahun_jurnal', $tahun)
            ->where('bulan_jurnal', $bulan)
            ->whereIn('kode_anak', $kodeAnaks)
            ->pluck('saldo', 'kode_anak');

        $hasil = [];
        foreach ($kodeAnaks as $kode) {
            if ($rows->has($kode)) {
                $hasil[$kode] = (float) $rows[$kode];
                continue;
            }

            // Fallback jika buku_besar tahun ini belum dibentuk: ambil saldo baris terakhir di jurnal
            $lastSaldo = DB::connection('akuntansi')->table('jurnal')
                ->where('kode_anak', $kode)
                ->where('status_posting', 1)
                ->orderByDesc('tanggal_transaksi')
                ->orderByDesc('id_jurnal')
                ->value('saldo');

            $hasil[$kode] = $lastSaldo !== null ? (float) $lastSaldo : 0.0;
        }

        return $hasil;
    }

    /**
     * Stored Procedures database tenant — port dari akunting_routines.sql (dosen).
     *
     *   sp_perpanjang_v2          : bentuk buku_besar 12 bulan + neraca tahun N (saldo dibawa dari Des N-1)
     *   sp_inisialisasi_buku_besar_v2 : alias sp_perpanjang_v2 (dipakai menu Saldo Awal)
     *   sp_input_saldo_awal_v2    : simpan 1 baris saldo awal (sumber = SA)
     *   sp_lempar_v2              : setting_jurnal -> jurnal (status_posting = 0)
     *   sp_post_baris_v2          : posting / batal 1 baris (saldo jurnal, buku besar, neraca, naik ke induk)
     *   sp_posting_jurnal_v2      : posting semua baris yang belum diposting (urut tanggal, id)
     *   sp_batal_v2               : batalkan 1 nota (posting -1 lalu hapus)
     *   sp_tutup_bulan_v2         : tutup 1 bulan -> catat ke periode_tutup
     *
     * Tidak ada VIEW / SUM saldo berjalan: saldo selalu dibaca langsung dari
     * kolom saldo di jurnal (per baris) atau buku_besar (per bulan).
     */
    protected static function createTenantStoredProcedures(): void
    {
        $conn = DB::connection('akuntansi');

        foreach ([
            'sp_perpanjang_v2', 'sp_inisialisasi_buku_besar_v2', 'sp_input_saldo_awal_v2',
            'sp_lempar_v2', 'sp_post_baris_v2', 'sp_posting_jurnal_v2', 'sp_batal_v2', 'sp_tutup_bulan_v2',
        ] as $sp) {
            $conn->unprepared("DROP PROCEDURE IF EXISTS {$sp}");
        }

        // ---------------------------------------------------------------
        // sp_perpanjang_v2: buku_besar 12 bulan tahun p_thn (saldo awal tiap
        // bulan = saldo Desember tahun sebelumnya) + salinan baris SA tiap
        // tgl 1 bulan 1..12 di jurnal (konsep dosen) + neraca p_thn-1 & p_thn.
        // Idempoten, aman dipanggil berulang.
        // ---------------------------------------------------------------
        $conn->unprepared("
        CREATE PROCEDURE sp_perpanjang_v2(IN p_id_entitas BIGINT, IN p_thn INT)
        BEGIN
            DECLARE i INT DEFAULT 1;
            DECLARE v_nota VARCHAR(50);
            DECLARE v_tgl  DATETIME;

            WHILE i <= 12 DO
                INSERT IGNORE INTO buku_besar
                    (id_entitas, tahun_jurnal, bulan_jurnal, kode_induk, kode_anak, debet, kredit, saldo, created_at, updated_at)
                SELECT p_id_entitas, p_thn, i, c.kode_induk, c.kode_anak, 0, 0, IFNULL(b.saldo, 0), NOW(), NOW()
                FROM master_coa c
                LEFT JOIN buku_besar b
                       ON b.kode_anak = c.kode_anak AND b.tahun_jurnal = p_thn - 1 AND b.bulan_jurnal = 12;

                SET v_nota = CONCAT('SA-', p_thn, LPAD(i, 2, '0'));
                SET v_tgl  = STR_TO_DATE(CONCAT(p_thn, '-', LPAD(i, 2, '0'), '-01 00:00:00'), '%Y-%m-%d %H:%i:%s');

                IF NOT EXISTS (SELECT 1 FROM jurnal WHERE nota = v_nota LIMIT 1)
                   AND EXISTS (SELECT 1 FROM buku_besar WHERE tahun_jurnal = p_thn - 1 AND bulan_jurnal = 12 AND saldo <> 0 LIMIT 1) THEN
                    INSERT INTO jurnal
                        (id_entitas, nota, keterangan, tanggal_transaksi, kode_induk, kode_anak,
                         debet, kredit, saldo, status_posting, sumber, created_at, updated_at)
                    SELECT p_id_entitas, v_nota, CONCAT('Saldo Awal Bulan ', LPAD(i, 2, '0'), '/', p_thn),
                           v_tgl, c.kode_induk, c.kode_anak, 0, 0, IFNULL(b.saldo, 0), 1, 'SA', NOW(), NOW()
                    FROM master_coa c
                    LEFT JOIN buku_besar b
                           ON b.kode_anak = c.kode_anak AND b.tahun_jurnal = p_thn - 1 AND b.bulan_jurnal = 12
                    WHERE c.is_transaction = 'T' AND IFNULL(b.saldo, 0) <> 0;
                END IF;

                SET i = i + 1;
            END WHILE;

            INSERT IGNORE INTO neraca
                (id_entitas, tahun_jurnal, kode_induk, kode_anak, debet, kredit, saldo, created_at, updated_at)
            SELECT p_id_entitas, p_thn - 1, c.kode_induk, c.kode_anak, 0, 0, 0, NOW(), NOW()
            FROM master_coa c;

            INSERT IGNORE INTO neraca
                (id_entitas, tahun_jurnal, kode_induk, kode_anak, debet, kredit, saldo, created_at, updated_at)
            SELECT p_id_entitas, p_thn, c.kode_induk, c.kode_anak, 0, 0, IFNULL(n.saldo, 0), NOW(), NOW()
            FROM master_coa c
            LEFT JOIN neraca n ON n.kode_anak = c.kode_anak AND n.tahun_jurnal = p_thn - 1;
        END
        ");

        $conn->unprepared("
        CREATE PROCEDURE sp_inisialisasi_buku_besar_v2(IN p_id_entitas BIGINT, IN p_tahun INT)
        BEGIN
            CALL sp_perpanjang_v2(p_id_entitas, p_tahun);
        END
        ");

        // ---------------------------------------------------------------
        // sp_post_baris_v2 (dosen: sp_post_baris). p_sg = 1 posting, -1 batal.
        //   a. saldo baris jurnal = saldo baris sebelumnya + mutasi
        //   b. baris jurnal sesudahnya ikut digeser (backdate)
        //   c-e. buku_besar (bulan >= M) & neraca (tahun >= N), naik ke induk
        // ---------------------------------------------------------------
        $conn->unprepared("
        CREATE PROCEDURE sp_post_baris_v2(IN p_id BIGINT, IN p_sg INT)
        BEGIN
            DECLARE v_ent  BIGINT;
            DECLARE v_anak VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_kode VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_ind  VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_tgl  DATETIME;
            DECLARE v_d, v_k, v_m, v_prev DECIMAL(18,2);
            DECLARE v_pos  CHAR(1);
            DECLARE v_src  VARCHAR(5);
            DECLARE v_thn, v_bln, v_ym, v_thn_nr INT;

            SELECT id_entitas, kode_anak, tanggal_transaksi, debet * p_sg, kredit * p_sg, sumber
              INTO v_ent, v_anak, v_tgl, v_d, v_k, v_src
              FROM jurnal WHERE id_jurnal = p_id;

            SET v_thn = YEAR(v_tgl);
            SET v_bln = MONTH(v_tgl);
            SET v_ym  = v_thn * 100 + v_bln;
            SET v_thn_nr = v_thn - IF(v_src = 'SA', 1, 0);   -- SA masuk neraca tahun n-1

            IF EXISTS (SELECT 1 FROM periode_tutup WHERE tahun_jurnal = v_thn AND bulan_jurnal = v_bln) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Periode sudah ditutup';
            END IF;

            IF NOT EXISTS (SELECT 1 FROM buku_besar WHERE tahun_jurnal = v_thn LIMIT 1) THEN
                CALL sp_perpanjang_v2(v_ent, v_thn);
            END IF;

            -- a. saldo jurnal
            SET v_pos = NULL;
            SELECT posisi_normal INTO v_pos FROM master_coa WHERE kode_anak = v_anak;
            SET v_m = IF(v_pos = 'D', v_d - v_k, v_k - v_d);

            IF p_sg = 1 THEN
                SET v_prev = IFNULL((SELECT saldo FROM jurnal
                                      WHERE kode_anak = v_anak AND status_posting = 1
                                        AND (tanggal_transaksi < v_tgl OR (tanggal_transaksi = v_tgl AND id_jurnal < p_id))
                                      ORDER BY tanggal_transaksi DESC, id_jurnal DESC LIMIT 1), 0);
                UPDATE jurnal SET saldo = v_prev + v_m, status_posting = 1, updated_at = NOW() WHERE id_jurnal = p_id;
            ELSE
                UPDATE jurnal SET saldo = 0, status_posting = 0, updated_at = NOW() WHERE id_jurnal = p_id;
            END IF;

            -- b. jurnal bertanggal lebih besar
            UPDATE jurnal SET saldo = saldo + v_m
             WHERE kode_anak = v_anak AND status_posting = 1
               AND (tanggal_transaksi > v_tgl OR (tanggal_transaksi = v_tgl AND id_jurnal > p_id));

            -- c-e. buku besar & neraca, naik ke induk sampai root
            SET v_kode = v_anak;
            WHILE v_kode IS NOT NULL DO
                SET v_ind = NULL, v_pos = NULL;
                SELECT posisi_normal, NULLIF(kode_induk, '') INTO v_pos, v_ind FROM master_coa WHERE kode_anak = v_kode;
                IF v_pos IS NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rekening induk tidak ditemukan di COA';
                END IF;
                SET v_m = IF(v_pos = 'D', v_d - v_k, v_k - v_d);

                UPDATE buku_besar
                   SET debet  = debet  + IF(tahun_jurnal = v_thn AND bulan_jurnal = v_bln, v_d, 0),
                       kredit = kredit + IF(tahun_jurnal = v_thn AND bulan_jurnal = v_bln, v_k, 0),
                       saldo  = saldo  + v_m,
                       updated_at = NOW()
                 WHERE kode_anak = v_kode AND (tahun_jurnal * 100 + bulan_jurnal) >= v_ym;

                UPDATE neraca
                   SET debet  = debet  + IF(tahun_jurnal = v_thn_nr, v_d, 0),
                       kredit = kredit + IF(tahun_jurnal = v_thn_nr, v_k, 0),
                       saldo  = saldo  + v_m,
                       updated_at = NOW()
                 WHERE kode_anak = v_kode AND tahun_jurnal >= v_thn_nr;

                SET v_kode = v_ind;
            END WHILE;
        END
        ");

        // ---------------------------------------------------------------
        // sp_posting_jurnal_v2 (dosen: sp_posting). Ambil baris belum posting
        // urut tanggal, id -> sp_post_baris_v2. p_nota NULL = semua nota.
        // p_id_entitas dipertahankan demi kompatibilitas pemanggil.
        // ---------------------------------------------------------------
        $conn->unprepared("
        CREATE PROCEDURE sp_posting_jurnal_v2(IN p_id_entitas BIGINT, IN p_nota VARCHAR(50) COLLATE utf8mb4_unicode_ci)
        BEGIN
            DECLARE v_id BIGINT;
            l_baris: LOOP
                SET v_id = (SELECT id_jurnal FROM jurnal
                             WHERE status_posting = 0 AND (p_nota IS NULL OR nota = p_nota)
                             ORDER BY tanggal_transaksi, id_jurnal LIMIT 1);
                IF v_id IS NULL THEN LEAVE l_baris; END IF;
                CALL sp_post_baris_v2(v_id, 1);
            END LOOP;
        END
        ");

        // ---------------------------------------------------------------
        // sp_lempar_v2 (dosen: sp_lempar). setting_jurnal -> jurnal (belum posting).
        //   p_nilai : nilai utama transaksi ; p_hpp : nilai HPP
        //   p_kas   : (opsional) akun kas/bank pilihan kasir, menggantikan
        //             akun kas default (anak dari 111 / 1112) di setting.
        // ---------------------------------------------------------------
        $conn->unprepared("
        CREATE PROCEDURE sp_lempar_v2(
            IN p_id_entitas BIGINT,
            IN p_nota  VARCHAR(50)  COLLATE utf8mb4_unicode_ci,
            IN p_tgl   DATETIME,
            IN p_jenis VARCHAR(20)  COLLATE utf8mb4_unicode_ci,
            IN p_nilai DECIMAL(18,2),
            IN p_hpp   DECIMAL(18,2),
            IN p_kas   VARCHAR(10)  COLLATE utf8mb4_unicode_ci,
            IN p_ket   VARCHAR(255) COLLATE utf8mb4_unicode_ci
        )
        BEGIN
            IF EXISTS (SELECT 1 FROM periode_tutup WHERE tahun_jurnal = YEAR(p_tgl) AND bulan_jurnal = MONTH(p_tgl)) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Periode sudah ditutup';
            END IF;
            IF EXISTS (SELECT 1 FROM jurnal WHERE nota = p_nota) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Nota sudah ada';
            END IF;
            IF NOT EXISTS (SELECT 1 FROM setting_jurnal WHERE jenis_trx = p_jenis) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Setting jurnal untuk jenis transaksi ini belum ada';
            END IF;

            INSERT INTO jurnal
                (id_entitas, nota, keterangan, tanggal_transaksi, kode_induk, kode_anak,
                 debet, kredit, saldo, status_posting, sumber, created_at, updated_at)
            SELECT p_id_entitas, p_nota, IFNULL(p_ket, p_jenis), p_tgl, NULL,
                   IF(p_kas IS NOT NULL AND p_kas <> '' AND c.kode_induk IN ('111', '1112'), p_kas, s.kode_anak),
                   IF(s.sisi = 'D', IF(s.nilai = 'HPP', p_hpp, p_nilai), 0),
                   IF(s.sisi = 'K', IF(s.nilai = 'HPP', p_hpp, p_nilai), 0),
                   0, 0, 'TRX', NOW(), NOW()
            FROM setting_jurnal s
            JOIN master_coa c ON c.kode_anak = s.kode_anak AND c.is_transaction = 'T'
            WHERE s.jenis_trx = p_jenis
              AND IF(s.nilai = 'HPP', p_hpp, p_nilai) <> 0
            ORDER BY s.urut;

            UPDATE jurnal j JOIN master_coa c ON c.kode_anak = j.kode_anak
               SET j.kode_induk = c.kode_induk
             WHERE j.nota = p_nota;

            IF (SELECT IFNULL(SUM(debet - kredit), 1) FROM jurnal WHERE nota = p_nota) <> 0 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jurnal tidak seimbang atau setting kosong';
            END IF;
        END
        ");

        // ---------------------------------------------------------------
        // sp_batal_v2 (dosen: sp_batal). Posting -1 lalu hapus nota.
        // Jurnal saldo awal (SA) / penutup (TTP) tidak bisa dibatalkan.
        // ---------------------------------------------------------------
        $conn->unprepared("
        CREATE PROCEDURE sp_batal_v2(IN p_nota VARCHAR(50) COLLATE utf8mb4_unicode_ci)
        BEGIN
            DECLARE v_id BIGINT;
            IF EXISTS (SELECT 1 FROM jurnal WHERE nota = p_nota AND sumber <> 'TRX') THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jurnal saldo awal / penutup tidak bisa dibatalkan';
            END IF;
            l_batal: LOOP
                SET v_id = (SELECT id_jurnal FROM jurnal
                             WHERE nota = p_nota AND status_posting = 1 ORDER BY id_jurnal DESC LIMIT 1);
                IF v_id IS NULL THEN LEAVE l_batal; END IF;
                CALL sp_post_baris_v2(v_id, -1);
            END LOOP;
            DELETE FROM jurnal WHERE nota = p_nota;
        END
        ");

        // ---------------------------------------------------------------
        // sp_tutup_bulan_v2 (dosen: sp_tutup_bulan) -> periode_tutup
        // ---------------------------------------------------------------
        $conn->unprepared("
        CREATE PROCEDURE sp_tutup_bulan_v2(
            IN p_tahun INT,
            IN p_bulan INT,
            IN p_user  VARCHAR(100) COLLATE utf8mb4_unicode_ci
        )
        BEGIN
            DECLARE v_d0  DATETIME;
            DECLARE v_sel DECIMAL(18,2);
            SET v_d0 = STR_TO_DATE(CONCAT(p_tahun, '-', LPAD(p_bulan, 2, '0'), '-01'), '%Y-%m-%d');

            IF NOT EXISTS (SELECT 1 FROM buku_besar WHERE tahun_jurnal = p_tahun AND bulan_jurnal = p_bulan) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Periode belum dibentuk (saldo awal belum dibuat)';
            END IF;
            IF EXISTS (SELECT 1 FROM periode_tutup WHERE tahun_jurnal = p_tahun AND bulan_jurnal = p_bulan) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Bulan sudah ditutup';
            END IF;
            IF EXISTS (SELECT 1 FROM buku_besar b
                        WHERE (b.tahun_jurnal * 100 + b.bulan_jurnal) < (p_tahun * 100 + p_bulan)
                          AND NOT EXISTS (SELECT 1 FROM periode_tutup t
                                           WHERE t.tahun_jurnal = b.tahun_jurnal AND t.bulan_jurnal = b.bulan_jurnal)) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Bulan sebelumnya belum ditutup';
            END IF;
            IF EXISTS (SELECT 1 FROM jurnal
                        WHERE status_posting = 0
                          AND tanggal_transaksi >= v_d0 AND tanggal_transaksi < DATE_ADD(v_d0, INTERVAL 1 MONTH)) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Masih ada jurnal belum diposting';
            END IF;

            SELECT IFNULL(SUM(IF(c.posisi_normal = 'D', b.saldo, -b.saldo)), 0) INTO v_sel
              FROM buku_besar b JOIN master_coa c ON c.kode_anak = b.kode_anak
             WHERE b.tahun_jurnal = p_tahun AND b.bulan_jurnal = p_bulan AND c.is_transaction = 'T';
            IF v_sel <> 0 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Neraca saldo tidak seimbang';
            END IF;

            INSERT INTO periode_tutup (tahun_jurnal, bulan_jurnal, tgl_tutup, user_tutup)
            VALUES (p_tahun, p_bulan, NOW(), IFNULL(p_user, CURRENT_USER()));
        END
        ");

        // ---------------------------------------------------------------
        // sp_input_saldo_awal_v2: 1 baris saldo awal (sumber SA), langsung
        // terposting ke 12 bulan buku_besar + salinan baris SA tgl 1 bulan
        // 1..12 di jurnal (sesuai sp_sa_buat dosen) + neraca N-1 dan N.
        // ---------------------------------------------------------------
        $conn->unprepared("
        CREATE PROCEDURE sp_input_saldo_awal_v2(
            IN p_id_entitas BIGINT,
            IN p_tahun INT,
            IN p_kode_anak VARCHAR(10) COLLATE utf8mb4_unicode_ci,
            IN p_debet DECIMAL(18,2),
            IN p_kredit DECIMAL(18,2),
            IN p_keterangan VARCHAR(255) COLLATE utf8mb4_unicode_ci
        )
        BEGIN
            DECLARE v_kode  VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_ind   VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_induk VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_pos   CHAR(1);
            DECLARE v_m     DECIMAL(18,2);
            DECLARE i       INT DEFAULT 2;

            CALL sp_perpanjang_v2(p_id_entitas, p_tahun);

            SELECT kode_induk, posisi_normal INTO v_induk, v_pos FROM master_coa WHERE kode_anak = p_kode_anak;
            SET v_m = IF(v_pos = 'D', p_debet - p_kredit, p_kredit - p_debet);

            -- Baris Saldo Awal bulan 1 (Januari)
            INSERT INTO jurnal
                (id_entitas, nota, keterangan, tanggal_transaksi, kode_induk, kode_anak,
                 debet, kredit, saldo, status_posting, sumber, created_at, updated_at)
            VALUES
                (p_id_entitas, CONCAT('SA-', p_tahun, '01'), IFNULL(p_keterangan, 'Saldo Awal Tahun'),
                 STR_TO_DATE(CONCAT(p_tahun, '-01-01 00:00:00'), '%Y-%m-%d %H:%i:%s'),
                 v_induk, p_kode_anak, p_debet, p_kredit, v_m, 1, 'SA', NOW(), NOW());

            -- Copas baris Saldo Awal ke tgl 1 bulan 2..12 (otomatis ikut digeser sp_post_baris_v2)
            WHILE i <= 12 DO
                INSERT INTO jurnal
                    (id_entitas, nota, keterangan, tanggal_transaksi, kode_induk, kode_anak,
                     debet, kredit, saldo, status_posting, sumber, created_at, updated_at)
                VALUES
                    (p_id_entitas, CONCAT('SA-', p_tahun, LPAD(i, 2, '0')),
                     CONCAT('Saldo Awal Bulan ', LPAD(i, 2, '0'), '/', p_tahun),
                     STR_TO_DATE(CONCAT(p_tahun, '-', LPAD(i, 2, '0'), '-01 00:00:00'), '%Y-%m-%d %H:%i:%s'),
                     v_induk, p_kode_anak, 0, 0, v_m, 1, 'SA', NOW(), NOW());
                SET i = i + 1;
            END WHILE;

            SET v_kode = p_kode_anak;
            WHILE v_kode IS NOT NULL DO
                SET v_ind = NULL, v_pos = NULL;
                SELECT posisi_normal, NULLIF(kode_induk, '') INTO v_pos, v_ind FROM master_coa WHERE kode_anak = v_kode;
                IF v_pos IS NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rekening induk tidak ditemukan di COA';
                END IF;
                SET v_m = IF(v_pos = 'D', p_debet - p_kredit, p_kredit - p_debet);

                UPDATE buku_besar SET saldo = saldo + v_m, updated_at = NOW()
                 WHERE kode_anak = v_kode AND tahun_jurnal >= p_tahun;
                UPDATE neraca SET saldo = saldo + v_m, updated_at = NOW()
                 WHERE kode_anak = v_kode AND tahun_jurnal >= p_tahun - 1;

                SET v_kode = v_ind;
            END WHILE;
        END
        ");
    }

    /**
     * Seed 70 COA Standar V2 Dosen.
     */
    protected static function seedTenantCoa(): void
    {
        $count = DB::connection('akuntansi')->table('master_coa')->count();
        if ($count > 0) {
            return;
        }

        $rows = [
            // ROOT INDUK UTAMA
            ['0', null, 'BAGAN AKUN UTAMA', 'D', 'F', 'Aktiva', 0, 0],

            // 1. AKTIVA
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

            // 2. KEWAJIBAN
            ['2', '0', 'KEWAJIBAN', 'K', 'F', 'Kewajiban', 0, 1],
            ['21', '2', 'Hutang Jk Pendek', 'K', 'F', 'Kewajiban', 0, 2],
            ['2111', '21', 'Hutang Dagang', 'K', 'T', 'Kewajiban', 0, 3],
            ['2112', '21', 'Hutang Antar Desa (Barter)', 'K', 'T', 'Kewajiban', 0, 3],
            ['2113', '21', 'Hutang Pajak', 'K', 'F', 'Kewajiban', 0, 3],
            ['22', '2', 'Hutang JK Panjang', 'K', 'F', 'Kewajiban', 0, 2],
            ['2211', '22', 'Hutang Bank (Modal KDMP)', 'K', 'T', 'Kewajiban', 0, 3],

            // 3. MODAL
            ['3', '0', 'MODAL', 'K', 'F', 'Modal', 0, 1],
            ['31', '3', 'Modal Awal (Penyertaan)', 'K', 'T', 'Modal', 0, 2],
            ['32', '3', 'R/L Tahun Berjalan (SHU)', 'K', 'F', 'Modal', 0, 2],
            ['33', '3', 'R/L Tahun Lalu (SHU Ditahan)', 'K', 'F', 'Modal', 0, 2],

            // 4. PENDAPATAN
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

            // 5. BIAYA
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

        DB::connection('akuntansi')->table('master_coa')->insert($data);
    }

    /**
     * Pastikan akun Biaya Penyusutan V2 (55, 551, 552, 553) tersedia di master_coa,
     * buku_besar, dan neraca pada database tenant (aman untuk tenant yang sudah ada).
     */
    public static function ensureCoaPenyusutan(?int $idEntitas = null): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if ($idEntitas !== null) {
            self::switchToTenant($idEntitas);
        }

        $conn = DB::connection('akuntansi');

        // Hanya tambahkan jika COA V2 (induk Biaya '5') digunakan pada tenant ini
        if (! $conn->table('master_coa')->where('kode_anak', '5')->exists()) {
            return;
        }

        $akunPenyusutan = [
            ['55',  '5',  'Biaya Penyusutan',                      'D', 'F', 'Biaya', 0, 4, 71],
            ['551', '55', 'Biaya Penyusutan Gedung',               'D', 'T', 'Biaya', 0, 5, 72],
            ['552', '55', 'Biaya Penyusutan Komputer & Peralatan', 'D', 'T', 'Biaya', 0, 5, 73],
            ['553', '55', 'Biaya Penyusutan Kendaraan',            'D', 'T', 'Biaya', 0, 5, 74],
        ];

        $ditambahkan = [];
        foreach ($akunPenyusutan as $r) {
            if (! $conn->table('master_coa')->where('kode_anak', $r[0])->exists()) {
                $conn->table('master_coa')->insert([
                    'kode_anak'      => $r[0],
                    'kode_induk'     => $r[1],
                    'nama_rekening'  => $r[2],
                    'posisi_normal'  => $r[3],
                    'is_transaction' => $r[4],
                    'kelompok'       => $r[5],
                    'is_kontra'      => $r[6],
                    'level'          => $r[7],
                    'urutan_laporan' => $r[8],
                    'is_active'      => 1,
                ]);
                $ditambahkan[] = $r;
            }
        }

        // Lengkapi baris buku_besar & neraca untuk tahun yang sudah terlanjur diinisialisasi
        $tahunBukuBesar = $conn->table('buku_besar')->distinct()->pluck('tahun_jurnal');
        $tahunNeraca    = $conn->table('neraca')->distinct()->pluck('tahun_jurnal');
        $entitasTarget  = $idEntitas ?? (int) ($conn->table('buku_besar')->value('id_entitas') ?? 0);

        if ($entitasTarget > 0) {
            foreach ($akunPenyusutan as $r) {
                foreach ($tahunBukuBesar as $thn) {
                    $adaDiBb = $conn->table('buku_besar')
                        ->where('tahun_jurnal', $thn)
                        ->where('kode_anak', $r[0])
                        ->exists();
                    if ($adaDiBb) {
                        continue;
                    }
                    $rowsBb = [];
                    for ($bln = 1; $bln <= 12; $bln++) {
                        $rowsBb[] = [
                            'id_entitas'   => $entitasTarget,
                            'tahun_jurnal' => $thn,
                            'bulan_jurnal' => $bln,
                            'kode_induk'   => $r[1],
                            'kode_anak'    => $r[0],
                            'debet'        => 0,
                            'kredit'       => 0,
                            'saldo'        => 0,
                            'created_at'   => now(),
                            'updated_at'   => now(),
                        ];
                    }
                    $conn->table('buku_besar')->insertOrIgnore($rowsBb);
                }

                foreach ($tahunNeraca as $thn) {
                    $conn->table('neraca')->insertOrIgnore([
                        'id_entitas'   => $entitasTarget,
                        'tahun_jurnal' => $thn,
                        'kode_induk'   => $r[1],
                        'kode_anak'    => $r[0],
                        'debet'        => 0,
                        'kredit'       => 0,
                        'saldo'        => 0,
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Seed setting_jurnal tenant dari template default (config/akuntansi.php).
     *
     * Template hanya didefinisikan SATU kali di kode (config), lalu disalin ke
     * database akuntansi masing-masing entitas. Jenis transaksi yang sudah ada
     * di tenant tidak ditimpa, sehingga penyesuaian per entitas tetap aman.
     */
    public static function seedTenantSettingJurnal(): void
    {
        $conn = DB::connection('akuntansi');
        $sudahAda = $conn->table('setting_jurnal')->distinct()->pluck('jenis_trx')->all();
        $coaAda = $conn->table('master_coa')->pluck('kode_anak')->all();

        $rows = [];
        foreach (config('akuntansi.setting_jurnal_default', []) as $jenis => $baris) {
            if (in_array($jenis, $sudahAda, true)) {
                continue;
            }
            foreach ($baris as $i => [$kodeAnak, $sisi, $nilai]) {
                if (! in_array($kodeAnak, $coaAda, true)) {
                    continue 2; // akun belum ada di COA tenant -> lewati jenis ini
                }
                $rows[] = [
                    'jenis_trx' => $jenis,
                    'urut'      => $i + 1,
                    'kode_anak' => $kodeAnak,
                    'sisi'      => $sisi,
                    'nilai'     => $nilai,
                ];
            }
        }

        if ($rows) {
            $conn->table('setting_jurnal')->insert($rows);
        }
    }
}
