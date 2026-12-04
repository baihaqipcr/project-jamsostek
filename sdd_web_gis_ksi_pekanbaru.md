# System Design Document (SDD)
## Rancang Bangun Sistem Informasi Geografis (Web-GIS) untuk Pencatatan dan Pemetaan Spasial Potensi Tenaga Kerja pada Bidang Kepesertaan Korporasi dan Institusi (KSI) BPJS Ketenagakerjaan Kota Pekanbaru

> **INSTRUKSI WAJIB UNTUK AI AGENT (READ FIRST):**
> Dokumen ini adalah *Single Source of Truth* untuk pengembangan proyek. **DILARANG** langsung menulis, memodifikasi, atau menghapus kode sebelum Anda menyelesaikan **Bagian 8 (Tahap Konfirmasi AI Agent)** dan mendapatkan persetujuan eksplisit dari pengguna.

---

## 1. Ringkasan Proyek & Ruang Lingkup

### 1.1 Tujuan Sistem
Membangun aplikasi **Web-GIS** berbasis *Map-Centric* yang menggabungkan manajemen data potensi calon peserta (Bidang KSI) dengan analisis spasial wilayah Kota Pekanbaru. Sistem ini membantu petugas lapangan dan manajemen dalam memantau sebaran potensi tenaga kerja, estimasi iuran, status tindak lanjut, serta kepemilikan data (*Data Ownership*) secara akurat dan *real-time*.

### 1.2 Cakupan Wilayah Spasial
Fokus pemetaan mencakup **15 Kecamatan di Kota Pekanbaru**, Riau:
1. Binawidya
2. Bukit Raya
3. Kulim
4. Lima Puluh
5. Marpoyan Damai
6. Payung Sekaki
7. Pekanbaru Kota
8. Rumbai
9. Rumbai Barat
10. Rumbai Timur
11. Sail
12. Senapelan
13. Sukajadi
14. Tenayan Raya
15. Tuah Madani

---

## 2. Arsitektur & Tech Stack

* **Backend Framework:** Laravel 13 (PHP)
* **Database:** MySQL (Laragon Local Environment)
* **Frontend & Styling:** Blade Templates / React (sesuai struktur eksisting), Tailwind CSS, Framer Motion / CSS Transitions
* **GIS & Mapping Engine:**
  * **Leaflet.js** (Core Map Engine)
  * **Leaflet.markercluster** (Pengelompokan pin padat)
  * **Leaflet.heat** (Visualisasi *heatmap* konsentrasi potensi/iuran)
  * **Data Spasial:** File GeoJSON batas 15 kecamatan (`public/geojson/pekanbaru_kecamatan.geojson`)
* **Autentikasi:** Laravel Auth (Email & Password) + `laravel/socialite` (Google OAuth 2.0)
* **Manajemen Excel:** `exceljs` / Laravel Excel (14 kolom standar)

---

## 3. Desain Antarmuka (UI/UX) & Branding

### 3.1 Palet Warna Resmi (Strict BPJS Branding)
* **Primary (Hijau Tua):** `#3AB44A` — Tombol utama, status *Closing/Terdaftar*, aksen branding utama.
* **Secondary (Biru Cyan):** `#05ADDC` — Efek *glow* fokus input, indikator interaktif, tombol rute/aksi sekunder.
* **Accent (Hijau Lime):** `#D6E65D` — *Highlight* halus, gradien transisi, indikator perhatian.
* **Glass Surface:** Semi-transparan (`bg-white/80 backdrop-blur-md border border-white/30`) untuk panel melayang di atas peta.

### 3.2 Aset Visual
* **Logo Sidebar:** `public/img/jamsostek.jpg`
* **Favicon Tab Browser:** `public/img/favicon.png`

### 3.3 Prinsip Desain (Anti AI-Slop & Map-Centric)
1. **Tanpa Banner Raksasa:** Hindari *hero banner* ucapan selamat datang yang memakan ruang layar. Gunakan header ringkas agar peta dan data langsung terlihat.
2. **Map-Centric Dashboard:** Halaman utama Web-GIS menampilkan kanvas peta Kota Pekanbaru secara penuh (*full-viewport*), dengan panel filter dan ringkasan agregat melayang (*floating glassmorphism panel*) yang dapat dilipat (*collapsible*).
3. **Isolasi Navigasi Tim (Sidebar Accordion):** Semua fitur di bawah tanggung jawab modul ini (Peta Spasial, Daftar Potensi, Tambah Potensi, Impor Potensi, Profil Petugas, Export Excel) dibungkus dalam satu *accordion/dropdown* **"Daftar Potensi"** agar tidak bertabrakan dengan modul anggota tim lain.
4. **Kepadatan Data Operasional:** Tabel dan kartu ringkasan dibuat padat, rapi, dan responsif dengan format nama pengguna yang bersih (*Title Case*, tanpa tanda baca mentah).

