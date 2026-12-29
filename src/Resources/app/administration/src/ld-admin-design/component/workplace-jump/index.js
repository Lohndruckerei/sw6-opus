/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { WORKPLACES } from '../../constants';

/**
 * Sprung in andere Arbeitsplätze (DESIGN.md 7.15, Ü1): „In Ordo / Proba / Opus / Versand öffnen“ für denselben Auftrag.
 * Ab 4.4 (Korrektur AD3) **ein** Knopf „Öffnen in …“ mit Menü statt vier Knöpfen nebeneinander; `inline` zeigt die alte Reihe.
 * Rechts in der Kopfkarte der Akte (`p-header`, Bereich actions) bzw. im Slot `heading-actions` des Rahmens.
 *
 *   <ldd-workplace-jump :order-id="order.id" :order-number="order.orderNumber"
 *       :line-item-id="lineItem?.id" :position-number="lineItem?.position" />
 *
 * Zeigt nur Arbeitsplätze, deren Modul registriert ist (Plugin installiert und aktiv) und deren Einsprung in
 * WORKPLACES (constants.js) eingetragen ist, nie den eigenen (ab 4.4 erkannt am Modul der offenen Seite, oder `exclude`).
 * Fehlen die Angaben für ein Ziel, entfällt dessen Eintrag. Mit nur einem Ziel gibt es kein Menü, sondern direkt den Link.
 * Echte Links (`<a href>`): Strg/Mittelklick öffnet einen neuen Tab. Lose Kopplung: nur Admin-Adressen, kein Code des anderen Plugins.
 */
export default {
    template: `
<nav v-if="targets.length" class="ldd-workplace-jump" :class="{ 'is--inline': inline || targets.length === 1 }" :aria-label="$tc('ldd-design.workplaceJump.label')">
    <template v-if="inline || targets.length === 1">
        <a
            v-for="target in targets"
            :key="target.key"
            class="ldd-workplace-jump__link"
            :href="target.href"
        >
            <mt-icon :name="target.icon" size="14px" />
            <span>{{ $t('ldd-design.workplaceJump.open', { name: target.name }) }}</span>
        </a>
    </template>
    <template v-else>
        <button
            type="button"
            class="ldd-workplace-jump__link ldd-workplace-jump__toggle"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            @click="open = !open"
        >
            <mt-icon name="regular-external-link" size="14px" />
            <span>{{ $tc('ldd-design.workplaceJump.menu') }}</span>
            <mt-icon :name="open ? 'regular-chevron-up-xs' : 'regular-chevron-down-xs'" size="10px" />
        </button>
        <div v-if="open" class="ldd-workplace-jump__menu" role="menu">
            <a
                v-for="target in targets"
                :key="target.key"
                role="menuitem"
                class="ldd-workplace-jump__item"
                :href="target.href"
                @click="open = false"
            >
                <mt-icon :name="target.icon" size="14px" />
                <span>{{ target.name }}</span>
            </a>
        </div>
    </template>
</nav>`,

    props: {
        orderId: { type: String, default: null },
        lineItemId: { type: String, default: null },
        orderNumber: { type: String, default: null },
        /** Positionsnummer in der Bestellung (z. B. 2), für Opus „10023-2“. */
        positionNumber: { type: [String, Number], default: null },
        /** 4.4: Schlüssel aus WORKPLACES, die fehlen sollen (z. B. 'ordo'); Vorgabe: der Arbeitsplatz der offenen Seite */
        exclude: { type: [String, Array], default: null },
        /** 4.4: alte Darstellung als Reihe von Links */
        inline: { type: Boolean, default: false },
    },

    data() {
        return { open: false };
    },

    computed: {
        /** Modul der offenen Seite (Shopware hängt es an die Route), z. B. 'ld-proba' */
        ownModule() {
            const matched = this.$route?.matched || [];
            for (let index = matched.length - 1; index >= 0; index -= 1) {
                const name = matched[index]?.meta?.$module?.name;
                if (name) {
                    return name;
                }
            }

            return null;
        },

        excluded() {
            const list = Array.isArray(this.exclude) ? this.exclude : (this.exclude ? [this.exclude] : []);

            return new Set(list);
        },

        targets() {
            const modules = Shopware.Module.getModuleRegistry();
            const context = {
                orderId: this.orderId,
                lineItemId: this.lineItemId,
                orderNumber: this.orderNumber,
                positionNumber: this.positionNumber,
            };

            return WORKPLACES
                .filter((place) => modules.has(place.module) && place.module !== this.ownModule && !this.excluded.has(place.key))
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

    created() {
        document.addEventListener('click', this.onDocumentClick);
        document.addEventListener('keydown', this.onKeydown);
    },

    beforeUnmount() {
        document.removeEventListener('click', this.onDocumentClick);
        document.removeEventListener('keydown', this.onKeydown);
    },

    methods: {
        onDocumentClick(event) {
            if (this.open && this.$el?.contains && !this.$el.contains(event.target)) {
                this.open = false;
            }
        },

        onKeydown(event) {
            if (event.key === 'Escape') {
                this.open = false;
            }
        },
    },
};
