import test from 'node:test';
import assert from 'node:assert/strict';
import { setupMapLocation } from '../../resources/js/map-location.js';

function fixture() {
    const locate = new EventTarget();
    locate.focus = () => {};
    const reset = new EventTarget();
    reset.hidden = true;
    const search = new EventTarget();
    const status = {};
    let request;
    let bounds;
    let removed = false;
    const panel = { querySelector: key => key === '[data-locate]' ? locate : reset };
    const entry = { map: { fitBounds: value => { bounds = value; } } };
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: {
        geolocation: { getCurrentPosition(success, fail) { request = { success, fail }; } },
    } });
    globalThis.document = { querySelector: key => key === '[data-zone]' ? search : status };
    globalThis.window = Object.assign(new EventTarget(), { L: {
        circle: (point, { radius }) => ({ getBounds: () => ({ point, radius }) }),
        circleMarker: () => ({}),
        layerGroup: () => ({ addTo: () => ({ remove() { removed = true; } }) }),
    } });
    setupMapLocation({ closest: () => panel }, entry, () => { bounds = null; });
    locate.dispatchEvent(new Event('click'));
    return { locate, reset, search, request, status, entry, bounds: () => bounds, removed: () => removed };
}

const position = { coords: { latitude: 41.15, longitude: -8.61, accuracy: 55 } };

test('centres the map on the accuracy circle and clears the private marker on reset', () => {
    const f = fixture();
    assert.equal(f.locate.disabled, true);
    f.request.success(position);
    assert.deepEqual(f.bounds(), { point: [41.15, -8.61], radius: 55 });
    assert.equal(f.entry.locked, true);
    assert.match(f.status.textContent, /55 m/);
    f.reset.dispatchEvent(new Event('click'));
    assert.equal(f.removed(), true);
    assert.equal(f.entry.locked, false);
    assert.equal(f.bounds(), null);
});

test('a late GPS response cannot override a new locality search', () => {
    const f = fixture();
    f.search.dispatchEvent(new Event('input'));
    f.request.success(position);
    assert.equal(f.bounds(), undefined);
    assert.equal(f.locate.disabled, false);
});

test('permission denial leaves the button available for retry', () => {
    const f = fixture();
    f.request.fail({ code: 1 });
    assert.match(f.status.textContent, /bloqueado/);
    assert.equal(f.locate.disabled, false);
    assert.equal(f.bounds(), undefined);
});
