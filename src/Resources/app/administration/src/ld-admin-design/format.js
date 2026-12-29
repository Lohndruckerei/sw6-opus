/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Formate für alle Plugins (ab 4.4, DESIGN.md 7.26, Korrektur AD1): Geld, Zahl, Prozent, Größe, Dauer, Datum, Uhrzeit.
 *
 *   import { formatMoney, formatDate, formatDateTime, formatTime } from '../../ld-admin-design/format';
 *
 * Regeln:
 * - **Sprache** immer die des Admin-Benutzers (`session.currentLocale`), nie fest `'de-DE'`.
 * - **Zeitzone** immer die des Benutzers (`currentUser.timeZone`, in Shopware je Benutzer gepflegt); fehlt sie oder steht sie auf UTC
 *   (Altlast der Testbenutzer), gilt **Europe/Berlin**. Zeitpunkte vom Server sind UTC (`2026-12-15T23:30:00.000+00:00`) und werden
 *   umgerechnet, nicht abgeschnitten.
 * - **Kalendertage** (`'2026-12-15'`, z. B. Liefertermin, Fälligkeit) haben keine Zeitzone und werden nie umgerechnet.
 * - Leere Werte ergeben `'–'` (Gedankenstrich), damit Spalten nicht springen.
 */

export const DEFAULT_TIME_ZONE = 'Europe/Berlin';
export const EMPTY = '–';

const DAY_ONLY = /^\d{4}-\d{2}-\d{2}$/;

/** Sprache des Benutzers, z. B. 'de-DE'. */
export function locale() {
    return Shopware.Store.get('session')?.currentLocale || 'de-DE';
}

/** Zeitzone des Benutzers; UTC und leere Werte gelten als Europe/Berlin (Anzeige sonst eine Stunde zu früh). */
export function timeZone() {
    const zone = Shopware.Store.get('session')?.currentUser?.timeZone;
    if (!zone || zone === 'UTC' || zone === 'Etc/UTC') {
        return DEFAULT_TIME_ZONE;
    }
    try {
        new Intl.DateTimeFormat('de-DE', { timeZone: zone }).format(0);

        return zone;
    } catch {
        return DEFAULT_TIME_ZONE;
    }
}

/** Standardwährung des Systems (ISO), z. B. 'EUR'. */
export function currencyIso() {
    return Shopware.Context?.app?.systemCurrencyISOCode || 'EUR';
}

const isEmpty = (value) => value === null || value === undefined || value === '';

/**
 * Datum aus Server-Wert: Kalendertag ('2026-12-15') als Mittag UTC (fällt in jeder Zeitzone auf denselben Tag), sonst Zeitpunkt.
 * Gibt null zurück, wenn der Wert nicht lesbar ist.
 */
export function toDate(value) {
    if (isEmpty(value)) {
        return null;
    }
    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value;
    }
    const text = String(value);
    const date = DAY_ONLY.test(text) ? new Date(`${text}T12:00:00Z`) : new Date(text);

    return Number.isNaN(date.getTime()) ? null : date;
}

const dayOnly = (value) => typeof value === 'string' && DAY_ONLY.test(value);
const zoneFor = (value) => (dayOnly(value) ? 'UTC' : timeZone());

// ---- Zahlen ---------------------------------------------------------------------------------------------------------

/** Geld: `formatMoney(1234.5)` → „1.234,50 €“. `currency` (ISO) überschreibt die Systemwährung. */
export function formatMoney(value, { currency = null, digits = 2 } = {}) {
    if (isEmpty(value) || Number.isNaN(Number(value))) {
        return EMPTY;
    }

    return new Intl.NumberFormat(locale(), {
        style: 'currency', currency: currency || currencyIso(), minimumFractionDigits: digits, maximumFractionDigits: digits,
    }).format(Number(value));
}

/** Zahl mit Tausenderpunkt: `formatNumber(12345.678, { digits: 1 })` → „12.345,7“. Ohne `digits` höchstens 2 Nachkommastellen. */
export function formatNumber(value, { digits = null, unit = '' } = {}) {
    if (isEmpty(value) || Number.isNaN(Number(value))) {
        return EMPTY;
    }
    const options = digits === null ? { maximumFractionDigits: 2 } : { minimumFractionDigits: digits, maximumFractionDigits: digits };
    const text = new Intl.NumberFormat(locale(), options).format(Number(value));

    return unit ? `${text} ${unit}` : text;
}

/** Prozent aus einer Prozentzahl (nicht aus einem Anteil): `formatPercent(12.5)` → „12,5 %“. */
export function formatPercent(value, { digits = null } = {}) {
    return isEmpty(value) ? EMPTY : formatNumber(value, { digits, unit: '%' });
}

