# 📋 ALUR PERENCANAAN LENGKAP - Feature Perencanaan

## 🎯 Alur Bisnis Perencanaan Module

```
┌─────────────────────────────────────────────────────────────────────┐
│                   MODUL PERENCANAAN (M2/M3)                         │
│                                                                     │
│  STEP 1: DATA DASAR DESA                                           │
│  ├─ Demografi Desa (Jumlah jiwa per kelompok umur)                 │
│  ├─ Standar Kebutuhan Komoditas (AKG per jiwa per hari)            │
│  └─ Master Barang & Komoditas                                      │
│                                                                     │
│  STEP 2: KALKULASI KEBUTUHAN (Auto)                                │
│  ├─ Input: Demografi + Standar AKG                                 │
│  ├─ Proses: Total Kebutuhan = Jumlah Jiwa × Standar AKG × 30 Hari │
│  └─ Output: Hasil Kalkulasi (per Komoditas per Bulan)              │
│                                                                     │
│  STEP 3: REPORT SURPLUS/DEFISIT                                    │
│  ├─ Input: Hasil Kalkulasi + Stok Gudang                           │
│  ├─ Proses: Selisih = Stok - Kebutuhan                             │
│  ├─ Output: Status (Surplus / Defisit / Seimbang)                  │
│  └─ Filter: Per Desa, Komoditas, Periode, Kategori                │
│                                                                     │
│  STEP 4: PERENCANAAN PENGADAAN (Jika Defisit)                      │
│  ├─ Identifikasi: Komoditas DEFISIT & Stok < Limit                │
│  ├─ Ajukan PO: Ke Desa Lain (Lelang/Penawaran)                     │
│  ├─ Monitor: Daftar Desa yang Surplus & Willing to Sell            │
│  ├─ Accept/Reject: Desa Lain bisa acc atau tolak                   │
│  └─ Auto Close: Saat ada Desa yang Accept → Jadilah PO             │
│                                                                     │
│  OUTPUT: Ready untuk modul GUDANG & PEMBELIAN                      │
└─────────────────────────────────────────────────────────────────────┘
```

---

## 📊 Data Model Perencanaan

### **1. DemografiDesa** (Data Dasar)
```
id_demografi
├─ id_wilayah         → Link ke desa
├─ tahun             → 2026
├─ kelompok_umur     → 'balita', 'anak', 'remaja', 'dewasa', 'lansia'
├─ jumlah_penduduk   → Jumlah jiwa
└─ sumber_data       → 'Survey Perencanaan 2026'
```
**Contoh Data:**
```
Desa Mekar Jaya (270 jiwa total):
- Balita: 20 jiwa
- Anak: 50 jiwa
- Remaja: 45 jiwa
- Dewasa: 115 jiwa
- Lansia: 40 jiwa
```

---

### **2. StandarKebutuhanKomoditas** (Data Dasar)
```
id
├─ id_komoditas      → Link ke komoditas (Beras, Jagung, dll)
├─ kelompok_umur     → 'balita', 'anak', 'remaja', 'dewasa', 'lansia'
├─ per_kapita_harian → 0.30 kg (konsumsi per jiwa per hari)
├─ satuan           → 'KG', 'LTR', dll
└─ berlaku_mulai    → '2026-01-01'
```
**Contoh Data (Beras):**
```
- Balita: 0.12 KG/orang/hari
- Anak: 0.20 KG/orang/hari
- Remaja: 0.28 KG/orang/hari
- Dewasa: 0.30 KG/orang/hari
- Lansia: 0.22 KG/orang/hari
```

---

### **3. KebutuhanKomoditas** (Output Kalkulasi)
```
id_kebutuhan
├─ id_wilayah                → Desa
├─ id_komoditas              → Komoditas
├─ tahun, bulan              → Periode
├─ jumlah_jiwa_per_kelompok → JSON {'balita': 20, 'anak': 50, ...}
├─ total_kebutuhan           → Jumlah KG yang dibutuhkan
├─ satuan                    → 'KG', 'LTR'
├─ status_kalkulasi          → 'draft', 'disetujui', 'resmi'
└─ versi                     → 1 (untuk histori revisi)
```
**Contoh Kalkulasi (Beras Mekar Jaya Nov 2026):**
```
Rumus:
  = (balita × 0.12 + anak × 0.20 + remaja × 0.28 + dewasa × 0.30 + lansia × 0.22) 
    × 30 hari

Hitung:
  = (20 × 0.12 + 50 × 0.20 + 45 × 0.28 + 115 × 0.30 + 40 × 0.22) × 30
  = (2.4 + 10 + 12.6 + 34.5 + 8.8) × 30
  = 68.3 × 30
  = 2,049 KG per bulan

Atau per hari: 68.3 KG/hari
```