---

## 4. Desain Database & Skema Data

### 4.1 Tabel `users`
* `id` (BigInt, PK)
* `name` (String)
* `email` (String, Unique)
* `password` (String, Nullable — mendukung Google OAuth)
* `google_id` (String, Nullable, Unique)
* `role` / `bidang` (String, default: `Bidang KSI`)
* `timestamps`

### 4.2 Tabel `potensi`
* `id` (BigInt, PK)
* `user_id` (ForeignId -> `users.id`, Nullable — kunci **Data Ownership**)
* `tanggal_input` (Date)
* `nama_usaha` (String, Indexed)
* `npwp` (String, Nullable, Indexed)
* `segmen` (Enum/String: `PU`, `BPU`, `Jakon`, dll.)
* `uraian` (Text, Nullable)
* `estimasi_tk` (Integer, default: 0)
* `estimasi_upah` (BigInt/Decimal, default: 0)
* `estimasi_iuran` (BigInt/Decimal, default: 0)
* `programs` (JSON/String: `JKK`, `JKM`, `JHT`, `JP`, `JKP`)
* `status` (String: `Baru`, `Sudah dihubungi`, `Prospek`, `Jadi peserta`, `Ditolak`)
* `alamat` (Text)
* `kecamatan` (String, Indexed — mengacu pada 15 kecamatan Pekanbaru)
* `latitude` (Decimal 10,8, Nullable — opsional saat impor Excel)
* `longitude` (Decimal 11,8, Nullable — opsional saat impor Excel)
* `catatan` (Text, Nullable)
* `deleted_at` (Timestamp, Nullable — **Soft Delete** untuk pelepasan kepemilikan data)
* `timestamps`

---

## 5. Spesifikasi Fitur Utama

### 5.1 Autentikasi
* Login standar menggunakan **Email & Password**.
* Login alternatif menggunakan **Masuk dengan Google** (`laravel/socialite`) dengan pencocokan otomatis berdasarkan `google_id` atau `email`.

### 5.2 Modul Web-GIS (Pemetaan Spasial Pekanbaru)
* **Peta Tematik (Choropleth):** Poligon 15 kecamatan Kota Pekanbaru yang diwarnai berdasarkan intensitas jumlah potensi atau total estimasi iuran.
* **Marker Berbasis Status & Clustering:** Pin perusahaan dikelompokkan dengan `Leaflet.markercluster` dan dibedakan warnanya berdasarkan status tindak lanjut.
* **Layer Switcher:** Pengguna dapat beralih antara *Base Map* (OSM/Satelit) dan *Overlay* (Marker, Choropleth Kecamatan, Heatmap Iuran/TK).
* **Popup & Drawer Detail:** Klik marker menampilkan info perusahaan, estimasi TK/iuran, petugas pemegang, serta tombol langsung **"Rute Google Maps"** (`https://www.google.com/maps/dir/?api=1&destination=LAT,LNG`).
* **Filter Spasial Real-Time:** Filter berdasarkan Kecamatan, Segmen, Status, dan Kepemilikan (*Potensi Saya* vs *Semua Potensi*).
* **Geolocation & Radius:** Tombol "Lokasi Saya" untuk melihat potensi perusahaan terdekat dalam radius 1–3 km dari posisi petugas.

### 5.3 Daftar Potensi & Agregat Dinamis
* Kartu ringkasan (**Potensi Aktif** dan **Estimasi Iuran**) dilengkapi *dropdown* mode kalkulasi:
  1. **Halaman Ini** (dihitung dari data paginasi aktif).
  2. **Sesuai Filter** (agregasi *backend* mengikuti filter aktif).
  3. **Keseluruhan** (total global seluruh data di database).

### 5.4 Formulir Tambah/Edit Potensi
* Menggunakan tata letak **Grid 3-Card Glassmorphism**:
  * *Card 1:* Informasi Perusahaan (Nama, NPWP, Segmen, Uraian, Tanggal Input).
  * *Card 2:* Estimasi & Program (TK, Upah & Iuran berformat Rupiah otomatis, Checkbox Program, Status).
  * *Card 3:* Lokasi & Catatan (Alamat, Dropdown 15 Kecamatan Pekanbaru, Lat/Lng, tombol **Pilih Lokasi di Peta** via Modal Leaflet, Catatan).

