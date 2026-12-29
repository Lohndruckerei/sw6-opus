/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Textbaustein pflegen (4.3, DESIGN.md 7.25): Textfeld mit anklickbaren Platzhalter-Chips, die an der Cursorposition einfügen, und
 * Vorschau mit Beispielwerten. Der Baustein speichert nichts; die Seite bindet `v-model` und sichert selbst.
 *
 *   <ldd-token-editor v-model="template.body" :tokens="[{ key: 'salutation', label: 'Anrede', example: 'Guten Tag Frau Muster' }]" />
 *
 * Platzhalter stehen als `{key}` im Text. Unbekannte Platzhalter zeigt die Vorschau unverändert (so fallen Tippfehler auf).
 */
export default {
    template: `
<div class="ldd-token-editor" :class="lddDesignClass">
    <textarea
        ref="field"
        class="ldd-token-editor__field"
        :rows="rows"
        :value="modelValue"
        :disabled="disabled"
        @input="$emit('update:modelValue', $event.target.value)"
    ></textarea>
    <div v-if="tokens.length" class="ldd-token-editor__tokens" role="group" :aria-label="$tc('ldd-design.tokenEditor.tokens')">
        <button
            v-for="token in tokens"
            :key="token.key"
            type="button"
            class="ldd-token-editor__chip"
            :disabled="disabled"
            :title="token.example || ''"
            @click="insert(token)"
        >{{ token.label || token.key }}</button>
    </div>
    <div class="ldd-token-editor__preview">
        <b class="ldd-token-editor__preview-title">{{ $tc('ldd-design.tokenEditor.preview') }}</b>
        <div class="ldd-token-editor__preview-text">{{ preview }}</div>
    </div>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['update:modelValue'],

    props: {
        modelValue: { type: String, default: '' },
        /** [{ key, label, example }] */
        tokens: { type: Array, default: () => [] },
        rows: { type: Number, default: 8 },
        disabled: { type: Boolean, default: false },
    },

    computed: {
        preview() {
            const values = Object.fromEntries(this.tokens.map((token) => [token.key, token.example ?? `{${token.key}}`]));

            return String(this.modelValue || '').replace(/\{(\w+)\}/g, (match, key) => (key in values ? values[key] : match));
        },
    },

    methods: {
        insert(token) {
            const field = this.$refs.field;
            const text = `{${token.key}}`;
            const value = this.modelValue || '';
            const start = field ? field.selectionStart : value.length;
            const end = field ? field.selectionEnd : value.length;
            this.$emit('update:modelValue', value.slice(0, start) + text + value.slice(end));
            this.$nextTick(() => {
                if (field) {
                    field.focus();
                    field.setSelectionRange(start + text.length, start + text.length);
                }
            });
        },
    },
};
