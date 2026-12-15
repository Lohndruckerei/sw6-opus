import { GROUP_DESIGN, carrierColor } from '../../constants';
import { formatDate, formatDateTime } from '../../../../ld-admin-design/format';

/**
 * 0.12 (N6a): Karte einer Sendungsgruppe in der Versand-Ansicht (admin-shipping.schema.json#/$defs/shipmentGroup).
 * Kopf mit Status („sammelt 2 von 3“, „vollständig“, „versendet“/„abholbereit“), Termin, Ziel (Adresse, Versandart),
 * darunter die Jobs: im Versand, fehlt noch (Station), angehalten (Grund), storniert. Aktionen nur, wenn die Gruppe sie
 * erlaubt (allowedActions, vom Server nach Status, Abholung und Rechten gefiltert) und der Benutzer das Recht hat.
 * Ist die Gruppe vollständig, aber ein Schritt angehalten, fehlt „Versand fertig“; die Karte sagt dann, warum.
 * 0.13 (N6c): „Verpacken beginnen“ (start, ein Klick für die ganze Sendung), „wird verpackt“ je Position (started),
 * Mengen je Position („300 von 500 Stück · 200 schon versendet“), Kennzeichen „Teilsendung“ (origin partial, mit der
 * Sendung, aus der der Rest stammt) und je Position „Problem melden“/„Weiter“ (groupJob.allowedActions block/unblock).
 * 0.17 (R-OD-1 a): unter den Jobs die Druckpositionen derselben Bestellung, die noch keinen Job haben
 * (shipmentGroup.pendingPositions, „fehlt noch · noch kein Job“). Sie zählen in total, nie in arrived. Hängt so eine
 * Position, ist „Trotzdem freigeben“ (Planer) der Ausweg; die Karte sagt das im Hinweis.
 */
