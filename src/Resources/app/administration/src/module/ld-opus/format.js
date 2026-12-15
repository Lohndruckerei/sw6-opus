/**
 * Kleine Formatierer für Termine und Zeiten in der Sprache des Admins.
 *
 * U1 (Korrekturen vor Neuaufbau): Zeiten in der Zeitzone des Benutzers, nicht in der des Browsers. Der Server speichert UTC;
 * ohne eigene Zeitzone (Shopware legt Benutzer mit „UTC“ an) gilt die des Betriebs, Europe/Berlin.
 */
export const DEFAULT_TIME_ZONE = 'Europe/Berlin';

export function userTimeZone(zone = Shopware.Store.get('session').currentUser?.timeZone) {
    return zone && zone !== 'UTC' ? zone : DEFAULT_TIME_ZONE;
}

function locale() {
    return Shopware.Store.get('session').currentLocale || undefined;
}

/** Kalendertag (YYYY-MM-DD) eines Zeitpunkts in der Zeitzone `timeZone`. */
export function dayKey(date, timeZone) {
    return new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(date);
}

export function formatDate(value) {
    if (!value) {
        return '–';
    }
    // Reiner Kalendertag (Termin) hat keine Uhrzeit: Mittag UTC, damit kein Zeitzonenwechsel den Tag verschiebt
    if (value.length === 10) {
        return new Date(`${value}T12:00:00Z`).toLocaleDateString(locale(), { timeZone: 'UTC', weekday: 'short', day: '2-digit', month: '2-digit' });
    }
    return new Date(value).toLocaleDateString(locale(), { timeZone: userTimeZone(), weekday: 'short', day: '2-digit', month: '2-digit' });
}

export function formatTime(value) {
    if (!value) {
        return '–';
    }
    const date = new Date(value);
    const timeZone = userTimeZone();
    const sameDay = dayKey(date, timeZone) === dayKey(new Date(), timeZone);
    const time = date.toLocaleTimeString(locale(), { timeZone, hour: '2-digit', minute: '2-digit' });
    return sameDay ? time : `${date.toLocaleDateString(locale(), { timeZone, day: '2-digit', month: '2-digit' })} ${time}`;
}

/** Dauer seit einem Zeitpunkt, grob: „5 Min.“, „3 Std.“, „2 Tg.“ (Snippets ld-opus.time.*). */
export function since(value, tc) {
    if (!value) {
        return '';
    }
    const minutes = Math.max(0, Math.round((Date.now() - Date.parse(value)) / 60000));
    if (minutes < 60) {
        return tc('ld-opus.time.minutes', minutes, { n: minutes });
    }
    const hours = Math.round(minutes / 60);
    if (hours < 48) {
        return tc('ld-opus.time.hours', hours, { n: hours });
    }
    const days = Math.round(hours / 24);
    return tc('ld-opus.time.days', days, { n: days });
}

/**
 * Kennzeichen für job.repeatOf und queueItem.repeatOf: 0.15 „wie 10042 - 1“ (repeatOf.reference, Schreibweise wie die
 * Grundnummer); ohne reference wie 0.9 „wie Best.-Nr. 10042 Pos. 1“.
 */
export function repeatLabel(repeatOf, tc) {
    if (!repeatOf) {
        return '';
    }
    if (repeatOf.reference) {
        return tc('ld-opus.repeat.likeReference', 0, { reference: repeatOf.reference });
    }
    const { orderNumber, position } = repeatOf;
    if (orderNumber && position) {
        return tc('ld-opus.repeat.like', 0, { order: orderNumber, position });
    }
    return orderNumber ? tc('ld-opus.repeat.likeOrder', 0, { order: orderNumber }) : tc('ld-opus.repeat.likeUnknown');
}

/**
 * 0.15: Kurzer Chip zur Druckangabe (lineItem.print), nur wenn sie Arbeit auslöst: beidseitig, Weiß partiell oder
 * vollflächig, nur Weiß. Sonst '' (einseitig ohne Weiß, keine Angabe). Der ganze Text steht in lineItem.printLabel.
 * Beispiele: „beidseitig · Weiß partiell“, „Weiß vollflächig, Konter“, „nur Weiß“.
 */
export function printChip(print, tc) {
    if (!print) {
        return '';
    }
    const parts = [];
    if (print.sides === 2) {
        parts.push(tc('ld-opus.print.chip.double'));
    }
    if (print.whiteOrder === 'only' && print.white !== 'none') {
        parts.push(tc('ld-opus.print.chip.whiteOnly'));
    } else if (print.white === 'partial' || print.white === 'full') {
        parts.push(tc(`ld-opus.print.chip.${print.white}${print.whiteOrder === 'over' ? 'Over' : ''}`));
    }
    return parts.join(' · ');
}

/** Klein geschrieben, Umlaute umschrieben, z. B. „Größe Ä“ → „groesse ae“ (für Schlüssel und Kürzel aus Namen). */
export function foldUmlauts(text) {
    return String(text || '').toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
}
