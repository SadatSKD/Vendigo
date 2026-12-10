import { setOptions, importLibrary } from '@googlemaps/js-api-loader';

// Shared by machine creation, editing, and the detail preview.
export function initMachineLocationPicker() {
    const machineMap = document.querySelector('[data-machine-map]');

    if (machineMap) {
        const canvas = machineMap.querySelector('[data-map-canvas]');
        const loading = machineMap.querySelector('[data-map-loading]');
        const status = document.querySelector('[data-map-status]');
        const locationForm = document.querySelector('[data-machine-location-form]');
        const latitudeInput = locationForm?.querySelector('[name="latitude"]');
        const longitudeInput = locationForm?.querySelector('[name="longitude"]');
        const clearPinButton = locationForm?.querySelector('[data-clear-machine-pin]');
        const addressInput = locationForm?.querySelector('[name="location"]');
        let removeMarker = () => {};

        // Text entry still works if Google Maps cannot load.
        clearPinButton?.addEventListener('click', () => {
            latitudeInput.value = '';
            longitudeInput.value = '';
            const clearChoice = locationForm.querySelector('[name="pin_decision"][value="clear"]');
            if (clearChoice) clearChoice.checked = true;
            removeMarker();
            status.textContent = 'Pin cleared in this form. Save to use the written address.';
        });
        addressInput?.addEventListener('input', () => {
            if (locationForm.querySelector('[name="pin_decision"]')) {
                status.textContent = 'Address changed. Choose whether to keep, move, or clear the saved pin before saving.';
            }
        });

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
                removeMarker = () => { if (marker) { marker.map = null; marker = null; } };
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
                        const moveChoice = locationForm.querySelector('[name="pin_decision"][value="move"]');
                        if (moveChoice) moveChoice.checked = true;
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

    if (!machineMap) {
        const form = document.querySelector('[data-machine-location-form]');
        form?.querySelector('[data-clear-machine-pin]')?.addEventListener('click', () => {
            form.querySelector('[name="latitude"]').value = '';
            form.querySelector('[name="longitude"]').value = '';
            const clearChoice = form.querySelector('[name="pin_decision"][value="clear"]');
            if (clearChoice) clearChoice.checked = true;
        });
    }

}
