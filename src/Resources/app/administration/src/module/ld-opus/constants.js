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

/** 0.31: Stufen für den Produktionsweg (README 0.31 §3), Reihenfolge der Auswahl */
export const ROUTE_LEVELS = ['view', 'open_steps', 'full'];
