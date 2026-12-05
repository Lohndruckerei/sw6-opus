import { GROUP_DESIGN, carrierColor } from '../../constants';
import { formatDate, formatTime } from '../../format';

/**
 * 0.12 (N6a): Karte einer Sendungsgruppe in der Versand-Ansicht (admin-shipping.schema.json#/$defs/shipmentGroup).
 * Kopf mit Status („sammelt 2 von 3“, „vollständig“, „versendet“/„abholbereit“), Termin, Ziel (Adresse, Versandart),
 * darunter die Jobs: im Versand, fehlt noch (Station), angehalten (Grund), storniert. Aktionen nur, wenn die Gruppe sie
 * erlaubt (allowedActions, vom Server nach Status, Abholung und Rechten gefiltert) und der Benutzer das Recht hat.
 * Ist die Gruppe vollständig, aber ein Versand-Schritt angehalten, fehlt „Versand fertig“; die Karte sagt dann, warum.
 */
export default {
    template: `
<article class="lu-shipment" :class="'is--' + group.status" :aria-label="group.label">
    <header class="lu-shipment__head">
        <span class="lu-sicon"><mt-icon :name="group.pickup ? 'regular-user' : 'regular-truck'" size="16px" /></span>
        <h2 class="lu-shipment__title">{{ group.label }}</h2>
        <lu-status :state="design" :label="statusLabel" />
        <lu-chip v-if="group.origin === 'manual'" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.origin.manual')"
            :title="$tc('ld-opus.shipping.origin.manualHelp')" />
        <lu-chip v-else-if="group.origin === 'release'" color="c3" icon="regular-forward" :label="$tc('ld-opus.shipping.origin.release')"
            :title="$tc('ld-opus.shipping.origin.releaseHelp')" />
        <span class="lu-shipment__due" :title="$tc('ld-opus.shipping.dueHelp')">
            <mt-icon name="regular-calendar" size="12px" />
            {{ group.dueDate ? formatDate(group.dueDate) : $tc('ld-opus.shipping.noDue') }}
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
            <mt-icon name="regular-map-marker" size="12px" /> <span class="lu-muted">{{ $tc('ld-opus.shipping.noAddress') }}</span>
        </template>
        <lu-chip v-if="group.shippingMethod" :color="carrierColor(group.shippingMethod.name)" icon="regular-truck" :label="group.shippingMethod.name"
            :title="$tc('ld-opus.shipping.methodHelp')" />
    </p>

    <ul class="lu-shipment__jobs">
        <li v-for="job in group.jobs" :key="job.jobId" class="lu-shipment__job" :class="'is--' + jobState(job)">
            <lu-status :state="jobDesign(job)" :label="jobLabel(job)" />
            <a href="#" class="lu-shipment__job-number" @click.prevent="$emit('open-job', job.jobId)">{{ job.jobNumber }}</a>
            <span class="lu-shipment__job-label">{{ job.lineItemLabel }}</span>
            <span class="lu-muted lu-shipment__job-where">{{ jobWhere(job) }}</span>
        </li>
    </ul>

    <p v-if="group.release" class="lu-shipment__release">
        <mt-icon name="regular-forward" size="12px" />
        <span>
            {{ $tc('ld-opus.shipping.releasedBy', 0, { reason: group.release.reason, name: group.release.by?.name || '–', time: formatTime(group.release.at) }) }}
        </span>
    </p>

    <div v-if="group.status === 'done'" class="lu-shipment__done">
        <p>
            <mt-icon name="regular-checkmark-s" size="12px" />
            {{ $tc(group.pickup ? 'ld-opus.shipping.donePickupBy' : 'ld-opus.shipping.doneBy', 0, { name: group.finishedBy?.name || '–', time: formatTime(group.finishedAt) }) }}
        </p>
        <p v-if="!group.pickup">
            <strong>{{ $tc('ld-opus.shipping.trackingTitle') }}:</strong>
            <template v-if="group.trackingCodes.length">
                <code v-for="code in group.trackingCodes" :key="code" class="lu-shipment__code">{{ code }}</code>
            </template>
            <span v-else class="lu-muted">{{ $tc('ld-opus.shipping.trackingNone') }}</span>
        </p>
        <p v-if="!group.pickup" class="lu-muted">
            {{ $tc(group.notifyCustomer ? 'ld-opus.shipping.notified' : 'ld-opus.shipping.notNotified') }}
            · {{ $tc(group.vecturaShipmentId ? 'ld-opus.shipping.reported' : 'ld-opus.shipping.notReported') }}
        </p>
    </div>

    <p v-if="heldBack" class="lu-shipment__held">
        <mt-icon name="regular-ban" size="12px" />
        <span>{{ $tc('ld-opus.shipping.heldBack') }}</span>
    </p>
    <p v-else-if="group.status === 'collecting' && missing.length" class="lu-muted lu-shipment__hint">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ $tc('ld-opus.shipping.collectingHint', missing.length, { n: missing.length }) }}</span>
    </p>

    <footer v-if="actions.length" class="lu-shipment__actions">
        <mt-button v-if="actions.includes('finish')" variant="primary" size="large" :disabled="busy" @click="$emit('action', { action: 'finish', group })">
            <mt-icon name="regular-truck" size="16px" /> {{ $tc('ld-opus.shipping.finishButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('pickupReady')" variant="primary" size="large" :disabled="busy" @click="$emit('action', { action: 'pickupReady', group })">
            <mt-icon name="regular-checkmark-s" size="16px" /> {{ $tc('ld-opus.shipping.pickupButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('move')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'move', group })">
            <mt-icon name="regular-exchange-s" size="14px" /> {{ $tc('ld-opus.shipping.moveButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('release')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'release', group })">
            <mt-icon name="regular-forward" size="14px" /> {{ $tc('ld-opus.shipping.releaseButton') }}
        </mt-button>
    </footer>
</article>`,

    emits: ['action', 'open-job'],

    props: {
        group: { type: Object, required: true },
        canWork: { type: Boolean, default: false },
        canPlan: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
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
        /** offene Jobs, die noch nicht an „Versand“ sind (ohne stornierte) */
        missing() {
            return this.group.jobs.filter((j) => j.jobStatus !== 'cancelled' && !j.arrived);
        },
        /** Gruppe vollständig, aber ein Versand-Schritt angehalten: „Versand fertig“ fehlt in allowedActions (Vertrag 0.12). */
        heldBack() {
            return this.group.status === 'ready' && this.group.jobs.some((j) => j.jobStatus !== 'cancelled' && j.arrived && j.blocked);
        },
        addressLine() {
            const a = this.group.address;
            return [a.company, a.name, a.street, `${a.zipcode} ${a.city}`, a.countryIso].filter(Boolean).join(', ');
        },
        /** Aktionen der Gruppe nach Recht: move Mitarbeiter oder Planer, release nur Planer, finish/pickupReady Mitarbeiter. */
        actions() {
            const allowed = {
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
        formatTime,
        carrierColor,

        jobState(job) {
            if (job.jobStatus === 'cancelled') {
                return 'cancelled';
            }
            if (job.blocked) {
                return 'blocked';
            }
            if (this.group.status === 'done') {
                return 'done';
            }
            return job.arrived ? 'arrived' : 'missing';
        },

        jobDesign(job) {
            return { cancelled: 'off', blocked: 'err', done: 'ok', arrived: 'ok', missing: 'warn' }[this.jobState(job)];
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
            return this.$tc('ld-opus.shipping.job.quantity', job.quantity, { n: job.quantity });
        },
    },
};
