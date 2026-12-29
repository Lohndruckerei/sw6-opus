/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Dringlichkeit je Position (ab 4.7, DESIGN.md 7.35, Testtag 15.12. Punkt 7): gemeinsame Regel für Chip und Ampel.
 *
 * Stufe (`level`): 'red' = heute fällig, überfällig oder höchstens 0,5 AT gebucht; 'yellow' = morgen fällig oder höchstens 1 AT;
 * sonst 'none'. Maßgeblich ist die Restzeit bis zum Versandtermin bzw. Datenschluss (`due`), nicht nur die gebuchte
 * Produktionszeit: auch ein 5-AT-Auftrag wird rot, wenn er liegen geblieben ist. Tage zählen als Kalendertage in Europe/Berlin.
 *
 * Die Vorlage bleibt datenfrei: Produktionszeit (Mensura) und Termin liefern die Plugins; die Ampel im Kopf fragt die
 * angemeldeten Quellen (registerUrgencySource, z. B. Ordo je Arbeitsplatz).
 */
import { berlinParts, isoDay } from './clock';

export const URGENCY_LEVELS = ['red', 'yellow', 'none'];

/** Kalendertag (YYYY-MM-DD) eines Zeitpunkts oder Datums in Europe/Berlin; Datum ohne Uhrzeit gilt unverändert. */
export function berlinDay(value) {
    if (!value) {
        return null;
    }
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return value;
    }
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) {
        return null;
    }
    const parts = berlinParts(date);

    return isoDay(parts.year, parts.month, parts.day);
}

/** Kalendertage von `today` bis `due` (0 = heute, 1 = morgen, negativ = überfällig); null ohne Termin. */
export function daysUntil(due, today = null) {
    const dueDay = berlinDay(due);
    const todayDay = berlinDay(today || new Date());
    if (!dueDay || !todayDay) {
        return null;
    }

    return Math.round((Date.parse(`${dueDay}T00:00:00Z`) - Date.parse(`${todayDay}T00:00:00Z`)) / 86400000);
}

/**
 * Stufe aus gebuchter Produktionszeit (`days` in AT) und Termin (`due`). Beides ist optional; ohne beides 'none'.
 * `today` nur zum Testen (Standard: jetzt).
 */
export function urgencyLevel({ days = null, due = null, today = null } = {}) {
    const left = daysUntil(due, today);
    const booked = days === null || days === undefined || days === '' ? null : Number(days);
    if ((left !== null && left <= 0) || (booked !== null && booked <= 0.5)) {
        return 'red';
    }
    if ((left !== null && left === 1) || (booked !== null && booked <= 1)) {
        return 'yellow';
    }

    return 'none';
}

/** Rang zum Sortieren „dringend zuerst“ (kleiner = dringender): rot 0, gelb 1, sonst 2; bei gleicher Stufe früherer Termin zuerst. */
export function urgencyRank(item, today = null) {
    const level = urgencyLevel({ days: item?.days, due: item?.due, today });
    const left = daysUntil(item?.due, today);

    return URGENCY_LEVELS.indexOf(level) * 1000 + (left === null ? 999 : Math.max(-99, Math.min(left, 99)) + 100);
}

/** Vergleichsfunktion für Array.sort: dringende Positionen zuerst. */
export function byUrgency(a, b) {
    return urgencyRank(a) - urgencyRank(b);
}

// ---------- Quellen für die Ampel im Kopf ----------
function state() {
    if (!window.ldAdminUrgency) {
        window.ldAdminUrgency = { sources: {}, listeners: new Set() };
    }

    return window.ldAdminUrgency;
}

/**
 * Meldet die Dringlichkeits-Zahlen eines Plugins für die Ampel im Kopf an:
 *   registerUrgencySource({ key: 'ordo', load: async () => ({ red: 2, yellow: 5 }), open: (level) => router.push(...) })
 * `load` zählt die dringenden Positionen des eigenen Arbeitsplatzes; `open(level)` zeigt die gefilterte Liste
 * (level 'red' | 'yellow'). Eine erneute Anmeldung mit demselben `key` ersetzt die alte.
 */
export function registerUrgencySource({ key, load, open } = {}) {
    if (!key || typeof load !== 'function') {
        return;
    }
    const shared = state();
    shared.sources[key] = { load, open: typeof open === 'function' ? open : null };
    shared.listeners.forEach((listener) => listener());
}

/** Zahlen aller Quellen: { red, yellow, source } – `source` ist die erste mit Treffern der schlimmsten Stufe. */
export async function loadUrgency() {
    const { sources } = state();
    const total = { red: 0, yellow: 0, source: null, sourceLevel: null };
    await Promise.all(Object.entries(sources).map(async ([key, source]) => {
        try {
            const counts = await source.load();
            const red = Math.max(0, Number(counts?.red) || 0);
            const yellow = Math.max(0, Number(counts?.yellow) || 0);
            total.red += red;
            total.yellow += yellow;
            const level = red ? 'red' : (yellow ? 'yellow' : null);
            if (level && (!total.sourceLevel || (level === 'red' && total.sourceLevel === 'yellow'))) {
                total.source = key;
                total.sourceLevel = level;
            }
        } catch {
            // Quelle ohne Antwort zählt nicht
        }
    }));

    return total;
}

/** Öffnet die gefilterte Liste der Quelle `key` zur Stufe `level`; false, wenn die Quelle das nicht kann. */
export function openUrgency(key, level) {
    const source = state().sources[key];
    if (!source?.open) {
        return false;
    }
    source.open(level);

    return true;
}

/** Hört auf neue Anmeldungen (für die Ampel); gibt eine Funktion zum Abmelden zurück. */
export function onUrgencySources(listener) {
    const shared = state();
    shared.listeners.add(listener);

    return () => shared.listeners.delete(listener);
}

export function hasUrgencySources() {
    return Object.keys(state().sources).length > 0;
}
