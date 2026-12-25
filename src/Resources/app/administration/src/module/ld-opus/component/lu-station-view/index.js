import opusApi, { apiError } from '../../service/opus-api';
import { COLUMNS, REFRESH_MS, isDueSoon, permittedActions } from '../../constants';
import { formatDateTime, formatTime } from '../../../../ld-admin-design/format';
import { onMoved } from '../../../../ld-admin-design/move';
import { clearChecklistDraft } from '../lu-checklist';
import { ALL, bulkClient, moveId, moveProps } from '../../move';

/**
 * Testtag 15.12. (A4): Filter „Heute fällig“/„Alle“ merkt sich der Browser je Benutzer; ohne gemerkte Wahl öffnet die Station
 * ungefiltert („Alle“). localStorage kann fehlen oder gesperrt sein (privates Fenster): dann gilt die Vorgabe.
 */
const DUE_FILTER_KEY = 'lu.opus.station.dueFilter';

function readShowAll() {
    try {
        return window.localStorage.getItem(DUE_FILTER_KEY) !== 'today';
    } catch {
        return true;
    }
}

function writeShowAll(showAll) {
    try {
        window.localStorage.setItem(DUE_FILTER_KEY, showAll ? 'all' : 'today');
    } catch {
        // ohne Speicher gilt die Wahl bis zum Neuladen
    }
}

/** U4: derselbe Code so kurz nacheinander gilt als doppelt gesendet (ms). */
const SCAN_REPEAT_MS = 3000;
// 0.29 (W2): Handscanner tippt wie eine Tastatur, aber schnell; im Schnitt höchstens so viel Abstand je Taste gilt als Scan
// (Durchschnitt statt jeder Lücke: ein einzelnes Stocken des Browsers zerreißt den Scan nicht; Menschen tippen ≥ 100 ms)
const SCANNER_KEY_MS = 50;
const SCANNER_MIN_LENGTH = 4;

/** Eingabefeld, Textfeld oder bearbeitbarer Bereich: dort tippt der Mensch, der Scanner-Fang bleibt außen vor. */
function typingTarget(target) {
    return !!target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));
}

/** U4: Jobnummer ohne Leerzeichen, groß („10061 - 1“ = „10061-1“), Job-ID ohne Bindestriche, klein. */
function scanKey(value) {
    return String(value || '').replace(/\s+/g, '').toUpperCase();
}

function scanMatches(job, code) {
    const raw = String(code).trim();
    const id = raw.replace(/-/g, '').toLowerCase();
    return (/^[0-9a-f]{32}$/.test(id) && String(job.id).toLowerCase() === id) || scanKey(job.jobNumber) === scanKey(raw);
}

const { Mixin } = Shopware;

/**
 * Stationsansicht (KONZEPT 3): drei Spalten „wartet / in Arbeit / fertig heute“ aus POST station/{id}/queue.
 * Sortierung macht der Server (überfällig, heute, Express/Priorität, Termin, Wartezeit). Gruppieren nach Material
 * (Sammeldruck) über die Filterchips. Lädt alle 30 s neu, solange das Fenster sichtbar ist.
 * 0.11 (N9): Karten mit Prüfliste (queueItem.checklist) laden für „Fertig“ und „Problem melden“ die Punkte aus der Akte;
 * eine Abweichung hält den Schritt an (check_failed) und bietet danach das Umleiten zum Vorschlag an.
 * U3 (umg-30-6): Ist die Liste gefiltert (Material oder Text), starten „Alle gefilterten starten“ bzw. „… fertig“ die
 * sichtbaren Schritte nacheinander (Sammeldruck). Nicht mit gehen Schritte mit Pflicht-Prüfliste (Fertig braucht den
 * Dialog) und solche ohne erlaubte Aktion; der Dialog nennt sie mit Grund.
 * U4 (umg-30-6): Feld „Laufzettel scannen“ (QR = Job-ID, oder Jobnummer getippt). Wartet der Job hier, startet ihn der
 * Scan; ist er hier in Arbeit, meldet ihn der nächste Scan fertig (mit Prüfliste öffnet sich der Dialog).
 * Steht der Job woanders, sagt die Meldung, wo. Derselbe Code innerhalb
 * von SCAN_REPEAT_MS zählt nicht noch einmal (Scanner, die doppelt senden).
 * 0.29 (W2, Benutzer 20.12.): Ein Scan schließt den Arbeitsgang ab – wartet der Job hier und ist dran, wird er gleich fertig
 * gemeldet (Fertig ohne Start), läuft er hier, ebenso; mit Pflicht-Prüfliste öffnet sich der Fertig-Dialog. Der Scanner
 * wirkt auch ohne Klick ins Feld (schnelle Tasten + Enter, nicht in Eingabefeldern; ohne offenen Dialog).
 * Welle 5 (Admin-Design 4.4, DESIGN.md 7.30): Filter, Suche/Scan und Sonderfunktionen in ldd-station-bar; „Heute fällig“ ist ein
 * Filter (zählt in der Leiste, „Zurücksetzen“ zeigt alles); die Erklärung ist eingeklappt; Maschinenwahl als ldd-picker.
 * 0.31: Karten markieren (Häkchen) und die Markierten zusammen verschieben (0.33: Werkzeugkasten, move.js bulkClient).
 * Testtag 15.12.: Filterwahl gemerkt, ohne Wahl ungefiltert (A4); „Heute fertig“ ist keine eigene Spalte mehr, sondern ein
 * eingeklappter Streifen unter „Wartet“/„In Arbeit“ (ldd-section, offen/zu gemerkt) mit schlichter Liste (A8).
 */
