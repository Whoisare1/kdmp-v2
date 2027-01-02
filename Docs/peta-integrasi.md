# Peta Integrasi Modul Kalkulasi dan Perencanaan

Status pada dokumen ini:

- **Jalan**: alur ditemukan di kode dan tercakup pengujian yang relevan.
- **Ada tapi rusak**: alur tersedia, tetapi audit menemukan kondisi yang dapat menghasilkan data atau tampilan keliru.
- **Belum ada**: mekanisme belum ditemukan pada kode yang diaudit.

## 1. Survei ke Data Dasar Desa

**Status: Jalan, dengan catatan.**

- `SurveySyncService` hanya menerima sesi survei berstatus `disetujui`.
- Sesi divalidasi agar berada pada entitas/wilayah yang sesuai.
- Data sesi demografi masuk ke data demografi perencanaan.
- Data potensi produksi masuk ke `ketersediaan_komoditas`.
- Data standar konsumsi masuk ke `standar_kebutuhan_komoditas`.
- Sinkronisasi mencatat hasil audit dan menghindari sesi lama menimpa sesi terbaru.
- Tes `SurveySyncBridgeTest` mencakup persetujuan sesi dan isolasi tenant.

Catatan audit: aturan satuan produksi dan satuan kebutuhan belum memiliki konversi lintas satuan yang tegas di service kalkulasi.

## 2. Kalkulasi Kebutuhan dan Neraca

**Status: Ada tapi rusak.**

- `KalkulasiKebutuhanService` membaca demografi, standar kebutuhan, dan ketersediaan produksi.
- Hasil disimpan ke `kebutuhan_komoditas` dan `hasil_kalkulasi`.
- Hasil memakai versi agar perubahan kalkulasi dapat dilacak.
- Master komoditas desa membatasi komoditas yang boleh dihitung.

Temuan penting:

- Kode mencari catatan produksi dalam rentang periode, tetapi mengambil satu catatan dengan `first()`, bukan agregasi yang eksplisit.
- Dashboard belum secara konsisten membatasi hasil ke versi terbaru yang berstatus `disetujui`.
- Neraca memilih versi terbaru, tetapi subquery-nya belum membatasi versi terbaru di antara hasil yang sudah disetujui.
- Konversi satuan produksi dan kebutuhan belum tersedia.

## 3. Report Surplus/Defisit ke Rekomendasi Antar-Desa

**Status: Jalan.**

- Report hanya membaca hasil kalkulasi yang berstatus `disetujui` dan komoditas aktif.
- Status `surplus` dan `defisit` dapat mengirim rekomendasi.
- Sistem mencari pasangan berdasarkan komoditas, tahun, bulan, status berlawanan, dan hasil resmi terbaru.
- Pengajuan diarahkan ke endpoint siaran rekomendasi Perencanaan.
- Rekomendasi yang cocok membuat permintaan antar-entitas dan PR otomatis untuk Gudang.

## 4. Jalur Pembuatan PR dan Status

### Jalur otomatis dari rekomendasi

1. Perencana menekan **Ajukan rekomendasi** atau mengirim rekomendasi ke semua desa yang cocok.
2. Sistem mencari hasil desa pasangan yang berstatus berlawanan.
3. Sistem membuat `PermintaanPengadaan` berstatus `diajukan`.
4. Sistem membuat detail PR berdasarkan hasil kalkulasi.
5. Gudang menerima notifikasi PR.
6. Gudang memverifikasi dan mengubah status PR.

### Jalur PR manual dari Perencanaan

- Pembuatan melalui form PR menghasilkan status `draft` atau `diajukan`, sesuai aksi yang dipilih.
- PR yang masih `draft` dapat diajukan ke Gudang.
- PR yang ditolak dapat dikembalikan ke `draft`.
- Setelah disetujui Gudang, proses lanjutan berada pada alur Gudang/Pembelian.

### Jalur surplus dari Neraca

- Tombol langsung di Neraca saat ini hanya menerima hasil berstatus `surplus`.
- PR surplus dibuat sebagai `draft` untuk verifikasi Gudang.
- Pengajuan defisit dan surplus antar-desa tersedia melalui Report/Rekomendasi.

## 5. Notifikasi

**Status: Jalan.**

- PR yang dibuat atau diajukan mengirim notifikasi kepada peran Gudang/Manajer pada entitas terkait.
- Pembaruan status PR dari Gudang mengirim notifikasi kembali kepada pembuat PR.
- Peringatan stok minimum dapat dikirim ke peran Perencana dan Manajer sesuai service notifikasi Gudang.
- Halaman Perencanaan menampilkan notifikasi pengadaan terbaru.

## 6. Pencegahan Pengajuan Ganda

**Status: Jalan, dengan cakupan terbatas.**

- PR otomatis tidak dibuat ulang jika hasil kalkulasi yang sama masih memiliki PR berstatus aktif.
- Permintaan pasangan antar-desa dicek berdasarkan dua hasil kalkulasi dan status permintaan aktif.
- Permintaan lama yang ditolak atau dibatalkan dapat diajukan kembali.
- Perubahan hasil kalkulasi resmi diverifikasi lagi sebelum proses Gudang dilanjutkan.

## 7. Peran dan Izin

**Status: Jalan.**

- Route Kalkulasi dan Perencanaan dilindungi peran `manajer`.
- Route pengelolaan Gudang dilindungi peran `admin_gudang`.
- Data dibatasi berdasarkan entitas/wilayah aktif.
- Hasil desa lain dapat dibaca untuk komparasi, tetapi tidak boleh dipakai untuk membuat PR dari desa aktif.

## 8. Ringkasan Audit

| Area | Status | Keterangan |
| --- | --- | --- |
| Survei disetujui ke Data Dasar | Jalan | Ada guard status dan isolasi entitas |
| Kalkulasi kebutuhan | Ada tapi rusak | Agregasi produksi dan pemilihan versi perlu diperjelas |
| Dashboard Kalkulasi | Ada tapi rusak | Belum konsisten hanya membaca hasil disetujui terbaru |
| Neraca Komoditas | Ada tapi rusak | Versi draft dapat berpotensi menutupi versi disetujui |
| Report ke rekomendasi | Jalan | Surplus dan defisit memiliki jalur pengajuan |
| PR ke Gudang | Jalan | PR otomatis dan manual memiliki status yang jelas |
| Notifikasi | Jalan | Notifikasi PR dan stok tersedia |
| Konversi satuan | Belum ada | Belum ada aturan aman untuk massa dan beda dimensi |
| Pengajuan ganda | Jalan | Ada pengecekan PR dan pasangan aktif |

