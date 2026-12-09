import { WORKPLACES } from '../../../../ld-admin-design/constants';

/**
 * U2 (umg-30-6): Die Bestellnummer in Karte, Akte und Versand-Ansicht führt zum Auftrag in Ordo, wenn Ordo installiert
 * ist (Einsprung aus WORKPLACES, DESIGN 7.15: `#/ld/ordo/list?order=…&lineItem=…`). Ohne Ordo bleibt der Link zur
 * Shopware-Bestellung (order.adminUrl, nur mit Recht order.viewer), ohne beides steht die Nummer als Text da.
 * Lose Kopplung: nur die Admin-Adresse, kein Code von Ordo.
 */
export default {
    template: `
<a
    v-if="href"
    class="lu-order-link"
    :href="href"
    :title="title"
    @click.stop
>{{ label }}</a>
<span v-else class="lu-order-link">{{ label }}</span>`,

    props: {
        /** jobBrief.order / job.order: { id, orderNumber, adminUrl } */
        order: { type: Object, required: true },
        lineItemId: { type: String, default: null },
    },

    computed: {
        label() {
            return this.$tc('ld-opus.job.order', 0, { number: this.order.orderNumber });
        },
        ordoLocation() {
            const place = WORKPLACES.find((p) => p.key === 'ordo');
            if (!place || !this.order.id || !Shopware.Module.getModuleRegistry().has(place.module)) {
                return null;
            }
            return place.target({ orderId: this.order.id, lineItemId: this.lineItemId });
        },
        ordo() {
            return !!this.ordoLocation;
        },
        href() {
            if (this.ordoLocation) {
                return this.$router.resolve(this.ordoLocation).href;
            }
            return this.order.adminUrl || null;
        },
        title() {
            return this.$tc(this.ordo ? 'ld-opus.job.orderInOrdo' : 'ld-opus.job.orderInShopware');
        },
    },
};
