/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Leerer Zustand (DESIGN.md 7.47, ab 4.15, Volltest 2 A-18/A-39/A-4): überall gleicher Aufbau statt sieben Fassungen.
 *
 *   <ldd-empty-state :loading="loading" text="Hier erscheinen Positionen, sobald sie an dieser Station ankommen." />
 *   <ldd-empty-state variant="filter" :filter="activeFilterLabel" />
 *   <ldd-empty-state variant="none-yet" title="Noch keine Schnittstelle" text="Lege fest, …"><template #actions>…</template></ldd-empty-state>
 *
 * - `variant` `nothing-to-do` (Vorgabe, Stationen und Listen mit Arbeit): Titel „Nichts zu tun“ + **ein** Satz (`text`).
 * - `none-yet` (Stammdaten, noch nichts angelegt): `title` „Noch keine …“ und `text`, Slot `actions` für die erste Aktion (7.8).
 * - `filter` (Treffer fehlen wegen Suche/Filter): „Nichts gefunden“ und der **aktive** Filter beim Namen; nur anzeigen, wenn **alle** Abschnitte leer sind.
 * - `loading`: zeigt „Wird geladen …“, **nie** den leeren Text vor der Antwort (sonst steht „Nichts zu tun“, bevor die Zeilen kommen).
 * - `compact`: ohne Icon-Kachel, für kleine Karten und Widgets.
 */
export default {
    template: `
<div class="ldd-empty-state" :class="[\`ldd-empty-state--\${variant}\`, { 'is--compact': compact, 'is--loading': loading }]" role="status">
    <template v-if="loading">
        <mt-loader size="24px" />
        <p class="ldd-empty-state__text">{{ $tc('ldd-design.emptyState.loading') }}</p>
    </template>
    <template v-else>
        <mt-icon v-if="!compact" :name="iconName" size="32px" class="ldd-empty-state__icon" />
        <h4 class="ldd-empty-state__title">{{ heading }}</h4>
        <p v-if="sentence" class="ldd-empty-state__text">{{ sentence }}</p>
        <div v-if="$slots.actions" class="ldd-empty-state__actions"><slot name="actions" /></div>
    </template>
</div>`,

    props: {
        variant: { type: String, default: 'nothing-to-do', validator: (value) => ['nothing-to-do', 'none-yet', 'filter'].includes(value) },
        title: { type: String, default: '' },
        text: { type: String, default: '' },
        /** Name des aktiven Filters (Variante `filter`), z. B. „Überfällig“ */
        filter: { type: String, default: '' },
        icon: { type: String, default: '' },
        loading: { type: Boolean, default: false },
        compact: { type: Boolean, default: false },
    },

    computed: {
        iconName() {
            if (this.icon) {
                return this.icon;
            }

            return this.variant === 'filter' ? 'regular-search' : (this.variant === 'none-yet' ? 'regular-inbox' : 'regular-check-circle');
        },

        heading() {
            if (this.title) {
                return this.title;
            }

            return this.variant === 'filter' ? this.$tc('ldd-design.emptyState.filterTitle') : this.$tc('ldd-design.emptyState.title');
        },

        sentence() {
            if (this.text) {
                return this.text;
            }

            return this.variant === 'filter' && this.filter
                ? this.$tc('ldd-design.emptyState.filterText', 0, { filter: this.filter })
                : '';
        },
    },
};
