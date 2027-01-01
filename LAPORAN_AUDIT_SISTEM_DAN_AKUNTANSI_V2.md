# Laporan Audit Menyeluruh Sistem, Akuntansi V2, & Integrasi Lintas Modul

- **Tanggal Audit:** 30 November 2026
- **Branch Aktif:** `feature/akuntansiv2` (tersinkron dengan `origin/main` `e6abfd9`, sudah di-commit `f2bd282` dan di-push ke `origin/feature/akuntansiv2`)
- **Database Utama:** `kdmp_akuntansi_v2` (testing: `kdmp_test`)
- **Database Tenant Akuntansi V2:** `kdmp_acc_{id_entitas}` (terisolasi per entitas, 6 tabel + 8 Stored Procedure)

---

## 1. Ringkasan Eksekutif

| Aspek Audit | Status | Ringkasan |
| :--- | :---: | :--- |
| **Inti Akuntansi V2 (19 Test Cases)** | ✅ **LULUS 100%** | 19/19 test di `AuditAkuntansiV2KomprehensifTest` (10/10), `PenyusutanAsetV2Test` (3/3), `AkuntansiV2EndToEndTest` (4/4), dan `TutupBukuTest` (2/2) **LULUS 100%** (264+ assertions, Neraca selalu balance). |
| **Kompilasi Blade & Route** | ✅ **LULUS 100%** | Seluruh template Blade terkompilasi bersih (`view:cache`), seluruh route Akuntansi V2 & API V2 termuat normal. |
| **Migrasi Database (`main` + V2)** | ✅ **LULUS 100%** | 21 migrasi baru dari `main` + migrasi V2 berjalan mulus (`MIGRATE_EXIT=0`), termasuk sinkronisasi otomatis COA V2 `master_unit_usaha` (`11231`/`11232`/`431`/`432`). |
| **Lint Sintaks PHP Seluruh Proyek** | ✅ **LULUS (0 ERROR)** | Parse error `app/Services/StokService.php:666` (bawaan `origin/main`) **sudah diperbaiki** dan lolos `php -l`. Test `PembelianWajibModalAwalTest` (2/2) dan `SuperAdminAksesSemuaModulTest` (1/1 — semua halaman utama bebas 403/500) kembali hijau. |
| **Integrasi Modul Lain → Akuntansi V2** | ✅ **SELARAS & AMAN** | Alur Pembelian, Penjualan, Retur, Pelunasan, Kas, Outbox Gudang, Aset Tetap, Penyusutan, Tutup Buku, dan REST API V2 sudah selaras dengan COA & database tenant V2. |
| **Integrasi Modul Non-Akuntansi (Hulu ↔ Hilir)** | 🔴 **PERLU PERBAIKAN (LIHAT BAB 7)** | Ditemukan sejumlah putus jalur & bug nyata dari merge beberapa branch di `origin/main`: Pendataan Desa silo dari Perencanaan, `SurveySyncService` tidak cocok dengan form survei aktif, 2 jalur paralel Perencanaan→Gudang, scheduler pelepasan reservasi stok terhapus saat merge, bug stok/satuan Retur Pembelian & Penjualan, serta alur Konsinyasi yang terputus/tercampur di jalur `pengambilan_konsinyasi`. |

> **Kesimpulan Utama:**  
> 1. Dari sisi **Akuntansi V2**, seluruh mesin akuntansi, penyusutan otomatis, tutup buku, outbox gudang, multi-tenant, dan integrasinya **sudah matang, terverifikasi 100%, dan siap untuk PR**.  
> 2. Dari sisi **integrasi antar modul non-akuntansi** (Survei/Pendataan ↔ Perencanaan ↔ Gudang ↔ Pembelian ↔ Penjualan ↔ Konsinyasi), **belum sepenuhnya terintegrasi dengan mulus** karena adanya bentrokan hasil merge dan fitur paralel dari beberapa branch di `origin/main` (detail lengkap di **Bab 7**).

---

## 2. Pengujian Komprehensif Akuntansi V2 (Semua Skenario)

Pengujian dijalankan langsung terhadap **MariaDB + Stored Procedure V2 nyata** melalui 4 suite resmi (**19/19 PASS**):
- `tests/Feature/AuditAkuntansiV2KomprehensifTest.php` (**10/10 PASS**)
- `tests/Feature/PenyusutanAsetV2Test.php` (**3/3 PASS**)
- `tests/Feature/AkuntansiV2EndToEndTest.php` (**4/4 PASS**)
- `tests/Feature/TutupBukuTest.php` (**2/2 PASS**)

