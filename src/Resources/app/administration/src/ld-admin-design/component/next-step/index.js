/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Weiter-Knopf (ab 4.10, DESIGN.md 7.38, Testtag 20.12.): **ein** Hauptknopf je Station und Akte, überall gleich in Aussehen, Platz und Name.
 *
 *   <ldd-next-step
 *       :next="{ label: 'Verpackung', stationIds: ['…'], final: false }"      <!-- aus Ordo `forward.next` (Vertrag 5.13/1.39) -->
 *       :targets="[{ key: 'back', label: 'Datenprüfung', reasonRequired: true }]"   <!-- Verzweigungen (back/move) -->
 *       :checks="[{ key: 'ok', label: 'Alles geprüft', required: true }]"            <!-- Prüfpunkte im Dialog (optional) -->
 *       :substeps="[{ key: 'start', label: 'Start', icon: 'regular-play', done: started }]"
 *       :requires-substeps="true" :compact="false" :busy="saving"
 *       @substep="key => …" @next="({ target, reason, checks }) => …" />
 *
 * - **Name:** „Weiter an <Station>“ (`next.label`); an der letzten Station (`next.final`) „Abschließen“; kompakt in Listenzeilen „Weiter“
 *   (Tooltip mit dem vollen Namen). Eigene Namen wie „Für Produktion freigeben“ oder „Fertig“ gibt es nicht mehr.
 * - **Dialog:** nur wenn nötig (Prüfpunkte, mehrere Ziele oder Pflichtnotiz); sonst führt der Klick direkt aus. Aufbau immer gleich:
 *   Titel · Kurzinfo (`text`) · Prüfpunkte · Ziel (nur bei Verzweigung, Vorgabe = Regelweg) · Notiz · Abbrechen / Bestätigen.
 *   Weicht das Ziel vom Regelweg ab oder verlangt es `reasonRequired`, ist die Notiz Pflicht.
 * - **Nebenschritte** (`substeps`, z. B. Start, Prüfung beginnen): sekundäre Knöpfe links neben dem Hauptknopf, nur bis `done`. Mit
 *   `requires-substeps` bleibt der Hauptknopf gesperrt (Tooltip nennt den Grund), bis alle erledigt sind.
 * - Slot `checks` für eigene Prüffelder im Dialog; dann sperrt `can-confirm` = false die Bestätigung.
 * - **Sicher nach außen (ab 4.13, 7.42 A3):** `outbound="den Kunden"` (wer es erreicht: Kunde, Lieferant) erzwingt den Dialog mit Hinweis „Geht an …“; nichts steht
 *   auf „senden“ vorbelegt, die Bestätigung nennt die Handlung. `consequence` sagt, was danach passiert („Geht danach automatisch an Mimaki A“, A2); ohne Angabe
 *   zeigt der Dialog „Danach: {Station}“ aus `next.label`.
 * Die Komponente ruft nichts auf: sie meldet `next` mit `{ target, reason, checks }`; `target` ist `null` beim Regelweg, sonst `{ key, … }`.
 * Das Plugin führt aus und schließt den Dialog nicht selbst (`@next`, danach `busy`/`error`); `error` bleibt im Dialog sichtbar.
 */
