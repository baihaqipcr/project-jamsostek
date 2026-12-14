# Struktur Proyek — Aplikasi Pencatatan Potensi & Web-GIS Bidang KSI BPJS Ketenagakerjaan

Dokumen ini merangkum arsitektur, skema database, routing, logika backend, komponen frontend, serta catatan teknis aktual dari repositori `project-jamsostek` berdasarkan inspeksi langsung kode sumber.

---

## 1. Gambaran Umum Aplikasi

Aplikasi web untuk petugas **Bidang KSI (Kepesertaan, Korporasi, dan Institusi)** BPJS Ketenagakerjaan (cakupan spasial **15 Kecamatan Kota Pekanbaru**) guna mencatat, memantau, memetakan, mengimpor/mengekspor data potensi calon peserta, serta mencetak Surat Pemberitahuan 1 (SP1).

- **Segmen peserta:** `PU` (Penerima Upah), `BPU` (Bukan Penerima Upah), `Jakon` (Jasa Konstruksi).
- **Program potensi:** `JKK`, `JKM`, `JHT`, `JP`, `JKP`.
- **Status tindak lanjut:** `Belum dihubungi`, `Sudah dihubungi`, `Jadi peserta`, `Ditolak`.
- **Cakupan 15 Kecamatan Pekanbaru:** `Binawidya`, `Bukit Raya`, `Kulim`, `Lima Puluh`, `Marpoyan Damai`, `Payung Sekaki`, `Pekanbaru Kota`, `Rumbai`, `Rumbai Barat`, `Rumbai Timur`, `Sail`, `Senapelan`, `Sukajadi`, `Tenayan Raya`, `Tuah Madani`.

---

## 2. Tech Stack Aktual

### Backend (`composer.json`)
- **PHP:** `^8.3`
- **Framework:** `laravel/framework` `^13.0`
- **SPA Bridge:** `inertiajs/inertia-laravel` `^2.0` + `tightenco/ziggy` `^2.0`
- **Autentikasi:** `laravel/breeze` `^2.4` (dev), `laravel/sanctum` `^4.0`, `laravel/socialite` `^5.33` (Google OAuth)
- **PDF:** `barryvdh/laravel-dompdf`
- **Excel:** `maatwebsite/excel`
- **Testing & Tooling:** `phpunit/phpunit` `^12.5.12`, `laravel/pint`, `fakerphp/faker`

### Frontend (`package.json`)
- **Core:** `vue` `^3.4.0`, `@inertiajs/vue3` `^2.0.0`, `axios` `^1.11.0`
- **Bundler & Styling:** `vite` `^7.0.7`, `@vitejs/plugin-vue` `^6.0.0`, `laravel-vite-plugin` `^2.0.0`, `tailwindcss` `^3.2.1`, `@tailwindcss/forms` `^0.5.3`
- **Peta / Web-GIS:** `leaflet` `^1.9.4`, `leaflet.markercluster` `^1.5.3`, `leaflet.heat` `^1.0.1`
- **Excel Client-Side Parsing:** `xlsx` `^0.18.5` (SheetJS untuk baca `.xlsx/.xls` sebelum dikirim ke server)
- **Ikon:** `@lucide/vue` `^1.42.0`
- *(Catatan: `framer-motion`, `lucide-react`, dan `@tailwindcss/vite` juga tercantum di `package.json`, meskipun UI aktif dibangun dengan Vue 3 + Tailwind CSS v3 + CSS keyframes).*

### Database & Environment
- `.env.example` menggunakan default `sqlite`, sedangkan `phpunit.xml` mengonfigurasi `mysql` (`127.0.0.1:3306`, database `project-jamsostek`).

---

## 3. Peta Struktur Direktori

