import { loadJobKinds, replacementKinds } from '../../service/job-kinds';

/**
 * 0.14: „Ersatz produzieren“ (POST job/{jobId}/replacement, ld_opus.planner): neuer Job derselben Position, z. B. nach
 * einem Fehldruck, der erst nach Abschluss auffällt. Pflicht sind Grund und Menge (Vorgabe: Menge des Jobs); Art
 * (Vorgabe ND „Nachdruck“, REKLA nicht wählbar – Reklamationen kommen aus Ordo), Termin und Eilauftrag sind optional.
 * Route, Maschine und Farbeinstellungen kommen vom Job, ohne Datenprüfung, mit den zuletzt freigegebenen Druckdaten.
 * Emits confirm({ reason, quantity, kind, dueDate, express }). Fehler aus 422 stehen am Feld (errors nach Pfad).
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.replacement.title', 0, { number: job.jobNumber })" variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.replacement.text') }}</p>

    <mt-textarea
        v-model="reason"
        :label="$tc('ld-opus.replacement.reason')"
        :help-text="$tc('ld-opus.replacement.reasonHelp')"
        :placeholder="$tc('ld-opus.replacement.reasonPlaceholder')"
        :maxlength="1000"
        :error="errors.reason ? { detail: errors.reason } : null"
        :disabled="busy"
        required
    />

    <div class="lu-replacement-modal__row">
        <mt-number-field
            v-model="quantity"
            number-type="int"
            :min="1"
            :max="1000000"
            :label="$tc('ld-opus.replacement.quantity')"
            :help-text="$tc('ld-opus.replacement.quantityHelp', 0, { n: defaultQuantity })"
            :error="errors.quantity ? { detail: errors.quantity } : null"
            :disabled="busy"
            required
        />
        <mt-select
            v-model="kind"
            :label="$tc('ld-opus.replacement.kind')"
            :help-text="$tc('ld-opus.replacement.kindHelp')"
            :options="kindOptions"
            :error="errors.kind ? { detail: errors.kind } : null"
            :disabled="busy"
            required
        />
    </div>

    <div class="lu-replacement-modal__row">
        <mt-datepicker
            v-model="dueDate"
            date-type="date"
            :label="$tc('ld-opus.replacement.dueDate')"
            :help-text="$tc('ld-opus.replacement.dueDateHelp')"
            :error="errors.dueDate ? { detail: errors.dueDate } : null"
            :disabled="busy"
        />
        <mt-checkbox
            :checked="express"
            @update:checked="express = $event"
            :label="$tc('ld-opus.replacement.express')"
            :help-text="$tc('ld-opus.replacement.expressHelp')"
            :disabled="busy"
        />
    </div>

    <p class="ldd-muted lu-replacement-modal__hint">
        <mt-icon name="regular-info-circle" size="12px" /> {{ $tc('ld-opus.replacement.dataHint', 0, { number: previewNumber }) }}
    </p>
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !valid" @click="submit">
            <mt-icon name="regular-repeat" size="14px" /> {{ $tc('ld-opus.replacement.button') }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        job: { type: Object, required: true },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
        /** Fehler aus 422 nach Pfad, z. B. { reason: '…' } */
        errors: { type: Object, default: () => ({}) },
    },

    data() {
        return { reason: '', quantity: null, kind: 'ND', dueDate: null, express: false };
    },

    computed: {
        /** Menge des Jobs: bei einem Ersatz dessen Menge, sonst die der Position */
        defaultQuantity() {
            return this.job.replacement?.quantity || this.job.lineItem?.quantity || 1;
        },
        kindOptions() {
            return replacementKinds().map((k) => ({ value: k.code, label: `${k.label} (${k.code})` }));
        },
        valid() {
            return this.reason.trim().length >= 3 && Number(this.quantity) >= 1 && !!this.kind;
        },
        /** Vorschau ohne Zähler – den vergibt der Server (z. B. „ND2_…“) */
        previewNumber() {
            return `${this.kind || 'ND'}_${this.job.baseNumber || this.job.jobNumber}`;
        },
    },

    created() {
        this.quantity = this.defaultQuantity;
        this.express = !!this.job.express;
        loadJobKinds();
    },

    methods: {
        /** mt-datepicker liefert einen Zeitpunkt; der Vertrag will den Kalendertag (YYYY-MM-DD) in Ortszeit. */
        day(value) {
            if (!value) {
                return null;
            }
            if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
                return value;
            }
            const date = new Date(value);
            if (Number.isNaN(date.getTime())) {
                return null;
            }
            const pad = (n) => String(n).padStart(2, '0');
            return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
        },

        submit() {
            this.$emit('confirm', {
                reason: this.reason.trim(),
                quantity: Number(this.quantity),
                kind: this.kind === 'ND' ? null : this.kind,
                dueDate: this.day(this.dueDate),
                express: this.express === !!this.job.express ? null : this.express,
            });
        },
    },
};
