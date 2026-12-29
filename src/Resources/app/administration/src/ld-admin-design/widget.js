/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { EMPTY, formatDuration, formatMoney, formatNumber, formatPercent } from './format';

/**
 * Gemeinsames der Widget-Bausteine (ab 4.6, DESIGN.md 7.34, KONZEPT-STATIONEN §11.11).
 *
 * Widget (Ordo GET /widgets, contract/widgets): { id, key, plugin, area, label, description?, icon?, size 'S'|'M'|'L', sizes[], required?,
 *   kind?, settings {}, settingsSchema?: [{ name, type: 'period'|'station'|'mine'|'select'|'bool'|'text', label?, options?, default? }], to?,
 *   data: Kachel-Form aus 7.23 { value, format?, unit?, state?, hint?, compare?, rows?, series?, to? } oder null }.
 * Katalog-Eintrag = dasselbe ohne `id`, `settings` und `data`. Größen groß oder klein ('S' = 's').
 */
export const WIDGET_SIZES = ['s', 'm', 'l'];

/** Bereiche in fester Reihenfolge (Konzept §11.11); Texte unter ldd-design.widget.area.<key>. */
export const WIDGET_AREAS = ['all', 'general', 'service', 'artwork', 'production', 'logistics', 'accounting', 'chef'];

/** Zeiträume der Einstellung `period`. */
export const WIDGET_PERIODS = ['today', 'week', 'month'];

/** Größe normalisieren: auch 'small' → s, 'wide' → m (Kacheln 7.23). */
export function widgetSize(size) {
    const map = { small: 's', wide: 'm', large: 'l' };
    const lower = typeof size === 'string' ? size.toLowerCase() : size;
    const value = map[lower] || lower;

    return WIDGET_SIZES.includes(value) ? value : 's';
}

/** Wert nach `format` wie die Startseiten-Kacheln (7.23): number, currency, percent, duration (Sekunden), text. */
export function formatWidgetValue(value, format = 'number') {
    if (value === undefined || value === null || value === '') {
        return EMPTY;
    }
    if (format === 'text' || Number.isNaN(Number(value))) {
        return String(value);
    }
    switch (format) {
        case 'currency':
            return formatMoney(value);
        case 'percent':
            return formatPercent(value);
        case 'duration':
            return formatDuration(value);
        default:
            return formatNumber(value);
    }
}

/** Snippet-Schlüssel übersetzen, fertigen Text lassen. */
export function widgetText(vm, value) {
    if (!value || typeof value !== 'string') {
        return value || '';
    }

    return /^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(value) && vm.$te?.(value) !== false ? vm.$tc(value) : value;
}

/** Einstellungs-Schema eines Widgets: `settingsSchema` (Ordo) oder ein Array in `settings` (Katalog). */
export function widgetSchema(widget) {
    if (Array.isArray(widget?.settingsSchema)) {
        return widget.settingsSchema;
    }

    return Array.isArray(widget?.settings) ? widget.settings : [];
}

/** Gespeicherte Werte eines Widgets: `item.settings` bzw. `widget.settings`, wenn es ein Objekt ist. */
export function widgetValues(widget, item = null) {
    const source = item?.settings ?? widget?.settings;

    return source && !Array.isArray(source) && typeof source === 'object' ? source : {};
}