/** Dateigröße: `formatSize(1536000)` → „1,5 MB“ (Basis 1024 wie der Windows-Explorer; Einheiten B, KB, MB, GB, TB). */
export function formatSize(bytes) {
    if (isEmpty(bytes) || Number.isNaN(Number(bytes))) {
        return EMPTY;
    }
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let size = Math.max(0, Number(bytes));
    let unit = 0;
    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit += 1;
    }

    return formatNumber(size, { digits: unit === 0 ? 0 : 1, unit: units[unit] });
}

/** Dauer in **Sekunden** wie die Startseiten-Kacheln (7.23): „< 1 min“, „45 min“, „2 h 15 min“, „3 T 4 h“. */
export function formatDuration(seconds) {
    if (isEmpty(seconds) || Number.isNaN(Number(seconds))) {
        return EMPTY;
    }
    const total = Math.max(0, Math.round(Number(seconds)));
    if (total < 60) {
        return '< 1 min';
    }
    const minutes = Math.floor(total / 60) % 60;
    const hours = Math.floor(total / 3600) % 24;
    const days = Math.floor(total / 86400);
    if (days) {
        return hours ? `${days} T ${hours} h` : `${days} T`;
    }
    if (hours) {
        return minutes ? `${hours} h ${minutes} min` : `${hours} h`;
    }

    return `${minutes} min`;
}

// ---- Datum und Zeit -------------------------------------------------------------------------------------------------

/**
 * Datum: `formatDate('2026-12-15')` → „15.12.2026“; `{ weekday: true }` → „Di., 15.12.2026“; `{ year: false }` → „15.12.“.
 * Zeitpunkte werden vorher in die Zeitzone des Benutzers umgerechnet (00:30 Uhr deutscher Zeit bleibt derselbe Tag).
 */
export function formatDate(value, { weekday = false, year = true } = {}) {
    const date = toDate(value);
    if (!date) {
        return EMPTY;
    }

    return new Intl.DateTimeFormat(locale(), {
        timeZone: zoneFor(value),
        ...(weekday ? { weekday: 'short' } : {}),
        day: '2-digit',
        month: '2-digit',
        ...(year ? { year: 'numeric' } : {}),
    }).format(date);
}

/** Uhrzeit: „14:05“ (Zeitzone des Benutzers). */
export function formatTime(value) {
    const date = toDate(value);
    if (!date || dayOnly(value)) {
        return EMPTY;
    }

    return new Intl.DateTimeFormat(locale(), { timeZone: timeZone(), hour: '2-digit', minute: '2-digit' }).format(date);
}

/** Datum mit Uhrzeit: „15.12.2026, 14:05“. `{ short: true }`: heute nur „14:05“, sonst „15.12. 14:05“ (für Listen und Protokolle). */
export function formatDateTime(value, { short = false, weekday = false } = {}) {
    const date = toDate(value);
    if (!date) {
        return EMPTY;
    }
    if (dayOnly(value)) {
        return formatDate(value, { weekday });
    }
    if (short) {
        return isToday(date) ? formatTime(date) : `${formatDate(date, { year: false, weekday })} ${formatTime(date)}`;
    }

    return `${formatDate(date, { weekday })}, ${formatTime(date)}`;
}

/** Kalendertag in der Zeitzone des Benutzers als 'JJJJ-MM-TT' (zum Vergleichen und für Filter „heute“). */
export function localDay(value = new Date()) {
    const date = toDate(value);
    if (!date) {
        return null;
    }
    if (dayOnly(value)) {
        return value;
    }
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
        timeZone: timeZone(), year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(date).map((part) => [part.type, part.value]));

    return `${parts.year}-${parts.month}-${parts.day}`;
}

/** Liegt der Wert auf dem heutigen Kalendertag (Zeitzone des Benutzers)? */
export function isToday(value) {
    return localDay(value) === localDay(new Date());
}

/** Ganze Kalendertage von heute bis zum Wert (negativ = vorbei), z. B. für „fällig in 2 Tagen“ / „3 Tage überfällig“. */
export function daysFromToday(value) {
    const day = localDay(value);
    if (!day) {
        return null;
    }
    const ms = (text) => Date.parse(`${text}T12:00:00Z`);

    return Math.round((ms(day) - ms(localDay(new Date()))) / 86400000);
}

/**
 * Grobe Zeit seit einem Zeitpunkt (Snippets aus der Vorlage): „gerade eben“, „vor 5 min“, „vor 3 h“, „vor 2 Tagen“.
 * `tc` ist `this.$tc` der Komponente.
 */
export function formatSince(value, tc) {
    const date = toDate(value);
    if (!date) {
        return EMPTY;
    }
    const minutes = Math.max(0, Math.round((Date.now() - date.getTime()) / 60000));
    if (minutes < 1) {
        return tc('ldd-design.format.justNow');
    }
    if (minutes < 60) {
        return tc('ldd-design.format.minutesAgo', minutes, { n: minutes });
    }
    const hours = Math.round(minutes / 60);
    if (hours < 48) {
        return tc('ldd-design.format.hoursAgo', hours, { n: hours });
    }
    const days = Math.round(hours / 24);

    return tc('ldd-design.format.daysAgo', days, { n: days });
}
