/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Dialog mit Grund (ab 4.4, DESIGN.md 7.27, Korrektur AD2): Zurückgeben, Problem melden, Anhalten, Lieferant wechseln, Stornieren, Notiz.
 * Ersetzt die gleich gebauten Dialoge in Ordo (lo-transition-modal, lo-complaint-action-modal), Opus (lu-reroute-modal, lu-problem-modal,
 * lu-note-modal) und Proba (lp-note-modal, lp-handover-modal). Fachliche Zusatzfelder kommen in den Slot.
 *
 *   <ldd-reason-modal
 *       v-if="askBack"
 *       :title="$tc('…backTitle')" :text="$tc('…backText')"
 *       :confirm-label="$tc('ldd-design.stationActions.back')"
 *       :presets="[{ value: 'data', label: 'Druckdaten fehlerhaft' }]"   // optional: Schnellauswahl, füllt das Feld
 *       :busy="saving" :error="error"
 *       @confirm="({ reason, preset }) => back(reason)" @close="askBack = false"
 *   >
 *       <mt-select v-model="target" … />   <!-- optional: Ziel, Prüfpunkte … -->
 *   </ldd-reason-modal>
 *
 * - `required` (Vorgabe true): ohne Text bleibt „Bestätigen“ gesperrt; Leerzeichen zählen nicht. `minLength` verlangt mehr Zeichen.
 * - `variant` 'primary' | 'critical' (Stornieren, Löschen). `canConfirm` = false sperrt zusätzlich (z. B. Ziel fehlt im Slot).
 * - Enter mit Strg (bzw. Cmd) bestätigt; Escape bzw. „Abbrechen“ schließt. Der Dialog schließt sich **nicht** selbst nach `confirm`:
 *   Das Plugin schließt ihn nach Erfolg (v-if) und zeigt bei Fehlern `error` an. So erscheint genau eine Erfolgsmeldung (7.26).
 */
export default {
    template: `
<sw-modal
    class="ldd-reason-modal"
    :class="lddDesignClass"
    :title="title"
    :variant="size"
    @modal-close="close"
>
    <p v-if="text" class="ldd-reason-modal__text">{{ text }}</p>
    <slot />
    <div v-if="presets.length" class="ldd-reason-modal__presets" role="group" :aria-label="$tc('ldd-design.reasonModal.presets')">
        <button
            v-for="item in presets"
            :key="item.value"
            type="button"
            class="ldd-filter"
            :class="{ 'is--active': preset === item.value }"
            :aria-pressed="preset === item.value ? 'true' : 'false'"
            @click="choose(item)"
        >{{ item.label }}</button>
    </div>
    <mt-textarea
        v-model="reason"
        class="ldd-reason-modal__field"
        :label="fieldLabel"
        :help-text="helpText || $tc('ldd-design.reasonModal.help')"
        :placeholder="placeholder || $tc('ldd-design.reasonModal.placeholder')"
        :required="required"
        :maxlength="maxlength"
        :error="error ? { detail: error } : null"
        @keydown.enter.ctrl.prevent="confirm"
        @keydown.enter.meta.prevent="confirm"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="busy" @click="close">{{ $tc('ldd-design.reasonModal.cancel') }}</mt-button>
        <mt-button :variant="variant" size="small" :disabled="!ready" :is-loading="busy" @click="confirm">
            {{ confirmLabel || $tc('ldd-design.reasonModal.confirm') }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body: Design-Tokens über lddDesignClass am Dialog (DESIGN.md 1)
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['confirm', 'close'],

    props: {
        title: { type: String, required: true },
        /** Ein Satz, was passiert (z. B. „Die Position geht zurück an die Datenprüfung.“) */
        text: { type: String, default: '' },
        /** Beschriftung des Feldes; Vorgabe „Grund“ bzw. „Grund (Pflicht)“ */
        label: { type: String, default: '' },
        helpText: { type: String, default: '' },
        placeholder: { type: String, default: '' },
        confirmLabel: { type: String, default: '' },
        variant: { type: String, default: 'primary', validator: (value) => ['primary', 'critical'].includes(value) },
        required: { type: Boolean, default: true },
        minLength: { type: Number, default: 0 },
        maxlength: { type: Number, default: 1000 },
        /** Schnellauswahl [{ value, label, text? }]: füllt das Feld mit `text` bzw. `label`; `preset` geht mit `confirm` heraus */
        presets: { type: Array, default: () => [] },
        /** Vorbelegung des Feldes */
        initial: { type: String, default: '' },
        busy: { type: Boolean, default: false },
        /** Fehlertext vom Server (bleibt im Dialog) */
        error: { type: String, default: null },
        /** zusätzliche Bedingung aus dem Slot (z. B. Ziel gewählt) */
        canConfirm: { type: Boolean, default: true },
        size: { type: String, default: 'small' },
    },

    data() {
        return { reason: this.initial, preset: null };
    },

    computed: {
        fieldLabel() {
            if (this.label) {
                return this.label;
            }

            return this.$tc(this.required ? 'ldd-design.reasonModal.labelRequired' : 'ldd-design.reasonModal.label');
        },

        ready() {
            const length = this.reason.trim().length;

            return !this.busy && this.canConfirm && (!this.required || length > 0) && length >= this.minLength;
        },
    },

    methods: {
        choose(item) {
            this.preset = this.preset === item.value ? null : item.value;
            if (this.preset) {
                this.reason = item.text || item.label;
            }
        },

        confirm() {
            if (!this.ready) {
                return;
            }
            this.$emit('confirm', { reason: this.reason.trim(), preset: this.preset });
        },

        close() {
            if (!this.busy) {
                this.$emit('close');
            }
        },
    },
};