export default {
    template: `
<article class="lu-shipment" :class="'is--' + group.status" :aria-label="group.label">
    <header class="lu-shipment__head">
        <span class="ldd-sicon"><mt-icon :name="group.pickup ? 'regular-user' : 'regular-truck'" size="16px" /></span>
        <h2 class="lu-shipment__title">{{ group.label }}</h2>
        <ldd-status :state="design" :label="statusLabel" />
        <ldd-chip v-if="group.origin === 'manual'" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.origin.manual')"
            :title="$tc('ld-opus.shipping.origin.manualHelp')" />
        <ldd-chip v-else-if="group.origin === 'release'" color="c3" icon="regular-forward" :label="$tc('ld-opus.shipping.origin.release')"
            :title="$tc('ld-opus.shipping.origin.releaseHelp')" />
        <ldd-chip v-else-if="group.origin === 'complaint'" color="c2" icon="regular-exclamation-circle" :label="$tc('ld-opus.shipping.origin.complaint')"
            :title="$tc('ld-opus.shipping.origin.complaintHelp')" />
        <ldd-chip v-else-if="group.origin === 'partial'" color="c3" icon="regular-boxes" :label="$tc('ld-opus.shipping.origin.partial')"
            :title="fromLabel ? $tc('ld-opus.shipping.origin.partialHelpFrom', 0, { label: fromLabel }) : $tc('ld-opus.shipping.origin.partialHelp')" />
        <span class="lu-shipment__due" :title="$tc('ld-opus.shipping.dueHelp')">
            <mt-icon name="regular-calendar" size="12px" />
            {{ group.dueDate ? formatDate(group.dueDate, { weekday: true, year: false }) : $tc('ld-opus.shipping.noDue') }}
        </span>
    </header>

    <p class="lu-shipment__target">
        <template v-if="group.pickup">
            <mt-icon name="regular-user" size="12px" /> {{ $tc('ld-opus.shipping.pickupTarget') }}
        </template>
        <template v-else-if="group.address">
            <mt-icon name="regular-map-marker" size="12px" />
            <span>{{ addressLine }}</span>
        </template>
        <template v-else>
            <mt-icon name="regular-map-marker" size="12px" /> <span class="ldd-muted">{{ $tc('ld-opus.shipping.noAddress') }}</span>
        </template>
        <ldd-chip v-if="group.shippingMethod" :color="carrierColor(group.shippingMethod.name)" icon="regular-truck" :label="group.shippingMethod.name"
            :title="$tc('ld-opus.shipping.methodHelp')" />
    </p>

    <ul class="lu-shipment__jobs">
        <li v-for="job in group.jobs" :key="job.jobId" class="lu-shipment__job" :class="'is--' + jobState(job)">
            <ldd-status :state="jobDesign(job)" :label="jobLabel(job)" />
            <a href="#" class="lu-shipment__job-number" @click.prevent="$emit('open-job', job.jobId)">{{ job.jobNumber }}</a>
            <lu-job-kind-chip :kind="job.kind || null" :job-number="job.jobNumber" />
            <span class="lu-shipment__job-label">{{ job.lineItemLabel }}</span>
            <span class="ldd-muted lu-shipment__job-where">{{ jobWhere(job) }}</span>
            <span v-if="jobActions(job).length" class="lu-shipment__job-actions">
                <mt-button v-if="jobActions(job).includes('unblock')" variant="secondary" size="small" :disabled="busy"
                    @click="$emit('job-action', { action: 'unblock', job, group })">
                    <mt-icon name="regular-play" size="14px" /> {{ $tc('ld-opus.actions.unblock') }}
                </mt-button>
                <mt-button v-if="jobActions(job).includes('block')" variant="secondary" size="small" :disabled="busy"
                    @click="$emit('job-action', { action: 'block', job, group })">
                    <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ $tc('ld-opus.actions.block') }}
                </mt-button>
            </span>
        </li>
        <li v-for="pos in pendingPositions" :key="'pending-' + pos.lineItemId" class="lu-shipment__job is--pending"
            :title="$tc('ld-opus.shipping.pending.help')">
            <ldd-status state="warn" :label="$tc('ld-opus.shipping.job.missing')" />
            <span class="lu-shipment__job-number">{{ pos.positionNumber }}</span>
            <span class="lu-shipment__job-label">{{ pos.lineItemLabel }}</span>
            <span class="ldd-muted lu-shipment__job-where">
                {{ $tc('ld-opus.shipping.pending.where') }} · {{ $tc('ld-opus.shipping.job.quantity', pos.quantity, { n: pos.quantity }) }}
            </span>
        </li>
    </ul>

    <p v-if="group.release" class="lu-shipment__release">
        <mt-icon name="regular-forward" size="12px" />
        <span>
            {{ $tc('ld-opus.shipping.releasedBy', 0, { reason: group.release.reason, name: group.release.by?.name || '–', time: formatDateTime(group.release.at, { short: true }) }) }}
        </span>
    </p>

    <div v-if="group.status === 'done'" class="lu-shipment__done">
        <p>
            <mt-icon name="regular-checkmark-s" size="12px" />
            {{ $tc(group.pickup ? 'ld-opus.shipping.donePickupBy' : 'ld-opus.shipping.doneBy', 0, { name: group.finishedBy?.name || '–', time: formatDateTime(group.finishedAt, { short: true }) }) }}
        </p>
        <p v-if="!group.pickup">
            <strong>{{ $tc('ld-opus.shipping.trackingTitle') }}:</strong>
            <template v-if="group.trackingCodes.length">
                <code v-for="code in group.trackingCodes" :key="code" class="lu-shipment__code">{{ code }}</code>
            </template>
            <span v-else class="ldd-muted">{{ $tc('ld-opus.shipping.trackingNone') }}</span>
        </p>
        <p v-if="!group.pickup" class="ldd-muted">
            {{ $tc(group.notifyCustomer ? 'ld-opus.shipping.notified' : 'ld-opus.shipping.notNotified') }}
            · {{ $tc(group.vecturaShipmentId ? 'ld-opus.shipping.reported' : 'ld-opus.shipping.notReported') }}
        </p>
    </div>

    <p v-if="heldBack" class="lu-shipment__held">
        <mt-icon name="regular-ban" size="12px" />
        <span>{{ $tc(group.pickup ? 'ld-opus.shipping.heldBackPickup' : 'ld-opus.shipping.heldBack') }}</span>
    </p>
    <p v-else-if="group.status === 'collecting' && missingCount" class="ldd-muted lu-shipment__hint">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ $tc('ld-opus.shipping.collectingHint', missingCount, { n: missingCount }) }}</span>
    </p>
    <p v-if="group.status === 'collecting' && pendingPositions.length" class="lu-shipment__hint lu-shipment__pending">
        <mt-icon name="regular-clock" size="12px" />
        <span>
            {{ $tc('ld-opus.shipping.pending.hint', pendingPositions.length, { n: pendingPositions.length }) }}
            {{ $tc('ld-opus.shipping.pending.releaseHint') }}
        </span>
    </p>

    <footer v-if="actions.length" class="lu-shipment__actions">
        <mt-button v-if="actions.includes('start')" variant="primary" size="large" :disabled="busy" @click="$emit('action', { action: 'start', group })"
            :title="$tc('ld-opus.shipping.startHelp')">
            <mt-icon name="regular-box" size="16px" /> {{ $tc('ld-opus.shipping.startButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('finish')" :variant="actions.includes('start') ? 'secondary' : 'primary'" size="large" :disabled="busy" @click="$emit('action', { action: 'finish', group })">
            <mt-icon name="regular-truck" size="16px" /> {{ $tc('ld-opus.shipping.finishButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('pickupReady')" :variant="actions.includes('start') ? 'secondary' : 'primary'" size="large" :disabled="busy" @click="$emit('action', { action: 'pickupReady', group })">
            <mt-icon name="regular-checkmark-s" size="16px" /> {{ $tc('ld-opus.shipping.pickupButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('move')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'move', group })">
            <mt-icon name="regular-exchange-s" size="14px" /> {{ $tc('ld-opus.shipping.moveButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('release')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'release', group })"
            :title="$tc('ld-opus.shipping.releaseHelp')">
            <mt-icon name="regular-forward" size="14px" /> {{ $tc('ld-opus.shipping.releaseButton') }}
        </mt-button>
    </footer>
</article>`,

    emits: ['action', 'open-job', 'job-action'],

    props: {
        group: { type: Object, required: true },
        canWork: { type: Boolean, default: false },
        canPlan: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
        /** 0.13: alle Gruppen der Bestellung – für „Teilsendung aus Sendung 2“ (fromGroupId) */
        groups: { type: Array, default: () => [] },
    },

    computed: {
        design() {
            if (this.group.status === 'ready' && this.heldBack) {
                return 'err';
            }
            return GROUP_DESIGN[this.group.status] || 'off';
        },
        statusLabel() {
            const g = this.group;
            if (g.status === 'collecting') {
                return this.$tc('ld-opus.shipping.status.collecting', 0, { arrived: g.arrived, total: g.total });
            }
            if (g.status === 'done') {
                return this.$tc(g.pickup ? 'ld-opus.shipping.status.donePickup' : 'ld-opus.shipping.status.done');
            }
            return this.$tc(this.heldBack ? 'ld-opus.shipping.status.readyHeld' : 'ld-opus.shipping.status.ready');
        },
        /** 0.13: Sendung, mit der die erste Teilmenge ging */
        fromLabel() {
            const from = this.group.fromGroupId && this.groups.find((g) => g.id === this.group.fromGroupId);
            return from ? from.label : null;
        },
        /** offene Jobs, die noch nicht an der Sammelstation sind (ohne stornierte) */
        missing() {
            return this.group.jobs.filter((j) => j.jobStatus !== 'cancelled' && !j.arrived);
        },
        /** 0.17: Druckpositionen ohne Job, auf die die Sendung wartet (fehlt vor 0.17, leer bei done) */
        pendingPositions() {
            return this.group.status === 'done' ? [] : (this.group.pendingPositions || []);
        },
        /** fehlende Jobs plus Druckpositionen ohne Job (für „geht erst raus, wenn … hier sind“) */
        missingCount() {
            return this.missing.length + this.pendingPositions.length;
        },
        /** Gruppe vollständig, aber ein Schritt angehalten: „Versand fertig“ fehlt in allowedActions (Vertrag 0.12). */
        heldBack() {
            return this.group.status === 'ready' && this.group.jobs.some((j) => j.jobStatus !== 'cancelled' && j.arrived && j.blocked);
        },
        addressLine() {
            const a = this.group.address;
            return [a.company, a.name, a.street, `${a.zipcode} ${a.city}`, a.countryIso].filter(Boolean).join(', ');
        },
        /** Aktionen der Gruppe nach Recht: move Mitarbeiter oder Planer, release nur Planer, start/finish/pickupReady Mitarbeiter. */
        actions() {
            const allowed = {
                start: this.canWork,
                move: this.canWork || this.canPlan,
                release: this.canPlan,
                finish: this.canWork,
                pickupReady: this.canWork,
            };
            return (this.group.allowedActions || []).filter((a) => allowed[a]);
        },
    },

    methods: {
        formatDate,
        formatDateTime,
        carrierColor,

        /** 0.13: „Problem melden“/„Weiter“ je Position (Schritt an der Sammelstation), nur mit Recht Mitarbeiter */
        jobActions(job) {
            if (!this.canWork || this.group.status === 'done') {
                return [];
            }
            return (job.allowedActions || []).filter((a) => a === 'block' || a === 'unblock');
        },

        jobState(job) {
            if (job.jobStatus === 'cancelled') {
                return 'cancelled';
            }
            // fertige Sendung: ihr Teil ist raus – ein Halt gehört dann zum Rest in einer anderen Sendung (0.13)
            if (this.group.status === 'done') {
                return 'done';
            }
            if (job.blocked) {
                return 'blocked';
            }
            if (job.arrived && job.started) {
                return 'started';
            }
            return job.arrived ? 'arrived' : 'missing';
        },

        jobDesign(job) {
            return { cancelled: 'off', blocked: 'err', done: 'ok', started: 'ok', arrived: 'ok', missing: 'warn' }[this.jobState(job)];
        },

        jobLabel(job) {
            const state = this.jobState(job);
            if (state === 'done') {
                return this.$tc(this.group.pickup ? 'ld-opus.shipping.job.donePickup' : 'ld-opus.shipping.job.done');
            }
            return this.$tc(`ld-opus.shipping.job.${state}`);
        },

        /** „fehlt noch · an Laminieren“, „angehalten · Material fehlt …“, sonst Stückzahl */
        jobWhere(job) {
            const state = this.jobState(job);
            if (state === 'blocked') {
                const where = job.currentStation ? `${job.currentStation.name}: ` : '';
                return where + job.blocked.reason;
            }
            if (state === 'missing') {
                return job.currentStation
                    ? this.$tc('ld-opus.station.nowAt', 0, { station: job.currentStation.name })
                    : this.$tc('ld-opus.shipping.job.notStarted');
            }
            return this.quantityText(job);
        },

        /**
         * 0.13: „500 Stück“ ohne Teilmengen; sonst „300 von 500 Stück“ (Menge in dieser Sendung) und, wenn schon etwas
         * mit anderen Sendungen ging, „· 200 schon versendet“ bzw. „· 200 schon abholbereit“.
         */
        quantityText(job) {
            const inGroup = job.groupQuantity ?? job.quantity;
            const shipped = job.shippedQuantity || 0;
            let text = inGroup === job.quantity
                ? this.$tc('ld-opus.shipping.job.quantity', job.quantity, { n: job.quantity })
                : this.$tc('ld-opus.shipping.job.quantityOf', inGroup, { n: inGroup, total: job.quantity });
            if (shipped) {
                text += ' · ' + this.$tc(this.group.pickup ? 'ld-opus.shipping.job.shippedPickup' : 'ld-opus.shipping.job.shipped', shipped, { n: shipped });
            }
            return text;
        },
    },
};
