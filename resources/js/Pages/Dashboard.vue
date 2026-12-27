<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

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
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? {});
const firstName = computed(() => String(user.value.name || 'Petugas').trim().split(/\s+/)[0] || 'Petugas');
const filterForm = ref({
    periode: props.filters.periode || 'semua',
    kecamatan: props.filters.kecamatan || '',
    segmen: props.filters.segmen || '',
    scope: props.filters.scope || (props.canViewAll ? 'all' : 'mine'),
});
const activityTab = ref('input');

function applyFilters() {
    router.get('/dashboard', filterForm.value, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function resetFilters() {
    filterForm.value = {
        periode: 'semua',
        kecamatan: '',
        segmen: '',
        scope: props.canViewAll ? 'all' : 'mine',
    };
    applyFilters();
}

function formatRp(value) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(value || 0));
}

function formatNum(value) {
    return new Intl.NumberFormat('id-ID').format(Number(value || 0));
}

function formatDate(value) {
    if (!value) return '-';
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
}

const statusColors = {
    'Belum dihubungi': '#F59E0B',
    'Sudah dihubungi': '#05ADDC',
    'Jadi peserta': '#087A43',
    'Ditolak': '#DC2626',
};
const totalStatus = computed(() => props.statusDistribution.reduce((sum, item) => sum + Number(item.total || 0), 0));
const maxSegmen = computed(() => Math.max(1, ...props.segmenDistribution.map((item) => Number(item.total || 0))));
const maxProgram = computed(() => Math.max(1, ...props.programDistribution.map((item) => Number(item.total || 0))));
const maxKecamatan = computed(() => Math.max(1, ...props.kecamatanStats.map((item) => Number(item.total || 0))));
const trendMax = computed(() => {
    const values = props.monthlyTrend.flatMap((item) => [item.input, item.sp1]);
    return Math.max(1, ...values);
});

function trendX(index) {
    const left = 34;
    const right = 16;
    const width = 520 - left - right;
    const count = Math.max(1, props.monthlyTrend.length - 1);
    return left + (index / count) * width;
}

function trendY(value) {
    const top = 18;
    const bottom = 32;
    const height = 190 - top - bottom;
    return top + height - (Number(value || 0) / trendMax.value) * height;
}

const inputLinePoints = computed(() => props.monthlyTrend.map((item, index) => `${trendX(index)},${trendY(item.input)}`).join(' '));
const sp1LinePoints = computed(() => props.monthlyTrend.map((item, index) => `${trendX(index)},${trendY(item.sp1)}`).join(' '));

const mapContainer = ref(null);
let mapInstance = null;
let geoLayer = null;
let cachedGeoJson = null;

const pekanbaruBounds = L.latLngBounds(
    [0.35, 101.25],
    [0.75, 101.68],
);

function sanitizePekanbaruGeoJson(geoJson) {
    const minLongitude = 101.25;
    const maxLongitude = 101.68;
    const minLatitude = 0.35;
    const maxLatitude = 0.75;

    function filterPositions(coordinates) {
        if (
            coordinates.length >= 2
            && typeof coordinates[0] === 'number'
            && typeof coordinates[1] === 'number'
        ) {
            const [longitude, latitude] = coordinates;
            return longitude >= minLongitude
                && longitude <= maxLongitude
                && latitude >= minLatitude
                && latitude <= maxLatitude
                ? coordinates
                : null;
        }

        const filtered = coordinates
            .map((item) => filterPositions(item))
            .filter((item) => item !== null);

        return filtered;
    }

    const features = geoJson.features
        .map((feature) => ({
            ...feature,
            geometry: feature.geometry
                ? {
                    ...feature.geometry,
                    coordinates: filterPositions(feature.geometry.coordinates),
                }
                : null,
        }))
        .filter((feature) => feature.geometry?.coordinates?.length > 0);

    return { ...geoJson, features };
}

function normalizeName(value) {
    return String(value || '')
        .toLowerCase()
        .replace(/^kec(amatan)?\.?\s+/i, '')
        .replace(/[^a-z0-9]/g, '');
}

function districtName(feature) {
    const properties = feature?.properties || {};
    return properties.kecamatan || properties.nama_kecamatan || properties.WADMKC || properties.NAMOBJ || properties.name || 'Tidak diketahui';
}

const districtLookup = computed(() => {
    const lookup = new Map();
    props.kecamatanStats.forEach((item) => lookup.set(normalizeName(item.kecamatan), item));
    return lookup;
});

