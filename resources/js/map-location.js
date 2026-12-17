// Keep the person's position separate from public outage markers.
export function setupMapLocation(element, entry, resetView) {
    const panel = element.closest('.home-map');
    const locate = panel.querySelector('[data-locate]');
    const reset = panel.querySelector('[data-map-reset]');
    const status = document.querySelector('[data-location-feedback]');
    const { map } = entry;
    let position;
    let request = 0;

    function clear() {
        request++;
        entry.locked = false;
        position?.remove();
        position = null;
        locate.disabled = false;
        reset.hidden = true;
        status.textContent = '';
    }

    function fail(message) {
        locate.disabled = false;
        status.textContent = message;
    }

    locate.addEventListener('click', () => {
        if (!navigator.geolocation) {
            fail('Localização indisponível. Procure pelo nome da localidade.');
            return;
        }
        const current = ++request;
        locate.disabled = true;
        status.textContent = 'A procurar a sua posição…';
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            if (request !== current) return;
            clear();
            entry.locked = true;
            reset.hidden = false;
            const point = [coords.latitude, coords.longitude];
            const radius = Math.max(1, Math.round(coords.accuracy));
            const accuracy = window.L.circle(point, {
                radius, color: '#2154bc', weight: 1, fillOpacity: 0.13, interactive: false,
            });
            const dot = window.L.circleMarker(point, {
                radius: 10, color: 'white', weight: 3, fillColor: '#2154bc', fillOpacity: 1,
                interactive: false, className: 'current-location',
            });
            position = window.L.layerGroup([accuracy, dot]).addTo(map);
            map.fitBounds(accuracy.getBounds(), { maxZoom: 15, padding: [45, 45], animate: false });
            status.textContent = 'O ponto azul indica a sua posição. Precisão aproximada de ' +
                radius.toLocaleString('pt-PT') + ' m.';
        }, error => {
            if (current !== request) return;
            fail(error.code === 1
                ? 'O acesso à localização está bloqueado. Permita o acesso nas definições do navegador ou procure pela localidade.'
                : 'Não foi possível obter a sua posição. Tente novamente ou procure pela localidade.');
        }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 });
    });

    reset.addEventListener('click', () => {
        clear();
        resetView();
        locate.focus({ preventScroll: true });
    });
    document.querySelector('[data-zone]').addEventListener('input', clear);
    window.addEventListener('pagehide', clear);
}
