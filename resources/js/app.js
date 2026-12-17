import { setupMapLocation } from './map-location';
import municipalities from './concelhos.json';
import { createOutbox } from './outbox';
import 'leaflet';
import 'leaflet.markercluster';

const ONE_DAY_MS = 24 * 60 * 60 * 1000;
const DEFAULT_CENTER = { lat: 39.5, lng: -8.0 };

const ICONS = {
    power: '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
    water: '<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"/>',
    pin: '<path d="M20 10c0 4.99-5.54 10.19-7.4 11.8a1 1 0 0 1-1.2 0C9.54 20.19 4 14.99 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
    check: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    alert: '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
};

const icon = (name, size = 18) => {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('width', size);
    svg.setAttribute('height', size);
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML = ICONS[name] ?? '';
    return svg;
};

const OUTAGE_META = {
    power: {
        label: 'Eletricidade',
        pill: 'pill-ember',
        color: '#e8590c',
    },
    water: {
        label: 'Água',
        pill: 'pill-river',
        color: '#0b7285',
    },
};

const IMPACT_LABELS = {
    residencial: 'Residencial',
    comercial: 'Comercial',
    rua: 'Via pública',
    outros: 'Outros',
};

const track = (event, properties = {}) => {
    try {
        if (typeof window.op === 'function') {
            window.op('track', event, properties);
        }
    } catch (error) {}
};

const setStatus = (element, text, tone = '') => {
    if (!element) {
        return;
    }
    element.textContent = text;
    element.classList.remove('is-error', 'is-success', 'is-warning');
    if (tone) {
        element.classList.add(`is-${tone}`);
    }
};

const showToast = (text, tone = 'success') => {
    const region = document.querySelector('[data-toast-region]');
    if (!region) {
        return;
    }
    const toast = document.createElement('div');
    toast.className = 'toast';
    const glyph = icon(tone === 'success' ? 'check' : 'alert', 18);
    glyph.classList.add('mt-0.5', 'shrink-0', tone === 'success' ? 'text-emerald-300' : 'text-amber-300');
    const body = document.createElement('span');
    body.textContent = text;
    toast.append(glyph, body);
    region.appendChild(toast);
    window.setTimeout(() => {
        toast.style.transition = 'opacity .3s';
        toast.style.opacity = '0';
        window.setTimeout(() => toast.remove(), 300);
    }, 4000);
};

const GEO_CACHE_KEY = 'faltou:geocode-cache';
const DEFAULT_LOCALITY_LABEL = 'Localidade desconhecida';
const MAX_NOTE_LENGTH = 160;
const MAX_COMMENT_LENGTH = 140;
const API_BASE = '/api';

const reportKey = (type) => `faltou:reports:${type}`;
const commentKey = (type) => `faltou:comments:${type}`;
const pendingReportKey = (type) => `faltou:reports:pending:${type}`;
const pendingCommentKey = (type) => `faltou:comments:pending:${type}`;
const storage = {
    read(key) {
        try {
            const raw = window.localStorage.getItem(key);
            if (!raw) {
                return [];
            }
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    },
    write(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
            return true;
        } catch {
            return false;
        }
    },
    readObject(key) {
        try {
            const raw = window.localStorage.getItem(key);
            if (!raw) {
                return {};
            }
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
        } catch (error) {
            return {};
        }
    },
    writeObject(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
        } catch (error) {}
    },
};

const within24h = (item) => Date.now() - item.createdAt < ONE_DAY_MS;

const generateId = () => {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    return `id-${Date.now()}-${Math.random().toString(16).slice(2)}`;
};

const normalizeTimestamp = (value) => {
    if (typeof value === 'number') {
        return value;
    }
    if (!value) {
        return Date.now();
    }
    const parsed = Date.parse(value);
    return Number.isNaN(parsed) ? Date.now() : parsed;
};

const normalizeReport = (report) => {
    if (!report) {
        return null;
    }
    return {
        id: report.id ?? report.uuid ?? generateId(),
        type: report.type,
        lat: Number.parseFloat(report.lat),
        lng: Number.parseFloat(report.lng),
        locality: report.locality ?? DEFAULT_LOCALITY_LABEL,
        note: report.note ?? '',
        impact: report.impact ?? '',
        method: report.method ?? 'manual',
        createdAt: normalizeTimestamp(report.createdAt ?? report.created_at),
        pending: Boolean(report.pending),
    };
};

const normalizeComment = (comment) => {
    if (!comment) {
        return null;
    }
    return {
        id: comment.id ?? generateId(),
        text: comment.text ?? '',
        createdAt: normalizeTimestamp(comment.createdAt ?? comment.created_at),
        pending: Boolean(comment.pending),
    };
};

const mergeByCreatedAt = (items) =>
    items
        .filter(Boolean)
        .sort((a, b) => b.createdAt - a.createdAt)
        .filter(within24h);

