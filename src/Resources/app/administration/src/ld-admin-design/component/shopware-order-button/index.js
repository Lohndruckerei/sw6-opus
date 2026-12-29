/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { BACKEND_WINDOW, canOpenShopwareOrder, SHOPWARE_ORDER_PRIVILEGES } from '../../orders';

/**
 * Knopf „Bestellung in Shopware“ (ab 4.8, DESIGN.md 7.36): nur für Admin und Benutzer mit einem der Rechte (Standard Chef und
 * Buchhaltung), sonst unsichtbar. Öffnet Shopwares Bestellansicht in einem eigenen Tab; ist dort schon einer offen, wird dieser
 * wiederverwendet (fester Fenstername) – der Arbeitsplatz bleibt offen.
 *
 *   <ldd-shopware-order-button :order-id="order.id" />
 */
export default {
    template: `
<button
    v-if="allowed && orderId"
    type="button"
    class="ldd-shopware-order-button"
    v-tooltip="$tc('ldd-design.order.shopwareHelp')"
    @click="open"
>
    <mt-icon name="regular-external-link" size="14px" />
    <span>{{ $tc('ldd-design.order.shopware') }}</span>
</button>`,

    props: {
        orderId: { type: String, required: false, default: null },
        privileges: { type: Array, required: false, default: () => SHOPWARE_ORDER_PRIVILEGES },
    },

    computed: {
        allowed() {
            return canOpenShopwareOrder(this.privileges);
        },
    },

    methods: {
        open() {
            const route = this.$router.resolve({ name: 'sw.order.detail.general', params: { id: this.orderId } });
            const href = new URL(route.href, window.location.href).href;
            const target = window.open(href, BACKEND_WINDOW);
            target?.focus?.();
        },
    },
};
