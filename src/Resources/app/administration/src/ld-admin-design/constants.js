/* GENERIERT aus ld-admin-design 4.5.0 (2ec5cc2) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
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

/**
 * Zusatzinfos (DESIGN.md 7.31, §11.10): feste Arten in fester Reihenfolge, immer eingeklappt unten in Akte und Eintrag.
 * Titel: Snippet `ldd-design.section.kinds.<kind>`. Eigene Abschnitte (ohne kind) stehen vor „Protokoll“.
 */
export const SECTION_KINDS = [
    { kind: 'order', icon: 'regular-shopping-bag' },
    { kind: 'payment', icon: 'regular-money-bill' },
    { kind: 'shipping', icon: 'regular-truck' },
    { kind: 'invoice', icon: 'regular-file-text' },
    { kind: 'notes', icon: 'regular-comment' },
    { kind: 'log', icon: 'regular-history' },
    { kind: 'help', icon: 'regular-question-circle' },
];

/**
 * Aktionsleiste je Eintrag (DESIGN.md 7.20, ab 4.4 feste Reihenfolge, §11.10): Hauptschritt zuerst, dann die gemeinsamen Knöpfe,
 * danach Seltenes. Schlüssel, die hier fehlen (Fachaktionen), stehen nach den gemeinsamen Knöpfen.
 */
export const ACTION_ORDER = ['back', 'problem', 'followup', 'contact', 'hold', 'resume', 'reroute', 'move', 'skip'];
/** Seltene Aktionen: in der kompakten Leiste (Listenzeile) im Menü „Mehr“ */
export const ACTION_RARE = ['hold', 'resume', 'reroute', 'move', 'skip'];
