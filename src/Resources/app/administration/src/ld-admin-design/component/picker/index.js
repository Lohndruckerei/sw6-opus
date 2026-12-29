/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Wechsler (DESIGN.md 7.14): ersetzt Reiter, sobald es mehr als etwa 7 Einträge gibt (z. B. Stationen).
 * Ein Knopf mit dem aktiven Eintrag (oder „Übersicht“), daneben die zuletzt gewählten; aufgeklappt eine Liste
 * mit Suche, gruppiert, mit Zähler und Warnzeichen. Escape oder ein Klick daneben schließt.
 *
 *   <ldd-picker :items="items" :active="stationId" :recent="recentIds" :overview-label="$tc('…allStations')"
 *       @select="selectStation" />
 *
 *   items: [{ name, label, icon?, count?, warn?, warnText?, group?, groupLabel? }]
 *   count fehlt (undefined/null) → keine Zahl (z. B. Zielliste ohne Zähler); 0 wird als 0 gezeigt.
 *   select(name) – name null = Übersicht.
 *   placeholder: Text im Knopf ohne Auswahl, ohne Eintrag „Übersicht“ (z. B. Ziel im Umleiten-Dialog).
 */
export default {
    template: `
<div class="ldd-picker" :class="{ 'is--open': open }" @keydown.esc="close">
    <button
        ref="trigger"
        type="button"
        class="ldd-picker__trigger"
        aria-haspopup="listbox"
        :aria-expanded="open ? 'true' : 'false'"
        @click="toggle"
    >
        <mt-icon :name="current ? (current.icon || 'regular-cog') : (overviewLabel ? 'regular-view-grid' : 'regular-search')" size="14px" />
        <span :class="{ 'is--placeholder': !current && !overviewLabel }">{{ current ? current.label : (overviewLabel || placeholder) }}</span>
        <b v-if="current && hasCount(current)" :class="{ 'is--warn': current.warn }">{{ current.count }}</b>
        <mt-icon name="regular-chevron-down-xs" size="12px" />
    </button>

    <template v-if="recentItems.length">
        <span class="ldd-picker__recent-label">{{ $tc('ldd-design.picker.recent') }}</span>
        <button
            v-for="item in recentItems"
            :key="item.name"
            type="button"
            class="ldd-filter ldd-picker__recent"
            @click="$emit('select', item.name)"
        >
            {{ item.label }} <b v-if="hasCount(item)">{{ item.count }}</b>
        </button>
    </template>

    <div v-if="open" class="ldd-picker__popover" role="dialog" :aria-label="$tc('ldd-design.picker.label')">
        <input
            ref="search"
            v-model="term"
            type="search"
            class="ldd-picker__search"
            :placeholder="$tc('ldd-design.picker.search')"
            :aria-label="$tc('ldd-design.picker.search')"
            @keydown.enter.prevent="pickFirst"
        >
        <ul class="ldd-picker__list" role="listbox">
            <li v-if="overviewLabel && !term">
                <button type="button" class="ldd-picker__option" :class="{ 'is--active': !active }" role="option" :aria-selected="!active ? 'true' : 'false'" @click="pick(null)">
                    <mt-icon name="regular-view-grid" size="14px" />
                    <span class="ldd-picker__text">{{ overviewLabel }}</span>
                </button>
            </li>
            <template v-for="group in grouped" :key="group.key">
                <li v-if="group.label" class="ldd-picker__group">{{ group.label }}</li>
                <li v-for="item in group.items" :key="item.name">
                    <button
                        type="button"
                        class="ldd-picker__option"
                        :class="{ 'is--active': item.name === active, 'is--idle': item.count === 0 && !item.warn }"
                        role="option"
                        :aria-selected="item.name === active ? 'true' : 'false'"
                        :title="item.warn ? item.warnText : null"
                        @click="pick(item.name)"
                    >
                        <mt-icon :name="item.icon || 'regular-cog'" size="14px" />
                        <span class="ldd-picker__text">{{ item.label }}</span>
                        <mt-icon v-if="item.warn" class="ldd-picker__warn" name="regular-exclamation-triangle" size="12px" />
                        <b v-if="hasCount(item)">{{ item.count }}</b>
                    </button>
                </li>
            </template>
            <li v-if="!grouped.length" class="ldd-picker__none">{{ $tc('ldd-design.picker.none') }}</li>
        </ul>
    </div>
</div>`,

    emits: ['select'],

    props: {
        items: { type: Array, required: true },
        active: { type: String, default: null },
        /** Namen der zuletzt gewählten Einträge (das Plugin merkt sie sich), höchstens 3 werden gezeigt. */
        recent: { type: Array, default: () => [] },
        /** Text für „keine Auswahl“ (Übersicht), z. B. „Alle Stationen“. Leer = kein Eintrag dafür. */
        overviewLabel: { type: String, default: '' },
        /** Text im Knopf ohne Auswahl, ohne wählbaren Eintrag dafür (z. B. „Ziel wählen“). overviewLabel geht vor. */
        placeholder: { type: String, default: '' },
    },

    data() {
        return { open: false, term: '' };
    },

    computed: {
        current() {
            return this.items.find((item) => item.name === this.active) || null;
        },
        recentItems() {
            return this.recent
                .filter((name) => name !== this.active)
                .map((name) => this.items.find((item) => item.name === name))
                .filter(Boolean)
                .slice(0, 3);
        },
        grouped() {
            const term = this.term.trim().toLowerCase();
            const map = new Map();
            this.items
                .filter((item) => !term || item.label.toLowerCase().includes(term))
                .forEach((item) => {
                    const key = item.group || '';
                    if (!map.has(key)) {
                        map.set(key, { key, label: item.groupLabel || '', items: [] });
                    }
                    map.get(key).items.push(item);
                });

            return [...map.values()];
        },
    },

    beforeUnmount() {
        document.removeEventListener('mousedown', this.onOutside);
    },

    methods: {
        hasCount(item) {
            return item.count !== undefined && item.count !== null;
        },

        toggle() {
            if (this.open) {
                this.close();
                return;
            }
            this.open = true;
            this.term = '';
            document.addEventListener('mousedown', this.onOutside);
            this.$nextTick(() => this.$refs.search?.focus());
        },

        close() {
            this.open = false;
            document.removeEventListener('mousedown', this.onOutside);
        },

        onOutside(event) {
            if (!this.$el.contains(event.target)) {
                this.close();
            }
        },

        pick(name) {
            this.close();
            this.$refs.trigger?.focus();
            this.$emit('select', name);
        },

        pickFirst() {
            const first = this.grouped[0]?.items[0];
            if (first) {
                this.pick(first.name);
            }
        },
    },
};
