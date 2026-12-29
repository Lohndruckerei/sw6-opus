/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Stationsleiste (ab 4.4, DESIGN.md 7.30, Korrektur AD3, Konzept §11.10): **eine** Zeile direkt unter dem Kopf jeder Station.
 * Links Filter und Suche, rechts die Sonderfunktionen der Station. So findet jeder Benutzer sie an jeder Station an derselben Stelle.
 *
 *   <ldd-workspace-frame …>
 *       <template #station-bar>
 *           <ldd-station-bar name="proba-eingang" :active-filters="activeFilters" :tools="tools" @tool="onTool" @reset-filters="reset">
 *               <template #search><sw-simple-search-field v-model:search-term="term" … /></template>
 *               <template #filters>…Filterchips, Auswahlfelder…</template>
 *           </ldd-station-bar>
 *       </template>
 *   </ldd-workspace-frame>
 *
 * - **Filter** (Slot `filters`) stehen eingeklappt hinter dem Knopf „Filter“; die Zahl zeigt, wie viele aktiv sind (`active-filters`).
 *   Sind Filter aktiv, steht daneben „Zurücksetzen“ (Ereignis `reset-filters`), damit kein Filter verdeckt wirkt. Der Benutzer kann sie
 *   offen lassen (gemerkt je `name` im Browser). `filter-summary` (z. B. „Datenprüfung: Fehler · Zahlung: offen“) erscheint zugeklappt als Text.
 * - **Suche** (Slot `search`): ein Feld „Suchen oder scannen“; die Suche im Rahmenkopf bleibt für die Suche über alle Stationen.
 * - **Sonderfunktionen** (`tools`): `[{ key, label, icon?, primary?, disabled?, tooltip?, to?, handler? }]`. Die ersten `max-visible`
 *   (Vorgabe 2) als Knöpfe, alle weiteren im Menü „Werkzeuge“. `to` = Link (Router-Adresse), sonst `handler()` bzw. Ereignis `tool(key)`.
 *   Was nur für einen Eintrag gilt (z. B. die Prüfliste), gehört nicht hierher, sondern in einen Dialog des Hauptschritts.
 *   Slot `tools` für eigene Bausteine (z. B. Maschinenwahl mit `ldd-picker`); er steht vor den Knöpfen.
 * - Nur-Ansehen: Werkzeuge mit `edit: true` entfallen, wenn `lddWorkspace.canEdit` false ist.
 */
