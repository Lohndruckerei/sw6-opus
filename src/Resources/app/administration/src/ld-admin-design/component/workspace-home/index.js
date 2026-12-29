/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { workspaces } from '../../workspace';

/**
 * Startseiten (4.0, DESIGN.md 7.20, A1 c; Kacheln 4.2, DESIGN.md 7.23): Gesamt-Startseite der Person und je Ordo-Arbeitsplatz eine, im
 * Arbeitsplatz-Rahmen. Route über `workspaceHomeRoutes()` (Ordo); ohne `workspaceId` „Mein Tag“ (eine Startseite je Person, umstellbar),
 * mit `workspaceId` die schlichte Übersicht der Stationen dieses Arbeitsplatzes.
 *
 * Kacheln: Zählerkachel je Station (Zahl, Warnton, Klick öffnet die Station), die `tiles` angemeldeter Stationstypen und ab 4.2 die
 * Kacheln der Plugins (`registerHomeTile`: Kennzahl, kurze Liste, eigene Komponente). Gesamt-Startseite: Abschnitt „Überblick“ mit den
 * Plugin-Kacheln, dann ein Abschnitt je Arbeitsplatz (Bearbeiten zuerst, jede Station nur einmal). Startseite eines Arbeitsplatzes:
 * seine Stationen und die Plugin-Kacheln, deren `stationTypes` darin vorkommen.
 *
 * Persönlich („Kacheln anpassen“): an- und abwählen und verschieben (Pfeile oder Ziehen), nur für den Benutzer in user_config
 * `<homeConfigKey>` bzw. `<homeConfigKey>.<workspaceId>` (Vorgabe 'ld.ordo.home'). Wert ab 4.2 `{ tiles: [id, …], hidden: [id, …] }`:
 * `tiles` = Reihenfolge, `hidden` = abgewählt; neue Kacheln erscheinen damit von selbst. Stand 4.0 `{ tiles }` (nur `tiles` sichtbar)
 * wird weiter gelesen. IDs: Stations-ID oder `tile:<key>`. Ohne eigene Wahl: `homeTiles` aus Ordo, sonst alle Stationen, dazu alle
 * Plugin-Kacheln; auf der Gesamt-Startseite nur die Arbeitsplätze zum Bearbeiten.
 */
const TILE_PREFIX = 'tile:';
const TILE_RELOAD_MS = 55000;