```text
project-jamsostek/
├── app/
│   ├── Exports/
│   │   ├── PotensiExport.php                 # Export Excel 14 kolom + styling
│   │   └── PotensiTemplateExport.php         # Template import Excel + validasi dropdown & komentar
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/
│   │   │   │   ├── AuthenticatedSessionController.php
│   │   │   │   ├── ConfirmablePasswordController.php
│   │   │   │   ├── EmailVerificationNotificationController.php
│   │   │   │   ├── EmailVerificationPromptController.php
│   │   │   │   ├── GoogleAuthController.php  # OAuth Google (Socialite)
│   │   │   │   ├── NewPasswordController.php
│   │   │   │   ├── PasswordController.php
│   │   │   │   ├── PasswordResetLinkController.php
│   │   │   │   ├── RegisteredUserController.php
│   │   │   │   └── VerifyEmailController.php
│   │   │   ├── Controller.php
│   │   │   ├── PotensiController.php         # Inti logika CRUD, spasial, SP1, import/export
│   │   │   └── ProfileController.php
│   │   ├── Middleware/
│   │   │   └── HandleInertiaRequests.php     # Share auth.user & flash (success, error)
│   │   └── Requests/
│   │       ├── Auth/LoginRequest.php
│   │       ├── ProfileUpdateRequest.php
│   │       └── StorePotensiRequest.php       # Validasi store & update potensi (Bahasa Indonesia)
│   ├── Models/
│   │   ├── Potensi.php
│   │   ├── ProgramPotensi.php
│   │   └── User.php
│   └── Providers/
│       └── AppServiceProvider.php            # Vite::prefetch(concurrency: 3)
├── bootstrap/
│   ├── app.php                               # Routing, middleware, Inertia Error page (403/404/500/503/419)
│   └── providers.php
├── config/                                   # Konfigurasi Laravel standar + services.google
├── database/
│   ├── factories/UserFactory.php
│   ├── migrations/                           # 7 file migrasi (users, cache, jobs, potensi, program_potensi, dll.)
│   └── seeders/DatabaseSeeder.php
├── public/
│   ├── build/                                # Output build Vite
│   ├── geojson/pekanbaru_kecamatan.geojson   # Batas poligon 15 kecamatan Kota Pekanbaru
│   └── img/
│       ├── BPJS Ketenagakerjaan.jpg
│       └── jamsostek.jpg                     # Logo utama di Sidebar & GuestLayout
├── resources/
│   ├── css/app.css                           # Tailwind + tema BPJS (glassmorphism, sidebar, auth, hero, form)
│   ├── js/
│   │   ├── app.js                            # Bootstrap Inertia + Vue 3 + Ziggy + auto MainLayout
│   │   ├── bootstrap.js                      # Axios setup
│   │   ├── Components/                       # Komponen UI & peta reusable
│   │   ├── Layouts/                          # MainLayout, GuestLayout, AuthenticatedLayout
│   │   └── Pages/                            # Halaman Inertia (Auth, Potensi, Profile, Dashboard, Error, Welcome)
│   └── views/
│       ├── app.blade.php                     # Root template Inertia (@routes, @vite, @inertia)
│       └── potensi/
│           ├── sp1.blade.php                 # Template PDF Surat Pemberitahuan 1 (DomPDF)
│           └── {index,create,edit,show}.blade.php  # View Blade lama (non-aktif setelah migrasi ke Inertia)
├── routes/
│   ├── auth.php                              # Rute autentikasi Breeze + Google OAuth
│   ├── console.php
│   └── web.php                               # Rute aplikasi (auth middleware)
└── tests/
    ├── Feature/
    │   ├── Auth/*                            # 6 file tes autentikasi Breeze
    │   ├── ExampleTest.php
    │   ├── PotensiCrudTest.php               # Tes CRUD, isolasi data, spasial, SP1, import/export
    │   └── ProfileTest.php
    └── Unit/ExampleTest.php
```

---

## 4. Skema Database & Model Eloquent

### Urutan Migrasi (`database/migrations/`)
1. `0001_01_01_000000_create_users_table.php` — Tabel `users`, `password_reset_tokens`, `sessions`.
2. `0001_01_01_000001_create_cache_table.php` — Tabel cache.
3. `0001_01_01_000002_create_jobs_table.php` — Tabel queue jobs.
4. `2026_08_31_000001_add_user_identity_fields.php` — Menambah `nip` dan `cabang` (nullable string) ke `users`.
5. `2026_08_31_000002_create_potensi_tables.php` — Membuat tabel `potensi` dan `program_potensi`.
6. `2026_09_09_000001_add_npwp_to_potensi_table.php` — Menambah `npwp` (`string(20)`, nullable, unique) ke `potensi`.
7. `2026_09_11_000001_add_user_code_to_users_table.php` — Menambah `user_code`.
8. `2026_09_11_000002_remove_user_code_from_users_table.php` — Menghapus kembali `user_code`.
9. `2026_12_04_000001_add_web_gis_foundation_fields.php` — Menambah `google_id`, `role`, `bidang` ke `users`; menambah `kecamatan` (indexed) & `deleted_at` (softDeletes) ke `potensi`; mengubah `potensi.user_id` menjadi `nullable` dengan FK `nullOnDelete()`.

