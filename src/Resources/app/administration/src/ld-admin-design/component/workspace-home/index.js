/* GENERIERT aus ld-admin-design 4.0.0 (cd64e67) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { workspaces } from '../../workspace';

/**
 * Startseiten (4.0, DESIGN.md 7.20, A1 c): Gesamt-Startseite der Person und je Ordo-Arbeitsplatz eine, im Arbeitsplatz-Rahmen.
 * Route über `workspaceHomeRoutes()` (Ordo); Prop `workspaceId` = Ordo-Arbeitsplatz, null = Gesamt.
 *
 * Stufe 1: Zählerkacheln je Station (Zahl, Warnton, Klick öffnet die Station), dazu die Kacheln angemeldeter Stationstypen (`tiles`).
 * „Kacheln anpassen“ wählt die Stationen; die Wahl gilt nur für den Benutzer (user_config `<homeConfigKey>` bzw.
 * `<homeConfigKey>.<workspaceId>`, Vorgabe 'ld.ordo.home', Wert { tiles: [stationId, …] }). Ohne eigene Wahl: `homeTiles` des
 * Arbeitsplatzes aus Ordo, sonst alle Stationen; auf der Gesamt-Startseite nur die Arbeitsplätze zum Bearbeiten.
 */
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
    <div class="ldd-workspace-home" :class="lddDesignClass">
        <div class="ldd-workspace-frame__head">
            <h1 class="ldd-workspace-frame__heading">{{ pageTitle }}</h1>
            <mt-button v-if="sections.length" variant="secondary" size="small" :disabled="saving" @click="toggleEdit">
                <mt-icon :name="editing ? 'regular-checkmark-xs' : 'regular-pencil-s'" size="12px" />
                {{ editing ? $tc('ldd-design.home.done') : $tc('ldd-design.home.customize') }}
            </mt-button>
        </div>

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
                <a href="#" @click.prevent="openWorkspace(section)">{{ section.name }}</a>
                <mt-icon v-if="section.mode === 'view'" name="regular-eye" size="12px" v-tooltip="$tc('ldd-design.workspace.readOnly')" />
            </h2>
            <div class="ldd-workspace-home__tiles">
                <template v-for="station in section.stations" :key="station.id">
                    <button
                        v-if="editing"
                        type="button"
                        class="ldd-workspace-home__tile is--edit"
                        :class="{ 'is--off': !isPinned(station) }"
                        :aria-pressed="isPinned(station) ? 'true' : 'false'"
                        @click="togglePin(station)"
                    >
                        <span class="ldd-workspace-home__tile-head">
                            <mt-icon :name="isPinned(station) ? 'regular-checkmark-xs' : 'regular-plus-xs'" size="14px" />
                            {{ station.label }}
                        </span>
                    </button>
                    <template v-else-if="isPinned(station)">
                        <a
                            href="#"
                            class="ldd-workspace-home__tile"
                            :class="{ 'is--warn': station.warn, 'is--empty': station.count === 0 }"
                            @click.prevent="openStation(section, station)"
                        >
                            <span class="ldd-workspace-home__tile-head">
                                <mt-icon :name="station.icon || 'regular-circle'" size="14px" />
                                {{ station.label }}
                            </span>
                            <b class="ldd-workspace-home__tile-value">{{ station.count === null || station.count === undefined ? '–' : station.count }}</b>
                        </a>
                        <a
                            v-for="tile in (extraTiles[station.id] || [])"
                            :key="station.id + '.' + tile.key"
                            href="#"
                            class="ldd-workspace-home__tile"
                            :class="tile.state ? 'is--' + tile.state : null"
                            @click.prevent="openTile(section, station, tile)"
                        >
                            <span class="ldd-workspace-home__tile-head">{{ tile.label }}</span>
                            <b class="ldd-workspace-home__tile-value">{{ tile.value }}</b>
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
            pinned: null,
            configFor: null,
            extraTiles: {},
            tilesAt: 0,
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
            return this.workspace ? this.workspace.name : this.$tc('ldd-design.workspace.home');
        },

        /** Abschnitte je Arbeitsplatz (Gesamt: Bearbeiten zuerst; jede Station nur im ersten Abschnitt, in dem sie steht). */
        sections() {
            const list = this.nav?.workspaces || [];
            if (this.workspaceId) {
                return this.workspace ? [this.workspace] : [];
            }
            const seen = new Set();
            const sorted = [...list.filter((item) => item.mode !== 'view'), ...list.filter((item) => item.mode === 'view')];

            return sorted.map((item) => ({
                ...item,
                stations: item.stations.filter((station) => !seen.has(station.id) && seen.add(station.id)),
            })).filter((item) => item.stations.length);
        },

        visibleSections() {
            return this.editing ? this.sections : this.sections.filter((section) => section.stations.some((station) => this.isPinned(station)));
        },

        /** Vorgabe ohne eigene Wahl: homeTiles des Arbeitsplatzes, sonst alle Stationen; Gesamt nur Arbeitsplätze zum Bearbeiten. */
        defaultPinned() {
            const ids = [];
            this.sections.forEach((section) => {
                if (!this.workspaceId && section.mode === 'view') {
                    return;
                }
                const own = Array.isArray(section.homeTiles) && section.homeTiles.length ? section.homeTiles : null;
                section.stations.forEach((station) => {
                    if (!own || own.includes(station.id)) {
                        ids.push(station.id);
                    }
                });
            });

            return ids;
        },
    },

    watch: {
        configKey() {
            this.editing = false;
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
        },

        isPinned(station) {
            return (this.pinned || this.defaultPinned).includes(station.id);
        },

        togglePin(station) {
            const current = [...(this.pinned || this.defaultPinned)];
            this.pinned = current.includes(station.id) ? current.filter((id) => id !== station.id) : [...current, station.id];
        },

        toggleEdit() {
            if (this.editing) {
                this.saveConfig();
            }
            this.editing = !this.editing;
        },

        loadConfig() {
            const key = this.configKey;
            this.configFor = key;
            this.pinned = null;
            const service = Shopware.Service('userConfigService');
            if (!service) {
                return;
            }
            Promise.resolve(service.search([key]))
                .then((response) => {
                    const value = response?.data?.[key];
                    if (this.configFor === key && value && Array.isArray(value.tiles)) {
                        this.pinned = value.tiles;
                    }
                })
                .catch(() => null);
        },

        saveConfig() {
            if (!this.pinned) {
                return;
            }
            const service = Shopware.Service('userConfigService');
            this.saving = true;
            Promise.resolve(service?.upsert({ [this.configKey]: { tiles: this.pinned } }))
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

        // Kacheln der angemeldeten Typen: höchstens einmal je Minute (die Leiste lädt alle 60 s)
        loadExtraTiles() {
            if (!this.registry?.loadTiles || Date.now() - this.tilesAt < 55000) {
                return;
            }
            this.tilesAt = Date.now();
            const stations = this.sections.flatMap((section) => section.stations)
                .filter((station) => station.resolved?.source === 'type' && this.isPinned(station));
            if (!stations.length) {
                return;
            }
            this.registry.loadTiles(stations).then((tiles) => {
                this.extraTiles = tiles;
            });
        },

        openWorkspace(section) {
            this.$router.push({ name: this.homeRoute, params: { workspaceId: section.id } });
        },

        openStation(section, station) {
            this.rememberWorkspace(section.id);
            this.$router.push(station.to);
        },

        openTile(section, station, tile) {
            this.rememberWorkspace(section.id);
            this.$router.push(tile.to || station.to);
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