function choroplethColor(count) {
    if (count <= 0) return '#E2EFE9';
    const ratio = count / maxKecamatan.value;
    if (ratio >= 0.75) return '#087A43';
    if (ratio >= 0.5) return '#1E9B56';
    if (ratio >= 0.25) return '#3AB44A';
    return '#8ED6A6';
}

function renderChoropleth() {
    if (!mapInstance || !cachedGeoJson) return;
    if (geoLayer) mapInstance.removeLayer(geoLayer);

    geoLayer = L.geoJSON(cachedGeoJson, {
        style(feature) {
            const stat = districtLookup.value.get(normalizeName(districtName(feature)));
            return {
                fillColor: choroplethColor(stat?.total || 0),
                weight: 1,
                opacity: 1,
                color: '#12342A',
                fillOpacity: 0.82,
            };
        },
        onEachFeature(feature, layer) {
            const name = districtName(feature);
            const stat = districtLookup.value.get(normalizeName(name));
            layer.bindTooltip(
                `<strong>${name}</strong><br>Potensi: ${stat?.total || 0}<br>TK: ${formatNum(stat?.tk || 0)}<br>Iuran: ${formatRp(stat?.iuran || 0)}`,
                { sticky: true },
            );
            layer.on({
                mouseover(event) {
                    event.target.setStyle({ weight: 2, color: '#05ADDC' });
                },
                mouseout(event) {
                    geoLayer?.resetStyle(event.target);
                },
            });
        },
    }).addTo(mapInstance);

    const bounds = geoLayer.getBounds();
    if (bounds.isValid()) {
        mapInstance.fitBounds(bounds, { padding: [12, 12], maxZoom: 12 });
    } else {
        mapInstance.fitBounds(pekanbaruBounds, { padding: [12, 12], maxZoom: 12 });
    }
}

onMounted(async () => {
    if (!mapContainer.value) return;
    mapInstance = L.map(mapContainer.value, {
        zoomControl: false,
        attributionControl: false,
        scrollWheelZoom: false,
        dragging: false,
        doubleClickZoom: false,
        minZoom: 10,
        maxZoom: 14,
        maxBounds: pekanbaruBounds.pad(0.15),
        maxBoundsViscosity: 1,
    }).setView([0.5071, 101.4478], 12);
    mapInstance.fitBounds(pekanbaruBounds, { padding: [12, 12], maxZoom: 12 });
    setTimeout(() => mapInstance?.invalidateSize(), 150);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; OpenStreetMap',
    }).addTo(mapInstance);

    try {
        const response = await fetch('/geojson/pekanbaru_kecamatan.geojson');
        if (response.ok) {
            cachedGeoJson = sanitizePekanbaruGeoJson(await response.json());
            renderChoropleth();
        }
    } catch {
        cachedGeoJson = null;
    }
});

watch(() => props.kecamatanStats, renderChoropleth, { deep: true });

