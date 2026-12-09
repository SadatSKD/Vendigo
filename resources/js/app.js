import './bootstrap';

import Alpine from 'alpinejs';
import { setOptions, importLibrary } from '@googlemaps/js-api-loader';

window.Alpine = Alpine;

Alpine.start();

const machineDashboard = document.querySelector('[data-machine-dashboard]');

if (machineDashboard) {
    const refreshMs = Number(machineDashboard.dataset.refreshMs) || 60000;
    const loadedAt = Date.now();

    // Recalculate machine statuses on the server after a minute. Keep the current filter in the URL.
    const refreshWhenVisible = () => {
        if (document.visibilityState === 'visible' && Date.now() - loadedAt >= refreshMs) {
            window.location.reload();
        }
    };

    window.setInterval(refreshWhenVisible, refreshMs);
    document.addEventListener('visibilitychange', refreshWhenVisible);
}

const stopForm = document.querySelector('[data-stop-form]');

if (stopForm) {
    const lines = [...stopForm.querySelectorAll('[data-stop-line]')];
    const completeButton = stopForm.querySelector('[data-complete-button]');
    const status = stopForm.querySelector('[data-checklist-status]');

    // The server repeats this validation; this hint makes the phone workflow clearer.
    const refreshChecklist = () => {
        const checked = lines.filter((line) => line.querySelector('[data-stop-check]').checked).length;
        const ready = lines.length > 0 && lines.every((line) => {
            const quantity = line.querySelector('[data-stop-quantity]').value;
            const reason = line.querySelector('[data-stop-reason]').value.trim();
            return line.querySelector('[data-stop-check]').checked
                && quantity !== '' && Number(quantity) >= 0
                && (Number(quantity) !== 0 || reason !== '');
        });
        completeButton.disabled = !ready;
        status.textContent = ready
            ? `All ${checked} items reviewed. Ready to complete the stop.`
            : `${checked} of ${lines.length} items reviewed. Enter a reason for any zero-unit item.`;
    };

    stopForm.addEventListener('input', refreshChecklist);
    stopForm.addEventListener('change', refreshChecklist);
    stopForm.addEventListener('submit', (event) => {
        if (event.submitter === completeButton) {
            const units = lines.reduce((total, line) => total + Number(line.querySelector('[data-stop-quantity]').value || 0), 0);
            if (!window.confirm(`Complete this stop and add ${units} units to machine stock?`)) event.preventDefault();
        }
    });
    refreshChecklist();
}

const routeEstimate = document.querySelector('[data-route-estimate]');

if (routeEstimate) {
    const button = routeEstimate.querySelector('[data-route-button]');
    const address = routeEstimate.querySelector('[data-origin-address]');
    const result = routeEstimate.querySelector('[data-route-result]');
    const mapPanel = routeEstimate.querySelector('[data-route-map]');
    const mapStatus = mapPanel?.querySelector('[data-route-map-status]');
    let routeMap;
    let routeLine;
    let startMarker;
    let destinationMarker;
    let mapLibraries;

    const showRouteMap = async (encodedPolyline) => {
        mapPanel.classList.remove('hidden');
        mapPanel.open = true;
        mapStatus.textContent = 'Loading route map…';

        try {
            // Loading the browser map happens only after a worker asks for a route.
            if (!mapLibraries) {
                setOptions({ key: mapPanel.dataset.mapKey, v: 'weekly' });
                mapLibraries = Promise.all([
                    importLibrary('maps'),
                    importLibrary('geometry'),
                    importLibrary('marker'),
                    importLibrary('core'),
                ]);
            }
            const [{ Map, Polyline }, { encoding }, { AdvancedMarkerElement, PinElement }, { LatLngBounds }] = await mapLibraries;
            const path = encoding.decodePath(encodedPolyline);
            if (path.length < 2) throw new Error('The route did not contain enough map points.');

            if (!routeMap) {
                routeMap = new Map(mapPanel.querySelector('[data-route-map-canvas]'), {
                    center: path[0],
                    zoom: 12,
                    mapId: 'DEMO_MAP_ID',
                    disableDefaultUI: true,
                    zoomControl: true,
                    gestureHandling: 'cooperative',
                });
                routeLine = new Polyline({ map: routeMap, strokeColor: '#c6ff00', strokeOpacity: 1, strokeWeight: 5 });
                const startPin = new PinElement({ background: '#13b8a6', borderColor: '#123c39', glyphColor: '#123c39' });
                const endPin = new PinElement({ background: '#c6ff00', borderColor: '#1b2613', glyphColor: '#1b2613' });
                startMarker = new AdvancedMarkerElement({ map: routeMap, title: 'Route start', content: startPin.element });
                destinationMarker = new AdvancedMarkerElement({ map: routeMap, title: 'Machine destination', content: endPin.element });
            }

            routeLine.setPath(path);
            startMarker.position = path[0];
            destinationMarker.position = path[path.length - 1];
            const bounds = new LatLngBounds();
            path.forEach((point) => bounds.extend(point));
            routeMap.fitBounds(bounds, 28);
            mapStatus.textContent = 'Route preview only. Use Navigate for live turn-by-turn directions.';
        } catch (error) {
            mapPanel.classList.add('hidden');
            mapStatus.textContent = 'The map could not load.';
            result.textContent += ' Map preview is unavailable; use Navigate.';
        }
    };

    button.addEventListener('click', async () => {
        button.disabled = true;
        result.textContent = 'Checking the driving route…';
        mapPanel?.classList.add('hidden');
        try {
            let origin;
            if (address.value.trim()) {
                origin = { origin_address: address.value.trim() };
            } else {
                if (!navigator.geolocation) throw new Error('Location is unavailable. Type a starting address or use Navigate.');
                const position = await new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(resolve, reject, { timeout: 10000, maximumAge: 60000 }));
                origin = { latitude: position.coords.latitude, longitude: position.coords.longitude };
            }
            const response = await fetch(routeEstimate.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': routeEstimate.dataset.token },
                body: JSON.stringify(origin),
            });
            if (!response.ok) throw new Error('Travel time is unavailable. Use Navigate to open Google Maps.');
            const route = await response.json();
            result.textContent = `About ${route.distance_km} km · ${route.duration_minutes} min driving. Check live traffic in Google Maps.`;
            if (mapPanel && route.encoded_polyline) {
                await showRouteMap(route.encoded_polyline);
            } else {
                result.textContent += ' Map preview is unavailable; use Navigate.';
            }
        } catch (error) {
            result.textContent = error.code === 1
                ? 'Location permission was denied. Type a starting address or use Navigate.'
                : (error.message || 'Travel time is unavailable. Use Navigate.');
        } finally {
            button.disabled = false;
        }
    });
}

