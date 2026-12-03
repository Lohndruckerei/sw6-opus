/**
 * Eingabe eines Werts passend zur Einstellungsart (Vertrag 0.7, settingValue): Auswahl → Auswahlwert, Zahl → Zahl,
 * Ja/Nein → true/false, Text → Text bis 255 Zeichen. Leer = null („keine Angabe“), der Aufrufer lässt den Schlüssel
 * dann weg. Inaktive Auswahlwerte sind nur wählbar, wenn sie schon gesetzt sind (Vertrag: bleiben gültig).
 */
export default {
    template: `
<mt-select
    v-if="settingType.kind === 'select' || settingType.kind === 'bool'"
    :model-value="selectValue"
    :label="label"
    :help-text="helpText"
    :options="selectOptions"
    :error="error"
    :disabled="disabled"
    @update:model-value="onSelect"
/>
<mt-number-field
    v-else-if="settingType.kind === 'number'"
    :model-value="modelValue"
    number-type="float"
    :label="settingType.unit ? label + ' (' + settingType.unit + ')' : label"
    :help-text="helpText"
    :error="error"
    :disabled="disabled"
    @update:model-value="$emit('update:modelValue', $event === null || $event === '' ? null : Number($event))"
/>
<mt-text-field
    v-else
    :model-value="modelValue || ''"
    :label="label"
    :help-text="helpText"
    :error="error"
    :disabled="disabled"
    :maxlength="255"
    @update:model-value="$emit('update:modelValue', $event.trim() === '' ? null : $event)"
/>`,

    emits: ['update:modelValue'],

    props: {
        settingType: { type: Object, required: true },
        modelValue: { type: [String, Number, Boolean], default: null },
        label: { type: String, default: '' },
        helpText: { type: String, default: '' },
        error: { type: Object, default: null },
        disabled: { type: Boolean, default: false },
    },

    computed: {
        selectValue() {
            if (this.settingType.kind === 'bool') {
                return this.modelValue === true ? 'yes' : this.modelValue === false ? 'no' : '';
            }
            return this.modelValue ?? '';
        },
        selectOptions() {
            const none = { value: '', label: this.$tc('ld-opus.setup.settingValue.none') };
            if (this.settingType.kind === 'bool') {
                return [none, { value: 'yes', label: this.$tc('ld-opus.setup.settingValue.yes') }, { value: 'no', label: this.$tc('ld-opus.setup.settingValue.no') }];
            }
            return [none, ...(this.settingType.options || [])
                .filter((o) => o.active !== false || o.key === this.modelValue)
                .map((o) => ({ value: o.key, label: o.label }))];
        },
    },

    methods: {
        onSelect(value) {
            if (this.settingType.kind === 'bool') {
                this.$emit('update:modelValue', value === 'yes' ? true : value === 'no' ? false : null);
                return;
            }
            this.$emit('update:modelValue', value || null);
        },
    },
};
