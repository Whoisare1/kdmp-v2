# 📚 Panduan Penggunaan Seeder Perencanaan

## Daftar Seeder Tersedia

### 1. **PerencanaanDummyDataSeeder** 
   - **File:** `database/seeders/PerencanaanDummyDataSeeder.php`
   - **Tujuan:** Data dummy sederhana untuk testing komponen individual
   - **Data:** 1 Desa (menggunakan entitas existing), 5 Komoditas
   - **Gunakan untuk:** 
     - Testing form & validasi
     - Testing display data perencanaan
     - Development tanpa perlu banyak data

### 2. **PerencanaanRealisticDataSeeder** ⭐ RECOMMENDED
   - **File:** `database/seeders/PerencanaanRealisticDataSeeder.php`
   - **Tujuan:** Data real untuk testing flow end-to-end
   - **Data:** 2 Desa (Mekar Jaya & Sukamaju), 5 Komoditas, Surplus/Defisit berbeda
   - **Gunakan untuk:**
     - **✅ Testing rekomendasi pengadaan antar desa**
     - **✅ Testing matching surplus/defisit**
     - **✅ Testing flow: Perencanaan → Gudang → Pembelian**
     - **✅ UAT (User Acceptance Testing)**
     - **✅ Demo ke stakeholder**

---

## Cara Menggunakan

### **Reset & Seed Fresh (Recommended)**
```bash
# Hapus semua data
php artisan migrate:fresh

# Seed dari awal
php artisan db:seed

# Output akan menjalankan:
# 1. PeranSeeder (role)
# 2. DataAwalSeeder (entitas, gudang, master data)
# 3. M2PerencanaanSeeder (standar kebutuhan dasar)
# 4. PerencanaanRealisticDataSeeder ⭐ (data real 2 desa)
# 5. KonsinyasiDemoSeeder (konsinyasi demo)
```

### **Seed Hanya Perencanaan (Tanpa Reset)**
```bash
# Jika database sudah ada, seed hanya perencanaan
php artisan db:seed --class=PerencanaanRealisticDataSeeder

# Atau jika ingin data dummy (1 desa)
php artisan db:seed --class=PerencanaanDummyDataSeeder
```

---

## Perbandingan Seeder

| Aspek | Dummy Seeder | Realistic Seeder ⭐ |
|-------|--------------|-------------------|
| **Jumlah Desa** | 1 | 2 |
| **Demografi** | 270 jiwa | Mekar: 270 jiwa, Sukamaju: 220 jiwa |
| **Komoditas** | 5 | 5 |
| **Surplus/Defisit** | Semua ada | **Berbeda per desa** |
| **Matching Data** | Minimal | **Rich untuk matching** |
| **Testing Flow** | Komponen | **End-to-end** |
| **Cocok untuk** | Dev lokal | **UAT, Demo, PR** |
| **Data Realistis** | Simulasi | **Realistic scenario** |

---

## Data yang Dihasilkan

### **PerencanaanDummyDataSeeder**
```
1 Desa (Mekar Jaya dari entitas existing)
├── Demografi: 270 jiwa
├── Komoditas: 5 item
├── Ketersediaan: 1 set per komoditas
└── Hasil Kalkulasi: Mix surplus/defisit
    ├── Surplus: Beras, Gula, Minyak
    └── Defisit: Jagung, Telur
```

### **PerencanaanRealisticDataSeeder** ⭐
```
2 Desa (Mekar Jaya & Sukamaju)

DESA MEKAR JAYA (270 jiwa)
├── Demografi: 20 balita, 50 anak, 45 remaja, 115 dewasa, 40 lansia
├── Komoditas & Ketersediaan:
│   ├── 🍚 Beras: Kebutuhan 350 KG, Tersedia 850 KG → SURPLUS 500 ✅
│   ├── 🌽 Jagung: Kebutuhan 360 KG, Tersedia 60 KG → DEFISIT 300 ⚠️
│   ├── 🍬 Gula: Kebutuhan 60 KG, Tersedia 65 KG → SURPLUS 5 ✅
│   ├── 🛢️ Minyak: Kebutuhan 50 LTR, Tersedia 65 LTR → SURPLUS 15 ✅
│   └── 🥚 Telur: Kebutuhan 60 KG, Tersedia 40 KG → DEFISIT 20 ⚠️
└── Rekomendasi:
    ├── Beli Jagung 300 KG dari Sukamaju (surplus)
    └── Beli Telur 20 KG dari Sukamaju (surplus 15) + supplier

DESA SUKAMAJU (220 jiwa)
├── Demografi: 15 balita, 40 anak, 35 remaja, 100 dewasa, 30 lansia
├── Komoditas & Ketersediaan:
│   ├── 🍚 Beras: Kebutuhan 280 KG, Tersedia 120 KG → DEFISIT 160 ⚠️
│   ├── 🌽 Jagung: Kebutuhan 290 KG, Tersedia 650 KG → SURPLUS 360 ✅
│   ├── 🍬 Gula: Kebutuhan 50 KG, Tersedia 60 KG → SURPLUS 10 ✅
│   ├── 🛢️ Minyak: Kebutuhan 40 LTR, Tersedia 50 LTR → SURPLUS 10 ✅
│   └── 🥚 Telur: Kebutuhan 50 KG, Tersedia 65 KG → SURPLUS 15 ✅
└── Rekomendasi:
    ├── Beli Beras 160 KG dari Mekar Jaya (surplus)
    └── Jual Jagung 360 KG ke Mekar Jaya + supplier
```

