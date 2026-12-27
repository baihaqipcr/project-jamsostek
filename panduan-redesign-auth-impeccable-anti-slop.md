# Panduan Redesign Halaman Auth (Impeccable & Anti-Slop)

Dokumen ini berisi panduan dan kode lengkap untuk merombak **`GuestLayout.vue`**, **`Login.vue`**, dan **`Register.vue`** pada repositori `project-jamsostek` agar keluar dari kesan *template* generik / *AI slop* dan tampil layak sebagai sistem Web-GIS internal BPJS Ketenagakerjaan Bidang KSI Kota Pekanbaru.

---

## 1. Prinsip Desain yang Diterapkan

* **Arsitektur *split-screen* 2 kolom:** Panel kiri hijau institusional pekat (`#0B3D26`) dengan *wireframe* SVG asli dari `/geojson/pekanbaru_kecamatan.geojson` dan grid koordinat tipis; panel kanan putih bersih (`#FFFFFF`) rata kiri.
* **Tanpa elemen *slop*:** Tidak ada *blob* blur, lingkaran pastel dekoratif, efek *glassmorphism*, *shadow* tebal, gradien pelangi, metrik/statistik palsu, maupun ikon hiasan tanpa fungsi.
* **Konsistensi tunggal:** Satu warna aksen fokus dan tombol utama (`#087A43` / hover `#066235`), tinggi input dan tombol seragam (`h-11`), *border* input tegas (`border-slate-300`), serta tombol *show/hide password* yang aksesibel (`aria-label`, `aria-pressed`).
* **Identitas & kapitalisasi rapi:** `ApplicationLogo` merentang proporsional secara horizontal (tidak terjepit dalam kotak persegi), tanpa duplikasi teks nama instansi di sebelahnya, serta penulisan seragam (`Bidang KSI`, `Masuk Petugas`, `Daftar Akun Petugas`).
* **Tanpa login Google:** Tidak ada tombol/tautan `auth.google` di kedua halaman.

---

## 2. Prompt Siap Pakai (Agen dengan Skill `impeccable` & `anti-slop`)

Jika ingin mengeksekusinya langsung lewat agen kode yang mengaktifkan skill **`impeccable`** dan **`anti-slop`**, tempelkan prompt berikut:

```text
Gunakan skill impeccable dan anti-slop untuk merombak resources/js/Layouts/GuestLayout.vue, resources/js/Pages/Auth/Login.vue, dan resources/js/Pages/Auth/Register.vue (serta samakan styling ForgotPassword.vue & ResetPassword.vue).

Aturan ketat:
- Pertahankan arsitektur split-screen 2 kolom (panel kiri hijau institusional #0B3D26 dengan wireframe SVG asli dari /geojson/pekanbaru_kecamatan.geojson dan grid koordinat tipis; panel kanan putih bersih #FFFFFF).
- Dilarang memakai blob blur, lingkaran dekoratif pastel, efek glassmorphism, shadow tebal, gradien pelangi, metrik/statistik palsu, atau ikon hiasan yang tidak fungsional.
- Pastikan ApplicationLogo tampil proporsional horizontal (tidak terjepit dalam kotak persegi) dan tidak ada teks nama instansi yang terduplikasi di sebelahnya.
- Gunakan satu aksen fokus & tombol utama (#087A43 / hover #066235), tinggi input dan tombol konsisten (h-11), border tegas (border-slate-300), ikon show/hide password yang aksesibel, serta pastikan fitur login Google tetap tidak ada.
- Periksa RegisteredUserController.php terlebih dahulu agar seluruh field wajib di Register.vue (mis. nip/cabang/bidang jika divalidasi) sesuai backend, lalu rapikan kapitalisasi Bahasa Indonesia ("Bidang KSI", "Masuk Petugas", "Daftar Akun Petugas").
```

---

## 3. Kode `resources/js/Layouts/GuestLayout.vue`

