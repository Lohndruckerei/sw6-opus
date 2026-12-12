// Stile von Opus erst mit der Arbeitsoberfläche laden (eigene CSS-Datei, lädt Vite beim Nachladen mit). Alle Routen
// von Opus zeigen lu-workspace; fremde Admin-Seiten laden so nur noch das gemeinsame Admin-Design.
import '../../opus.scss';
import opusApi, { apiError } from '../../service/opus-api';
import setupApi from '../../service/setup-api';
import { LAST_STATION_KEY, RECENT_STATIONS_KEY } from '../../constants';

const { Mixin } = Shopware;

/** A3: Seitenleiste „Auftrag“ von Ordo (Ordo-Vertrag 1.20, 5.11); nur über den Namen, kein Import. */
const ORDER_PANEL = 'lo-order-panel';

function hasOrderPanel() {
    return Shopware.Component.getComponentRegistry().has(ORDER_PANEL);
}

/**
 * Arbeitsoberfläche von Opus (KONZEPT 3): Vollbild ohne Shopware-Menü, große Knöpfe, am PC/Laptop.
 * Kopfleiste mit Stations-Wechsler (ldd-picker, DESIGN 7.14: nach Prozess gegliedert, Zähler „offen“, Warnung bei
 * Überfälligem oder Angehaltenem, die letzten drei Stationen als Chips), Suche, Design-Schalter.
 * Ü1 (DESIGN 7.15): #/opus?term=<Bestellnr>-<Pos> sucht wie die Suche; ein Treffer öffnet die Akte an der aktuellen
 * Station, bei mehreren bleibt die Trefferliste offen, ohne Treffer erscheint ein leerer Zustand mit „Zur Liste“.
 * term verschwindet danach aus der Adresse (replace, Zurück springt nicht erneut).
 * Ohne Station: Kachelübersicht je Prozess mit Durchlaufbalken (ldd-tile-board, DESIGN 7.13); ohne Zuordnung (0.5) der Hinweis aus visibility.hint als leerer Zustand. Mit Station: Stationsansicht. Mit Job: Job-Akte.
 */
