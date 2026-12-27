<script setup>
import { onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';

const districtPaths = ref([]);
const isMapLoading = ref(true);
const mapLoadFailed = ref(false);

function collectDistrictRings(geoJson) {
    const rings = [];
    const minLongitude = 101.25;
    const maxLongitude = 101.68;
    const minLatitude = 0.35;
    const maxLatitude = 0.75;

    for (const feature of geoJson.features ?? []) {
        const geometry = feature.geometry;
        if (!geometry) continue;

        const polygons = geometry.type === 'Polygon'
            ? [geometry.coordinates]
            : geometry.type === 'MultiPolygon'
                ? geometry.coordinates
                : [];

        for (const polygon of polygons) {
            for (const ring of polygon) {
                const validPoints = ring.filter((point) => {
                    if (!Array.isArray(point) || point.length < 2) return false;

                    const [longitude, latitude] = point;
                    return Number.isFinite(longitude)
                        && Number.isFinite(latitude)
                        && longitude >= minLongitude
                        && longitude <= maxLongitude
                        && latitude >= minLatitude
                        && latitude <= maxLatitude;
                });

                if (validPoints.length >= 3) rings.push(validPoints);
            }
        }
    }

    return rings;
}

function buildDistrictPaths(geoJson, width = 600, height = 600, padding = 28) {
    const rings = collectDistrictRings(geoJson);
    const points = rings.flat();

    if (points.length === 0) return [];

    const longitudes = points.map(([longitude]) => longitude);
    const latitudes = points.map(([, latitude]) => latitude);
    const minLongitude = Math.min(...longitudes);
    const maxLongitude = Math.max(...longitudes);
    const minLatitude = Math.min(...latitudes);
    const maxLatitude = Math.max(...latitudes);

    if (maxLongitude <= minLongitude || maxLatitude <= minLatitude) return [];

    const meanLatitude = ((minLatitude + maxLatitude) / 2) * Math.PI / 180;
    const longitudeScale = Math.cos(meanLatitude);
    const spanX = (maxLongitude - minLongitude) * longitudeScale;
    const spanY = maxLatitude - minLatitude;
    const scale = Math.min(
        (width - padding * 2) / spanX,
        (height - padding * 2) / spanY,
    );
    const offsetX = (width - spanX * scale) / 2;
    const offsetY = (height - spanY * scale) / 2;

    return rings.map((ring) => ring
        .map(([longitude, latitude], index) => {
            const x = offsetX + (longitude - minLongitude) * longitudeScale * scale;
            const y = offsetY + (maxLatitude - latitude) * scale;
            return `${index === 0 ? 'M' : 'L'}${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(' ') + ' Z');
}

onMounted(async () => {
    try {
        const response = await fetch('/geojson/pekanbaru_kecamatan.geojson');
        if (!response.ok) {
            throw new Error(`GeoJSON request failed with status ${response.status}`);
        }

        const geoJson = await response.json();
        districtPaths.value = buildDistrictPaths(geoJson);
        mapLoadFailed.value = districtPaths.value.length === 0;
    } catch (error) {
        console.error('Unable to load the Pekanbaru district map.', error);
        mapLoadFailed.value = true;
    } finally {
        isMapLoading.value = false;
    }
});
</script>

<template>
    <div class="min-h-screen bg-white text-slate-900 lg:grid lg:grid-cols-2">
        <aside class="relative hidden min-h-screen overflow-hidden bg-[#0B3D26] px-10 py-9 text-white lg:flex lg:flex-col lg:justify-between xl:px-14">
            <svg
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 h-full w-full opacity-[0.08]"
                xmlns="http://www.w3.org/2000/svg"
            >
                <defs>
                    <pattern id="pekanbaru-coordinate-grid" width="56" height="56" patternUnits="userSpaceOnUse">
                        <path d="M 56 0 H 0 V 56" fill="none" stroke="#FFFFFF" stroke-width="0.7" />
                    </pattern>
                </defs>
                <rect width="100%" height="100%" fill="url(#pekanbaru-coordinate-grid)" />
            </svg>

            <svg
                v-if="districtPaths.length"
                role="img"
                aria-label="Batas kecamatan Kota Pekanbaru"
                viewBox="0 0 600 600"
                class="pointer-events-none absolute left-1/2 top-[45%] aspect-square w-[min(47vw,42rem)] -translate-x-1/2 -translate-y-1/2"
            >
                <path
                    v-for="(path, index) in districtPaths"
                    :key="index"
                    :d="path"
                    fill="none"
                    stroke="rgba(255, 255, 255, 0.34)"
                    stroke-width="1.1"
                    vector-effect="non-scaling-stroke"
                />
            </svg>

            <p
                v-else-if="isMapLoading"
                role="status"
                aria-live="polite"
                class="pointer-events-none absolute left-1/2 top-[45%] -translate-x-1/2 -translate-y-1/2 text-sm text-emerald-50/80"
            >
                Memuat batas wilayah Pekanbaru…
            </p>
            <p
                v-else-if="mapLoadFailed"
                role="status"
                class="pointer-events-none absolute left-1/2 top-[45%] -translate-x-1/2 -translate-y-1/2 text-sm text-emerald-50/80"
            >
                Peta wilayah tidak dapat ditampilkan.
            </p>

            <Link
                href="/"
                class="relative z-10 inline-flex w-fit rounded-md bg-white px-3 py-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-[#0B3D26]"
            >
                <img
                    src="/img/jamsostek.jpg"
                    alt="BPJS Ketenagakerjaan"
                    class="h-8 w-36 object-cover"
                />
            </Link>

            <div class="relative z-10 max-w-md">
                <h2 class="max-w-sm text-3xl font-semibold leading-tight tracking-tight text-white xl:text-4xl">
                    Pencatatan potensi kepesertaan
                </h2>
                <p class="mt-4 max-w-[38rem] text-sm leading-6 text-emerald-50/85">
                    Ruang kerja Bidang KSI untuk mengelola data potensi dan tindak lanjut di Kota Pekanbaru.
                </p>
            </div>
        </aside>

        <div class="flex min-h-screen flex-col bg-white">
            <header class="border-b border-slate-200 px-6 py-4 lg:hidden">
                <Link
                    href="/"
                    class="inline-flex rounded-md bg-white px-2 py-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-2"
                >
                    <img
                        src="/img/jamsostek.jpg"
                        alt="BPJS Ketenagakerjaan"
                        class="h-8 w-36 object-cover"
                    />
                </Link>
            </header>

            <main class="flex flex-1 items-center justify-center px-6 py-10 sm:px-10 lg:px-12 xl:px-16">
                <div class="w-full max-w-[26rem]">
                    <slot />
                </div>
            </main>

            <footer class="border-t border-slate-100 px-6 py-4 text-center text-xs text-slate-600 lg:border-t-0 lg:px-12 lg:py-6 xl:px-16">
                Sistem internal Bidang KSI · Kota Pekanbaru
            </footer>
        </div>
    </div>
</template>
