import opusApi, { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

const AUTO = 'auto';
const LATER = 'later';

/**
 * 0.31 §7: Arbeitsgänge auf eine andere Maschine legen. Zwei Anlässe, ein Dialog:
 * - Station: die markierten Arbeitsgänge (`stepIds`), z. B. weil Mimaki A voll ist
 * - Einrichtung: alles, was an einer Station liegt, bevor sie abgeschaltet wird (`stepIds` leer)
 * Vorgewählt ist „nächste passende Maschine je Auftrag“. Unpassende Maschinen bleiben wählbar, mit Warnung am Eintrag. Mitglieder einer
 * Sammelform gehen immer zusammen. Was nicht ging, bleibt mit Satz im Dialog stehen.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="default" @modal-close="$emit('close')">
    <mt-loader v-if="isLoading" />
    <p v-if="error" class="lu-form__error" role="alert">{{ error }}</p>
    <template v-if="plan && !failed.length">
        <p v-if="!steps.length">{{ $tc('ld-opus.relocate.nothing') }}</p>
        <p v-else-if="!options.length">{{ $tc('ld-opus.relocate.noOther') }}</p>
        <template v-else>
            <p v-if="intro" class="lu-finish__text">{{ intro }}</p>
            <p v-if="gangAdded" class="ldd-muted">{{ $tc('ld-opus.relocate.gangAdded', gangAdded, { n: gangAdded }) }}</p>
            <ldd-choice-list v-model="target" :label="$tc('ld-opus.relocate.where', steps.length, { n: steps.length })" :options="options" :disabled="busy" />
            <ul class="lu-bulk__list" :aria-label="$tc('ld-opus.relocate.list')">
                <li v-for="step in steps" :key="step.stepId">
                    <strong>{{ step.job.jobNumber }}</strong>
                    <span class="ldd-muted">{{ step.job.label }}</span>
                    <span>→ {{ targetName(step) }}</span>
                </li>
            </ul>
            <p v-if="missing" class="lu-relocate__missing">
                <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ $tc('ld-opus.relocate.noMachine', missing, { n: missing }) }}
            </p>
        </template>
    </template>
    <template v-if="failed.length">
        <p>{{ $tc('ld-opus.relocate.partial', failed.length, { n: failed.length, done: moved }) }}</p>
        <ul class="lu-bulk__list lu-bulk__list--skipped">
            <li v-for="entry in failed" :key="entry.stepId">
                <mt-icon name="regular-minus-circle" size="12px" />
                <strong>{{ entry.number }}</strong> <span>{{ entry.message }}</span>
            </li>
        </ul>
    </template>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="busy" @click="$emit('close')">
            {{ $tc(failed.length ? 'ld-opus.setup.close' : 'global.default.cancel') }}
        </mt-button>
        <mt-button v-if="failed.length" variant="primary" size="small" @click="load">{{ $tc('ld-opus.relocate.again') }}</mt-button>
        <mt-button v-else variant="primary" size="small" :disabled="busy || !movable.length" :is-loading="busy" @click="save">
            {{ $tc(button || 'ld-opus.relocate.button', movable.length, { n: movable.length }) }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    emits: ['close', 'done', 'changed'],

    props: {
        stationId: { type: String, required: true },
        stationName: { type: String, required: true },
        /** nur diese Arbeitsgänge; null = alle offenen der Station */
        stepIds: { type: Array, default: null },
        intro: { type: String, default: '' },
        /** Snippet für den Knopf, sonst „N verlegen“ */
        button: { type: String, default: '' },
    },

    data() {
        return { plan: null, isLoading: false, busy: false, error: null, target: AUTO, failed: [], moved: 0 };
    },

    computed: {
        title() {
            return this.$tc('ld-opus.relocate.title', 0, { station: this.stationName });
        },
        /** Markierte und die übrigen Mitglieder ihrer Sammelformen (gehen nur zusammen). */
        steps() {
            const all = this.plan?.steps || [];
            if (!this.stepIds) {
                return all;
            }
            const gangs = new Set(all.filter((s) => s.gangId && this.stepIds.includes(s.stepId)).map((s) => s.gangId));
            return all.filter((s) => this.stepIds.includes(s.stepId) || gangs.has(s.gangId));
        },
        gangAdded() {
            return this.stepIds ? this.steps.filter((s) => !this.stepIds.includes(s.stepId)).length : 0;
        },
        options() {
            const machines = new Map();
            this.steps.forEach((step) => step.machines.forEach((m) => {
                const entry = machines.get(m.station.id) || { machine: m, count: 0, issues: new Map() };
                entry.count += 1;
                m.issues.forEach((issue) => entry.issues.set(issue.message, (entry.issues.get(issue.message) || 0) + 1));
                machines.set(m.station.id, entry);
            }));
            const list = [];
            if (this.steps.some((s) => s.suggestedStationId)) {
                list.push({ value: AUTO, title: this.$tc('ld-opus.relocate.auto'), tags: [this.$tc('ld-opus.route.suggested')] });
            }
            machines.forEach(({ machine, count, issues }, id) => {
                const warnings = [...issues].map(([message, n]) => (this.steps.length > 1
                    ? this.$tc('ld-opus.relocate.issue', n, { n, message }) : message));
                if (count < this.steps.length) {
                    warnings.push(this.$tc('ld-opus.relocate.notForAll', count, { n: count, all: this.steps.length }));
                }
                list.push({ value: id, title: machine.station.name, meta: this.$tc('ld-opus.route.waiting', machine.waiting, { n: machine.waiting }), warnings });
            });
            if (this.steps.every((s) => !s.ready)) {
                list.push({ value: LATER, title: this.$tc('ld-opus.relocate.later') });
            }
            return list;
        },
        /** [{ stepId, toStationId, expectedRevision, confirmUnsuitable? }] für die gewählte Maschine */
        movable() {
            return this.steps.map((step) => ({ step, to: this.targetOf(step) })).filter(({ to }) => to !== undefined).map(({ step, to }) => ({
                stepId: step.stepId,
                toStationId: to,
                expectedRevision: step.revision,
                // die Warnung stand am gewählten Eintrag
                ...(to && !step.machines.find((m) => m.station.id === to).suitable ? { confirmUnsuitable: true } : {}),
            }));
        },
        missing() {
            return this.steps.length - this.movable.length;
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            this.error = null;
            this.failed = [];
            try {
                this.plan = await opusApi.relocatePreview(this.stationId);
                if (!this.options.some((o) => o.value === this.target)) {
                    this.target = this.options[0]?.value ?? AUTO;
                }
            } catch (error) {
                this.error = apiError(error).detail || this.$tc('ld-opus.errors.load');
            } finally {
                this.isLoading = false;
            }
        },

        /** Ziel eines Schritts: Stations-ID, null = Maschine später wählen, undefined = geht nicht. */
        targetOf(step) {
            if (this.target === LATER) {
                return null;
            }
            const id = this.target === AUTO ? step.suggestedStationId : this.target;
            return step.machines.some((m) => m.station.id === id) ? id : undefined;
        },

        targetName(step) {
            const id = this.targetOf(step);
            if (id === null) {
                return this.$tc('ld-opus.relocate.later');
            }
            return step.machines.find((m) => m.station.id === id)?.station.name || this.$tc('ld-opus.relocate.stays');
        },

        async save() {
            this.busy = true;
            this.error = null;
            try {
                const total = this.steps.length;
                const numbers = Object.fromEntries(this.steps.map((s) => [s.stepId, s.job.jobNumber]));
                const { results, openWork } = await opusApi.relocate(this.stationId, this.movable);
                const failed = results.filter((r) => r.result !== 'moved');
                this.moved = results.length - failed.length;
                if (this.moved) {
                    this.createNotificationSuccess({ message: this.$tc('ld-opus.relocate.done', this.moved, { n: this.moved }) });
                    this.$emit('changed');
                }
                if (failed.length) {
                    this.failed = failed.map((r) => ({ stepId: r.stepId, number: numbers[r.stepId], message: r.message }));
                    return;
                }
                this.$emit('done', { openWork, complete: this.moved === total });
            } catch (error) {
                const { detail, meta } = apiError(error);
                this.error = (meta?.errors || []).map((e) => e.message).join(' ') || detail || this.$tc('ld-opus.errors.action');
            } finally {
                this.busy = false;
            }
        },
    },
};
