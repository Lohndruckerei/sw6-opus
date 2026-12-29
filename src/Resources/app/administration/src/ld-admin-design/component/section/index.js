/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { SECTION_KINDS } from '../../constants';
import { helpMixin } from '../../help';

/**
 * Eingeklappter Abschnitt für Zusatzinfos (ab 4.4, DESIGN.md 7.31, Korrektur AD3, Konzept §11.10 „nur das Nötige offen“).
 * Was der Arbeitsplatz nicht braucht, steht in solchen Abschnitten **unten**, **zu** und in **fester Reihenfolge**:
 * Auftrag & Positionen · Zahlung · Versand · Rechnung · Notizen · Protokoll · Hilfe (`kind`, Titel und Icon aus der Vorlage).
 *
 *   <ldd-sections>                                         <!-- optional: Rahmen mit Überschrift „Weitere Angaben“ -->
 *       <ldd-section kind="payment" name="ordo-akte" :summary="paymentShort" :default-open="station === 'buchhaltung'">
 *           …Zahlung…
 *       </ldd-section>
 *       <ldd-section kind="log" name="ordo-akte" :count="log.length"><ldd-timeline :entries="log" /></ldd-section>
 *   </ldd-sections>
 *
 * - Zugeklappt zeigt der Kopf Titel, `count` (Pille) und `summary` (eine Zeile, z. B. „Bezahlt · 2 Nachberechnungen“), damit man
 *   ohne Öffnen sieht, ob sich ein Blick lohnt. `state` 'warn'|'err' tönt den Kopf (immer mit Wort in `summary`, nie nur Farbe).
 * - `default-open`: Die Station darf **einen** Abschnitt offen vorgeben (Logistik: Versand, Buchhaltung: Zahlung). Auf- und Zuklappen
 *   merkt sich der Browser je `name` + `kind` (bzw. `title`), danach gilt die Wahl des Benutzers.
 * - Der Inhalt wird erst beim ersten Öffnen gebaut (`lazy`, Vorgabe an): Ladeaufrufe im Inhalt laufen erst dann.
 * - Eigene Abschnitte ohne `kind`: `title` und `icon` angeben; sie stehen vor „Protokoll“.
 * - Im Hilfemodus (7.21) bleibt `kind="help"` offen.
 */
export default {
    template: `
<section class="ldd-section" :class="[lddDesignClass, 'is--' + (state || 'default'), { 'is--open': isOpen }]">
    <div class="ldd-section__head-row">
    <button
        type="button"
        class="ldd-section__head"
        :aria-expanded="isOpen ? 'true' : 'false'"
        :aria-controls="bodyId"
        @click="toggle"
    >
        <mt-icon :name="isOpen ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" class="ldd-section__arrow" />
        <mt-icon :name="iconName" size="14px" class="ldd-section__icon" />
        <span class="ldd-section__title">{{ titleText }}</span>
        <b v-if="count !== null && count !== undefined" class="ldd-section__count">{{ count }}</b>
        <span v-if="summary && !isOpen" class="ldd-section__summary">{{ summary }}</span>
    </button>
    <span v-if="$slots.actions" class="ldd-section__actions"><slot name="actions" /></span>
    </div>
    <div v-if="rendered" v-show="isOpen" :id="bodyId" class="ldd-section__body">
        <slot />
    </div>
</section>`,

    mixins: [Shopware.Mixin.getByName('ldd-design'), helpMixin],

    emits: ['toggle'],

    props: {
        /** order, payment, shipping, invoice, notes, log, help (Titel, Icon, Reihenfolge aus der Vorlage) */
        kind: { type: String, default: null },
        /** eigener Titel (ohne kind, oder um den Standardtitel zu ersetzen) */
        title: { type: String, default: '' },
        icon: { type: String, default: '' },
        /** Merk-Schlüssel der Seite bzw. Station, z. B. 'ordo-akte' */
        name: { type: String, default: '' },
        count: { type: [Number, String], default: null },
        summary: { type: String, default: '' },
        state: { type: String, default: null },
        defaultOpen: { type: Boolean, default: false },
        lazy: { type: Boolean, default: true },
    },

    data() {
        const stored = this.readStored();

        return {
            open: stored === null ? this.defaultOpen : stored,
            rendered: !this.lazy || (stored === null ? this.defaultOpen : stored),
            bodyId: `ldd-section-${Math.random().toString(36).slice(2, 8)}`,
        };
    },

    computed: {
        meta() {
            return SECTION_KINDS.find((entry) => entry.kind === this.kind) || null;
        },

        titleText() {
            return this.title || (this.meta ? this.$tc(`ldd-design.section.kinds.${this.meta.kind}`) : '');
        },

        iconName() {
            return this.icon || this.meta?.icon || 'regular-info-circle';
        },

        isOpen() {
            return this.open || (this.kind === 'help' && this.lddHelpMode);
        },

        storageKey() {
            const part = this.kind || this.title;

            return this.name && part ? `ldd.section.${this.name}.${part}` : null;
        },
    },

    watch: {
        isOpen(open) {
            if (open) {
                this.rendered = true;
            }
        },
    },

    methods: {
        readStored() {
            try {
                const part = this.kind || this.title;
                const value = this.name && part ? window.localStorage.getItem(`ldd.section.${this.name}.${part}`) : null;

                return value === null ? null : value === 'open';
            } catch {
                return null;
            }
        },

        toggle() {
            this.open = !this.isOpen;
            this.rendered = true;
            this.$emit('toggle', this.open);
            if (!this.storageKey) {
                return;
            }
            try {
                window.localStorage.setItem(this.storageKey, this.open ? 'open' : 'closed');
            } catch {
                // ohne Speicher bleibt die Wahl bis zum Neuladen
            }
        },
    },
};
