import { URGENCY_DESIGN, permittedActions } from '../../constants';
import { formatDate, formatDateTime, formatSince } from '../../../../ld-admin-design/format';
import { printChip, repeatLabel } from '../../format';
import { moveProps } from '../../move';

/**
 * Karte eines Arbeitsschritts in der Stationsansicht (queueItem aus dem Vertrag). Große Knöpfe (KONZEPT 3, E10):
 * „Start“ und „Fertig“ nur, wenn der Schritt sie erlaubt und der Benutzer das Recht ld_opus.worker hat.
 * Keine Preise – der Vertrag liefert keine. 0.11: Kennzeichen „Prüfliste (n)“ (queueItem.checklist).
 * 0.14: Chip der Job-Art (ND, REKLA, eigene) neben der Nummer; 0.14.1 Hinweiszeile des Ersatzes (job.replacementSummary)
 * und Warnung, wenn Ordo den Ersatz zurückgenommen hat, der Job aber schon läuft (job.cancelRequested).
 * Welle 5: Knöpfe über ldd-station-actions compact (Hauptschritt, Werkzeugkasten, Problem melden unter „…“).
 * 0.31: Anweisungen, Kennzeichen „weicht von der Bestellung ab“, „hierher verschoben“ und Ordos „Verschieben“; Häkchen zum Markieren mehrerer Karten.
 * U2: Die Bestellnummer führt zum Auftrag in Ordo (lu-order-link), ohne Ordo zur Shopware-Bestellung.
 */
