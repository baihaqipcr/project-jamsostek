# Panduan Lengkap Menghapus Fitur Login Google OAuth (Gmail)

Dokumen ini berisi daftar langkah teknis untuk menghapus **seluruh** fitur login menggunakan Google OAuth (`laravel/socialite`) dari repositori `project-jamsostek`, tanpa mengganggu fitur autentikasi email/kata sandi (Laravel Breeze), CRUD Potensi, Web-GIS, Excel, maupun cetak SP1.

---

## 1. Hapus File Terkait Google OAuth

Hapus file controller dan file pengujian berikut:

1. `app/Http/Controllers/Auth/GoogleAuthController.php`
2. `tests/Feature/Auth/GoogleAuthTest.php`

*(Opsional melalui terminal)*:

```bash
rm app/Http/Controllers/Auth/GoogleAuthController.php
rm tests/Feature/Auth/GoogleAuthTest.php
```

---

## 2. Hapus Rute di `routes/auth.php`

Buka `routes/auth.php`, lalu hapus:

* Import controller di bagian atas (jika ada):

  ```php
  use App\Http\Controllers\Auth\GoogleAuthController;
  ```
* Dua rute Google OAuth di dalam grup middleware `guest`:

  ```php
  Route::get('auth/google', [GoogleAuthController::class, 'redirect'])
      ->name('auth.google');
  
  Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])
      ->name('auth.google.callback');
  ```

---

## 3. Bersihkan Tombol Login Google di `resources/js/Pages/Auth/Login.vue`

Buka `resources/js/Pages/Auth/Login.vue`, lalu hapus:

* Pembatas teks seperti `"atau"` / divider yang hanya memisahkan form login dengan tombol Google.
* Elemen tombol / tautan yang mengarah ke `route('auth.google')` (termasuk ikon SVG Google di dalamnya).
* Import/variabel yang hanya dipakai oleh tombol Google tersebut (jika ada).

---

## 4. Bersihkan Konfigurasi `config/services.php` dan `.env`

### A. `config/services.php`

Hapus blok konfigurasi `'google'`:

```php
'google' => [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect' => env('GOOGLE_REDIRECT_URI'),
],
```

### B. `.env` dan `.env.example`

Hapus variabel lingkungan berikut (jika tercantum):

```env
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=
```

---

## 5. Bersihkan Kolom `google_id` pada Model `User`

Buka `app/Models/User.php`, lalu hapus `'google_id'` dari array `$fillable`:

```php
// Sebelum:
protected $fillable = [
    'name',
    'email',
    'password',
    'nip',
    'cabang',
    'google_id',
    'role',
    'bidang',
];

// Sesudah:
protected $fillable = [
    'name',
    'email',
    'password',
    'nip',
    'cabang',
    'role',
    'bidang',
];
```

---

## 6. (Opsional) Hapus Kolom `google_id` dari Database

Karena kolom `google_id` bersifat `nullable` dan berada di migrasi `2026_12_04_000001_add_web_gis_foundation_fields.php` bersamaan dengan kolom Web-GIS penting lainnya (`role`, `bidang`, `kecamatan`, `deleted_at`), **jangan menghapus file migrasi tersebut**.

Jika kamu tetap ingin menghapus kolom `google_id` dari database secara aman, buat migrasi baru:

```bash
php artisan make:migration remove_google_id_from_users_table --table=users
```

Lalu isi method `up()` dan `down()` seperti berikut:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'google_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['google_id']);
                $table->dropColumn('google_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'google_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('google_id')->nullable()->unique()->after('email');
            });
        }
    }
};
```

Kemudian jalankan:

```bash
php artisan migrate
```

---

## 7. Hapus Paket `laravel/socialite` dari Composer

Setelah seluruh referensi ke Socialite dihapus, hapus paketnya agar dependensi proyek lebih ringan dan bersih saat di-deploy ke Rumahweb:

```bash
composer remove laravel/socialite
```

---

## 8. Bersihkan Cache, Rebuild Frontend, dan Uji Ulang

Jalankan perintah berikut secara berurutan di terminal:

```bash
php artisan optimize:clear
npm run build
php artisan test
```

### Checklist Verifikasi Akhir

* \[ \] Halaman `/login` hanya menampilkan form **Email**, **Password**, tautan lupa password / register, dan tombol **Masuk** (tanpa tombol Google).
* \[ \] Akses ke `/auth/google` menghasilkan **404 Not Found**.
* \[ \] Login dan Register menggunakan email & kata sandi tetap berjalan normal.
* \[ \] Seluruh pengujian di `php artisan test` lulus tanpa error.
* \[ \] Tidak ada sisa string `GoogleAuthController`, `auth.google`, atau `Socialite` saat dicari di seluruh proyek.