```vue
<script setup>
import { onMounted, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import ApplicationLogo from '@/Components/ApplicationLogo.vue'

const districtPaths = ref([])

function collectRings(geometry, rings) {
    if (!geometry || !geometry.coordinates) return
    if (geometry.type === 'Polygon') {
        for (const ring of geometry.coordinates) {
            if (Array.isArray(ring) && ring.length > 2) rings.push(ring)
        }
    } else if (geometry.type === 'MultiPolygon') {
        for (const polygon of geometry.coordinates) {
            for (const ring of polygon) {
                if (Array.isArray(ring) && ring.length > 2) rings.push(ring)
            }
        }
    }
}

function buildProjectedPaths(geojson, width = 600, height = 600, padding = 36) {
    const features = Array.isArray(geojson?.features) ? geojson.features : []
    const allRings = []
    let minLon = Infinity
    let maxLon = -Infinity
    let minLat = Infinity
    let maxLat = -Infinity

    for (const feature of features) {
        const rings = []
        collectRings(feature.geometry, rings)
        for (const ring of rings) {
            for (const point of ring) {
                const lon = Number(point[0])
                const lat = Number(point[1])
                if (!Number.isFinite(lon) || !Number.isFinite(lat)) continue
                if (lon < minLon) minLon = lon
                if (lon > maxLon) maxLon = lon
                if (lat < minLat) minLat = lat
                if (lat > maxLat) maxLat = lat
            }
        }
        if (rings.length) allRings.push(rings)
    }

    if (!allRings.length || maxLon <= minLon || maxLat <= minLat) return []

    const meanLatRad = (((minLat + maxLat) / 2) * Math.PI) / 180
    const cosLat = Math.cos(meanLatRad) || 1
    const spanX = (maxLon - minLon) * cosLat
    const spanY = maxLat - minLat
    const scale = Math.min((width - padding * 2) / spanX, (height - padding * 2) / spanY)
    const offsetX = (width - spanX * scale) / 2
    const offsetY = (height - spanY * scale) / 2

    return allRings.map((rings) =>
        rings
            .map((ring) =>
                ring
                    .map(([lon, lat], idx) => {
                        const x = offsetX + (lon - minLon) * cosLat * scale
                        const y = offsetY + (maxLat - lat) * scale
                        return `${idx === 0 ? 'M' : 'L'}${x.toFixed(1)},${y.toFixed(1)}`
                    })
                    .join(' ') + ' Z',
            )
            .join(' '),
    )
}

onMounted(async () => {
    try {
        const res = await fetch('/geojson/pekanbaru_kecamatan.geojson')
        if (!res.ok) return
        const geojson = await res.json()
        districtPaths.value = buildProjectedPaths(geojson)
    } catch {
        // Panel tetap bersih dengan grid koordinat tipis jika GeoJSON gagal dimuat
    }
})
</script>

<template>
    <div class="min-h-screen bg-white text-slate-900 lg:grid lg:grid-cols-[1.08fr_1fr]">
        <!-- Panel Konteks Institusional & Wireframe Peta (Desktop) -->
        <aside class="relative hidden overflow-hidden bg-[#0B3D26] text-white lg:flex lg:flex-col lg:justify-between lg:p-12 xl:p-16">
            <!-- Grid Koordinat Tipis (Fallback + Lapisan Dasar) -->
            <svg
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 h-full w-full opacity-[0.06]"
                xmlns="http://www.w3.org/2000/svg"
            >
                <defs>
                    <pattern id="ksi-grid" width="48" height="48" patternUnits="userSpaceOnUse">
                        <path d="M 48 0 L 0 0 0 48" fill="none" stroke="#FFFFFF" stroke-width="1" />
                    </pattern>
                </defs>
                <rect width="100%" height="100%" fill="url(#ksi-grid)" />
            </svg>

            <!-- Wireframe Asli 15 Kecamatan Kota Pekanbaru -->
            <svg
                v-if="districtPaths.length"
                aria-hidden="true"
                viewBox="0 0 600 600"
                class="pointer-events-none absolute -right-12 top-1/2 h-[540px] w-[540px] -translate-y-1/2 xl:right-2 xl:h-[600px] xl:w-[600px]"
            >
                <path
                    v-for="(d, idx) in districtPaths"
                    :key="idx"
                    :d="d"
                    fill="rgba(255, 255, 255, 0.035)"
                    stroke="rgba(255, 255, 255, 0.16)"
                    stroke-width="1"
                    vector-effect="non-scaling-stroke"
                />
            </svg>

            <!-- Identitas Instansi -->
            <div class="relative z-10">
                <Link href="/" class="inline-flex items-center rounded-md bg-white px-3.5 py-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-white/80">
                    <ApplicationLogo class="h-7 w-auto object-contain" />
                </Link>
            </div>

            <!-- Tajuk Utama Sistem -->
            <div class="relative z-10 max-w-md">
                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-emerald-200/90">
                    Bidang KSI &middot; Kota Pekanbaru
                </p>
                <h2 class="mt-4 text-3xl font-semibold leading-[1.15] tracking-[-0.025em] text-white xl:text-[34px]">
                    Pencatatan dan pemetaan spasial potensi kepesertaan.
                </h2>
                <p class="mt-4 text-sm leading-relaxed text-emerald-50/75">
                    Ruang kerja internal untuk mengelola data calon peserta, tindak lanjut SP1, serta sebaran wilayah 15 kecamatan Kota Pekanbaru.
                </p>
            </div>

            <!-- Footer Teknis Minimal -->
            <div class="relative z-10 flex items-center justify-between border-t border-white/15 pt-5 text-xs text-emerald-100/70">
                <span>Web-GIS Potensi Tenaga Kerja</span>
                <span>15 Kecamatan &middot; Pekanbaru</span>
            </div>
        </aside>

        <!-- Area Form -->
        <div class="flex min-h-screen flex-col bg-white">
            <!-- Header Ringkas Mobile -->
            <header class="flex items-center justify-between border-b border-slate-200 px-6 py-4 lg:hidden">
                <Link href="/" class="inline-flex items-center gap-3 focus:outline-none">
                    <ApplicationLogo class="h-7 w-auto object-contain" />
                </Link>
                <span class="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#087A43]">
                    Bidang KSI
                </span>
            </header>

            <main class="flex flex-1 items-center justify-center px-6 py-10 sm:px-10 lg:px-16">
                <div class="w-full max-w-[400px]">
                    <slot />
                </div>
            </main>

            <footer class="border-t border-slate-100 px-6 py-4 text-center text-xs text-slate-400 lg:border-t-0 lg:px-16 lg:py-6 lg:text-left">
                BPJS Ketenagakerjaan &middot; Sistem Internal Bidang KSI
            </footer>
        </div>
    </div>
</template>
```

