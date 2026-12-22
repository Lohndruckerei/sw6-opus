// Stile von Opus erst mit der Arbeitsoberfläche laden (eigene CSS-Datei, lädt Vite beim Nachladen mit). Alle Routen
// von Opus zeigen lu-workspace; fremde Admin-Seiten laden so nur noch das gemeinsame Admin-Design.
import '../../opus.scss';
import opusApi, { apiError, refreshWorkspaces } from '../../service/opus-api';
import setupApi from '../../service/setup-api';
import { LAST_STATION_KEY } from '../../constants';
import { METRICS_ENTRY, SETUP_ENTRY } from '../../workspace-nav';

/** U1: Name des aktiven Eintrags auf der Übersicht; steht nicht in der Leiste, schaltet aber den Kopf des Rahmens ein. */
const OVERVIEW_ENTRY = 'overview';

const { Mixin } = Shopware;

/** A3: Seitenleiste „Auftrag“ von Ordo (Ordo-Vertrag 1.20, 5.11); nur über den Namen, kein Import. */
const ORDER_PANEL = 'lo-order-panel';

function hasOrderPanel() {
    return Shopware.Component.getComponentRegistry().has(ORDER_PANEL);
}

/**
 * Arbeitsoberfläche von Opus (KONZEPT 3): Vollbild ohne Shopware-Menü, große Knöpfe, am PC/Laptop.
 * Admin-Design 3.0 (DESIGN 7.18): Stationen, Einrichtung stehen in der linken Leiste (registerWorkspace
 * entries/counts/notices in index.js); die Kopfleiste trägt nur die Suche (Slot search).
 * Ü1 (DESIGN 7.15): #/opus?term=<Bestellnr>-<Pos> sucht wie die Suche; ein Treffer öffnet die Akte an der aktuellen
 * Station, bei mehreren bleibt die Trefferliste offen, ohne Treffer erscheint ein leerer Zustand mit „Zur Liste“.
 * term verschwindet danach aus der Adresse (replace, Zurück springt nicht erneut).
 * Ohne Station: Kachelübersicht je Prozess mit Durchlaufbalken (ldd-tile-board, DESIGN 7.13); ohne Zuordnung (0.5) der Hinweis aus visibility.hint als leerer Zustand. Mit Station: Stationsansicht. Mit Job: Job-Akte.
 * U1 (Korrekturen vor Neuaufbau): Die Überschrift kommt aus dem gemeinsamen Kopf des Rahmens (`heading`, Slot heading-actions),
 * nicht mehr aus einem eigenen h1. Kommt man über eine Ordo-Station (?station=…), heißt die Seite wie die Station, nicht wie die
 * Maschine. Fasst die Ordo-Station mehrere Maschinen zusammen (z. B. „Druck Mimaki A+B“), steht im Stationsbereich unter dem Kopf
 * die Maschinenwahl mit dem Offenen je Maschine; Wechsel und Akte behalten station/ws in der Adresse, damit die Leiste die
 * Ordo-Station markiert lässt.
 * Welle 5 (DESIGN.md 7.30): kein eigener Kopf mehr im Stationsbereich; die Maschinenwahl steht als ldd-picker rechts in der
 * Stationsleiste (lu-station-view), die Überschrift ist der Name der Station.
 */