export default {
    template: `
<section class="lu-station-view">
    <!-- Welle 5 (DESIGN.md 7.30, Konzept §11.10): eine Stationsleiste direkt unter der Überschrift. Links Filter (eingeklappt,
         „Heute fällig“ ist ein Filter wie die anderen) und Suche/Scan, rechts die Sonderfunktionen: Maschinenwahl (ldd-picker,
         nur wenn die Ordo-Station mehrere Maschinen hat), Sammelform, Charge (alle gefilterten starten/fertig), Neu laden. -->
    <ldd-station-bar
        :name="'opus-station'"
        :active-filters="activeFilters"
        :filter-summary="filterSummary"
        :tools="tools"
        @tool="onTool"
        @reset-filters="resetFilters"
    >
        <template #search>
            <form v-if="mayWork" class="lu-station-view__scan" @submit.prevent="scan">
                <mt-text-field
                    v-model="scanTerm"
                    :aria-label="$tc('ld-opus.scan.label')"
                    :placeholder="$tc('ld-opus.scan.placeholder')"
                    v-tooltip="$tc('ld-opus.scan.help')"
                />
            </form>
            <mt-text-field
                v-model="term"
                class="lu-station-view__term"
                :aria-label="$tc('ld-opus.station.filterLabel')"
                :placeholder="$tc('ld-opus.station.filterPlaceholder')"
                v-tooltip="$tc('ld-opus.station.filterHelp')"
                @update:model-value="onTermInput"
            />
        </template>
        <template #filters>
            <div class="ldd-filters" role="group" :aria-label="$tc('ld-opus.station.dueLabel')">
                <button
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': !showAll }"
                    :aria-pressed="!showAll ? 'true' : 'false'"
                    :title="$tc('ld-opus.station.dueTodayHelp')"
                    @click="showAll = false"
                >
                    {{ $tc('ld-opus.station.dueToday') }} <b>{{ dueSoonCount }}</b>
                </button>
                <button
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': showAll }"
                    :aria-pressed="showAll ? 'true' : 'false'"
                    @click="showAll = true"
                >
                    {{ $tc('ld-opus.station.dueAll') }} <b>{{ waitingAll.length }}</b>
                </button>
            </div>
            <div v-if="materials.length > 1" class="ldd-filters" role="group" :aria-label="$tc('ld-opus.station.materialLabel')">
                <button
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': !material }"
                    :aria-pressed="!material ? 'true' : 'false'"
                    @click="material = null"
                >
                    {{ $tc('ld-opus.station.materialAll') }} <b>{{ openItems.length }}</b>
                </button>
                <button
                    v-for="entry in materials"
                    :key="entry.key"
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': material === entry.key }"
                    :aria-pressed="material === entry.key ? 'true' : 'false'"
                    @click="material = entry.key"
                >
                    {{ entry.label }} <b>{{ entry.count }}</b>
                </button>
            </div>
        </template>
        <template v-if="machines && machines.length > 1" #tools>
            <ldd-picker
                class="lu-station-view__machine"
                :items="machineItems"
                :active="station.id"
                @select="(id) => id && $emit('select-machine', id)"
            />
        </template>
    </ldd-station-bar>

    <ldd-info-card name="station" :title="$tc('ld-opus.station.infoTitle')" start-closed>
        {{ $tc('ld-opus.station.infoText') }}
    </ldd-info-card>

    <p v-if="queue" class="ldd-muted lu-station-view__stand">
        {{ $tc('ld-opus.station.upcoming', queue.upcoming, { n: queue.upcoming }) }} ·
        {{ $tc('ld-opus.station.updated', 0, { time: formatDateTime(queue.generatedAt, { short: true }) }) }}
    </p>

    <!-- 0.21: Sammelformen, deren Mitglieder gerade an dieser Maschine stehen -->
    <div v-if="gangs.length" class="lu-station-view__gangs">
        <lu-gang-card
            v-for="gang in gangs"
            :key="gang.id"
            :gang="gang"
            :station-id="station.id"
            :can-work="mayWork"
            @changed="load"
            @open-job="$emit('open-job', $event)"
        />
    </div>

    <p v-if="queue && hiddenLater && waitingVisible.length" class="ldd-muted lu-station-view__hidden">
        <mt-icon name="regular-info-circle" size="12px" />
        {{ $tc('ld-opus.station.hiddenLater', hiddenLater, { n: hiddenLater }) }}
        <a href="#" @click.prevent="showAll = true">{{ $tc('ld-opus.station.showAll') }}</a>
    </p>

    <div v-if="selectedItems.length" class="lu-station-view__marked" role="toolbar" :aria-label="$tc('ld-opus.mark.count', selectedItems.length, { n: selectedItems.length })">
        <strong>{{ $tc('ld-opus.mark.count', selectedItems.length, { n: selectedItems.length }) }}</strong>
        <!-- 0.33 (DESIGN.md 7.53): derselbe Werkzeugkasten wie an der Karte, für alle markierten -->
        <ldd-position-tools :move="marked.move" :move-button="marked.moveButton" :return-button="marked.returnButton" :busy="!!busyStep || !!bulk" @moved="afterMove">
            <template #next>
                <mt-button size="small" variant="primary" class="is--main" :disabled="!markedFinish.items.length || !!busyStep" @click="openMarked">
                    <mt-icon name="regular-checkmark-s" size="12px" /> {{ $tc('ld-opus.mark.finish', 0, { n: markedFinish.items.length }) }}
                </mt-button>
            </template>
        </ldd-position-tools>
        <span v-if="marked.hint" class="ldd-muted">{{ marked.hint }}</span>
        <mt-button size="small" variant="secondary" @click="selected = []">{{ $tc('ld-opus.mark.clear') }}</mt-button>
    </div>

    <!-- Volltest 2 (A-30): immer dieselben Spalten, auch wenn nichts offen ist; der leere Zustand steht je Spalte
         („Kein Job wartet.“), statt einer eigenen Seite „Nichts zu tun“ mit zweitem „Neu laden“ -->
    <div class="lu-station-view__columns" :class="'lu-station-view__columns--' + columns.length">
        <section
            v-for="column in columns"
            :key="column.key"
            class="lu-station-view__column"
            :class="'lu-station-view__column--' + column.key"
            :aria-label="column.title"
        >
            <h2 class="lu-station-view__column-title">
                <mt-icon :name="column.icon" size="16px" />
                {{ column.title }}
                <span class="lu-station-view__count">{{ column.items.length }}</span>
            </h2>
            <lu-job-card
                v-for="item in column.items"
                :key="item.stepId"
                :item="item"
                :can-work="mayWork"
                :busy="busyStep === item.stepId || doneSteps.some((d) => d.id === item.stepId)"
                :selectable="mayWork"
                :selected="selected.includes(item.stepId)"
                @select="toggle"
                @moved="afterMove"
                @start="start"
                @finish="askFinish"
                @block="openBlock"
                @unblock="unblocking = $event"
                @reroute="rerouting = $event"
                @open="$emit('open-job', $event.job.id)"
                @ticket="showTicket"
            />
            <!-- U1 (Korrekturen vor Neuaufbau): Blendet der Vorfilter „Heute fällig“ alles in „Wartet“ aus, nennt der leere
                 Zustand den Filter und bietet „Alle zeigen“ an, statt „Kein Job wartet“ zu behaupten -->
            <mt-empty-state
                v-if="column.key === 'waiting' && !column.items.length && filteredOutWaiting"
                class="lu-station-view__filtered-empty"
                :headline="$tc('ld-opus.station.dueEmptyTitle')"
                :description="$tc('ld-opus.station.dueEmptyText', hiddenLater, { n: hiddenLater, filter: $tc('ld-opus.station.dueToday') })"
                icon="regular-filter"
                :button-text="$tc('ld-opus.station.showAll')"
                @button-click="showAll = true"
            />
            <p v-else-if="!column.items.length" class="lu-station-view__none ldd-muted">{{ column.empty }}</p>
        </section>
    </div>

    <!-- Testtag 15.12. (A8): „Heute fertig“ als eingeklappter, waagerechter Streifen unter den Spalten; aufgeklappt eine schlichte
         Liste (Job, Uhrzeit, wer, weiter an). Offen/zu merkt ldd-section je Browser. -->
    <ldd-section
        v-if="queue && hasAnything && doneItems.length"
        class="lu-station-view__done"
        name="opus-station"
        :title="$tc('ld-opus.station.columns.done')"
        icon="regular-checkmark-s"
        :count="doneItems.length"
        :summary="doneSummary"
    >
        <ul class="lu-station-view__done-list">
            <li v-for="item in doneItems" :key="item.stepId" class="lu-station-view__done-row">
                <a href="#" class="lu-station-view__done-job" @click.prevent="$emit('open-job', item.job.id)">{{ item.job.jobNumber }}</a>
                <span class="lu-station-view__done-label">{{ item.job.lineItem.label }}</span>
                <span class="lu-station-view__done-time">{{ item.finishedAt ? formatTime(item.finishedAt) : '–' }}</span>
                <span class="ldd-muted">{{ item.finishedBy ? item.finishedBy.name : '–' }}</span>
                <span class="ldd-muted">
                    {{ item.nextStation ? $tc('ld-opus.station.doneNext', 0, { station: item.nextStation.name }) : $tc('ld-opus.station.doneLast') }}
                </span>
            </li>
        </ul>
    </ldd-section>

    <!-- sw-modal hängt sein Element an body an. Darum sitzt v-if je Dialog auf einem eigenen div: Vue entfernt beim
         Schließen das div (sw-modal räumt sich selbst weg) und setzt den Platzhalter nicht neben das verschobene
         Element in body – sonst stimmen die Anker nicht mehr (insertBefore-Fehler, doppelte Karten). -->
    <div class="lu-station-view__modals">
    <div v-if="finishing">
        <lu-finish-modal
            :job-number="finishing.job.jobNumber"
            :station-name="station.name"
            :next-station="finishing.nextStation"
            :busy="busyStep === finishing.stepId"
            :checklist="stepChecklist"
            :loading="checklistLoading"
            :step-id="finishing.stepId"
            :error="modalError"
            :quick-check="!!station.shipping"
            @close="finishing = null; modalError = null"
            @confirm="finish"
            @deviate="deviate"
        />
    </div>

    <div v-if="ticket">
        <lu-ticket-modal
            :key="ticket.item.stepId + ticket.action"
            :job-id="ticket.item.job.id"
            :job-number="ticket.item.job.jobNumber"
            :step-id="ticket.item.stepId"
            :station-id="station.id"
            :version="ticketCard ? ticketCard.configurationVersion : null"
            :outdated="!!(ticketCard || ticket.item).ticketOutdated"
            :can-print="mayWork"
            :changed-job="ticket.job"
            :action="ticket.action"
            @close="ticket = null"
            @retry="retryChanged"
            @printed="load"
        />
    </div>

    <div v-if="blocking">
        <lu-problem-modal
            :job-number="blocking.job.jobNumber"
            :station-name="station.name"
            :busy="busyStep === blocking.stepId"
            :error="modalError"
            :checklist="stepChecklist"
            :preset-keys="presetKeys"
            :already-blocked="blocking.status === 'blocked'"
            @close="blocking = null; modalError = null; presetKeys = null"
            @confirm="block"
        />
    </div>

    <div v-if="unblocking">
        <lu-note-modal
            :title="$tc('ld-opus.unblock.title', 0, { number: unblocking.job.jobNumber, station: station.name })"
            :text="unblocking.blockReason ? $tc('ld-opus.unblock.textReason', 0, { reason: unblocking.blockReason }) : $tc('ld-opus.unblock.text')"
            :label="$tc('ld-opus.unblock.note')"
            :help="$tc('ld-opus.unblock.noteHelp')"
            :placeholder="$tc('ld-opus.unblock.notePlaceholder')"
            :button="$tc('ld-opus.unblock.button')"
            :busy="busyStep === unblocking.stepId"
            @close="unblocking = null"
            @confirm="unblock"
        />
    </div>

    <div v-if="gangCreating">
        <lu-gang-modal
            :station-id="station.id"
            :station-name="station.name"
            @close="gangCreating = false"
            @changed="gangCreating = false; load()"
        />
    </div>

    <div v-if="bulk">
        <lu-bulk-modal
            :mode="bulk.mode"
            :station-name="station.name"
            :items="bulk.items"
            :skipped="bulk.skipped"
            :busy="bulk.busy"
            :progress="bulk.progress"
            @close="bulk = null"
            @confirm="runBulk"
        />
    </div>

    <div v-if="rerouting">
        <lu-reroute-modal
            :job-id="rerouting.job.id"
            :step-id="rerouting.stepId"
            :job-number="rerouting.job.jobNumber"
            :preset-station-id="reroutePreset ? reroutePreset.stationId : null"
            :preset-reason="reroutePreset ? reroutePreset.reason : null"
            :preset-note="reroutePreset ? reroutePreset.note : null"
            @close="rerouting = null; reroutePreset = null"
            @done="rerouted"
            @conflict="rerouteConflict"
        />
    </div>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lu-edit')],

    emits: ['open-job', 'changed', 'select-machine'],

    props: {
        station: { type: Object, required: true },
        canWork: { type: Boolean, default: false },
        /** Welle 5: Maschinen der Ordo-Station [{ id, name, icon, open }] für die Maschinenwahl (ldd-picker); null = eine Maschine */
        machines: { type: Array, default: null },
        /** gibt es eine zweite Maschine für dieselbe Arbeit? */
        hasOtherMachine: { type: Boolean, default: true },
    },

    data() {
        return {
            queue: null,
            isLoading: false,
            // 0.21: Sammelformen an dieser Maschine (GET gang/{id}) und Dialog „Sammelform bilden“
            gangs: [],
            gangCreating: false,
            term: '',
            material: null,
            // B4: „Heute fällig“ (überfällig, heute, ohne Termin) bzw. „Alle“; Testtag 15.12. (A4): gemerkt, Vorgabe „Alle“
            showAll: readShowAll(),
            busyStep: null,
            /** 0.33: offenes Fenster „Laufzettel“ { item, job (nur nach 409), action } */
            ticket: null,
            finishing: null,
            // Gesamttest 21.12. (2610057): eben abgeschlossene Schritte, bis eine danach gestartete Ladung sie nicht mehr zeigt –
            // sonst steht „Fertig“ noch Sekunden auf der Karte und ein zweiter Klick öffnet den Dialog erneut
            doneSteps: [],
            blocking: null,
            unblocking: null,
            rerouting: null,
            // 0.31: markierte Karten (Schritt-IDs)
            selected: [],
            modalError: null,
            // 0.11: Prüfliste des Schritts im Dialog (aus der Akte), vorgewählte Abweichungen, Umleit-Vorschlag
            stepChecklist: null,
            checklistLoading: false,
            presetKeys: null,
            reroutePreset: null,
            // U3: { mode, items, skipped, busy, progress } während „Alle gefilterten …“
            bulk: null,
            // U4: Scan-Feld; lastScan gegen doppelt gesendete Codes
            scanTerm: '',
            scanning: false,
            lastScan: null,
            timer: null,
            termTimer: null,
        };
    },

    computed: {
        /** Rechte und „Nur ansehen“ (lu-edit): ohne Bearbeiten keine Scan-, Sammel- und Kartenaktionen. */
        mayWork() {
            return this.canWork && this.luCanEdit;
        },
        /** 0.31: nur sichtbare Karten zählen; was ein Filter ausblendet, geht nicht versehentlich mit. */
        selectedItems() {
            return this.columns.flatMap((column) => column.items).filter((item) => this.selected.includes(item.stepId));
        },
        /** Auf eine andere Maschine schieben darf, wer den Weg an dieser Station ändern darf; der Server prüft es noch einmal. */
        canRelocate() {
            const acl = Shopware.Service('acl');
            const level = this.queue?.station?.effectiveRouteLevel ?? this.station.effectiveRouteLevel ?? 'view';
            return this.mayWork && (acl.can('ld_opus.planner') || acl.can('ld_opus.route_all') || (acl.can('ld_opus.route') && level !== 'view'));
        },
        /**
         * 0.33: Werkzeugkasten für die Markierten. Was sich nicht bewegen lässt, bleibt liegen, mit Hinweis daneben. Eine einzelne Karte
         * verhält sich wie der Kasten an der Karte.
         */
        marked() {
            const all = this.selectedItems;
            const movable = all.filter((item) => item.moveButton?.mode !== 'none' && (item.ordoPositionId || item.job.kind || this.canRelocate));
            // „Zu mir holen“ hat andere Ziele als „Verschieben“: gemischt geht nur das Verschieben
            const here = movable.filter((item) => item.moveButton?.mode !== 'fetch');
            const items = here.length ? here : movable;
            const reason = all.find((item) => item.moveButton?.mode === 'none')?.moveButton.reason || '';
            const hint = items.length && items.length < all.length
                ? this.$tc('ld-opus.mark.partly', 0, { n: items.length, all: all.length, reason }).trim() : '';
            if (!items.length) {
                return { move: null, moveButton: all[0]?.moveButton || null, returnButton: all[0]?.returnButton || null, hint };
            }
            const single = items.length === 1 ? moveProps(items[0].ordoPositionId, items[0].job, this.mayWork, true) : null;
            if (single) {
                return { move: single, moveButton: items[0].moveButton || null, returnButton: items[0].returnButton || null, hint };
            }

            return {
                move: {
                    positionIds: items.map(moveId),
                    labels: Object.fromEntries(items.map((item) => [moveId(item), item.job.jobNumber])),
                    client: bulkClient({
                        stationId: this.station.id, items, tc: this.$tc.bind(this),
                        canRelocate: this.canRelocate && this.hasOtherMachine,
                    }),
                },
                moveButton: null,
                returnButton: this.markedReturn(items),
                hint,
            };
        },
        /** Fertig für alle markierten, soweit erlaubt (Pflicht-Prüfliste einzeln) */
        markedFinish() {
            return this.splitByAction(this.selectedItems, 'finish');
        },
        /** Welle 5: „Heute fällig“ und Material zählen als Filter der Stationsleiste (Suche nicht). */
        activeFilters() {
            return (this.showAll ? 0 : 1) + (this.material ? 1 : 0);
        },
        filterSummary() {
            const parts = [];
            if (!this.showAll) {
                parts.push(this.$tc('ld-opus.station.dueToday'));
            }
            if (this.material) {
                const entry = this.materials.find((m) => m.key === this.material);
                parts.push(`${this.$tc('ld-opus.job.material')}: ${entry ? entry.label : this.material}`);
            }
            return parts.join(' · ');
        },
        machineItems() {
            return (this.machines || []).map((machine) => ({
                name: machine.id, label: machine.name, icon: machine.icon || 'regular-cog', count: machine.open ?? null,
            }));
        },
        /**
         * Welle 5: Sonderfunktionen rechts (erste zwei als Knöpfe, Rest unter „Werkzeuge“). Charge (alle gefilterten starten/
         * fertig) nur bei gefilterter Liste, damit niemand aus Versehen die ganze Station startet; Bearbeiten-Werkzeuge mit edit.
         */
        tools() {
            const list = [];
            if (this.mayWork && this.isFiltered && this.queue) {
                list.push({
                    key: 'bulk-start', icon: 'regular-play', edit: true, disabled: !this.bulkStart.items.length || !!this.busyStep,
                    label: this.$tc('ld-opus.bulk.start', this.bulkStart.items.length, { n: this.bulkStart.items.length }),
                    tooltip: this.$tc('ld-opus.bulk.startHelp'),
                });
                list.push({
                    key: 'bulk-finish', icon: 'regular-checkmark-s', edit: true, disabled: !this.bulkFinish.items.length || !!this.busyStep,
                    label: this.$tc('ld-opus.bulk.finish', this.bulkFinish.items.length, { n: this.bulkFinish.items.length }),
                    tooltip: this.$tc('ld-opus.bulk.finishHelp'),
                });
            }
            // 0.26: nur an Stationen mit Sammelformen (RIP, Drucker), Schalter in der Stations-Einrichtung
            if (this.mayWork && this.station.gangs) {
                list.push({
                    // Volltest 2 (A-30): erst ab zwei wartenden Jobs (oder einer offenen Sammelform zum Ergänzen) aktiv
                    key: 'gang', icon: 'regular-layer-group', edit: true,
                    disabled: (this.queue?.waiting || []).length < 2 && !this.gangs.length,
                    label: this.$tc('ld-opus.gang.create.open'),
                    tooltip: (this.queue?.waiting || []).length < 2 && !this.gangs.length
                        ? this.$tc('ld-opus.gang.create.openDisabledHelp') : this.$tc('ld-opus.gang.create.openHelp'),
                });
            }
            list.push({ key: 'reload', icon: 'regular-sync', label: this.$tc('ld-opus.station.reload'), disabled: this.isLoading });
            return list;
        },
        openItems() {
            return this.queue ? [...this.queue.waiting, ...this.queue.inProgress, ...(this.queue.blocked || [])] : [];
        },
        materials() {
            const map = new Map();
            this.openItems.forEach((item) => {
                const material = item.material || item.job.lineItem.material;
                if (material) {
                    const entry = map.get(material.key) || { key: material.key, label: material.label, count: 0 };
                    entry.count += 1;
                    map.set(material.key, entry);
                }
            });
            return [...map.values()];
        },
        /** Karte zum offenen Laufzettel nach dem letzten Neuladen; ändert sich ihr Stand, lädt das Fenster nach */
        ticketCard() {
            return this.openItems.find((entry) => entry.stepId === this.ticket?.item.stepId) || null;
        },
        columns() {
            // Testtag 15.12. (A8): „Heute fertig“ steht als Streifen darunter (doneItems), nicht als Spalte
            return COLUMNS.filter((column) => column.key !== 'done').map((column) => ({
                ...column,
                title: this.$tc(`ld-opus.station.columns.${column.key}`),
                empty: this.$tc(`ld-opus.station.columnsEmpty.${column.key}`),
                items: this.keepMaterial(column.key === 'waiting' ? this.waitingVisible : (this.queue?.[column.key] || [])),
            })).filter((column) => !column.hideEmpty || column.items.length);
        },
        doneItems() {
            return this.keepMaterial(this.queue?.done || []);
        },
        /** zugeklappt: die letzte Fertigmeldung, z. B. „zuletzt 10061 - 1 um 14:32“ */
        doneSummary() {
            const last = this.doneItems[0];
            return last && last.finishedAt
                ? this.$tc('ld-opus.station.doneSummary', 0, { number: last.job.jobNumber, time: formatTime(last.finishedAt) })
                : '';
        },
        /**
         * B4: Der Filter „Heute fällig“ gilt für die Spalte „Wartet“ (die Warteschlange). Was schon in Arbeit oder
         * angehalten ist, bleibt immer sichtbar; die Reihenfolge nach Dringlichkeit liefert der Server.
         */
        waitingAll() {
            return this.queue?.waiting || [];
        },
        waitingVisible() {
            return this.showAll ? this.waitingAll : this.waitingAll.filter(isDueSoon);
        },
        dueSoonCount() {
            return this.waitingAll.filter(isDueSoon).length;
        },
        hiddenLater() {
            return this.waitingAll.length - this.waitingVisible.length;
        },
        /** U1: „Wartet“ ist nur wegen des Vorfilters „Heute fällig“ leer (ohne Materialfilter, der eigene Zähler hat). */
        filteredOutWaiting() {
            return !this.showAll && this.hiddenLater > 0 && !this.waitingVisible.length && !this.material;
        },
        /** U3: Sammelaktionen nur bei gefilterter Liste, damit niemand aus Versehen die ganze Station startet. */
        isFiltered() {
            return !!this.material || !!this.term.trim();
        },
        bulkStart() {
            return this.bulkCandidates('waiting', 'start');
        },
        bulkFinish() {
            return this.bulkCandidates('inProgress', 'finish');
        },
        hasAnything() {
            return !!this.queue && ['waiting', 'inProgress', 'blocked', 'done'].some((key) => (this.queue[key] || []).length) || !!this.term;
        },
    },

    watch: {
        'station.id'() {
            this.queue = null;
            this.selected = [];
            this.material = null;
            this.load();
        },
        showAll(value) {
            writeShowAll(value);
        },
    },

    created() {
        this.load();
        this.offMoved = onMoved(() => this.load());
        this.scanBuffer = { text: '', at: 0, first: 0 };
        this.onScannerKey = (event) => this.scannerKey(event);
        window.addEventListener('keydown', this.onScannerKey, true);
        this.timer = window.setInterval(() => {
            if (document.visibilityState === 'visible' && !this.finishing && !this.blocking && !this.unblocking && !this.rerouting && !this.bulk && !this.busyStep && !this.scanning
                && !document.querySelector('dialog[open]')) {
                this.load();
            }
        }, REFRESH_MS);
    },

    beforeUnmount() {
        this.offMoved();
        window.removeEventListener('keydown', this.onScannerKey, true);
        window.clearInterval(this.timer);
        window.clearTimeout(this.termTimer);
    },

    methods: {
        formatDateTime,
        formatTime,

        toggle(item) {
            this.selected = this.selected.includes(item.stepId)
                ? this.selected.filter((id) => id !== item.stepId) : [...this.selected, item.stepId];
        },

        /** neu laden: onMoved. Was nicht ging, bleibt markiert; „Zurückgeben“ nennt den Grund hier (die Vorlage zeigt nur die gelungenen) */
        afterMove(event) {
            const failed = (event?.results || []).filter((result) => !result.ok);
            this.selected = this.selectedItems.filter((item) => failed.some((result) => (result.positionId || result.id) === moveId(item))).map((item) => item.stepId);
            if (failed.length && failed.length < event.results.length && !document.querySelector('dialog[open]')) {
                this.createNotificationWarning({ message: failed.map((result) => `${result.label || ''} ${result.error || ''}`.trim()).join(' ') });
            }
        },

        /** „Zurückgeben“ für mehrere: jeder Auftrag geht an die Station, von der er kam */
        markedReturn(items) {
            const off = items.find((item) => !item.returnButton?.enabled);
            const targets = [...new Set(items.map((item) => item.returnButton?.target?.stationName).filter(Boolean))];

            return {
                positionId: ALL,
                enabled: !off,
                text: items.find((item) => item.returnButton?.text)?.returnButton.text || '',
                reason: off ? [off.job.jobNumber, off.returnButton?.reason].filter(Boolean).join(': ') : null,
                target: off ? null : { stationId: null, stationName: targets.join(', '), workspaceName: null },
            };
        },

        keepMaterial(items) {
            return this.material ? items.filter((item) => (item.material || item.job.lineItem.material)?.key === this.material) : items;
        },

        onTool(key) {
            if (key === 'bulk-start') {
                this.openBulk('start');
            } else if (key === 'bulk-finish') {
                this.openBulk('finish');
            } else if (key === 'gang') {
                this.gangCreating = true;
            } else if (key === 'reload') {
                this.load();
            }
        },

        resetFilters() {
            this.showAll = true;
            this.material = null;
        },

        onTermInput() {
            window.clearTimeout(this.termTimer);
            this.termTimer = window.setTimeout(() => this.load(), 300);
        },

        async load() {
            this.isLoading = true;
            const startedAt = Date.now();
            try {
                const request = this.term.trim() ? { term: this.term.trim() } : {};
                this.queue = await opusApi.queue(this.station.id, request);
                // nur Sperren behalten, die nach dem Start dieser Ladung entstanden sind (ältere Ladung = alter Stand)
                this.doneSteps = this.doneSteps.filter((d) => d.at >= startedAt);
                this.$emit('changed', this.queue.station);
                await this.loadGangs();
            } catch (error) {
                this.showError(error, 'ld-opus.errors.load');
            } finally {
                this.isLoading = false;
            }
        },

        /** 0.21: Sammelformen, von denen mindestens ein Mitglied gerade hier steht (queueItem.gang.here > 0). */
        async loadGangs() {
            const ids = [...new Set([...this.queue.waiting, ...this.queue.inProgress, ...(this.queue.blocked || [])]
                .filter((item) => item.gang && item.gang.here > 0)
                .map((item) => item.gang.id))];
            const results = await Promise.all(ids.map((id) => opusApi.gang(id).then((r) => r.gang).catch(() => null)));
            this.gangs = results.filter((g) => g && g.status === 'open');
        },

        /** U3: sichtbare Schritte einer Spalte, die mitgehen, und die, die nicht mitgehen (mit Grund). */
        bulkCandidates(columnKey, action) {
            return this.splitByAction(this.columns.find((c) => c.key === columnKey)?.items || [], action);
        },

        splitByAction(list, action) {
            const items = [];
            const skipped = [];
            list.forEach((item) => {
                if (!permittedActions(item.allowedActions, { canWork: this.mayWork }).includes(action)) {
                    skipped.push({ item, reason: 'notAllowed' });
                } else if (action === 'finish' && item.checklist?.required) {
                    skipped.push({ item, reason: 'checklist' });
                } else {
                    items.push(item);
                }
            });
            return { items, skipped };
        },

        openBulk(mode) {
            const { items, skipped } = mode === 'start' ? this.bulkStart : this.bulkFinish;
            this.bulk = { mode, items: [...items], skipped: [...skipped], busy: false, progress: null };
        },

        openMarked() {
            const { items, skipped } = this.markedFinish;
            this.bulk = { mode: 'finish', items: [...items], skipped: [...skipped], busy: false, progress: null };
        },

        /** U3: nacheinander ausführen (Vertrag hat keinen Sammel-Endpunkt); 409/Fehler je Job sammeln, dann eine Meldung. */
        async runBulk(note) {
            const bulk = this.bulk;
            bulk.busy = true;
            const failed = [];
            let done = 0;
            for (const item of bulk.items) {
                bulk.progress = { done, total: bulk.items.length };
                try {
                    if (bulk.mode === 'start') {
                        await opusApi.start(item.stepId, item.status, item.configurationVersion);
                    } else {
                        await opusApi.finish(item.stepId, item.status, note, null, item.configurationVersion);
                        this.doneSteps.push({ id: item.stepId, at: Date.now() });
                        clearChecklistDraft(item.stepId);
                    }
                    done += 1;
                } catch (error) {
                    failed.push(`${item.job.jobNumber} (${apiError(error).detail || this.$tc('ld-opus.errors.action')})`);
                }
            }
            const key = bulk.mode === 'start' ? 'ld-opus.bulk.notify.started' : 'ld-opus.bulk.notify.finished';
            if (done) {
                this.createNotificationSuccess({ message: this.$tc(key, done, { n: done, station: this.station.name }) });
            }
            if (failed.length) {
                this.createNotificationWarning({
                    message: this.$tc('ld-opus.bulk.notify.failed', failed.length, { n: failed.length, jobs: failed.join(', ') }),
                });
            }
            this.bulk = null;
            await this.$nextTick();
            this.load();
        },

        async start(item) {
            this.busyStep = item.stepId;
            try {
                await opusApi.start(item.stepId, item.status, item.configurationVersion);
                this.createNotificationSuccess({
                    message: this.$tc('ld-opus.notify.started', 0, { number: item.job.jobNumber, station: this.station.name }),
                });
            } catch (error) {
                if (!this.configurationChanged(error, item, 'start')) {
                    this.showError(error, 'ld-opus.errors.action');
                }
            } finally {
                this.busyStep = null;
                this.load();
            }
        },

        showTicket(item) {
            this.ticket = { item, job: null, action: 'start' };
        },

        /** 0.32: Die Karte zeigte einen alten Stand. Nichts ist gestartet; das Fenster zeigt die neuen Werte. */
        configurationChanged(error, item, action) {
            const { code, meta } = apiError(error);
            if (code !== 'OPUS__CONFIGURATION_CHANGED' || !meta?.job) {
                return false;
            }
            this.ticket = { item, job: meta.job, action };
            return true;
        },

        /** Neue Werte gesehen: dieselbe Aktion mit dem aktuellen Stand; mit Prüfliste zurück in den Fertig-Dialog. */
        async retryChanged(step) {
            const { item, action } = this.ticket;
            const fresh = { ...item, status: step.status, configurationVersion: step.configurationVersion };
            this.ticket = null;
            await this.$nextTick();
            if (action === 'start') {
                await this.start(fresh);
            } else if (item.checklist) {
                this.askFinish(fresh);
            } else {
                await this.finish(null, null, fresh);
            }
        },

        askFinish(item) {
            if (this.doneSteps.some((d) => d.id === item.stepId)) {
                return;
            }
            this.modalError = null;
            this.finishing = item;
            this.loadChecklist(item);
        },

        openBlock(item) {
            this.modalError = null;
            this.presetKeys = null;
            this.loadChecklist(item).then(() => {
                this.blocking = item;
            });
        },

        /** 0.11: Punkte der Prüfliste stehen nur in der Akte (step.checklist); queueItem.checklist sagt nur, dass es sie gibt. */
        async loadChecklist(item) {
            this.stepChecklist = null;
            if (!item.checklist) {
                return;
            }
            this.checklistLoading = true;
            try {
                const job = await opusApi.job(item.job.id);
                this.stepChecklist = job.steps.find((s) => s.id === item.stepId)?.checklist || null;
            } catch (error) {
                this.showError(error, 'ld-opus.errors.load');
            } finally {
                this.checklistLoading = false;
            }
        },

        /** Abweichung aus dem Fertig-Dialog: erst den Dialog schließen, dann „Problem melden“ mit check_failed öffnen. */
        async deviate(keys) {
            const item = this.finishing;
            this.finishing = null;
            this.modalError = null;
            await this.$nextTick();
            this.presetKeys = keys;
            this.blocking = item;
        },

        /** U4: Code aus dem Scan-Feld – Start, Fertig oder Meldung, wo der Job steht. */
        async scan() {
            const code = this.scanTerm.trim();
            if (code.length < 2) {
                return;
            }
            const now = Date.now();
            // anderer Code, während ein Scan noch läuft: verwerfen (derselbe Code meldet sich unten als doppelt)
            if (this.scanning && !(this.lastScan && this.lastScan.code === code)) {
                return;
            }
            if (this.lastScan && this.lastScan.code === code && now - this.lastScan.at < SCAN_REPEAT_MS) {
                // 0.29: doppelter Scan schließt nichts doppelt ab, sagt es aber
                this.scanTerm = '';
                this.createNotificationInfo({ message: this.$tc('ld-opus.scan.repeat', 0, { code }) });
                return;
            }
            if (this.scanning) {
                return;
            }
            this.lastScan = { code, at: now };
            this.scanning = true;
            try {
                // ungefiltert laden: der Filter der Liste soll den Scan nicht verstecken
                const queue = await opusApi.queue(this.station.id, {});
                const all = ['waiting', 'inProgress', 'blocked', 'done'].flatMap((key) => queue[key] || []);
                const item = all.find((entry) => scanMatches(entry.job, code));
                if (item) {
                    // geprüft wird gegen das, was auf dem Bildschirm steht, nicht gegen die eben geladene Liste
                    const shown = this.openItems.find((entry) => entry.stepId === item.stepId);
                    await this.scanAction(shown?.configurationVersion ? { ...item, configurationVersion: shown.configurationVersion } : item);
                } else {
                    await this.scanElsewhere(code);
                }
            } catch (error) {
                this.showError(error, 'ld-opus.errors.load');
            } finally {
                this.scanning = false;
                this.scanTerm = '';
                this.focusScan();
            }
        },

        /** 0.29: Scannereingabe ohne Fokus im Feld (Tasten im Abstand ≤ SCANNER_KEY_MS, Abschluss Enter). */
        scannerKey(event) {
            // das Scanfeld selbst zählt mit: springt der Fokus mitten im Scan dorthin, bleibt der Code ganz
            const inScanField = !!event.target?.closest?.('.lu-station-view__scan');
            if (!this.mayWork || (typingTarget(event.target) && !inScanField) || event.ctrlKey || event.altKey || event.metaKey) {
                return;
            }
            if (this.finishing || this.ticket || this.blocking || this.unblocking || this.rerouting || this.bulk || this.gangCreating
                || document.querySelector('dialog[open]')) {
                return;
            }
            const now = Date.now();
            const buffer = this.scanBuffer;
            if (now - buffer.at > 500) {
                buffer.text = '';
            }
            buffer.at = now;
            if (event.key === 'Enter') {
                const code = buffer.text;
                const fast = code.length > 1 && (now - buffer.first) / code.length <= SCANNER_KEY_MS;
                buffer.text = '';
                if (fast && code.length >= SCANNER_MIN_LENGTH) {
                    event.preventDefault();
                    this.scanTerm = code;
                    this.scan();
                }
                return;
            }
            if (event.key.length === 1) {
                if (buffer.text === '') {
                    buffer.first = now;
                }
                buffer.text += event.key;
            }
        },

        async scanAction(item) {
            const number = item.job.jobNumber;
            const station = this.station.name;
            const actions = permittedActions(item.allowedActions, { canWork: this.mayWork });
            // 0.29: Scan schließt ab, auch aus „Wartet“ (Fertig ohne Start); nur Start erlaubt → Start
            if (item.status === 'waiting' && !actions.includes('finish') && actions.includes('start')) {
                await this.start(item);
            } else if (['waiting', 'in_progress'].includes(item.status) && actions.includes('finish')) {
                if (item.checklist) {
                    this.askFinish(item);
                } else {
                    await this.finish(null, null, item);
                }
            } else if (item.status === 'blocked') {
                this.createNotificationWarning({
                    message: this.$tc('ld-opus.scan.blocked', 0, { number, station, reason: item.blockReason || this.$tc('ld-opus.station.blockedNoReason') }),
                });
            } else if (item.status === 'done') {
                this.createNotificationInfo({ message: this.$tc('ld-opus.scan.alreadyDone', 0, { number, station }) });
            } else {
                this.createNotificationWarning({ message: this.$tc('ld-opus.scan.notAllowed', 0, { number, station }) });
            }
        },

        /** Nicht in dieser Station: Suche sagt, wo der Job steht (ein Treffer) oder dass nichts passt. */
        async scanElsewhere(code) {
            const { items } = await opusApi.search(code);
            const exact = items.filter((hit) => scanMatches(hit, code));
            const hit = exact.length === 1 ? exact[0] : (items.length === 1 ? items[0] : null);
            if (hit) {
                const where = hit.currentStation ? hit.currentStation.name : this.$tc('ld-opus.jobStatus.' + hit.status);
                this.createNotificationWarning({
                    message: this.$tc('ld-opus.scan.elsewhere', 0, { number: hit.jobNumber, station: this.station.name, where }),
                });
            } else if (items.length) {
                this.createNotificationInfo({ message: this.$tc('ld-opus.scan.several', items.length, { n: items.length, code }) });
            } else {
                this.createNotificationWarning({ message: this.$tc('ld-opus.scan.none', 0, { code }) });
            }
        },

        focusScan() {
            this.$nextTick(() => {
                this.$el?.querySelector?.('.lu-station-view__scan input')?.focus();
            });
        },

        async finish(note, checklist, scanned = null) {
            const item = scanned || this.finishing;
            this.busyStep = item.stepId;
            try {
                await opusApi.finish(item.stepId, item.status, note, checklist, item.configurationVersion);
                this.doneSteps.push({ id: item.stepId, at: Date.now() });
                clearChecklistDraft(item.stepId);
                this.createNotificationSuccess({
                    message: item.nextStation
                        ? this.$tc('ld-opus.notify.finishedNext', 0, { number: item.job.jobNumber, station: item.nextStation.name })
                        : this.$tc('ld-opus.notify.finishedLast', 0, { number: item.job.jobNumber }),
                });
            } catch (error) {
                const { code, meta, detail } = apiError(error);
                if (code === 'OPUS__CHECKLIST_INCOMPLETE') {
                    // Liste hat sich geändert oder fehlte: Dialog bleibt offen, Punkte aus meta.job
                    const step = meta?.job?.steps?.find((s) => s.id === item.stepId);
                    if (step?.checklist) {
                        this.stepChecklist = step.checklist;
                    }
                    this.modalError = detail;
                    this.busyStep = null;
                    if (scanned) {
                        // U4: Scan ohne bekannte Prüfliste – jetzt den Dialog mit den Punkten öffnen
                        this.finishing = item;
                    }
                    return;
                }
                if (code === 'OPUS__CONFIGURATION_CHANGED') {
                    this.finishing = null;
                    await this.$nextTick(); // erst den Fertig-Dialog abbauen
                    this.configurationChanged(error, item, 'finish');
                } else {
                    this.showError(error, 'ld-opus.errors.action');
                }
            }
            this.busyStep = null;
            this.finishing = null;
            this.load();
        },

        async block({ reasonCode, note, checkKeys, rerouteHint, holdJob = true, workspaceId = null }) {
            const item = this.blocking;
            this.busyStep = item.stepId;
            this.modalError = null;
            try {
                await opusApi.block(item.stepId, item.status, reasonCode, note, checkKeys, { holdJob, workspaceId });
                this.createNotificationWarning({
                    message: this.$tc(holdJob ? 'ld-opus.notify.blocked' : 'ld-opus.notify.problemReported', 0, { number: item.job.jobNumber, station: this.station.name }),
                });
                this.blocking = null;
                this.presetKeys = null;
                if (checkKeys) {
                    clearChecklistDraft(item.stepId);
                }
                if (rerouteHint?.station) {
                    // 0.11: Umleit-Vorschlag gleich anbieten; Abbrechen lässt den Schritt angehalten
                    await this.$nextTick();
                    this.reroutePreset = { stationId: rerouteHint.station.id, reason: 'reprint', note };
                    this.rerouting = { ...item, status: 'blocked' };
                }
            } catch (error) {
                const { status, meta, detail } = apiError(error);
                if (status === 422) {
                    this.modalError = (meta?.errors || []).map((e) => e.message).join(' ') || detail;
                    return;
                }
                this.blocking = null;
                this.showError(error, 'ld-opus.errors.action');
            } finally {
                this.busyStep = null;
                if (!this.blocking) {
                    this.load();
                }
            }
        },

        async unblock(note) {
            const item = this.unblocking;
            this.busyStep = item.stepId;
            try {
                await opusApi.unblock(item.stepId, note);
                this.createNotificationSuccess({
                    message: this.$tc('ld-opus.notify.unblocked', 0, { number: item.job.jobNumber, station: this.station.name }),
                });
            } catch (error) {
                this.showError(error, 'ld-opus.errors.action');
            } finally {
                this.busyStep = null;
                this.unblocking = null;
                this.load();
            }
        },

        /** 0.8: nach dem Umleiten ist der Job an der Zielstation dran; die Liste hier lädt neu. */
        /** Erst den Dialog schließen (nächster Tick), dann die Liste neu laden – sonst stoßen beide Umbauten zusammen. */
        async rerouted({ toStation }) {
            const item = this.rerouting;
            this.rerouting = null;
            this.createNotificationSuccess({
                message: this.$tc('ld-opus.notify.rerouted', 0, { number: item.job.jobNumber, station: toStation?.name || '–' }),
            });
            await this.$nextTick();
            this.load();
        },

        async rerouteConflict(error) {
            this.rerouting = null;
            this.showError(error, 'ld-opus.errors.action');
            await this.$nextTick();
            this.load();
        },

        showError(error, fallback) {
            const { status, detail } = apiError(error);
            if (status === 409) {
                this.createNotificationWarning({ message: detail || this.$tc('ld-opus.errors.conflict') });
                return;
            }
            this.createNotificationError({ message: detail || this.$tc(fallback) });
        },
    },
};