onBeforeUnmount(() => {
    if (mapInstance) {
        mapInstance.remove();
        mapInstance = null;
    }
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="space-y-5">
            <section class="relative overflow-hidden rounded-[1.25rem] bg-[#087A43] px-5 py-5 text-white sm:px-7">
                <div class="relative z-10 flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs font-bold text-emerald-100">{{ user.role || 'Bidang KSI' }} | {{ user.cabang || 'Kota Pekanbaru' }}</p>
                        <h1 class="mt-2 text-2xl font-extrabold tracking-tight sm:text-3xl">Selamat datang, {{ firstName }}.</h1>
                        <p class="mt-2 text-sm text-emerald-50">Pantau potensi, tindak lanjut, dan SP1 dalam satu tampilan.</p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <div class="min-w-32 rounded-xl border border-white/20 bg-white/10 px-4 py-3">
                            <p class="text-xs text-emerald-100">Total Potensi</p>
                            <p class="mt-1 text-2xl font-extrabold">{{ formatNum(kpi.total_potensi) }}</p>
                        </div>
                        <div class="min-w-32 rounded-xl border border-white/20 bg-white/10 px-4 py-3">
                            <p class="text-xs text-emerald-100">Estimasi TK</p>
                            <p class="mt-1 text-2xl font-extrabold">{{ formatNum(kpi.total_tk) }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="rounded-[1.25rem] border border-slate-200 bg-white p-4">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1fr_1fr_auto_auto]">
                    <select v-model="filterForm.periode" @change="applyFilters" class="app-input" aria-label="Periode">
                        <option value="semua">Semua periode</option>
                        <option value="bulan_ini">Bulan ini</option>
                        <option value="3_bulan">3 bulan terakhir</option>
                        <option value="tahun_ini">Tahun ini</option>
                    </select>
                    <select v-model="filterForm.kecamatan" @change="applyFilters" class="app-input" aria-label="Kecamatan">
                        <option value="">Semua kecamatan</option>
                        <option v-for="name in kecamatanOptions" :key="name" :value="name">{{ name }}</option>
                    </select>
                    <select v-model="filterForm.segmen" @change="applyFilters" class="app-input" aria-label="Segmen">
                        <option value="">Semua segmen</option>
                        <option value="PU">PU</option>
                        <option value="BPU">BPU</option>
                        <option value="Jakon">Jakon</option>
                    </select>
                    <div v-if="canViewAll" class="flex rounded-xl border border-slate-200 bg-slate-50 p-1">
                        <button type="button" class="min-h-11 flex-1 rounded-lg px-3 text-xs font-bold" :class="filterForm.scope === 'all' ? 'bg-[#087A43] text-white' : 'text-slate-600'" @click="filterForm.scope = 'all'; applyFilters()">Semua Petugas</button>
                        <button type="button" class="min-h-11 flex-1 rounded-lg px-3 text-xs font-bold" :class="filterForm.scope === 'mine' ? 'bg-[#087A43] text-white' : 'text-slate-600'" @click="filterForm.scope = 'mine'; applyFilters()">Data Saya</button>
                    </div>
                    <button v-else type="button" class="min-h-11 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-600" @click="resetFilters">Reset Filter</button>
                    <Link href="/potensi/create" class="min-h-11 inline-flex items-center justify-center rounded-xl bg-[#087A43] px-4 text-sm font-bold text-white">Tambah Potensi</Link>
                </div>
            </section>

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <p class="text-sm font-medium text-slate-500">Total Potensi Usaha</p>
                    <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ formatNum(kpi.total_potensi) }}</p>
                    <p class="mt-2 text-xs text-slate-500"><strong class="text-[#087A43]">{{ formatNum(kpi.jadi_peserta) }}</strong> sudah jadi peserta</p>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <p class="text-sm font-medium text-slate-500">Estimasi Tenaga Kerja</p>
                    <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ formatNum(kpi.total_tk) }}</p>
                    <p class="mt-2 text-xs text-slate-500">Akumulasi seluruh segmen</p>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <p class="text-sm font-medium text-slate-500">Estimasi Iuran Bulanan</p>
                    <p class="mt-2 text-2xl font-extrabold text-slate-900">{{ formatRp(kpi.total_iuran) }}</p>
                    <p class="mt-2 text-xs text-slate-500">Basis upah {{ formatRp(kpi.total_upah) }}</p>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <div class="flex items-center justify-between"><p class="text-sm font-medium text-slate-500">Rasio Konversi</p><strong class="text-sm text-[#087A43]">{{ kpi.conversion_rate }}%</strong></div>
                    <div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-[#087A43]" :style="{ width: `${Math.min(100, kpi.conversion_rate)}%` }" /></div>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <p class="text-sm font-medium text-slate-500">Progres Cetak SP1</p>
                    <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ kpi.sp1_rate }}%</p>
                    <p class="mt-2 text-xs text-slate-500">{{ formatNum(kpi.sp1_belum) }} usaha belum dicetak</p>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <p class="text-sm font-medium text-slate-500">Perlu Koordinat atau Kecamatan</p>
                    <p class="mt-2 text-3xl font-extrabold" :class="kpi.tanpa_koordinat > 0 ? 'text-amber-600' : 'text-slate-900'">{{ formatNum(kpi.tanpa_koordinat) }}</p>
                    <p class="mt-2 text-xs text-slate-500">Data yang belum lengkap untuk peta</p>
                </article>
            </section>

            <section class="grid grid-cols-1 gap-5 xl:grid-cols-12">
                <div class="space-y-5 xl:col-span-5">
                    <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                        <h2 class="font-bold text-slate-900">Status Tindak Lanjut</h2>
                        <div v-if="totalStatus === 0" class="py-8 text-center text-sm text-slate-500">Belum ada data status.</div>
                        <div v-else class="mt-5 space-y-3">
                            <div v-for="item in statusDistribution" :key="item.label">
                                <div class="mb-1 flex justify-between text-xs"><span class="text-slate-600">{{ item.label }}</span><strong>{{ item.total }}</strong></div>
                                <div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full" :style="{ width: `${totalStatus ? (item.total / totalStatus) * 100 : 0}%`, backgroundColor: statusColors[item.label] }" /></div>
                            </div>
                        </div>
                    </article>
                    <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                        <h2 class="font-bold text-slate-900">Komposisi Segmen</h2>
                        <div class="mt-5 space-y-4">
                            <div v-for="item in segmenDistribution" :key="item.label">
                                <div class="mb-1 flex justify-between text-xs"><strong>{{ item.label }}</strong><span>{{ item.total }} usaha</span></div>
                                <div class="h-3 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-[#087A43]" :style="{ width: `${(item.total / maxSegmen) * 100}%` }" /></div>
                            </div>
                        </div>
                    </article>
                </div>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5 xl:col-span-7">
                    <div class="flex items-center justify-between"><h2 class="font-bold text-slate-900">Sebaran Kecamatan</h2><span class="text-xs text-slate-500">{{ kecamatanStats.length }} kecamatan</span></div>
                    <div ref="mapContainer" class="mt-4 h-80 w-full overflow-hidden rounded-xl border border-slate-200" aria-label="Peta sebaran potensi per kecamatan" />
                </article>
            </section>

            <section class="grid grid-cols-1 gap-5 lg:grid-cols-3">
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <h2 class="font-bold text-slate-900">Tren 6 Bulan</h2>
                    <svg viewBox="0 0 520 190" class="mt-4 h-48 w-full" role="img" aria-label="Grafik tren input potensi dan cetak SP1">
                        <polyline :points="inputLinePoints" fill="none" stroke="#087A43" stroke-width="3" />
                        <polyline :points="sp1LinePoints" fill="none" stroke="#05ADDC" stroke-width="3" stroke-dasharray="7 5" />
                        <g v-for="(item, index) in monthlyTrend" :key="item.key">
                            <text :x="trendX(index)" y="184" text-anchor="middle" class="fill-slate-500 text-[9px]">{{ item.label }}</text>
                        </g>
                    </svg>
                    <div class="flex gap-4 text-xs"><span class="text-[#087A43]">Input</span><span class="text-[#05ADDC]">SP1</span></div>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <h2 class="font-bold text-slate-900">Peringkat Kecamatan</h2>
                    <div v-if="kecamatanStats.length === 0" class="py-8 text-center text-sm text-slate-500">Belum ada data kecamatan.</div>
                    <div v-else class="mt-4 space-y-3">
                        <div v-for="(item, index) in kecamatanStats.slice(0, 8)" :key="item.kecamatan">
                            <div class="mb-1 flex items-center gap-2 text-xs"><span class="w-5 text-slate-400">{{ index + 1 }}</span><span class="flex-1 truncate font-semibold">{{ item.kecamatan }}</span><strong>{{ item.total }}</strong></div>
                            <div class="ml-7 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-[#05ADDC]" :style="{ width: `${(item.total / maxKecamatan) * 100}%` }" /></div>
                        </div>
                    </div>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <h2 class="font-bold text-slate-900">Sebaran Program</h2>
                    <div class="mt-5 space-y-4">
                        <div v-for="item in programDistribution" :key="item.label">
                            <div class="mb-1 flex justify-between text-xs"><strong>{{ item.label }}</strong><span>{{ item.total }}</span></div>
                            <div class="h-3 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-[#087A43]" :style="{ width: `${(item.total / maxProgram) * 100}%` }" /></div>
                        </div>
                    </div>
                </article>
            </section>

            <section class="grid grid-cols-1 gap-5 xl:grid-cols-2">
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <div class="flex items-center justify-between"><h2 class="font-bold text-slate-900">Potensi Prioritas</h2><Link href="/potensi" class="text-sm font-bold text-[#087A43]">Lihat semua</Link></div>
                    <div v-if="topPrioritas.length === 0" class="py-8 text-center text-sm text-slate-500">Tidak ada potensi prioritas.</div>
                    <ul v-else class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in topPrioritas" :key="item.id" class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0"><Link :href="`/potensi/${item.id}`" class="block truncate font-semibold text-slate-800 hover:text-[#087A43]">{{ item.nama_usaha }}</Link><p class="mt-1 text-xs text-slate-500">{{ item.kecamatan || '-' }} | {{ item.segmen }}</p></div>
                            <strong class="shrink-0 text-sm text-[#087A43]">{{ formatRp(item.estimasi_iuran) }}</strong>
                        </li>
                    </ul>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <h2 class="font-bold text-slate-900">Antrean Cetak SP1</h2>
                    <div v-if="antreanSp1.length === 0" class="py-8 text-center text-sm text-slate-500">Tidak ada antrean SP1.</div>
                    <ul v-else class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in antreanSp1" :key="item.id" class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0"><Link :href="`/potensi/${item.id}/sp1`" class="block truncate font-semibold text-slate-800 hover:text-[#087A43]">{{ item.nama_usaha }}</Link><p class="mt-1 text-xs text-slate-500">{{ item.kecamatan || '-' }} | {{ item.segmen }}</p></div>
                            <strong class="shrink-0 text-sm text-slate-700">{{ formatRp(item.estimasi_iuran) }}</strong>
                        </li>
                    </ul>
                </article>
            </section>

            <section class="grid grid-cols-1 gap-5 xl:grid-cols-2">
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <h2 class="font-bold text-slate-900">Data Perlu Dilengkapi</h2>
                    <div v-if="perluDilengkapi.length === 0" class="py-8 text-center text-sm text-slate-500">Semua data utama sudah lengkap.</div>
                    <ul v-else class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in perluDilengkapi" :key="item.id" class="flex items-center justify-between gap-3 py-3">
                            <Link :href="`/potensi/${item.id}/edit`" class="truncate font-semibold text-slate-800 hover:text-[#087A43]">{{ item.nama_usaha }}</Link>
                            <span class="text-xs text-amber-700">Lengkapi data</span>
                        </li>
                    </ul>
                </article>
                <article class="rounded-[1.25rem] border border-slate-200 bg-white p-5">
                    <div class="flex gap-2 border-b border-slate-100">
                        <button type="button" class="min-h-11 border-b-2 px-3 text-sm font-bold" :class="activityTab === 'input' ? 'border-[#087A43] text-[#087A43]' : 'border-transparent text-slate-500'" @click="activityTab = 'input'">Aktivitas Input</button>
                        <button type="button" class="min-h-11 border-b-2 px-3 text-sm font-bold" :class="activityTab === 'sp1' ? 'border-[#087A43] text-[#087A43]' : 'border-transparent text-slate-500'" @click="activityTab = 'sp1'">Cetak SP1</button>
                    </div>
                    <ul v-if="activityTab === 'input'" class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in aktivitasInput" :key="item.id" class="py-3"><p class="font-semibold text-slate-800">{{ item.nama_usaha }}</p><p class="mt-1 text-xs text-slate-500">{{ formatDate(item.tanggal_input) }} | {{ item.status_tindak_lanjut }}</p></li>
                    </ul>
                    <ul v-else class="mt-3 divide-y divide-slate-100">
                        <li v-for="item in aktivitasSp1" :key="item.id" class="py-3"><p class="font-semibold text-slate-800">{{ item.nama_usaha }}</p><p class="mt-1 text-xs text-slate-500">{{ formatDate(item.tanggal_cetak_sp1) }} | {{ item.segmen }}</p></li>
                    </ul>
                </article>
            </section>

            <section v-if="canViewAll" class="overflow-hidden rounded-[1.25rem] border border-slate-200 bg-white">
                <div class="border-b border-slate-100 p-5"><h2 class="font-bold text-slate-900">Ringkasan Kinerja Petugas</h2></div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr><th class="px-5 py-3">Petugas</th><th class="px-5 py-3">Potensi</th><th class="px-5 py-3">Jadi Peserta</th><th class="px-5 py-3">SP1</th><th class="px-5 py-3">Iuran</th></tr></thead>
                        <tbody class="divide-y divide-slate-100"><tr v-for="item in kinerjaPetugas" :key="item.user_id"><td class="px-5 py-3 font-semibold">{{ item.nama_petugas }}</td><td class="px-5 py-3">{{ item.total }}</td><td class="px-5 py-3">{{ item.jadi_peserta }}</td><td class="px-5 py-3">{{ item.sp1_cetak }}</td><td class="px-5 py-3">{{ formatRp(item.total_iuran) }}</td></tr></tbody>
                    </table>
                </div>
            </section>
    </div>
</template>