---

## Testing Checklist

### ✅ Setup Awal
- [ ] Database sudah di-migrate
- [ ] Seeder sudah dijalankan (`php artisan db:seed`)
- [ ] Data ada di database

### ✅ Perencanaan Module
- [ ] Login Admin Gudang Mekar Jaya (`gudang@kdmp-a.test`)
- [ ] Lihat Dashboard Perencanaan
- [ ] Verifikasi:
  - [ ] Demografi: 270 jiwa
  - [ ] Komoditas: 5 item
  - [ ] Surplus/Defisit data ada
  - [ ] Rekomendasi muncul untuk komoditas defisit

### ✅ Gudang Module Integration
- [ ] Menu Perencanaan → Rekomendasi Pengadaan Desa
- [ ] Lihat daftar komoditas yang perlu pengadaan
- [ ] Menu Gudang → Pencocokan Surplus/Defisit
- [ ] Verifikasi matching data:
  - [ ] Mekar Jaya Jagung defisit cocok Sukamaju surplus ✅
  - [ ] Mekar Jaya Telur defisit cocok Sukamaju surplus ✅
  - [ ] Mekar Jaya Beras surplus cocok Sukamaju defisit ✅

### ✅ Pembelian Module Integration
- [ ] Login Staf Pembelian Mekar Jaya
- [ ] Lihat Draft PO dari Perencanaan
- [ ] Proses draft menjadi Purchase Order
- [ ] Verifikasi:
  - [ ] Jagung 300 KG dari Sukamaju
  - [ ] Telur 20 KG (atau 15 + supplier)

### ✅ Flow End-to-End
- [ ] Admin Gudang Mekar Jaya ajukan pengadaan Jagung
- [ ] Admin Gudang Sukamaju menerima & setuju
- [ ] Stok Sukamaju berkurang -300 KG
- [ ] Draft PO muncul di Pembelian Mekar Jaya
- [ ] Staf Pembelian proses menjadi order
- [ ] Penerimaan barang → Stok Mekar Jaya +300 KG

---

## Update DatabaseSeeder.php

**File:** `database/seeders/DatabaseSeeder.php`

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PeranSeeder::class,
            DataAwalSeeder::class,
            M2PerencanaanSeeder::class,
            PerencanaanRealisticDataSeeder::class,  // ⭐ DATA REAL (Recommended)
            // PerencanaanDummyDataSeeder::class,   // Jika ingin 1 desa dummy
            KonsinyasiDemoSeeder::class,
        ]);
        
        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') {
            \App\Services\TenantAkuntansiService::provisionAllTenants();
        }
    }
}
```

---

## Troubleshooting

### ❌ Error: "Tidak ada entitas yang ditemukan"
**Penyebab:** DataAwalSeeder belum dijalankan
**Solusi:**
```bash
php artisan db:seed --class=DataAwalSeeder
php artisan db:seed --class=PerencanaanRealisticDataSeeder
```

### ❌ Error: "Column 'jumlah_laki_laki' tidak ditemukan"
**Penyebab:** Kolom DemografiDesa berbeda
**Solusi:** Update seeder ke versi terbaru (sudah fix)

### ❌ Error: "Wilayah tidak ditemukan"
**Penyebab:** Wilayah belum dibuat di DataAwalSeeder
**Solusi:** 
```bash
# Reset & seed ulang dari awal
php artisan migrate:fresh
php artisan db:seed
```

---

## Verifikasi Data via SQL

```sql
-- Check data ada
SELECT COUNT(*) as total_komoditas FROM komoditas WHERE is_active = 1;
-- Expected: 5

SELECT COUNT(*) as total_demografi FROM demografi_desa WHERE tahun = 2026;
-- Expected: 10 (5 kelompok umur × 2 desa)

SELECT COUNT(*) as total_kalkulasi FROM hasil_kalkulasi WHERE tahun = 2026;
-- Expected: 10 (5 komoditas × 2 desa)

-- Check surplus/defisit
SELECT 
  w.nama as desa, 
  k.nama as komoditas, 
  hk.total_kebutuhan,
  hk.total_ketersediaan,
  hk.selisih,
  hk.status_surplus_defisit
FROM hasil_kalkulasi hk
JOIN wilayah w ON hk.id_wilayah = w.id
JOIN komoditas k ON hk.id_komoditas = k.id
WHERE hk.tahun = 2026 AND hk.bulan = 11
ORDER BY w.nama, k.nama;
```

---

## Status: ✅ READY FOR TESTING

Data sudah siap untuk:
- ✅ Feature testing
- ✅ Integration testing
- ✅ UAT (User Acceptance Testing)
- ✅ Demo ke stakeholder
- ✅ PR ke production

**Branch:** `feature/perencanaan`
**Status:** Siap untuk merge ke `main`