const apiRequest = async (path, options = {}) => {
    const response = await fetch(`${API_BASE}${path}`, {
        signal: AbortSignal.timeout?.(8000),
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(options.headers ?? {}),
        },
        ...options,
    });

    if (!response.ok) {
        let message = `API ${response.status}`;
        try {
            const data = await response.json();
            if (data && data.message) {
                message = data.message;
            }
        } catch (e) {
        }
        const error = new Error(message);
        error.status = response.status;
        error.retryAfter = Number(response.headers.get('Retry-After'));
        throw error;
    }

    return response.json();
};


const getStoredReports = (type) => {
    const cached = storage.read(reportKey(type)).map(normalizeReport);
    const pending = storage.read(pendingReportKey(type)).map(normalizeReport);
    return mergeByCreatedAt([...pending, ...cached]);
};

const getStoredComments = (type) => {
    const cached = storage.read(commentKey(type)).map(normalizeComment);
    const pending = storage.read(pendingCommentKey(type)).map(normalizeComment);
    return mergeByCreatedAt([...pending, ...cached]);
};

const latestSync = new Map();
const syncKey = (type) => 'faltou:sync:' + type;
const lastSync = type => latestSync.get(type) || storage.readObject(syncKey(type)).at;
const unavailable = new Set();

function updateFreshness() {
    const target = document.querySelector('[data-freshness]');
    if (!target) return;
    const type = document.querySelector('[data-outage-page]')?.dataset.outageType;
    const types = type ? [type] : Object.keys(OUTAGE_META);
    const times = types.map(lastSync).filter(Boolean);
    const stale = !navigator.onLine || types.some(t => unavailable.has(t));
    if (!times.length) {
        target.textContent = stale ? 'Sem dados guardados neste dispositivo.' : 'A consultar avisos…';
        return;
    }
    const label = times.length < types.length ? 'Dados parciais' : stale ? 'Cópia guardada' : 'Última atualização';
    target.textContent = label + ' · ' + new Date(Math.min(...times)).toLocaleString('pt-PT', {
        day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit',
    });
}

const loadReports = async (type) => {
    if (!navigator.onLine) {
        return getStoredReports(type);
    }
    try {
        const data = await apiRequest(`/reports?type=${type}`);
        if (!Array.isArray(data)) throw new Error('Resposta inválida');
        const normalized = data.map(normalizeReport).filter(Boolean);
        const cleaned = mergeByCreatedAt(normalized);
        const at = Date.now();
        latestSync.set(type, at);
        unavailable.delete(type);
        if (storage.write(reportKey(type), cleaned)) storage.writeObject(syncKey(type), { at });
        return mergeByCreatedAt([...storage.read(pendingReportKey(type)).map(normalizeReport), ...cleaned]);
    } catch (error) {
        unavailable.add(type);
        return getStoredReports(type);
    } finally {
        updateFreshness();
        updateCounts();
    }
};

const loadComments = async (type) => {
    if (!navigator.onLine) {
        return getStoredComments(type);
    }
    try {
        const data = await apiRequest(`/comments?type=${type}`);
        const normalized = Array.isArray(data) ? data.map(normalizeComment).filter(Boolean) : [];
        const cleaned = mergeByCreatedAt(normalized);
        storage.write(commentKey(type), cleaned);
        return mergeByCreatedAt([
            ...storage.read(pendingCommentKey(type)).map(normalizeComment),
            ...cleaned,
        ]);
    } catch (error) {
        return getStoredComments(type);
    }
};

const cacheSubmission = (key, normalize, result) => {
    const cached = storage.read(key).filter(item => item.id !== result.id).map(normalize);
    storage.write(key, mergeByCreatedAt([normalize(result), ...cached]));
};

const outbox = createOutbox({
    storage, apiRequest, within24h, showToast, setStatus,
    queues: Object.keys(OUTAGE_META).flatMap(type => [
        {
            type, path: '/reports', key: pendingReportKey(type),
            cache(result) {
                cacheSubmission(reportKey(type), normalizeReport, result);
                track('report_created', { type, impact: result.impact, method: result.method, has_note: Boolean(result.note) });
            },
        },
        {
            type, path: '/comments', key: pendingCommentKey(type),
            cache(result) {
                cacheSubmission(commentKey(type), normalizeComment, result);
                track('comment_created', { type });
            },
        },
    ]),
});

const geoKey = (lat, lng) => `${lat.toFixed(3)},${lng.toFixed(3)}`;

const getCachedLocality = (lat, lng) => {
    const cache = storage.readObject(GEO_CACHE_KEY);
    return cache[geoKey(lat, lng)];
};

const setCachedLocality = (lat, lng, locality) => {
    const cache = storage.readObject(GEO_CACHE_KEY);
    cache[geoKey(lat, lng)] = locality;
    storage.writeObject(GEO_CACHE_KEY, cache);
};

