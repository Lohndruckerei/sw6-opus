import { RELEASE_REASONS } from '../../constants';

/**
 * 0.12 (N6a): Unvollständige Sendungsgruppe trotzdem freigeben (groupRelease, nur Planer). Die angekommenen Jobs
 * bilden eine neue Sendung und können raus, die fehlenden warten in dieser weiter. Grund Pflicht: „Teillieferung“
 * (vorgewählt) oder „Sonstiges“ mit Hinweis. Emits confirm({ reasonCode, note }).
 * 0.17: Druckpositionen ohne Job (pendingPositions) stehen unter „Wartet weiter“; ihr späterer Job bildet eine eigene
 * Sendung (in eine freigegebene kommt kein Job mehr automatisch).
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.shipping.release.title', 0, { label: group.label })" variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.shipping.release.text') }}</p>

    <div class="lu-shipment-modal__split">
        <div>
            <strong><mt-icon name="regular-truck" size="12px" /> {{ $tc('ld-opus.shipping.release.goes', goes.length, { n: goes.length }) }}</strong>
            <ul><li v-for="job in goes" :key="job.jobId">{{ job.jobNumber }} · {{ job.lineItemLabel }}</li></ul>
        </div>
        <div>
            <strong><mt-icon name="regular-clock" size="12px" /> {{ $tc('ld-opus.shipping.release.waits', waits.length + pending.length, { n: waits.length + pending.length }) }}</strong>
            <ul>
                <li v-for="job in waits" :key="job.jobId">
                    {{ job.jobNumber }} · {{ job.lineItemLabel }}
                    <span v-if="job.currentStation" class="ldd-muted">({{ job.currentStation.name }})</span>
                </li>
                <li v-for="pos in pending" :key="'pending-' + pos.lineItemId">
                    {{ pos.positionNumber }} · {{ pos.lineItemLabel }}
                    <span class="ldd-muted">({{ $tc('ld-opus.shipping.pending.where') }})</span>
                </li>
            </ul>
        </div>
    </div>
    <p v-if="pending.length" class="lu-finish__text ldd-muted">{{ $tc('ld-opus.shipping.release.pendingText', pending.length, { n: pending.length }) }}</p>

    <mt-select
        v-model="reasonCode"
        :label="$tc('ld-opus.shipping.release.reason')"
        :help-text="$tc('ld-opus.shipping.release.reasonHelp')"
        :options="reasonOptions"
        :disabled="busy"
        required
    />
    <mt-textarea
        v-model="note"
        :label="$tc(reasonCode === 'other' ? 'ld-opus.shipping.release.noteRequired' : 'ld-opus.shipping.release.note')"
        :help-text="$tc('ld-opus.shipping.release.noteHelp')"
        :placeholder="$tc('ld-opus.shipping.release.notePlaceholder')"
        :error="error ? { detail: error } : null"
        :maxlength="1000"
        :required="reasonCode === 'other'"
        :disabled="busy"
    />

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !canSubmit" @click="submit">
            {{ $tc('ld-opus.shipping.release.button', goes.length, { n: goes.length }) }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        group: { type: Object, required: true },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
    },

    data() {
        return { reasonCode: 'partial_delivery', note: '' };
    },

    computed: {
        open() {
            return this.group.jobs.filter((j) => j.jobStatus !== 'cancelled');
        },
        goes() {
            return this.open.filter((j) => j.arrived);
        },
        waits() {
            return this.open.filter((j) => !j.arrived);
        },
        /** 0.17: Druckpositionen ohne Job */
        pending() {
            return this.group.pendingPositions || [];
        },
        reasonOptions() {
            return RELEASE_REASONS.map((r) => ({ value: r, label: this.$tc(`ld-opus.shipping.release.reasons.${r}`) }));
        },
        canSubmit() {
            return this.goes.length > 0 && (this.reasonCode !== 'other' || this.note.trim() !== '');
        },
    },

    methods: {
        submit() {
            this.$emit('confirm', { reasonCode: this.reasonCode, note: this.note.trim() || null });
        },
    },
};
