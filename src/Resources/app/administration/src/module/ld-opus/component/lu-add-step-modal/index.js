/**
 * Schritt von Hand hinzufügen (Vertrag 0.3, job/{id}/steps): Station, Position, Hinweis. Positionen nur hinter dem
 * letzten Schritt, der nicht mehr wartet (erledigt, übersprungen, laufend, angehalten). Fehler aus 422 am Feld.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.addStep.title', 0, { number: job.jobNumber })" variant="small" @modal-close="$emit('close')">
    <mt-select
        v-model="stationId"
        :label="$tc('ld-opus.addStep.station')"
        :help-text="$tc('ld-opus.addStep.stationHelp')"
        :options="stationOptions"
        :error="errors.stationId ? { detail: errors.stationId } : null"
        required
    />
    <mt-select
        v-model="position"
        :label="$tc('ld-opus.addStep.position')"
        :help-text="$tc('ld-opus.addStep.positionHelp')"
        :options="positionOptions"
        :error="errors.position ? { detail: errors.position } : null"
        required
    />
    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.addStep.note')"
        :help-text="$tc('ld-opus.addStep.noteHelp')"
        :maxlength="1000"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !stationId || !position" @click="$emit('confirm', { stationId, position, note: note.trim() || null })">
            {{ $tc('ld-opus.addStep.button') }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        job: { type: Object, required: true },
        stations: { type: Array, default: () => [] },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },

    data() {
        return { stationId: null, position: null, note: '' };
    },

    computed: {
        firstFree() {
            const fixed = this.job.steps.filter((s) => s.status !== 'waiting').map((s) => s.position);
            return (fixed.length ? Math.max(...fixed) : 0) + 1;
        },
        stationOptions() {
            return this.stations.filter((s) => s.active).map((s) => ({ value: s.id, label: `${s.name} (${s.shortName})` }));
        },
        positionOptions() {
            const options = [];
            for (let pos = this.firstFree; pos <= this.job.steps.length + 1; pos += 1) {
                const before = this.job.steps.find((s) => s.position === pos);
                options.push({
                    value: pos,
                    label: before
                        ? this.$tc('ld-opus.addStep.before', 0, { pos, station: before.station?.name || before.process?.label || '–' })
                        : this.$tc('ld-opus.addStep.atEnd', 0, { pos }),
                });
            }
            return options;
        },
    },

    created() {
        this.position = this.positionOptions[0]?.value ?? null;
    },
};
