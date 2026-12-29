/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Seitenrahmen für Einrichtungs- und Listenseiten in der Shopware-Administration (ab 4.4, DESIGN.md 7.29, Korrektur AD2).
 * Aus Mensuras `lm-page` (gleich `lv-page`): Smart-Bar mit Titel und Anzahl, Schalter „Markieren“, Aktionen, Suchleiste, Reiter oben.
 * Nicht für Arbeitsplätze: dort gilt `ldd-workspace-frame`.
 *
 *   <ldd-page :title="$tc('…title')" :amount="total" :tabs="tabs" active="groups">
 *       <template #search-bar><sw-search-bar … /></template>
 *       <template #actions><mt-button variant="primary" …>Neu</mt-button></template>
 *       …Inhalt…
 *   </ldd-page>
 *
 * `tabs`: `[{ name, label, icon?, route?, to?, count?, warn?, warnText? }]` (wie ldd-tabs, 7.4). Mit `route` bzw. `to` springt der Reiter
 * dorthin, sonst Ereignis `select(name)`. Ohne `tabs` keine Reiter.
 * Slots: default, `actions`, `search-bar`, `smart-bar-back` (Zurück-Knopf der Smart-Bar), `side` (rechte Seitenleiste von sw-page).
 */
export default {
    template: `
<sw-page class="ldd-page" :class="lddDesignClass" :show-smart-bar="true">
    <template v-if="$slots['search-bar']" #search-bar>
        <slot name="search-bar" />
    </template>

    <template v-if="$slots['smart-bar-back']" #smart-bar-back>
        <slot name="smart-bar-back" />
    </template>

    <template #smart-bar-header>
        <h2>
            {{ title }}
            <span v-if="amount !== null && amount !== undefined" class="sw-page__smart-bar-amount">({{ amount }})</span>
        </h2>
    </template>

    <template #smart-bar-actions>
        <ldd-design-switch v-if="designSwitch" />
        <slot name="actions" />
    </template>

    <template v-if="$slots.side" #sidebar>
        <slot name="side" />
    </template>

    <template #content>
        <div class="ldd-page__content" :class="lddDesignClass">
            <ldd-tabs
                v-if="tabs.length"
                :items="tabItems"
                :active="active"
                :aria-label="tabsLabel || title"
                @select="go"
            />

            <slot />
        </div>
    </template>
</sw-page>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['select'],

    props: {
        title: { type: String, required: true },
        /** Anzahl hinter dem Titel; null = keine */
        amount: { type: Number, default: null },
        tabs: { type: Array, default: () => [] },
        active: { type: String, default: null },
        tabsLabel: { type: String, default: '' },
        /** Knopf „Markieren“ (7.1) in der Smart-Bar */
        designSwitch: { type: Boolean, default: true },
    },

    computed: {
        tabItems() {
            return this.tabs.map(({ route, to, ...item }) => item);
        },
    },

    methods: {
        go(item) {
            const name = typeof item === 'string' ? item : item?.name;
            const tab = this.tabs.find((entry) => entry.name === name);
            if (!tab || name === this.active) {
                return;
            }
            if (tab.to || tab.route) {
                this.$router.push(tab.to || { name: tab.route });

                return;
            }
            this.$emit('select', name);
        },
    },
};
