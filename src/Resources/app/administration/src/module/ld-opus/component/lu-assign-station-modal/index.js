/**
 * Maschine eines wartenden Schritts wählen oder ändern (Admin-API 0.7, PUT step/{id}/station, ld_opus.planner).
 * Zur Wahl stehen die aktiven Stationen des Prozesses; daneben steht, was die automatische Wahl beim Anlegen über
 * die Station dachte (Kandidaten aus `machine`). Fähigkeiten werden nicht erzwungen (Vertrag, entschieden 03.12.):
 * passt eine Station nach der Automatik nicht, warnt der Dialog, der Planer entscheidet.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.machine.assignTitle', 0, { number: jobNumber, process: processLabel })" @modal-close="$emit('close')">
    <p class="ldd-muted">{{ $tc('ld-opus.machine.assignText') }}</p>
    <p v-if="!options.length" class="ldd-muted">{{ $tc('ld-opus.machine.noStations') }}</p>
    <div v-else class="lu-assign-station" role="radiogroup" :aria-label="$tc('ld-opus.machine.station')">
        <label v-for="station in options" :key="station.id" class="lu-assign-station__option" :class="{ 'is--active': selected === station.id }">
            <input v-model="selected" type="radio" name="lu-assign-station" :value="station.id">
            <span class="ldd-sicon"><mt-icon :name="station.icon || 'regular-cog'" size="16px" /></span>
            <span class="lu-assign-station__name">
                <strong>{{ station.name }}</strong>
                <small v-if="station.id === step.station?.id" class="ldd-muted">{{ $tc('ld-opus.machine.current') }}</small>
            </span>
            <ldd-status v-if="candidate(station)" :state="candidateState(candidate(station))" :label="$tc('ld-opus.machine.results.' + candidate(station).result)" />
        </label>
    </div>
    <mt-banner v-if="warning" variant="attention">{{ warning }}</mt-banner>
    <mt-textarea v-model="reason" :label="$tc('ld-opus.machine.reason')" :help-text="$tc('ld-opus.machine.reasonHelp')"
        :placeholder="$tc('ld-opus.machine.reasonPlaceholder')" :maxlength="1000" />
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !selected || selected === step.station?.id" @click="$emit('confirm', { stationId: selected, reason: reason.trim() || null })">
            {{ $tc('ld-opus.machine.assignButton') }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        jobNumber: { type: String, required: true },
        step: { type: Object, required: true },
        /** alle Stationen (GET stations, mit processId) */
        stations: { type: Array, default: () => [] },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
    },

    data() {
        return { selected: this.step.station?.id || null, reason: '' };
    },

    computed: {
        processLabel() {
            return this.step.process?.label || '–';
        },
        /** Aktive Stationen des Prozesses; ohne Prozessangabe (vor 0.7) die Kandidaten der Automatik. */
        options() {
            const processId = this.step.process?.id;
            const inProcess = this.stations.filter((s) => s.active !== false && processId && s.processId === processId);
            if (inProcess.length) {
                return inProcess;
            }
            return (this.step.machine?.candidates || []).map((c) => c.station);
        },
        warning() {
            const c = this.selected ? this.candidate({ id: this.selected }) : null;
            if (!c || !['capability', 'excluded'].includes(c.result)) {
                return null;
            }
            const setting = (this.step.settings || []).find((s) => s.key === c.settingKey);
            return c.result === 'capability'
                ? this.$tc('ld-opus.machine.warnCapability', 0, { name: setting ? `${setting.label} ${setting.valueLabel}` : (c.settingKey || '–') })
                : this.$tc('ld-opus.machine.warnExcluded', 0, { rule: c.ruleName || '–' });
        },
    },

    methods: {
        candidate(station) {
            return (this.step.machine?.candidates || []).find((c) => c.station.id === station.id) || null;
        },

        candidateState(candidate) {
            return { chosen: 'ok', capability: 'warn', excluded: 'err' }[candidate.result] || 'off';
        },
    },
};