### Struktur Tabel Aktual & Model

#### 1. `users` → `App\Models\User`
- Kolom: `id`, `name`, `email` (unique), `google_id` (nullable, unique), `nip` (nullable), `cabang` (nullable), `email_verified_at`, `password`, `role` (default `'Bidang KSI'`), `bidang` (default `'Bidang KSI'`), `remember_token`, `timestamps`.
- `$fillable`: `['name', 'email', 'password', 'nip', 'cabang', 'google_id', 'role', 'bidang']`.
- Relasi: `potensi(): HasMany` → `Potensi`.

#### 2. `potensi` → `App\Models\Potensi`
- Menggunakan trait `HasFactory, SoftDeletes`.
- Kolom:
  - `id`
  - `user_id` (FK nullable → `users.id`, `nullOnDelete`)
  - `tanggal_input` (`date`)
  - `nama_usaha` (`string`)
  - `npwp` (`string(20)`, nullable, unique)
  - `segmen` (`enum('PU', 'BPU', 'Jakon')`)
  - `uraian` (`text`)
  - `alamat` (`text`)
  - `kecamatan` (`string`, nullable, indexed)
  - `latitude` (`decimal(10, 7)`, nullable)
  - `longitude` (`decimal(10, 7)`, nullable)
  - `estimasi_tk` (`integer`)
  - `estimasi_upah` (`decimal(15, 2)`)
  - `estimasi_iuran` (`decimal(15, 2)`)
  - `status_sp1` (`boolean`, default `false`)
  - `tanggal_cetak_sp1` (`date`, nullable)
  - `status_tindak_lanjut` (`string`, default `'Belum dihubungi'`)
  - `catatan` (`text`, nullable)
  - `deleted_at`, `timestamps`
- Relasi:
  - `user(): BelongsTo` → `User`
  - `programPotensi(): HasMany` → `ProgramPotensi`

#### 3. `program_potensi` → `App\Models\ProgramPotensi`
- Kolom: `id`, `potensi_id` (FK → `potensi.id`, `cascadeOnDelete`), `jenis_program` (`string`), `timestamps`.
- Relasi: `potensi(): BelongsTo` → `Potensi`.

---

## 5. Routing & Penanganan Exception

### `routes/web.php` (semua di dalam middleware `auth`)
| Method | URI | Name | Controller / Aksi |
|---|---|---|---|
| `GET` | `/` | `home` | Redirect ke `potensi.index` |
| `GET` | `/dashboard` | `dashboard` | Redirect ke `potensi.index` |
| `GET` | `/peta` | `potensi.peta` | `PotensiController@peta` |
| `GET` | `/api/potensi/geojson` | `api.potensi.geojson` | `PotensiController@geojson` |
| `GET` | `/api/potensi/choropleth` | `api.potensi.choropleth` | `PotensiController@choropleth` |
| `GET` | `/potensi` | `potensi.index` | `PotensiController@index` |
| `GET` | `/potensi/create` | `potensi.create` | `PotensiController@create` |
| `POST` | `/potensi` | `potensi.store` | `PotensiController@store` |
| `GET` | `/potensi/export` | `potensi.export` | `PotensiController@export` |
| `GET` | `/potensi/template` | `potensi.template` | `PotensiController@downloadTemplate` |
| `GET` | `/potensi/import` | `potensi.import` | `PotensiController@importIndex` |
| `POST` | `/potensi/import` | `potensi.import.store` | `PotensiController@import` |
| `GET` | `/potensi/{potensi}/sp1` | `potensi.sp1` | `PotensiController@downloadSp1` |
| `GET` | `/potensi/{potensi}/edit` | `potensi.edit` | `PotensiController@edit` |
| `GET` | `/potensi/{potensi}` | `potensi.show` | `PotensiController@show` |
| `PUT/PATCH` | `/potensi/{potensi}` | `potensi.update` | `PotensiController@update` |
| `PATCH` | `/potensi/{potensi}/status` | `potensi.status.update` | `PotensiController@updateStatus` |
| `DELETE` | `/potensi/{potensi}` | `potensi.destroy` | `PotensiController@destroy` |
| `GET/PATCH/DELETE` | `/profile` | `profile.{edit,update,destroy}` | `ProfileController` |

*(Catatan: grup `/potensi` memakai constraint `->whereNumber('potensi')` agar segmen statis seperti `create`, `export`, `template`, `import` tidak bertabrakan dengan parameter `{potensi}`).*