export default {
    template: `
<section class="ldd-station-bar" :class="lddDesignClass" :aria-label="$tc('ldd-design.stationBar.label')">
    <div class="ldd-station-bar__row">
        <div class="ldd-station-bar__left">
            <button
                v-if="$slots.filters"
                type="button"
                class="ldd-station-bar__filter-toggle"
                :class="{ 'is--active': activeFilters > 0, 'is--open': open }"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-controls="panelId"
                @click="toggle"
            >
                <mt-icon name="regular-filter" size="14px" />
                <span>{{ $tc('ldd-design.stationBar.filters') }}</span>
                <b v-if="activeFilters > 0" class="ldd-station-bar__count">{{ $tc('ldd-design.stationBar.active', activeFilters, { count: activeFilters }) }}</b>
                <mt-icon :name="open ? 'regular-chevron-up-xs' : 'regular-chevron-down-xs'" size="10px" />
            </button>
            <span v-if="!open && activeFilters > 0 && filterSummary" class="ldd-station-bar__summary" :title="filterSummary">{{ filterSummary }}</span>
            <button
                v-if="activeFilters > 0"
                type="button"
                class="ldd-station-bar__reset"
                @click="$emit('reset-filters')"
            >{{ $tc('ldd-design.stationBar.reset') }}</button>
            <div v-if="$slots.search" class="ldd-station-bar__search"><slot name="search" /></div>
        </div>

        <div v-if="$slots.tools || visibleTools.length || menuTools.length" class="ldd-station-bar__right" role="toolbar" :aria-label="$tc('ldd-design.stationBar.tools')">
            <slot name="tools" />
            <template v-for="tool in visibleTools" :key="tool.key">
                <router-link
                    v-if="tool.to && !tool.disabled"
                    class="ldd-station-bar__tool"
                    :class="{ 'is--primary': tool.primary }"
                    :to="tool.to"
                    v-tooltip="{ message: tool.tooltip || '', disabled: !tool.tooltip }"
                >
                    <mt-icon v-if="tool.icon" :name="tool.icon" size="14px" />
                    {{ tool.label }}
                </router-link>
                <button
                    v-else
                    type="button"
                    class="ldd-station-bar__tool"
                    :class="{ 'is--primary': tool.primary }"
                    :disabled="!!tool.disabled"
                    v-tooltip="{ message: tool.tooltip || '', disabled: !tool.tooltip, showOnDisabledElements: true }"
                    @click="run(tool)"
                >
                    <mt-icon v-if="tool.icon" :name="tool.icon" size="14px" />
                    {{ tool.label }}
                </button>
            </template>
            <div v-if="menuTools.length" class="ldd-station-bar__menu-wrap">
                <button
                    type="button"
                    class="ldd-station-bar__tool"
                    aria-haspopup="menu"
                    :aria-expanded="menuOpen ? 'true' : 'false'"
                    @click="menuOpen = !menuOpen"
                >
                    <mt-icon name="regular-tools" size="14px" />
                    {{ $tc('ldd-design.stationBar.more') }}
                    <mt-icon name="regular-chevron-down-xs" size="10px" />
                </button>
                <div v-if="menuOpen" class="ldd-station-bar__menu" role="menu">
                    <button
                        v-for="tool in menuTools"
                        :key="tool.key"
                        type="button"
                        role="menuitem"
                        class="ldd-station-bar__menu-item"
                        :disabled="!!tool.disabled"
                        :title="tool.tooltip || null"
                        @click="run(tool)"
                    >
                        <mt-icon v-if="tool.icon" :name="tool.icon" size="14px" />
                        {{ tool.label }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div v-if="$slots.filters" v-show="open" :id="panelId" class="ldd-station-bar__panel">
        <slot name="filters" />
    </div>
</section>`,

    inject: { lddWorkspace: { default: null } },

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['tool', 'reset-filters', 'toggle-filters'],

    props: {
        /** Schlüssel zum Merken „Filter offen“ (je Station eindeutig, z. B. 'proba-eingang') */
        name: { type: String, default: '' },
        /** Anzahl aktiver Filter; > 0 zeigt Zahl und „Zurücksetzen“ */
        activeFilters: { type: Number, default: 0 },
        /** Kurztext der aktiven Filter, zugeklappt sichtbar */
        filterSummary: { type: String, default: '' },
        tools: { type: Array, default: () => [] },
        maxVisible: { type: Number, default: 2 },
        /** Filter beim ersten Besuch offen (Vorgabe zu) */
        filtersOpen: { type: Boolean, default: false },
    },

    data() {
        return { open: this.readOpen(), menuOpen: false, panelId: `ldd-station-bar-${Math.random().toString(36).slice(2, 8)}` };
    },

    computed: {
        allowedTools() {
            const readOnly = this.lddWorkspace && this.lddWorkspace.canEdit === false;

            return this.tools.filter((tool) => tool && tool.key && !(readOnly && tool.edit));
        },

        visibleTools() {
            return this.allowedTools.slice(0, this.maxVisible);
        },

        menuTools() {
            return this.allowedTools.slice(this.maxVisible);
        },

        storageKey() {
            return this.name ? `ldd.stationBar.${this.name}.filters` : null;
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
        readOpen() {
            try {
                const key = this.name ? `ldd.stationBar.${this.name}.filters` : null;
                const stored = key ? window.localStorage.getItem(key) : null;

                return stored === null ? this.filtersOpen : stored === 'open';
            } catch {
                return this.filtersOpen;
            }
        },

        toggle() {
            this.open = !this.open;
            this.$emit('toggle-filters', this.open);
            if (!this.storageKey) {
                return;
            }
            try {
                window.localStorage.setItem(this.storageKey, this.open ? 'open' : 'closed');
            } catch {
                // ohne Speicher bleibt die Wahl bis zum Neuladen
            }
        },

        run(tool) {
            this.menuOpen = false;
            if (tool.disabled) {
                return;
            }
            if (tool.to) {
                this.$router.push(tool.to);

                return;
            }
            this.$emit('tool', tool.key);
            if (typeof tool.handler === 'function') {
                tool.handler();
            }
        },

        onDocumentClick(event) {
            if (this.menuOpen && this.$el && !this.$el.querySelector('.ldd-station-bar__menu-wrap')?.contains(event.target)) {
                this.menuOpen = false;
            }
        },

        onKeydown(event) {
            if (event.key === 'Escape') {
                this.menuOpen = false;
            }
        },
    },
};