---

## 4. Kode `resources/js/Pages/Auth/Login.vue`

```vue
<script setup>
import { ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import GuestLayout from '@/Layouts/GuestLayout.vue'

defineProps({
    canResetPassword: { type: Boolean, default: false },
    status: { type: String, default: '' },
})

const showPassword = ref(false)

const form = useForm({
    email: '',
    password: '',
    remember: false,
})

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    })
}
</script>

<template>
    <GuestLayout>
        <Head title="Masuk Petugas" />

        <div class="mb-8">
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-[#087A43]">
                Ruang Kerja KSI
            </p>
            <h1 class="mt-2 text-[28px] font-semibold leading-tight tracking-[-0.025em] text-slate-900">
                Masuk Petugas
            </h1>
            <p class="mt-2 text-sm text-slate-600">
                Gunakan akun Bidang KSI yang terdaftar untuk mengelola data potensi dan peta spasial.
            </p>
        </div>

        <div
            v-if="status"
            role="status"
            class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm text-emerald-800"
        >
            {{ status }}
        </div>

        <form @submit.prevent="submit" class="space-y-5" novalidate>
            <!-- Email -->
            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-slate-800">
                    Email
                </label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    name="email"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="nama@instansi.go.id"
                    :aria-invalid="Boolean(form.errors.email)"
                    :aria-describedby="form.errors.email ? 'email-error' : undefined"
                    class="block h-11 w-full rounded-lg border bg-white px-3.5 text-sm text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2"
                    :class="
                        form.errors.email
                            ? 'border-red-500 focus:border-red-500 focus:ring-red-500/15'
                            : 'border-slate-300 focus:border-[#087A43] focus:ring-[#087A43]/15'
                    "
                />
                <p v-if="form.errors.email" id="email-error" role="alert" class="mt-1.5 text-xs font-medium text-red-600">
                    {{ form.errors.email }}
                </p>
            </div>

            <!-- Kata Sandi -->
            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-800">
                    Kata Sandi
                </label>
                <div class="relative">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Masukkan kata sandi"
                        :aria-invalid="Boolean(form.errors.password)"
                        :aria-describedby="form.errors.password ? 'password-error' : undefined"
                        class="block h-11 w-full rounded-lg border bg-white pl-3.5 pr-11 text-sm text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2"
                        :class="
                            form.errors.password
                                ? 'border-red-500 focus:border-red-500 focus:ring-red-500/15'
                                : 'border-slate-300 focus:border-[#087A43] focus:ring-[#087A43]/15'
                        "
                    />
                    <button
                        type="button"
                        @click="showPassword = !showPassword"
                        :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                        :aria-pressed="showPassword"
                        class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-500 transition-colors hover:text-slate-800 focus:outline-none focus-visible:text-[#087A43]"
                    >
                        <svg v-if="!showPassword" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg v-else class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9.88 9.88A3 3 0 0 0 14.12 14.12" />
                            <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                            <path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                            <line x1="2" x2="22" y1="2" y2="22" />
                        </svg>
                    </button>
                </div>
                <p v-if="form.errors.password" id="password-error" role="alert" class="mt-1.5 text-xs font-medium text-red-600">
                    {{ form.errors.password }}
                </p>
            </div>

            <!-- Baris Ingat Saya & Lupa Kata Sandi -->
            <div class="flex items-center justify-between gap-3">
                <label for="remember" class="inline-flex cursor-pointer items-center gap-2 text-sm text-slate-600 select-none">
                    <input
                        id="remember"
                        v-model="form.remember"
                        type="checkbox"
                        name="remember"
                        class="h-4 w-4 rounded border-slate-300 text-[#087A43] focus:ring-[#087A43]/30"
                    />
                    <span>Ingat saya</span>
                </label>

                <Link
                    v-if="canResetPassword"
                    :href="route('password.request')"
                    class="text-sm font-medium text-[#087A43] transition-colors hover:text-[#066235] hover:underline focus:outline-none focus-visible:underline"
                >
                    Lupa kata sandi?
                </Link>
            </div>

            <!-- Submit -->
            <button
                type="submit"
                :disabled="form.processing"
                class="flex h-11 w-full items-center justify-center rounded-lg bg-[#087A43] px-4 text-sm font-semibold text-white transition-colors hover:bg-[#066235] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
            >
                {{ form.processing ? 'Memproses...' : 'Masuk' }}
            </button>
        </form>

        <div class="mt-8 border-t border-slate-200 pt-5 text-center text-sm text-slate-600">
            Belum punya akun?
            <Link
                :href="route('register')"
                class="ml-1 font-semibold text-[#087A43] transition-colors hover:text-[#066235] hover:underline"
            >
                Daftar akun
            </Link>
        </div>
    </GuestLayout>
</template>
```

