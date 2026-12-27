# Panduan Implementasi Halaman Dashboard Lengkap

Dokumen ini berisi panduan langkah demi langkah untuk menambahkan halaman **Dashboard** (`/dashboard`) yang lengkap pada repositori `project-jamsostek` sekaligus merampingkan halaman **Daftar Potensi** (`/potensi`) agar peran keduanya terpisah secara tegas.

Seluruh kode dibuat **tanpa menambah *package* npm baru**:

* Grafik dibuat dengan **SVG + Tailwind CSS murni** agar hasil *build* Vite tetap ringan di hosting Rumahweb.
* Mini-map choropleth memanfaatkan **Leaflet** dan file GeoJSON `public/geojson/pekanbaru_kecamatan.geojson` yang sudah tersedia.

---

## 1. Rancangan Tata Letak `Dashboard`

Susunan halaman `/dashboard` dari atas ke bawah mengikuti palet BPJS Ketenagakerjaan (`#087A43`, `#3AB44A`, `#05ADDC`):

1. **Hero Banner Ringkas:** Badge peran & cabang, sapaan `"Selamat datang, <Nama Depan>."`, serta 2 pil ringkas (`Total Potensi` dan `Estimasi TK`).
2. **Bar Filter & Aksi Cepat:** Filter `Periode`, `Kecamatan`, `Segmen`, *toggle* `Semua Petugas / Data Saya` (khusus `Admin` / `Kepala Bidang`), dan pintasan ke `Impor Excel`, `Peta Spasial`, serta `Tambah Potensi`.
3. **Grid 6 Kartu KPI Global:** Total Potensi Usaha, Estimasi Tenaga Kerja, Estimasi Iuran Bulanan, Rasio Konversi (`Jadi peserta`), Progres Cetak SP1, dan Data Perlu Koordinat/Kecamatan.
4. **Baris Analitik Utama (2 kolom):** *Donut Chart* Status Tindak Lanjut & bar Segmen (`PU`/`BPU`/`Jakon`) di kiri; **Mini-Map Choropleth 15 Kecamatan Kota Pekanbaru** di kanan.
5. **Baris Analitik Sekunder (3 kolom):** Tren 6 Bulan Terakhir (Input vs SP1), Peringkat Kecamatan, dan Sebaran Program (`JKK`, `JKM`, `JHT`, `JP`, `JKP`).
6. **Panel Operasional:** Top 5 Potensi Prioritas, Antrean Cetak SP1, Data Perlu Dilengkapi, Aktivitas Terbaru, serta *(khusus Admin / Kepala Bidang)* tabel Ringkasan Kinerja per Petugas.

---

## 2. Pembaruan Rute (`routes/web.php`)

Arahkan `/dashboard` ke `DashboardController` (sesuaikan grup *middleware* yang sudah digunakan di proyek):

```php
use App\Http\Controllers\DashboardController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});
```

> **Catatan:** Jika `GET /` nanti digunakan untuk halaman *landing* publik, biarkan rute `/` seperti semula dan hanya perbarui rute `/dashboard`.

---

## 3. Buat Controller (`app/Http/Controllers/DashboardController.php`)

Buat file baru dengan perintah:

```bash
php artisan make:controller DashboardController
```

Lalu isi dengan kode berikut (kompatibel untuk MySQL lokal/Rumahweb maupun SQLite pada pengujian PHPUnit):

