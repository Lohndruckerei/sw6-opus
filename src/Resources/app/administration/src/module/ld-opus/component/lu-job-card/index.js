import { URGENCY_DESIGN, permittedActions } from '../../constants';
import { formatDate, formatDateTime, formatSince } from '../../../../ld-admin-design/format';
import { printChip, repeatLabel } from '../../format';

/**
 * Karte eines Arbeitsschritts in der Stationsansicht (queueItem aus dem Vertrag). Große Knöpfe (KONZEPT 3, E10):
 * „Start“ und „Fertig“ nur, wenn der Schritt sie erlaubt und der Benutzer das Recht ld_opus.worker hat.
 * Keine Preise – der Vertrag liefert keine. 0.11: Kennzeichen „Prüfliste (n)“ (queueItem.checklist).
 * 0.12 (N6a): An „Versand“ Kennzeichen „Sammelversand 2 von 3 da“ (queueItem.collect) mit den fehlenden Jobs; „Fertig“
 * gibt es dort nur je Sendung, daher statt dessen „Sendung öffnen“ (Versand-Ansicht der Bestellung).
 * 0.13 (N6c): Die Sammelstation (z. B. „Verpackung“) verpackt und versendet. Die Aktionen der Sendung stehen in
 * collect.allowedActions: „Verpacken beginnen“ (start, ein Klick für alle Positionen der Sendung) bzw. „Versand fertig“/
 * „Abholbereit“ (öffnet die Versand-Ansicht mit dem Dialog). Bietet die Sendung „Verpacken beginnen“ an, fehlt der
 * „Start“ des einzelnen Schritts, damit es nur einen Weg gibt.
 * 0.14: Chip der Job-Art (ND, REKLA, eigene) neben der Nummer; 0.14.1 Hinweiszeile des Ersatzes (job.replacementSummary)
 * und Warnung, wenn Ordo den Ersatz zurückgenommen hat, der Job aber schon läuft (job.cancelRequested).
 * Welle 5: Knöpfe über ldd-station-actions compact (Hauptschritt, Problem melden, Umleiten unter „Mehr“).
 * U2: Die Bestellnummer führt zum Auftrag in Ordo (lu-order-link), ohne Ordo zur Shopware-Bestellung.
 */
