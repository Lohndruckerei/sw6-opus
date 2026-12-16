import opusApi, { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

const STATUS_DESIGN = { open: 'ok', closed: 'off', dissolved: 'off' };

/**
 * 0.21 (E7): Sammelform mit allen Positionen (Jobnummer, Bezeichnung, Menge, Format, Flächenanteil, wo sie gerade steht).
 * In der Stationsansicht (station-id gesetzt) mit „Alle starten“ / „Alle fertig“ für die Mitglieder an dieser Maschine;
 * in der Akte (job-id gesetzt) mit „Aus Sammelform lösen“. „Sammelform auflösen“ an beiden Stellen. Jede Aktion geht an
 * alle betroffenen Jobs, jeder Job behält Status, Menge und Protokoll.
 */
export default {
    template: `
<div class="lu-gang-card" :class="{ 'is--off': gang.status !== 'open' }">
    <div class="lu-gang-card__head">
        <mt-icon name="regular-layer-group" size="16px" />
        <strong>{{ $tc('ld-opus.gang.title', 0, { number: gang.number }) }}</strong>
        <span v-if="gang.orders && gang.orders.length > 1" class="ldd-muted">
            {{ $tc('ld-opus.gang.withOrders', 0, { orders: otherOrders }) }}
        </span>
        <ldd-status :state="statusDesign" :label="$tc('ld-opus.gang.status.' + gang.status)" />
        <span class="ldd-muted">
            {{ $tc('ld-opus.gang.material') }}: {{ gang.material ? gang.material.label : $tc('ld-opus.gang.unknown') }} ·
            {{ $tc('ld-opus.gang.laminate') }}: {{ gang.laminate ? gang.laminate.label : $tc('ld-opus.gang.unknown') }}
        </span>
        <span class="lu-gang-card__spacer"></span>
        <template v-if="canWork && here">
            <mt-button
                v-if="here.allowedActions.includes('gangStart')"
                variant="secondary"
                size="small"
                :disabled="busy"
                :title="$tc('ld-opus.gang.startHelp')"
                @click="run('start', {})"
            >
                <mt-icon name="regular-play" size="14px" />
                {{ $tc('ld-opus.gang.start', here.jobIds.length, { n: here.jobIds.length }) }}
            </mt-button>
            <mt-button
                v-if="here.allowedActions.includes('gangFinish')"
                variant="primary"
                size="small"
                :disabled="busy"
                :title="$tc('ld-opus.gang.finishHelp')"
                @click="finishing = true"
            >
                <mt-icon name="regular-checkmark-s" size="14px" />
                {{ $tc('ld-opus.gang.finish', here.jobIds.length, { n: here.jobIds.length }) }}
            </mt-button>
            <span v-if="here.blockedJobIds.length" class="lu-gang-card__blocked">
                <mt-icon name="regular-exclamation-triangle" size="12px" />
                {{ $tc('ld-opus.gang.blockedHint', here.blockedJobIds.length, { n: here.blockedJobIds.length }) }}
            </span>
        </template>
        <mt-button v-if="canWork && gang.allowedActions.includes('dissolve')" variant="secondary" size="small" :disabled="busy" @click="dissolving = true">
            {{ $tc('ld-opus.gang.dissolve') }}
        </mt-button>
    </div>
    <p class="ldd-muted lu-gang-card__text">{{ $tc('ld-opus.gang.text') }}</p>
    <table class="lu-gang-card__members">
        <thead>
            <tr>
                <th>{{ $tc('ld-opus.gang.col.job') }}</th>
                <th>{{ $tc('ld-opus.gang.col.item') }}</th>
                <th class="is--num">{{ $tc('ld-opus.gang.col.quantity') }}</th>
                <th>{{ $tc('ld-opus.gang.col.format') }}</th>
                <th class="is--num" :title="$tc('ld-opus.gang.col.shareHelp')">{{ $tc('ld-opus.gang.col.share') }}</th>
                <th>{{ $tc('ld-opus.gang.col.where') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="m in gang.members" :key="m.jobId" :class="{ 'is--off': m.leftAt, 'is--self': m.jobId === jobId }">
                <td><a href="#" @click.prevent="$emit('open-job', m.jobId)">{{ m.jobNumber }}</a></td>
                <td>{{ m.lineItem.label }}</td>
                <td class="is--num">{{ m.lineItem.quantity }}</td>
                <td>{{ m.lineItem.format ? m.lineItem.format.widthMm + ' × ' + m.lineItem.format.heightMm + ' mm' : '–' }}</td>
                <td class="is--num">{{ m.leftAt ? '–' : percent(m.share) }}</td>
                <td>
                    <template v-if="m.leftAt">{{ $tc('ld-opus.gang.left', 0, { reason: m.leftReason || '' }) }}</template>
                    <template v-else-if="m.currentStation">{{ m.currentStation.name }} · {{ $tc('ld-opus.stepStatus.' + (m.currentStepStatus === 'waiting' && m.currentStepReady ? 'ready' : m.currentStepStatus)) }}</template>
                    <template v-else>{{ $tc('ld-opus.jobStatus.' + m.jobStatus) }}</template>
                </td>
                <td>
                    <mt-button
                        v-if="canWork && !m.leftAt && gang.allowedActions.includes('leave')"
                        variant="secondary"
                        size="x-small"
                        :disabled="busy"
                        :title="$tc('ld-opus.gang.leaveHelp')"
                        @click="leaving = m"
                    >
                        {{ $tc('ld-opus.gang.leave') }}
                    </mt-button>
                </td>
            </tr>
        </tbody>
    </table>

    <div v-if="finishing">
        <lu-note-modal
            :title="$tc('ld-opus.gang.finishTitle', 0, { number: gang.number, station: here ? here.station.name : '' })"
            :text="$tc('ld-opus.gang.finishText', here ? here.jobIds.length : 0, { n: here ? here.jobIds.length : 0 })"
            :label="$tc('ld-opus.finish.noteLabel')"
            :help="$tc('ld-opus.gang.finishNoteHelp')"
            :placeholder="$tc('ld-opus.finish.notePlaceholder')"
            :button="$tc('ld-opus.gang.finish', here ? here.jobIds.length : 0, { n: here ? here.jobIds.length : 0 })"
            :busy="busy"
            @close="finishing = false"
            @confirm="run('finish', { note: $event }); finishing = false"
        />
    </div>
    <div v-if="leaving">
        <lu-note-modal
            :title="$tc('ld-opus.gang.leaveTitle', 0, { job: leaving.jobNumber, number: gang.number })"
            :text="$tc('ld-opus.gang.leaveText')"
            :label="$tc('ld-opus.gang.reasonLabel')"
            :help="$tc('ld-opus.gang.leaveReasonHelp')"
            :button="$tc('ld-opus.gang.leave')"
            :busy="busy"
            required
            @close="leaving = null"
            @confirm="run('leave', { jobId: leaving.jobId, reason: $event }); leaving = null"
        />
    </div>
    <div v-if="dissolving">
        <lu-note-modal
            :title="$tc('ld-opus.gang.dissolveTitle', 0, { number: gang.number })"
            :text="$tc('ld-opus.gang.dissolveText')"
            :label="$tc('ld-opus.gang.reasonLabel')"
            :help="$tc('ld-opus.gang.dissolveReasonHelp')"
            :button="$tc('ld-opus.gang.dissolve')"
            variant="critical"
            :busy="busy"
            required
            @close="dissolving = false"
            @confirm="run('dissolve', { reason: $event }); dissolving = false"
        />
    </div>
</div>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['changed', 'open-job'],

    props: {
        gang: { type: Object, required: true },
        /** Stationsansicht: gemeinsame Aktionen an dieser Maschine */
        stationId: { type: String, default: null },
        /** Akte: dieser Job wird hervorgehoben */
        jobId: { type: String, default: null },
        canWork: { type: Boolean, default: false },
    },

    data() {
        return { busy: false, finishing: false, leaving: null, dissolving: false };
    },

    computed: {
        /** 0.25: weitere Bestellungen neben der Leitbestellung, z. B. „mit 10050, 10061“ */
        otherOrders() {
            return (this.gang.orders || []).filter((o) => o.id !== this.gang.order.id).map((o) => o.orderNumber || '–').join(', ');
        },

        statusDesign() {
            return STATUS_DESIGN[this.gang.status] || 'off';
        },
        /** Maschine, an der gemeinsam gearbeitet wird: die der Stationsansicht, in der Akte die des Jobs */
        here() {
            const stations = this.gang.stations || [];
            if (this.stationId) {
                return stations.find((s) => s.station.id === this.stationId) || null;
            }
            return this.jobId ? stations.find((s) => s.jobIds.includes(this.jobId)) || null : null;
        },
    },

    methods: {
        percent(share) {
            return `${Math.round(Number(share) * 100)} %`;
        },

        async run(action, body) {
            this.busy = true;
            try {
                const payload = ['start', 'finish'].includes(action) ? { ...body, stationId: this.here.station.id } : body;
                const { gang } = await opusApi.gangAction(this.gang.id, action, payload, this.gang.revision);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.gang.done.' + action, 0, { number: this.gang.number }) });
                this.$emit('changed', gang);
            } catch (e) {
                const error = apiError(e);
                const fields = error.meta?.errors?.map((x) => x.message) || [];
                this.createNotificationError({ message: fields.length ? fields.join(' ') : (error.detail || this.$tc('ld-opus.gang.error')) });
                this.$emit('changed', error.meta?.gang || null);
            } finally {
                this.busy = false;
            }
        },
    },
};