```php
<?php

namespace App\Http\Controllers;

use App\Models\Potensi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canViewAll = $this->canViewAllData($user);

        // Normalisasi filter dari query string
        $periode = $request->string('periode', 'semua')->toString();
        $kecamatan = $request->string('kecamatan', '')->trim()->toString();
        $segmen = $request->string('segmen', '')->trim()->toString();
        $scope = $canViewAll && $request->string('scope', 'all')->toString() === 'all'
            ? 'all'
            : ($canViewAll && $request->string('scope')->toString() === 'mine' ? 'mine' : ($canViewAll ? 'all' : 'mine'));

        // Base query potensi sesuai hak akses & filter
        $baseQuery = Potensi::query();

        if ($scope !== 'all') {
            $baseQuery->where('user_id', $user->id);
        }

        if ($kecamatan !== '') {
            $baseQuery->where('kecamatan', $kecamatan);
        }

        if ($segmen !== '') {
            $baseQuery->where('segmen', $segmen);
        }

        $dateFrom = match ($periode) {
            'bulan_ini' => now()->startOfMonth()->toDateString(),
            '3_bulan' => now()->subMonths(2)->startOfMonth()->toDateString(),
            'tahun_ini' => now()->startOfYear()->toDateString(),
            default => null,
        };

        if ($dateFrom !== null) {
            $baseQuery->whereDate('tanggal_input', '>=', $dateFrom);
        }

        // 1. Kartu KPI Global
        $totalPotensi = (clone $baseQuery)->count();
        $totalTk = (int) (clone $baseQuery)->sum('estimasi_tk');
        $totalUpah = (float) (clone $baseQuery)->sum('estimasi_upah');
        $totalIuran = (float) (clone $baseQuery)->sum('estimasi_iuran');

        $jadiPesertaCount = (clone $baseQuery)->where('status_tindak_lanjut', 'Jadi peserta')->count();
        $sp1Sudah = (clone $baseQuery)->where('status_sp1', true)->count();
        $sp1Belum = max(0, $totalPotensi - $sp1Sudah);

        $tanpaKoordinat = (clone $baseQuery)
            ->where(function ($q) {
                $q->whereNull('latitude')
                    ->orWhereNull('longitude')
                    ->orWhereNull('kecamatan')
                    ->orWhere('kecamatan', '');
            })
            ->count();

        $conversionRate = $totalPotensi > 0
            ? round(($jadiPesertaCount / $totalPotensi) * 100, 1)
            : 0.0;

        $sp1Rate = $totalPotensi > 0
            ? round(($sp1Sudah / $totalPotensi) * 100, 1)
            : 0.0;

        // 2. Distribusi Status Tindak Lanjut
        $statusOrder = ['Belum dihubungi', 'Sudah dihubungi', 'Jadi peserta', 'Ditolak'];
        $rawStatus = (clone $baseQuery)
            ->selectRaw('status_tindak_lanjut, COUNT(*) as total, COALESCE(SUM(estimasi_iuran), 0) as iuran')
            ->groupBy('status_tindak_lanjut')
            ->get()
            ->keyBy('status_tindak_lanjut');

        $statusDistribution = collect($statusOrder)->map(function (string $label) use ($rawStatus) {
            $row = $rawStatus->get($label);
            return [
                'label' => $label,
                'total' => (int) ($row->total ?? 0),
                'iuran' => (float) ($row->iuran ?? 0),
            ];
        })->values();

        // 3. Komposisi Segmen (PU, BPU, Jakon)
        $segmenOrder = ['PU', 'BPU', 'Jakon'];
        $rawSegmen = (clone $baseQuery)
            ->selectRaw('segmen, COUNT(*) as total, COALESCE(SUM(estimasi_tk), 0) as tk, COALESCE(SUM(estimasi_iuran), 0) as iuran')
            ->groupBy('segmen')
            ->get()
            ->keyBy('segmen');

        $segmenDistribution = collect($segmenOrder)->map(function (string $label) use ($rawSegmen) {
            $row = $rawSegmen->get($label);
            return [
                'label' => $label,
                'total' => (int) ($row->total ?? 0),
                'tk' => (int) ($row->tk ?? 0),
                'iuran' => (float) ($row->iuran ?? 0),
            ];
        })->values();

        // 4. Agregasi per Kecamatan (dipakai bar chart + mini-map choropleth)
        $kecamatanStats = (clone $baseQuery)
            ->whereNotNull('kecamatan')
            ->where('kecamatan', '!=', '')
            ->selectRaw('kecamatan, COUNT(*) as total, COALESCE(SUM(estimasi_tk), 0) as tk, COALESCE(SUM(estimasi_iuran), 0) as iuran')
            ->groupBy('kecamatan')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'kecamatan' => $row->kecamatan,
                'total' => (int) $row->total,
                'tk' => (int) $row->tk,
                'iuran' => (float) $row->iuran,
            ])
            ->values();

        // Daftar opsi dropdown kecamatan mengikuti cakupan akses user
        $kecamatanOptionsQuery = Potensi::query()
            ->whereNotNull('kecamatan')
            ->where('kecamatan', '!=', '');
        if ($scope !== 'all') {
            $kecamatanOptionsQuery->where('user_id', $user->id);
        }
        $kecamatanOptions = $kecamatanOptionsQuery
            ->distinct()
            ->orderBy('kecamatan')
            ->pluck('kecamatan')
            ->values();

        // 5. Sebaran Program Jaminan Sosial (kecualikan potensi soft-deleted)
        $programOrder = ['JKK', 'JKM', 'JHT', 'JP', 'JKP'];
        $programQuery = DB::table('program_potensi')
            ->join('potensi', 'program_potensi.potensi_id', '=', 'potensi.id')
            ->whereNull('potensi.deleted_at');

        if ($scope !== 'all') {
            $programQuery->where('potensi.user_id', $user->id);
        }
        if ($kecamatan !== '') {
            $programQuery->where('potensi.kecamatan', $kecamatan);
        }
        if ($segmen !== '') {
            $programQuery->where('potensi.segmen', $segmen);
        }
        if ($dateFrom !== null) {
            $programQuery->whereDate('potensi.tanggal_input', '>=', $dateFrom);
        }

        $rawProgram = $programQuery
            ->selectRaw('program_potensi.jenis_program, COUNT(*) as total')
            ->groupBy('program_potensi.jenis_program')
            ->get()
            ->keyBy('jenis_program');

        $programDistribution = collect($programOrder)->map(function (string $kode) use ($rawProgram) {
            return [
                'label' => $kode,
                'total' => (int) ($rawProgram->get($kode)->total ?? 0),
            ];
        })->values();

        // 6. Tren Bulanan 6 Bulan Terakhir (MySQL & SQLite safe)
        $months = collect(range(5, 0))->map(fn (int $offset) => now()->subMonths($offset)->startOfMonth());
        $sixMonthsStart = $months->first()->toDateString();

        $trendInputDates = (clone $baseQuery)
            ->whereNotNull('tanggal_input')
            ->whereDate('tanggal_input', '>=', $sixMonthsStart)
            ->pluck('tanggal_input');

        $trendSp1Dates = (clone $baseQuery)
            ->where('status_sp1', true)
            ->whereNotNull('tanggal_cetak_sp1')
            ->whereDate('tanggal_cetak_sp1', '>=', $sixMonthsStart)
            ->pluck('tanggal_cetak_sp1');

        $inputBuckets = $trendInputDates->countBy(fn ($d) => Carbon::parse($d)->format('Y-m'));
        $sp1Buckets = $trendSp1Dates->countBy(fn ($d) => Carbon::parse($d)->format('Y-m'));

        $monthlyTrend = $months->map(function (Carbon $month) use ($inputBuckets, $sp1Buckets) {
            $key = $month->format('Y-m');
            return [
                'key' => $key,
                'label' => $month->locale('id')->translatedFormat('M Y'),
                'input' => (int) ($inputBuckets->get($key, 0)),
                'sp1' => (int) ($sp1Buckets->get($key, 0)),
            ];
        })->values();

        // 7. Panel Operasional
        $topPrioritas = (clone $baseQuery)
            ->whereIn('status_tindak_lanjut', ['Belum dihubungi', 'Sudah dihubungi'])
            ->orderByDesc('estimasi_iuran')
            ->orderByDesc('estimasi_tk')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'kecamatan', 'segmen', 'estimasi_tk', 'estimasi_iuran', 'status_tindak_lanjut']);

        $antreanSp1 = (clone $baseQuery)
            ->where('status_sp1', false)
            ->where('status_tindak_lanjut', '!=', 'Ditolak')
            ->orderByDesc('estimasi_iuran')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'kecamatan', 'segmen', 'estimasi_iuran']);

        $perluDilengkapi = (clone $baseQuery)
            ->where(function ($q) {
                $q->whereNull('latitude')
                    ->orWhereNull('longitude')
                    ->orWhereNull('kecamatan')
                    ->orWhere('kecamatan', '')
                    ->orWhereNull('npwp')
                    ->orWhere('npwp', '');
            })
            ->latest('updated_at')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'kecamatan', 'latitude', 'longitude', 'npwp']);

        $aktivitasInput = (clone $baseQuery)
            ->latest('tanggal_input')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'segmen', 'tanggal_input', 'status_tindak_lanjut']);

        $aktivitasSp1 = (clone $baseQuery)
            ->where('status_sp1', true)
            ->whereNotNull('tanggal_cetak_sp1')
            ->latest('tanggal_cetak_sp1')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'segmen', 'tanggal_cetak_sp1']);

        // 8. Ringkasan Kinerja per Petugas (khusus Admin / Kepala Bidang)
        $kinerjaPetugas = [];
        if ($canViewAll) {
            $petugasQuery = Potensi::query()
                ->leftJoin('users', 'potensi.user_id', '=', 'users.id');

            if ($kecamatan !== '') {
                $petugasQuery->where('potensi.kecamatan', $kecamatan);
            }
            if ($segmen !== '') {
                $petugasQuery->where('potensi.segmen', $segmen);
            }
            if ($dateFrom !== null) {
                $petugasQuery->whereDate('potensi.tanggal_input', '>=', $dateFrom);
            }

            $kinerjaPetugas = $petugasQuery
                ->selectRaw("
                    potensi.user_id,
                    COALESCE(users.name, 'Belum Ditugaskan / Dilepas') as nama_petugas,
                    COUNT(potensi.id) as total,
                    SUM(CASE WHEN potensi.status_tindak_lanjut = 'Jadi peserta' THEN 1 ELSE 0 END) as jadi_peserta,
                    SUM(CASE WHEN potensi.status_sp1 = 1 THEN 1 ELSE 0 END) as sp1_cetak,
                    COALESCE(SUM(potensi.estimasi_iuran), 0) as total_iuran
                ")
                ->groupBy('potensi.user_id', 'users.name')
                ->orderByDesc('total_iuran')
                ->get()
                ->map(fn ($row) => [
                    'user_id' => $row->user_id,
                    'nama_petugas' => $row->nama_petugas,
                    'total' => (int) $row->total,
                    'jadi_peserta' => (int) $row->jadi_peserta,
                    'sp1_cetak' => (int) $row->sp1_cetak,
                    'total_iuran' => (float) $row->total_iuran,
                ])
                ->values();
        }

        return Inertia::render('Dashboard', [
            'filters' => [
                'periode' => $periode,
                'kecamatan' => $kecamatan,
                'segmen' => $segmen,
                'scope' => $scope,
            ],
            'canViewAll' => $canViewAll,
            'kecamatanOptions' => $kecamatanOptions,
            'kpi' => [
                'total_potensi' => $totalPotensi,
                'total_tk' => $totalTk,
                'total_upah' => $totalUpah,
                'total_iuran' => $totalIuran,
                'jadi_peserta' => $jadiPesertaCount,
                'conversion_rate' => $conversionRate,
                'sp1_sudah' => $sp1Sudah,
                'sp1_belum' => $sp1Belum,
                'sp1_rate' => $sp1Rate,
                'tanpa_koordinat' => $tanpaKoordinat,
            ],
            'statusDistribution' => $statusDistribution,
            'segmenDistribution' => $segmenDistribution,
            'kecamatanStats' => $kecamatanStats,
            'programDistribution' => $programDistribution,
            'monthlyTrend' => $monthlyTrend,
            'topPrioritas' => $topPrioritas,
            'antreanSp1' => $antreanSp1,
            'perluDilengkapi' => $perluDilengkapi,
            'aktivitasInput' => $aktivitasInput,
            'aktivitasSp1' => $aktivitasSp1,
            'kinerjaPetugas' => $kinerjaPetugas,
        ]);
    }

    /**
     * Sesuaikan jika Model User sudah memiliki helper role tersendiri.
     */
    private function canViewAllData(User $user): bool
    {
        $role = strtolower(trim((string) ($user->role ?? '')));

        return in_array($role, ['admin', 'kabid', 'kepala bidang', 'superadmin'], true);
    }
}
```

