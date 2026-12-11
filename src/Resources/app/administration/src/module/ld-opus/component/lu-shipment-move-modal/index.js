/**
 * 0.12 (N6a): Jobs einer Sendungsgruppe in eine andere offene Gruppe derselben Bestellung oder in eine neue Gruppe
 * verschieben (groupMove). Stornierte Jobs sind nicht wählbar. Ziel „Neue Sendung“ ist vorgewählt.
 * Emits confirm({ jobIds, toGroupId, note }).
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.shipping.move.title', 0, { label: group.label })" variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.shipping.move.text') }}</p>

    <fieldset class="lu-shipment-modal__jobs">
        <legend>{{ $tc('ld-opus.shipping.move.jobs') }} <sw-help-text :text="$tc('ld-opus.shipping.move.jobsHelp')" /></legend>
        <mt-checkbox
            v-for="job in movable"
            :key="job.jobId"
            :checked="jobIds.includes(job.jobId)"
            :label="job.jobNumber + ' · ' + job.lineItemLabel"
            :help-text="$tc('ld-opus.shipping.move.jobHelp')"
            :disabled="busy"
            @update:checked="toggle(job.jobId, $event)"
        />
    </fieldset>

    <mt-select
        v-model="target"
        :label="$tc('ld-opus.shipping.move.target')"
        :help-text="$tc('ld-opus.shipping.move.targetHelp')"
        :options="targetOptions"
        :disabled="busy"
        required
    />
    <p v-if="allSelected && target === NEW" class="ldd-muted lu-shipment-modal__hint">
        <mt-icon name="regular-info-circle" size="12px" /> {{ $tc('ld-opus.shipping.move.allToNew') }}
    </p>

    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.shipping.move.note')"
        :help-text="$tc('ld-opus.shipping.move.noteHelp')"
        :placeholder="$tc('ld-opus.shipping.move.notePlaceholder')"
        :maxlength="1000"
        :disabled="busy"
    />
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !jobIds.length || !target" @click="submit">
            {{ $tc('ld-opus.shipping.move.button', jobIds.length, { n: jobIds.length }) }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        group: { type: Object, required: true },
        /** alle Gruppen der Bestellung (Ziele: offene außer dieser) */
        groups: { type: Array, required: true },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
    },

    data() {
        return { NEW: 'new', jobIds: [], target: 'new', note: '' };
    },

    computed: {
        movable() {
            return this.group.jobs.filter((j) => j.jobStatus !== 'cancelled');
        },
        allSelected() {
            return this.jobIds.length === this.movable.length;
        },
        targetOptions() {
            const others = this.groups
                .filter((g) => g.id !== this.group.id && g.status !== 'done')
                .map((g) => ({
                    value: g.id,
                    label: this.$tc('ld-opus.shipping.move.targetGroup', 0, {
                        label: g.label,
                        status: this.$tc(`ld-opus.shipping.status.${g.status}`, 0, { arrived: g.arrived, total: g.total }),
                    }),
                }));
            return [{ value: this.NEW, label: this.$tc('ld-opus.shipping.move.targetNew') }, ...others];
        },
    },

    methods: {
        toggle(jobId, checked) {
            this.jobIds = checked ? [...new Set([...this.jobIds, jobId])] : this.jobIds.filter((id) => id !== jobId);
        },

        submit() {
            this.$emit('confirm', {
                jobIds: this.jobIds,
                toGroupId: this.target === this.NEW ? null : this.target,
                note: this.note.trim() || null,
            });
        },
    },
};
