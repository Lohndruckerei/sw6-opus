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