export default {
    template: `
<ldd-workspace-frame
    class="lu-workspace"
    route="ld.opus.workspace"
    :title="$tc('ld-opus.workspace.title')"
    icon="regular-printer"
    :active="activeStation ? activeStation.id : 'opus'"
    :design-switch="true"
    :side-title="$tc('ld-opus.workspace.orderPanel')"
>
    <template #brand>
        <a href="#" class="ldd-workspace-frame__brand" @click.prevent="toPicker">
            <mt-icon name="regular-printer" size="20px" />
            {{ $tc('ld-opus.workspace.title') }}
        </a>
    </template>

    <template #tabs>
        <ldd-picker
            v-if="stationItems.length"
            class="lu-workspace__picker"
            :items="stationItems"
            :active="activeStation && !setupTab && !metrics ? activeStation.id : null"
            :recent="recent"
            :overview-label="$tc('ld-opus.workspace.allStations')"
            @select="onPick"
        />
    </template>

    <template #actions>
        <lu-job-search :initial-term="addressTerm" @open-job="onSearchOpen" @term-handled="clearAddressTerm" />
        <mt-button
            v-if="canMetrics"
            :variant="metrics ? 'primary' : 'secondary'"
            size="small"
            :aria-pressed="metrics ? 'true' : 'false'"
            @click="toMetrics"
        >
            <mt-icon name="regular-chart-line" size="14px" />
            {{ $tc('ld-opus.metrics.button') }}
        </mt-button>
        <mt-button
            :variant="setupTab ? 'primary' : 'secondary'"
            size="small"
            :aria-pressed="setupTab ? 'true' : 'false'"
            @click="toSetup"
        >
            <mt-icon name="regular-cog" size="14px" />
            {{ $tc('ld-opus.setup.button') }}
        </mt-button>
    </template>

<div class="lu-workspace__content">
        <mt-banner v-if="isDemo && !setupTab" class="lu-workspace__demo" variant="attention" :title="$tc('ld-opus.workspace.demoTitle')">
            {{ $tc('ld-opus.workspace.demoText') }}
        </mt-banner>

        <lu-metrics v-if="metrics && canMetrics" />

        <mt-empty-state
            v-else-if="metrics"
            :headline="$tc('ld-opus.metrics.noPermissionTitle')"
            :description="$tc('ld-opus.metrics.noPermissionText')"
            icon="regular-lock"
        />

        <lu-setup v-else-if="setupTab" :tab="setupTab" :rule-id="ruleId" @stations-changed="loadStations" />

        <mt-empty-state
            v-else-if="showNotFound"
            class="lu-workspace__not-found"
            :headline="$tc('ld-opus.workspace.notFoundTitle')"
            :description="$tc('ld-opus.workspace.notFoundText', 0, { term: notFound.term })"
            icon="regular-search"
            :button-text="$tc('ld-opus.workspace.notFoundButton')"
            @button-click="leaveNotFound"
        />

        <template v-else-if="orderId">
            <mt-button class="lu-workspace__back" variant="secondary" @click="closeJob">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ activeStation ? $tc('ld-opus.workspace.backTo', 0, { station: activeStation.name }) : $tc('ld-opus.workspace.back') }}
            </mt-button>
            <lu-shipping-view ref="shippingView" :order-id="orderId" :open-group-id="$route.query.group || null" :current-station-name="activeStation ? activeStation.name : null" :can-work="canWork" :can-plan="canPlan" @open-job="openJob($event, stationId)" />
        </template>

        <template v-else-if="jobId">
            <mt-button class="lu-workspace__back" variant="secondary" @click="closeJob">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ activeStation ? $tc('ld-opus.workspace.backTo', 0, { station: activeStation.name }) : $tc('ld-opus.workspace.back') }}
            </mt-button>
            <lu-job-file ref="jobFile" :job-id="jobId" :can-work="canWork" :can-plan="canPlan" @loaded="onJobLoaded" @open-shipping="openShipping" />
        </template>

        <template v-else-if="activeStation">
            <h1 class="lu-workspace__heading">
                <span class="ldd-sicon"><mt-icon :name="activeStation.icon || 'regular-cog'" size="18px" /></span>
                {{ activeStation.name }}
                <ldd-status
                    v-if="activeStation.counts.overdue"
                    state="err"
                    :label="$tc('ld-opus.station.overdueCount', activeStation.counts.overdue, { n: activeStation.counts.overdue })"
                />
                <ldd-status
                    v-if="activeStation.counts.blocked"
                    state="err"
                    :label="$tc('ld-opus.station.blockedCount', activeStation.counts.blocked, { n: activeStation.counts.blocked })"
                />
            </h1>
            <lu-station-view
                :station="activeStation"
                :can-work="canWork"
                @open-job="openJob($event, activeStation.id)"
                @open-shipping="openShipping"
                @changed="updateStation"
            />
        </template>

        <template v-else>
            <h1 class="lu-workspace__heading">{{ $tc('ld-opus.workspace.pickTitle') }}</h1>
            <ldd-info-card name="workspace" :title="$tc('ld-opus.workspace.infoTitle')">
                {{ $tc('ld-opus.workspace.infoText') }}
            </ldd-info-card>

            <template v-if="stations.length">
                <p class="ldd-muted lu-workspace__board-help">
                    <mt-icon name="regular-info-circle" size="12px" />
                    {{ $tc('ld-opus.workspace.bottleneckHelp') }}
                </p>
                <ldd-tile-board :groups="boardGroups" @select="selectStation" />
            </template>

            <mt-empty-state
                v-else-if="!isLoading && visibility && visibility.hint"
                class="lu-workspace__unassigned"
                :headline="$tc('ld-opus.workspace.unassignedTitle')"
                :description="visibility.hint"
                icon="regular-user"
            />

            <mt-empty-state
                v-else-if="!isLoading"
                :headline="$tc('ld-opus.workspace.noStationsTitle')"
                :description="$tc('ld-opus.workspace.noStationsText')"
                icon="regular-cog"
            />
        </template>
    </div>

    <!-- A3 (Bedienung Runde 2, DESIGN.md 7.17): Ordos Seitenleiste „Auftrag“ neben Akte und Versand-Ansicht, nur wenn Ordo
         sie registriert hat (lose Kopplung über den Namen, Ordo-Vertrag 1.20, 5.11) -->
    <template v-if="orderPanel" #side>
        <component :is="orderPanel.component" :order-id="orderPanel.orderId" :line-item-id="orderPanel.lineItemId" @changed="onOrderPanelChanged" />
    </template>
</ldd-workspace-frame>`,

    inject: ['acl'],

    // ldd-page-title (Admin-Design 1.4.2, DESIGN.md 7.12): Tab-Titel beim Verlassen zurücksetzen (F13)
    mixins: [Mixin.getByName('ldd-design'), Mixin.getByName('notification'), Mixin.getByName('ldd-page-title')],

    props: {
        stationId: { type: String, default: null },
        jobId: { type: String, default: null },
        /** 0.12: Versand-Ansicht dieser Bestellung */
        orderId: { type: String, default: null },
        setupTab: { type: String, default: null },
        ruleId: { type: String, default: null },
        metrics: { type: Boolean, default: false },
    },

    metaInfo() {
        return { title: this.activeStation ? `${this.activeStation.name} · Opus` : this.$tc('ld-opus.workspace.title') };
    },

    data() {
        // visibility (0.5): welche Stationen der Benutzer sieht; hint = „Noch keiner Station zugeordnet …“
        // processes (0.7): Gliederung nach Prozess und Reihenfolge der Route; ohne Prozesse eine Gruppe „Stationen“
        // notFound (Ü1): Sprung mit term ohne Treffer; gilt nur, solange die Adresse ohne term (path) offen ist
        // fileOrder (A3): Bestellung und Position der offenen Job-Akte für Ordos Seitenleiste
        return { stations: [], processes: [], visibility: null, isLoading: false, isDemo: false, recent: this.readRecent(), notFound: null, fileOrder: null };
    },

    computed: {
        /** Ü1: leerer Zustand „kein Job“ nur auf der Adresse, auf die der Sprung ohne Treffer geführt hat. */
        showNotFound() {
            return !!this.notFound && this.notFound.path === this.$route.fullPath;
        },

        /** Ü1: Suchbegriff aus der Adresse (Sprung aus einem anderen Arbeitsplatz). */
        addressTerm() {
            const term = this.$route.query.term;
            return typeof term === 'string' && term.trim() ? term.trim() : null;
        },
        activeStation() {
            return this.stations.find((station) => station.id === this.stationId) || null;
        },
        stationItems() {
            return this.sortedStations.map((station) => ({
                name: station.id,
                label: station.name,
                icon: station.icon || 'regular-cog',
                count: station.counts.waiting + station.counts.inProgress + station.counts.blocked,
                warn: station.counts.overdue > 0 || station.counts.blocked > 0,
                group: this.processOf(station)?.id || '',
                groupLabel: this.processOf(station)?.label || '',
                warnText: [
                    station.counts.overdue ? this.$tc('ld-opus.station.overdueCount', station.counts.overdue, { n: station.counts.overdue }) : null,
                    station.counts.blocked ? this.$tc('ld-opus.station.blockedCount', station.counts.blocked, { n: station.counts.blocked }) : null,
                ].filter(Boolean).join(' · '),
            }));
        },
        /** Stationen sortiert nach Prozess (Routen-Reihenfolge) und innerhalb nach position. */
        sortedStations() {
            const rank = (station) => {
                const process = this.processOf(station);
                return process ? process.position : Number.MAX_SAFE_INTEGER;
            };
            return [...this.stations].sort((a, b) => rank(a) - rank(b) || a.position - b.position);
        },
        /**
         * Gruppen für die Kachelübersicht. Engpass (Regel als Hilfetext auf der Seite): eine Station des Prozesses hat
         * Überfälliges oder Angehaltenes oder mehr offen als ihre Kapazität. Kachel: rot bei überfällig/angehalten,
         * gelb bei „über Kapazität“, immer mit Wort.
         */
        boardGroups() {
            const groups = new Map();
            this.sortedStations.forEach((station) => {
                const process = this.processOf(station);
                const key = process?.id || 'none';
                if (!groups.has(key)) {
                    groups.set(key, {
                        key,
                        label: process?.label || this.$tc('ld-opus.workspace.stationsLabel'),
                        color: null,
                        defaultColor: null,
                        bottleneck: false,
                        items: [],
                    });
                }
                const group = groups.get(key);
                const item = this.tileOf(station);
                group.items.push(item);
                group.color = group.color || station.color || null;
                if (process && process.defaultStationId === station.id && station.color) {
                    group.defaultColor = station.color;
                }
                group.bottleneck = group.bottleneck || item.state !== 'ok';
            });

            return [...groups.values()].map(({ defaultColor, bottleneck, ...group }) => ({
                ...group,
                color: defaultColor || group.color,
                state: bottleneck ? 'err' : 'ok',
                stateLabel: bottleneck ? this.$tc('ld-opus.workspace.bottleneck') : null,
            }));
        },
        /**
         * A3: Seitenleiste „Auftrag“ von Ordo (lo-order-panel), nur wenn registriert. Akte: Bestellung und Position des Jobs;
         * Versand-Ansicht: nur die Bestellung. Sonst (Station, Übersicht, Einrichtung) kein Einschub.
         */
        orderPanel() {
            if (!hasOrderPanel()) {
                return null;
            }
            if (this.orderId) {
                return { component: ORDER_PANEL, orderId: this.orderId, lineItemId: null };
            }
            if (this.jobId && this.fileOrder && this.fileOrder.jobId === this.jobId && this.fileOrder.orderId) {
                return { component: ORDER_PANEL, orderId: this.fileOrder.orderId, lineItemId: this.fileOrder.lineItemId };
            }
            return null;
        },
        /** Rechte; „Nur ansehen“ (ld_opus.viewer ohne worker) blenden die Komponenten zusätzlich über lu-edit aus. */
        canWork() {
            return this.acl.can('ld_opus.worker');
        },
        canPlan() {
            return this.acl.can('ld_opus.planner');
        },
        canMetrics() {
            return this.acl.can('ld_opus.metrics');
        },
    },

    watch: {
        jobId() {
            this.scrollTop();
        },
        orderId() {
            this.scrollTop();
        },
        setupTab() {
            this.scrollTop();
        },
        metrics() {
            this.scrollTop();
        },
        stationId(id) {
            this.scrollTop();
            this.remember(id);
            this.addRecent(id);
            if (!this.jobId && !this.orderId) {
                this.loadStations();
            }
        },
    },

    created() {
        this.loadStations();
        this.remember(this.stationId);
    },

    methods: {
        /** Das Vollbild scrollt selbst (opus.scss); beim Wechsel von Station oder Akte wieder nach oben. */
        scrollTop() {
            if (this.$el && typeof this.$el.scrollTo === 'function') {
                this.$el.scrollTo({ top: 0 });
            }
        },

        async loadStations() {
            this.isLoading = true;
            try {
                this.isDemo = await opusApi.isDemo();
                const [{ stations, visibility }, processes] = await Promise.all([
                    opusApi.stations(),
                    // Prozesse nur für die Gliederung; fehlen sie (Kern vor 0.7), bleibt es bei einer Gruppe
                    setupApi.processes().then((r) => r.processes || []).catch(() => []),
                ]);
                this.stations = stations;
                this.processes = processes;
                this.addRecent(this.stationId);
                this.visibility = visibility || null;
                if (!this.stationId && !this.jobId && !this.orderId && !this.setupTab && !this.metrics) {
                    this.openLastStation();
                }
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        /** Nur beim ersten Öffnen ohne Station: zuletzt benutzte Station dieses Browsers vorschlagen (Komfort). */
        openLastStation() {
            // Ü1: Beim Sprung mit term entscheidet die Suche, wohin es geht
            if (this.$route.query.pick || this.$route.query.term) {
                return;
            }
            let last = null;
            try {
                last = window.localStorage.getItem(LAST_STATION_KEY);
            } catch {
                last = null;
            }
            if (last && this.stations.some((station) => station.id === last)) {
                this.selectStation(last, true);
            }
        },

        remember(id) {
            if (!id || !this.stations.length || !this.stations.some((station) => station.id === id)) {
                return;
            }
            try {
                window.localStorage.setItem(LAST_STATION_KEY, id);
            } catch {
                // ohne Speicher keine Vorauswahl
            }
        },

        processOf(station) {
            return station.processId ? this.processes.find((p) => p.id === station.processId) || null : null;
        },

        tileOf(station) {
            const c = station.counts;
            const open = c.waiting + c.inProgress + c.blocked;
            const over = station.capacity && open > station.capacity;
            const problems = [
                c.overdue ? this.$tc('ld-opus.station.overdueCount', c.overdue, { n: c.overdue }) : null,
                c.blocked ? this.$tc('ld-opus.station.blockedCount', c.blocked, { n: c.blocked }) : null,
                over ? this.$tc('ld-opus.workspace.overCapacity', 0, { n: station.capacity }) : null,
            ].filter(Boolean);
            const state = c.overdue || c.blocked ? 'err' : over ? 'warn' : 'ok';
            // 0.8.1: offene Schritte mit Job „verlässt den geplanten Weg“; fehlt vor 0.8.1
            const rerouted = c.offRoute ? this.$tc('ld-opus.workspace.tileOffRoute', c.offRoute, { n: c.offRoute }) : null;

            return {
                name: station.id,
                label: station.name,
                icon: station.icon || 'regular-cog',
                count: open,
                parts: { active: c.inProgress, waiting: c.waiting, blocked: c.blocked },
                meta: [this.$tc('ld-opus.workspace.tileMeta', 0, { active: c.inProgress, done: c.doneToday }), rerouted].filter(Boolean).join(' · '),
                state,
                stateText: [...problems, rerouted].filter(Boolean).join(' · ') || null,
                inactive: !station.active,
            };
        },

        /** Picker: null = Übersicht „Alle Stationen“. */
        onPick(id) {
            if (id) {
                this.selectStation(id);
                return;
            }
            this.toPicker();
        },

        readRecent() {
            try {
                const list = JSON.parse(window.localStorage.getItem(RECENT_STATIONS_KEY) || '[]');
                return Array.isArray(list) ? list.filter((id) => typeof id === 'string').slice(0, 3) : [];
            } catch {
                return [];
            }
        },

        /** Zuletzt gewählte Stationen (höchstens 3, neueste zuerst); nur Stationen, die der Benutzer sieht. */
        addRecent(id) {
            if (!id || !this.stations.some((station) => station.id === id)) {
                return;
            }
            this.recent = [id, ...this.recent.filter((entry) => entry !== id)].slice(0, 3);
            try {
                window.localStorage.setItem(RECENT_STATIONS_KEY, JSON.stringify(this.recent));
            } catch {
                // ohne Speicher keine Chips
            }
        },

        updateStation(station) {
            const index = this.stations.findIndex((entry) => entry.id === station.id);
            if (index >= 0) {
                this.stations.splice(index, 1, station);
            }
            this.remember(station.id);
        },

        selectStation(id, replace = false) {
            const route = { name: 'ld.opus.workspace', params: { stationId: id } };
            return replace ? this.$router.replace(route) : this.$router.push(route);
        },

        toPicker() {
            this.$router.push({ name: 'ld.opus.workspace', params: { stationId: null }, query: { pick: '1' } });
        },

        openJob(jobId, stationId, replace = false) {
            const route = { name: 'ld.opus.job', params: { stationId: this.stationId || stationId || '-', jobId } };
            return replace ? this.$router.replace(route) : this.$router.push(route);
        },

        /** Treffer der Suche: Akte an der aktuellen Station des Jobs; replace beim Sprung aus der Adresse (Ü1). */
        onSearchOpen(hit, replace = false) {
            this.openJob(hit.id, hit.currentStation?.id, replace);
        },

        /**
         * Ü1: Kein oder mehrere Treffer: term aus der Adresse nehmen (replace, Zurück springt nicht erneut), die
         * Trefferliste in der Kopfleiste bleibt. pick=1, damit die Übersicht nicht nachträglich die zuletzt benutzte
         * Station öffnet. Ohne Treffer zeigt die Seite den leeren Zustand mit „Zur Liste“ statt der Stationswahl.
         */
        clearAddressTerm(count = 0, term = '') {
            if (!this.$route.query.term) {
                return;
            }
            const query = Object.fromEntries(Object.entries(this.$route.query).filter(([key]) => key !== 'term'));
            const target = { ...this.$route, query: this.stationId ? query : { ...query, pick: '1' } };
            this.notFound = count === 0 ? { term: term || this.addressTerm, path: this.$router.resolve(target).fullPath } : null;
            this.$router.replace(target);
        },

        /** Ü1: „Zur Liste“ im leeren Zustand: Stationswahl bzw. die Station, von der aus gesucht wurde. */
        leaveNotFound() {
            this.notFound = null;
            if (!this.stationId) {
                this.toPicker();
            }
        },

        /**
         * 0.12: Versand-Ansicht der Bestellung (aus Karte oder Akte); die Station bleibt für „Zurück“ in der Adresse.
         * 0.13: mit groupId (Karte „Versand fertig“) öffnet die Ansicht gleich den Dialog dieser Sendung (?group=…).
         */
        openShipping(orderId, groupId = null) {
            this.$router.push({ name: 'ld.opus.shipping', params: { stationId: this.stationId || '-', orderId }, query: groupId ? { group: groupId } : {} });
        },

        /** A3: offene Akte geladen – Bestellung und Position für die Seitenleiste merken. */
        onJobLoaded(job) {
            this.fileOrder = job ? { jobId: job.id, orderId: job.order?.id || null, lineItemId: job.lineItem?.id || null } : null;
        },

        /** A3: In der Seitenleiste angehalten, fortgesetzt oder notiert – Akte bzw. Versand-Ansicht neu laden. */
        onOrderPanelChanged() {
            const view = this.$refs.jobFile || this.$refs.shippingView;
            if (view && typeof view.load === 'function') {
                view.load();
            }
        },

        closeJob() {
            if (this.activeStation) {
                this.selectStation(this.activeStation.id);
                return;
            }
            this.toPicker();
        },

        toMetrics() {
            this.$router.push({ name: 'ld.opus.metrics' });
        },

        toSetup() {
            this.$router.push({ name: 'ld.opus.setup', params: { tab: 'stationen' } });
        },

    },
};
