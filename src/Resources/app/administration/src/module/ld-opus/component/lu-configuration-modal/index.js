import opusApi, { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * 0.32: kleines Fenster „Konfiguration“ an der Karte: Anweisungen, alles, was gerade gilt, und alle Schritte mit Maschine und
 * Einstellungen. Nur lesend, für jeden, der die Station sehen darf.
 * `changedJob` gesetzt: Der Start wurde abgelehnt, weil die Karte einen alten Stand zeigte. Dann stehen oben der Hinweis und
 * unten der Knopf, der die Aktion mit den neuen Werten ausführt (Ereignis `retry` mit dem aktuellen Schritt).
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.configuration.title', 0, { number: jobNumber })" variant="default" @modal-close="$emit('close')">
    <mt-loader v-if="isLoading && !job" />
    <p v-if="error" class="lu-form__error" role="alert">{{ error }}</p>
    <template v-if="job">
        <mt-banner v-if="changedJob" variant="attention" :title="$tc('ld-opus.configuration.changedTitle')">
            {{ $tc(retryStep ? 'ld-opus.configuration.changedText' : 'ld-opus.configuration.changedGone') }}
        </mt-banner>
        <lu-instructions :job="job.instruction || null" :step="step ? step.instruction || null : null" />
        <lu-configuration :job="job" />
        <h4 class="lu-configuration__title">{{ $tc('ld-opus.configuration.steps') }}</h4>
        <ol class="lu-configuration__steps">
            <li v-for="s in steps" :key="s.id" :class="{ 'is--here': s.id === stepId }">
                <p>
                    <strong>{{ s.process ? s.process.label : (s.station ? s.station.name : '–') }}</strong>
                    <span v-if="s.process"> · {{ s.station ? s.station.name : $tc('ld-opus.machine.missing') }}</span>
                    <span class="ldd-muted"> · {{ $tc(s.id === stepId ? 'ld-opus.configuration.here' : 'ld-opus.stepStatus.' + s.status) }}</span>
                </p>
                <p v-for="setting in values(s)" :key="setting.key" class="lu-configuration__setting">
                    {{ setting.label }}: <strong>{{ setting.valueLabel || setting.value }}</strong>
                    <span v-if="setting.deviation" class="lu-ordered">{{ $tc('ld-opus.configuration.ordered', 0, { value: setting.deviation.orderedLabel || '–' }) }}</span>
                </p>
                <p v-if="s.id !== stepId && s.instruction" class="lu-configuration__setting">
                    <mt-icon name="regular-exclamation-circle" size="12px" /> {{ s.instruction.text }}
                </p>
            </li>
        </ol>
    </template>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="retryStep" variant="primary" size="small" @click="$emit('retry', retryStep)">{{ $tc('ld-opus.configuration.retry.' + action) }}</mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('ldd-design')],

    emits: ['close', 'retry'],

    props: {
        jobId: { type: String, required: true },
        jobNumber: { type: String, required: true },
        stepId: { type: String, default: null },
        /** Station, in der das Fenster offen ist: Liegt der Schritt inzwischen woanders, gibt es keinen Knopf */
        stationId: { type: String, default: null },
        /** Kennwert der Karte; ändert er sich beim Neuladen der Liste, lädt das Fenster nach */
        version: { type: String, default: null },
        /** neue Akte aus 409 OPUS__CONFIGURATION_CHANGED */
        changedJob: { type: Object, default: null },
        /** abgelehnte Aktion: start | finish */
        action: { type: String, default: 'start' },
    },

    data() {
        return { job: this.changedJob, isLoading: false, error: null };
    },

    computed: {
        steps() {
            return this.job.steps.filter((s) => s.status !== 'skipped');
        },
        step() {
            return this.job?.steps.find((s) => s.id === this.stepId) || null;
        },
        retryStep() {
            const step = this.changedJob ? this.step : null;
            return step && step.status === 'waiting' && step.allowedActions.includes(this.action)
                && (!this.stationId || step.station?.id === this.stationId) ? step : null;
        },
    },

    watch: {
        version() {
            this.load();
        },
        changedJob(job) {
            if (job) {
                this.job = job;
            }
        },
    },

    created() {
        if (!this.job) {
            this.load();
        }
    },

    methods: {
        async load() {
            this.isLoading = true;
            this.error = null;
            try {
                this.job = await opusApi.job(this.jobId);
            } catch (error) {
                this.error = apiError(error).detail || this.$tc('ld-opus.errors.load');
            } finally {
                this.isLoading = false;
            }
        },

        values(step) {
            return (step.settings || []).filter((s) => s.value !== null && s.value !== '');
        },
    },
};
