/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Datumsfeld (ab 4.11, DESIGN.md 7.39, Testtag 20.12.): ersetzt `mt-datepicker`/`sw-datepicker` in Lohndruckerei-Plugins.
 * Shopwares Datumswähler (Meteor) lädt die Kalendersprache im Browser nicht (`import('date-fns/locale/de-DE')` scheitert) und zeigt Monate und
 * Wochentage deshalb englisch. Dieses Feld nutzt den Kalender des Browsers (`<input type="date">`): Monate, Wochentage und Wochenstart folgen der
 * Browsersprache, ohne Nachladen und ohne Eingriff in Shopwares eigene Felder.
 *
 *   <ldd-date-field v-model:value="due" :label="$tc('…')" :min-date="today" required :error="error" />
 *
 * - `v-model:value` (auch `v-model`): Datum als `YYYY-MM-DD`, `date-type="datetime"` als ISO-Zeit (UTC), `date-type="time"` als `HH:mm`. Leer = `null`.
 * - Props wie bei Meteor: `label`, `help-text`, `error` (Text oder `{ detail }`), `required`, `disabled`, `min-date`, `max-date` (je `YYYY-MM-DD`
 *   bzw. Date), `placeholder` (nur Hinweis), `date-type` ('date' | 'datetime' | 'time').
 * - Ein „Leeren“-Knopf erscheint bei gesetztem Wert, wenn nicht `required`.
 */
const pad = (value) => String(value).padStart(2, '0');

const toDay = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const toLocal = (date) => `${toDay(date)}T${pad(date.getHours())}:${pad(date.getMinutes())}`;

export default {
    template: `
<div class="ldd-date-field" :class="[lddDesignClass, { 'has--error': !!errorText, 'is--disabled': disabled }]">
    <label v-if="label" class="ldd-date-field__label" :for="fieldId">
        {{ label }}<span v-if="required" class="ldd-date-field__required" aria-hidden="true"> *</span>
    </label>
    <div class="ldd-date-field__control">
        <input
            :id="fieldId"
            class="ldd-date-field__input"
            :type="inputType"
            :lang="lang"
            :value="inputValue"
            :min="inputMin"
            :max="inputMax"
            :required="required"
            :disabled="disabled"
            :title="placeholder || null"
            :aria-invalid="errorText ? 'true' : null"
            :aria-describedby="errorText || helpText ? fieldId + '-hint' : null"
            @change="onChange"
        />
        <button
            v-if="inputValue && !required && !disabled"
            type="button"
            class="ldd-date-field__clear"
            :aria-label="$tc('ldd-design.dateField.clear')"
            @click="clear"
        >
            <mt-icon name="regular-times-s" size="12px" />
        </button>
    </div>
    <p v-if="errorText || helpText" :id="fieldId + '-hint'" class="ldd-date-field__hint" :class="{ 'is--error': !!errorText }">{{ errorText || helpText }}</p>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['update:value', 'update:modelValue'],

    props: {
        value: { type: String, default: null },
        modelValue: { type: String, default: null },
        label: { type: String, default: '' },
        helpText: { type: String, default: '' },
        error: { type: [String, Object], default: null },
        required: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        minDate: { type: [String, Date], default: null },
        maxDate: { type: [String, Date], default: null },
        placeholder: { type: String, default: '' },
        dateType: { type: String, default: 'date', validator: (value) => ['date', 'datetime', 'time'].includes(value) },
    },

    computed: {
        fieldId() {
            return `ldd-date-field-${this._.uid}`;
        },

        current() {
            return this.value ?? this.modelValue;
        },

        lang() {
            return Shopware.State.get('session')?.currentLocale || 'de-DE';
        },

        inputType() {
            return { date: 'date', datetime: 'datetime-local', time: 'time' }[this.dateType];
        },

        inputValue() {
            if (!this.current) {
                return '';
            }
            if (this.dateType === 'datetime') {
                const date = new Date(this.current);

                return Number.isNaN(date.getTime()) ? '' : toLocal(date);
            }

            return this.dateType === 'time' ? String(this.current).slice(0, 5) : String(this.current).slice(0, 10);
        },

        inputMin() {
            return this.limit(this.minDate);
        },

        inputMax() {
            return this.limit(this.maxDate);
        },

        errorText() {
            return typeof this.error === 'string' ? this.error : this.error?.detail || '';
        },
    },

    methods: {
        limit(value) {
            if (!value || this.dateType === 'time') {
                return null;
            }
            const text = value instanceof Date ? (this.dateType === 'datetime' ? toLocal(value) : toDay(value)) : String(value);

            return this.dateType === 'datetime' ? text.slice(0, 16) : text.slice(0, 10);
        },

        emitValue(next) {
            this.$emit('update:value', next);
            this.$emit('update:modelValue', next);
        },

        onChange(event) {
            const text = event.target.value;
            if (!text) {
                this.emitValue(null);

                return;
            }
            if (this.dateType === 'datetime') {
                const date = new Date(text);
                this.emitValue(Number.isNaN(date.getTime()) ? null : date.toISOString());

                return;
            }
            this.emitValue(text);
        },

        clear() {
            this.emitValue(null);
        },
    },
};