export default {
    template: `
<ldd-workspace-frame
    :route="homeRoute"
    :title="pageTitle"
    icon="regular-home"
    :home="true"
    :home-workspace="workspaceId"
    admin-route="sw.dashboard.index"
    @nav="onNav"
>
    <div class="ldd-workspace-home" :class="[lddDesignClass, { 'is--editing': editing }]">
        <div class="ldd-workspace-frame__head">
            <h1 class="ldd-workspace-frame__heading">{{ pageTitle }}</h1>
            <mt-button v-if="!workspaceId && sections.length" variant="secondary" size="small" :disabled="saving" @click="toggleEdit">
                <mt-icon :name="editing ? 'regular-checkmark-xs' : 'regular-pencil-s'" size="12px" />
                {{ editing ? $tc('ldd-design.home.done') : $tc('ldd-design.home.customize') }}
            </mt-button>
            <mt-button v-if="editing && custom" variant="secondary" size="small" :disabled="saving" @click="resetConfig">
                {{ $tc('ldd-design.home.reset') }}
            </mt-button>
        </div>

        <ldd-view-note v-if="workspace && workspace.mode === 'view'" :station="workspace.name" />

        <p v-if="editing" class="ldd-workspace-home__hint">{{ $tc('ldd-design.home.customizeHelp') }}</p>

        <mt-empty-state
            v-if="loaded && !sections.length"
            :headline="$tc('ldd-design.home.emptyTitle')"
            :description="$tc('ldd-design.home.emptyText')"
            icon="regular-home"
        />

        <section v-for="section in visibleSections" :key="section.id" class="ldd-workspace-home__section">
            <h2 v-if="!workspaceId" class="ldd-workspace-home__title">
                <mt-icon :name="section.icon || 'regular-users'" size="16px" />
                <a v-if="!section.overview" href="#" @click.prevent="openWorkspace(section)">{{ section.name }}</a>
                <span v-else>{{ section.name }}</span>
                <mt-icon v-if="section.mode === 'view'" name="regular-eye" size="12px" v-tooltip="$tc('ldd-design.workspace.readOnly')" />
            </h2>
            <div class="ldd-workspace-home__tiles">
                <template v-for="(item, index) in itemsOf(section)" :key="item.id">
                    <div
                        v-if="editing"
                        class="ldd-workspace-home__tile is--edit"
                        :class="[{ 'is--off': !isShown(item), 'is--drag': dragId === item.id }, item.tile ? 'is--' + (item.tile.size || 'small') : null]"
                        draggable="true"
                        @dragstart="dragStart(item)"
                        @dragover.prevent
                        @drop.prevent="dropOn(section, item)"
                        @dragend="dragId = null"
                    >
                        <button
                            type="button"
                            class="ldd-workspace-home__pin"
                            :aria-pressed="isShown(item) ? 'true' : 'false'"
                            @click="toggleShown(item)"
                        >
                            <mt-icon :name="isShown(item) ? 'regular-checkmark-xs' : 'regular-plus-xs'" size="14px" />
                            <span>{{ item.label }}</span>
                        </button>
                        <span class="ldd-workspace-home__move">
                            <mt-icon name="regular-grip-vertical-s" size="12px" class="ldd-workspace-home__grip" />
                            <button
                                type="button"
                                :disabled="index === 0"
                                :aria-label="$t('ldd-design.home.moveBack', { name: item.label })"
                                @click="move(section, item, -1)"
                            ><mt-icon name="regular-chevron-left-xs" size="12px" /></button>
                            <button
                                type="button"
                                :disabled="index === itemsOf(section).length - 1"
                                :aria-label="$t('ldd-design.home.moveForward', { name: item.label })"
                                @click="move(section, item, 1)"
                            ><mt-icon name="regular-chevron-right-xs" size="12px" /></button>
                        </span>
                    </div>

                    <template v-else>
                        <a
                            v-if="item.station"
                            href="#"
                            class="ldd-workspace-home__tile"
                            :class="{ 'is--warn': item.station.warn, 'is--info': item.station.info, 'is--empty': item.station.count === 0 }"
                            @click.prevent="openStation(section, item.station)"
                        >
                            <span class="ldd-workspace-home__tile-head" :title="item.label">
                                <mt-icon :name="item.station.icon || 'regular-circle'" size="14px" />
                                {{ item.label }}
                            </span>
                            <b class="ldd-workspace-home__tile-value">{{ item.station.count === null || item.station.count === undefined ? '–' : item.station.count }}</b>
                        </a>
                        <component
                            v-if="item.tile && item.tile.component"
                            :is="item.tile.component"
                            class="ldd-workspace-home__tile"
                            :class="'is--' + (item.tile.size || 'small')"
                            :tile="item.tile"
                            :data="tileData[item.tile.key] || null"
                            :workspace-id="workspaceId"
                        />
                        <a
                            v-for="card in cardsOf(item)"
                            :key="card.id"
                            href="#"
                            class="ldd-workspace-home__tile ldd-workspace-home__card"
                            :class="card.classes"
                            :aria-busy="card.loading ? 'true' : null"
                            @click.prevent="openCard(section, item, card)"
                        >
                            <span class="ldd-workspace-home__tile-head" :title="card.label">
                                <mt-icon v-if="card.icon" :name="card.icon" size="14px" />
                                {{ card.label }}
                            </span>
                            <b class="ldd-workspace-home__tile-value">
                                {{ card.value }}<small v-if="card.unit" class="ldd-workspace-home__tile-unit">{{ card.unit }}</small>
                            </b>
                            <span v-if="card.compare" class="ldd-workspace-home__tile-text">{{ card.compare }}</span>
                            <span v-if="card.hint" class="ldd-workspace-home__tile-text">{{ card.hint }}</span>
                            <span v-if="card.series.length" class="ldd-workspace-home__series" aria-hidden="true">
                                <i
                                    v-for="(bar, barIndex) in card.series"
                                    :key="barIndex"
                                    :style="{ height: bar.height + '%' }"
                                    :title="bar.title"
                                ></i>
                            </span>
                            <ul v-if="card.rows.length" class="ldd-workspace-home__tile-list">
                                <li v-for="(row, rowIndex) in card.rows" :key="rowIndex">
                                    <a v-if="row.to" href="#" @click.prevent.stop="go(row.to)">{{ row.label }}</a>
                                    <span v-else>{{ row.label }}</span>
                                    <b v-if="row.value !== ''">{{ row.value }}</b>
                                </li>
                            </ul>
                        </a>
                    </template>
                </template>
            </div>
        </section>
    </div>
</ldd-workspace-frame>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    props: {
        /** Ordo-Arbeitsplatz; null = Gesamt-Startseite der Person */
        workspaceId: { type: String, required: false, default: null },
    },

    data() {
        return {
            nav: null,
            loaded: false,
            editing: false,
            saving: false,
            /** eigene Wahl: { tiles: [id] (Reihenfolge), hidden: [id] | null (null = Stand 4.0: nur tiles sichtbar) } oder null */
            config: null,
            configFor: null,
            extraTiles: {},
            tilesAt: 0,
            tileData: {},
            pluginTilesAt: 0,
            /** Kennzahlen vom Server (Ordo homeEndpoint): { sections, stationTiles } oder null */
            serverHome: null,
            serverFor: null,
            serverAt: 0,
            dragId: null,
        };
    },

    computed: {
        registry() {
            return workspaces();
        },

        source() {
            return this.registry?.navSource?.() || null;
        },

        homeRoute() {
            return this.source?.homeRoute || this.$route?.name || 'ldd.home';
        },

        configKey() {
            const base = this.source?.homeConfigKey || 'ld.ordo.home';

            return this.workspaceId ? `${base}.${this.workspaceId}` : base;
        },

        workspace() {
            return this.workspaceId ? (this.nav?.workspaces || []).find((item) => item.id === this.workspaceId) || null : null;
        },

        pageTitle() {
            // Eine Startseite je Person („Mein Tag“, 7.20); mit `workspaceId` nur die Übersicht dieses Arbeitsplatzes.
            return this.workspace ? this.workspace.name : this.$tc('ldd-design.workspace.home');
        },

        custom() {
            return !!this.config;
        },

        /** Plugin-Kacheln (registerHomeTile), nach Recht gefiltert; nur auf „Mein Tag“. */
        pluginTiles() {
            if (this.workspaceId || !this.registry?.availableHomeTiles || !this.nav) {
                return [];
            }

            return this.registry.availableHomeTiles(null);
        },

        /** Abschnitte: „Mein Tag“ = „Überblick“ (Plugin-Kacheln) + je Arbeitsplatz (Bearbeiten zuerst, jede Station nur einmal);
         *  Arbeitsplatz-Übersicht = nur seine Stationen. */
        sections() {
            const list = this.nav?.workspaces || [];
            const tiles = this.pluginTiles.map((tile) => ({ id: TILE_PREFIX + tile.key, tile, label: this.text(tile.label) }));
            // Kennzahlen der Rolle vom Server (Ordo, 4.2): je Abschnitt oben, Kachel-ID 'tile:<key>' wie bei registerHomeTile
            const server = (this.serverHome?.sections || [])
                .map((section) => ({
                    id: `srv:${section.key}`,
                    name: this.text(section.label),
                    icon: section.icon || 'regular-chart-bar',
                    overview: true,
                    mode: 'edit',
                    items: (section.tiles || []).filter((tile) => tile && tile.key)
                        .map((tile) => ({ id: TILE_PREFIX + tile.key, server: tile, label: this.text(tile.label) })),
                }))
                .filter((section) => section.items.length);
            const stationItems = (stations) => stations.map((station) => ({ id: station.id, station, label: station.label }));
            if (this.workspaceId) {
                return this.workspace ? [{ ...this.workspace, items: stationItems(this.workspace.stations) }] : [];
            }
            const seen = new Set();
            const sorted = [...list.filter((item) => item.mode !== 'view'), ...list.filter((item) => item.mode === 'view')];
            const result = sorted.map((item) => ({
                ...item,
                items: stationItems(item.stations.filter((station) => !seen.has(station.id) && seen.add(station.id))),
            })).filter((item) => item.items.length);
            if (tiles.length && (result.length || list.length)) {
                result.unshift({ id: 'ldd-overview', name: this.$tc('ldd-design.home.overview'), icon: 'regular-chart-bar', overview: true, mode: 'edit', items: tiles });
            }

            return [...server, ...result];
        },

        visibleSections() {
            return this.editing ? this.sections : this.sections.filter((section) => section.items.some((item) => this.isShown(item)));
        },

        /** Vorgabe ohne eigene Wahl: homeTiles des Arbeitsplatzes, sonst alle Stationen; Gesamt nur Arbeitsplätze zum Bearbeiten; alle Plugin-Kacheln. */
        defaultShown() {
            const ids = new Set();
            this.sections.forEach((section) => {
                if (!this.workspaceId && section.mode === 'view') {
                    return;
                }
                const own = Array.isArray(section.homeTiles) && section.homeTiles.length ? section.homeTiles : null;
                section.items.forEach((item) => {
                    if (item.tile || item.server || !own || own.includes(item.id)) {
                        ids.add(item.id);
                    }
                });
            });

            return ids;
        },
    },

    watch: {
        configKey() {
            this.editing = false;
            this.tileData = {};
            this.pluginTilesAt = 0;
            this.serverHome = null;
            this.serverFor = null;
            this.loadConfig();
        },
    },

    created() {
        this.loadConfig();
    },

    methods: {
        onNav(nav) {
            this.nav = nav;
            this.loaded = true;
            this.loadExtraTiles();
            this.loadServerHome();
            this.$nextTick(() => this.loadPluginTiles());
        },

        text(label) {
            return label && /^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(label) ? this.$tc(label) : (label || '');
        },

        isShown(item) {
            // Die Arbeitsplatz-Übersicht ist nicht umstellbar: immer alle Stationen
            if (this.workspaceId) {
                return true;
            }
            const config = this.config;
            if (!config) {
                return this.defaultShown.has(item.id);
            }
            if (Array.isArray(config.hidden)) {
                return !config.hidden.includes(item.id);
            }
            // Stand 4.0: nur gewählte Stationen; Plugin-Kacheln gab es da noch nicht, sie erscheinen
            return config.tiles.includes(item.id) || !!item.tile || !!item.server;
        },

        /** Einträge eines Abschnitts in der Reihenfolge des Benutzers (unbekannte in Vorgabe-Reihenfolge dahinter). */
        itemsOf(section, all = this.editing) {
            const items = all ? section.items : section.items.filter((item) => this.isShown(item));
            const order = this.config?.tiles || [];
            const rank = (item) => {
                const index = order.indexOf(item.id);

                return index < 0 ? order.length + section.items.indexOf(item) : index;
            };

            return [...items].sort((a, b) => rank(a) - rank(b));
        },

        /** Aktuelle Wahl als 4.2-Wert (alle Einträge aller Abschnitte in Anzeige-Reihenfolge). */
        currentConfig() {
            const all = this.sections.flatMap((section) => this.itemsOf(section, true));

            return {
                tiles: all.map((item) => item.id),
                hidden: all.filter((item) => !this.isShown(item)).map((item) => item.id),
            };
        },

        toggleShown(item) {
            const next = this.currentConfig();
            next.hidden = next.hidden.includes(item.id) ? next.hidden.filter((id) => id !== item.id) : [...next.hidden, item.id];
            this.config = next;
        },

        move(section, item, delta) {
            const list = this.itemsOf(section).map((entry) => entry.id);
            const from = list.indexOf(item.id);
            const to = from + delta;
            if (from < 0 || to < 0 || to >= list.length) {
                return;
            }
            list.splice(to, 0, list.splice(from, 1)[0]);
            this.applySectionOrder(section, list);
        },

        dragStart(item) {
            this.dragId = item.id;
        },

        dropOn(section, target) {
            const list = this.itemsOf(section).map((entry) => entry.id);
            const from = list.indexOf(this.dragId);
            const to = list.indexOf(target.id);
            this.dragId = null;
            if (from < 0 || to < 0 || from === to) {
                return;
            }
            list.splice(to, 0, list.splice(from, 1)[0]);
            this.applySectionOrder(section, list);
        },

        applySectionOrder(section, ids) {
            const next = this.currentConfig();
            const own = new Set(ids);
            const first = next.tiles.findIndex((id) => own.has(id));
            const rest = next.tiles.filter((id) => !own.has(id));
            rest.splice(first < 0 ? rest.length : first, 0, ...ids);
            this.config = { ...next, tiles: rest };
        },

        toggleEdit() {
            if (this.editing) {
                this.saveConfig();
            }
            this.editing = !this.editing;
            if (!this.editing) {
                this.pluginTilesAt = 0;
                this.loadPluginTiles();
            }
        },

        loadConfig() {
            const key = this.configKey;
            this.configFor = key;
            this.config = null;
            const service = Shopware.Service('userConfigService');
            if (!service || this.workspaceId) {
                return;
            }
            Promise.resolve(service.search([key]))
                .then((response) => {
                    const value = response?.data?.[key];
                    if (this.configFor === key && value && Array.isArray(value.tiles)) {
                        this.config = { tiles: value.tiles, hidden: Array.isArray(value.hidden) ? value.hidden : null };
                    }
                })
                .catch(() => null);
        },

        saveConfig(value = this.config) {
            if (value === undefined) {
                return;
            }
            const service = Shopware.Service('userConfigService');
            this.saving = true;
            Promise.resolve(service?.upsert({ [this.configKey]: value }))
                .catch(() => {
                    Shopware.Store.get('notification')?.createNotification?.({
                        variant: 'error',
                        message: this.$tc('ldd-design.home.saveError'),
                    });
                })
                .finally(() => {
                    this.saving = false;
                });
        },

        /** Zurück zur Vorgabe (Ordo-Kacheln bzw. alle): eigene Wahl leeren. */
        resetConfig() {
            // Leerer Wert (ohne tiles) gilt beim Laden als „keine eigene Wahl“
            this.config = null;
            this.saveConfig({});
        },

        // Kacheln der angemeldeten Typen: höchstens einmal je Minute (die Leiste lädt alle 60 s)
        loadExtraTiles() {
            if (!this.registry?.loadTiles || Date.now() - this.tilesAt < TILE_RELOAD_MS) {
                return;
            }
            this.tilesAt = Date.now();
            const stations = this.sections.flatMap((section) => section.items)
                .filter((item) => item.station?.resolved?.source === 'type' && this.isShown(item))
                .map((item) => item.station);
            if (!stations.length) {
                return;
            }
            this.registry.loadTiles(stations).then((tiles) => {
                this.extraTiles = tiles;
            });
        },

        // Plugin-Kacheln (4.2): nur die sichtbaren, höchstens einmal je Minute
        loadPluginTiles() {
            if (!this.registry?.loadHomeTiles || this.editing || Date.now() - this.pluginTilesAt < TILE_RELOAD_MS) {
                return;
            }
            const keys = this.sections.flatMap((section) => section.items)
                .filter((item) => item.tile && this.isShown(item))
                .map((item) => item.tile.key);
            if (!keys.length) {
                return;
            }
            this.pluginTilesAt = Date.now();
            const key = this.configKey;
            this.registry.loadHomeTiles(keys, { workspaceId: this.workspaceId }).then((data) => {
                if (this.configKey === key) {
                    this.tileData = { ...this.tileData, ...data };
                }
            });
        },

        // Kennzahlen vom Server (Ordo homeEndpoint, 4.2): eine Anfrage je Startseite, höchstens einmal je Minute
        loadServerHome() {
            if (this.workspaceId || !this.registry?.loadHome || !this.source?.homeEndpoint) {
                return;
            }
            const key = this.configKey;
            if (this.serverFor === key && Date.now() - this.serverAt < TILE_RELOAD_MS) {
                return;
            }
            this.serverFor = key;
            this.serverAt = Date.now();
            this.registry.loadHome(this.workspaceId).then((data) => {
                if (this.configKey === key) {
                    this.serverHome = data && typeof data === 'object' ? data : null;
                }
            });
        },

        /** Kacheln eines Eintrags in einheitlicher Form (Plugin-Kachel, Server-Kachel, Zusatzkacheln einer Station). */
        cardsOf(item) {
            if (item.station) {
                const extra = (this.extraTiles[item.station.id] || []).map((tile) => this.card(tile, { fallbackTo: item.station.to }));
                const server = (this.serverHome?.stationTiles?.[item.station.id] || []).map((tile) => this.card(tile, { fallbackTo: item.station.to }));

                return [...extra, ...server];
            }
            if (item.server) {
                return [this.card(item.server, { size: item.server.size })];
            }
            if (item.tile && !item.tile.component) {
                const data = this.tileData[item.tile.key];
                if (!data) {
                    return [this.card({ key: item.tile.key, label: item.tile.label, icon: item.tile.icon }, { size: item.tile.size, loading: true, fallbackTo: item.tile.to })];
                }
                if (data.error) {
                    return [this.card({ key: item.tile.key, label: item.tile.label, icon: item.tile.icon, value: '!', format: 'text', state: 'err',
                        hint: this.$tc('ldd-design.home.tileError') }, { size: item.tile.size })];
                }

                return [this.card({ key: item.tile.key, label: item.tile.label, icon: item.tile.icon, ...data }, { size: item.tile.size, fallbackTo: item.tile.to })];
            }

            return [];
        },

        /**
         * Kachel → Anzeige. Felder (Ordo-Vertrag 1.25 und registerHomeTile): key, label, icon, value, format (number|currency|percent|
         * duration|text), unit, state (ok|warn|err|muted), hint (oder text), compare { value, label }, rows (oder items) bis 5, series, to.
         */
        card(tile, { size = null, loading = false, fallbackTo = null } = {}) {
            const series = Array.isArray(tile.series) ? tile.series.slice(-14) : [];
            const max = Math.max(0, ...series.map((bar) => Number(bar.value) || 0));
            const rows = (tile.rows || tile.items || []).slice(0, 5).map((row) => ({
                label: this.text(row.label),
                value: row.value === undefined || row.value === null ? '' : this.formatValue(row.value, row.format || tile.format),
                to: row.to || null,
            }));
            const compare = tile.compare && tile.compare.value !== undefined && tile.compare.value !== null
                ? `${{ up: '↑ ', down: '↓ ', flat: '→ ' }[tile.compare.trend] || ''}${this.text(tile.compare.label) || this.$tc('ldd-design.home.compare')}: ${this.formatValue(tile.compare.value, tile.format)}${tile.unit ? ` ${tile.unit}` : ''}`
                : '';
            const to = tile.to || fallbackTo || null;

            return {
                id: `${tile.plugin || ''}:${tile.key}`,
                label: this.text(tile.label),
                icon: tile.icon || null,
                value: loading ? '…' : this.formatValue(tile.value, tile.format),
                unit: loading || tile.format === 'currency' || tile.format === 'percent' || tile.format === 'duration' ? '' : (tile.unit || ''),
                hint: this.text(tile.hint || tile.text || ''),
                compare,
                rows,
                series: series.map((bar) => ({
                    height: max ? Math.max(4, Math.round((Number(bar.value) || 0) / max * 100)) : 4,
                    title: `${this.text(bar.label)}: ${this.formatValue(bar.value, tile.format)}`,
                })),
                to,
                loading,
                classes: [
                    `is--${size || tile.size || 'small'}`,
                    tile.state ? `is--${tile.state}` : null,
                    to ? null : 'is--static',
                ],
            };
        },

        /** Wert nach `format`: number, currency (EUR oder unit), percent (12.5 → 12,5 %), duration (Sekunden → 2 h 15 min, 3 T 4 h), text. */
        formatValue(value, format = 'number') {
            if (value === undefined || value === null || value === '') {
                return '–';
            }
            const locale = Shopware.Store.get('session')?.currentLocale || 'de-DE';
            const number = Number(value);
            if (format === 'text' || Number.isNaN(number)) {
                return String(value);
            }
            try {
                if (format === 'currency') {
                    return new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).format(number);
                }
                if (format === 'percent') {
                    return `${new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(number)} %`;
                }
                if (format === 'duration') {
                    // Sekunden (Ordo-Vertrag 1.25, 5.16.4); unter einer Minute „< 1 min“
                    if (number > 0 && number < 60) {
                        return '< 1 min';
                    }
                    const minutes = Math.round(number / 60);
                    const days = Math.floor(minutes / 1440);
                    const hours = Math.floor((minutes % 1440) / 60);
                    const rest = minutes % 60;
                    if (days) {
                        return hours ? `${days} T ${hours} h` : `${days} T`;
                    }
                    if (hours) {
                        return rest ? `${hours} h ${rest} min` : `${hours} h`;
                    }

                    return `${rest} min`;
                }

                return new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }).format(number);
            } catch {
                return String(value);
            }
        },

        openCard(section, item, card) {
            if (!card.to) {
                return;
            }
            if (item.station) {
                this.rememberWorkspace(section.id);
            }
            this.go(card.to);
        },

        go(to) {
            this.$router.push(to);
        },

        openWorkspace(section) {
            this.$router.push({ name: this.homeRoute, params: { workspaceId: section.id } });
        },

        openStation(section, station) {
            this.rememberWorkspace(section.id);
            this.$router.push(station.to);
        },

        rememberWorkspace(id) {
            try {
                const user = Shopware.Store.get('session').currentUser;
                window.sessionStorage.setItem(`ld-admin-workspace.ws.${user ? user.id : 'x'}`, id);
            } catch {
                // ohne Speicher gilt ?ws= in der Adresse
            }
        },
    },
};
