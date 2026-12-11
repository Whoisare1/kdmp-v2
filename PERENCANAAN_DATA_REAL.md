# 📊 Data Real Perencanaan - Desa Mekar Jaya & Sukamaju

## 🎯 Tujuan Testing
Data ini dibuat untuk menguji **flow rekomendasi pengadaan antar desa**:
- Lihat surplus/defisit per komoditas
- Ajukan pengadaan dari desa lain yang surplus
- Verifikasi integrasi Perencanaan → Gudang → Pembelian

---

## 👥 Demografi

### Desa Mekar Jaya (270 jiwa)
| Kelompok Umur | Jumlah |
|--------------|--------|
| Balita       | 20 jiwa |
| Anak         | 50 jiwa |
| Remaja       | 45 jiwa |
| Dewasa       | 115 jiwa |
| Lansia       | 40 jiwa |
| **TOTAL**    | **270 jiwa** |

### Desa Sukamaju (220 jiwa)
| Kelompok Umur | Jumlah |
|--------------|--------|
| Balita       | 15 jiwa |
| Anak         | 40 jiwa |
| Remaja       | 35 jiwa |
| Dewasa       | 100 jiwa |
| Lansia       | 30 jiwa |
| **TOTAL**    | **220 jiwa** |

---

## 📦 Komoditas & Standar Kebutuhan

### 1. **Beras** (KG/orang/hari)
- Balita: 0.12 KG | Anak: 0.20 KG | Remaja: 0.28 KG | Dewasa: 0.30 KG | Lansia: 0.22 KG

### 2. **Jagung** (KG/orang/hari)
- Balita: 0.08 KG | Anak: 0.15 KG | Remaja: 0.18 KG | Dewasa: 0.20 KG | Lansia: 0.12 KG

### 3. **Gula Pasir** (KG/orang/hari)
- Balita: 0.010 KG | Anak: 0.025 KG | Remaja: 0.035 KG | Dewasa: 0.030 KG | Lansia: 0.020 KG

### 4. **Minyak Goreng** (LTR/orang/hari)
- Balita: 0.008 LTR | Anak: 0.018 LTR | Remaja: 0.025 LTR | Dewasa: 0.020 LTR | Lansia: 0.015 LTR

### 5. **Telur Ayam** (KG/orang/hari)
- Balita: 0.040 KG | Anak: 0.060 KG | Remaja: 0.070 KG | Dewasa: 0.060 KG | Lansia: 0.050 KG

---

## 📈 DESA MEKAR JAYA - Surplus & Defisit

| # | Komoditas | Kebutuhan | Tersedia | Selisih | Status | Rekomendasi |
|---|-----------|-----------|----------|---------|--------|-------------|
| 1 | 🍚 Beras | 350 KG | 850 KG | **+500** | **📈 SURPLUS** | Tawarkan 500 KG ke Sukamaju atau supplier lain |
| 2 | 🌽 Jagung | 360 KG | 60 KG | **-300** | **📉 DEFISIT** | **[AJUKAN PO] 300 KG dari Sukamaju (surplus) atau supplier** |
| 3 | 🍬 Gula Pasir | 60 KG | 65 KG | +5 | ✅ SURPLUS | Cukup dengan cadangan kecil |
| 4 | 🛢️ Minyak Goreng | 50 LTR | 65 LTR | **+15** | **📈 SURPLUS** | Tawarkan ke Sukamaju atau gunakan cadangan |
| 5 | 🥚 Telur Ayam | 60 KG | 40 KG | **-20** | **📉 DEFISIT** | **[AJUKAN PO] 20 KG dari Sukamaju (surplus) atau supplier** |

### 🎯 Action Items Mekar Jaya:
- ✅ **Dapat JUAL:** Beras 500 KG, Minyak 15 LTR, Gula 5 KG
- ⚠️ **Harus BELI:** Jagung 300 KG, Telur 20 KG
- 💡 **Saran:** Hubungi Sukamaju untuk deal barter/beli Jagung & Telur (Sukamaju surplus)

---

## 📉 DESA SUKAMAJU - Surplus & Defisit

| # | Komoditas | Kebutuhan | Tersedia | Selisih | Status | Rekomendasi |
|---|-----------|-----------|----------|---------|--------|-------------|
| 1 | 🍚 Beras | 280 KG | 120 KG | **-160** | **📉 DEFISIT** | **[AJUKAN PO] 160 KG dari Mekar Jaya (surplus) atau supplier utama** |
| 2 | 🌽 Jagung | 290 KG | 650 KG | **+360** | **📈 SURPLUS** | Tawarkan 360 KG ke Mekar Jaya (butuh 300 KG) dan/atau jual |
| 3 | 🍬 Gula Pasir | 50 KG | 60 KG | +10 | ✅ SURPLUS | Cukup dengan cadangan |
| 4 | 🛢️ Minyak Goreng | 40 LTR | 50 LTR | +10 | ✅ SURPLUS | Tawarkan ke Mekar Jaya atau cadangan |
| 5 | 🥚 Telur Ayam | 50 KG | 65 KG | **+15** | **📈 SURPLUS** | Tawarkan ke Mekar Jaya (butuh 20 KG, surplus 15 KG) atau jual |

