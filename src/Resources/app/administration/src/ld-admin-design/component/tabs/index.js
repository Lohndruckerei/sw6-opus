/* GENERIERT aus ld-admin-design 1.6.0 (90d90be) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Reiter mit Icon, Zähler und Warnhinweis; bricht auf schmalen Bildschirmen um statt überzulaufen.
 * Ab etwa 7 gleichartigen Einträgen stattdessen den Wechsler `lu-picker` (DESIGN.md 7.14).
 *
 * items: [{ name, label, icon, count?, urgent?, urgentLabel?, warn?, warnText? }]
 * `urgent`: zweite Zahl hinter dem Zähler („12 · 3 dringend“), nur wenn > 0; immer mit Wort, nie nur Farbe.
 */
export default {
    template: `
<nav
    class="lu-tabs"
    :aria-label="ariaLabel"
>
    <button
        v-for="item in items"
        :key="item.name"
        type="button"
        class="lu-tabs__item"
        :class="{ 'is--active': item.name === active, 'is--warn': item.warn }"
        :aria-current="item.name === active ? 'page' : undefined"
        @click="$emit('select', item.name)"
    >
        <mt-icon
            class="lu-tabs__icon"
            :name="item.icon"
            size="16px"
        />
        <span class="lu-tabs__label">{{ item.label }}</span>
        <span
            v-if="item.count !== undefined && item.count !== null"
            class="lu-tabs__count"
        >
            {{ item.count }}
        </span>
        <span
            v-if="item.urgent"
            class="lu-tabs__urgent"
        >
            · {{ item.urgent }} {{ item.urgentLabel || $tc('lu-design.tabs.urgent') }}
        </span>
        <mt-icon
            v-if="item.warn"
            v-tooltip="item.warnText || ''"
            class="lu-tabs__warn"
            name="regular-exclamation-triangle"
            size="12px"
        />
    </button>
</nav>`,

    emits: ['select'],

    props: {
        items: {
            type: Array,
            required: true,
        },

        active: {
            type: String,
            required: true,
        },

        ariaLabel: {
            type: String,
            required: false,
            default: null,
        },
    },
};