---

### **4. KetersediaanKomoditas** (Stok Produksi/Import)
```
id
├─ id_wilayah            → Desa
├─ id_komoditas          → Komoditas
├─ tahun, bulan          → Periode
├─ jumlah_produksi       → Stok yang tersedia (dari produksi lokal)
└─ satuan               → 'KG', 'LTR'
```
**Contoh:**
```
Desa Mekar Jaya - Beras (Nov 2026):
- Jumlah Produksi: 850 KG
- Satuan: KG
```

---

### **5. HasilKalkulasi** (Surplus/Defisit)
```
id_hasil
├─ id_wilayah               → Desa
├─ id_komoditas             → Komoditas
├─ tahun, bulan             → Periode
├─ total_kebutuhan          → 350 KG (dari KebutuhanKomoditas)
├─ total_ketersediaan       → 850 KG (dari KetersediaanKomoditas + Stok Gudang)
├─ selisih                  → +500 KG (tersedia - kebutuhan)
├─ status_surplus_defisit   → 'surplus', 'defisit', 'seimbang'
├─ persentase_kecukupan     → 243% (tersedia/kebutuhan × 100)
├─ alasan_rekomendasi       → "Surplus 500 KG, dapat ditawarkan ke desa lain"
├─ status                   → 'disetujui', 'resmi'
└─ versi                    → 1
```
**Contoh:**
```
Desa Mekar Jaya - Beras (Nov 2026):
├─ Kebutuhan: 350 KG
├─ Tersedia: 850 KG
├─ Selisih: +500 KG
├─ Status: SURPLUS (📈 Ada kelebihan)
└─ Rekomendasi: "Jual/Tawarkan ke Desa Sukamaju yang DEFISIT"

Desa Mekar Jaya - Jagung (Nov 2026):
├─ Kebutuhan: 360 KG
├─ Tersedia: 60 KG
├─ Selisih: -300 KG
├─ Status: DEFISIT (📉 Kurang)
└─ Rekomendasi: "Ajukan Pembelian 300 KG ke Desa Lain yang SURPLUS"
```

---

### **6. PermintaanPengadaan** (Pengajuan Pembelian)
```
id_permintaan
├─ id_perencanaan        → Link ke HasilKalkulasi
├─ id_wilayah_peminta    → Desa yang meminta (Mekar Jaya)
├─ id_komoditas          → Komoditas (Jagung)
├─ jumlah_diminta        → 300 KG
├─ bulan_dibutuhkan      → 11 (Nov)
├─ status               → 'draft', 'ajukan_lelang', 'diterima_penawaran', 'ditutup'
├─ tanggal_ajukan       → 2026-11-20
├─ catatan              → "Defisit 300 KG, harus dipenuhi"
└─ versi                → 1
```

---

### **7. PermintaanPengadaanDetail / RekomendasiPengadaanDesa** (Penawaran dari Desa Lain)
```
id_rekomendasi
├─ id_permintaan         → Link ke PermintaanPengadaan
├─ id_wilayah_penjual    → Desa yang menawar (Sukamaju)
├─ id_komoditas          → Komoditas (Jagung)
├─ jumlah_ditawarkan     → 360 KG (surplus mereka)
├─ harga_satuan          → 6500 (harga per KG)
├─ total_harga           → 6500 × 300 = 1,950,000
├─ estimasi_pengiriman   → '2026-11-25'
├─ status               → 'ditawarkan', 'diterima', 'ditolak', 'selesai'
├─ tanggal_response     → Kapan Desa Peminta acc/reject
├─ keterangan_response  → 'Diterima' / 'Ditolak - Stok Kurang'
└─ versi                → 1
```

---

## 🔄 Alur Lengkap dengan Contoh Real

### **Scenario: Mekar Jaya Butuh Jagung, Sukamaju Punya Surplus**

