/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { apiClient } from './api';

/**
 * Kopf des Arbeitsplatzes (ab 4.6, DESIGN.md 7.33, KONZEPT-STATIONEN §11.12): Uhrzeit, Datum, KW, Datenschluss und Monatskalender.
 *
 * Quellen, beide lose eingebunden (fehlt das Plugin oder gibt es einen Fehler, bleibt nur Datum und Uhrzeit):
 * - Datenschluss: Mensura `GET /api/_action/ld-mensura/data-cutoff` (Mensura INTEGRATION.md 10). Zwischengespeichert bis `deadline`,
 *   danach neu gefragt; der Versatz zwischen Server-`now` und Browseruhr gleicht die Uhr ab.
 * - Kalender: Ordo `GET /api/_action/ld-ordo/calendar/days?from=&to=` (Ordo-Vertrag 1.29, 5.19.3/5.19.4), je Monat gemerkt.
 *   Ohne Ordo zeigt der Kalender nur Wochenenden.
 *
 * Gefragt wird nur, wenn das Plugin aktiv ist (`pluginActive`): So entstehen ohne Mensura bzw. Ordo keine 404 in der Konsole.
 * Der Zustand liegt in `window.ldAdminClock` und gilt für alle Plugin-Kopien (der Rahmen wird bei jedem Seitenwechsel neu gebaut).
 */
export const CLOCK_TIME_ZONE = 'Europe/Berlin';

const CUTOFF_RETRY_MS = 10 * 60 * 1000;   // nach einem Fehler erst nach 10 min wieder fragen
const CUTOFF_MIN_MS = 60 * 1000;          // höchstens einmal je Minute

function state() {
    if (!window.ldAdminClock) {
        window.ldAdminClock = { offset: 0, cutoff: null, cutoffAt: 0, cutoffPromise: null, months: {}, region: null };
    }

    return window.ldAdminClock;
}

/**
 * Ist ein Plugin mit Administration aktiv? `name` = Bundle-Name, z. B. 'LdMensura'. Shopware nennt die aktiven Bundles in
 * `Shopware.Context.app.config.bundles`; fehlt die Liste (sehr frühe Anfrage), gilt das Plugin als aktiv.
 */
export function pluginActive(name) {
    const bundles = Shopware.Context?.app?.config?.bundles;
    if (!bundles || typeof bundles !== 'object' || !Object.keys(bundles).length) {
        return true;
    }

    return Object.prototype.hasOwnProperty.call(bundles, name);
}

/** Jetzt nach Serveruhr (Browseruhr + Versatz aus der letzten Mensura-Antwort). */
export function serverNow() {
    return new Date(Date.now() + state().offset);
}

/** Teile eines Zeitpunkts in Europe/Berlin: { year, month, day, hour, minute, weekday (1 = Mo) }. */
export function berlinParts(date = serverNow()) {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
        timeZone: CLOCK_TIME_ZONE, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
        weekday: 'short', hourCycle: 'h23',
    }).formatToParts(date).map((part) => [part.type, part.value]));
    const weekdays = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 };

    return {
        year: +parts.year, month: +parts.month, day: +parts.day, hour: +parts.hour, minute: +parts.minute,
        weekday: weekdays[parts.weekday] || 1,
    };
}

/** 'JJJJ-MM-TT' aus Jahr, Monat (1–12), Tag. */
export function isoDay(year, month, day) {
    const utc = new Date(Date.UTC(year, month - 1, day));

    return utc.toISOString().slice(0, 10);
}

/** ISO-Kalenderwoche eines Tages 'JJJJ-MM-TT'. */
export function isoWeek(day) {
    const date = new Date(`${day}T00:00:00Z`);
    const weekday = date.getUTCDay() || 7;
    date.setUTCDate(date.getUTCDate() + 4 - weekday);
    const yearStart = new Date(Date.UTC(date.getUTCFullYear(), 0, 1));

    return Math.ceil(((date - yearStart) / 86400000 + 1) / 7);
}

/**
 * Nächster Datenschluss (Mensura) oder null (kein Mensura, Fehler, kein Annahmetag). Antwort wie Mensura INTEGRATION.md 10;
 * gemerkt bis `deadline`, Fehler 10 min. `force` fragt neu (höchstens einmal je Minute).
 */
export function loadCutoff({ force = false } = {}) {
    const clock = state();
    if (!pluginActive('LdMensura')) {
        return Promise.resolve(null);
    }
    if (clock.cutoffPromise) {
        return clock.cutoffPromise;
    }
    const age = Date.now() - clock.cutoffAt;
    const deadline = clock.cutoff?.deadline ? new Date(clock.cutoff.deadline).getTime() : null;
    const expired = !!deadline && serverNow().getTime() > deadline;
    if (clock.cutoffAt && age < CUTOFF_MIN_MS) {
        return Promise.resolve(clock.cutoff);
    }
    if (clock.cutoffAt && !force && !expired && age < (deadline ? Infinity : CUTOFF_RETRY_MS)) {
        return Promise.resolve(clock.cutoff);
    }

    const requested = Date.now();
    clock.cutoffPromise = apiClient('/_action/ld-mensura').get('/data-cutoff')
        .then((data) => {
            const valid = data && typeof data.cutoff === 'string';
            if (valid && data.now) {
                const server = new Date(data.now).getTime();
                if (!Number.isNaN(server)) {
                    // Laufzeit der Anfrage halbieren; Abweichungen unter 2 s ignorieren (Uhr springt sonst bei jeder Antwort)
                    const offset = server - (requested + (Date.now() - requested) / 2);
                    clock.offset = Math.abs(offset) < 2000 ? 0 : offset;
                }
            }
            clock.cutoff = valid ? data : null;

            return clock.cutoff;
        })
        .catch(() => {
            clock.cutoff = null;

            return null;
        })
        .finally(() => {
            clock.cutoffAt = Date.now();
            clock.cutoffPromise = null;
        });

    return clock.cutoffPromise;
}

/**
 * Tage eines Bereichs aus Ordo (5.19.3) als Objekt { 'JJJJ-MM-TT': Tag } oder null (kein Ordo, Fehler).
 * `key` = Merkname (z. B. Monat '2026-12'); der Bereich darf höchstens 400 Tage umfassen.
 */
export function loadCalendar(key, from, to) {
    const clock = state();
    if (!pluginActive('LdOrdo')) {
        return Promise.resolve(null);
    }
    if (clock.months[key]) {
        return clock.months[key];
    }
    clock.months[key] = apiClient('/_action/ld-ordo').get('/calendar/days', { params: { from, to } })
        .then((data) => {
            clock.region = data?.regionName || data?.region || clock.region;
            const days = {};
            (data?.days || []).forEach((day) => {
                days[day.date] = day;
            });

            return days;
        })
        .catch(() => {
            // Fehler nicht merken: beim nächsten Öffnen erneut versuchen
            delete clock.months[key];

            return null;
        });

    return clock.months[key];
}

/** Region des Kalenders („Bayern“), sobald Ordo einmal geantwortet hat. */
export function calendarRegion() {
    return state().region;
}
