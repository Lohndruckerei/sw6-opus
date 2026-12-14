/**
 * Zugriff auf die Admin-API von Opus (docs/contract/admin-api.yaml, 0.1). Alle Antworten haben genau die Form der
 * Schemas in docs/contract/schema/.
 *
 * Testdaten: Solange die Routen noch fehlen (Server antwortet auf GET stations mit 404 ohne OPUS-Code), arbeitet die
 * Oberfläche mit den Beispielfällen des Vertrags (demo-data.js). Die Oberfläche zeigt das mit einem Hinweis an;
 * Aktionen ändern dann nur den Stand im Browser. Sobald die Controller da sind, greift automatisch die echte API.
 */
import { sharedLoader } from '../workspace-nav';

// Beispielfälle des Vertrags nur über demo-data.js (wird erst im Testbetrieb nachgeladen), nicht hier importieren.

const BASE = '/_action/ld-opus';
const TICKET_TIMEOUT_MS = 180000;

let mode = null; // 'api' | 'demo'
let demo = null;

/** Shopwares HTTP-Client mit Anmeldung; gemeinsam für opus-api, setup-api und job-kinds. */
export function http() {
    return Shopware.Application.getContainer('init').httpClient;
}

export function headers() {
    return { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` };
}

/** Fehler der API in eine einheitliche Form bringen: { status, code, detail, meta }. */
export function apiError(error) {
    const first = error?.response?.data?.errors?.[0] || {};
    return {
        status: error?.response?.status || error?.status || 0,
        code: first.code || error?.code || null,
        detail: first.detail || error?.detail || null,
        meta: first.meta || error?.meta || {},
    };
}

async function demoData() {
    if (!demo) {
        const { createDemo } = await import('./demo-data');
        demo = createDemo();
    }
    return demo;
}

/**
 * Zum Prüfen neuer Oberflächenteile vor den Routen der Produktion: localStorage „ld-opus.demo“ = „1“ erzwingt die
 * Testdaten (nur in diesem Browser, wird in der Oberfläche angezeigt). Entfernen mit localStorage.removeItem.
 */
function forcedDemo() {
    try {
        return window.localStorage.getItem('ld-opus.demo') === '1';
    } catch {
        return false;
    }
}

async function detectMode() {
    if (mode) {
        return mode;
    }
    if (forcedDemo()) {
        mode = 'demo';
        return mode;
    }
    try {
        await http().get(`${BASE}/stations`, { headers: headers() });
        mode = 'api';
    } catch (error) {
        const { status, code } = apiError(error);
        mode = status === 404 && !String(code || '').startsWith('OPUS__') ? 'demo' : 'api';
    }
    return mode;
}

async function call(demoFn, apiFn) {
    if ((await detectMode()) === 'demo') {
        return demoFn(await demoData());
    }
    const { data } = await apiFn(http(), { headers: headers() });
    return data;
}

const api = {
    async isDemo() {
        return (await detectMode()) === 'demo';
    },

    stations() {
        return call((d) => d.stations(), (h, o) => h.get(`${BASE}/stations`, o));
    },

    queue(stationId, request = {}) {
        return call((d) => d.queue(stationId, request), (h, o) => h.post(`${BASE}/station/${stationId}/queue`, request, o));
    },

    job(jobId) {
        return call((d) => d.job(jobId), (h, o) => h.get(`${BASE}/job/${jobId}`, o));
    },

    /** 0.16: ältere Protokolleinträge der Akte (logPage); cursor aus job.logCursor bzw. nextCursor, unverändert. */
    jobLog(jobId, cursor, limit = 50) {
        return call(
            (d) => d.jobLog(jobId, cursor),
            (h, o) => h.get(`${BASE}/job/${jobId}/log`, { ...o, params: { cursor, limit } }),
        );
    },

    search(term) {
        return call((d) => d.search(term), (h, o) => h.get(`${BASE}/job/search`, { ...o, params: { term } }));
    },

    start(stepId, expectedStatus) {
        return call(
            (d) => d.start(stepId, expectedStatus, currentActor()),
            (h, o) => h.post(`${BASE}/step/${stepId}/start`, { expectedStatus }, o),
        );
    },

    /** 0.11: checklist = abgehakte Punkte [{key, ok: true}] (stepFinish.checklist); null = Schritt ohne Prüfliste. */
    finish(stepId, expectedStatus, note = null, checklist = null) {
        return call(
            (d) => d.finish(stepId, expectedStatus, note, currentActor()),
            (h, o) => h.post(`${BASE}/step/${stepId}/finish`, { expectedStatus, note, ...(checklist ? { checklist } : {}) }, o),
        );
    },

    // ---------------- 0.3 ----------------

    /**
     * 0.11: checkKeys nur bei reasonCode check_failed (abweichende Punkte der Prüfliste).
     * 0.18: options.holdJob false = nur melden (Schritt bleibt), options.workspaceId = Ordo-Arbeitsplatz der Aufgabe.
     */
    block(stepId, expectedStatus, reasonCode, note = null, checkKeys = null, options = {}) {
        const extra = {
            ...(options.holdJob === false ? { holdJob: false } : {}),
            ...(options.workspaceId ? { workspaceId: options.workspaceId } : {}),
        };
        return call(
            (d) => d.block(stepId, expectedStatus, reasonCode, note, currentActor()),
            (h, o) => h.post(`${BASE}/step/${stepId}/block`, { expectedStatus, reasonCode, note, ...(checkKeys ? { checkKeys } : {}), ...extra }, o),
        );
    },

    /** 0.18: Akte zum Schritt (GET step/{stepId}), für den Problem-Dialog aus Ordos Seitenleiste. */
    stepJob(stepId) {
        return call(() => Promise.reject(new Error('demo')), (h, o) => h.get(`${BASE}/step/${stepId}`, o));
    },

    unblock(stepId, note = null) {
        return call(
            (d) => d.unblock(stepId, 'blocked', note, currentActor()),
            (h, o) => h.post(`${BASE}/step/${stepId}/unblock`, { expectedStatus: 'blocked', note }, o),
        );
    },

    skip(stepId, reason) {
        return call(
            (d) => d.skip(stepId, 'waiting', reason, currentActor()),
            (h, o) => h.post(`${BASE}/step/${stepId}/skip`, { expectedStatus: 'waiting', reason }, o),
        );
    },

    addStep(jobId, stationId, position, note, expectedRevision) {
        return call(
            (d) => d.addStep(jobId, stationId, position, note, expectedRevision, currentActor()),
            (h, o) => h.post(`${BASE}/job/${jobId}/steps`, { stationId, position, note, expectedRevision }, o),
        );
    },

    move(stepId, position, expectedRevision) {
        return call(
            (d) => d.move(stepId, position, expectedRevision, currentActor()),
            (h, o) => h.post(`${BASE}/step/${stepId}/move`, { position, expectedRevision }, o),
        );
    },

    /** 0.7: Maschine eines wartenden Schritts wählen (ld_opus.planner); die Testdaten kennen noch keine Prozesse. */
    assignStation(stepId, stationId, expectedRevision, reason = null) {
        return call(
            () => { throw { status: 400, code: 'DEMO', detail: null }; },
            (h, o) => h.put(`${BASE}/step/${stepId}/station`, { stationId, expectedRevision, reason }, o),
        );
    },

    // ---------------- 0.8 ----------------

    /** 0.8: Vorschau des Umleitens (reroutePlan), ändert nichts. Testdaten: Beispiel „neu drucken“ aus dem Vertrag. */
    reroutePreview(stepId, toStationId, followUp = 'recommended') {
        return call(
            (d) => {
                const plan = d.fixtures.reroutePreview;
                return { ...plan, fromStepId: stepId, followUp, steps: followUp === 'none' ? plan.steps.filter((s) => s.kind !== 'new_follow_up') : plan.steps };
            },
            (h, o) => h.post(`${BASE}/step/${stepId}/reroute-preview`, { toStationId, followUp }, o),
        );
    },

    /** 0.8.1: Ziele für das Umleiten (alle aktiven Stationen, auch für Mitarbeiter mit Zuordnung), nach Prozess sortiert. */
    rerouteTargets() {
        return call(
            (d) => JSON.parse(JSON.stringify(d.fixtures.rerouteTargets)),
            (h, o) => h.get(`${BASE}/stations/targets`, o),
        );
    },

    /** 0.8: Umleiten bzw. Verschieben (stepReroute); Antwort ist die Akte. In den Testdaten nicht möglich. */
    reroute(stepId, { expectedStatus, expectedRevision, toStationId, reasonCode, note = null, followUp = 'recommended' }) {
        return call(
            () => { throw { status: 400, code: 'DEMO', detail: null }; },
            (h, o) => h.post(`${BASE}/step/${stepId}/reroute`, { expectedStatus, expectedRevision, toStationId, reasonCode, note, followUp }, o),
        );
    },

    // ---------------- 0.12 (N6a Sammelversand) ----------------

    /** 0.12: Versand-Ansicht einer Bestellung (shippingView). Testdaten: Beispiel „2 von 3 da“ aus dem Vertrag. */
    shippingView(orderId) {
        return call(
            (d) => JSON.parse(JSON.stringify(d.fixtures.shippingView)),
            (h, o) => h.get(`${BASE}/shipping/order/${orderId}`, o),
        );
    },

    /**
     * 0.12: Aktion an einer Sendungsgruppe; Antwort ist die neue Versand-Ansicht.
     * action: move ({jobIds, toGroupId, note}), release ({reasonCode, note}), finish ({trackingCodes, notifyCustomer, note}),
     * pickup-ready ({note}); 0.13 start ({note}), finish/pickup-ready zusätzlich mit quantities [{jobId, quantity}] und
     * checklists [{stepId, checklist}]; expectedRevision = revision der Gruppe. In den Testdaten nicht möglich.
     */
    shipmentGroup(groupId, action, body, expectedRevision) {
        return call(
            () => { throw { status: 400, code: 'DEMO', detail: null }; },
            (h, o) => h.post(`${BASE}/shipment-group/${groupId}/${action}`, { ...body, expectedRevision }, o),
        );
    },

    /** 0.21: Vorschläge für Sammelformen an einer Maschine (admin-gang.schema.json#/$defs/candidates). */
    gangCandidates(stationId) {
        return call(
            () => ({ station: null, suggestions: [], openGangs: [], single: [] }),
            (h, o) => h.get(`${BASE}/station/${stationId}/gang-candidates`, o),
        );
    },

    /** 0.21: Sammelform lesen; Antwort {gang, warnings}. */
    gang(gangId) {
        return call(
            () => { throw { status: 404, code: 'DEMO', detail: null }; },
            (h, o) => h.get(`${BASE}/gang/${gangId}`, o),
        );
    },

    /** 0.21: Sammelform bilden {stationId, jobIds, note}; Antwort {gang, warnings}. */
    gangCreate(body) {
        return call(
            () => { throw { status: 400, code: 'DEMO', detail: null }; },
            (h, o) => h.post(`${BASE}/gang`, body, o),
        );
    },

    /**
     * 0.21: Aktion an einer Sammelform: jobs ({jobIds}), leave ({jobId, reason}), dissolve ({reason}),
     * start ({stationId, note}), finish ({stationId, note, checklists}); expectedRevision = revision der Sammelform.
     */
    gangAction(gangId, action, body, expectedRevision) {
        return call(
            () => { throw { status: 400, code: 'DEMO', detail: null }; },
            (h, o) => h.post(`${BASE}/gang/${gangId}/${action}`, { ...body, expectedRevision }, o),
        );
    },

    /** 0.4: Kennzahlen für ganze Tage (YYYY-MM-DD, Europe/Berlin); ohne Angabe die letzten 30 Tage. */
    metrics(from = null, to = null) {
        const params = {};
        if (from) {
            params.from = from;
        }
        if (to) {
            params.to = to;
        }
        return call((d) => d.metrics(), (h, o) => h.get(`${BASE}/metrics`, { ...o, params }));
    },

    /**
     * 0.14: „Ersatz produzieren“ (ld_opus.planner): { reason, quantity, kind, dueDate, express, expectedRevision }.
     * Antwort 201 = Akte des neuen Jobs.
     */
    replacement(jobId, request) {
        return call(
            (d) => d.replacement(jobId, request, currentActor()),
            (h, o) => h.post(`${BASE}/job/${jobId}/replacement`, request, o),
        );
    },

    ticket(jobId) {
        // Das PDF entsteht synchron; der erste Laufzettel nach einem Cache-Leeren braucht im Test 46 s. Mit den 30 s des
        // Admin-Clients bräche die Oberfläche ab, der Server legte den Laufzettel trotzdem an (beim Wiederholen doppelt).
        return call(
            (d) => d.ticket(jobId, currentActor()),
            (h, o) => h.post(`${BASE}/job/${jobId}/ticket`, {}, { ...o, timeout: TICKET_TIMEOUT_MS }),
        );
    },

    /**
     * PDF über Shopwares Dokument-Route (Recht document:read) holen und in neuem Tab öffnen.
     * In den Testdaten gibt es kein PDF – dann false.
     */
    async openDocument(documentId, deepLinkCode) {
        if ((await detectMode()) === 'demo') {
            return false;
        }
        const { data } = await http().get(`/_action/document/${documentId}/${deepLinkCode}`, { headers: headers(), responseType: 'blob' });
        const url = window.URL.createObjectURL(data);
        window.open(url, '_blank', 'noopener');
        window.setTimeout(() => window.URL.revokeObjectURL(url), 60000);
        return true;
    },
};

/** Aktionen, die Zähler und Hinweise der linken Leiste ändern (Admin-Design 3.0, DESIGN.md 7.18). */
const CHANGING = ['start', 'finish', 'block', 'unblock', 'skip', 'addStep', 'move', 'assignStation', 'reroute', 'shipmentGroup', 'replacement', 'gangCreate', 'gangAction'];
const REFRESH_DELAY_MS = 400;
let refreshTimer = null;

/**
 * Nach einer erfolgreichen Aktion Leiste und Hinweise neu laden (window.ldAdminWorkspaces.refresh). Entprellt, damit
 * Sammelaktionen (viele Starts nacheinander) nur einmal neu laden. Ohne Rahmen (Registry fehlt) passiert nichts.
 */
export function refreshWorkspaces() {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        api.navStations.reset();
        window.ldAdminWorkspaces?.refresh?.();
    }, REFRESH_DELAY_MS);
}

/**
 * Stationsliste für die linke Leiste (Einträge, Zähler, Hinweise in einer Abfrage, DESIGN.md 7.18). Es gibt keine eigene
 * Zählroute; GET stations liefert die Zahlen aller sichtbaren Stationen ohne Joblisten.
 */
api.navStations = sharedLoader(() => api.stations().then((response) => response.stations || []), 3000);

CHANGING.forEach((name) => {
    const action = api[name];
    api[name] = (...args) => action.apply(api, args).then((result) => {
        refreshWorkspaces();
        return result;
    });
});

export default api;

/** Angemeldeter Benutzer als Akteur fürs Protokoll der Testdaten. */
export function currentActor() {
    const user = Shopware.Store.get('session').currentUser;
    const name = user ? (`${user.firstName || ''} ${user.lastName || ''}`.trim() || user.username) : 'Test';
    return { type: 'user', name, userId: user?.id || null };
}