### 🎯 Action Items Sukamaju:
- ✅ **Dapat JUAL:** Jagung 360 KG, Telur 15 KG, Gula 10 KG, Minyak 10 LTR
- ⚠️ **Harus BELI:** Beras 160 KG
- 💡 **Saran:** Hubungi Mekar Jaya untuk deal barter/beli Beras (Mekar surplus, kita butuh)

---

## 🔄 Skenario Testing Flow Rekomendasi

### **FLOW 1: Mekar Jaya Ajukan Pembelian Jagung**

```
1. Login Admin Gudang Mekar Jaya
   ↓
2. Lihat Dashboard Perencanaan → Komoditas Defisit
   - Jagung: Kebutuhan 360 KG, Tersedia 60 KG, Defisit 300 KG
   ↓
3. Klik "Ajukan Pengadaan" atau "Buat PO"
   - Pilih Jagung 300 KG
   - Sistem otomatis melihat Sukamaju surplus Jagung 360 KG
   ↓
4. Rekomendasi muncul:
   - ✅ Sukamaju (Surplus 360 KG, Jarak dekat)
   - ⚠️ Supplier lain (jarak jauh, harga lebih tinggi)
   ↓
5. Pilih Sukamaju → Buat Draft PO/Rekomendasi
   ↓
6. PO Rekomendasi dikirim ke Gudang Sukamaju (notifikasi)
```

### **FLOW 2: Sukamaju Terima & Setujui PO**

```
1. Login Admin Gudang Sukamaju
   ↓
2. Lihat Daftar "Rekomendasi Pengadaan Masuk"
   - Mekar Jaya: Request Jagung 300 KG
   ↓
3. Review:
   - Sukamaju surplus Jagung 360 KG ✅
   - Request 300 KG (tidak melebihi surplus) ✅
   - Harga beli atau barter? (lihat master_pihak) ✅
   ↓
4. Klik "SETUJUI" atau "TOLAK"
   ↓
5. Jika SETUJUI:
   - Kurangi stok Sukamaju -300 KG Jagung
   - Buat Draft Pembelian di sistem Pembelian Mekar Jaya
   - Notifikasi ke Pembelian Mekar Jaya: "PO dari Sukamaju siap diproses"
   ↓
6. Staf Pembelian Mekar Jaya melihat draft order
   - Klik "Proses" untuk convert ke Purchase Order resmi
```

### **FLOW 3: Verifikasi Stok & Penerimaan**

```
1. Mekar Jaya gudang terima barang dari Sukamaju
   ↓
2. Input Penerimaan Barang (qty + kondisi)
   - Jagung 300 KG diterima ✅
   ↓
3. Stok gudang Mekar Jaya +300 KG Jagung
   - Kalkulasi ulang → Jagung kini CUKUP ✅
   ↓
4. Sukamaju verifikasi pengiriman
   - Stok -300 KG Jagung final ✅
   - Jagung surplus berkurang jadi +60 KG ✅
```

---

## 🔧 Cara Testing

### **Setup (sudah selesai):**
```bash
php artisan db:seed --class=PerencanaanRealisticDataSeeder
```

### **Login Accounts:**
- **Mekar Jaya:**
  - Admin Gudang: `gudang@kdmp-a.test` / `password`
  - Staf Pembelian: `pembelian@kdmp-a.test` / `password`

- **Sukamaju:**
  - Admin Gudang: `gudang@kdmp-b.test` / `password`
  - Staf Pembelian: `pembelian@kdmp-b.test` / `password`

### **Test Checklist:**

#### ✅ Perencanaan (Lihat Surplus/Defisit)
- [ ] Login Mekar Jaya Admin Gudang
- [ ] Lihat Dashboard Perencanaan
- [ ] Verifikasi data:
  - [ ] Jagung Defisit -300 KG (Kebutuhan 360, Tersedia 60)
  - [ ] Beras Surplus +500 KG (Kebutuhan 350, Tersedia 850)
  - [ ] Telur Defisit -20 KG (Kebutuhan 60, Tersedia 40)
- [ ] Lihat Rekomendasi: "Ajukan Pengadaan Jagung 300 KG"

#### ✅ Gudang (Lihat Rekomendasi Pengadaan)
- [ ] Di menu Gudang → Rekomendasi Pengadaan Desa
- [ ] Lihat daftar komoditas defisit per desa
- [ ] Verifikasi:
  - [ ] Mekar Jaya defisit Jagung & Telur
  - [ ] Sukamaju defisit Beras