| No | Skenario Akuntansi yang Diuji | Hasil | Validasi Teknis yang Diverifikasi |
| :-: | :--- | :---: | :--- |
| **1** | **Saldo Awal 12 Bulan & Rollup Induk** | ✅ PASS | `sp_input_saldo_awal_v2` mempopulasi 12 bulan `buku_besar` (`SA-YYYY01`..`SA-YYYY12`), menaikkan saldo ke induk (`111` Kas & Bank = 60jt, `11` = 80jt, `12` = 24jt, `1` = 104jt, `2` = 4jt, `3` = 100jt), dan Neraca UI 100% balance. |
| **2** | **Validasi Jurnal Tidak Seimbang (Unbalance)** | ✅ PASS | Percobaan posting D ≠ K (100rb vs 90rb) ditolak otomatis dengan `JurnalTidakBalanceException`; tidak ada baris setengah masuk ke DB. |
| **3** | **Kas Masuk/Keluar, Mutasi Kas & Jurnal Majemuk (Multi-Baris)** | ✅ PASS | Mutasi `MTK` (Bank → Kas 2jt) & jurnal majemuk 3 baris (`523` Listrik + `524` PAM → `1111` Kas) memperbarui saldo berjalan & rollup `111`, Neraca tetap 100% balance. |
| **4** | **Transaksi Mundur (*Backdate Entry*)** | ✅ PASS | Input transaksi Nov duluan lalu input nota backdate bulan Mei: `buku_besar` **Jan–Apr utuh**, **Mei–Des ikut bergeser**, dan kolom `saldo` fisik pada baris `jurnal` bulan November otomatis digeser oleh `sp_post_baris_v2`. |
| **5** | **Jurnal Pembalik (`REV-...`) & Audit Trail** | ✅ PASS | Pembalikan nota `KSK-SALAH-01` via route `akuntansi.jurnal.balik` mempertahankan baris asli (jejak audit utuh), membuat `REV-KSK-SALAH-01` menukar D↔K, menetralkan saldo Kas & Listrik, serta menolak pembalikan ganda. |
| **6** | **Template Lintas Modul (Pembelian, Penjualan, Retur, Pelunasan, Konsinyasi)** | ✅ PASS | Diuji 13 kode transaksi (`BTU`, `BTF`, `BKR`, `BHU`, `RBH`, `RBU`, `JTW`, `JKW`, `TPI`, `RJU`, `KPN`, `KTK`, `KST`) pada unit `SEMBAKO` & `APOTEK`: **0 baris masuk ke header `1123`**, **0 HPP nyasar ke Gaji `511`**, HPP tepat di `431`/`432`, akun kontra `4213` (Retur Penjualan) mengurangi pendapatan, Neraca 100% balance. |
| **7** | **Outbox Gudang (`GudangJurnalService`)** | ✅ PASS | Antrean `KERUSAKAN` (`KRG`), `OPNAME_KURANG` (`OPK`), `OPNAME_LEBIH` (`OPL`), dan `PENERIMAAN` non-pembelian (`PNB`) sukses diposting menjadi `DIPOSTING`, idempoten (proses ulang = 0 duplikat), Neraca 100% balance. |
| **8** | **Aset Tetap Opsi A (Auto-Daftar Saldo Awal & Kas Keluar)** | ✅ PASS | Saldo Awal `1214`+`1215` (akumulasi awal) & `1213` (Tanah) otomatis masuk `aset_tetap`; Kas Keluar beli `1216` tanpa isi umur masuk dengan `umur_bulan = 0` (tidak disusutkan dulu); Jurnal Pembalik otomatis ubah status aset ke `dilepas`. |
| **9** | **Penyusutan Otomatis V2 (Garis Lurus, Residu, Habis Susut, Kontra-Aset)** | ✅ PASS | Command `akuntansi:proses-penyusutan` (single & `--catch-up`) memposting nota deterministik `PNY-YYYYMM-{id}`, idempoten, melewati Tanah, membatasi nilai residu, mengubah status ke `habis_susut`, dan akun kontra `1212`/`1215`/`1217` dikurangkan dari Total Aktiva sehingga Neraca 100% balance. |
| **10** | **REST API V2 (Auth, Ingestion, Laporan)** | ✅ PASS | Request tanpa / dengan `X-API-KEY` salah ditolak `401`; `POST /api/v1/akuntansi/transaksi` (`JTW`) mengembalikan `201` + auto-post; `GET /jurnal`, `/buku-besar`, `/neraca` mengembalikan `200`. |
| **11** | **Tutup Buku Akhir Tahun & Kunci Periode** | ✅ PASS | `TutupBukuController::store()` otomatis melengkapi penyusutan 2 bulan terakhir, membuat jurnal penutup `TTP-2026` menolkan akun nominal (`41`, `431`, `551`) ke Modal (`31`), membentuk `buku_besar` tahun `2027` (`sp_perpanjang_v2`), mengunci bulan 1–12 di `periode_tutup`, **menolak** posting baru ke 2026 (`PeriodeTutupException`), dan mengizinkan transaksi baru di Jan 2027 dengan Neraca 2027 100% balance. |
| **12** | **Isolasi Multi-Tenant (Database-per-Tenant)** | ✅ PASS | Transaksi yang diposting pada Entitas 1 (`kdmp_acc_1`) **sama sekali tidak muncul** di database akuntansi Entitas 2 (`kdmp_acc_2`). |
| **13** | **Pengaman Tutup Buku pada Aset Tetap** | ✅ PASS | `PenyusutanAsetV2Test` memverifikasi kendaraan yang belum tersusutkan di Nov–Des otomatis disusutkan (`400.000`) sebelum `TTP-2026` memindahkan laba/rugi ke Modal `31`. |

---

## 3. Perbaikan yang Sudah Diterapkan & Diverifikasi

1. **`app/Services/StokService.php`** — Menutup kurung kurawal `}` yang hilang pada akhir method `postStockOpname()` (baris 665) dan merapikan indentasi `qtyTersediaEntitasBarang()` & `notifikasiJikaMencapaiMinimum()`. Hasil: `php -l` bersih (0 error), `PembelianWajibModalAwalTest` (2/2) & `SuperAdminAksesSemuaModulTest` (1/1) kembali PASS.
2. **`tests/Feature/AkuntansiV2EndToEndTest.php`** — Menyesuaikan pengecekan nota saldo awal V2 dari `SA-2026` menjadi `SA-202601` + pembersihan `periode_tutup` di `setUp()`. Hasil: **4/4 PASS**.
3. **`tests/Feature/TutupBukuTest.php`** — Menyelaraskan setup & assertion dari tabel V1 (`periode_akuntansi`) ke arsitektur tenant V2 (`periode_tutup`, `buku_besar` tahun N+1 via `sp_perpanjang_v2`, dan akun `akuntan`/`super_admin` entitas terkait). Hasil: **2/2 PASS**.
4. **`tests/Feature/AuditAkuntansiV2KomprehensifTest.php` & `PenyusutanAsetV2Test.php`** — Membuat fallback pembuatan pengguna `akuntan` otomatis di `setUp()` agar test tetap mandiri meski `kdmp_test` habis dibersihkan oleh `RefreshDatabase` test lain. Hasil: **10/10 PASS** & **3/3 PASS**.
5. **`database/migrations/2026_11_25_000001_align_akuntansi_v2_schema_and_provision_tenants.php`** — Menambahkan sinkronisasi idempoten kode COA V2 pada tabel `master_unit_usaha` (`SEMBAKO` → `11231`/`41`/`41`/`431`; `APOTEK` → `11232`/`41`/`41`/`432`) agar deploy produksi via `php artisan migrate` otomatis konsisten tanpa perlu seeder manual.
6. **`app/Http/Controllers/Concerns/ResolvesEntitasAktif.php`** — Memulihkan method `desaAktif()` dan *eager loading* `wilayah.parent.parent` pada `entitasAktif()` (yang sempat tertimpa saat merge `main` PR `#35`) tanpa mengubah fallback `entitasAktifId()`. Hasil: `php -l` bersih (0 error) dan seluruh 21 route `/pendataan/*` termuat normal.
7. **`routes/routes_pendataan_laporan.php`** — Menambahkan middleware `peran:manajer,surveyor` yang membungkus seluruh route Master Komoditas, Pendataan Desa, dan Laporan Potensi agar hanya `super_admin`, `manajer`, dan `surveyor` yang dapat mengaksesnya.

