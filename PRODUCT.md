# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Petugas Bidang KSI (Kepesertaan, Korporasi, dan Institusi) sebagai pengguna utama. Mereka mencatat potensi usaha dan memantau perkembangan kepesertaan saat bekerja di lapangan maupun kantor.

Admin dan Kepala Bidang dapat membutuhkan cakupan data lintas petugas.

## Product Purpose

Aplikasi mencatat potensi toko atau perusahaan yang berpeluang menjadi peserta BPJS Ketenagakerjaan. Dashboard membantu petugas memahami jumlah potensi, estimasi tenaga kerja dan iuran, status tindak lanjut, progres SP1, sebaran kecamatan, serta pekerjaan yang perlu segera ditindaklanjuti.

## Operating Context

Pengguna mengakses aplikasi dari desktop atau perangkat HP saat survei lapangan. Alur penting mencakup login, pencatatan dan pemetaan lokasi, impor atau ekspor data, cetak SP1, serta pemantauan status tindak lanjut.

## Capabilities and Constraints

- Segmen peserta: PU, BPU, dan Jakon.
- Status tindak lanjut: Belum dihubungi, Sudah dihubungi, Jadi peserta, dan Ditolak.
- Tersedia Peta Spasial, data potensi, impor Excel, ekspor Excel, dan cetak SP1.
- Tidak menambah dependensi frontend baru untuk grafik.
- Peta mini memanfaatkan Leaflet dan GeoJSON yang sudah tersedia.

## Brand Commitments

- Bahasa antarmuka adalah Bahasa Indonesia.
- Palet proyek menggunakan hijau, cyan, dan warna pendukung abu-abu.
- Tema visual harus mendukung penggunaan mobile dan lingkungan lapangan.

## Evidence on Hand

- Data potensi, program potensi, status SP1, status tindak lanjut, dan koordinat berasal dari aplikasi.
- GeoJSON Kecamatan Kota Pekanbaru tersedia di `public/geojson/pekanbaru_kecamatan.geojson`.
- Batas visual sementara menggunakan warna dan komponen yang sudah diterapkan pada layout aplikasi.
