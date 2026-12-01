import opusApi, { apiError } from '../../service/opus-api';
import { JOB_DESIGN, STEP_DESIGN, URGENCY_DESIGN } from '../../constants';
import { formatDate, formatTime } from '../../format';

const { Mixin } = Shopware;

/**
 * Job-Akte (GET job/{id}): Kopfkarte, Konfiguration der Position, Schritte mit Herkunft (Route/Regel/Hand),
 * Start/Fertig am aktuellen Schritt, Protokoll. Schritte von Hand ändern kommt mit Admin-API 0.2.
 */
export default {
    template: `
<section class="lu-job-file">
    <mt-loader v-if="!job && isLoading" />

    <template v-if="job">
        <header class="lu-header lu-job-file__header">
            <span class="lu-header__icon"><mt-icon name="regular-printer" size="24px" /></span>
            <div class="lu-header__main">
                <h1 class="lu-header__title">
                    {{ job.jobNumber }}
                    <lu-status :state="jobDesign" :label="$tc('ld-opus.jobStatus.' + job.status)" />
                    <lu-status v-if="urgencyState" :state="urgencyState" :label="$tc('ld-opus.urgency.' + job.urgency)" />
                    <lu-chip v-if="job.express" color="c2" icon="regular-exclamation-triangle" :label="$tc('ld-opus.job.express')" />
                </h1>
                <p class="lu-job-file__label">
                    {{ job.lineItem.label }}
                </p>
                <p class="lu-header__meta">
                    <a v-if="job.order.adminUrl" :href="job.order.adminUrl">{{ $tc('ld-opus.job.order', 0, { number: job.order.orderNumber }) }}</a>
                    <span v-else>{{ $tc('ld-opus.job.order', 0, { number: job.order.orderNumber }) }}</span>
                    · {{ customerName }}
                    · {{ $tc('ld-opus.job.dueDate') }} {{ formatDate(job.dueDate) }}
                    <template v-if="job.currentStation"> · {{ $tc('ld-opus.station.nowAt', 0, { station: job.currentStation.name }) }}</template>
                </p>
            </div>
        </header>

        <div class="lu-job-file__grid">
            <mt-card :title="$tc('ld-opus.job.stepsTitle')" position-identifier="lu-job-file-steps">
                <ol class="lu-job-file__steps">
                    <li
                        v-for="step in job.steps"
                        :key="step.id"
                        class="lu-job-file__step"
                        :class="{ 'is--current': step.id === job.currentStepId, 'is--off': step.status === 'skipped' }"
                    >
                        <span class="lu-job-file__pos">{{ step.position }}</span>
                        <div class="lu-job-file__step-main">
                            <div class="lu-job-file__step-head">
                                <strong>{{ step.station.name }}</strong>
                                <lu-status :state="stepDesign(step)" :label="stepLabel(step)" />
                                <lu-chip
                                    v-if="step.origin.type !== 'route'"
                                    color="c1"
                                    :icon="step.origin.type === 'rule' ? 'regular-sliders-v' : 'regular-user'"
                                    :label="step.origin.type === 'rule' ? step.origin.ruleName : $tc('ld-opus.job.originManual')"
                                    :title="$tc('ld-opus.job.origin.' + step.origin.type)"
                                />
                            </div>
                            <div class="lu-muted lu-job-file__step-times">
                                <template v-if="step.startedAt">{{ $tc('ld-opus.station.startedBy', 0, { name: step.startedBy?.name || '–', time: formatTime(step.startedAt) }) }}</template>
                                <template v-if="step.finishedAt"> · {{ $tc('ld-opus.station.finishedBy', 0, { name: step.finishedBy?.name || '–', time: formatTime(step.finishedAt) }) }}</template>
                                <template v-if="!step.startedAt && step.waitingSince">{{ $tc('ld-opus.job.readySince', 0, { time: formatTime(step.waitingSince) }) }}</template>
                            </div>
                            <p v-if="step.status === 'blocked'" class="lu-job-file__blocked">
                                <mt-icon name="regular-ban" size="12px" />
                                <span>{{ step.blockReason || $tc('ld-opus.station.blockedNoReason') }}</span>
                            </p>
                            <p v-if="step.note" class="lu-job-file__note">{{ step.note }}</p>
                            <div v-if="actions(step).length" class="lu-job-file__actions">
                                <mt-button v-if="actions(step).includes('start')" variant="primary" size="large" :disabled="busy" @click="start(step)">
                                    <mt-icon name="regular-play" size="16px" /> {{ $tc('ld-opus.actions.start') }}
                                </mt-button>
                                <mt-button
                                    v-if="actions(step).includes('finish')"
                                    :variant="actions(step).includes('start') ? 'secondary' : 'primary'"
                                    size="large"
                                    :disabled="busy"
                                    @click="finishing = step"
                                >
                                    <mt-icon name="regular-checkmark-s" size="16px" /> {{ $tc('ld-opus.actions.finish') }}
                                </mt-button>
                            </div>
                        </div>
                    </li>
                </ol>
            </mt-card>

            <div class="lu-job-file__side">
                <mt-card :title="$tc('ld-opus.job.configurationTitle')" position-identifier="lu-job-file-config">
                    <dl class="lu-job-file__facts">
                        <template v-if="job.lineItem.calculation">
                            <dt>{{ $tc('ld-opus.job.calculation') }}</dt><dd>{{ job.lineItem.calculation.label }}</dd>
                        </template>
                        <template v-if="job.lineItem.material">
                            <dt>{{ $tc('ld-opus.job.material') }}</dt><dd>{{ job.lineItem.material.label }}</dd>
                        </template>
                        <template v-if="job.lineItem.format">
                            <dt>{{ $tc('ld-opus.job.format') }}</dt><dd class="lu-num-inline">{{ job.lineItem.format.widthMm }} × {{ job.lineItem.format.heightMm }} mm</dd>
                        </template>
                        <dt>{{ $tc('ld-opus.job.quantity') }}</dt><dd class="lu-num-inline">{{ job.lineItem.quantity }}</dd>
                        <template v-if="job.lineItem.motifs">
                            <dt>{{ $tc('ld-opus.job.motifs') }}</dt><dd class="lu-num-inline">{{ job.lineItem.motifs }}</dd>
                        </template>
                        <template v-for="option in job.lineItem.options" :key="option.group">
                            <dt>{{ option.groupLabel }}</dt><dd>{{ option.valueLabel }}</dd>
                        </template>
                    </dl>
                </mt-card>

                <mt-card :title="$tc('ld-opus.job.logTitle')" position-identifier="lu-job-file-log">
                    <ul class="lu-job-file__log">
                        <li v-for="(entry, index) in job.log" :key="index">
                            <div>
                                <strong>{{ logLabel(entry) }}</strong>
                                <template v-if="entry.stationName"> · {{ entry.stationName }}</template>
                            </div>
                            <div class="lu-muted">{{ entry.actor.name }} · {{ formatTime(entry.createdAt) }}</div>
                            <div v-if="entry.reason" class="lu-job-file__reason">{{ entry.reason }}</div>
                        </li>
                    </ul>
                </mt-card>
            </div>
        </div>
    </template>

    <mt-empty-state
        v-if="!job && !isLoading"
        :headline="$tc('ld-opus.job.notFoundTitle')"
        :description="$tc('ld-opus.job.notFoundText')"
        icon="regular-search"
    />

    <lu-finish-modal
        v-if="finishing"
        :job-number="job.jobNumber"
        :station-name="finishing.station.name"
        :next-station="nextOf(finishing)"
        :busy="busy"
        @close="finishing = null"
        @confirm="finish"
    />
</section>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['loaded'],

    props: {
        jobId: { type: String, required: true },
        canWork: { type: Boolean, default: false },
    },

    data() {
        return { job: null, isLoading: false, busy: false, finishing: null };
    },

    computed: {
        jobDesign() {
            return JOB_DESIGN[this.job.status] || 'off';
        },
        urgencyState() {
            return URGENCY_DESIGN[this.job.urgency] || null;
        },
        customerName() {
            return this.job.customer.company ? `${this.job.customer.company} (${this.job.customer.name})` : this.job.customer.name;
        },
    },

    watch: {
        jobId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        formatDate,
        formatTime,

        async load() {
            this.isLoading = true;
            try {
                this.setJob(await opusApi.job(this.jobId));
            } catch (error) {
                this.job = null;
                const { status, detail } = apiError(error);
                if (status !== 404) {
                    this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.load') });
                }
            } finally {
                this.isLoading = false;
            }
        },

        setJob(job) {
            this.job = job;
            this.$emit('loaded', job);
        },

        actions(step) {
            return this.canWork ? (step.allowedActions || []) : [];
        },

        stepDesign(step) {
            if (step.status === 'waiting' && step.ready) {
                return 'warn';
            }
            return STEP_DESIGN[step.status] || 'off';
        },

        stepLabel(step) {
            if (step.status === 'waiting') {
                return this.$tc(step.ready ? 'ld-opus.stepStatus.ready' : 'ld-opus.stepStatus.waiting');
            }
            return this.$tc(`ld-opus.stepStatus.${step.status}`);
        },

        logLabel(entry) {
            const key = `ld-opus.log.${entry.action}`;
            const text = this.$tc(key);
            return text === key ? entry.action : text;
        },

        nextOf(step) {
            const index = this.job.steps.indexOf(step);
            return this.job.steps.slice(index + 1).find((s) => s.status !== 'skipped')?.station || null;
        },

        async start(step) {
            this.busy = true;
            try {
                this.setJob(await opusApi.start(step.id, step.status));
            } catch (error) {
                this.handleError(error);
            } finally {
                this.busy = false;
            }
        },

        async finish(note) {
            const step = this.finishing;
            this.busy = true;
            try {
                this.setJob(await opusApi.finish(step.id, step.status, note));
                this.finishing = null;
            } catch (error) {
                this.finishing = null;
                this.handleError(error);
            } finally {
                this.busy = false;
            }
        },

        handleError(error) {
            const { status, detail, meta } = apiError(error);
            if (status === 409) {
                this.createNotificationWarning({ message: detail || this.$tc('ld-opus.errors.conflict') });
                if (meta?.job) {
                    this.setJob(meta.job);
                    return;
                }
                this.load();
                return;
            }
            this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
        },
    },
};