---

## 4. Rekap Status Test Suite Proyek (Pasca-Perbaikan)

### A. Test Suite yang LULUS 100% (16 File — 61 Test Cases)
| File Test | Hasil |
| :--- | :--- |
| `tests/Feature/AuditAkuntansiV2KomprehensifTest.php` | ✅ **10 passed** |
| `tests/Feature/AkuntansiV2EndToEndTest.php` | ✅ **4 passed** |
| `tests/Feature/PenyusutanAsetV2Test.php` | ✅ **3 passed (51 assertions)** |
| `tests/Feature/TutupBukuTest.php` | ✅ **2 passed (8 assertions)** |
| `tests/Feature/PembelianWajibModalAwalTest.php` | ✅ **2 passed** |
| `tests/Feature/SuperAdminAksesSemuaModulTest.php` | ✅ **1 passed (seluruh modul bebas 403/500)** |
| `tests/Feature/SurveySyncBridgeTest.php` | ✅ **7 passed (34 assertions)** |
| `tests/Feature/IdempotencyPengamanTransaksiTest.php` | ✅ **6 passed (20 assertions)** |
| `tests/Feature/PemisahanPeranPenggunaTest.php` | ✅ **5 passed (18 assertions)** |
| `tests/Feature/PurchasingRoleAccessTest.php` | ✅ **5 passed (20 assertions)** |
| `tests/Unit/PenjualanServiceTest.php` | ✅ **5 passed (10 assertions)** |
| `tests/Unit/PembelianServiceConsignmentTest.php` | ✅ **4 passed (8 assertions)** |
| `tests/Feature/KonsinyasiKonfirmasiPenerimaanTest.php` | ✅ **3 passed (8 assertions)** |
| `tests/Unit/PenjualanReturnDiscountTest.php` | ✅ **2 passed (7 assertions)** |
| `tests/Unit/JurnalServiceSqliteTest.php` | ✅ **1 passed (5 assertions)** |
| `tests/Unit/ExampleTest.php` | ✅ **1 passed (1 assertion)** |

### B. Test Suite Lain yang Masih Perlu Penyesuaian (Tidak Memblokir Mesin Akuntansi V2)
1. **12 File Test Lama / `main` yang masih query `master_coa` / `periode_akuntansi` di DB utama (`kdmp_test`):**  
   `AlurFlowStudiKasusLengkapTest`, `AsetTetapDanKasTransaksiTest`, `EntitasProvisioningTest`, `FinanceEndToEndTest`, `GudangJurnalIntegrationTest`, `GudangPencocokanSurplusDefisitTest`, `GudangPenerimaanPembelianTest`, `KonsinyasiSusutTest`, `PenerimaanBarangSumberTest`, `TenantIsolationTest`, `TutupTahunNonKoperasiTest`, `JurnalServiceTest`.
2. **1 File Test UI Etalase Publik (`DemoPeranDanEtalasePublikTest`):**  
   `switch_peran_demo` **PASS**, namun `etalase_publik` masih mencari teks lama `'Direktori Entitas Koperasi Desa Terdaftar'` yang sudah berubah di view `main`.
3. **5 File Test Perencanaan / Gudang dari `main` (`M2KalkulasiTest`, `M3PerencanaanTest`, `PerDesaKalkulasiTest`, `KalkulasiAkgDanKomparasiDesaTest`, `GudangPermintaanAntarEntitasTest`):**  
   Hasil investigasi pasti (detail di **Bab 7.6**) membuktikan kelimanya gagal bukan karena bug Akuntansi V2, melainkan karena **tidak self-contained** (terhapus `RefreshDatabase` test lain), **penghapusan seeder demo di commit `dcf560c`**, **perubahan teks view `perencanaan/laporan/index.blade.php` di commit `f52a21d`**, dan **kontrak lama pra-bilateral & tanpa peran `admin_gudang` di `GudangPermintaanAntarEntitasTest`**.

---

## 5. Checklist Kesiapan Commit & Pull Request (Khusus Ruang Lingkup Akuntansi V2)

- [x] Branch `feature/akuntansiv2` tersinkron dengan `origin/main` (`e6abfd9`) tanpa konflik.
- [x] Seluruh 19 test Akuntansi V2 & Penyusutan Otomatis lulus 100%.
- [x] `app/Services/StokService.php:666` (*blocker* dari `origin/main`) sudah diperbaiki dan lolos lint + test terkait.
- [x] Method `desaAktif()` di `app/Http/Controllers/Concerns/ResolvesEntitasAktif.php` sudah dipulihkan (memperbaiki crash 9 controller Pendataan Desa & Laporan).
- [x] Sinkronisasi COA V2 `master_unit_usaha` sudah masuk ke migrasi `2026_11_25_000001_align_akuntansi_v2_schema_and_provision_tenants.php`.
- [x] Seluruh 21 migrasi baru dari `main` + migrasi V2 berjalan bersih (`MIGRATE_EXIT=0`).
- [x] Seluruh template Blade terkompilasi bersih (`php artisan view:cache`).
- [x] Commit bersih `f2bd282` (tanpa `.env*`, file besar, maupun catatan audit lokal) & `git push -u origin feature/akuntansiv2`.
- [ ] Buat & review Pull Request ke `main` (`https://github.com/Whoisare1/kdmp-v2/pull/new/feature/akuntansiv2`) serta jadwalkan tindak lanjut temuan non-akuntansi pada **Bab 7** bersama tim.

