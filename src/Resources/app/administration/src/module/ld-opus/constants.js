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

/** Neu laden der Stationsliste (ms), solange das Fenster sichtbar ist. */
export const REFRESH_MS = 30000;

/** Zuletzt gewählte Station je Browser (Komfort, keine Berechtigung). */
export const LAST_STATION_KEY = 'ld-opus.last-station';