---

## 5. Kode `resources/js/Pages/Auth/Register.vue`

```vue
<script setup>
import { ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import GuestLayout from '@/Layouts/GuestLayout.vue'

const showPassword = ref(false)
const showPasswordConfirmation = ref(false)

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
})

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    })
}
</script>

<template>
    <GuestLayout>
        <Head title="Daftar Akun Petugas" />

        <div class="mb-7">
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-[#087A43]">
                Ruang Kerja KSI
            </p>
            <h1 class="mt-2 text-[28px] font-semibold leading-tight tracking-[-0.025em] text-slate-900">
                Daftar Akun Petugas
            </h1>
            <p class="mt-2 text-sm text-slate-600">
                Buat akun untuk mencatat potensi kepesertaan dan memantau peta wilayah Kota Pekanbaru.
            </p>
        </div>

        <form @submit.prevent="submit" class="space-y-4" novalidate>
            <!-- Nama Lengkap -->
            <div>
                <label for="name" class="mb-1.5 block text-sm font-medium text-slate-800">
                    Nama Lengkap
                </label>
                <input
                    id="name"
                    v-model="form.name"
                    type="text"
                    name="name"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="Nama sesuai identitas"
                    :aria-invalid="Boolean(form.errors.name)"
                    :aria-describedby="form.errors.name ? 'name-error' : undefined"
                    class="block h-11 w-full rounded-lg border bg-white px-3.5 text-sm text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2"
                    :class="
                        form.errors.name
                            ? 'border-red-500 focus:border-red-500 focus:ring-red-500/15'
                            : 'border-slate-300 focus:border-[#087A43] focus:ring-[#087A43]/15'
                    "
                />
                <p v-if="form.errors.name" id="name-error" role="alert" class="mt-1.5 text-xs font-medium text-red-600">
                    {{ form.errors.name }}
                </p>
            </div>

            <!-- Email -->
            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-slate-800">
                    Email
                </label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    name="email"
                    required
                    autocomplete="username"
                    placeholder="nama@instansi.go.id"
                    :aria-invalid="Boolean(form.errors.email)"
                    :aria-describedby="form.errors.email ? 'email-error' : undefined"
                    class="block h-11 w-full rounded-lg border bg-white px-3.5 text-sm text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2"
                    :class="
                        form.errors.email
                            ? 'border-red-500 focus:border-red-500 focus:ring-red-500/15'
                            : 'border-slate-300 focus:border-[#087A43] focus:ring-[#087A43]/15'
                    "
                />
                <p v-if="form.errors.email" id="email-error" role="alert" class="mt-1.5 text-xs font-medium text-red-600">
                    {{ form.errors.email }}
                </p>
            </div>

            <!-- Kata Sandi -->
            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-800">
                    Kata Sandi
                </label>
                <div class="relative">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        required
                        autocomplete="new-password"
                        placeholder="Buat kata sandi"
                        :aria-invalid="Boolean(form.errors.password)"
                        :aria-describedby="form.errors.password ? 'password-error' : 'password-hint'"
                        class="block h-11 w-full rounded-lg border bg-white pl-3.5 pr-11 text-sm text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2"
                        :class="
                            form.errors.password
                                ? 'border-red-500 focus:border-red-500 focus:ring-red-500/15'
                                : 'border-slate-300 focus:border-[#087A43] focus:ring-[#087A43]/15'
                        "
                    />
                    <button
                        type="button"
                        @click="showPassword = !showPassword"
                        :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                        :aria-pressed="showPassword"
                        class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-500 transition-colors hover:text-slate-800 focus:outline-none focus-visible:text-[#087A43]"
                    >
                        <svg v-if="!showPassword" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg v-else class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9.88 9.88A3 3 0 0 0 14.12 14.12" />
                            <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                            <path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                            <line x1="2" x2="22" y1="2" y2="22" />
                        </svg>
                    </button>
                </div>
                <p v-if="form.errors.password" id="password-error" role="alert" class="mt-1.5 text-xs font-medium text-red-600">
                    {{ form.errors.password }}
                </p>
                <p v-else id="password-hint" class="mt-1.5 text-xs text-slate-500">
                    Minimal 8 karakter.
                </p>
            </div>

            <!-- Konfirmasi Kata Sandi -->
            <div>
                <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-800">
                    Konfirmasi Kata Sandi
                </label>
                <div class="relative">
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        :type="showPasswordConfirmation ? 'text' : 'password'"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        placeholder="Ulangi kata sandi"
                        :aria-invalid="Boolean(form.errors.password_confirmation)"
                        :aria-describedby="form.errors.password_confirmation ? 'password-confirm-error' : undefined"
                        class="block h-11 w-full rounded-lg border bg-white pl-3.5 pr-11 text-sm text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2"
                        :class="
                            form.errors.password_confirmation
                                ? 'border-red-500 focus:border-red-500 focus:ring-red-500/15'
                                : 'border-slate-300 focus:border-[#087A43] focus:ring-[#087A43]/15'
                        "
                    />
                    <button
                        type="button"
                        @click="showPasswordConfirmation = !showPasswordConfirmation"
                        :aria-label="showPasswordConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'"
                        :aria-pressed="showPasswordConfirmation"
                        class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-500 transition-colors hover:text-slate-800 focus:outline-none focus-visible:text-[#087A43]"
                    >
                        <svg v-if="!showPasswordConfirmation" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg v-else class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9.88 9.88A3 3 0 0 0 14.12 14.12" />
                            <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                            <path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                            <line x1="2" x2="22" y1="2" y2="22" />
                        </svg>
                    </button>
                </div>
                <p v-if="form.errors.password_confirmation" id="password-confirm-error" role="alert" class="mt-1.5 text-xs font-medium text-red-600">
                    {{ form.errors.password_confirmation }}
                </p>
            </div>

            <!-- Submit -->
            <button
                type="submit"
                :disabled="form.processing"
                class="mt-2 flex h-11 w-full items-center justify-center rounded-lg bg-[#087A43] px-4 text-sm font-semibold text-white transition-colors hover:bg-[#066235] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
            >
                {{ form.processing ? 'Mendaftarkan...' : 'Daftar Akun' }}
            </button>
        </form>

        <div class="mt-7 border-t border-slate-200 pt-5 text-center text-sm text-slate-600">
            Sudah punya akun?
            <Link
                :href="route('login')"
                class="ml-1 font-semibold text-[#087A43] transition-colors hover:text-[#066235] hover:underline"
            >
                Masuk
            </Link>
        </div>
    </GuestLayout>
</template>
```

---

## 6. Checklist Verifikasi Sebelum Build

* \[ \] **`ApplicationLogo.vue`:** Pastikan komponen tidak mengunci ukuran ke kotak persegi (`w-10 h-10`) atau menambahkan teks duplikat di sebelah gambar logo.
* \[ \] **`RegisteredUserController.php`:** Periksa apakah kolom `nip`, `cabang`, atau `bidang` ikut divalidasi saat registrasi; jika ya, tambahkan *field* tersebut di `Register.vue` dengan kelas `h-11` dan `border-slate-300`.
* \[ \] **`ForgotPassword.vue` & `ResetPassword.vue`:** Samakan gaya `h1`, input, dan tombol `h-11 bg-[#087A43]` agar konsisten dengan `GuestLayout.vue` baru.
* \[ \] **Build & cek responsif:** Jalankan `npm run build` lalu periksa tampilan di layar desktop (`1440px`) dan mobile (`390px`) untuk memastikan garis *wireframe* Pekanbaru tidak menabrak teks utama.