#### ✅ Pencocokan Surplus/Defisit (Matching)
- [ ] Di menu Gudang → Pencocokan Surplus/Defisit
- [ ] Lihat:
  - [ ] Mekar Jaya Jagung defisit -300 cocok dengan Sukamaju surplus +360 ✅
  - [ ] Mekar Jaya Beras surplus +500 cocok dengan Sukamaju defisit -160 ✅
- [ ] Klik "Ajukan Pembelian" untuk Jagung dari Sukamaju

#### ✅ Pembelian (Auto Draft)
- [ ] Login Mekar Jaya Staf Pembelian
- [ ] Lihat Draft PO dari Perencanaan
- [ ] Verifikasi:
  - [ ] Jagung 300 KG dari Sukamaju (auto-suggested)
  - [ ] Harga standard atau custom?
  - [ ] Tanggal pengiriman?
- [ ] Proses Draft menjadi PO resmi

---

## 📊 Database Verification

### Query untuk verifikasi data:

```sql
-- Lihat hasil kalkulasi Mekar Jaya (ID wilayah: 1)
SELECT 
  k.nama as komoditas,
  hk.total_kebutuhan,
  hk.total_ketersediaan,
  hk.selisih,
  hk.status_surplus_defisit,
  hk.persentase_kecukupan
FROM hasil_kalkulasi hk
JOIN komoditas k ON hk.id_komoditas = k.id
WHERE hk.id_wilayah = 1
ORDER BY k.nama;

-- Lihat hasil kalkulasi Sukamaju (ID wilayah: 2)
SELECT 
  k.nama as komoditas,
  hk.total_kebutuhan,
  hk.total_ketersediaan,
  hk.selisih,
  hk.status_surplus_defisit,
  hk.persentase_kecukupan
FROM hasil_kalkulasi hk
JOIN komoditas k ON hk.id_komoditas = k.id
WHERE hk.id_wilayah = 2
ORDER BY k.nama;

-- Lihat demografi
SELECT * FROM demografi_desa WHERE tahun = 2026;

-- Lihat ketersediaan
SELECT k.nama, kk.jumlah_produksi, kk.satuan, w.nama as desa
FROM ketersediaan_komoditas kk
JOIN komoditas k ON kk.id_komoditas = k.id
JOIN wilayah w ON kk.id_wilayah = w.id
WHERE kk.tahun = 2026 AND kk.bulan = 11;
```

---

## 🚀 Expected Results

### Mekar Jaya Status:
```
📊 Perencanaan Mekar Jaya (270 jiwa, Nov 2026)

✅ SURPLUS (Jual/Tawarkan):
   - Beras: +500 KG (Kebutuhan 350, Tersedia 850)
   - Minyak Goreng: +15 LTR (Kebutuhan 50, Tersedia 65)
   - Gula Pasir: +5 KG (Kebutuhan 60, Tersedia 65)

⚠️ DEFISIT (Ajukan Pengadaan):
   - Jagung: -300 KG (Kebutuhan 360, Tersedia 60)
   - Telur Ayam: -20 KG (Kebutuhan 60, Tersedia 40)

💡 REKOMENDASI:
   - Beli Jagung 300 KG dari Sukamaju (surplus 360 KG) ✅
   - Beli Telur 20 KG dari Sukamaju (surplus 15 KG, kurang 5 KG) + supplier
   - Jual Beras 500 KG ke Sukamaju atau pasar
```

### Sukamaju Status:
```
📊 Perencanaan Sukamaju (220 jiwa, Nov 2026)

✅ SURPLUS (Jual/Tawarkan):
   - Jagung: +360 KG (Kebutuhan 290, Tersedia 650)
   - Telur Ayam: +15 KG (Kebutuhan 50, Tersedia 65)
   - Gula Pasir: +10 KG (Kebutuhan 50, Tersedia 60)
   - Minyak Goreng: +10 LTR (Kebutuhan 40, Tersedia 50)

⚠️ DEFISIT (Ajukan Pengadaan):
   - Beras: -160 KG (Kebutuhan 280, Tersedia 120)

💡 REKOMENDASI:
   - Beli Beras 160 KG dari Mekar Jaya (surplus 500 KG) ✅
   - Jual Jagung 300-360 KG ke Mekar Jaya + supplier lain
```

---

## ✅ Data Ready untuk Testing!

Branch `feature/perencanaan` sudah memiliki:
- ✅ 2 Desa dengan demografis realistis
- ✅ 5 Komoditas dengan standar kebutuhan
- ✅ Surplus/Defisit real untuk setiap komoditas
- ✅ Rekomendasi pengadaan antar desa
- ✅ Siap ditest flow Perencanaan → Gudang → Pembelian
