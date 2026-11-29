<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Hanya jalankan di MySQL / MariaDB (karena SQLite tidak support stored procedure penuh)
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            return;
        }

        // Drop stored procedure akuntansi V1 klasik jika masih ada
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_post_jurnal');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_tutup_tahun');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_jurnal_pembalik');

        // Drop stored procedure V2 jika ada (untuk replace)
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_inisialisasi_buku_besar_v2');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_posting_jurnal_v2');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_input_saldo_awal_v2');

        // 1. SP INISIALISASI BUKU BESAR 12 BULAN & NERACA TAHUNAN
        DB::unprepared("
        CREATE PROCEDURE sp_inisialisasi_buku_besar_v2(
            IN p_id_entitas INT,
            IN p_tahun INT
        )
        BEGIN
            DECLARE v_bulan INT DEFAULT 1;

            -- Inisialisasi buku_besar untuk 12 bulan (Januari s.d. Desember)
            WHILE v_bulan <= 12 DO
                INSERT IGNORE INTO buku_besar (
                    id_entitas, tahun_jurnal, bulan_jurnal, kode_induk, kode_anak,
                    debet, kredit, saldo, created_at, updated_at
                )
                SELECT 
                    p_id_entitas, p_tahun, v_bulan, c.kode_induk, c.kode_anak,
                    0.00, 0.00, 0.00, NOW(), NOW()
                FROM master_coa c;

                SET v_bulan = v_bulan + 1;
            END WHILE;

            -- Inisialisasi neraca untuk tahun N-1 dan tahun N
            INSERT IGNORE INTO neraca (
                id_entitas, tahun_jurnal, kode_induk, kode_anak,
                debet, kredit, saldo, created_at, updated_at
            )
            SELECT 
                p_id_entitas, p_tahun - 1, c.kode_induk, c.kode_anak,
                0.00, 0.00, 0.00, NOW(), NOW()
            FROM master_coa c;

            INSERT IGNORE INTO neraca (
                id_entitas, tahun_jurnal, kode_induk, kode_anak,
                debet, kredit, saldo, created_at, updated_at
            )
            SELECT 
                p_id_entitas, p_tahun, c.kode_induk, c.kode_anak,
                0.00, 0.00, 0.00, NOW(), NOW()
            FROM master_coa c;
        END;
        ");

        // 2. SP POSTING JURNAL, HITUNG SALDO, PERAMBATAN 12 BULAN, & ROLLUP INDUK
        DB::unprepared("
        CREATE PROCEDURE sp_posting_jurnal_v2(
            IN p_id_entitas INT,
            IN p_nota VARCHAR(50) COLLATE utf8mb4_unicode_ci
        )
        BEGIN
            DECLARE done INT DEFAULT FALSE;
            DECLARE v_id_jurnal BIGINT;
            DECLARE v_tanggal_transaksi DATETIME;
            DECLARE v_kode_induk VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_kode_anak VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_debet DECIMAL(18,2);
            DECLARE v_kredit DECIMAL(18,2);
            DECLARE v_posisi_normal VARCHAR(2) COLLATE utf8mb4_unicode_ci;
            DECLARE v_mutasi DECIMAL(18,2);
            DECLARE v_saldo_sebelumnya DECIMAL(18,2);
            DECLARE v_saldo_baru DECIMAL(18,2);
            DECLARE v_tahun INT;
            DECLARE v_bulan INT;
            DECLARE v_curr_induk VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_next_induk VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_induk_posisi VARCHAR(2) COLLATE utf8mb4_unicode_ci;
            DECLARE v_induk_mutasi DECIMAL(18,2);

            -- Cursor untuk mengambil baris jurnal yang status_posting = false
            DECLARE cur_jurnal CURSOR FOR 
                SELECT id_jurnal, tanggal_transaksi, kode_induk, kode_anak, debet, kredit
                FROM jurnal
                WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                  AND (p_nota IS NULL OR nota = p_nota)
                  AND status_posting = 0
                ORDER BY tanggal_transaksi ASC, id_jurnal ASC;

            DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

            OPEN cur_jurnal;

            read_loop: LOOP
                FETCH cur_jurnal INTO v_id_jurnal, v_tanggal_transaksi, v_kode_induk, v_kode_anak, v_debet, v_kredit;
                IF done THEN
                    LEAVE read_loop;
                END IF;

                -- 1. Baca posisi normal akun
                SET v_posisi_normal = (
                    SELECT posisi_normal 
                    FROM master_coa 
                    WHERE kode_anak = v_kode_anak 
                    LIMIT 1
                );

                -- Hitung nilai mutasi berdasarkan posisi normal
                IF v_posisi_normal = 'D' THEN
                    SET v_mutasi = v_debet - v_kredit;
                ELSE
                    SET v_mutasi = v_kredit - v_debet;
                END IF;

                -- 2. Cari saldo terakhir akun tersebut sebelum transaksi ini
                SET v_saldo_sebelumnya = (
                    SELECT saldo
                    FROM jurnal
                    WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                      AND kode_anak = v_kode_anak
                      AND status_posting = 1
                      AND tanggal_transaksi <= v_tanggal_transaksi
                      AND id_jurnal <> v_id_jurnal
                    ORDER BY tanggal_transaksi DESC, id_jurnal DESC
                    LIMIT 1
                );

                IF v_saldo_sebelumnya IS NULL THEN
                    SET v_saldo_sebelumnya = 0.00;
                END IF;

                SET v_saldo_baru = v_saldo_sebelumnya + v_mutasi;

                -- Update baris jurnal ini dengan saldo berjalan fisik dan tandai posted
                UPDATE jurnal
                SET saldo = v_saldo_baru,
                    status_posting = 1,
                    updated_at = NOW()
                WHERE id_jurnal = v_id_jurnal;

                -- 3. Koreksi Backdate: Jika ada transaksi akun ini setelah tanggal ini, sesuaikan saldonya
                UPDATE jurnal
                SET saldo = saldo + v_mutasi,
                    updated_at = NOW()
                WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                  AND kode_anak = v_kode_anak
                  AND status_posting = 1
                  AND tanggal_transaksi > v_tanggal_transaksi;

                -- 4. Perambatan ke Tabel BUKU BESAR 12 Bulan
                SET v_tahun = YEAR(v_tanggal_transaksi);
                SET v_bulan = MONTH(v_tanggal_transaksi);

                -- Pastikan struktur 12 bulan sudah terisi
                CALL sp_inisialisasi_buku_besar_v2(p_id_entitas, v_tahun);

                -- Update mutasi debet/kredit pada bulan transaksi (v_bulan)
                UPDATE buku_besar
                SET debet = debet + v_debet,
                    kredit = kredit + v_kredit,
                    updated_at = NOW()
                WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                  AND tahun_jurnal = v_tahun
                  AND bulan_jurnal = v_bulan
                  AND kode_anak = v_kode_anak;

                -- Update saldo merambat dari bulan transaksi s.d. bulan 12 (Desember)
                UPDATE buku_besar
                SET saldo = saldo + v_mutasi,
                    updated_at = NOW()
                WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                  AND tahun_jurnal = v_tahun
                  AND bulan_jurnal >= v_bulan
                  AND kode_anak = v_kode_anak;

                -- 5. Update Neraca Tahunan untuk Akun Anak
                UPDATE neraca
                SET debet = debet + v_debet,
                    kredit = kredit + v_kredit,
                    saldo = saldo + v_mutasi,
                    updated_at = NOW()
                WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                  AND tahun_jurnal = v_tahun
                  AND kode_anak = v_kode_anak;

                -- 6. Hierarchical Rollup ke Rekening Induk (Looping naik ke atas)
                SET v_curr_induk = v_kode_induk;

                WHILE (v_curr_induk IS NOT NULL AND v_curr_induk <> '0' AND v_curr_induk <> '') DO
                    -- Hitung mutasi spesifik untuk akun induk sesuai posisi normal akun induk
                    SET v_induk_posisi = (
                        SELECT posisi_normal 
                        FROM master_coa 
                        WHERE kode_anak = v_curr_induk 
                        LIMIT 1
                    );

                    IF v_induk_posisi = 'D' THEN
                        SET v_induk_mutasi = v_debet - v_kredit;
                    ELSE
                        SET v_induk_mutasi = v_kredit - v_debet;
                    END IF;

                    -- Update debet/kredit akun induk pada bulan transaksi
                    UPDATE buku_besar
                    SET debet = debet + v_debet,
                        kredit = kredit + v_kredit,
                        updated_at = NOW()
                    WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                      AND tahun_jurnal = v_tahun
                      AND bulan_jurnal = v_bulan
                      AND kode_anak = v_curr_induk;

                    -- Update saldo akun induk merambat dari bulan transaksi s.d. Desember
                    UPDATE buku_besar
                    SET saldo = saldo + v_induk_mutasi,
                        updated_at = NOW()
                    WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                      AND tahun_jurnal = v_tahun
                      AND bulan_jurnal >= v_bulan
                      AND kode_anak = v_curr_induk;

                    -- Update neraca tahunan untuk akun induk
                    UPDATE neraca
                    SET debet = debet + v_debet,
                        kredit = kredit + v_kredit,
                        saldo = saldo + v_induk_mutasi,
                        updated_at = NOW()
                    WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                      AND tahun_jurnal = v_tahun
                      AND kode_anak = v_curr_induk;

                    -- Lacak kode induk berikutnya
                    SET v_next_induk = (
                        SELECT kode_induk 
                        FROM master_coa 
                        WHERE kode_anak = v_curr_induk 
                        LIMIT 1
                    );

                    IF v_next_induk IS NULL THEN
                        SET v_next_induk = '0';
                    END IF;

                    -- Aturan Dosen: Pendapatan & Biaya diproses ke induknya (R/L Berjalan), tapi tidak ke MODAL (3)
                    IF (v_curr_induk IN ('32', '33', '34', '35') AND (v_next_induk = '3' OR v_next_induk = '0')) THEN
                        SET v_curr_induk = '0';
                    ELSE
                        SET v_curr_induk = v_next_induk;
                    END IF;
                END WHILE;

                -- Reset flag done agar fetch berikutnya tidak tertipu
                SET done = FALSE;

            END LOOP read_loop;

            CLOSE cur_jurnal;
        END;
        ");

        // 3. SP INPUT SALDO AWAL (Menyalin ke 12 Bulan Buku Besar & Neraca)
        DB::unprepared("
        CREATE PROCEDURE sp_input_saldo_awal_v2(
            IN p_id_entitas INT,
            IN p_tahun INT,
            IN p_kode_anak VARCHAR(10) COLLATE utf8mb4_unicode_ci,
            IN p_nominal DECIMAL(18,2)
        )
        BEGIN
            DECLARE v_kode_induk VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_posisi VARCHAR(2) COLLATE utf8mb4_unicode_ci;
            DECLARE v_debet DECIMAL(18,2) DEFAULT 0.00;
            DECLARE v_kredit DECIMAL(18,2) DEFAULT 0.00;
            DECLARE v_curr_induk VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_next_induk VARCHAR(10) COLLATE utf8mb4_unicode_ci;
            DECLARE v_induk_posisi VARCHAR(2) COLLATE utf8mb4_unicode_ci;
            DECLARE v_induk_mutasi DECIMAL(18,2);

            -- Pastikan buku besar 12 bulan dan neraca terinisialisasi
            CALL sp_inisialisasi_buku_besar_v2(p_id_entitas, p_tahun);

            SELECT kode_induk, posisi_normal INTO v_kode_induk, v_posisi
            FROM master_coa
            WHERE kode_anak = p_kode_anak
            LIMIT 1;

            IF v_posisi = 'D' THEN
                SET v_debet = p_nominal;
                SET v_kredit = 0.00;
            ELSE
                SET v_debet = 0.00;
                SET v_kredit = p_nominal;
            END IF;

            -- 1. Insert ke tabel jurnal per 1 Januari
            INSERT INTO jurnal (
                id_entitas, nota, keterangan, tanggal_transaksi, kode_induk, kode_anak,
                debet, kredit, saldo, status_posting, created_at, updated_at
            ) VALUES (
                p_id_entitas, CONCAT('SA-', p_tahun), 'Saldo Awal Periode',
                CONCAT(p_tahun, '-01-01 00:00:00'), v_kode_induk, p_kode_anak,
                v_debet, v_kredit, p_nominal, 1, NOW(), NOW()
            );

            -- 2. Update saldo di buku besar untuk 12 bulan penuh (Bulan 1 s.d. 12)
            UPDATE buku_besar
            SET saldo = p_nominal,
                debet = CASE WHEN bulan_jurnal = 1 THEN v_debet ELSE debet END,
                kredit = CASE WHEN bulan_jurnal = 1 THEN v_kredit ELSE kredit END,
                updated_at = NOW()
            WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
              AND tahun_jurnal = p_tahun
              AND kode_anak = p_kode_anak;

            -- 3. Update neraca untuk tahun N-1 dan tahun N
            UPDATE neraca
            SET saldo = p_nominal,
                debet = v_debet,
                kredit = v_kredit,
                updated_at = NOW()
            WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
              AND tahun_jurnal IN (p_tahun - 1, p_tahun)
              AND kode_anak = p_kode_anak;

            -- 4. Rollup ke rekening induk untuk 12 bulan di buku besar & neraca
            SET v_curr_induk = v_kode_induk;

            WHILE (v_curr_induk IS NOT NULL AND v_curr_induk <> '0' AND v_curr_induk <> '') DO
                UPDATE buku_besar
                SET saldo = saldo + p_nominal,
                    debet = CASE WHEN bulan_jurnal = 1 THEN debet + v_debet ELSE debet END,
                    kredit = CASE WHEN bulan_jurnal = 1 THEN kredit + v_kredit ELSE kredit END,
                    updated_at = NOW()
                WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                  AND tahun_jurnal = p_tahun
                  AND kode_anak = v_curr_induk;

                UPDATE neraca
                SET saldo = saldo + p_nominal,
                    debet = debet + v_debet,
                    kredit = kredit + v_kredit,
                    updated_at = NOW()
                WHERE (p_id_entitas IS NULL OR id_entitas = p_id_entitas)
                  AND tahun_jurnal IN (p_tahun - 1, p_tahun)
                  AND kode_anak = v_curr_induk;

                SET v_next_induk = '0';
                SELECT kode_induk INTO v_next_induk FROM master_coa WHERE kode_anak = v_curr_induk LIMIT 1;
                SET v_curr_induk = v_next_induk;
            END WHILE;
        END;
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_input_saldo_awal_v2');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_posting_jurnal_v2');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_inisialisasi_buku_besar_v2');
    }
};
