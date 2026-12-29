/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Link-Ziel für Bestellungen (ab 4.8, DESIGN.md 7.36, Testtag A5 „Bestellung immer als Akte“).
 *
 * Eine Bestellung wird im Arbeitsplatz als Akte gezeigt, nicht als Shopware-Bestellansicht. Ordo meldet dafür einen Öffner an;
 * alle anderen Stellen (Vectura-Ziel in constants.js, Widgets, Suche, Plugins) fragen `orderTarget` und bekommen die Akte,
 * sonst – ohne Ordo – wie bisher `sw.order.detail.general`.
 *
 *   registerOrderOpener(({ orderId, lineItemId }) => ({ name: 'ld.ordo.file', params: { id: orderId } }))   // Ordo, einmal
 *   this.$router.push(orderTarget({ orderId }))                                                           // alle anderen
 */
const FALLBACK = (orderId) => ({ name: 'sw.order.detail.general', params: { id: orderId } });

function state() {
    if (!window.ldAdminOrders) {
        window.ldAdminOrders = { opener: null };
    }

    return window.ldAdminOrders;
}

/** Ordo (oder ein anderes Plugin) meldet, wie eine Bestellung im Arbeitsplatz geöffnet wird; ein späterer Aufruf ersetzt den früheren. */
export function registerOrderOpener(opener) {
    state().opener = typeof opener === 'function' ? opener : null;
}

/**
 * Route der Bestellung für `router.push`/`router.resolve`: die Akte, wenn ein Öffner angemeldet ist und eine Route liefert,
 * sonst die Shopware-Bestellung. Ohne `orderId` null.
 */
export function orderTarget({ orderId = null, lineItemId = null, ...rest } = {}) {
    if (!orderId) {
        return null;
    }
    const { opener } = state();
    if (opener) {
        try {
            const target = opener({ orderId, lineItemId, ...rest });
            if (target) {
                return target;
            }
        } catch {
            // fehlerhafter Öffner: Rückfall auf Shopware
        }
    }

    return FALLBACK(orderId);
}

/** Feste Rechte, die „Bestellung in Shopware“ erlauben (Chef, Buchhaltung); Admin darf immer. */
export const SHOPWARE_ORDER_PRIVILEGES = ['ld_ordo.chef', 'ld_pecunia.payment'];

/** Darf der aktuelle Benutzer in Shopwares Bestellansicht? (Admin oder eines der Rechte.) */
export function canOpenShopwareOrder(privileges = SHOPWARE_ORDER_PRIVILEGES) {
    const acl = Shopware.Service('acl');
    if (!acl) {
        return false;
    }
    if (typeof acl.isAdmin === 'function' && acl.isAdmin()) {
        return true;
    }

    return privileges.some((privilege) => acl.can(privilege));
}

/** Fester Fenstername: ein weiterer Klick wechselt nur die Bestellung im vorhandenen Backend-Tab und holt ihn nach vorn. */
export const BACKEND_WINDOW = 'ld-shopware-backend';
