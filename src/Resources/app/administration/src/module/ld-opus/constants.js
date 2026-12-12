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

/** Aktionen je Recht (Vertrag 0.3, 0.7 assignStation, 0.14 replacement); der Server filtert ebenso, die Oberfläche blendet zusätzlich aus. */
export const WORKER_ACTIONS = ['start', 'finish', 'block', 'unblock', 'ticket', 'reroute'];
export const PLANNER_ACTIONS = ['skip', 'move', 'addStep', 'assignStation', 'replacement'];

export function permittedActions(list, { canWork = false, canPlan = false } = {}) {
    return (list || []).filter((a) => (WORKER_ACTIONS.includes(a) && canWork) || (PLANNER_ACTIONS.includes(a) && canPlan));
}

/** Gründe für „Problem melden“ (Vertrag 0.3, stepBlock.reasonCode). */
export const BLOCK_REASONS = ['data_error', 'material_missing', 'misprint', 'machine_defect', 'other'];

/** Neu laden der Stationsliste (ms), solange das Fenster sichtbar ist. */
export const REFRESH_MS = 30000;

/** Zuletzt gewählte Station je Browser (Komfort, keine Berechtigung). */
export const LAST_STATION_KEY = 'ld-opus.last-station';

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
 * (shippingMethod.name), daher Erkennung am Namen. Deutsche Post wie DHL in c3 (Admin-Design 1.8.2); unbekannte Carrier
 * bekommen den neutralen Chip, bis sie in DESIGN.md eingetragen sind.
 */
const CARRIER_COLORS = [['gls', 'c1'], ['dpd', 'c2'], ['dhl', 'c3'], ['post', 'c3'], ['ups', 'c4']];

export function carrierColor(name) {
    const lower = String(name || '').toLowerCase();
    return CARRIER_COLORS.find(([key]) => new RegExp(`\\b${key}\\b`).test(lower))?.[1] || 'neutral';
}

/**
 * Sendungsnummern aus einem Freitext lesen: getrennt durch Zeilenumbruch, Leerzeichen, Komma oder Semikolon, ohne
 * Doppelte, Reihenfolge wie eingegeben. Ergebnis für groupFinish.trackingCodes (Prüfung der Länge macht der Aufrufer).
 */
export function parseTrackingCodes(text) {
    return [...new Set(String(text || '').split(/[\s,;]+/).map((c) => c.trim()).filter(Boolean))];
}

/**
 * Codes aus Vecturas Vertrag (sendungen.md Abschnitt 1): Warnungen von registerExternal und Fehlercodes der Ablehnung.
 * Je Code gibt es den Text `ld-opus.shipping.vectura.<code>.text` (ohne Platzhalter) und, wenn Vectura Felder mitliefert
 * (heute nicht im Opus-Vertrag, nur code und detail), `….withData` mit Platzhaltern.
 */
export const VECTURA_CODES = {
    carrier_unknown: ['trackingCode'],
    tracking_code_invalid: ['trackingCode'],
    quantity_exceeded: ['ordered', 'reported'],
    duplicate_tracking: ['trackingCodes'],
    order_not_found: [],
    line_item_not_found: [],
    delivery_not_found: [],
};

/**
 * Lesbarer Text zu einer Warnung bzw. einem Fehler von Vectura ({ code, detail, … }). Bekannter Code: unser Text
 * (mit Platzhaltern, wenn alle Felder da sind; Felder direkt oder unter params). Hat ein Fehler einen eigenen Grund
 * (detail), steht er dahinter – außer mit { withDetail: false }, wenn er schon an anderer Stelle steht. Unbekannter
 * Code: detail bzw. der Code selbst.
 */
export function vecturaText(tc, item, { withDetail = true } = {}) {
    const code = item?.code || '';
    const fields = VECTURA_CODES[code];
    const detail = String(item?.detail || '').trim();
    if (!fields) {
        return detail || code;
    }
    const source = { ...item, ...(item.params || {}) };
    const values = {};
    fields.forEach((f) => {
        const v = source[f];
        if (v !== undefined && v !== null && v !== '' && !(Array.isArray(v) && !v.length)) {
            values[f] = Array.isArray(v) ? v.join(', ') : String(v);
        }
    });
    const key = fields.length && Object.keys(values).length === fields.length ? 'withData' : 'text';
    const text = tc(`ld-opus.shipping.vectura.${code}.${key}`, 0, values);
    return withDetail && detail && !text.includes(detail) ? `${text} (${detail})` : text;
}

/**
 * R21-1: Klartext von Vectura bzw. Opus Kern zu einer Meldung (detail, z. B. „Position 10011-1 „Aufkleber rund“: bestellt
 * 500, gemeldet 600“) als eigene Zeile unter unserem Text. null, wenn leer, wenn unser Text ihn schon enthält (unbekannter
 * Code zeigt detail selbst) oder wenn er in einem der Texte aus except schon steht (z. B. die Meldung oben im Dialog).
 */
export function vecturaDetail(tc, item, except = []) {
    const detail = String(item?.detail || '').trim();
    if (!detail) {
        return null;
    }
    const text = vecturaText(tc, item, { withDetail: false });
    return [text, ...except].some((t) => String(t || '').includes(detail)) ? null : detail;
}

/**
 * B4 „Heute fällig“ (Bedienung Runde 2): Standardfilter der Warteschlange. Sichtbar sind Überfälliges, heute Fälliges und
 * Jobs ohne Termin (wie im Versand-Arbeitsplatz von Vectura); „Alle“ zeigt auch später Fälliges. Die Reihenfolge nach
 * Dringlichkeit liefert der Server.
 */
export const DUE_SOON = ['overdue', 'today', 'none'];

export function isDueSoon(item) {
    return DUE_SOON.includes(item?.job?.urgency || 'none');
}

/**
 * Dunkelmodus (DESIGN.md 7.19): Job-Arten haben frei gewählte Datenfarben (z. B. „#2b2b33“). Der Chip tönt Fläche und Schrift
 * mit dieser Farbe; bei sehr dunklen Farben wäre die Schrift im Dunkelmodus, bei sehr hellen im hellen Modus kaum lesbar.
 * `colorTone` sagt, ob eine Farbe sehr dunkel (`dark`) oder sehr hell (`light`) ist; der Chip nimmt dann mehr Textfarbe des
 * Themes (opus.scss, .lu-kind-chip.is--dark-color / .is--light-color). Relative Helligkeit nach WCAG.
 */
export function colorTone(hex) {
    const match = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(hex || '').trim());
    if (!match) {
        return null;
    }
    const digits = match[1].length === 3 ? match[1].split('').map((d) => d + d).join('') : match[1];
    const channel = (offset) => {
        const value = parseInt(digits.slice(offset, offset + 2), 16) / 255;
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    };
    const luminance = 0.2126 * channel(0) + 0.7152 * channel(2) + 0.0722 * channel(4);
    if (luminance < 0.08) {
        return 'dark';
    }
    return luminance > 0.4 ? 'light' : null;
}
