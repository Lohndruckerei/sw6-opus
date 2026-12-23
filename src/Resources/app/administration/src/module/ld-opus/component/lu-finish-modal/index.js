/**
 * „Fertig“ bestätigen: sagt, wohin der Job weitergeht, und nimmt einen optionalen Hinweis für die nächste Station
 * auf (Vertrag: stepFinish.note, max. 1000 Zeichen). Der Hinweis landet im Protokoll und am nächsten Schritt.
 * 0.11 (N9): Hat der Schritt eine Prüfliste, steht sie hier zum Abhaken (lu-checklist); bei Pflicht geht „Fertig“ erst,
 * wenn alle Punkte abgehakt sind. „Abweichung“ (je Punkt oder unten) meldet statt „Fertig“ ein Problem
 * (Ereignis deviate mit den Schlüsseln, der Aufrufer öffnet „Problem melden“ mit check_failed).
 * Testtag 15.12. (A9): Mit quickCheck (Verpackung, Station mit Code shipping) stehen die Sollwerte nur als Übersicht da, ohne
 * Einzel-Haken; ein Knopf „Alles geprüft – weiter/fertig“ meldet fertig und schickt alle Punkte als geprüft mit (stepFinish.checklist
 * wie bisher, keine Vertragsänderung). Den Einzelnachweis trägt der Laufzettel. „Abweichung melden“ bleibt der zweite Weg.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.finish.title', 0, { number: jobNumber, station: stationName })" :variant="checklist ? 'large' : 'small'" @modal-close="$emit('close')">
    <mt-loader v-if="loading" size="24px" />

    <section v-if="checklist" class="lu-finish__checklist" :aria-label="$tc('ld-opus.checklist.title')">
        <h3 class="lu-finish__checklist-title">
            <mt-icon name="regular-check-square" size="16px" /> {{ $tc('ld-opus.checklist.title') }}
            <ldd-chip v-if="checklist.required" color="c1" :label="$tc('ld-opus.checklist.requiredChip')" :title="$tc('ld-opus.checklist.requiredHelp')" />
        </h3>
        <lu-checklist v-if="quickCheck" mode="overview" :checklist="checklist" />
        <lu-checklist v-else v-model="checked" :checklist="checklist" :step-id="stepId" :disabled="busy" @deviate="$emit('deviate', $event)" />
    </section>

    <p class="lu-finish__text">
        {{ nextStation
            ? $tc('ld-opus.finish.textNext', 0, { station: nextStation.name })
            : $tc('ld-opus.finish.textLast') }}
    </p>
    <!-- W-29 (Volltest 3): beim letzten Schritt kommt keine Maschine mehr, also kein Hinweisfeld -->
    <mt-textarea
        v-if="nextStation"
        v-model="note"
        :label="$tc('ld-opus.finish.noteLabel')"
        :help-text="$tc('ld-opus.finish.noteHelp')"
        :placeholder="$tc('ld-opus.finish.notePlaceholder')"
        :maxlength="1000"
    />
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <template #modal-footer>
        <mt-button v-if="checklist" class="lu-finish__deviate" variant="secondary" size="small" :disabled="busy" @click="$emit('deviate', [])">
            <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ $tc('ld-opus.checklist.deviateButton') }}
        </mt-button>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.checklist.finishBlocked'), disabled: !blockedByChecklist }"
            variant="primary"
            size="small"
            :disabled="busy || loading || blockedByChecklist"
            @click="confirm"
        >
            <template v-if="quickCheck && checklist">
                {{ nextStation
                    ? $tc('ld-opus.finish.allCheckedNext', 0, { station: nextStation.name })
                    : $tc('ld-opus.finish.allCheckedLast') }}
            </template>
            <template v-else>
                {{ nextStation
                    ? $tc('ld-opus.finish.buttonNext', 0, { station: nextStation.name })
                    : $tc('ld-opus.finish.buttonLast') }}
            </template>
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm', 'deviate'],

    props: {
        jobNumber: { type: String, required: true },
        stationName: { type: String, required: true },
        nextStation: { type: Object, default: null },
        busy: { type: Boolean, default: false },
        /** 0.11: step.checklist oder null; loading, solange die Station die Akte dafür lädt */
        checklist: { type: Object, default: null },
        loading: { type: Boolean, default: false },
        stepId: { type: String, default: null },
        error: { type: String, default: null },
        /** Testtag 15.12. (A9): Prüfliste ohne Einzel-Haken, ein Knopf „Alles geprüft“ (Verpackung) */
        quickCheck: { type: Boolean, default: false },
    },

    data() {
        return { note: '', checked: [] };
    },

    computed: {
        blockedByChecklist() {
            return !this.quickCheck && !!this.checklist?.required && this.checklist.items.some((i) => !this.checked.includes(i.key));
        },
    },

    methods: {
        confirm() {
            const keys = this.quickCheck && this.checklist ? this.checklist.items.map((i) => i.key) : this.checked;
            const checklist = this.checklist ? keys.map((key) => ({ key, ok: true })) : null;
            this.$emit('confirm', (this.nextStation && this.note.trim()) || null, checklist);
        },
    },
};