### `routes/auth.php`
- **Guest:** `GET/POST login`, `GET/POST register`, `GET/POST forgot-password`, `GET reset-password/{token}`, `POST reset-password`, `GET auth/google` (`auth.google`), `GET auth/google/callback` (`auth.google.callback`).
- **Auth:** `verify-email`, `confirm-password`, `PUT password`, `POST logout`.

### `bootstrap/app.php` & Middleware
- Guest diarahkan ke `route('login')`; user terautentikasi dari rute guest diarahkan ke `route('dashboard')`.
- Middleware web menambahkan `HandleInertiaRequests` (membagikan `auth.user` dan `flash.success`/`flash.error`) serta `AddLinkHeadersForPreloadedAssets`.
- Exception handling: status `419` redirect back dengan flash error; status `403`, `404` (serta `500`, `503` di non-`local`/`testing`) merender komponen Inertia `Error.vue`.

---

## 6. Logika Inti Backend

### Kepemilikan Data (*Data Ownership*) & Soft Delete
- Hampir seluruh operasi pada `PotensiController` (`index`, `show`, `edit`, `update`, `destroy`, `updateStatus`, `downloadSp1`, `export`) membatasi data ke `user_id === Auth::id()` melalui helper `ownedPotensi(int $id)`.
- Saat `destroy()`, controller mengosongkan `user_id` menjadi `null` lalu memanggil `$potensi->delete()` (soft delete). Tujuannya agar data tersebut dilepas kepemilikannya dan dapat diklaim kembali oleh petugas lain saat impor.
- Khusus `spatialQuery()` (dipakai oleh `/api/potensi/geojson` dan `/api/potensi/choropleth`), parameter `?scope=all` diizinkan membuka data lintas petugas **hanya** jika `Auth::user()->role` adalah `'Admin'` atau `'Kepala Bidang'`.

### Validasi (`StorePotensiRequest`)
- Wajib: `tanggal_input` (date), `nama_usaha` (max 255), `segmen` (`PU,BPU,Jakon`), `uraian`, `alamat` (max 500), `estimasi_tk` (integer `min:1`), `estimasi_upah` (numeric `min:0`), `estimasi_iuran` (numeric `min:0`).
- Opsional: `npwp` (string max 20), `kecamatan` (salah satu dari 15 kecamatan Pekanbaru), `latitude` (`-90..90`), `longitude` (`-180..180`), `programs.*` (`JKK,JKM,JHT,JP,JKP`), `status_tindak_lanjut` (`Belum dihubungi,Sudah dihubungi,Jadi peserta,Ditolak`), `catatan`.
- Pesan dan nama atribut validasi sudah berbahasa Indonesia.

### Sinkronisasi Program (`syncProgramPotensi`)
- Menghapus seluruh baris `program_potensi` milik `Potensi` terkait lalu membuat ulang entri unik dari array `programs`.

### Cetak SP1 (`downloadSp1`)
- Mengubah `status_sp1 = true` dan `tanggal_cetak_sp1 = now()`.
- Merender view Blade `resources/views/potensi/sp1.blade.php` menggunakan `Barryvdh\DomPDF\Facade\Pdf` dan mengunduh file `SP1_{id}.pdf` (dengan fallback raw PDF stream minimal jika `Pdf` tidak tersedia).

### Export & Template Excel (`PotensiExport`, `PotensiTemplateExport`)
- Standar **14 kolom (A–N)**:
  1. `Tanggal Input`
  2. `Nama Usaha / Perusahaan`
  3. `NPWP`
  4. `Segmen`
  5. `Uraian / Bidang Usaha`
  6. `Alamat Lengkap`
  7. `Latitude`
  8. `Longitude`
  9. `Estimasi Tenaga Kerja`
  10. `Estimasi Upah`
  11. `Estimasi Iuran`
  12. `Program JKK, JKM, JHT, JP, JKP`
  13. `Status Tindak Lanjut`
  14. `Catatan`
- Header berwarna hijau `#0E7C66`, teks putih tebal, freeze pane `A2`.
- `PotensiTemplateExport` menambahkan validasi dropdown Excel untuk kolom `D` (Segmen) dan `M` (Status Tindak Lanjut) hingga baris 1000 serta cell comments instruksi pada `A1:N1`.
- `PotensiController@export` juga memiliki fallback CSV-formatted response jika `Maatwebsite\Excel\Facades\Excel` tidak tersedia.