export default {
    template: `
<article
    class="lu-job-card"
    :class="{ 'is--overdue': job.urgency === 'overdue', 'is--express': job.express, 'is--done': item.status === 'done', 'is--blocked': item.status === 'blocked' }"
>
    <header class="lu-job-card__head">
        <input
            v-if="selectable"
            type="checkbox"
            class="lu-job-card__select"
            :checked="selected"
            :aria-label="$tc('ld-opus.mark.card', 0, { number: job.jobNumber })"
            @change="$emit('select', item)"
        />
        <a href="#" class="lu-job-card__number" @click.prevent="$emit('open', item)">{{ job.jobNumber }}</a>
        <lu-job-kind-chip :kind="job.kind || null" :counter="job.counter || null" :job-number="job.jobNumber" />
        <ldd-status
            v-if="urgencyState"
            :state="urgencyState"
            :label="$tc('ld-opus.urgency.' + job.urgency)"
        />
        <ldd-chip
            v-if="job.express"
            color="c2"
            icon="regular-exclamation-triangle"
            :label="$tc('ld-opus.job.express')"
        />
        <ldd-chip
            v-if="item.repeatOf"
            color="c2"
            icon="regular-repeat"
            :label="repeatChip"
            :title="item.repeatOf.found ? $tc('ld-opus.repeat.chipHelpJob', 0, { number: item.repeatOf.jobNumber }) : $tc('ld-opus.repeat.chipHelpNotFound')"
        />
        <ldd-chip
            v-if="printChipLabel"
            color="c4"
            icon="regular-printer"
            :label="printChipLabel"
            :title="job.lineItem.printLabel || printChipLabel"
        />
        <ldd-chip
            v-if="item.checklist"
            :color="item.checklist.required ? 'c1' : 'c4'"
            icon="regular-check-square"
            :label="$tc('ld-opus.checklist.chip', item.checklist.count, { n: item.checklist.count })"
            :title="$tc(item.checklist.required ? 'ld-opus.checklist.chipHelpRequired' : 'ld-opus.checklist.chipHelpOptional')"
        />
        <ldd-chip
            v-if="item.gang"
            color="neutral"
            icon="regular-layer-group"
            :label="$tc('ld-opus.gang.chip', 0, { number: item.gang.number, share: Math.round(item.gang.share * 100) })"
            :title="$tc('ld-opus.gang.chipHelp', item.gang.jobCount, { n: item.gang.jobCount, here: item.gang.here })"
        />
        <ldd-chip
            v-if="item.offRoute"
            color="c3"
            icon="regular-shuffle"
            :label="$tc('ld-opus.reroute.offRoute')"
            :title="$tc('ld-opus.reroute.offRouteHelp')"
        />
        <ldd-chip
            v-if="item.orderDeviation"
            color="c3"
            icon="regular-exclamation-triangle"
            :label="$tc('ld-opus.route.deviationChip')"
            :title="$tc('ld-opus.route.deviationHelp')"
        />
        <span class="lu-job-card__due" :title="$tc('ld-opus.job.dueDate')">
            <mt-icon name="regular-calendar" size="12px" />
            {{ formatDate(job.dueDate, { weekday: true, year: false }) }}
        </span>
    </header>

    <p class="lu-job-card__label">{{ job.lineItem.label }}</p>
    <p class="lu-job-card__meta">
        {{ customerName }} · <lu-order-link :order="job.order" :line-item-id="job.lineItem.id || null" />
        <template v-if="material"> · {{ material.label }} <span v-if="material.ordered" class="lu-ordered">{{ $tc('ld-opus.configuration.ordered', 0, { value: material.ordered }) }}</span></template>
    </p>
    <p v-if="cardSettings.length" class="lu-job-card__settings">
        <template v-for="(s, i) in cardSettings" :key="s.key"><template v-if="i"> · </template>{{ s.label }}: <strong>{{ s.valueLabel || s.value }}</strong> <span v-if="s.deviation" class="lu-ordered">{{ $tc('ld-opus.configuration.ordered', 0, { value: s.deviation.orderedLabel || '–' }) }}</span></template>
    </p>

    <!-- 0.33: Laufzettel mit dem aktuellen Stand, auch bei „nur ansehen“; steht außerhalb des Werkzeugkastens -->
    <div class="lu-job-card__ticket">
        <button type="button" class="lu-job-card__ticket-button" aria-haspopup="dialog" :aria-label="$tc('ld-opus.ticket.windowTitle', 0, { number: job.jobNumber })" @click="$emit('ticket', item)">
            <mt-icon name="regular-file-text" size="14px" /> {{ $tc('ld-opus.ticket.title') }}
        </button>
        <span v-if="item.ticketOutdated" class="lu-job-card__outdated" role="status">
            <mt-icon name="regular-exclamation-triangle" size="12px" /> {{ $tc('ld-opus.ticket.outdated') }}
        </span>
    </div>

    <ldd-move-note v-if="item.moveIn" :move-in="item.moveIn" @changed="$emit('moved')" />
    <lu-move-out :move-out="item.moveOut || null" />
    <lu-instructions v-if="item.instructions" :job="item.instructions.job" :step="item.instructions.step" />

    <p v-if="item.status === 'blocked'" class="lu-job-card__blocked">
        <mt-icon name="regular-ban" size="12px" />
        <span>
            {{ item.blockReason || $tc('ld-opus.station.blockedNoReason') }}
            <template v-if="item.blockReasonCode === 'data_missing'"><br>{{ $tc('ld-opus.problem.dataMissingHint') }}</template>
        </span>
    </p>

    <p v-if="job.replacementSummary" class="lu-replacement-line">
        <mt-icon :name="job.kind === 'REKLA' ? 'regular-exclamation-circle' : 'regular-repeat'" size="12px" />
        <span>{{ job.replacementSummary }}</span>
    </p>
    <p v-if="job.cancelRequested" class="lu-replacement-line is--warn">
        <mt-icon name="regular-exclamation-triangle" size="12px" />
        <span>{{ $tc('ld-opus.replacement.cancelRequestedShort') }}</span>
    </p>

    <p v-if="item.note" class="lu-job-card__note">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ item.note }}</span>
    </p>

    <p class="lu-job-card__flow ldd-muted">
        <template v-if="item.status === 'waiting'">
            {{ $tc('ld-opus.station.waitingSince', 0, { since: since(item.waitingSince) }) }}
            <template v-if="item.previousStation"> · {{ $tc('ld-opus.station.from', 0, { station: item.previousStation.name }) }}</template>
        </template>
        <template v-else-if="item.status === 'in_progress'">
            {{ $tc('ld-opus.station.startedBy', 0, { name: item.startedBy?.name || '–', time: formatDateTime(item.startedAt, { short: true }) }) }}
        </template>
        <template v-else-if="item.status === 'blocked'">
            {{ $tc('ld-opus.station.blockedHint') }}
        </template>
        <template v-else-if="item.status === 'done'">
            {{ $tc('ld-opus.station.finishedBy', 0, { name: item.finishedBy?.name || '–', time: formatDateTime(item.finishedAt, { short: true }) }) }}
        </template>
        <template v-if="item.status !== 'done'">
            · {{ item.nextStation ? $tc('ld-opus.station.next', 0, { station: item.nextStation.name }) : $tc('ld-opus.station.last') }}
        </template>
        <template v-else-if="job.currentStation"> · {{ $tc('ld-opus.station.nowAt', 0, { station: job.currentStation.name }) }}</template>
    </p>

    <!-- Welle 5 (DESIGN.md 7.20/7.30): gemeinsame Aktionsleiste in kompakter Form. Hauptschritt Start bzw. Fertig,
         daneben der Werkzeugkasten (Verschieben, Zurückgeben), Problem melden unter „…“. Was die Rolle nicht darf, fehlt (allowedActions, Recht Mitarbeiter,
         „Nur ansehen“). -->
    <footer v-if="cardActions.length || move || (canWork && item.moveButton)" class="lu-job-card__actions">
        <ldd-station-actions compact :actions="cardActions" :move="move" :move-button="item.moveButton || null" :return-button="item.returnButton || null" :move-in="item.moveIn || null" :busy="busy" @action="onAction" @moved="$emit('moved')" />
    </footer>
</article>`,

    emits: ['start', 'finish', 'open', 'block', 'unblock', 'reroute', 'moved', 'select', 'ticket'],

    props: {
        item: { type: Object, required: true },
        canWork: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
        selectable: { type: Boolean, default: false },
        selected: { type: Boolean, default: false },
    },

    computed: {
        /** 0.32: Material, das an diesem Schritt gilt, sonst das bestellte */
        material() {
            return this.item.material || this.job.lineItem?.material || null;
        },
        /** 0.28 (T20-O1): Einstellungen dieses Schritts, z. B. Schnittart am Plotter; Material nicht doppelt zur Kopfzeile */
        cardSettings() {
            const material = this.material ? this.material.label : null;
            return (this.item.settings || []).filter((s) => s.value !== null && s.value !== ''
                && !(s.key === 'material' && material && (s.valueLabel || s.value) === material));
        },

        /** 0.9: Kennzeichen „wie Best.-Nr. … Pos. …“ (queueItem.repeatOf) */
        /** 0.15: Chip „beidseitig · Weiß partiell“ nur, wenn die Druckangabe Arbeit auslöst; Tooltip mit printLabel */
        printChipLabel() {
            return printChip(this.job.lineItem.print, this.$tc.bind(this));
        },
        repeatChip() {
            return repeatLabel(this.item.repeatOf, this.$tc.bind(this));
        },

        job() {
            return this.item.job;
        },
        urgencyState() {
            return URGENCY_DESIGN[this.job.urgency] || null;
        },
        customerName() {
            return this.job.customer.company || this.job.customer.name;
        },
        /** Welle 5: Aktionen für ldd-station-actions (Reihenfolge legt die Vorlage fest; Grund fragt Opus im eigenen Dialog). */
        cardActions() {
            const list = [];
            const has = (key) => this.actions.includes(key);
            if (has('start')) {
                list.push({ key: 'start', label: this.$tc('ld-opus.actions.start'), icon: 'regular-play', main: true });
            }
            if (has('finish')) {
                list.push({ key: 'finish', label: this.$tc('ld-opus.actions.finish'), icon: 'regular-checkmark-s', main: !has('start') });
            }
            if (has('unblock')) {
                list.push({ key: 'unblock', label: this.$tc('ld-opus.actions.unblock'), icon: 'regular-play', main: true });
            }
            if (has('block')) {
                list.push({ key: 'problem', reason: false });
            }
            // nur ohne „Verschieben“ im Werkzeugkasten (Auftrag ohne Ordo-Position)
            if (has('reroute') && !this.move && !this.item.moveButton) {
                list.push({ key: 'reroute', label: this.$tc('ld-opus.actions.reroute'), icon: 'regular-arrows', reason: false });
            }
            return list;
        },

        move() {
            return moveProps(this.item.ordoPositionId, this.job, this.canWork, this.actions.includes('reroute') || this.actions.includes('unblock'));
        },

        actions() {
            // Stationsansicht: nur Aktionen für Mitarbeiter (start, finish, block, unblock, 0.8 reroute); skip/move nur in der Akte
            return permittedActions(this.item.allowedActions, { canWork: this.canWork })
                .filter((a) => ['start', 'finish', 'block', 'unblock', 'reroute'].includes(a));
        },
    },

    methods: {
        formatDate,
        formatDateTime,
        since(value) {
            return formatSince(value, this.$tc.bind(this));
        },

        onAction({ key }) {
            const events = { start: 'start', finish: 'finish', unblock: 'unblock', problem: 'block', reroute: 'reroute' };
            if (events[key]) {
                this.$emit(events[key], this.item);
            }
        },
    },
};
