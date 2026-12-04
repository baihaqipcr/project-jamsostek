<script setup>
import { Head } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import { HeatLayer } from 'leaflet.heat';
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineOptions({ layout: null });

const mapElement = ref(null);
let map;
let choroplethLayer;
let markerLayer;
let heatLayer;

const filter = ref({
    kecamatan: '',
    segmen: '',
    status: '',
});

const districts = ['Binawidya', 'Bukit Raya', 'Kulim', 'Lima Puluh', 'Marpoyan Damai', 'Payung Sekaki', 'Pekanbaru Kota', 'Rumbai', 'Rumbai Barat', 'Rumbai Timur', 'Sail', 'Senapelan', 'Sukajadi', 'Tenayan Raya', 'Tuah Madani'];

const buildUrl = (path) => {
    const params = new URLSearchParams();
    Object.entries(filter.value).forEach(([key, value]) => {
        if (value) params.set(key, value);
    });
    params.set('scope', 'mine');
    return `${path}?${params.toString()}`;
};

const choroplethColor = (value) => value >= 20 ? '#087a43' : value >= 10 ? '#3ab44a' : value >= 5 ? '#d6e65d' : '#d9edf2';

const loadData = async () => {
    if (!map) return;

    const [geojsonResponse, choroplethResponse] = await Promise.all([
        fetch(buildUrl('/api/potensi/geojson')),
        fetch(buildUrl('/api/potensi/choropleth')),
    ]);
    const geojson = await geojsonResponse.json();
    const choropleth = await choroplethResponse.json();

    if (choroplethLayer) map.removeLayer(choroplethLayer);
    choroplethLayer = L.geoJSON(choropleth, {
        style: (feature) => ({
            color: '#087a43',
            weight: 1,
            fillColor: choroplethColor(feature.properties.jumlah_potensi || 0),
            fillOpacity: 0.55,
        }),
        onEachFeature: (feature, layer) => {
            const properties = feature.properties;
            layer.bindPopup(`<strong>${properties.name}</strong><br>Potensi: ${properties.jumlah_potensi}<br>TK: ${properties.total_tk}<br>Iuran: Rp ${Number(properties.total_iuran).toLocaleString('id-ID')}`);
        },
    }).addTo(map);

    if (markerLayer) map.removeLayer(markerLayer);
    markerLayer = L.markerClusterGroup();
    const heatPoints = [];

    geojson.features.forEach((feature) => {
        const [longitude, latitude] = feature.geometry.coordinates;
        const properties = feature.properties;
        const marker = L.marker([latitude, longitude]);
        marker.bindPopup(`
            <strong>${properties.nama_usaha}</strong><br>
            ${properties.kecamatan || '-'} | ${properties.segmen}<br>
            Status: ${properties.status}<br>
            Estimasi iuran: Rp ${Number(properties.estimasi_iuran).toLocaleString('id-ID')}<br>
            <a href="https://www.google.com/maps/dir/?api=1&destination=${latitude},${longitude}" target="_blank" rel="noopener">Rute Google Maps</a>
        `);
        markerLayer.addLayer(marker);
        heatPoints.push([latitude, longitude, Math.max(1, Number(properties.estimasi_iuran) / 1000000)]);
    });

    map.addLayer(markerLayer);

    if (heatLayer) map.removeLayer(heatLayer);
    heatLayer = new HeatLayer(heatPoints, { radius: 28, blur: 18, maxZoom: 17 }).addTo(map);
};

const locateUser = () => {
    if (!navigator.geolocation) {
        alert('Browser tidak mendukung lokasi pengguna.');
        return;
    }
    navigator.geolocation.getCurrentPosition((position) => {
        const { latitude, longitude } = position.coords;
        map.setView([latitude, longitude], 15);
        L.circle([latitude, longitude], { radius: 3000, color: '#05addc', fillOpacity: 0.08 }).addTo(map);
    }, () => alert('Lokasi pengguna tidak dapat diperoleh.'));
};

onMounted(() => {
    map = L.map(mapElement.value).setView([-0.5100, 101.4478], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);
    loadData();
    setTimeout(() => map.invalidateSize(), 200);
});

onBeforeUnmount(() => map?.remove());
</script>

<template>
    <Head title="Peta Potensi" />
    <div class="relative h-screen w-screen overflow-hidden bg-slate-100">
        <div ref="mapElement" class="h-full w-full" />

        <header class="absolute left-4 right-4 top-4 z-[1000] flex flex-col gap-3 rounded-2xl border border-white/80 bg-white/85 p-3 shadow-xl backdrop-blur-md sm:left-6 sm:right-auto sm:w-[30rem]">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-brand-teal">Web-GIS KSI</p>
                    <h1 class="text-lg font-extrabold text-navy-900">Peta Potensi Pekanbaru</h1>
                </div>
                <a :href="route('potensi.index')" class="min-h-11 rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-white">Daftar</a>
            </div>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                <select v-model="filter.kecamatan" class="app-input" aria-label="Filter Kecamatan" @change="loadData">
                    <option value="">Semua kecamatan</option>
                    <option v-for="district in districts" :key="district" :value="district">{{ district }}</option>
                </select>
                <select v-model="filter.segmen" class="app-input" aria-label="Filter Segmen" @change="loadData">
                    <option value="">Semua segmen</option>
                    <option value="PU">PU</option>
                    <option value="BPU">BPU</option>
                    <option value="Jakon">Jakon</option>
                </select>
                <select v-model="filter.status" class="app-input" aria-label="Filter Status" @change="loadData">
                    <option value="">Semua status</option>
                    <option value="Belum dihubungi">Belum dihubungi</option>
                    <option value="Sudah dihubungi">Sudah dihubungi</option>
                    <option value="Jadi peserta">Jadi peserta</option>
                    <option value="Ditolak">Ditolak</option>
                </select>
            </div>
            <button type="button" class="min-h-11 rounded-xl bg-[#05ADDC] px-4 py-2 text-sm font-bold text-white hover:bg-[#087a43]" @click="locateUser">Lokasi Saya</button>
        </header>
    </div>
</template>