### Import Massal (`PotensiController@import`)
- Menerima payload JSON `rows` (array) yang sudah diparsing di frontend (`Import.vue`).
- Memvalidasi tiap baris via `validateImportRow()` (termasuk normalisasi NPWP ke tepat 15 digit angka jika diisi).
- Pencocokan duplikat: menggunakan `npwp` jika ada, atau `nama_usaha` jika NPWP kosong.
  - Jika record aktif dimiliki petugas lain (`user_id !== Auth::id()`), baris dilewati dan dilaporkan pada array `skipped`.
  - Jika record milik petugas sendiri atau berstatus soft-deleted (`withTrashed()`), record di-`restore()`, diambil alih/diperbarui, dan program disinkronkan.
  - Jika belum ada, dibuat record baru.
- Dibungkus transaksi database (`DB::beginTransaction` / `commit` / `rollBack`) dan mengembalikan ringkasan JSON `{ created, updated, skipped, errors }`.

### Autentikasi & Google OAuth
- Login/registrasi memakai email & kata sandi dengan rate limiting di `LoginRequest` (maks 5 percobaan).
- `GoogleAuthController` mencocokkan `google_id` atau `email` pada tabel `users`. **Hanya akun yang sudah terdaftar sebagai petugas yang dapat login via Google**; jika email tidak ditemukan di `users`, pengguna diarahkan kembali ke halaman login dengan pesan error.

---

## 7. Arsitektur Frontend (Inertia + Vue 3)

### Entrypoint & Layout (`resources/js/app.js`)
- `MainLayout.vue` dipasang otomatis sebagai default layout untuk semua halaman kecuali `Auth/*`, `Welcome`, `Error`, dan `Potensi/Peta` (yang eksplisit `defineOptions({ layout: null })` agar tampil *full-viewport*).
- Dibungkus `ErrorBoundary.vue` untuk menangkap error render komponen Vue.

### Layout & Navigasi
- **`Layouts/MainLayout.vue`:** Menyusun `Sidebar`, `Topbar`, banner flash `success`/`error`, transisi halaman (`<Transition name="page">`), dan `SplashScreen.vue` (tampil sekali per sesi browser via `sessionStorage` key `ksi-splash-seen-reference-v2-{userId}`).
- **`Components/Sidebar.vue`:** Sidebar gradien hijau-cyan responsif (drawer di mobile, dapat di-collapse di desktop), memuat accordion **"Daftar Potensi"** dengan tautan ke `Peta Spasial`, `Tambah Potensi`, `Impor Potensi`, dan `Export Excel`, serta info user di footer.
- **`Components/Topbar.vue`:** Breadcrumb dinamis berbasis URL/route, info petugas, tautan `Profil`, dan tombol `Keluar` yang membersihkan `localStorage.clear()` dan `sessionStorage.clear()` sebelum `POST logout`.
- **`Layouts/GuestLayout.vue`:** Kartu *glassmorphism* dengan orb dekoratif dan `CursorGlow.vue` untuk halaman autentikasi.

### Halaman Utama
- **`Pages/Potensi/Index.vue`:**
  - Hero banner sambutan + mini stat (`Total potensi`, `Tenaga kerja` di halaman aktif).
  - 3 kartu ringkasan dengan pemilih mode kalkulasi (`Halaman Ini`, `Sesuai Filter`, `Keseluruhan`) menggunakan prop `aggregates` dari backend.
  - Bar filter (`kecamatan`, `segmen`, `status`).
  - Tabel data dengan dropdown ubah `status_tindak_lanjut` langsung (`PATCH potensi.status.update`), aksi `Detail`, `Cetak SP1`, `Ubah`, `Hapus`, pagination (`Pagination.vue`), dan `EmptyPotensiState.vue`.
- **`Pages/Potensi/Create.vue` & `Edit.vue` + `FormFields.vue`:**
  - Form 3 kolom (`01 Identitas`, `02 Proyeksi`, `03 Survei lapangan`).
  - Format input Rupiah otomatis pada `estimasi_upah` dan `estimasi_iuran`.
  - Multi-checkbox program (`JKK`, `JKM`, `JHT`, `JP`, `JKP`).
  - Modal pemilih peta (`<Teleport to="body">`) berisi `LocationMap.vue` untuk mengisi `latitude` dan `longitude` secara interaktif (klik/geser marker).