---

## 6. Rekomendasi Operasional Produksi (Akuntansi V2)

1. **Aktivasi Cron Scheduler di Server/cPanel:**  
   Pastikan cron `* * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1` aktif agar:
   - `akuntansi:proses-penyusutan --catch-up` & `--otomatis` berjalan otomatis,
   - `jurnal:proses-gudang` memproses antrean jurnal gudang secara otomatis.
2. **Simpanan Anggota (`SimpananController`):**  
   Saat ini masih CRUD standar tanpa auto-posting ke template `SPK`/`SWJ`/`SSK`/`TSK` (template sudah tersedia di `config/akuntansi.php`). Dapat disambungkan pada iterasi berikutnya jika dibutuhkan.

---

## 7. Audit Mendalam Integrasi Modul Non-Akuntansi (Hulu ↔ Hilir)

Audit *read-only* menyeluruh telah dilakukan terhadap seluruh jembatan lintas modul di luar Akuntansi:
**Survei / Pendataan Desa ↔ Perencanaan ↔ Gudang ↔ Pembelian & Retur ↔ Penjualan & Retur ↔ Konsinyasi**.

### Ringkasan Matriks Integrasi Lintas Modul

| Jembatan Modul | Status | Ringkasan Kondisi Saat Ini |
| :--- | :---: | :--- |
| **1. Survei / Pendataan Desa → Perencanaan** | 🔴 **PUTUS / TERBELAH** | Pendataan Desa masih silo 100% dari Perencanaan (duplikat tabel demografi, komoditas, produksi), `SurveySyncService` tidak membaca tabel yang diisi form survei aktif, ada celah isolasi desa (IDOR), serta bug `->first()` (bukan `->sum()`) pada agregasi 6 bulan. |
| **2. Perencanaan → Gudang (Surplus/Defisit)** | 🔴 **TERBELAH 2 JALUR** | Ada 2 alur paralel bertabrakan (`RekomendasiPengadaanDesa` vs `PermintaanAntarEntitas`); scheduler pelepasan `qty_reserved` terhapus saat merge; tidak ada UI buat `PermintaanAntarEntitas` & approval `HasilKalkulasi`; `RekomendasiPengadaanDesa` otomatis buat draft pembelian (kontradiksi `AGENTS.md §4` & teks UI). |
| **3. Gudang ↔ Pembelian & Retur Pembelian** | 🟡 **PARSIAL + BUG RETUR** | Jalur Rekomendasi Gudang → PO → GRN (`qty_layak`, HPP rata-rata, FEFO batch, anti dobel jurnal `PNB`) **berjalan baik**. Namun event `BarangDiterimaGudang` belum punya listener (status PO parsial/selesai tidak sinkron), `StokService::keluarBarang()` melempar `TypeError`, Retur Pembelian `uang`/`potong_hutang` tidak mengurangi stok fisik, dan ada mismatch satuan dasar vs KG. |
| **4. Gudang ↔ Penjualan & Retur Penjualan (POS)** | 🟡 **POS BAIK, RETUR & REKOMENDASI BERMASALAH** | POS jual (`PenjualanService::createSale`) sudah memotong stok, menghormati `qty_reserved`, alokasi FEFO batch, HPP rata-rata, dan notifikasi stok minimum. Namun Retur Penjualan memutus sinkronisasi `stok` vs `stok_batch`, retur `ganti_barang` tidak mengeluarkan barang pengganti, `potong_piutang` tidak potong piutang/jurnal, dan Penjualan belum mengonsumsi `rekomendasi_transaksi` (`penjualan`) sehingga stok reservasi terkunci 48 jam. |
| **5. Gudang ↔ Konsinyasi ↔ Beli/Jual** | 🔴 **TERPUTUS & MELANGGAR ATURAN** | Menu Surplus/Defisit bersih dari Konsinyasi (✅), dan tabel `stok_konsinyasi` terpisah di modul inti. **Namun:** (a) jalur `pengambilan_konsinyasi` di Pembelian → GRN **mencampur barang titipan ke tabel `stok` milik sendiri**; (b) `KonsinyasiService::kirim()` **memanggil `JurnalService` langsung** (melanggar `AGENTS.md §7`); (c) `stok_konsinyasi` tidak bisa dijual di POS; (d) Retur Konsinyasi tidak mengembalikan stok ke gudang pemilik; (e) `SetoranKonsinyasiController` masih placeholder & `v_rekonsiliasi_konsinyasi` selalu kosong; (f) celah otorisasi route `/konsinyasi/*`. |

---

### 7.1. Detail Audit: Survei / Pendataan Desa → Perencanaan

#### ✅ [TERINTEGRASI BAIK]
- `DemografiController`, `PotensiProduksiController`, `KebutuhanKomoditasController`, `NeracaKomoditasController`, `DashboardM2Controller`, dan `LaporanM2Controller` semuanya menggunakan trait `ResolvesWilayahAktif` sehingga operasi tulis terkunci ke `wilayahAktifId()`, sementara komparasi antar desa bersifat *read-only*.
- Migrasi `2026_11_17_000001_consolidate_komoditas_to_global_catalog.php` sudah menyatukan tabel `komoditas` menjadi katalog global (`id_entitas = null`).

#### 🔴 [BUG NYATA]
1. **Celah Isolasi Entitas (IDOR) di Pendataan Desa dan Survei:**
   - Model `PendudukDesa`, `Petani`, `PotensiProduksiPetani` tidak memakai `BelongsToEntitas`, dan `edit`/`update`/`destroy` tidak mengecek apakah record milik `$desaAktif` (user Desa A bisa ubah/hapus data Desa B via URL ID).
   - `routes/survei.php:126-130`: `DELETE /survei/produksi/{id}` menghapus `ProduksiProdusen::findOrFail($id)` tanpa cek wilayah/entitas.
   - `Sesi1DemografiController`: `checkHakAksesWilayah($sesi)` hanya dipanggil di `show()`, tidak di `storeNarasumber`/`updateNarasumber`/`destroyNarasumber`/`selesaikan`.
