import { BLOCK_REASONS } from '../../constants';

/**
 * „Problem melden“ (Vertrag 0.3, step/{id}/block): Grund wählen, Hinweis (bei „Sonstiges“ Pflicht). Der Schritt wird
 * angehalten; über den Flow Builder (opus.step.blocked) kann z. B. der Kundenservice benachrichtigt werden.
 * 0.11 (N9): Hat der Schritt eine Prüfliste, gibt es den Grund „Abweichung in der Prüfung“ (check_failed): dann die
 * abweichenden Punkte wählen (checkKeys, Pflicht). Gibt es zu den Punkten einen Umleit-Vorschlag, steht er hier; nach
 * dem Anhalten bietet der Aufrufer das Umleiten an.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.problem.title', 0, { number: jobNumber, station: stationName })" :variant="checklist ? 'default' : 'small'" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.problem.text') }}</p>
    <mt-select
        v-model="reasonCode"
        :label="$tc('ld-opus.problem.reason')"
        :help-text="$tc('ld-opus.problem.reasonHelp')"
        :options="reasonOptions"
        required
    />

    <fieldset v-if="reasonCode === 'check_failed' && checklist" class="lu-problem__checks">
        <legend>{{ $tc('ld-opus.checklist.deviateWhich') }} <sw-help-text :text="$tc('ld-opus.checklist.deviateWhichHelp')" /></legend>
        <mt-checkbox
            v-for="item in checklist.items"
            :key="item.key"
            :checked="checkKeys.includes(item.key)"
            :label="item.type === 'text' ? item.label : item.label + ': ' + (item.expectedLabel || '–')"
            :help-text="$tc('ld-opus.checklist.deviateItemHelp')"
            @update:checked="toggleKey(item.key, $event)"
        />
        <p v-if="hints.length" class="lu-problem__hint">
            <mt-icon name="regular-shuffle" size="12px" />
            {{ $tc('ld-opus.checklist.hintAfterBlock', 0, { target: hints.join(', ') }) }}
        </p>
    </fieldset>

    <mt-textarea
        v-model="note"
        :label="$tc(reasonCode === 'other' ? 'ld-opus.problem.noteRequired' : 'ld-opus.problem.note')"
        :help-text="$tc(reasonCode === 'check_failed' ? 'ld-opus.checklist.noteHelp' : 'ld-opus.problem.noteHelp')"
        :placeholder="$tc(reasonCode === 'check_failed' ? 'ld-opus.checklist.notePlaceholder' : 'ld-opus.problem.notePlaceholder')"
        :error="error ? { detail: error } : null"
        :maxlength="1000"
        :required="reasonCode === 'other'"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="critical" size="small" :disabled="busy || !canSubmit" @click="submit">
            {{ $tc('ld-opus.problem.button') }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        jobNumber: { type: String, required: true },
        stationName: { type: String, required: true },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
        /** 0.11: step.checklist oder null; mit Liste gibt es den Grund „Abweichung in der Prüfung“ */
        checklist: { type: Object, default: null },
        /** 0.11: vorgewählte abweichende Punkte (aus dem Fertig-Dialog); gesetzt = Grund check_failed vorbelegt */
        presetKeys: { type: Array, default: null },
    },

    data() {
        return {
            reasonCode: this.presetKeys && this.checklist ? 'check_failed' : null,
            note: '',
            checkKeys: [...(this.presetKeys || [])],
        };
    },

    computed: {
        reasonOptions() {
            const reasons = this.checklist ? ['check_failed', ...BLOCK_REASONS] : BLOCK_REASONS;
            return reasons.map((r) => ({ value: r, label: this.$tc(`ld-opus.problem.reasons.${r}`) }));
        },
        /** Umleit-Vorschläge der gewählten Punkte, ohne Doppelte, z. B. „Druck (Mimaki A)“. */
        hints() {
            const seen = new Map();
            (this.checklist?.items || []).filter((i) => this.checkKeys.includes(i.key) && i.rerouteHint).forEach((i) => {
                const h = i.rerouteHint;
                seen.set(h.station?.id || h.processId, h.station ? `${h.processLabel} (${h.station.name})` : h.processLabel);
            });
            return [...seen.values()];
        },
        canSubmit() {
            if (!this.reasonCode) {
                return false;
            }
            if (this.reasonCode === 'check_failed') {
                return this.checkKeys.length > 0;
            }
            return this.reasonCode !== 'other' || this.note.trim() !== '';
        },
    },

    methods: {
        toggleKey(key, checked) {
            this.checkKeys = checked ? [...new Set([...this.checkKeys, key])] : this.checkKeys.filter((k) => k !== key);
        },

        submit() {
            const failed = this.reasonCode === 'check_failed';
            this.$emit('confirm', {
                reasonCode: this.reasonCode,
                note: this.note.trim() || null,
                checkKeys: failed ? this.checkKeys : null,
                // erster Vorschlag mit Station für das Umleiten nach dem Anhalten
                rerouteHint: failed
                    ? (this.checklist.items.find((i) => this.checkKeys.includes(i.key) && i.rerouteHint?.station)?.rerouteHint || null)
                    : null,
            });
        },
    },
};
