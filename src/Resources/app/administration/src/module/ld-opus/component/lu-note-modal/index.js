/**
 * Bestätigung mit Text (Freigeben nach Problem, Schritt überspringen, Sammelform): Satz, was passiert, Textfeld mit Hilfe,
 * Knopf, der sagt, was passiert. Mit `required` ist der Text Pflicht (z. B. Grund fürs Überspringen).
 * Welle 5 (DESIGN.md 7.27): gebaut auf ldd-reason-modal der Vorlage (Strg+Enter, Pflichtprüfung, Fehler im Dialog).
 */
export default {
    template: `
<ldd-reason-modal
    class="lu-modal"
    :title="title"
    :text="text"
    :label="label"
    :help-text="help"
    :placeholder="placeholder"
    :confirm-label="button"
    :variant="variant === 'critical' ? 'critical' : 'primary'"
    :required="required"
    :busy="busy"
    :error="error"
    @confirm="({ reason }) => $emit('confirm', reason || null)"
    @close="$emit('close')"
/>`,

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
};
