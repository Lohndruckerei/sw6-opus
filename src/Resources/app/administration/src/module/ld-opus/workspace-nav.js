/**
 * Linke Leiste „Arbeitsplätze“ für Opus (Admin-Design 3.0, DESIGN.md 7.18): Einträge, Zähler und Hinweise aus der
 * Stationsliste (GET stations, nur die Stationen, die der Benutzer sieht). Reine Funktionen ohne Shopware, damit sie
 * sich ohne Administration testen lassen (tests/Administration/workspace-nav.test.mjs).
 */

export const WORKSPACE_ROUTE = 'ld.opus.workspace';

/** Namen der Einrichtungs-Einträge (stehen unter „Einrichtung“, `setup: true`). */
export const SETUP_ENTRY = 'setup';
export const METRICS_ENTRY = 'metrics';

function sorted(stations) {
    return [...(stations || [])].sort((a, b) => (a?.position ?? 0) - (b?.position ?? 0));
}

function openOf(counts) {
    const c = counts || {};
    return (c.waiting || 0) + (c.inProgress || 0) + (c.blocked || 0);
}

/**
 * Einträge: je Station einer (Name = Stations-ID, Beschriftung = Stationsname), danach Kennzahlen (nur mit Recht) und
 * Einrichtung als `setup`. Die Stationsauswahl oben gibt es nicht mehr, die Leiste ersetzt sie.
 * U1 (Korrekturen vor Neuaufbau): Die Einrichtung steht nur in der Leiste, wer dort etwas pflegen darf (`canSetup`:
 * ld_opus.admin oder ld_opus.planner). Wer an den Maschinen arbeitet oder nur ansieht, bekommt keinen Eintrag, der zu
 * grauen Knöpfen führt (KONZEPT-STATIONEN 11.10: nicht erlaubte Knöpfe ausblenden).
 * Welle 5 (Admin-Design 4.4, DESIGN.md 7.18): Einrichtungs-Einträge tragen ihr Recht (`setupPrivilege`): Kennzahlen
 * ld_opus.metrics, Einrichtung das vorhandene von ld_opus.admin bzw. ld_opus.planner – so sehen auch Einrichter ohne
 * Mitarbeiter-Recht die Einträge.
 */
export function buildEntries(stations, { canMetrics = false, canSetup = false, setupPrivilege = 'ld_opus.planner' } = {}) {
    const entries = sorted(stations).map((station) => ({
        name: station.id,
        label: station.name,
        icon: station.icon || 'regular-cog',
        to: { name: WORKSPACE_ROUTE, params: { stationId: station.id } },
    }));
    if (canMetrics) {
        entries.push({
            name: METRICS_ENTRY, label: 'ld-opus.metrics.button', icon: 'regular-chart-line', setup: true, setupPrivilege: 'ld_opus.metrics',
            to: { name: 'ld.opus.metrics' },
        });
    }
    if (canSetup) {
        entries.push({
            name: SETUP_ENTRY, label: 'ld-opus.setup.button', icon: 'regular-cog', setup: true, setupPrivilege,
            to: { name: 'ld.opus.setup', params: { tab: 'stationen' } },
        });
    }

    return entries;
}

/** Zähler je Station: offene Schritte (wartet, in Arbeit, angehalten); Warnung bei Überfälligem oder Angehaltenem. */
export function buildCounts(stations) {
    return Object.fromEntries((stations || []).map((station) => {
        const c = station.counts || {};
        return [station.id, { count: openOf(c), warn: (c.overdue || 0) > 0 || (c.blocked || 0) > 0 }];
    }));
}

/**
 * 0.18: Zähler der Ordo-Stationen vom Typ `opus.station` (DESIGN.md 7.20): Summe der Opus-Maschinen aus `config.opusStationIds`,
 * Warnton, wenn eine warnt; ohne sichtbare Maschine `count: null` (unbekannt).
 */
export function stationTypeCounts(stations, counts) {
    return Object.fromEntries((stations || []).map((station) => {
        const values = (station?.config?.opusStationIds || []).map((id) => counts?.[String(id)]).filter((v) => v && typeof v.count === 'number');
        return [station.id, values.length
            ? { count: values.reduce((sum, v) => sum + v.count, 0), warn: values.some((v) => v.warn) }
            : { count: null }];
    }));
}

/**
 * Hinweise je Station: überfällige Jobs (err) und angehaltene Jobs (warn); Klick öffnet die Station. `tc(key, n, values)`
 * übersetzt (Shopware-Snippets). Die Zahl steht im Text, damit der Streifen bei einer Änderung wieder erscheint (7.18).
 */
export function buildNotices(stations, tc) {
    const notices = [];
    sorted(stations).forEach((station) => {
        const c = station.counts || {};
        const to = { name: WORKSPACE_ROUTE, params: { stationId: station.id } };
        if ((c.overdue || 0) > 0) {
            notices.push({
                key: `opus.overdue.${station.id}`,
                level: 'err',
                text: tc('ld-opus.notices.overdue', c.overdue, { n: c.overdue, station: station.name }),
                to,
            });
        }
        if ((c.blocked || 0) > 0) {
            notices.push({
                key: `opus.blocked.${station.id}`,
                level: 'warn',
                text: tc('ld-opus.notices.blocked', c.blocked, { n: c.blocked, station: station.name }),
                to,
            });
        }
    });

    return notices;
}

/**
 * Eine Abfrage für Einträge, Zähler und Hinweise: Die Leiste fragt alle drei kurz nacheinander ab (alle 60 s und nach
 * refresh). `load` wird höchstens einmal je `ttlMs` aufgerufen; ein Fehler wird nicht gemerkt; `reset()` verwirft den Stand.
 */
export function sharedLoader(load, ttlMs = 5000, now = () => Date.now()) {
    let cached = null;
    let at = 0;

    const get = () => {
        if (!cached || now() - at > ttlMs) {
            at = now();
            cached = Promise.resolve().then(load).catch((error) => {
                cached = null;
                throw error;
            });
        }
        return cached;
    };
    /** Nach einer Aktion: nächste Abfrage lädt frisch. */
    get.reset = () => {
        cached = null;
    };

    return get;
}
