/* GENERIERT aus ld-admin-design 1.8.2 (b43b1cc) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/** Designrichtung: B · Druckbogen (entschieden am 02.12.2026). Nur noch für den Store in index.js. */
export const DEFAULT_DESIGN = 'b';

export const STATES = ['ok', 'warn', 'err', 'off'];

export const STATUS_ICONS = {
    ok: 'regular-checkmark-s',
    warn: 'regular-exclamation-triangle',
    err: 'regular-times-circle',
    off: 'regular-ban',
};

/** Kategorie-Farben c1–c4 (Druckfarben: Cyan, Magenta, Gelb, Key). */
export const CATEGORY_COLORS = ['c1', 'c2', 'c3', 'c4'];

/** Erlaubte Farben für p-chip: Kategorie-Farben plus „neutral“ für Merkmale ohne Kategorie (DESIGN.md 7.3). */
export const CHIP_COLORS = [...CATEGORY_COLORS, 'neutral'];

/**
 * Plugin-Markierung (Testmodus): feste Farbe je Plugin-Präfix (DESIGN.md 7.11).
 * Rot ist für „Hilfetext fehlt“ reserviert.
 */
export const MARKER_COLORS = {
    ld: '#0f9d8f', // LieferLotse
    lm: '#0870ff', // Mensura
    lv: '#d97706', // Vectura
    lo: '#633bc6', // Ordo
    lp: '#e5007e', // Proba
    lu: '#2b2b33', // Opus
    lz: '#65a30d', // Pecunia
};
export const MARKER_FALLBACK_COLOR = '#0b6e79';

/**
 * Link-Bestandteile, an denen Menüpunkte und Reiter eines Plugins erkannt werden.
 * Standard: Modulname aus dem Schlüssel (`ld-mensura` → `ld/mensura`, `ld-mensura`).
 */
export const MARKER_ROUTES = {
    ld: ['ld/supplier', 'ld-supplier', 'ld-lieferlotse'],
};

/**
 * Übertragungswege: feste Farbe und festes Icon in allen Plugins.
 */
export const TRANSPORTS = {
    email: { color: 'c1', icon: 'regular-envelope' },
    ftp: { color: 'c2', icon: 'regular-server' },
    sftp: { color: 'c2', icon: 'regular-lock' },
    portal_manual: { color: 'c3', icon: 'regular-globe' },
    rest_api: { color: 'c4', icon: 'regular-code' },
    soap: { color: 'c4', icon: 'regular-code' },
    webhook: { color: 'c4', icon: 'regular-plug' },
};

/**
 * Arbeitsplätze für den Sprung „In … öffnen“ (DESIGN.md 7.15, Ü1). Die Einsprünge melden die Sitzungen
 * (fragenkatalog/KOORDINATION-BEDIENUNG.md). `target({ orderId, lineItemId, orderNumber, positionNumber })` gibt eine
 * Router-Adresse zurück oder null, wenn die nötigen Angaben fehlen (dann kein Knopf).
 */
export const WORKPLACES = [
    {
        key: 'ordo',
        prefix: 'lo',
        module: 'ld-ordo',
        icon: 'regular-list',
        target: ({ orderId, lineItemId }) => (orderId
            ? { path: '/ld/ordo/list', query: { order: orderId, ...(lineItemId ? { lineItem: lineItemId } : {}) } }
            : null),
    },
    {
        key: 'proba',
        prefix: 'lp',
        module: 'ld-proba',
        icon: 'regular-file-text',
        target: ({ orderId, lineItemId }) => (orderId
            ? { path: '/ld-proba/proba', query: { order: orderId, ...(lineItemId ? { lineItem: lineItemId } : {}) } }
            : null),
    },
    {
        key: 'opus',
        prefix: 'lu',
        module: 'ld-opus',
        icon: 'regular-cog',
        target: ({ orderNumber, positionNumber }) => (orderNumber
            ? { path: '/opus', query: { term: positionNumber ? `${orderNumber}-${positionNumber}` : String(orderNumber) } }
            : null),
    },
    {
        key: 'vectura',
        prefix: 'lv',
        module: 'ld-vectura',
        icon: 'regular-truck',
        target: ({ orderId }) => (orderId ? { name: 'sw.order.detail.general', params: { id: orderId } } : null),
    },
];