2. **Bug Agregasi Produksi 6-Bulanan & Mismatch Satuan di `KalkulasiKebutuhanService`:**
   - `app/Services/Perencanaan/KalkulasiKebutuhanService.php:189-195` memakai `->whereIn('bulan', $detailPeriode['bulan'])->first()` lalu mengambil `$ketersediaan->jumlah_produksi` (**bukan `->sum('jumlah_produksi')`**). Jika panen terjadi di >1 bulan dalam periode 6 bulan, hasil produksi terhitung kurang (*under-counted*).
   - Baris `197` langsung menghitung `$totalKetersediaan - $totalKebutuhan` tanpa konversi/validasi kesamaan satuan antara `ketersediaan_komoditas.satuan` (mis. `TON`/`BUTIR`) dan `standar_kebutuhan_komoditas.satuan` (`KG`).

#### 🟡 [PERHATIAN / GAP]
1. **Pendataan Desa 0% Terhubung ke Perencanaan (Duplikasi Skema):**
   - `penduduk_desa` (Pendataan) ≠ `demografi_desa` (Perencanaan).
   - `kategori_komoditas → master_komoditas → item_komoditas` (Pendataan) ≠ `komoditas` (Perencanaan/Gudang/POS) — tidak ada FK atau tabel mapping.
   - `potensi_produksi_petani` (Pendataan) ≠ `ketersediaan_komoditas` (Perencanaan).
   - `PotensiKomoditasController::store/update` (baris 112-117, 180-185) diam-diam menimpa input `satuan` user menjadi `'unit'` atau `'kg'`.
   - `FormulirPendudukController` & `FormulirKomoditasController` me-redirect ke nama route yang tidak terdaftar.
2. **`SurveySyncService` Terputus dari Form Survei Aktif:**
   - `SurveySyncService::syncSesi()` membaca `jawaban.nilai_json`, padahal seluruh form survei aktif (`Sesi1DemografiController`, `Sesi2ProduksiController`, `Sesi3StandarKonsumsiController`, `PublicSurvei*Controller`) menulis ke tabel khusus (`demografi_narasumber`, `produksi_narasumber`, `standar_konsumsi`, `masyarakat_desa`, `produksi_produsen`), bukan ke `jawaban.nilai_json`.
   - Tidak ada tombol UI yang memanggil `route('survei.sesi.sinkron')`, dan sinkronisasi Sesi 3 (`syncSesi3Konsumsi`) menulis ke tabel global `standar_kebutuhan_komoditas` tanpa `id_wilayah` sehingga dapat menimpa standar konsumsi seluruh desa lain.

---

### 7.2. Detail Audit: Perencanaan → Gudang (Surplus/Defisit & Rekomendasi)

Saat ini ada **2 jalur paralel yang saling bertabrakan**:
- **Jalur A (`feature/perencanaan`):** `PermintaanPengadaanController` → `RekomendasiPengadaanDesaController` (`rekomendasi_pengadaan_desa`) → `DraftPembelianDariRekomendasiService`.
- **Jalur B (`feature/gudang-konsinyasi`):** `PencocokanSurplusDefisitController` + `PermintaanAntarEntitasController` (`permintaan_antar_entitas_gudang` → `rekomendasi_surplus_defisit` + `stok.qty_reserved`) → `GudangPurchaseRecommendationProvider` → `PembelianController`.

#### Status tindak lanjut pada branch kerja (2 Desember 2026)
- Jalur A sudah ditutup dari rute dan antarmuka aktif. Pengajuan pencocokan pada halaman Perencanaan kini membuat permintaan melalui alur bilateral Gudang; catatan historis `rekomendasi_pengadaan_desa` tidak dihapus.
- Persetujuan kedua entitas, reservasi, dan tombol lempar tetap dilakukan melalui alur Gudang. Pengajuan tidak membuat PR atau transaksi Pembelian otomatis; operator tetap memilih rekomendasi di modul transaksi terkait.
- PR dari Perencanaan memiliki tahap `draft` → `diajukan` → ditinjau Gudang (`disetujui`/`ditolak`). Gudang menerima notifikasi, melihat stok tersedia pada gudang tujuan, dan hanya PR yang disetujui masuk antrean Pembelian; pembuatan transaksi tetap manual.
- Scheduler pelepasan reservasi kedaluwarsa sudah didaftarkan kembali. Tes terarah untuk pengajuan dari Perencanaan memastikan tabel Pembelian dan PR tidak bertambah saat permintaan dibuat.
- Stok yang menyentuh batas minimum kini mengirim notifikasi ke Manajer/Perencanaan dengan jumlah tersedia dan saran menuju stok maksimum; notifikasi hanya memberi tahu kebutuhan, tidak membuat permintaan atau transaksi Pembelian otomatis.
- Temuan lain pada audit ini belum otomatis dianggap selesai: persetujuan hasil kalkulasi dan konsumsi rekomendasi Penjualan masih perlu ditindaklanjuti.

#### ✅ [TERINTEGRASI BAIK]
- Alur bilateral Jalur B (`PermintaanAntarEntitasController` → `GudangPurchaseRecommendationProvider` → `PembelianController`) mematuhi `AGENTS.md §4 & §7`: Gudang tidak otomatis membuat transaksi beli/jual dan tidak memanggil `JurnalService` langsung.

#### 🔴 [BUG NYATA]
1. **Scheduler Pelepasan Reservasi Stok Kedaluwarsa Terhapus Saat Merge:**
   - `Schedule::command('gudang:lepaskan-reservasi-surplus')->everyMinute();` (commit `38b3e95`) terhapus di `routes/console.php` saat merge PR `#37`. Akibatnya `stok.qty_reserved` (masa berlaku 48 jam) tidak pernah dilepas otomatis bila kedaluwarsa.
2. **Super Admin Gagal di `PermintaanAntarEntitasController` (`id_entitas = 0`):**
   - Baris `32, 190, 268` memakai `(int) (auth()->user()->id_entitas ?? 0)` alih-alih `$this->entitasAktifId()`, sehingga Super Admin selalu gagal FK / mendapat `404`.