```
TIMELINE:
═════════════════════════════════════════════════════════════

DAY 1-5: INPUT DATA DASAR
─────────────────────────
✅ Admin Perencanaan Mekar Jaya INPUT:
   • Demografi Desa (270 jiwa)
   • Standar AKG Komoditas

✅ Admin Perencanaan Sukamaju INPUT:
   • Demografi Desa (220 jiwa)
   • Standar AKG Komoditas (sama)

DAY 6: KALKULASI OTOMATIS
─────────────────────────
✅ SISTEM KALKULASI (Automated):
   • Kebutuhan Mekar Jaya Jagung = 360 KG (Nov)
   • Kebutuhan Sukamaju Jagung = 290 KG (Nov)

DAY 7: INPUT KETERSEDIAAN
─────────────────────────
✅ Admin Gudang Mekar Jaya INPUT:
   • Stok Gudang Jagung = 60 KG (dari panen lokal)

✅ Admin Gudang Sukamaju INPUT:
   • Stok Gudang Jagung = 650 KG (dari panen lokal bagus)

DAY 8: GENERATE REPORT SURPLUS/DEFISIT
──────────────────────────────────────
✅ SISTEM GENERATE (Automated):

   MEKAR JAYA:
   ├─ Kebutuhan: 360 KG
   ├─ Tersedia: 60 KG
   ├─ Selisih: -300 KG
   ├─ Status: DEFISIT 🔴
   └─ Rekomendasi: "Ajukan Pembelian 300 KG"

   SUKAMAJU:
   ├─ Kebutuhan: 290 KG
   ├─ Tersedia: 650 KG
   ├─ Selisih: +360 KG
   ├─ Status: SURPLUS 🟢
   └─ Rekomendasi: "Jual/Tawarkan 360 KG"

DAY 9: AJUKAN PEMBELIAN (LELANG)
────────────────────────────────
✅ Manajer Perencanaan Mekar Jaya BUKA:
   Menu: Perencanaan → Perencanaan Pengadaan → Jagung Defisit
   
   Klik: "AJUKAN PEMBELIAN 300 KG"
   
   SISTEM BUAT: PermintaanPengadaan
   ├─ ID: 001-MJ-JGG-11-2026
   ├─ Peminta: Mekar Jaya
   ├─ Komoditas: Jagung
   ├─ Jumlah: 300 KG
   ├─ Status: 'ajukan_lelang'
   └─ Dikirim ke: Semua Desa yang punya Jagung Surplus

DAY 10: DESA LAIN LIHAT PENAWARAN
─────────────────────────────────
✅ Manajer Perencanaan Sukamaju BUKA:
   Menu: Perencanaan → Penawaran Masuk → Jagung dari Mekar Jaya
   
   Review:
   ├─ Peminta: Mekar Jaya (270 jiwa)
   ├─ Komoditas: Jagung
   ├─ Jumlah Diminta: 300 KG
   ├─ Surplus Kami: 360 KG ✅ (CUP)
   ├─ Harga Standar: 6.500/KG
   └─ Total: 300 × 6.500 = 1.950.000
   
   OPSI SUKAMAJU:
   
   A. ACCEPT (Jual 300 KG)
   B. REJECT (Tidak bisa jual)
   C. COUNTER OFFER (Tawarkan 200 KG saja)

DAY 11: SUKAMAJU ACCEPT
──────────────────────
✅ Manajer Perencanaan Sukamaju KLIK: "TERIMA PENAWARAN"

   SISTEM BUAT: RekomendasiPengadaanDesa
   ├─ ID: REC-001-MJ-JGG-11-2026
   ├─ Peminta: Mekar Jaya
   ├─ Penjual: Sukamaju
   ├─ Komoditas: Jagung
   ├─ Jumlah: 300 KG
   ├─ Harga: 1.950.000
   ├─ Estimasi Pengiriman: 2026-11-25
   ├─ Status: 'diterima' 🟢
   └─ Tanggal Response: 2026-11-21

DAY 12: SISTEM AUTO-CLOSE LELANG
────────────────────────────────
✅ SISTEM OTOMATIS:

   PermintaanPengadaan (001-MJ-JGG-11-2026)
   ├─ Update Status: 'ditutup' (ada yang accept)
   ├─ Update: acceptance_winner = Sukamaju
   └─ Create: DRAFT PO untuk modul PEMBELIAN

DAY 13: MODUL PEMBELIAN PROSES
──────────────────────────────
✅ Staf Pembelian Mekar Jaya BUKA:
   Menu: Pembelian → Draft Order
   
   Lihat: Draft PO dari Perencanaan
   ├─ Supplier: Sukamaju
   ├─ Komoditas: Jagung
   ├─ Jumlah: 300 KG
   ├─ Harga: 1.950.000
   └─ Estimasi Tiba: 2026-11-25
   
   Klik: "PROSES JADI PURCHASE ORDER"
   → PO resmi terbuat ✅

DAY 14-25: LOGISTIK BERLANGSUNG
───────────────────────────────
✅ Sukamaju Kirim 300 KG Jagung ke Mekar Jaya
✅ Mekar Jaya Terima & Input Penerimaan Barang
✅ Stok Gudang Mekar Jaya +300 KG Jagung ✅

DAY 26: KALKULASI ULANG (NEXT PERIODE)
──────────────────────────────────────
✅ Report Surplus/Defisit Periode Desember:
   
   MEKAR JAYA - JAGUNG:
   ├─ Kebutuhan: 360 KG (sama)
   ├─ Tersedia: 300 KG (dari pembelian) + 60 KG (old) = 360 KG
   ├─ Selisih: 0 KG
   ├─ Status: SEIMBANG ✅
   └─ Rekomendasi: "Cukup, tidak perlu pengadaan"
```