export default {
    template: `
<ldd-workspace-frame
    class="lu-workspace"
    route="ld.opus.workspace"
    :title="$tc('ld-opus.workspace.title')"
    icon="regular-printer"
    :active="activeEntry"
    :heading="heading"
    :station-id="ordoStationId"
    :station-ws="ordoStationWs"
    :side-title="$tc('ld-opus.workspace.orderPanel')"
    @nav="onNav"
>
    <template v-if="headingStation" #heading-actions>
        <ldd-status
            v-if="headingStation.counts.overdue"
            state="err"
            :label="$tc('ld-opus.station.overdueCount', headingStation.counts.overdue, { n: headingStation.counts.overdue })"
        />
        <ldd-status
            v-if="headingStation.counts.blocked"
            state="err"
            :label="$tc('ld-opus.station.blockedCount', headingStation.counts.blocked, { n: headingStation.counts.blocked })"
        />
    </template>

    <!-- Admin-Design 3.0 (DESIGN.md 7.18): Stationen, Einrichtung stehen in der linken Leiste
         (registerWorkspace entries), die Kopfleiste trägt nur noch die Suche -->
    <template #search>
        <lu-job-search :initial-term="addressTerm" @open-job="onSearchOpen" @term-handled="clearAddressTerm" />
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

        <ldd-view-note
            v-else-if="setupTab && !canView"
            :who="$tc('ld-opus.setup.viewNoteWho')"
            :action="$tc('ld-opus.setup.viewNoteAction')"
        />

        <lu-setup v-else-if="setupTab" :tab="setupTab" :rule-id="ruleId" @stations-changed="onStationsChanged" />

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
            <lu-job-file ref="jobFile" :job-id="jobId" :can-work="canWork" :can-plan="canPlan" :shipping-station-ids="shippingStationIds" @loaded="onJobLoaded" @open-shipping="openShipping" />
        </template>

        <template v-else-if="activeStation">
            <!-- Welle 5: Maschinenwahl (Ordo-Station mit mehreren Maschinen) als ldd-picker rechts in der Stationsleiste -->
            <lu-station-view
                :station="activeStation"
                :can-work="canWork"
                :machines="machineChoices"
                @select-machine="selectStation($event, true)"
                @open-job="openJob($event, activeStation.id)"
                @open-shipping="openShipping"
                @changed="updateStation"
            />
        </template>

        <!-- Volltest 2 (A-31): Station in der Adresse, Liste noch nicht da → laden, nicht die Übersicht mit Hilfetext oder
             „Noch keine Maschine“ zeigen (auf der ausgelasteten VM dauert das mehrere Sekunden) -->
        <mt-loader v-else-if="stationId && !stationsLoaded" size="32px" />

        <!-- A-31: Station in der Adresse, aber nicht unter den sichtbaren – sagen, was fehlt -->
        <mt-empty-state
            v-else-if="stationId && stationId !== '-'"
            class="lu-workspace__not-assigned"
            :headline="$tc('ld-opus.workspace.stationHiddenTitle')"
            :description="$tc('ld-opus.workspace.stationHiddenText')"
            icon="regular-user"
            :button-text="$tc('ld-opus.workspace.allStations')"
            @button-click="toPicker"
        />

        <template v-else>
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
                v-else-if="stationsLoaded && visibility && visibility.hint"
                class="lu-workspace__unassigned"
                :headline="$tc('ld-opus.workspace.unassignedTitle')"
                :description="visibility.hint"
                icon="regular-user"
            />

            <mt-empty-state
                v-else-if="stationsLoaded"
                :headline="$tc('ld-opus.workspace.noStationsTitle')"
                :description="$tc('ld-opus.workspace.noStationsText')"
                icon="regular-cog"
            />
        </template>
    </div>

    <!-- A3 (Bedienung Runde 2, DESIGN.md 7.17): Ordos Seitenleiste „Auftrag“ neben Akte und Versand-Ansicht, nur wenn Ordo
         sie registriert hat (lose Kopplung über den Namen, Ordo-Vertrag 1.20, 5.11) -->
    <template v-if="orderPanel" #side>
        <component :is="orderPanel.component" :order-id="orderPanel.orderId" :line-item-id="orderPanel.lineItemId" :station-id="$route.query.station || null" @changed="onOrderPanelChanged" />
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
        // firstOpen: zuletzt benutzte Station nur beim ersten Öffnen vorschlagen, nicht beim Klick auf „Opus“ im Pfad
        // stationNav (U1): Leiste aus den Ordo-Arbeitsplätzen (Ereignis nav des Rahmens), für Name und Maschinen der Ordo-Station
        return { stations: [], processes: [], visibility: null, isLoading: false, stationsLoaded: false, isDemo: false, notFound: null, fileOrder: null, firstOpen: true, stationNav: null };
    },

    computed: {
        /** Testtag 15.12. (A9): Verpackung (Code shipping) – dort schließt die Akte die Prüfliste mit einem Knopf ab */
        shippingStationIds() {
            return this.stations.filter((station) => station.shipping).map((station) => station.id);
        },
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
        /** U1: Ordo-Station, über die der Benutzer gekommen ist (?station=…), sonst null. */
        ordoStationId() {
            const id = this.$route.query.station;
            return typeof id === 'string' && id ? id : null;
        },
        ordoStationWs() {
            const ws = this.$route.query.ws;
            return typeof ws === 'string' && ws ? ws : null;
        },
        /** U1: die Ordo-Station aus der Leiste, nur wenn sie die offene Maschine enthält (Typ opus.station). */
        ordoStation() {
            if (!this.ordoStationId || !this.stationNav || !this.activeStation) {
                return null;
            }
            const all = (this.stationNav.workspaces || []).flatMap((workspace) => workspace.stations || []);
            const station = all.find((candidate) => candidate.id === this.ordoStationId);
            const ids = (station?.config?.opusStationIds || []).map(String);
            return station && ids.includes(this.activeStation.id) ? { ...station, machineIds: ids } : null;
        },
        /** U1: Maschinen der Ordo-Station, die der Benutzer sieht, in der Reihenfolge der Station; null bei nur einer. */
        machineGroup() {
            if (!this.ordoStation) {
                return null;
            }
            const list = this.ordoStation.machineIds
                .map((id) => this.stations.find((station) => station.id === id))
                .filter(Boolean);
            return list.length > 1 ? list : null;
        },
        /** Welle 5: Maschinen für ldd-picker der Stationsleiste (offen je Maschine); null bei nur einer. */
        machineChoices() {
            return this.machineGroup
                ? this.machineGroup.map((machine) => ({ id: machine.id, name: machine.name, icon: machine.icon, open: this.openOf(machine) }))
                : null;
        },
        /** U1: Zähler neben der Überschrift (überfällig, angehalten) nur in der Stationsansicht. */
        headingStation() {
            return this.activeStation && !this.jobId && !this.orderId && !this.setupTab && !this.metrics && !this.showNotFound ? this.activeStation : null;
        },
        /** U1: Überschrift im gemeinsamen Kopf: Kennzahlen, Einrichtung, Station (Ordo-Name vor Maschinenname) oder Übersicht. */
        heading() {
            if (this.metrics) {
                return this.$tc('ld-opus.metrics.title');
            }
            if (this.setupTab || this.ruleId) {
                return this.$tc('ld-opus.setup.title');
            }
            if (this.jobId || this.orderId || this.showNotFound) {
                return null;
            }
            if (this.activeStation) {
                return this.ordoStation?.label || this.ordoStation?.name || this.activeStation.name;
            }
            return this.stationId ? null : this.$tc('ld-opus.workspace.allStations');
        },
        /** Aktiver Eintrag der linken Leiste (Namen wie in workspace-nav.js): Kennzahlen, Einrichtung oder die Station. */
        activeEntry() {
            if (this.metrics) {
                return METRICS_ENTRY;
            }
            if (this.setupTab || this.ruleId) {
                return SETUP_ENTRY;
            }
            if (this.stationId && this.stationId !== '-') {
                return this.stationId;
            }
            // U1: Übersicht ohne Leisteneintrag, damit der Rahmen die Überschrift zeigt
            return this.jobId || this.orderId ? null : OVERVIEW_ENTRY;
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
        canView() {
            return this.acl.can('ld_opus.viewer');
        },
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
            // F3: ohne Leserecht zeigt die Seite nur den Hinweis und lädt nichts
            if (!this.canView) {
                this.stationsLoaded = true;
                return;
            }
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
                this.visibility = visibility || null;
                this.stationsLoaded = true;
                if (this.firstOpen && !this.stationId && !this.jobId && !this.orderId && !this.setupTab && !this.metrics) {
                    this.openLastStation();
                }
                this.firstOpen = false;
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

        updateStation(station) {
            const index = this.stations.findIndex((entry) => entry.id === station.id);
            if (index >= 0) {
                this.stations.splice(index, 1, station);
            }
            this.remember(station.id);
        },

        /** U1: station/ws der Ordo-Station in der Adresse behalten (Leiste markiert sie weiter), sonst nichts. */
        navQuery() {
            const query = {};
            if (this.ordoStationId) {
                query.station = this.ordoStationId;
            }
            if (this.ordoStationWs) {
                query.ws = this.ordoStationWs;
            }
            return query;
        },

        /** Offenes einer Maschine wie in der Leiste: wartet, in Arbeit, angehalten. */
        openOf(station) {
            const c = station.counts || {};
            return (c.waiting || 0) + (c.inProgress || 0) + (c.blocked || 0);
        },

        onNav(nav) {
            this.stationNav = nav || null;
        },

        selectStation(id, replace = false) {
            const route = { name: 'ld.opus.workspace', params: { stationId: id }, query: this.navQuery() };
            return replace ? this.$router.replace(route) : this.$router.push(route);
        },

        toPicker() {
            this.$router.push({ name: 'ld.opus.workspace', params: { stationId: null }, query: { pick: '1' } });
        },

        openJob(jobId, stationId, replace = false) {
            const route = { name: 'ld.opus.job', params: { stationId: this.stationId || stationId || '-', jobId }, query: this.navQuery() };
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
            this.$router.push({ name: 'ld.opus.shipping', params: { stationId: this.stationId || '-', orderId }, query: { ...this.navQuery(), ...(groupId ? { group: groupId } : {}) } });
        },

        /** Einrichtung hat Stationen geändert: Liste hier und linke Leiste neu laden. */
        onStationsChanged() {
            this.loadStations();
            refreshWorkspaces();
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

    },
};
