/** Kleine Formatierer für Termine und Zeiten in der Sprache des Admins. */
export function formatDate(value) {
    if (!value) {
        return '–';
    }
    const date = new Date(value.length === 10 ? `${value}T12:00:00` : value);
    return date.toLocaleDateString(Shopware.Store.get('session').currentLocale || undefined, { weekday: 'short', day: '2-digit', month: '2-digit' });
}

export function formatTime(value) {
    if (!value) {
        return '–';
    }
    const date = new Date(value);
    const locale = Shopware.Store.get('session').currentLocale || undefined;
    const sameDay = date.toDateString() === new Date().toDateString();
    const time = date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' });
    return sameDay ? time : `${date.toLocaleDateString(locale, { day: '2-digit', month: '2-digit' })} ${time}`;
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

/** 0.9: Kennzeichen „wie Best.-Nr. 10042 Pos. 1“ für job.repeatOf und queueItem.repeatOf. */
export function repeatLabel(repeatOf, tc) {
    if (!repeatOf) {
        return '';
    }
    const { orderNumber, position } = repeatOf;
    if (orderNumber && position) {
        return tc('ld-opus.repeat.like', 0, { order: orderNumber, position });
    }
    return orderNumber ? tc('ld-opus.repeat.likeOrder', 0, { order: orderNumber }) : tc('ld-opus.repeat.likeUnknown');
}

/** Klein geschrieben, Umlaute umschrieben, z. B. „Größe Ä“ → „groesse ae“ (für Schlüssel und Kürzel aus Namen). */
export function foldUmlauts(text) {
    return String(text || '').toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
}