3. **Mismatch `satuan.id` Multi-Entitas di `PermintaanAntarEntitasController::buatRekomendasiTransaksi()`:**
   - Baris `373` mengambil `DB::table('satuan')->whereRaw('UPPER(TRIM(kode_satuan)) = ?', ...)->value('id')` tanpa filter `id_entitas`, lalu mencocokkannya dengan `barang.id_satuan_dasar` penjual (baris `452`). Jika barang memakai `id_satuan` milik entitasnya sendiri, alokasi stok gagal cocok.
4. **Celah Isolasi Entitas, Konflik RBAC, & Bug Query pada Jalur A (`RekomendasiPengadaanDesaController` & `DraftPembelianDariRekomendasiService`):**
   - `RekomendasiPengadaanDesaController::inbox()` mengambil rekomendasi lintas desa tanpa filter entitas; `admin_gudang` dari desa ketiga yang tidak terlibat dapat menyetujui/menolak rekomendasi desa lain.
   - `store()` memblokir Super Admin (`403`), dan `authorizeAdminGudang()` memblokir Manajer & Super Admin (`403`).
   - `setujui()` langsung memanggil `DraftPembelianDariRekomendasiService::buat()` untuk membuat record `pembelian` draft — **bertentangan dengan teks UI** (*"tidak membuat PR maupun transaksi"*) dan `AGENTS.md §4`. Selain itu, query `master_barang`/`satuan` di service tersebut mengabaikan data global (`id_entitas = null`) sehingga dapat menghasilkan header `pembelian` kosong (`total_pembelian = 0`, 0 detail), meng-hardcode `$idUnitUsaha = 1`, dan membaca harga acuan dari `barang_per_koperasi` pembeli bukan penjual.

#### 🟡 [PERHATIAN / GAP]
1. **Jalur B Terputus di UI Hulu & Approval `HasilKalkulasi`:**
   - `PencocokanSurplusDefisitController` / view `gudang/pencocokan-surplus-defisit.blade.php` tidak lagi memiliki form UI untuk mengirim `POST` ke `gudang.permintaan-antar-entitas.store`.
   - `KalkulasiKebutuhanService` selalu menyimpan `hasil_kalkulasi.status = 'draft'` dan belum ada tombol/endpoint untuk menyetujuinya menjadi `'disetujui'`, padahal `PermintaanAntarEntitasController::hasilResmiTerbaru()` & `LaporanM2Controller` mensyaratkan `status = 'disetujui'`.
2. **Sisi `Penjualan` Belum Mengonsumsi Rekomendasi `penjualan`:**
   - `PenjualanController`/`PenjualanService` tidak membaca `rekomendasi_surplus_defisit` (`jenis_rekomendasi = 'penjualan'`) dan tidak pernah melepas `stok.qty_reserved`, padahal `PenjualanService` memotong kapasitas jual dengan `qty_on_hand - qty_reserved` (stok yang direservasi malah terkunci tidak bisa dijual).

---

### 7.3. Detail Audit: Gudang ↔ Pembelian & Retur Pembelian

#### ✅ [TERINTEGRASI BAIK]
- Rekomendasi Gudang (`GudangPurchaseRecommendationProvider`) → `PembelianController::store()` memvalidasi barang, satuan, qty, pemasok, gudang, unit usaha, serta menandai `rekomendasi_transaksi` menjadi `'diproses'` secara idempoten dengan `lockForUpdate()`.
- `PenerimaanBarangController::store()` memvalidasi `pembelian.id_jurnal` & sisa qty PO, memasukkan hanya `qty_layak` ke `stok` + moving-average `hpp_rata2` + `kartu_stok` + `stok_batch` (menolak batch kedaluwarsa), dan mencegah dobel jurnal `PNB` melalui `GudangJurnalService::prosesPenerimaanDariPembelian()`.
- Model `Pembelian`, `ReturPembelian`, `PenerimaanBarang`, `KartuStok`, `AntreanJurnalGudang`, dan `Pihak` semuanya terisolasi via `BelongsToEntitas`.

#### 🔴 [BUG NYATA]
1. **Event `BarangDiterimaGudang` Tanpa Listener & Blokir GRN Parsial Kedua:**
   - `PenerimaanBarangController::store():635` men-dispatch `BarangDiterimaGudang`, namun **tidak ada listener** di seluruh codebase.
   - `pembelian.status` langsung diubah ke `'diterima'` pada GRN pertama (meski parsial) dan tidak pernah menjadi `'selesai'` saat 100% diterima.
   - `PembelianController::createGrn():888-906` memblokir pembuatan GRN kedua dari detail PO jika status bukan `'disetujui'` atau sudah ada 1 GRN.
2. **Crash `TypeError` & Hardcode `ref_tipe` di `StokService::keluarBarang()`:**
   - `app/Services/StokService.php:433-510` mendeklarasikan return type `: Stok`, tetapi mengembalikan `stdClass` dari `DB::table('stok')->firstOrFail()` → **melempar `TypeError` saat retur pembelian `ganti_barang`**.
   - Baris `488` men-hardcode `'ref_tipe' => 'PENJUALAN'` (retur pembelian tercatat sebagai penjualan), dan baris `451` tidak mengurangi `qty_reserved`.
3. **Alur Stok Retur Pembelian Tidak Konsisten di Ketiga Penyelesaian (`PembelianService::postReturPembelian():790-860`):**
   - Penyelesaian **`uang`** dan **`potong_hutang`** **tidak mengurangi `stok`/`stok_batch` dan tidak mencatat `kartu_stok`** meskipun jurnal `RBU`/`RBH`/`RBK` sudah mengkredit akun Persediaan → saldo buku besar persediaan selisih permanen dengan stok fisik gudang.
   - Sebaliknya, jika barang retur berasal dari `qty_tidak_layak` GRN (yang memang belum pernah masuk `stok`), penyelesaian `ganti_barang` memanggil `keluarBarang()` lalu `masukBarang()`, mengganggu stok layak.
