@extends('layouts.admin')

@section('title', $location->exists ? 'Ubah Lokasi' : 'Tambah Lokasi')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
     <link rel="stylesheet" href="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.css">
     <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
     <script src="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.js"></script>
     <style>
         #map { width: 100%; min-height: 400px; height: 400px; position: relative; overflow: hidden; }
         #map.leaflet-container { background: #eef2ef; font: 12px/1.5 sans-serif; }
         #map .leaflet-pane, #map .leaflet-control { position: absolute; }
     </style>
@endpush

@section('content')
<x-page-header :title="$location->exists ? $location->name : 'Tambah lokasi absen'" subtitle="Tentukan area tempat karyawan boleh absen." />

<form method="POST"
    action="{{ $location->exists ? route('locations.update', $location) : route('locations.store') }}"
    class="max-w-3xl divide-y divide-line rounded-lg border border-line bg-white"
    x-data="locationForm({
        mode: '{{ old('mode', $location->mode ?? 'point') }}',
        lat: {{ old('lat', $location->lat ?? -6.2) }},
        lng: {{ old('lng', $location->lng ?? 106.8) }},
        radius: {{ old('radius_m', $location->radius_m ?? 100) }},
        polygon: @js(old('polygon_json', $location->polygon_json ?? []))
    })">
    @csrf
    @if ($location->exists) @method('PUT') @endif

    <section class="p-6">
        <x-form-field name="name" label="Nama lokasi" :value="$location->name" />

        <fieldset>
            <legend class="mb-1.5 text-sm font-medium">Batas area</legend>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach (['point' => ['Titik + radius', 'Satu titik dan jarak maksimal dalam meter'], 'polygon' => ['Area poligon', 'Gambar batas area di peta'], 'off' => ['Tanpa batas', 'Absen bisa dari mana saja']] as $value => [$label, $hint])
                    <label class="flex cursor-pointer gap-2.5 rounded-lg border p-3 transition-colors"
                        :class="mode === '{{ $value }}' ? 'border-primary bg-surface' : 'border-line hover:bg-surface'">
                        <input type="radio" name="mode" value="{{ $value }}" x-model="mode" class="mt-0.5 accent-primary">
                        <span>
                            <span class="block text-sm font-medium">{{ $label }}</span>
                            <span class="block text-xs text-muted">{{ $hint }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('mode') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </fieldset>
    </section>

    <section class="p-6" x-show="mode !== 'off'">
        <div x-show="mode === 'point'" class="grid gap-x-4 sm:grid-cols-3">
            <div class="mb-4">
                <label for="lat" class="mb-1.5 block text-sm font-medium">Latitude</label>
                <input id="lat" type="number" step="any" name="lat" autocomplete="off" x-model.number="lat"
                    class="h-10 w-full rounded-lg border border-line px-3 text-sm tabular-nums">
                @error('lat') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
            </div>
            <div class="mb-4">
                <label for="lng" class="mb-1.5 block text-sm font-medium">Longitude</label>
                <input id="lng" type="number" step="any" name="lng" autocomplete="off" x-model.number="lng"
                    class="h-10 w-full rounded-lg border border-line px-3 text-sm tabular-nums">
                @error('lng') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
            </div>
            <div class="mb-4">
                <label for="radius_m" class="mb-1.5 block text-sm font-medium">Radius (meter)</label>
                <input id="radius_m" type="number" name="radius_m" autocomplete="off" x-model.number="radius"
                    class="h-10 w-full rounded-lg border border-line px-3 text-sm tabular-nums">
                @error('radius_m') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
            </div>
        </div>

        <input type="hidden" name="polygon_json" :value="polygonJson">
        <p class="mb-2 text-sm text-muted" x-show="mode === 'point'">Klik peta untuk memindahkan titik, lalu atur radiusnya.</p>
        <p class="mb-2 text-sm text-muted" x-show="mode === 'polygon'">Pakai alat gambar di kiri atas peta untuk membuat batas area, minimal 3 titik.</p>
        @error('polygon_json') <p class="mb-2 text-xs text-status-bad">{{ $message }}</p> @enderror

        <div id="map" class="rounded-lg border border-line"></div>
    </section>

    <div class="flex gap-2 p-6">
        <button type="submit" class="btn btn-primary">{{ $location->exists ? 'Simpan perubahan' : 'Tambah lokasi' }}</button>
        <a href="{{ route('locations.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>
@endsection

@push('scripts')
     <script>
        function locationForm(config) {
            const haversine = (a, b) => {
                const rad = value => value * Math.PI / 180;
                const dLat = rad(b[0] - a[0]);
                const dLng = rad(b[1] - a[1]);
                const h = Math.sin(dLat / 2) ** 2
                    + Math.cos(rad(a[0])) * Math.cos(rad(b[0])) * Math.sin(dLng / 2) ** 2;

                return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(h)));
            };

            return {
                mode: config.mode,
                lat: config.lat,
                lng: config.lng,
                radius: config.radius,
                polygon: config.polygon,
                get polygonJson() { return JSON.stringify(this.polygon || []); },
                applyPolygon(points) {
                    if (!Array.isArray(points) || points.length < 3) return;
                    const lat = points.reduce((sum, p) => sum + Number(p[0]), 0) / points.length;
                    const lng = points.reduce((sum, p) => sum + Number(p[1]), 0) / points.length;
                    const center = [lat, lng];
                    const radius = Math.ceil(Math.max(...points.map(p => haversine(center, [Number(p[0]), Number(p[1])]))));

                    this.polygon = points;
                    this.lat = +lat.toFixed(6);
                    this.lng = +lng.toFixed(6);
                    this.radius = Math.max(1, radius);
                },
                init() {
                     const self = this;
                     if (typeof L === 'undefined') {
                         if (!document.getElementById('map').dataset.waiting) {
                             document.getElementById('map').dataset.waiting = 'true';
                             setTimeout(() => this.init(), 1000);
                         }
                         return;
                     }
                     const mapElement = document.getElementById('map');
                     if (!mapElement || mapElement.dataset.initialized === 'true') return;
                     mapElement.dataset.initialized = 'true';
                     const map = L.map(mapElement).setView([this.lat, this.lng], 13);
                     L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                         attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a>',
                         maxZoom: 19,
                         crossOrigin: true
                     }).addTo(map);
                     setTimeout(() => map.invalidateSize(), 150);

                    let marker = null;
                    let circle = null;
                    const drawLayer = new L.FeatureGroup().addTo(map);
                    const drawControl = new L.Control.Draw({
                        edit: { featureGroup: drawLayer },
                        draw: { polygon: {}, marker: false, polyline: false, circle: false, rectangle: false, circlemarker: false }
                    });
                    map.addControl(drawControl);

                    function redrawPoint() {
                        if (marker) map.removeLayer(marker);
                        if (circle) map.removeLayer(circle);
                        marker = null;
                        circle = null;
                        if (self.mode !== 'point') return;
                        marker = L.marker([self.lat, self.lng]).addTo(map);
                        circle = L.circle([self.lat, self.lng], { radius: self.radius }).addTo(map);
                    }

                    if (self.mode === 'point') redrawPoint();
                    map.on('click', e => {
                        if (self.mode !== 'point') return;
                        self.lat = +e.latlng.lat.toFixed(6);
                        self.lng = +e.latlng.lng.toFixed(6);
                    });

                    this.$watch('mode', (m) => {
                        if (m === 'point') { drawLayer.clearLayers(); redrawPoint(); }
                        if (m !== 'point') { if (marker) map.removeLayer(marker); if (circle) map.removeLayer(circle); }
                        setTimeout(() => map.invalidateSize(), 100);
                    });
                    this.$watch('lat', redrawPoint);
                    this.$watch('lng', redrawPoint);
                    this.$watch('radius', redrawPoint);

                    const syncPolygon = layer => {
                        self.applyPolygon(layer.getLatLngs()[0].map(p => [+p.lat.toFixed(6), +p.lng.toFixed(6)]));
                    };

                    map.on(L.Draw.Event.CREATED, e => {
                        drawLayer.clearLayers();
                        drawLayer.addLayer(e.layer);
                        syncPolygon(e.layer);
                    });
                    map.on(L.Draw.Event.EDITED, e => {
                        e.layers.eachLayer(syncPolygon);
                    });

                    if (self.mode === 'polygon' && self.polygon.length >= 3) {
                        self.applyPolygon(self.polygon);
                        const poly = L.polygon(self.polygon.map(p => [p[0], p[1]])).addTo(drawLayer);
                        map.fitBounds(poly.getBounds());
                    }
                }
            }
        }
    </script>
@endpush