export default {
    template: `
<div class="ldd-next-step" :class="[lddDesignClass, { 'is--compact': compact, 'is--truncate': truncate }]">
    <mt-button
        v-for="step in openSubsteps"
        :key="step.key"
        size="small"
        variant="secondary"
        class="ldd-next-step__sub"
        :disabled="busy || !!step.disabled"
        @click="$emit('substep', step.key)"
    >
        <mt-icon v-if="step.icon" :name="step.icon" size="12px" />
        {{ step.label }}
    </mt-button>
    <mt-button
        size="small"
        variant="primary"
        class="ldd-next-step__main is--main"
        :disabled="busy || blocked || !!disabled"
        :is-loading="busy"
        v-tooltip="{ message: tooltipText, disabled: !tooltipText, showOnDisabledElements: true }"
        @click="start"
    >
        <mt-icon :name="final ? 'regular-checkmark' : 'regular-long-arrow-right'" size="12px" />
        <span class="ldd-next-step__label">{{ buttonText }}</span>
    </mt-button>

    <ldd-reason-modal
        v-if="open"
        :title="dialogTitle"
        :text="dialogText"
        :confirm-label="confirmText"
        :required="noteRequired"
        :label="$tc('ldd-design.nextStep.note')"
        :can-confirm="checksOk && canConfirm"
        :busy="busy"
        :error="error"
        @confirm="confirm"
        @close="open = false"
    >
        <p v-if="outbound" class="ldd-next-step__outbound" role="alert">
            <mt-icon name="regular-envelope" size="14px" />
            <span>{{ $tc('ldd-design.nextStep.outbound', 0, { recipient: outbound }) }}</span>
        </p>
        <fieldset v-if="checks.length" class="ldd-next-step__checks">
            <legend>{{ $tc('ldd-design.nextStep.checks') }}</legend>
            <label v-for="check in checks" :key="check.key" class="ldd-next-step__check">
                <input v-model="checked[check.key]" type="checkbox" />
                <span>{{ check.label }}<em v-if="check.required !== false"> *</em></span>
            </label>
        </fieldset>
        <slot name="checks" />
        <fieldset v-if="choices.length > 1" class="ldd-next-step__targets">
            <legend>{{ $tc('ldd-design.nextStep.target') }}</legend>
            <label v-for="choice in choices" :key="choice.id" class="ldd-next-step__target">
                <input v-model="chosen" type="radio" :value="choice.id" />
                <span>{{ choice.label }}<em v-if="choice.id === 'default'"> {{ $tc('ldd-design.nextStep.default') }}</em></span>
            </label>
        </fieldset>
    </ldd-reason-modal>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['next', 'substep'],

    props: {
        /** { label, stationIds?, final? } – Regelweg (Ordo `forward.next`) */
        next: { type: Object, required: true },
        /** Abweichende Ziele [{ key, label, reasonRequired?, … }] (Ordo `back`/`move` targets oder eigene, z. B. Reklamation) */
        targets: { type: Array, default: () => [] },
        /** Prüfpunkte im Dialog [{ key, label, required? }] */
        checks: { type: Array, default: () => [] },
        substeps: { type: Array, default: () => [] },
        requiresSubsteps: { type: Boolean, default: false },
        /** Ein Satz im Dialog, was passiert */
        text: { type: String, default: '' },
        /** Notiz auch beim Regelweg verlangen (Ordo `reasonRequired` an forward) */
        reasonRequired: { type: Boolean, default: false },
        compact: { type: Boolean, default: false },
        /** 4.20: voller Name, bei wenig Platz mit „…“ gekürzt und im Tooltip (Arbeitskarte) */
        truncate: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        /** Fehlertext vom Server; bleibt im Dialog */
        error: { type: String, default: null },
        /** zusätzliche Bedingung aus dem Slot `checks` */
        canConfirm: { type: Boolean, default: true },
        /** wer es erreicht („den Kunden“, „den Lieferanten“): erzwingt den Dialog mit Hinweis (7.42 A3) */
        outbound: { type: String, default: '' },
        /** was danach passiert (7.42 A2); Vorgabe „Danach: {Station}“ */
        consequence: { type: String, default: '' },
        /** Dialog erzwingen, auch ohne Prüfpunkte und Ziele */
        dialog: { type: Boolean, default: false },
    },

    data() {
        return { open: false, checked: {}, chosen: 'default' };
    },

    computed: {
        final() {
            return !!this.next?.final;
        },

        label() {
            return this.next?.label || '';
        },

        dialogText() {
            const after = this.consequence || (this.final || !this.label ? '' : this.$tc('ldd-design.nextStep.after', 0, { station: this.label }));

            return [this.text, after].filter(Boolean).join(' ');
        },

        buttonText() {
            if (this.final) {
                return this.$tc('ldd-design.nextStep.finish');
            }

            return this.compact ? this.$tc('ldd-design.nextStep.short') : this.$tc('ldd-design.nextStep.to', 0, { station: this.label });
        },

        dialogTitle() {
            return this.final ? this.$tc('ldd-design.nextStep.finish') : this.$tc('ldd-design.nextStep.to', 0, { station: this.label });
        },

        confirmText() {
            const choice = this.choice;

            return choice && choice.id !== 'default'
                ? this.$tc('ldd-design.nextStep.to', 0, { station: choice.label })
                : this.dialogTitle;
        },

        openSubsteps() {
            return this.substeps.filter((step) => !step.done);
        },

        blocked() {
            return this.requiresSubsteps && this.openSubsteps.length > 0;
        },

        tooltipText() {
            if (this.blocked) {
                return this.$tc('ldd-design.nextStep.firstDo', 0, { step: this.openSubsteps[0].label });
            }

            return (this.compact || this.truncate) && !this.final ? this.$tc('ldd-design.nextStep.to', 0, { station: this.label }) : '';
        },

        choices() {
            return [
                { id: 'default', label: this.label || this.$tc('ldd-design.nextStep.finish') },
                ...this.targets.map((target) => ({ id: target.key, label: target.label || target.key, target })),
            ];
        },

        choice() {
            return this.choices.find((item) => item.id === this.chosen) || this.choices[0];
        },

        deviates() {
            return this.choice.id !== 'default';
        },

        noteRequired() {
            return this.reasonRequired || (this.deviates && this.choice.target?.reasonRequired !== false);
        },

        checksOk() {
            return this.checks.every((check) => check.required === false || this.checked[check.key]);
        },

        needsDialog() {
            return this.dialog || !!this.outbound || this.checks.length > 0 || !!this.$slots.checks || this.targets.length > 0 || this.reasonRequired;
        },
    },

    methods: {
        closeDialog() {
            this.open = false;
        },

        start() {
            if (!this.needsDialog) {
                this.$emit('next', { target: null, reason: '', checks: {} });

                return;
            }
            this.chosen = 'default';
            this.checked = {};
            this.open = true;
        },

        confirm({ reason }) {
            this.$emit('next', {
                target: this.deviates ? this.choice.target : null,
                reason,
                checks: { ...this.checked },
            });
        },
    },
};