const machineMap = document.querySelector('[data-machine-map]');

if (machineMap) {
    const canvas = machineMap.querySelector('[data-map-canvas]');
    const loading = machineMap.querySelector('[data-map-loading]');
    const status = document.querySelector('[data-map-status]');
    const locationForm = document.querySelector('[data-machine-location-form]');
    const latitudeInput = locationForm?.querySelector('[name="latitude"]');
    const longitudeInput = locationForm?.querySelector('[name="longitude"]');

    const showMap = async () => {
        try {
            // Google only loads when the preview enters the screen, preserving demo quota.
            setOptions({ key: machineMap.dataset.mapKey, v: 'weekly' });
            const [{ Map }, { AdvancedMarkerElement, PinElement }] = await Promise.all([
                importLibrary('maps'),
                importLibrary('marker'),
            ]);

            const storedLatitude = Number(machineMap.dataset.latitude);
            const storedLongitude = Number(machineMap.dataset.longitude);
            const hasPin = machineMap.dataset.latitude !== '' && machineMap.dataset.longitude !== ''
                && Number.isFinite(storedLatitude) && Number.isFinite(storedLongitude);
            const inDhaka = /dhaka/i.test(machineMap.dataset.address);
            const overview = inDhaka ? { lat: 23.8103, lng: 90.4125 } : { lat: 23.6850, lng: 90.3563 };
            const center = hasPin ? { lat: storedLatitude, lng: storedLongitude } : overview;

            const map = new Map(canvas, {
                center,
                zoom: hasPin ? 16 : (inDhaka ? 11 : 7),
                mapId: 'DEMO_MAP_ID',
                disableDefaultUI: true,
                zoomControl: true,
                gestureHandling: 'cooperative',
                clickableIcons: false,
            });
            let marker;
            const placeMarker = (position) => {
                if (marker) {
                    marker.position = position;
                } else {
                    const pin = new PinElement({ background: '#c6ff00', borderColor: '#1b2613', glyphColor: '#1b2613' });
                    marker = new AdvancedMarkerElement({ map, position, title: machineMap.dataset.machineName, content: pin.element });
                }
            };
            if (hasPin) placeMarker(center);

            // Managers choose a provisional pin; the existing Save destination form commits it.
            if (locationForm) {
                map.addListener('click', (event) => {
                    if (!event.latLng) return;
                    const position = { lat: event.latLng.lat(), lng: event.latLng.lng() };
                    latitudeInput.value = position.lat.toFixed(7);
                    longitudeInput.value = position.lng.toFixed(7);
                    placeMarker(position);
                    status.textContent = machineMap.dataset.mapSelectedMessage
                        || 'Pin selected but not saved. Check the entrance and select Save destination.';
                });
            }
            loading.remove();
        } catch (error) {
            loading.textContent = 'Map preview is unavailable. Use Navigate to open Google Maps.';
            status.textContent = 'The map could not load. Navigation remains available.';
        }
    };

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            if (!entries.some((entry) => entry.isIntersecting)) return;
            observer.disconnect();
            void showMap();
        }, { rootMargin: '250px' });
        observer.observe(machineMap);
    } else {
        void showMap();
    }
}