4. **Mismatch Satuan (Satuan Dasar vs KG) pada Retur Pembelian:**
   - `ReturPembelianController::pendingReturnRequests():222-228` membandingkan `$sisaKebutuhanRetur` (satuan dasar) dengan `$line->qty_sisa_retur` (KG), lalu `PembelianService::createRetur():595-607` menganggap input retur selalu KG dan mengalikannya lagi dengan faktor konversi → salah qty jika satuan dasar bukan `KG`.

#### 🟡 [PERHATIAN / GAP]
- `PermintaanPengadaan` (PR dari Perencanaan) tidak lagi tampil di `pembelian.create` karena `AppServiceProvider` selalu mengikat `GudangPurchaseRecommendationProvider`.
- Pembelian saat ini hanya menerima satuan `KG` (`kilogramConversionFactor()` menolak satuan non-KG).
- `PembelianController::storeGrn()` masih stub redirect placeholder.

---

### 7.4. Detail Audit: Gudang ↔ Penjualan & Retur Penjualan (POS)

#### ✅ [TERINTEGRASI BAIK]
- `PenjualanService::createSale()` mengunci baris `stok`, mengecek stok tersedia (`qty_on_hand - qty_reserved`), memotong stok & batch secara FEFO (`StokBatchService::alokasiKeluar`, menolak batch kedaluwarsa), mencatat `kartu_stok`, memicu notifikasi stok minimum ke `manajer`, dan menghitung HPP rata-rata akurat untuk jurnal `JTW`/`JTFW`/`JKW`.
- `PenjualanService::createReturn()` memvalidasi batas qty retur kumulatif dan mengalokasikan diskon penjualan secara proporsional per item.

#### 🔴 [BUG NYATA]
1. **Retur Penjualan Memutus Sinkronisasi `stok` vs `stok_batch`:**
   - `PenjualanService::completeReturn():468-480` memanggil instance method `$stokService->masuk()` yang **tidak memperbarui `stok_batch`** (berbeda dari `StokService::masukBarang()`). Untuk barang dengan `lacak_batch = true`, `stok.qty_on_hand` bertambah tetapi `SUM(stok_batch.qty_on_hand)` tidak ikut naik (desync permanen).
2. **Retur Penjualan `ganti_barang` dan `potong_piutang` Tidak Lengkap (`PenjualanService::completeReturn():468-516`):**
   - **`ganti_barang`**: Memasukkan barang retur ke stok, tetapi **tidak memotong stok barang pengganti** yang diserahkan ke pembeli (stok bertambah fiktif).
   - **`potong_piutang`**: **Tidak mengurangi saldo `piutang`** dan **tidak memposting jurnal** (hanya `uang` yang memposting `RJU`).
   - Pada penyelesaian `uang`, payload `JurnalService::posting('RJU', ...)` tidak mengirim `id_kas_bank` (selalu memakai kas tunai `1111` meski pembayaran awal lewat bank).

#### 🟡 [PERHATIAN / GAP]
- POS hanya membaca 1 gudang aktif pertama (`orderBy('id_gudang')->first()`) dan hanya mendukung satuan dasar (`faktor_konversi = 1`).
- Fallback `?? Entitas::value('id_entitas')` di `PenjualanController::create()/store()` berisiko bagi akun superadmin tanpa entitas aktif.

---

### 7.5. Detail Audit: Gudang ↔ Konsinyasi ↔ Pembelian/Penjualan

#### Kepatuhan Terhadap 4 Aturan Kritis `AGENTS.md`
1. **Pemisahan stok konsinyasi vs stok gudang sendiri:** ✅ Terpisah di modul Konsinyasi inti (`stok_konsinyasi`/`kartu_konsinyasi`), 🔴 **TETAPI BERCAMPUR** bila menggunakan `sumber_pembelian = 'pengambilan_konsinyasi'` di modul Pembelian → GRN karena barang masuk ke tabel `stok` milik sendiri!
2. **Menu Surplus & Defisit bersih dari menu Konsinyasi:** ✅ **PATUH** (`sidebar.blade.php` & `routes/web.php` menempatkan Surplus/Defisit di Manajemen Gudang).
3. **Larangan pemanggilan langsung `JurnalService` dari Gudang/Konsinyasi:** ✅ **Gudang 100% BERSIH** (lewat `antrean_jurnal_gudang`); 🔴 **Konsinyasi MELANGGAR** pada `KonsinyasiService::kirim():239-251` yang memanggil `$this->jurnal->posting('KTK', ...)` secara langsung.
4. **Alur end-to-end Konsinyasi:** 🔴 **TERPUTUS** — baru berjalan di kirim, terima, lihat stok, dan catat susut; tahap jual titipan, pengembalian stok retur pemilik, setoran, dan rekonsiliasi belum tersambung.

#### 🔴 [BUG NYATA]
1. **Pelanggaran `AGENTS.md §7` di `KonsinyasiService::kirim():239-251`** (memanggil `JurnalService::posting('KTK', ...)` langsung).
2. **Pencampuran Stok Konsinyasi ke Stok Sendiri** via jalur `PembelianController` (`pengambilan_konsinyasi`) → `PenerimaanBarangController` (GRN masuk ke tabel `stok` & tidak tersambung ke `stok_konsinyasi`).
3. **`stok_konsinyasi` Tidak Dapat Dijual di POS:** `PenjualanService::createSale():193, 239` men-hardcode `ada_baris_konsinyasi = false` dan `id_stok_konsinyasi = null`; tidak ada kode yang memperbarui `stok_konsinyasi.qty_terjual` atau mencatat mutasi `'JUAL'` di `kartu_konsinyasi`.
4. **Retur Konsinyasi Tidak Mengembalikan Stok ke Gudang Pemilik:** `ReturKonsinyasiController::store():80-136` mengurangi `stok_konsinyasi.qty_sisa`, tetapi **tidak pernah mengembalikan barang ke tabel `stok`/`kartu_stok`/`stok_batch` milik entitas pemilik** (barang yang diretur hilang dari catatan stok fisik pemilik).
5. **Bug Validasi Reservasi di `KonsinyasiService::kirim():89`:** Mengecek kecukupan dengan `StokService::tersedia()` (yang mengembalikan `qty_on_hand` tanpa dikurangi `qty_reserved`), lalu crash `RuntimeException` saat memanggil `StokService::keluar()`.
6. **Celah Otorisasi Route & IDOR Konsinyasi:**
   - Grup route `/konsinyasi/*` (`routes/web.php:227-240`) tidak memiliki middleware `peran:`.
   - `PengirimanKonsinyasiController::edit():81` & `update():162` memakai `findOrFail($id)` tanpa filter `->terlibat()` sehingga entitas lain bisa melihat/mengubah draft kiriman entitas lain.