export default {
    template: `
<article
    class="lu-job-card"
    :class="{ 'is--overdue': job.urgency === 'overdue', 'is--express': job.express, 'is--done': item.status === 'done', 'is--blocked': item.status === 'blocked' }"
>
    <header class="lu-job-card__head">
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
            v-if="showCollectChip"
            :color="item.collect.status === 'collecting' ? 'c3' : 'c1'"
            icon="regular-truck"
            :label="collectChip"
            :title="collectHelp"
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
        <span class="lu-job-card__due" :title="$tc('ld-opus.job.dueDate')">
            <mt-icon name="regular-calendar" size="12px" />
            {{ formatDate(job.dueDate, { weekday: true, year: false }) }}
        </span>
    </header>

    <p class="lu-job-card__label">{{ job.lineItem.label }}</p>
    <p class="lu-job-card__meta">
        {{ customerName }} · <lu-order-link :order="job.order" :line-item-id="job.lineItem.id || null" />
        <template v-if="job.lineItem.material"> · {{ job.lineItem.material.label }}</template>
    </p>
    <p v-if="cardSettings.length" class="lu-job-card__settings">
        <template v-for="(s, i) in cardSettings" :key="s.key"><template v-if="i"> · </template>{{ s.label }}: <strong>{{ s.valueLabel || s.value }}</strong></template>
    </p>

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
        <template v-if="item.status === 'waiting' && item.collect && (item.collect.waitingFor.length || collectPending)">
            {{ collectWaitingText }}
        </template>
        <template v-else-if="item.status === 'waiting'">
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

    <!-- Welle 5 (DESIGN.md 7.20/7.30): gemeinsame Aktionsleiste in kompakter Form. Hauptschritt Start bzw. Fertig (an der
         Sammelstation „Verpacken beginnen“ bzw. „Versand fertig“), daneben Problem melden, Umleiten unter „Mehr“. Was die Rolle
         nicht darf, fehlt (allowedActions, Recht Mitarbeiter, „Nur ansehen“). „Sendung öffnen“ ist Ansehen und bleibt daneben. -->
    <footer v-if="cardActions.length || showShippingLink" class="lu-job-card__actions">
        <ldd-station-actions v-if="cardActions.length" compact :actions="cardActions" :busy="busy" @action="onAction" />
        <mt-button
            v-if="showShippingLink"
            class="lu-job-card__shipping"
            variant="secondary"
            size="small"
            :disabled="busy"
            @click="$emit('shipping', { item, finish: false })"
        >
            <mt-icon name="regular-truck" size="12px" />
            {{ $tc('ld-opus.shipping.card.open') }}
        </mt-button>
    </footer>
</article>`,

    emits: ['start', 'finish', 'open', 'block', 'unblock', 'reroute', 'shipping', 'pack-start'],

    props: {
        item: { type: Object, required: true },
        canWork: { type: Boolean, default: false },
        /** Nachschliff N6a: ein Schritt derselben Sendung ist hier angehalten (aus der Stationsliste; ab 0.13 nur Rückfall) */
        shippingHeld: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
    },

    computed: {
        /** 0.28 (T20-O1): Einstellungen dieses Schritts, z. B. Schnittart am Plotter; Material nicht doppelt zur Kopfzeile */
        cardSettings() {
            const material = this.job.lineItem && this.job.lineItem.material ? this.job.lineItem.material.label : null;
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
        /** 0.12: Chip nur, wenn mehr als ein Job zusammen geht oder noch gesammelt wird (eine Sendung mit einem Job ist normal). */
        showCollectChip() {
            const c = this.item.collect;
            return !!c && c.status !== 'done' && (c.total > 1 || c.status === 'collecting');
        },
        collectChip() {
            const c = this.item.collect;
            return this.$tc(c.pickup ? 'ld-opus.shipping.card.chipPickup' : 'ld-opus.shipping.card.chip', 0, { arrived: c.arrived, total: c.total });
        },
        collectHelp() {
            const c = this.item.collect;
            return c.waitingFor.length || this.collectPending
                ? this.$tc('ld-opus.shipping.card.chipHelpWaiting', 0, { label: c.label, jobs: this.collectWaitingList })
                : this.$tc('ld-opus.shipping.card.chipHelpReady', 0, { label: c.label });
        },
        /** 0.17: Anzahl Druckpositionen ohne Job (groupBrief.pending; fehlt vor 0.17) */
        collectPending() {
            return this.item.collect?.pending || 0;
        },
        /** „10070-3 (Laminieren), 1 Druckposition ohne Job“ */
        collectWaitingList() {
            const pending = this.collectPending
                ? this.$tc('ld-opus.shipping.pending.count', this.collectPending, { n: this.collectPending })
                : null;
            return [this.waitingForText, pending].filter(Boolean).join(', ');
        },
        collectWaitingText() {
            return this.$tc('ld-opus.shipping.card.waitingFor', 0, { jobs: this.collectWaitingList });
        },
        /** „10070-3 (Laminieren, angehalten)“, mehrere mit Komma */
        waitingForText() {
            return (this.item.collect?.waitingFor || []).map((w) => {
                const parts = [w.station?.name, w.blocked ? this.$tc('ld-opus.shipping.card.blocked') : null].filter(Boolean);
                return parts.length ? `${w.jobNumber} (${parts.join(', ')})` : w.jobNumber;
            }).join(', ');
        },
        /** 0.13: Aktionen der Sendung (groupBrief.allowedActions); null vor 0.13 – dann wie in 0.12 nach Status */
        groupActions() {
            return Array.isArray(this.item.collect?.allowedActions) ? this.item.collect.allowedActions : null;
        },
        /** 0.13: „Verpacken beginnen“ für die ganze Sendung (Recht Mitarbeiter) */
        packStart() {
            return this.canWork && this.item.status !== 'blocked' && !!this.groupActions?.includes('start');
        },
        /** Positionen der Sendung, die noch nicht begonnen sind (für den Tooltip) */
        collectOpen() {
            const c = this.item.collect;
            return c ? Math.max(c.total - (c.started || 0), 1) : 1;
        },
        /** Sendung kann raus: „Versand fertig“ bzw. „Abholbereit“ als Hauptknopf (Recht Mitarbeiter) */
        shippingReady() {
            if (!this.canWork || this.item.status === 'blocked') {
                return false;
            }
            if (this.groupActions) {
                return this.groupActions.includes('finish') || this.groupActions.includes('pickupReady');
            }
            return this.item.collect?.status === 'ready' && !this.shippingHeld;
        },
        /** Versand-Ansicht: an jedem offenen Schritt der Sammelstation mit Sendungsgruppe (auch nur zum Ansehen) */
        openShipping() {
            return !!this.item.collect && this.item.status !== 'done';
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
            if (this.packStart) {
                list.push({
                    key: 'pack', label: this.$tc('ld-opus.shipping.card.start'), icon: 'regular-box', main: true,
                    tooltip: this.$tc('ld-opus.shipping.card.startHelp', this.collectOpen, { n: this.collectOpen }),
                });
            } else if (this.shippingReady) {
                list.push({
                    key: 'ship', main: true,
                    label: this.$tc(this.item.collect.pickup ? 'ld-opus.shipping.card.finishPickup' : 'ld-opus.shipping.card.finish'),
                    icon: this.item.collect.pickup ? 'regular-checkmark-s' : 'regular-truck',
                });
            }
            const hasMain = list.length > 0;
            if (has('start')) {
                list.push({ key: 'start', label: this.$tc('ld-opus.actions.start'), icon: 'regular-play', main: !hasMain });
            }
            if (has('finish')) {
                list.push({ key: 'finish', label: this.$tc('ld-opus.actions.finish'), icon: 'regular-checkmark-s', main: !hasMain && !has('start') });
            }
            if (has('unblock')) {
                list.push({ key: 'unblock', label: this.$tc('ld-opus.actions.unblock'), icon: 'regular-play', main: !hasMain });
            }
            if (has('block')) {
                list.push({ key: 'problem', reason: false });
            }
            if (has('reroute')) {
                list.push({ key: 'reroute', reason: false });
            }
            return list;
        },
        /** „Sendung öffnen“ (nur ansehen), solange die Sendung nicht als Hauptschritt raus kann */
        showShippingLink() {
            return this.openShipping && !(this.shippingReady && !this.packStart);
        },
        actions() {
            // Stationsansicht: nur Aktionen für Mitarbeiter (start, finish, block, unblock, 0.8 reroute); skip/move nur in der Akte
            return permittedActions(this.item.allowedActions, { canWork: this.canWork })
                .filter((a) => ['start', 'finish', 'block', 'unblock', 'reroute'].includes(a))
                .filter((a) => !(a === 'start' && this.packStart));
        },
    },

    methods: {
        formatDate,
        formatDateTime,
        since(value) {
            return formatSince(value, this.$tc.bind(this));
        },

        onAction({ key }) {
            const events = { start: 'start', finish: 'finish', unblock: 'unblock', problem: 'block', reroute: 'reroute', pack: 'pack-start' };
            if (key === 'ship') {
                this.$emit('shipping', { item: this.item, finish: true });
            } else if (events[key]) {
                this.$emit(events[key], this.item);
            }
        },
    },
};