const resolveLocality = async (lat, lng) => {
    const cached = getCachedLocality(lat, lng);
    if (cached) {
        return cached;
    }
    if (!navigator.onLine) {
        return DEFAULT_LOCALITY_LABEL;
    }
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 4000);
    const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&zoom=14&addressdetails=1`;
    try {
        const response = await fetch(url, {
            signal: controller.signal,
            headers: { 'Accept-Language': 'pt-PT' },
        });
        if (!response.ok) {
            return DEFAULT_LOCALITY_LABEL;
        }
        const data = await response.json();
        const address = data.address || {};
        const locality =
            address.city ||
            address.town ||
            address.village ||
            address.suburb ||
            address.municipality ||
            address.county ||
            address.state ||
            (data.display_name ? data.display_name.split(',')[0] : '');
        const safeLocality = locality ? locality.trim() : DEFAULT_LOCALITY_LABEL;
        setCachedLocality(lat, lng, safeLocality);
        return safeLocality;
    } catch (error) {
        return DEFAULT_LOCALITY_LABEL;
    } finally {
        window.clearTimeout(timeout);
    }
};

const formatRelative = (timestamp) => {
    const diff = Math.max(Date.now() - timestamp, 0);
    const minutes = Math.round(diff / 60000);
    if (minutes < 1) {
        return 'agora mesmo';
    }
    if (minutes < 60) {
        return `há ${minutes} min`;
    }
    const hours = Math.floor(minutes / 60);
    if (hours < 24) {
        return `há ${hours}h`;
    }
    const days = Math.floor(hours / 24);
    return `há ${days}d`;
};

const renderList = (container, items, renderItem, emptyLabel) => {
    if (!container) {
        return;
    }
    container.innerHTML = '';
    if (items.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'empty-state';
        const emptyIcon = icon('pin', 20);
        emptyIcon.classList.add('mb-1', 'text-muted/60');
        const emptyText = document.createElement('span');
        emptyText.textContent = emptyLabel;
        empty.append(emptyIcon, emptyText);
        container.appendChild(empty);
        return;
    }
    items.forEach((item) => container.appendChild(renderItem(item)));
};

const createPendingBadge = () => {
    const badge = document.createElement('span');
    badge.className = 'pill pill-sand !px-2 !py-0.5 !text-[11px]';
    badge.textContent = 'A aguardar envio';
    return badge;
};

const createReportCard = (item) => {
    const meta = OUTAGE_META[item.type] || { label: 'Aviso', pill: 'pill' };
    const card = document.createElement('article');
    card.className = 'report-item';

    const iconWrap = document.createElement('span');
    iconWrap.className = `report-icon report-icon-${item.type === 'water' ? 'water' : 'power'}`;
    iconWrap.appendChild(icon(item.type === 'water' ? 'water' : 'power', 18));

    const body = document.createElement('div');
    body.className = 'min-w-0 flex-1';

    const header = document.createElement('div');
    header.className = 'flex flex-wrap items-start justify-between gap-2';

    const locality = document.createElement('div');
    locality.className = 'break-words text-sm font-semibold text-ink';
    locality.textContent = item.locality || DEFAULT_LOCALITY_LABEL;

    const time = document.createElement('time');
    time.className = 'shrink-0 text-xs text-muted';
    time.dateTime = new Date(item.createdAt).toISOString();
    time.textContent = formatRelative(item.createdAt);

    header.append(locality, time);

    const metaRow = document.createElement('div');
    metaRow.className = 'mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted';
    const typeLabel = document.createElement('span');
    typeLabel.textContent = meta.label;
    metaRow.appendChild(typeLabel);
    if (item.impact) {
        const sep = document.createElement('span');
        sep.textContent = '·';
        const impact = document.createElement('span');
        impact.textContent = IMPACT_LABELS[item.impact] ?? item.impact;
        metaRow.append(sep, impact);
    }
    if (item.pending) {
        metaRow.appendChild(createPendingBadge());
    }

    body.append(header, metaRow);

    if (item.note) {
        const note = document.createElement('p');
        note.className = 'mt-1.5 text-sm break-words text-ink/80';
        note.textContent = item.note;
        body.appendChild(note);
    }

    card.append(iconWrap, body);
    return card;
};

const createCommentCard = (item) => {
    const card = document.createElement('article');
    card.className = 'comment-item';

    const header = document.createElement('div');
    header.className = 'mb-1 flex items-center gap-2';

    const time = document.createElement('time');
    time.className = 'text-xs text-muted';
    time.dateTime = new Date(item.createdAt).toISOString();
    time.textContent = formatRelative(item.createdAt);

    header.appendChild(time);

    if (item.pending) {
        header.appendChild(createPendingBadge());
    }

    const text = document.createElement('p');
    text.className = 'text-sm break-words text-ink';
    text.textContent = item.text;

    card.append(header, text);
    return card;
};

const hydrateReports = async (type, reports) => {
    let changed = false;
    const hydrated = await Promise.all(
        reports.map(async (report) => {
            if (report.locality) {
                return report;
            }
            const locality = await resolveLocality(report.lat, report.lng);
            changed = true;
            return { ...report, locality };
        })
    );
    if (changed) {
        storage.write(reportKey(type), hydrated.filter(within24h));
    }
    return hydrated;
};

const reportMapRegistry = new Map();

const createPopupContent = (report) => {
    const container = document.createElement('div');
    container.className = 'min-w-[10rem] max-w-[15rem]';

    const title = document.createElement('div');
    title.className = 'flex items-center gap-1.5 text-xs font-semibold';
    title.style.color = OUTAGE_META[report.type]?.color ?? 'inherit';
    title.append(icon(report.type === 'water' ? 'water' : 'power', 12));
    const titleText = document.createElement('span');
    titleText.textContent = `${OUTAGE_META[report.type]?.label ?? 'Aviso'} · ${formatRelative(report.createdAt)}`;
    title.appendChild(titleText);

    const locality = document.createElement('div');
    locality.className = 'mt-1 text-sm font-semibold text-ink';
    locality.textContent = report.locality || DEFAULT_LOCALITY_LABEL;

    container.append(title, locality);

    if (report.note) {
        const note = document.createElement('div');
        note.className = 'mt-1 text-xs text-muted';
        note.textContent = report.note;
        container.appendChild(note);
    }

    return container;
};

const initReportMaps = () => {
    const mapElements = document.querySelectorAll('[data-report-map]');
    if (!mapElements.length) {
        return;
    }

    const initialize = () => {
        mapElements.forEach((element) => {
            if (reportMapRegistry.has(element) || !window.L) {
                return;
            }
            element.textContent = '';
            const scope = element.dataset.mapScope || 'all';
            const map = window.L.map(element, { scrollWheelZoom: false }).setView(
                [DEFAULT_CENTER.lat, DEFAULT_CENTER.lng],
                6
            );
            new ResizeObserver(() => map.invalidateSize()).observe(element);
            let loaded = false;
            const tiles = window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 17,
                attribution: '&copy; OpenStreetMap contributors',
            }).on('tileload', () => { loaded = true; }).on('load', () => {
                if (!loaded && navigator.onLine) element.parentElement.dataset.failed = 'true';
            }).addTo(map);
            window.addEventListener('online', () => {
                delete element.parentElement.dataset.failed;
                map.invalidateSize();
                tiles.redraw();
            });

            const layer = window.L.markerClusterGroup
                ? window.L.markerClusterGroup({ showCoverageOnHover: false, maxClusterRadius: 50 })
                : window.L.layerGroup();
            layer.addTo(map);
            const entry = { map, layer, scope };
            reportMapRegistry.set(element, entry);
            setupMapLocation(element, entry, refreshReportMaps);
        });

        refreshReportMaps();
    };

    if (window.L) {
        initialize();
    } else {
        mapElements.forEach((element) => {
            element.textContent = 'A carregar mapa...';
        });
        window.addEventListener('load', initialize, { once: true });
    }
};

const refreshReportMaps = async () => {
    if (reportMapRegistry.size === 0) {
        return;
    }

    if (window._mapRefreshing) {
        window._mapNeedsRefresh = true;
        return;
    }

    window._mapRefreshing = true;
    window._mapNeedsRefresh = false;

    try {
        const powerReports = await hydrateReports('power', getStoredReports('power'));
        const waterReports = await hydrateReports('water', getStoredReports('water'));
        const allReports = [...powerReports, ...waterReports];

        reportMapRegistry.forEach((entry) => {
            const { map, layer, scope } = entry;
            const keepView = entry.locked;
            layer.clearLayers();
            let reports = scope === "all" ? filteredReports() : allReports;
            if (scope === 'power') {
                reports = powerReports;
            } else if (scope === 'water') {
                reports = waterReports;
            }

            if (!reports.length) {
                if (!keepView) {
                    map.setView([DEFAULT_CENTER.lat, DEFAULT_CENTER.lng], 6);
                }
                return;
            }

            const bounds = [];
            const markers = [];

            reports.forEach((report) => {
                if (typeof report.lat !== 'number' || typeof report.lng !== 'number' ||
                    isNaN(report.lat) || isNaN(report.lng)) {
                    return;
                }

                const color = OUTAGE_META[report.type]?.color ?? '#15171c';
                const marker = window.L.circleMarker([report.lat, report.lng], {
                    radius: 8,
                    color: '#ffffff',
                    fillColor: color,
                    fillOpacity: 1,
                    weight: 2.5,
                    className: 'map-marker-vibrant',
                    bubblingMouseEvents: false,
                });

                marker.bindPopup(createPopupContent(report));
                markers.push(marker);
                bounds.push([report.lat, report.lng]);
            });

            if (markers.length > 0) {
                if (layer.addLayers) {
                    layer.addLayers(markers);
                } else {
                    markers.forEach(m => layer.addLayer(m));
                }
            }

            if (bounds.length && !keepView) {
                map.fitBounds(bounds, { padding: [40, 40], maxZoom: 12 });
            }
        });
    } catch (error) {
        console.error('Error refreshing maps:', error);
    } finally {
        window._mapRefreshing = false;
        if (window._mapNeedsRefresh) {
            refreshReportMaps();
        }
    }
};

const updateCounts = () => {
    document.querySelectorAll('[data-report-count]').forEach((element) => {
        const type = element.dataset.reportCount;
        const types = type === 'all' ? Object.keys(OUTAGE_META) : [type].filter((t) => OUTAGE_META[t]);
        const total = types.reduce((sum, t) => sum + (document.querySelector('[data-zone]')
            ? zoneReports().filter(item => item.type === t).length
            : getStoredReports(t).length), 0);
        element.textContent = total || types.every(lastSync) ? String(total) : '–';
    });
};

const updateConnectionState = () => {
    document.documentElement.dataset.online = navigator.onLine ? 'true' : 'false';
    updateFreshness();
    const text = document.querySelector('[data-connection-text]');
    if (text) text.textContent = navigator.onLine ? 'Com internet' : 'Sem internet';
    if (navigator.onLine) {
        reportMapRegistry.forEach(({ map }) => map.invalidateSize());
    }
};

let homeFeedReports = [];
let homeFeedFilter = 'all';
const simplify = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
const zoneReports = () => {
    const zone = simplify(document.querySelector('[data-zone]')?.value || '');
    return homeFeedReports.filter(item => within24h(item) && simplify(item.locality).includes(zone));
};
const filteredReports = () => zoneReports().filter(item => homeFeedFilter === 'all' || item.type === homeFeedFilter);

const renderHomeFeed = () => {
    const container = document.querySelector('[data-report-feed]');
    if (!container) return;
    const zone = document.querySelector('[data-zone]').value.trim();
    const types = homeFeedFilter === 'all' ? Object.keys(OUTAGE_META) : [homeFeedFilter];
    const empty = !types.every(lastSync) ? 'Sem dados suficientes para esta consulta.'
        : zone ? 'Não encontrámos avisos para esta localidade. Experimente o nome do concelho.'
        : 'Não há avisos nesta lista. Se detetou uma falha, pode publicar o primeiro aviso.';
    renderList(container, filteredReports(), createReportCard, empty);
    updateCounts();
    refreshReportMaps();
};

const setupFeedFilters = () => {
    const buttons = document.querySelectorAll('[data-feed-filter]');
    document.querySelector('[data-zone]')?.addEventListener('input', renderHomeFeed);
    buttons.forEach(button => {
        button.addEventListener('click', () => {
            homeFeedFilter = button.dataset.feedFilter;
            buttons.forEach(b => b.setAttribute('aria-pressed', String(b === button)));
            renderHomeFeed();
        });
    });
};

const setupHomeFeed = async () => {
    const container = document.querySelector('[data-report-feed]');
    if (!container) {
        return;
    }
    if (!homeFeedReports.length && navigator.onLine) {
        homeFeedReports = mergeByCreatedAt([...getStoredReports('power'), ...getStoredReports('water')]);
        if (homeFeedReports.length) renderHomeFeed();
    }
    const [powerReports, waterReports] = await Promise.all([loadReports('power'), loadReports('water')]);

    // Hydrate all at once before rendering
    const [hPower, hWater] = await Promise.all([
        hydrateReports('power', powerReports),
        hydrateReports('water', waterReports)
    ]);

    homeFeedReports = [...hPower, ...hWater]
        .filter(within24h)
        .sort((a, b) => b.createdAt - a.createdAt);

    renderHomeFeed();
};

const setupOutagePage = () => {
    const page = document.querySelector('[data-outage-page]');
    if (!page) {
        return;
    }
    const type = page.dataset.outageType;
    const reportList = page.querySelector('[data-report-list]');
    const form = page.querySelector('[data-report-form]');
    const status = page.querySelector('[data-form-status]');
    const commentForm = page.querySelector('[data-comment-form]');
    const commentList = page.querySelector('[data-comment-list]');
    const commentStatus = page.querySelector('[data-comment-status]');
    const latInput = page.querySelector('[data-lat]');
    const lngInput = page.querySelector('[data-lng]');
    const noteInput = page.querySelector('[data-note]');
    const getImpact = () =>
        page.querySelector('[data-impact]:checked')?.value ?? page.querySelector('select[data-impact]')?.value ?? '';
    const locationStatusBox = page.querySelector('[data-location-status-box]');
    const municipality = page.querySelector('[data-municipality]');
    const locationStatus = page.querySelector('[data-location-status]');
    const useLocationButton = page.querySelector('[data-use-location]');
    const mapElement = page.querySelector('[data-map]');
    const toggleMap = page.querySelector('[data-toggle-map]');
    const mapPanel = page.querySelector('#report-map');
    const mapMessage = page.querySelector('[data-map-message]');

    let mapInstance = null;
    let marker = null;
    let selection = null;
    let gpsRequest = 0;

    const drawSelection = () => {
        if (!mapInstance) return;
        reportMapRegistry.get(mapElement).locked = Boolean(selection);
        marker?.remove();
        marker = null;
        if (!selection) return;

        const position = [selection.lat, selection.lng];
        marker = window.L.circleMarker(position, {
            radius: 11,
            color: '#ffffff',
            weight: 3,
            fillColor: OUTAGE_META[type].color,
            fillOpacity: 1,
            className: 'map-marker-selected',
        }).addTo(mapInstance);
        mapInstance.setView(position, municipality.value ? 10 : Math.max(mapInstance.getZoom(), 14));
    };

    // A previous GPS or reverse lookup must never overwrite a later choice.
    const clearSelection = () => {
        gpsRequest++;
        useLocationButton.disabled = false;
        selection = null;
        locationStatusBox.classList.remove('is-set');
        municipality.removeAttribute('aria-invalid');
        setStatus(locationStatus, 'Ainda não escolheu o local.');
        setStatus(status, '');
        drawSelection();
    };

    const setLocation = (lat, lng, method, name) => {
        clearSelection();
        if (!name) municipality.value = '';
        if (method !== 'manual' || name) latInput.value = lngInput.value = '';
        const point = {
            lat: Number(lat.toFixed(5)),
            lng: Number(lng.toFixed(5)),
            method,
            locality: name ? Promise.resolve(name) : resolveLocality(lat, lng),
        };
        selection = point;
        locationStatusBox.classList.add('is-set');
        setStatus(locationStatus, 'Local escolhido. A procurar o nome…');
        point.locality.then((locality) => {
            if (point !== selection) return;
            const label = name ? municipality.selectedOptions[0].text : locality;
            setStatus(locationStatus, label === DEFAULT_LOCALITY_LABEL
                ? 'Ponto escolhido. Não foi possível identificar a localidade.'
                : 'Local escolhido: ' + label);
        });
        drawSelection();
    };

    const names = Object.keys(municipalities).sort(new Intl.Collator('pt-PT').compare);
    for (const name of names) {
        const [city, district] = name.split(' · ');
        municipality.add(new Option(city === district ? city : name, name));
    }
    municipality.addEventListener('change', () => {
        const name = municipality.value;
        if (!name) return clearSelection();
        const [lat, lng] = municipalities[name];
        setLocation(lat, lng, 'manual', name.split(' · ')[0]);
    });

    const setMapOpen = (open) => {
        mapPanel.hidden = !open;
        if (!open) mapMessage.hidden = true;
        toggleMap.setAttribute('aria-expanded', String(open));
        toggleMap.querySelector('span').textContent = open ? 'Fechar mapa' : 'Marcar no mapa';
    };

    const checkMap = () => {
        const available = navigator.onLine && Boolean(window.L);
        toggleMap.hidden = !available;
        mapMessage.hidden = available;
        if (!available) {
            setMapOpen(false);
            mapMessage.hidden = false;
            mapMessage.textContent = 'Mapa indisponível. Escolha o concelho ou use o GPS.';
        }
    };
    checkMap();
    window.addEventListener('online', checkMap);
    window.addEventListener('offline', checkMap);

    // Fetch map tiles only when requested, keeping the form usable on slow networks.
    toggleMap.addEventListener('click', () => {
        setMapOpen(mapPanel.hidden);
        if (mapPanel.hidden) return;
        if (mapInstance) {
            mapInstance.invalidateSize();
            drawSelection();
            return;
        }
        mapElement.textContent = '';
        mapInstance = window.L.map(mapElement, { scrollWheelZoom: false }).setView([DEFAULT_CENTER.lat, DEFAULT_CENTER.lng], 6);
        window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 17,
            attribution: '&copy; OpenStreetMap contributors',
        }).on('tileerror', () => {
            if (mapPanel.hidden) return;
            mapMessage.hidden = false;
            mapMessage.textContent = 'O mapa não carregou por completo. Pode escolher o concelho ou usar o GPS.';
        }).addTo(mapInstance);
        const layer = window.L.markerClusterGroup
            ? window.L.markerClusterGroup({ showCoverageOnHover: false, maxClusterRadius: 50 })
            : window.L.layerGroup();
        layer.addTo(mapInstance);
        reportMapRegistry.set(mapElement, { map: mapInstance, layer, scope: type, picker: true });
        drawSelection();
        refreshReportMaps();
        mapInstance.on('click', ({ latlng }) => setLocation(latlng.lat, latlng.lng, 'map'));
    });

    const refreshReports = async () => {
        const reports = await hydrateReports(type, await loadReports(type));
        renderList(reportList, reports, createReportCard, lastSync(type) ? 'Sem avisos nas últimas 24 horas.' : 'Não foi possível consultar os avisos.');
        refreshReportMaps();
    };

    const refreshComments = async () => {
        const comments = await loadComments(type);
        renderList(commentList, comments, createCommentCard, 'Sem comentários ainda.');
    };

    const parseCoordinate = (value, limit) => {
        const number = Number(value.trim().replace(',', '.'));
        return value.trim() && Number.isFinite(number) && Math.abs(number) <= limit ? number : null;
    };

    const handleManual = () => {
        municipality.value = '';
        clearSelection();
        if (!latInput.value && !lngInput.value) return;
        const lat = parseCoordinate(latInput.value, 90);
        const lng = parseCoordinate(lngInput.value, 180);
        if (lat === null || lng === null) {
            setStatus(locationStatus, 'Indique a latitude e a longitude válidas ou escolha o concelho.', 'error');
            return;
        }
        setLocation(lat, lng, 'manual');
    };
    latInput.addEventListener('change', handleManual);
    lngInput.addEventListener('change', handleManual);

    useLocationButton.addEventListener('click', () => {
        clearSelection();
        municipality.value = latInput.value = lngInput.value = '';
        if (!navigator.geolocation) {
            setStatus(locationStatus, 'GPS indisponível. Escolha o concelho.', 'error');
            return;
        }
        const request = gpsRequest;
        setStatus(locationStatus, 'A obter localização…');
        useLocationButton.disabled = true;
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                if (request !== gpsRequest) return;
                setLocation(coords.latitude, coords.longitude, 'gps');
                track('location_gps', { type, success: true });
            },
            () => {
                if (request !== gpsRequest) return;
                useLocationButton.disabled = false;
                track('location_gps', { type, success: false });
                setStatus(locationStatus, 'Não foi possível usar o GPS. Escolha o concelho.', 'error');
                municipality.focus();
            },
            { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
        );
    });

    if (form) {
        form.addEventListener('submit', async (event) => {
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalBtnText = submitBtn ? submitBtn.textContent : '';

            event.preventDefault();

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'A publicar...';
            }

            const point = selection;
            if (!point) {
                const message = 'Escolha o concelho ou use o GPS para indicar o local.';
                setStatus(status, message, 'error');
                setStatus(locationStatus, message, 'error');
                municipality.setAttribute('aria-invalid', 'true');
                municipality.focus();
                municipality.scrollIntoView({ block: 'center' });
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalBtnText;
                }
                return;
            }
            const noteValue = noteInput?.value.trim() ?? '';
            if (noteValue.length > MAX_NOTE_LENGTH) {
                if (status) {
                    setStatus(status, `Descrição demasiado longa. Máximo ${MAX_NOTE_LENGTH} caracteres.`, 'error');
                }
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalBtnText;
                }
                return;
            }

            if (status) {
                setStatus(status, 'A processar aviso...');
            }

            const { lat, lng, method } = point;
            const locality = await point.locality;
            if (selection !== point) {
                setStatus(status, 'O local mudou. Confirme e volte a publicar.', 'warning');
                submitBtn.disabled = false;
                submitBtn.textContent = originalBtnText;
                return;
            }
            const payload = {
                id: generateId(),
                type,
                lat,
                lng,
                method,
                note: noteValue,
                impact: getImpact() || 'outros',
                locality,
                createdAt: Date.now(),
            };

            const accepted = await outbox.submit(pendingReportKey(type), payload, status, 'Aviso');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = originalBtnText;
            }
            if (!accepted) return;
            if (noteInput && noteInput.value.trim() === noteValue) {
                noteInput.value = '';
                noteInput.dispatchEvent(new Event('input'));
            }
            await refreshReports();
            updateCounts();
        });
    }

    if (commentForm) {
        commentForm.addEventListener('submit', async (event) => {
            const submitBtn = commentForm.querySelector('button[type="submit"]');

            event.preventDefault();

            if (submitBtn) {
                submitBtn.disabled = true;
            }

            const commentText = page.querySelector('[data-comment-text]');
            const value = commentText?.value.trim() ?? '';
            if (!value) {
                if (commentStatus) {
                    setStatus(commentStatus, 'Escreva um comentário antes de enviar.', 'error');
                }
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
                return;
            }
            if (value.length > MAX_COMMENT_LENGTH) {
                if (commentStatus) {
                    setStatus(commentStatus, `Comentário demasiado longo. Máximo ${MAX_COMMENT_LENGTH} caracteres.`, 'error');
                }
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
                return;
            }

            if (commentStatus) {
                setStatus(commentStatus, 'A processar comentário...');
            }

            const payload = {
                id: generateId(),
                text: value,
                createdAt: Date.now(),
            };

            const accepted = await outbox.submit(pendingCommentKey(type), payload, commentStatus, 'Comentário');
            if (submitBtn) submitBtn.disabled = false;
            if (!accepted) return;
            if (commentText && commentText.value.trim() === value) {
                commentText.value = '';
                commentText.dispatchEvent(new Event('input'));
            }
            await refreshComments();
        });
    }

    window.addEventListener('faltou:refresh', () => {
        refreshReports().then(updateCounts);
        refreshComments();
    });
    refreshReports();
    refreshComments();
};

const setupCharCounters = () => {
    document.querySelectorAll('[data-counted]').forEach((field) => {
        const counter = document.querySelector(`[data-count-for="${field.dataset.counted}"]`);
        if (!counter) {
            return;
        }
        const update = () => {
            counter.textContent = field.value.length.toString();
        };
        field.addEventListener('input', update);
        update();
    });
};

const CHECKLIST_KEY = 'faltou:kit-checklist';

const setupChecklist = () => {
    const root = document.querySelector('[data-checklist]');
    if (!root) {
        return;
    }
    const items = [...root.querySelectorAll('[data-checklist-item]')];
    const count = root.querySelector('[data-checklist-count]');
    const bar = root.querySelector('[data-checklist-bar]');
    const saved = storage.read(CHECKLIST_KEY);

    const update = () => {
        const checked = items.filter((item) => item.checked).map((item) => item.dataset.checklistItem);
        if (count) count.textContent = checked.length.toString();
        if (bar) bar.style.width = `${(checked.length / Math.max(items.length, 1)) * 100}%`;
        storage.write(CHECKLIST_KEY, checked);
    };

    items.forEach((item) => {
        item.checked = saved.includes(item.dataset.checklistItem);
        item.addEventListener('change', update);
    });
    update();
};

const setupDropdowns = () => {
    const dropdowns = document.querySelectorAll('[data-dropdown]');
    document.addEventListener('click', (event) => {
        const closer = event.target.closest('[data-dropdown-close]');
        dropdowns.forEach((dropdown) => {
            if (dropdown.open && (!dropdown.contains(event.target) || (closer && dropdown.contains(closer)))) {
                dropdown.open = false;
            }
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            dropdowns.forEach((dropdown) => {
                dropdown.open = false;
            });
        }
    });
};

const setupTabs = () => {
    document.querySelectorAll('[data-tabs]').forEach((root) => {
        const tabs = [...root.querySelectorAll('[data-tab]')];
        const panels = [...root.querySelectorAll('[data-tab-panel]')];
        tabs.forEach((tab, index) => {
            tab.tabIndex = tab.getAttribute('aria-selected') === 'true' ? 0 : -1;
            tab.addEventListener('keydown', event => {
                const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 }[event.key];
                if (next === undefined) return;
                event.preventDefault();
                const target = tabs[(next + tabs.length) % tabs.length];
                target.click();
                target.focus();
            });
            tab.addEventListener('click', () => {
                tabs.forEach(t => {
                    t.tabIndex = t === tab ? 0 : -1;
                    t.setAttribute('aria-selected', String(t === tab));
                });
                panels.forEach((panel) => {
                    panel.hidden = panel.dataset.tabPanel !== tab.dataset.tab;
                });
            });
        });
    });
};

const registerServiceWorker = () => {
    if (!('serviceWorker' in navigator) || !import.meta.env.PROD || !navigator.onLine) return;
    const css = document.querySelector('link[rel="stylesheet"][href*="/build/"]')?.href || '';
    const build = [import.meta.url, css].map(url => url.split('/').pop()).join('-');
    navigator.serviceWorker.register('/sw.js?build=' + encodeURIComponent(build)).catch(() => {
        const label = document.querySelector('[data-connection-text]');
        if (label) label.textContent = 'Instalação offline indisponível';
    });
};

const sizeButton = document.querySelector('[data-size]');
const applyTextSize = large => {
    document.documentElement.dataset.large = String(large);
    sizeButton?.setAttribute('aria-pressed', String(large));
    sizeButton.querySelector('[aria-hidden]').textContent = large ? 'A−' : 'A+';
    sizeButton.lastElementChild.textContent = large ? 'Letra normal' : 'Letra maior';
    sizeButton.setAttribute('aria-label', sizeButton.lastElementChild.textContent);
    reportMapRegistry.forEach(({ map }) => map.invalidateSize());
};
applyTextSize(document.documentElement.dataset.large === 'true');
sizeButton?.addEventListener('click', () => {
    const large = document.documentElement.dataset.large !== 'true';
    applyTextSize(large);
    try { localStorage.setItem('faltou:large', String(large)); } catch {}
});

updateCounts();
updateConnectionState();
setupDropdowns();
setupTabs();
setupCharCounters();
setupChecklist();
initReportMaps();
setupFeedFilters();
setupHomeFeed();
setupOutagePage();
registerServiceWorker();

const syncOutbox = async (reconnected = false) => {
    const changed = await outbox.sync();
    if (!changed && !reconnected) return;
    updateCounts();
    setupHomeFeed();
    window.dispatchEvent(new Event('faltou:refresh'));
};

outbox.render();
syncOutbox();
window.addEventListener('online', () => {
    registerServiceWorker();
    updateConnectionState();
    syncOutbox(true);
});
window.addEventListener('storage', (event) => {
    if (event.key?.includes(':pending:')) {
        outbox.render();
        syncOutbox(true);
    }
});
window.setInterval(() => {
    if (!document.hidden) syncOutbox();
}, 30000);
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) syncOutbox();
});
window.addEventListener('offline', updateConnectionState);
window.setInterval(() => {
    if (document.hidden) return;
    setupHomeFeed();
    window.dispatchEvent(new Event('faltou:refresh'));
}, 120000);

// Browsers with WebMCP can use the same read-only summary as remote clients.
const modelContext = document.modelContext ?? navigator.modelContext;
if (modelContext?.registerTool) {
    modelContext.registerTool({
        name: 'consultar_avisos',
        description: 'Conta os avisos comunitários de luz e água das últimas 24 horas em Portugal.',
        annotations: { readOnlyHint: true },
        inputSchema: {
            type: 'object',
            properties: { locality: { type: 'string', minLength: 1, maxLength: 120, description: 'Nome exato da localidade' } },
            additionalProperties: false,
        },
        async execute({ locality } = {}) {
            const query = locality === undefined ? '' : '?' + new URLSearchParams({ locality });
            return apiRequest('/summary' + query);
        },
    });
}