---

## 4. Perbarui Halaman `resources/js/Pages/Dashboard.vue`

Ganti isi `resources/js/Pages/Dashboard.vue` dengan kode berikut (sesuaikan path `@/Layouts/AuthenticatedLayout.vue` jika nama layout di proyekmu berbeda):

```vue
<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    filters: { type: Object, required: true },
    canViewAll: { type: Boolean, default: false },
    kecamatanOptions: { type: Array, default: () => [] },
    kpi: { type: Object, required: true },
    statusDistribution: { type: Array, default: () => [] },
    segmenDistribution: { type: Array, default: () => [] },
    kecamatanStats: { type: Array, default: () => [] },
    programDistribution: { type: Array, default: () => [] },
    monthlyTrend: { type: Array, default: () => [] },
    topPrioritas: { type: Array, default: () => [] },
    antreanSp1: { type: Array, default: () => [] },
    perluDilengkapi: { type: Array, default: () => [] },
    aktivitasInput: { type: Array, default: () => [] },
    aktivitasSp1: { type: Array, default: () => [] },
    kinerjaPetugas: { type: Array, default: () => [] },
})

const page = usePage()
const user = computed(() => page.props.auth?.user ?? {})
const firstName = computed(() => {
    const full = (user.value.name ?? 'Petugas').trim()
    return full.split(/\s+/)[0] || 'Petugas'
})

// State filter lokal
const filterForm = ref({
    periode: props.filters.periode || 'semua',
    kecamatan: props.filters.kecamatan || '',
    segmen: props.filters.segmen || '',
    scope: props.filters.scope || (props.canViewAll ? 'all' : 'mine'),
})

function applyFilters() {
    router.get('/dashboard', filterForm.value, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function resetFilters() {
    filterForm.value = {
        periode: 'semua',
        kecamatan: '',
        segmen: '',
        scope: props.canViewAll ? 'all' : 'mine',
    }
    applyFilters()
}

// Helper format Rupiah & angka
function formatRp(val) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(val || 0))
}

function formatNum(val) {
    return new Intl.NumberFormat('id-ID').format(Number(val || 0))
}

function formatDate(val) {
    if (!val) return '-'
    const d = new Date(val)
    if (Number.isNaN(d.getTime())) return val
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

// Badge warna status
function statusBadgeClass(status) {
    switch (status) {
        case 'Jadi peserta':
            return 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200'
        case 'Sudah dihubungi':
            return 'bg-sky-50 text-sky-700 ring-1 ring-sky-200'
        case 'Ditolak':
            return 'bg-rose-50 text-rose-700 ring-1 ring-rose-200'
        default:
            return 'bg-amber-50 text-amber-700 ring-1 ring-amber-200'
    }
}

// --- Donut SVG Status Tindak Lanjut ---
const statusColors = {
    'Belum dihubungi': '#F59E0B',
    'Sudah dihubungi': '#05ADDC',
    'Jadi peserta': '#087A43',
    'Ditolak': '#DC2626',
}

const totalStatusCount = computed(() =>
    props.statusDistribution.reduce((sum, item) => sum + Number(item.total || 0), 0),
)

const donutSegments = computed(() => {
    const r = 42
    const circumference = 2 * Math.PI * r
    let offset = 0
    if (totalStatusCount.value === 0) return []

    return props.statusDistribution.map((item) => {
        const fraction = item.total / totalStatusCount.value
        const dash = fraction * circumference
        const seg = {
            ...item,
            color: statusColors[item.label] || '#64748B',
            dashArray: `${dash} ${circumference - dash}`,
            dashOffset: -offset,
            pct: Math.round(fraction * 100),
        }
        offset += dash
        return seg
    })
})

// --- Bar Segmen (switch metrik) ---
const segmenMetric = ref('total') // 'total' | 'tk' | 'iuran'
const maxSegmenValue = computed(() =>
    Math.max(1, ...props.segmenDistribution.map((s) => Number(s[segmenMetric.value] || 0))),
)

// --- Peringkat Kecamatan ---
const topKecamatan = computed(() => props.kecamatanStats.slice(0, 8))
const maxKecamatanTotal = computed(() =>
    Math.max(1, ...topKecamatan.value.map((k) => Number(k.total || 0))),
)

// --- Program Jaminan Sosial ---
const maxProgramTotal = computed(() =>
    Math.max(1, ...props.programDistribution.map((p) => Number(p.total || 0))),
)

// --- Tren Bulanan Dual SVG ---
const trendMax = computed(() => {
    const vals = props.monthlyTrend.flatMap((m) => [m.input, m.sp1])
    return Math.max(1, ...vals)
})

const chartW = 520
const chartH = 190
const pad = { top: 18, right: 16, bottom: 32, left: 34 }

function trendX(index) {
    const count = Math.max(1, props.monthlyTrend.length - 1)
    return pad.left + (index / count) * (chartW - pad.left - pad.right)
}

function trendY(val) {
    const innerH = chartH - pad.top - pad.bottom
    return pad.top + innerH - (val / trendMax.value) * innerH
}

const inputLinePoints = computed(() =>
    props.monthlyTrend.map((m, i) => `${trendX(i)},${trendY(m.input)}`).join(' '),
)

const sp1LinePoints = computed(() =>
    props.monthlyTrend.map((m, i) => `${trendX(i)},${trendY(m.sp1)}`).join(' '),
)

const inputAreaPoints = computed(() => {
    if (!props.monthlyTrend.length) return ''
    const baseY = chartH - pad.bottom
    const firstX = trendX(0)
    const lastX = trendX(props.monthlyTrend.length - 1)
    return `${firstX},${baseY} ${inputLinePoints.value} ${lastX},${baseY}`
})

// --- Aktivitas tab ---
const activityTab = ref('input') // 'input' | 'sp1'

// --- Mini-Map Choropleth (Leaflet + pekanbaru_kecamatan.geojson) ---
const mapContainer = ref(null)
let mapInstance = null
let geoLayer = null
let cachedGeoJson = null

function normalizeName(str) {
    return String(str || '')
        .toLowerCase()
        .replace(/^kec(amatan)?\.?\s+/i, '')
        .replace(/[^a-z0-9]/g, '')
}

function getDistrictName(featureProps = {}) {
    return (
        featureProps.kecamatan ||
        featureProps.nama_kecamatan ||
        featureProps.WADMKC ||
        featureProps.NAMOBJ ||
        featureProps.name ||
        'Tidak diketahui'
    )
}

const districtLookup = computed(() => {
    const lookup = new Map()
    for (const row of props.kecamatanStats) {
        lookup.set(normalizeName(row.kecamatan), row)
    }
    return lookup
})

function choroplethColor(count, maxCount) {
    if (count <= 0) return '#E2EFE9'
    const ratio = count / Math.max(1, maxCount)
    if (ratio >= 0.75) return '#087A43'
    if (ratio >= 0.5) return '#1E9B56'
    if (ratio >= 0.25) return '#3AB44A'
    return '#8ED6A6'
}

function renderChoropleth() {
    if (!mapInstance || !cachedGeoJson) return
    if (geoLayer) {
        mapInstance.removeLayer(geoLayer)
        geoLayer = null
    }

    const maxCount = Math.max(1, ...props.kecamatanStats.map((k) => Number(k.total || 0)))

    geoLayer = L.geoJSON(cachedGeoJson, {
        style: (feature) => {
            const name = getDistrictName(feature?.properties)
            const stat = districtLookup.value.get(normalizeName(name))
            const count = stat?.total ?? 0
            return {
                fillColor: choroplethColor(count, maxCount),
                weight: 1.2,
                opacity: 1,
                color: '#12342A',
                fillOpacity: 0.85,
            }
        },
        onEachFeature: (feature, layer) => {
            const name = getDistrictName(feature?.properties)
            const stat = districtLookup.value.get(normalizeName(name))
            const total = stat?.total ?? 0
            const tk = stat?.tk ?? 0
            const iuran = formatRp(stat?.iuran ?? 0)
            layer.bindTooltip(
                `<div class="text-xs leading-snug">
                    <div class="font-semibold text-slate-900">${name}</div>
                    <div>Potensi: <b>${total}</b> &bull; TK: <b>${formatNum(tk)}</b></div>
                    <div>Est. Iuran: <b>${iuran}</b></div>
                </div>`,
                { sticky: true },
            )
            layer.on({
                mouseover: (e) => e.target.setStyle({ weight: 2.2, color: '#05ADDC' }),
                mouseout: (e) => geoLayer?.resetStyle(e.target),
            })
        },
    }).addTo(mapInstance)

    const bounds = geoLayer.getBounds()
    if (bounds.isValid()) {
        mapInstance.fitBounds(bounds, { padding: [12, 12] })
    }
}

onMounted(async () => {
    if (!mapContainer.value) return

    mapInstance = L.map(mapContainer.value, {
        zoomControl: false,
        attributionControl: false,
        scrollWheelZoom: false,
        dragging: false,
        doubleClickZoom: false,
    }).setView([0.5071, 101.4478], 11)

    L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', {
        maxZoom: 14,
    }).addTo(mapInstance)

    try {
        const res = await fetch('/geojson/pekanbaru_kecamatan.geojson')
        if (res.ok) {
            cachedGeoJson = await res.json()
            renderChoropleth()
        }
    } catch {
        // Mini-map tetap tampil bersih dengan basemap jika GeoJSON gagal dimuat
    }
})

watch(
    () => props.kecamatanStats,
    () => renderChoropleth(),
    { deep: true },
)

onBeforeUnmount(() => {
    if (mapInstance) {
        mapInstance.remove()
        mapInstance = null
    }
})
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="space-y-5">
            <!-- Hero Banner -->
            <section
                class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#087A43] via-[#1CA155] to-[#05ADDC] px-6 py-6 text-white shadow-sm sm:px-8"
            >
                <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="max-w-2xl">
                        <span
                            class="inline-flex items-center rounded-full bg-white/20 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider backdrop-blur-sm"
                        >
                            {{ user.role || 'Bidang KSI' }} &bull; {{ user.cabang || 'Kota Pekanbaru' }}
                        </span>
                        <h1 class="mt-3 text-2xl font-bold tracking-tight sm:text-3xl">
                            Selamat datang, {{ firstName }}.
                        </h1>
                        <p class="mt-1.5 text-sm text-emerald-50">
                            Ringkasan potensi kepesertaan, progres SP1, dan sebaran spasial 15 kecamatan Kota Pekanbaru.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <div class="min-w-[130px] rounded-xl border border-white/25 bg-white/15 px-4 py-3 backdrop-blur-sm">
                            <p class="text-[11px] font-medium text-emerald-50">Total Potensi</p>
                            <p class="mt-0.5 text-2xl font-bold leading-tight">{{ formatNum(kpi.total_potensi) }}</p>
                        </div>
                        <div class="min-w-[130px] rounded-xl border border-white/25 bg-white/15 px-4 py-3 backdrop-blur-sm">
                            <p class="text-[11px] font-medium text-emerald-50">Estimasi TK</p>
                            <p class="mt-0.5 text-2xl font-bold leading-tight">{{ formatNum(kpi.total_tk) }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Bar Filter & Aksi Cepat -->
            <section class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                    <div class="grid flex-1 grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                        <select
                            v-model="filterForm.periode"
                            @change="applyFilters"
                            class="rounded-xl border-slate-200 text-sm text-slate-700 focus:border-[#087A43] focus:ring-[#087A43]"
                        >
                            <option value="semua">Semua periode</option>
                            <option value="bulan_ini">Bulan ini</option>
                            <option value="3_bulan">3 bulan terakhir</option>
                            <option value="tahun_ini">Tahun ini</option>
                        </select>

                        <select
                            v-model="filterForm.kecamatan"
                            @change="applyFilters"
                            class="rounded-xl border-slate-200 text-sm text-slate-700 focus:border-[#087A43] focus:ring-[#087A43]"
                        >
                            <option value="">Semua kecamatan</option>
                            <option v-for="kec in kecamatanOptions" :key="kec" :value="kec">
                                {{ kec }}
                            </option>
                        </select>

                        <select
                            v-model="filterForm.segmen"
                            @change="applyFilters"
                            class="rounded-xl border-slate-200 text-sm text-slate-700 focus:border-[#087A43] focus:ring-[#087A43]"
                        >
                            <option value="">Semua segmen</option>
                            <option value="PU">PU (Penerima Upah)</option>
                            <option value="BPU">BPU (Bukan Penerima Upah)</option>
                            <option value="Jakon">Jakon (Jasa Konstruksi)</option>
                        </select>

                        <div v-if="canViewAll" class="flex rounded-xl border border-slate-200 bg-slate-50 p-1">
                            <button
                                type="button"
                                @click="filterForm.scope = 'all'; applyFilters()"
                                class="flex-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="filterForm.scope === 'all' ? 'bg-[#087A43] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            >
                                Semua Petugas
                            </button>
                            <button
                                type="button"
                                @click="filterForm.scope = 'mine'; applyFilters()"
                                class="flex-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="filterForm.scope === 'mine' ? 'bg-[#087A43] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            >
                                Data Saya
                            </button>
                        </div>
                        <button
                            v-else
                            type="button"
                            @click="resetFilters"
                            class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                        >
                            Reset Filter
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            href="/potensi/import"
                            class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Impor Excel
                        </Link>
                        <Link
                            href="/peta"
                            class="rounded-xl border border-[#05ADDC]/40 bg-[#EBF9FD] px-3.5 py-2 text-xs font-semibold text-[#02779E] transition hover:bg-[#D9F3FB]"
                        >
                            Peta Spasial
                        </Link>
                        <Link
                            href="/potensi/create"
                            class="rounded-xl bg-[#087A43] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#066235]"
                        >
                            + Tambah Potensi
                        </Link>
                    </div>
                </div>
            </section>

            <!-- 6 Kartu KPI Global -->
            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="text-xs font-medium text-slate-500">Total Potensi Usaha</p>
                            <p class="mt-2 text-2xl font-bold text-slate-900">{{ formatNum(kpi.total_potensi) }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                <span class="font-semibold text-[#087A43]">{{ formatNum(kpi.jadi_peserta) }}</span> sudah jadi peserta
                            </p>
                        </div>
                        <span class="rounded-lg bg-emerald-50 px-2 py-1 text-[11px] font-semibold text-[#087A43]">Global</span>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="text-xs font-medium text-slate-500">Estimasi Tenaga Kerja</p>
                            <p class="mt-2 text-2xl font-bold text-slate-900">{{ formatNum(kpi.total_tk) }}</p>
                            <p class="mt-1 text-xs text-slate-500">Akumulasi proyeksi seluruh segmen</p>
                        </div>
                        <span class="rounded-lg bg-sky-50 px-2 py-1 text-[11px] font-semibold text-[#02779E]">TK</span>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="text-xs font-medium text-slate-500">Estimasi Iuran Bulanan</p>
                            <p class="mt-2 text-2xl font-bold text-slate-900">{{ formatRp(kpi.total_iuran) }}</p>
                            <p class="mt-1 text-xs text-slate-500">Basis upah: {{ formatRp(kpi.total_upah) }}</p>
                        </div>
                        <span class="rounded-lg bg-emerald-50 px-2 py-1 text-[11px] font-semibold text-[#087A43]">Rp</span>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-medium text-slate-500">Rasio Konversi Peserta</p>
                        <span class="text-xs font-semibold text-[#087A43]">{{ kpi.conversion_rate }}%</span>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-slate-900">{{ kpi.conversion_rate }}%</p>
                    <div class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-[#087A43] transition-all" :style="{ width: `${Math.min(100, kpi.conversion_rate)}%` }" />
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-medium text-slate-500">Progres Cetak SP1</p>
                        <span class="text-xs font-semibold text-[#02779E]">{{ kpi.sp1_rate }}%</span>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-slate-900">{{ formatNum(kpi.sp1_sudah) }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ formatNum(kpi.sp1_belum) }} usaha belum dicetak SP1</p>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="text-xs font-medium text-slate-500">Perlu Koordinat / Kecamatan</p>
                            <p class="mt-2 text-2xl font-bold" :class="kpi.tanpa_koordinat > 0 ? 'text-amber-600' : 'text-slate-900'">
                                {{ formatNum(kpi.tanpa_koordinat) }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Data yang belum lengkap untuk peta</p>
                        </div>
                        <span
                            class="rounded-lg px-2 py-1 text-[11px] font-semibold"
                            :class="kpi.tanpa_koordinat > 0 ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-[#087A43]'"
                        >
                            GIS
                        </span>
                    </div>
                </div>
            </section>

            <!-- Baris Analitik 1: Status + Segmen & Mini-Map -->
            <section class="grid grid-cols-1 gap-5 xl:grid-cols-12">
                <div class="space-y-5 xl:col-span-5">
                    <!-- Donut Status Tindak Lanjut -->
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <h2 class="text-sm font-bold text-slate-900">Distribusi Status Tindak Lanjut</h2>
                        <div v-if="totalStatusCount === 0" class="py-10 text-center text-xs text-slate-400">
                            Belum ada data status untuk ditampilkan.
                        </div>
                        <div v-else class="mt-4 flex flex-col items-center gap-5 sm:flex-row">
                            <div class="relative h-36 w-36 shrink-0">
                                <svg viewBox="0 0 110 110" class="h-full w-full -rotate-90">
                                    <circle cx="55" cy="55" r="42" fill="none" stroke="#F1F5F9" stroke-width="14" />
                                    <circle
                                        v-for="seg in donutSegments"
                                        :key="seg.label"
                                        cx="55"
                                        cy="55"
                                        r="42"
                                        fill="none"
                                        :stroke="seg.color"
                                        stroke-width="14"
                                        :stroke-dasharray="seg.dashArray"
                                        :stroke-dashoffset="seg.dashOffset"
                                    />
                                </svg>
                                <div class="absolute inset-0 flex flex-col items-center justify-center">
                                    <span class="text-xl font-bold text-slate-900">{{ formatNum(totalStatusCount) }}</span>
                                    <span class="text-[10px] text-slate-500">Usaha</span>
                                </div>
                            </div>

                            <ul class="w-full space-y-2.5 text-xs">
                                <li v-for="seg in donutSegments" :key="seg.label" class="flex items-center justify-between gap-2">
                                    <span class="flex items-center gap-2 text-slate-700">
                                        <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: seg.color }" />
                                        {{ seg.label }}
                                    </span>
                                    <span class="font-semibold text-slate-900">{{ seg.total }} ({{ seg.pct }}%)</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Komposisi Segmen -->
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-sm font-bold text-slate-900">Komposisi Segmen</h2>
                            <div class="flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-[11px]">
                                <button
                                    v-for="opt in [
                                        { k: 'total', l: 'Usaha' },
                                        { k: 'tk', l: 'TK' },
                                        { k: 'iuran', l: 'Iuran' },
                                    ]"
                                    :key="opt.k"
                                    type="button"
                                    @click="segmenMetric = opt.k"
                                    class="rounded-md px-2 py-1 font-semibold transition"
                                    :class="segmenMetric === opt.k ? 'bg-white text-[#087A43] shadow-sm' : 'text-slate-500'"
                                >
                                    {{ opt.l }}
                                </button>
                            </div>
                        </div>

                        <div class="mt-4 space-y-3">
                            <div v-for="item in segmenDistribution" :key="item.label">
                                <div class="mb-1 flex items-center justify-between text-xs">
                                    <span class="font-semibold text-slate-700">{{ item.label }}</span>
                                    <span class="font-medium text-slate-600">
                                        {{ segmenMetric === 'iuran' ? formatRp(item.iuran) : formatNum(item[segmenMetric]) }}
                                    </span>
                                </div>
                                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div
                                        class="h-full rounded-full bg-gradient-to-r from-[#087A43] to-[#3AB44A] transition-all"
                                        :style="{ width: `${(Number(item[segmenMetric] || 0) / maxSegmenValue) * 100}%` }"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Mini-Map Choropleth -->
                <div class="flex flex-col rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm xl:col-span-7">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Sebaran Spasial Kota Pekanbaru</h2>
                            <p class="text-xs text-slate-500">Pratinjau choropleth kepadatan potensi per kecamatan.</p>
                        </div>
                        <Link
                            href="/peta"
                            class="rounded-xl bg-[#087A43] px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-[#066235]"
                        >
                            Buka Peta Lengkap &rarr;
                        </Link>
                    </div>

                    <div ref="mapContainer" class="z-0 h-[310px] w-full flex-1 overflow-hidden rounded-xl border border-slate-200" />

                    <div class="mt-3 flex flex-wrap items-center gap-3 text-[11px] text-slate-500">
                        <span class="font-medium text-slate-700">Legenda:</span>
                        <span class="flex items-center gap-1"><i class="inline-block h-2.5 w-2.5 rounded-sm bg-[#E2EFE9] ring-1 ring-slate-300" /> Kosong</span>
                        <span class="flex items-center gap-1"><i class="inline-block h-2.5 w-2.5 rounded-sm bg-[#8ED6A6]" /> Rendah</span>
                        <span class="flex items-center gap-1"><i class="inline-block h-2.5 w-2.5 rounded-sm bg-[#3AB44A]" /> Sedang</span>
                        <span class="flex items-center gap-1"><i class="inline-block h-2.5 w-2.5 rounded-sm bg-[#1E9B56]" /> Tinggi</span>
                        <span class="flex items-center gap-1"><i class="inline-block h-2.5 w-2.5 rounded-sm bg-[#087A43]" /> Tertinggi</span>
                    </div>
                </div>
            </section>

            <!-- Baris Analitik 2: Tren Bulanan + Kecamatan + Program -->
            <section class="grid grid-cols-1 gap-5 xl:grid-cols-12">
                <!-- Tren Bulanan -->
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm xl:col-span-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Tren 6 Bulan Terakhir</h2>
                            <p class="text-xs text-slate-500">Input potensi baru dibanding SP1 yang tercetak.</p>
                        </div>
                        <div class="flex items-center gap-3 text-[11px] text-slate-600">
                            <span class="flex items-center gap-1"><i class="inline-block h-2.5 w-2.5 rounded-full bg-[#087A43]" /> Input</span>
                            <span class="flex items-center gap-1"><i class="inline-block h-2.5 w-2.5 rounded-full bg-[#05ADDC]" /> SP1</span>
                        </div>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <svg :viewBox="`0 0 ${chartW} ${chartH}`" class="h-48 w-full min-w-[360px]">
                            <line
                                v-for="tick in 4"
                                :key="tick"
                                :x1="pad.left"
                                :x2="chartW - pad.right"
                                :y1="pad.top + ((tick - 1) / 3) * (chartH - pad.top - pad.bottom)"
                                :y2="pad.top + ((tick - 1) / 3) * (chartH - pad.top - pad.bottom)"
                                stroke="#E2E8F0"
                                stroke-dasharray="4 4"
                            />
                            <polygon v-if="inputAreaPoints" :points="inputAreaPoints" fill="#087A43" opacity="0.10" />
                            <polyline
                                v-if="inputLinePoints"
                                :points="inputLinePoints"
                                fill="none"
                                stroke="#087A43"
                                stroke-width="2.5"
                                stroke-linejoin="round"
                            />
                            <polyline
                                v-if="sp1LinePoints"
                                :points="sp1LinePoints"
                                fill="none"
                                stroke="#05ADDC"
                                stroke-width="2.5"
                                stroke-linejoin="round"
                            />
                            <g v-for="(m, i) in monthlyTrend" :key="m.key">
                                <circle :cx="trendX(i)" :cy="trendY(m.input)" r="3.5" fill="#087A43">
                                    <title>{{ m.label }} - Input: {{ m.input }}</title>
                                </circle>
                                <circle :cx="trendX(i)" :cy="trendY(m.sp1)" r="3.5" fill="#05ADDC">
                                    <title>{{ m.label }} - SP1: {{ m.sp1 }}</title>
                                </circle>
                                <text
                                    :x="trendX(i)"
                                    :y="chartH - 10"
                                    text-anchor="middle"
                                    class="fill-slate-500 text-[10px]"
                                >
                                    {{ m.label }}
                                </text>
                            </g>
                        </svg>
                    </div>
                </div>

                <!-- Peringkat Kecamatan -->
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm xl:col-span-3">
                    <h2 class="text-sm font-bold text-slate-900">Peringkat Kecamatan</h2>
                    <div v-if="!topKecamatan.length" class="py-10 text-center text-xs text-slate-400">
                        Belum ada data kecamatan.
                    </div>
                    <div v-else class="mt-4 space-y-2.5">
                        <div v-for="k in topKecamatan" :key="k.kecamatan">
                            <div class="mb-0.5 flex items-center justify-between text-xs">
                                <span class="truncate text-slate-700">{{ k.kecamatan }}</span>
                                <span class="ml-2 font-semibold text-slate-900">{{ k.total }}</span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                                <div
                                    class="h-full rounded-full bg-[#05ADDC]"
                                    :style="{ width: `${(k.total / maxKecamatanTotal) * 100}%` }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sebaran Program -->
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm xl:col-span-3">
                    <h2 class="text-sm font-bold text-slate-900">Sebaran Program</h2>
                    <p class="text-[11px] text-slate-500">Proyeksi kepesertaan per program.</p>
                    <div class="mt-4 space-y-3">
                        <div v-for="p in programDistribution" :key="p.label">
                            <div class="mb-0.5 flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-700">{{ p.label }}</span>
                                <span class="font-semibold text-slate-900">{{ p.total }}</span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                                <div
                                    class="h-full rounded-full bg-[#3AB44A]"
                                    :style="{ width: `${(p.total / maxProgramTotal) * 100}%` }"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Panel Operasional -->
            <section class="grid grid-cols-1 gap-5 xl:grid-cols-3">
                <!-- Top 5 Prioritas -->
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold text-slate-900">Top 5 Prioritas</h2>
                        <Link href="/potensi" class="text-xs font-semibold text-[#087A43] hover:underline">Lihat semua</Link>
                    </div>
                    <div v-if="!topPrioritas.length" class="py-8 text-center text-xs text-slate-400">
                        Belum ada potensi aktif untuk ditindaklanjuti.
                    </div>
                    <ul v-else class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in topPrioritas" :key="item.id" class="py-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <Link :href="`/potensi/${item.id}`" class="block truncate text-xs font-semibold text-slate-900 hover:text-[#087A43]">
                                        {{ item.nama_usaha }}
                                    </Link>
                                    <p class="text-[11px] text-slate-500">
                                        {{ item.kecamatan || 'Tanpa kec.' }} &bull; {{ item.segmen }} &bull; {{ formatNum(item.estimasi_tk) }} TK
                                    </p>
                                </div>
                                <span class="shrink-0 text-xs font-bold text-[#087A43]">{{ formatRp(item.estimasi_iuran) }}</span>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Antrean Cetak SP1 -->
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-bold text-slate-900">Antrean Cetak SP1</h2>
                    <div v-if="!antreanSp1.length" class="py-8 text-center text-xs text-slate-400">
                        Semua potensi aktif sudah dicetak SP1.
                    </div>
                    <ul v-else class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in antreanSp1" :key="item.id" class="flex items-center justify-between gap-2 py-2.5">
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-slate-900">{{ item.nama_usaha }}</p>
                                <p class="text-[11px] text-slate-500">{{ item.kecamatan || '-' }} &bull; {{ formatRp(item.estimasi_iuran) }}</p>
                            </div>
                            <a
                                :href="`/potensi/${item.id}/sp1`"
                                class="shrink-0 rounded-lg bg-[#EBF9FD] px-2.5 py-1 text-[11px] font-semibold text-[#02779E] hover:bg-[#D9F3FB]"
                            >
                                Cetak SP1
                            </a>
                        </li>
                    </ul>
                </div>

                <!-- Data Perlu Dilengkapi -->
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-bold text-slate-900">Data Perlu Dilengkapi</h2>
                    <div v-if="!perluDilengkapi.length" class="py-8 text-center text-xs text-slate-400">
                        Seluruh koordinat, kecamatan, dan NPWP sudah lengkap.
                    </div>
                    <ul v-else class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in perluDilengkapi" :key="item.id" class="flex items-center justify-between gap-2 py-2.5">
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-slate-900">{{ item.nama_usaha }}</p>
                                <div class="mt-1 flex flex-wrap gap-1">
                                    <span v-if="!item.latitude || !item.longitude" class="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">Koordinat</span>
                                    <span v-if="!item.kecamatan" class="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">Kecamatan</span>
                                    <span v-if="!item.npwp" class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600">NPWP</span>
                                </div>
                            </div>
                            <Link
                                :href="`/potensi/${item.id}/edit`"
                                class="shrink-0 rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                Lengkapi
                            </Link>
                        </li>
                    </ul>
                </div>
            </section>

            <!-- Baris Bawah: Aktivitas Terbaru & Kinerja Petugas (Admin/Kabid) -->
            <section class="grid grid-cols-1 gap-5" :class="canViewAll ? 'xl:grid-cols-12' : ''">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm" :class="canViewAll ? 'xl:col-span-5' : ''">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900">Aktivitas Terbaru</h2>
                        <div class="flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-[11px]">
                            <button
                                type="button"
                                @click="activityTab = 'input'"
                                class="rounded-md px-2.5 py-1 font-semibold"
                                :class="activityTab === 'input' ? 'bg-white text-[#087A43] shadow-sm' : 'text-slate-500'"
                            >
                                Input Baru
                            </button>
                            <button
                                type="button"
                                @click="activityTab = 'sp1'"
                                class="rounded-md px-2.5 py-1 font-semibold"
                                :class="activityTab === 'sp1' ? 'bg-white text-[#02779E] shadow-sm' : 'text-slate-500'"
                            >
                                SP1 Dicetak
                            </button>
                        </div>
                    </div>

                    <ul v-if="activityTab === 'input' && aktivitasInput.length" class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in aktivitasInput" :key="item.id" class="flex items-center justify-between gap-2 py-2.5">
                            <div class="min-w-0">
                                <Link :href="`/potensi/${item.id}`" class="block truncate text-xs font-semibold text-slate-900 hover:text-[#087A43]">
                                    {{ item.nama_usaha }}
                                </Link>
                                <p class="text-[11px] text-slate-500">{{ item.segmen }} &bull; {{ formatDate(item.tanggal_input) }}</p>
                            </div>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold" :class="statusBadgeClass(item.status_tindak_lanjut)">
                                {{ item.status_tindak_lanjut }}
                            </span>
                        </li>
                    </ul>

                    <ul v-else-if="activityTab === 'sp1' && aktivitasSp1.length" class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in aktivitasSp1" :key="item.id" class="flex items-center justify-between gap-2 py-2.5">
                            <div class="min-w-0">
                                <Link :href="`/potensi/${item.id}`" class="block truncate text-xs font-semibold text-slate-900 hover:text-[#087A43]">
                                    {{ item.nama_usaha }}
                                </Link>
                                <p class="text-[11px] text-slate-500">{{ item.segmen }}</p>
                            </div>
                            <span class="shrink-0 text-[11px] font-medium text-slate-600">{{ formatDate(item.tanggal_cetak_sp1) }}</span>
                        </li>
                    </ul>

                    <p v-else class="py-8 text-center text-xs text-slate-400">
                        Belum ada aktivitas pada kategori ini.
                    </p>
                </div>

                <!-- Khusus Admin / Kepala Bidang -->
                <div v-if="canViewAll" class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm xl:col-span-7">
                    <h2 class="text-sm font-bold text-slate-900">Ringkasan Kinerja per Petugas</h2>
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                            <thead>
                                <tr class="text-[11px] uppercase tracking-wider text-slate-400">
                                    <th class="pb-2 pr-3 font-semibold">Petugas</th>
                                    <th class="pb-2 px-3 text-right font-semibold">Potensi</th>
                                    <th class="pb-2 px-3 text-right font-semibold">Jadi Peserta</th>
                                    <th class="pb-2 px-3 text-right font-semibold">SP1</th>
                                    <th class="pb-2 pl-3 text-right font-semibold">Est. Iuran</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-if="!kinerjaPetugas.length">
                                    <td colspan="5" class="py-6 text-center text-slate-400">Belum ada data petugas.</td>
                                </tr>
                                <tr v-for="row in kinerjaPetugas" :key="row.user_id ?? 'unassigned'" class="hover:bg-slate-50/70">
                                    <td class="py-2.5 pr-3 font-semibold text-slate-800">{{ row.nama_petugas }}</td>
                                    <td class="py-2.5 px-3 text-right text-slate-700">{{ formatNum(row.total) }}</td>
                                    <td class="py-2.5 px-3 text-right font-semibold text-[#087A43]">{{ formatNum(row.jadi_peserta) }}</td>
                                    <td class="py-2.5 px-3 text-right text-slate-700">{{ formatNum(row.sp1_cetak) }}</td>
                                    <td class="py-2.5 pl-3 text-right font-semibold text-slate-900">{{ formatRp(row.total_iuran) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
```

