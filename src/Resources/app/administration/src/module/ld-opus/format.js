/**
 * Kleine fachliche Formatierer von Opus. Datum, Uhrzeit und „vor 5 min“ kommen seit Welle 5 aus der Vorlage
 * (ld-admin-design/format.js, DESIGN.md 7.26): formatDate, formatDateTime, formatSince – Sprache und Zeitzone des Benutzers.
 */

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

const PLAIN_MOVE = ['Verschoben', 'Moved', 'in Ordo verschoben', 'moved in Ordo'];

/** Grund einer Verschiebung zum Anhängen; '' ohne Grund. Ältere Einträge beginnen noch mit „Sonstiges: “. */
export function moveReason(reason) {
    const text = (reason || '').replace(/^(Sonstiges|Other): /, '');
    return PLAIN_MOVE.includes(text) ? '' : text;
}