- **`Pages/Potensi/Show.vue`:** Menampilkan detail lengkap usaha, badge program, dropdown update status langsung, tombol `Ubah` & `Cetak SP1`, serta peta read-only `LocationMap.vue` (`:interactive="false"`).
- **`Pages/Potensi/Import.vue`:** Unduh template (`DownloadTemplateButton.vue`), baca file `.xlsx/.xls` di browser via SheetJS (`xlsx`), kirim array `rows` ke `POST /potensi/import`, tampilkan hasil `created`/`updated` serta daftar `errors`.
- **`Pages/Potensi/Peta.vue`:** Web-GIS *full-screen* berpusat di Pekanbaru (`[-0.5100, 101.4478]`, zoom 12):
  - Layer *choropleth* 15 kecamatan dari `/api/potensi/choropleth`.
  - *Marker cluster* (`leaflet.markercluster`) dari `/api/potensi/geojson` lengkap dengan popup dan tautan rute Google Maps.
  - *Heatmap* (`leaflet.heat`) berbobot `estimasi_iuran`.
  - Filter floating (`kecamatan`, `segmen`, `status`) dan tombol geolokasi `Lokasi Saya`.
- **`Pages/Profile/Edit.vue`:** Manajemen profil (`name`, `email`), ubah kata sandi, dan hapus akun melalui partials Breeze.

### Styling (`resources/css/app.css` & `tailwind.config.js`)
- Font: `Plus Jakarta Sans` & `Figtree` (via Bunny Fonts di `app.blade.php`).
- Palet warna utama: Hijau BPJS (`#3AB44A`, `#087A43`), Biru Cyan (`#05ADDC`), Hijau Lime (`#D6E65D`), Navy (`#12342A`, `#07192E`).

---

## 8. Pengujian & Catatan Penting untuk Pengembangan Selanjutnya

### Test Suite (`tests/Feature/PotensiCrudTest.php`)
Mencakup skenario:
- Redirect guest ke `/login` dan user login ke `/potensi`.
- Agregasi `index` (`all` vs `filtered`) yang terisolasi per user.
- Update status langsung, validasi nilai status, serta penolakan akses milik user lain (404).
- CRUD lengkap (`store`, `show`, `edit`, `update`, soft `destroy`), validasi angka/koordinat/field wajib, penyimpanan koordinat.
- API spasial `/api/potensi/geojson` & `/api/potensi/choropleth` (15 fitur kecamatan).
- Import Excel: skip data aktif milik user lain, klaim ulang data soft-deleted, import baris tanpa NPWP.
- Sinkronisasi `program_potensi` (replace & clear).
- Cetak SP1 PDF (`status_sp1 = true`, `tanggal_cetak_sp1` terisi, header `application/pdf`).
- Export Excel (terstandar 14 kolom cocok dengan template, isolasi per user, header tetap valid saat data kosong) & download template.

### Hal yang Perlu Diingat (Kondisi & Artefak Transisi)
1. **Blade vs Inertia:** View `resources/views/potensi/{index,create,edit,show}.blade.php` adalah sisa tahap awal dan tidak lagi dipanggil oleh `PotensiController`. Hanya `resources/views/app.blade.php` dan `resources/views/potensi/sp1.blade.php` yang aktif dipakai.
2. **Dokumen Panduan Sebelumnya:** `AGENTS.md` masih menulis panduan awal (Blade + warna biru `#185FA5`), sedangkan aplikasi telah berevolusi mengikuti arsitektur Inertia + Vue 3 + Web-GIS Pekanbaru (`sdd_web_gis_ksi_pekanbaru.md`).
3. **Skrip Debug Lama:** `debug_login_probe.php` di root proyek adalah skrip probing lama yang masih merujuk ke kolom `user_code` (kolom tersebut sudah dihapus pada migrasi `2026_09_11_000002_remove_user_code_from_users_table.php`).
4. **Titik Tengah Default Peta:** `LocationMap.vue` memakai default koordinat `[-6.2088, 106.8456]` (Jakarta) apabila `latitude`/`longitude` kosong, sedangkan `Peta.vue` berpusat di `[-0.5100, 101.4478]` (Pekanbaru).
5. **Sinkronisasi Kolom `kecamatan` pada Import/Export:** `PotensiExport` dan `PotensiTemplateExport` menggunakan 14 kolom (`A–N`) yang belum menyertakan kolom `kecamatan`, meskipun `PotensiController::validateImportRow()` mendukung field `kecamatan` jika dikirim dalam payload JSON.
