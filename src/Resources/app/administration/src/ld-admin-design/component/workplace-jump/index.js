/* GENERIERT aus ld-admin-design 2.0.0 (0668499) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { WORKPLACES } from '../../constants';

/**
 * Sprung in andere Arbeitsplätze (DESIGN.md 7.15, Ü1): „In Ordo / Proba / Opus / Versand öffnen“ für denselben Auftrag.
 * Rechts in der Kopfkarte der Akte (`p-header`, Bereich actions).
 *
 *   <ldd-workplace-jump :order-id="order.id" :order-number="order.orderNumber"
 *       :line-item-id="lineItem?.id" :position-number="lineItem?.position" />
 *
 * Zeigt nur Arbeitsplätze, deren Modul registriert ist (Plugin installiert und aktiv) und deren Einsprung in
 * WORKPLACES (constants.js) eingetragen ist, nie den eigenen. Fehlen die Angaben für ein Ziel, entfällt dessen Knopf.
 * Lose Kopplung: nur Admin-Adressen, kein Code des anderen Plugins.
 */
export default {
    template: `
<nav v-if="targets.length" class="ldd-workplace-jump" :aria-label="$tc('ldd-design.workplaceJump.label')">
    <a
        v-for="target in targets"
        :key="target.key"
        class="ldd-workplace-jump__link"
        :href="target.href"
    >
        <mt-icon :name="target.icon" size="14px" />
        <span>{{ $t('ldd-design.workplaceJump.open', { name: target.name }) }}</span>
    </a>
</nav>`,

    props: {
        orderId: { type: String, default: null },
        lineItemId: { type: String, default: null },
        orderNumber: { type: String, default: null },
        /** Positionsnummer in der Bestellung (z. B. 2), für Opus „10023-2“. */
        positionNumber: { type: [String, Number], default: null },
    },

    computed: {
        targets() {
            const modules = Shopware.Module.getModuleRegistry();
            const context = {
                orderId: this.orderId,
                lineItemId: this.lineItemId,
                orderNumber: this.orderNumber,
                positionNumber: this.positionNumber,
            };

            return WORKPLACES
                .filter((place) => place.prefix !== 'ldd' && modules.has(place.module))
                .map((place) => ({ place, location: place.target(context) }))
                .filter(({ location }) => location)
                .map(({ place, location }) => ({
                    key: place.key,
                    icon: place.icon,
                    name: this.$tc(`ldd-design.workplaceJump.names.${place.key}`),
                    href: this.$router.resolve(location).href,
                }));
        },
    },
};
