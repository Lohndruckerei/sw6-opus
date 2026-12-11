/** Darstellung der Kandidaten (admin-process.schema.json#/$defs/candidate): nie nur Farbe, immer Wort. */
const RESULT_DESIGN = {
    chosen: 'ok',
    candidate: 'off',
    inactive: 'off',
    capability: 'warn',
    excluded: 'err',
    not_preferred: 'off',
};

/**
 * Einstellungen und Maschinenwahl eines Schritts (Vertrag 0.7), im Simulator und in der Akte:
 * - Einstellungen mit Herkunft (Regel, Vorgabe der Station, von Hand, 0.9: vom Vorauftrag, 0.10: Regel mit Wert aus der
 *   Bestellung – origin.orderSource, dann zusätzlich das Kennzeichen „aus Bestellung“)
 * - warum diese Maschine (Grund und Satz, 0.9: reason repeat = Maschine des Vorauftrags), aufklappbar alle Kandidaten
 * `manual` zeigt in der Akte, dass ein Planer die Maschine von Hand gewählt hat; dann steht die automatische Wahl
 * (Schnappschuss vom Anlegen) als „Automatik hätte gewählt“ darunter.
 */
export default {
    template: `
<div class="lu-machine-choice">
    <ul v-if="settings.length" class="lu-machine-choice__settings" :aria-label="$tc('ld-opus.machine.settingsTitle')">
        <li v-for="setting in settings" :key="setting.key">
            <span class="ldd-muted">{{ setting.label }}:</span>
            <strong>{{ setting.valueLabel }}</strong>
            <ldd-chip
                v-if="setting.origin.type === 'rule'"
                :color="setting.origin.draft ? 'c2' : 'c1'"
                icon="regular-sliders-v"
                :label="setting.origin.ruleName || $tc('ld-opus.machine.origin.rule')"
                :title="$tc('ld-opus.machine.origin.rule')"
            />
            <ldd-chip
                v-if="setting.origin.type === 'rule' && setting.origin.orderSource"
                color="c1"
                icon="regular-shopping-bag"
                :label="orderLabel(setting.origin.orderSource)"
                :title="orderHelp(setting.origin.orderSource)"
            />
            <ldd-chip
                v-else-if="setting.origin.type === 'repeat'"
                color="c2"
                icon="regular-repeat"
                :label="setting.origin.repeatJobNumber ? $tc('ld-opus.machine.origin.repeatJob', 0, { number: setting.origin.repeatJobNumber }) : $tc('ld-opus.machine.origin.repeat')"
                :title="$tc('ld-opus.machine.origin.repeatHelp')"
            />
            <ldd-chip v-else-if="setting.origin.type === 'default'" color="c3" icon="regular-cog" :label="$tc('ld-opus.machine.origin.default')" />
            <ldd-chip v-else color="c4" icon="regular-user" :label="$tc('ld-opus.machine.origin.manual')" />
        </li>
    </ul>

    <template v-if="machine">
        <p class="lu-machine-choice__reason" :class="{ 'is--none': machine.reason === 'none' }">
            <mt-icon :name="machine.reason === 'none' ? 'regular-exclamation-triangle' : (machine.reason === 'repeat' ? 'regular-repeat' : 'regular-cog')" size="12px" />
            <span v-if="manual">{{ $tc('ld-opus.machine.autoWould', 0, { station: chosenName }) }}</span>
            <span v-else>{{ $tc('ld-opus.machine.reasons.' + machine.reason) }}</span>
            <template v-if="machine.info"> – {{ machine.info }}</template>
        </p>
        <details v-if="machine.candidates.length > 1 || machine.reason === 'none'" class="lu-machine-choice__candidates">
            <summary>{{ $tc('ld-opus.machine.candidates', machine.candidates.length, { n: machine.candidates.length }) }}</summary>
            <ul>
                <li v-for="candidate in machine.candidates" :key="candidate.station.id">
                    <ldd-status :state="design(candidate)" :label="$tc('ld-opus.machine.results.' + candidate.result)" />
                    <strong>{{ candidate.station.name }}</strong>
                    <span v-if="candidateNote(candidate)" class="ldd-muted"> – {{ candidateNote(candidate) }}</span>
                </li>
            </ul>
        </details>
    </template>
</div>`,

    props: {
        settings: { type: Array, default: () => [] },
        machine: { type: Object, default: null },
        /** Akte: Station wurde von Hand gewählt (weicht von der automatischen Wahl ab oder Wahl war „none“) */
        manual: { type: Boolean, default: false },
        /** Einstellungsarten (für den Namen bei capability); ohne nur der Schlüssel */
        settingTypes: { type: Array, default: () => [] },
    },

    computed: {
        chosenName() {
            const chosen = this.machine?.candidates.find((c) => c.result === 'chosen');
            return chosen ? chosen.station.name : this.$tc('ld-opus.machine.noneShort');
        },
    },

    methods: {
        orderLabel(source) {
            return this.$tc('ld-opus.machine.origin.order', 0, { value: source.label || source.key });
        },

        /** z. B. „Aus der Bestellung übernommen: Laminat = 3J Laminat matt (3j-laminat-matt).“ */
        orderHelp(source) {
            const group = source.type === 'material' ? this.$tc('ld-opus.machine.origin.orderMaterial') : (source.groupLabel || source.group);
            return this.$tc('ld-opus.machine.origin.orderHelp', 0, { group, value: source.label || source.key, key: source.key });
        },

        design(candidate) {
            return RESULT_DESIGN[candidate.result] || 'off';
        },

        candidateNote(candidate) {
            if (candidate.result === 'capability' && candidate.settingKey) {
                const setting = this.settings.find((s) => s.key === candidate.settingKey);
                const type = this.settingTypes.find((t) => t.key === candidate.settingKey);
                const name = setting?.label || type?.label || candidate.settingKey;
                return setting
                    ? this.$tc('ld-opus.machine.cannotValue', 0, { name, value: setting.valueLabel })
                    : this.$tc('ld-opus.machine.cannot', 0, { name });
            }
            if (candidate.ruleName) {
                return this.$tc('ld-opus.machine.byRule', 0, { rule: candidate.ruleName });
            }
            return null;
        },
    },
};