### 5.5 Impor & Ekspor Excel (Data Ownership & Selective Import)
* Mendukung struktur **14 kolom standar** dengan koordinat GPS bersifat opsional.
* **Aturan Selective Import:**
  * Satu data (berdasarkan `npwp` atau `nama_usaha`) hanya boleh dipegang oleh **satu pegawai aktif** (`user_id` != null & != `auth()->id()`).
  * Jika Pegawai A menghapus data (Soft Delete / `user_id = null`), lalu Pegawai B mengimpor file Excel yang sama, sistem **hanya mengimpor data yang bebas/dihapus** untuk Pegawai B, dan **melewati (*skip*)** data yang masih aktif dipegang Pegawai A.
  * Sistem menampilkan notifikasi ringkas: jumlah & daftar data yang berhasil diimpor vs yang dilewati.

---

## 6. Spesifikasi API & Endpoint Spasial

| Method | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/potensi` | Halaman utama Daftar Potensi (terintegrasi agregat & tabel) |
| `GET` | `/peta` (atau `/gis`) | Halaman utama Web-GIS Full-Screen Kota Pekanbaru |
| `GET` | `/api/potensi/geojson` | Mengembalikan data potensi dalam format GeoJSON `FeatureCollection` (mendukung query filter `kecamatan`, `segmen`, `status`, `scope`) |
| `GET` | `/api/potensi/choropleth` | Mengembalikan agregasi jumlah potensi, total TK, dan total iuran per kecamatan untuk pewarnaan poligon GeoJSON |
| `POST` | `/potensi/import` | Endpoint impor Excel dengan logika *Selective Import* |
| `GET` | `/auth/google` | Redirect OAuth Google |
| `GET` | `/auth/google/callback` | Callback OAuth Google |

---

## 7. Rencana Implementasi Bertahap (Roadmap)

* **Fase 1 — Fondasi Database & Spasial:** Migrasi penambahan kolom `kecamatan`, `deleted_at` (SoftDeletes), `google_id`, serta penempatan file `public/geojson/pekanbaru_kecamatan.geojson`.
* **Fase 2 — Backend API & Logika Bisnis:** Pembuatan endpoint `/api/potensi/geojson`, `/api/potensi/choropleth`, agregasi 3-mode, dan refactor *Selective Import* Excel.
* **Fase 3 — Antarmuka Web-GIS (Leaflet.js):** Pembangunan halaman peta *full-screen*, integrasi Choropleth 15 kecamatan, MarkerCluster, Heatmap, Filter Spasial, dan Popup Rute Google Maps.
* **Fase 4 — Perombakan UI/UX (Anti AI-Slop):** Implementasi Sidebar Accordion, Logo & Favicon baru, pemangkasan banner raksasa, dan Grid 3-Card untuk Form Tambah Potensi + Modal Peta.
* **Fase 5 — Integrasi Auth Google & Pengujian:** Pemasangan Socialite Google OAuth, uji coba *Data Ownership*, dan validasi responsivitas.

---

## 8. Tahap Konfirmasi AI Agent (MANDATORY CHECKPOINT)

**Perintah untuk AI Agent:**
Sebelum Anda memulai **Fase 1** atau mengubah file apa pun di dalam *workspace*, Anda **WAJIB** memeriksa struktur proyek saat ini dan membalas kepada pengguna menggunakan format konfirmasi di bawah ini:

1. **Ringkasan Pemahaman:** Jelaskan secara singkat (maksimal 3–5 poin) apa yang akan Anda bangun berdasarkan dokumen SDD ini.
2. **Audit File Eksisting:** Sebutkan file-file utama di proyek saat ini yang akan Anda sentuh (Model, Controller, Migration, Routes, Views/Components).
3. **Klarifikasi (Jika Ada):** Ajukan maksimal 3 pertanyaan singkat jika ada hal yang belum tersedia di repositori (contoh: *apakah file `pekanbaru_kecamatan.geojson` sudah ada di folder `public/geojson/`?* atau *apakah frontend saat ini murni Blade atau menggunakan Inertia/React?*).
4. **Rencana Eksekusi Fase Pertama:** Rincikan langkah konkret yang akan dilakukan pada **Fase 1**.
5. **Permintaan Izin:** Akhiri respons Anda dengan kalimat:
   > *"Apakah rencana di atas sudah sesuai? Ketik **'Lanjut Fase 1'** untuk memulai eksekusi, atau beri tahu bagian mana yang ingin disesuaikan terlebih dahulu."*