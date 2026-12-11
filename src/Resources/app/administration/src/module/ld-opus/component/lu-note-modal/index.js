/**
 * Bestätigung mit Text (Freigeben nach Problem, Schritt überspringen): Satz, was passiert, Textfeld mit Hilfe,
 * Knopf, der sagt, was passiert. Mit `required` ist der Text Pflicht (z. B. Grund fürs Überspringen).
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="small" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ text }}</p>
    <mt-textarea
        v-model="value"
        :label="label"
        :help-text="help"
        :placeholder="placeholder"
        :error="error ? { detail: error } : null"
        :maxlength="1000"
        :required="required"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button :variant="variant" size="small" :disabled="busy || (required && !value.trim())" @click="$emit('confirm', value.trim() || null)">
            {{ button }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        title: { type: String, required: true },
        text: { type: String, required: true },
        label: { type: String, required: true },
        help: { type: String, required: true },
        placeholder: { type: String, default: '' },
        button: { type: String, required: true },
        variant: { type: String, default: 'primary' },
        required: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
    },

    data() {
        return { value: '' };
    },
};