---

## 5. Checklist Penyesuaian File Pendukung

1. **`resources/js/Components/Sidebar.vue`:**
   * Tambahkan menu **Dashboard** (`/dashboard`) paling atas di bawah `MENU UTAMA` dengan *active state* `route().current('dashboard')` atau `$page.url.startsWith('/dashboard')`.
2. **`resources/js/Components/Topbar.vue`:**
   * Pastikan *breadcrumb* menampilkan `Beranda > Dashboard` saat berada di `/dashboard` dan `Beranda > Daftar Potensi` saat di `/potensi`.
3. **`resources/js/Pages/Potensi/Index.vue`:**
   * Hapus banner hijau besar `"Selamat datang, ..."` (sudah dipindahkan ke `Dashboard.vue`).
   * Tambahkan input pencarian teks (`search`) di samping 3 *dropdown* filter untuk mencari `nama_usaha` atau `npwp`.
   * Ubah label KPI `"Halaman ini"` menjadi total keseluruhan sesuai filter aktif.
   * Rapikan duplikasi tombol `+ Tambah Potensi`.
4. **`tests/Feature/PotensiCrudTest.php`:**
   * Perbarui *assertion* redirect setelah login dari `/potensi` menjadi `/dashboard` jika diperlukan.

---

## 6. Build & Verifikasi Akhir

Jalankan perintah berikut di terminal setelah seluruh perubahan diterapkan:

```bash
php artisan optimize:clear
npm run build
php artisan test
```

### Checklist Verifikasi

* \[ \] Login berhasil mengarahkan pengguna ke `/dashboard`.
* \[ \] Kartu KPI menampilkan angka global (bukan per halaman) sesuai filter aktif.
* \[ \] Mini-map choropleth memuat batas kecamatan dari `public/geojson/pekanbaru_kecamatan.geojson` dengan *tooltip* saat diarahkan kursor.
* \[ \] *Toggle* `Semua Petugas / Data Saya` dan tabel **Ringkasan Kinerja per Petugas** hanya muncul untuk peran `Admin` / `Kepala Bidang`.
* \[ \] Halaman `/potensi` tampil lebih ringkas tanpa banner besar dan sudah mendukung pencarian teks.
* \[ \] `npm run build` dan `php artisan test` berjalan tanpa error.