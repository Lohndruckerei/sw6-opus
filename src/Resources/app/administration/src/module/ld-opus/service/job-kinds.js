/**
 * 0.14: Job-Arten (admin-job-kind.schema.json) – ND „Nachdruck“, REKLA „Reklamation“ und eigene Arten mit Name und Farbe.
 * Die Liste wird einmal geladen und von allen Chips geteilt (lu-job-kind-chip); nach dem Ändern in der Einrichtung
 * lädt sie neu.
 *
 * Testdaten: Solange GET job-kinds fehlt (404 ohne OPUS-Code), arbeitet die Liste mit dem Beispielfall v014 im Speicher.
 * Der Beispielfall wird erst dann nachgeladen, damit er nicht im Paket jeder Opus-Seite steckt.
 */
import { apiError, headers, http } from './opus-api';

const BASE = '/_action/ld-opus';

/** Muster des Präfixes (Vertrag 0.14), falls die Antwort keins mitbringt. */
export const KIND_PATTERN = '^([A-Z]{2,6})([2-9]|[1-9][0-9]+)?_';

/** Farben, falls die Liste (noch) nicht geladen ist; Werte wie die Vorbelegung des Kerns. */
const FALLBACK_COLORS = { ND: '#d97706', REKLA: '#dc2626' };
const FALLBACK_COLOR = '#696a6e';

const copy = (value) => JSON.parse(JSON.stringify(value));
const lang = () => (Shopware.Store.get('session').currentLocale === 'en-GB' ? 'en-GB' : 'de-DE');

const STORE_ID = 'luJobKinds';
// Das Modul wird nur einmal ausgewertet, daher genügt ein Register beim Laden.
Shopware.Store.register({
    id: STORE_ID,
    state: () => ({ items: [], pattern: KIND_PATTERN, loaded: false, demo: false }),
});
const store = () => Shopware.Store.get(STORE_ID);
let pending = null;
let mode = null; // 'api' | 'demo'
let demoItems = null;
let jobKindsFixture = null;

/** Beispielfall v014 nur im Testbetrieb nachladen (eigene Datei im Build). */
async function loadDemoFixture() {
    if (!jobKindsFixture) {
        jobKindsFixture = (await import('../../../../../../../../docs/contract/fixtures/admin/v014/job-kinds.json')).default;
    }
}

function demoError(status, code, detail, meta = {}) {
    return { response: { status, data: { errors: [{ status: String(status), code, detail, meta }] } } };
}

function demoList() {
    if (!demoItems) {
        demoItems = copy(jobKindsFixture.items);
    }
    return demoItems;
}

function demoLabel(name) {
    return name?.[lang()] || name?.['de-DE'] || '';
}

const demo = {
    list: () => ({ items: copy(demoList()), pattern: jobKindsFixture.pattern }),
    create(data) {
        const items = demoList();
        if (!/^[A-Z]{2,6}$/.test(data.code || '')) {
            throw demoError(422, 'OPUS__VALIDATION_FAILED', 'Kürzel: 2 bis 6 Großbuchstaben.', { errors: [{ path: 'code', message: 'Bitte 2 bis 6 Großbuchstaben, z. B. MUSTER.' }] });
        }
        if (items.some((k) => k.code === data.code)) {
            throw demoError(422, 'OPUS__VALIDATION_FAILED', 'Kürzel schon vergeben.', { errors: [{ path: 'code', message: `„${data.code}“ gibt es schon.` }] });
        }
        const kind = { code: data.code, name: copy(data.name), label: demoLabel(data.name), color: data.color, system: false, active: data.active !== false, jobCount: 0 };
        items.push(kind);
        return copy(kind);
    },
    update(code, data) {
        const kind = demoList().find((k) => k.code === code);
        if (!kind) {
            throw demoError(404, 'OPUS__JOB_KIND_NOT_FOUND', `Job-Art ${code} gibt es nicht.`, { code });
        }
        Object.assign(kind, copy(data));
        if (code === 'REKLA') {
            kind.active = true;
        }
        kind.label = demoLabel(kind.name);
        return copy(kind);
    },
    remove(code) {
        const items = demoList();
        const kind = items.find((k) => k.code === code);
        if (!kind) {
            throw demoError(404, 'OPUS__JOB_KIND_NOT_FOUND', `Job-Art ${code} gibt es nicht.`, { code });
        }
        if (kind.system || kind.jobCount > 0) {
            throw demoError(409, 'OPUS__JOB_KIND_IN_USE', kind.system
                ? `„${kind.label}“ ist vorbelegt und kann nicht gelöscht werden.`
                : `„${kind.label}“ steht an ${kind.jobCount} Jobs und kann nicht gelöscht werden. Stattdessen deaktivieren.`, { code, jobCount: kind.jobCount });
        }
        items.splice(items.indexOf(kind), 1);
        return null;
    },
};

async function call(demoFn, apiFn) {
    if (mode !== 'demo') {
        try {
            const { data } = await apiFn(http(), { headers: headers() });
            mode = 'api';
            return data;
        } catch (error) {
            const { status, code } = apiError(error);
            if (mode === 'api' || status !== 404 || String(code || '').startsWith('OPUS__')) {
                throw error;
            }
            mode = 'demo';
        }
    }
    await loadDemoFixture();
    return demoFn();
}

export const jobKindsApi = {
    isDemo: () => mode === 'demo',
    list: () => call(() => demo.list(), (h, o) => h.get(`${BASE}/job-kinds`, o)),
    create: (data) => call(() => demo.create(data), (h, o) => h.post(`${BASE}/job-kind`, data, o)),
    update: (code, data) => call(() => demo.update(code, data), (h, o) => h.patch(`${BASE}/job-kind/${code}`, data, o)),
    remove: (code) => call(() => demo.remove(code), (h, o) => h.delete(`${BASE}/job-kind/${code}`, o)),
};

/** Liste laden (einmal; force = neu laden, z. B. nach dem Ändern). Fehler lassen die Rückfallfarben stehen. */
export function loadJobKinds(force = false) {
    const state = store();
    if (state.loaded && !force) {
        return Promise.resolve(state);
    }
    if (!pending || force) {
        pending = jobKindsApi.list()
            .then((data) => {
                state.items = data.items || [];
                state.pattern = data.pattern || KIND_PATTERN;
                state.loaded = true;
                state.demo = jobKindsApi.isDemo();
                return state;
            })
            .catch(() => state)
            .finally(() => {
                pending = null;
            });
    }
    return pending;
}

export function jobKindsState() {
    return store();
}

/** Name und Farbe einer Art; unbekannte Arten zeigen ihr Kürzel in Grau. */
export function jobKindInfo(code) {
    const kind = store().items.find((k) => k.code === code);
    return {
        code,
        label: kind?.label || code,
        color: kind?.color || FALLBACK_COLORS[code] || FALLBACK_COLOR,
        active: kind ? kind.active : true,
    };
}

/** Arten, die bei „Ersatz produzieren“ wählbar sind: aktiv, ohne REKLA (kommt nur aus Ordo). */
export function replacementKinds() {
    const list = store().items.filter((k) => k.active && k.code !== 'REKLA');
    return list.length ? list : [{ code: 'ND', label: 'ND', color: FALLBACK_COLORS.ND, active: true }];
}