#### 🟡 [PERHATIAN / GAP]
- `SetoranKonsinyasiController` masih placeholder (`ModuleCrudController`), dan view SQL `v_rekonsiliasi_konsinyasi` selalu kosong karena tidak ada kode yang menulis `piutang`/`hutang` dengan `sumber_tipe = 'KONSINYASI'`.
- Menu `Susut Konsinyasi` (`konsinyasi.susut.index`) belum ditampilkan di `sidebar.blade.php`.
- Ada 2 arsitektur konsinyasi paralel (modul `Konsinyasi` vs `Pembelian` `pengambilan_konsinyasi`) yang perlu disatukan ke satu sumber kebenaran bisnis.

---

### 7.6. Akar Penyebab 5 Test Non-Akuntansi yang Gagal dari `origin/main`

| File Test | Penyebab Pasti (Berdasarkan Bukti Kode & Git) | Kategori |
| :--- | :--- | :--- |
| `M2KalkulasiTest.php` | (1) Tidak memanggil `$this->seed()` sehingga gagal saat DB di-wipe oleh `RefreshDatabase` test lain; (2) Commit `dcf560c` menghapus data demo `demografi_desa` & `ketersediaan_komoditas` di `M2PerencanaanSeeder`; (3) Commit `f52a21d` merombak teks `perencanaan/laporan/index.blade.php`. | **Test lama usang terhadap perubahan `main`** |
| `M3PerencanaanTest.php` | (1) Tidak self-contained (`firstOrFail()` pada `manajer@kdmp-a.test` setelah DB ter-wipe); (2) Tautan `'Lihat rekomendasi pengadaan'` terhapus saat `perencanaan/laporan/index.blade.php` ditulis ulang di commit `f52a21d`. | **Test lama usang + 1 tautan UI laporan terhapus** |
| `PerDesaKalkulasiTest.php` | Berjalan tepat setelah `PenerimaanBarangSumberTest` (`RefreshDatabase`) tanpa `$this->seed()`; logika produksi sendiri 100% masih cocok. | **Murni isolasi setup test** |
| `KalkulasiAkgDanKomparasiDesaTest.php` | (1) Tidak self-contained setelah `RefreshDatabase`; (2) Assert teks lama pada `perencanaan/laporan/index.blade.php` yang dirombak di commit `f52a21d`. | **Test lama usang terhadap perubahan `main`** |
| `GudangPermintaanAntarEntitasTest.php` | (1) User test di `setUp()` tidak diberi peran `admin_gudang` sehingga selalu `403`; (2) Kontrak test masih versi pra-bilateral (sebelum commit `38b3e95`). Cakupan baru sudah ada di `GudangPencocokanSurplusDefisitTest`. | **Test lama usang (pra-RBAC & pra-bilateral)** |

---

### 7.7. Rekomendasi Urutan Penanganan Temuan Non-Akuntansi

Karena temuan pada Bab 7 mayoritas berada di luar modul Akuntansi V2 (berasal dari merge beberapa branch tim di `origin/main`), disarankan membagi penanganan menjadi 3 tahap:

1. **Tahap 1 — Quick Fix Kritis yang Aman & Tidak Mengubah Desain Bisnis (bisa segera diperbaiki jika disetujui):**
   - Pasang cek kepemilikan desa (anti-IDOR) di controller Pendataan (`PendudukDesaController`, `PetaniController`, `PotensiKomoditasController`) serta `routes/survei.php:126` & `Sesi1DemografiController`.
   - Daftarkan kembali `Schedule::command('gudang:lepaskan-reservasi-surplus')->everyMinute();` di `routes/console.php`.
   - Perbaiki `->first()` menjadi `->sum('jumlah_produksi')` di `KalkulasiKebutuhanService.php:189-195`.
   - Perbaiki `$this->entitasAktifId()` & lookup `satuan` di `PermintaanAntarEntitasController.php`.
   - Perbaiki return type `StokService::keluarBarang()` (`TypeError`) & hardcode `ref_tipe`, sinkronisasi `StokBatchService` di `StokService::masuk()`, serta isolasi `PengirimanKonsinyasiController::edit()/update()` + middleware `peran:` di route `konsinyasi`.
2. **Tahap 2 — Perbaikan Integrasi Stok & Retur (perlu konfirmasi aturan bisnis singkat dengan pengembang modul terkait):**
   - Tentukan & perbaiki perlakuan stok pada Retur Pembelian (`uang`, `potong_hutang`, `ganti_barang` + satuan dasar vs KG) dan Retur Penjualan (`ganti_barang`, `potong_piutang`).
   - Buat listener `BarangDiterimaGudang` agar status PO parsial/selesai sinkron & GRN parsial kedua bisa dibuat dari halaman detail PO.
   - Perbaiki pengembalian stok pemilik saat Retur Konsinyasi & pindahkan posting `KTK` di `KonsinyasiService::kirim()` ke mekanisme outbox agar patuh `AGENTS.md §7`.
3. **Tahap 3 — Keputusan Arsitektur Bersama Tim (Lintas Modul):**
   - Penyatuan / jembatan sinkronisasi **Pendataan Desa ↔ Survei ↔ Perencanaan**.
   - Penyatuan **Jalur A (`RekomendasiPengadaanDesa`)** vs **Jalur B (`PermintaanAntarEntitas` + `RekomendasiSurplusDefisit`)**, termasuk konsumsi rekomendasi `penjualan` di POS & pelepasan `qty_reserved`.
   - Penyatuan konsep **Konsinyasi** (modul `Konsinyasi` vs `pengambilan_konsinyasi` di Pembelian, penjualan `stok_konsinyasi` di POS, dan implementasi `SetoranKonsinyasiController`).
