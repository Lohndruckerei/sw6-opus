/**
 * Darstellung der Status aus dem Vertrag (docs/contract/schema/admin-job.schema.json) mit den Bausteinen des
 * Admin-Designs: nie nur Farbe, immer Wort (Snippet) und Icon/Punkt.
 */
export const STEP_DESIGN = {
    waiting: 'off',
    in_progress: 'warn',
    done: 'ok',
    blocked: 'err',
    skipped: 'off',
};

export const JOB_DESIGN = {
    waiting: 'off',
    in_progress: 'warn',
    blocked: 'err',
    done: 'ok',
    cancelled: 'off',
};

/** Ampel; `normal` und `none` zeigen kein Status-Pill, nur den Termin. */
export const URGENCY_DESIGN = {
    overdue: 'err',
    today: 'warn',
};

/**
 * Spalten der Stationsansicht in dieser Reihenfolge (queueResponse). „Angehalten“ (z. B. Datentausch mit Proba,
 * später „Problem melden“) erscheint nur, wenn dort etwas steht.
 */
export const COLUMNS = [
    { key: 'waiting', icon: 'regular-clock', count: 'waiting' },
    { key: 'inProgress', icon: 'regular-play', count: 'inProgress' },
    { key: 'blocked', icon: 'regular-ban', count: 'blocked', hideEmpty: true },
    { key: 'done', icon: 'regular-checkmark-s', count: 'doneToday' },
];

/** Aktionen je Recht (Vertrag 0.3, 0.7 assignStation); der Server filtert ebenso, die Oberfläche blendet zusätzlich aus. */
export const WORKER_ACTIONS = ['start', 'finish', 'block', 'unblock', 'ticket', 'reroute'];
export const PLANNER_ACTIONS = ['skip', 'move', 'addStep', 'assignStation'];

export function permittedActions(list, { canWork = false, canPlan = false } = {}) {
    return (list || []).filter((a) => (WORKER_ACTIONS.includes(a) && canWork) || (PLANNER_ACTIONS.includes(a) && canPlan));
}

/** Gründe für „Problem melden“ (Vertrag 0.3, stepBlock.reasonCode). */
export const BLOCK_REASONS = ['data_error', 'material_missing', 'misprint', 'machine_defect', 'other'];

/** Neu laden der Stationsliste (ms), solange das Fenster sichtbar ist. */
export const REFRESH_MS = 30000;

/** Zuletzt gewählte Station je Browser (Komfort, keine Berechtigung). */
export const LAST_STATION_KEY = 'ld-opus.last-station';
/** Zuletzt gewählte Stationen für den Wechsler (DESIGN 7.14), JSON-Liste mit höchstens 3 IDs. */
export const RECENT_STATIONS_KEY = 'ld-opus.stations.recent';

/**
 * 0.12 (N6a): Sammelversand. Status der Sendungsgruppe (admin-shipping.schema.json#/$defs/groupStatus): „sammelt“ gelb,
 * „vollständig“ und „versendet/abholbereit“ grün – immer mit Wort.
 */
export const GROUP_DESIGN = {
    collecting: 'warn',
    ready: 'ok',
    done: 'ok',
};

/** Gründe für „Trotzdem freigeben“ (groupRelease.reasonCode); Teillieferung ist vorgegeben. */
export const RELEASE_REASONS = ['partial_delivery', 'other'];

/** Sendungsnummern je „Versand fertig“ (groupFinish.trackingCodes, maxItems) und Länge je Nummer. */
export const TRACKING_MAX = 20;
export const TRACKING_MAX_LENGTH = 64;

/**
 * Feste Carrier-Farben aus dem Admin-Design (DESIGN.md 3, Versanddienstleister). Die Versandart kommt als Name
 * (shippingMethod.name), daher Erkennung am Namen; unbekannte Carrier ohne Farbe (Chip in c4).
 */
const CARRIER_COLORS = [['gls', 'c1'], ['dpd', 'c2'], ['dhl', 'c3'], ['ups', 'c4']];

export function carrierColor(name) {
    const lower = String(name || '').toLowerCase();
    return CARRIER_COLORS.find(([key]) => new RegExp(`\\b${key}\\b`).test(lower))?.[1] || 'c4';
}

/**
 * Sendungsnummern aus einem Freitext lesen: getrennt durch Zeilenumbruch, Leerzeichen, Komma oder Semikolon, ohne
 * Doppelte, Reihenfolge wie eingegeben. Ergebnis für groupFinish.trackingCodes (Prüfung der Länge macht der Aufrufer).
 */
export function parseTrackingCodes(text) {
    return [...new Set(String(text || '').split(/[\s,;]+/).map((c) => c.trim()).filter(Boolean))];
}