---

## 📂 Data yang Harus Ada di Database

### **Data Master (Statis)**
```
✅ komoditas (5 item)
   - Beras, Jagung, Gula Pasir, Minyak Goreng, Telur Ayam

✅ standar_kebutuhan_komoditas (25 record)
   - 5 komoditas × 5 kelompok umur = 25 record

✅ wilayah/entitas (2 desa)
   - Desa Mekar Jaya (270 jiwa)
   - Desa Sukamaju (220 jiwa)
```

### **Data Transaksi (Per Periode)**
```
✅ demografi_desa (10 record)
   - 5 kelompok umur × 2 desa = 10 record

✅ kebutuhan_komoditas (10 record)
   - 5 komoditas × 2 desa = 10 record
   - Status: 'resmi' (sudah disetujui)

✅ ketersediaan_komoditas (10 record)
   - 5 komoditas × 2 desa = 10 record

✅ hasil_kalkulasi (10 record)
   - 5 komoditas × 2 desa = 10 record
   - Status: 'resmi' (dengan versi)
   - Surplus/Defisit sudah jelas:
     * Mekar Jaya: 3 Surplus, 2 Defisit
     * Sukamaju: 1 Defisit, 4 Surplus
```

---

## ✅ Checklist Feature Perencanaan

### **Data Input**
- [ ] Demografi Desa bisa di-input (170 jiwa + 220 jiwa)
- [ ] Standar AKG bisa di-input atau auto-load dari master

### **Kalkulasi**
- [ ] Button "Jalankan Kalkulasi" bekerja
- [ ] Hasil kalkulasi muncul di halaman KebutuhanKomoditas
- [ ] Total kebutuhan per komoditas ter-hitung dengan benar

### **Report Surplus/Defisit**
- [ ] Report muncul dengan data dari hasil_kalkulasi
- [ ] Filter per Desa berfungsi
- [ ] Filter per Status (Surplus/Defisit/Seimbang) berfungsi
- [ ] Ringkasan menampilkan jumlah per status

### **Perencanaan Pengadaan**
- [ ] Komoditas DEFISIT bisa di-ajukan untuk pembelian
- [ ] Ajukan Pembelian → Buka halaman penawaran dari desa lain
- [ ] Desa Lain bisa Accept/Reject penawaran
- [ ] Saat Accept → Auto-create draft PO untuk Pembelian

### **Integration**
- [ ] Data hasil_kalkulasi terintegrasi dengan Gudang
- [ ] Rekomendasi pengadaan bisa disetujui/ditolak Gudang
- [ ] Draft PO otomatis masuk ke modul Pembelian
- [ ] Stok Gudang update saat penerimaan barang

---

## 📝 Notes untuk Development

1. **Prioritas Urutan Development:**
   - ✅ Data Dasar Desa (Demografi + Standar AKG)
   - ✅ Kalkulasi Kebutuhan (Automated)
   - ✅ Report Surplus/Defisit (dari Hasil Kalkulasi)
   - ⏳ Perencanaan Pengadaan (Lelang/Penawaran)
   - ⏳ Integration Gudang & Pembelian

2. **Data Realistis:**
   - Gunakan standar gizi AKG real
   - Gunakan jumlah jiwa real (tidak dummy)
   - Surplus/Defisit harus masuk akal (bukan random)

3. **Automation:**
   - Kalkulasi kebutuhan HARUS otomatis (jangan manual input)
   - Report HARUS auto-generate dari hasil_kalkulasi + stok gudang
   - Perencanaan pengadaan HARUS ter-match dengan desa yang surplus

4. **User Flow:**
   - Manajer Perencanaan: Input data, jalankan kalkulasi, ajukan pengadaan
   - Admin Gudang: Review rekomendasi, setuju/tolak, update stok
   - Staf Pembelian: Proses draft PO dari Perencanaan
