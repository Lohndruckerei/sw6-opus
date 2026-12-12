import { jobKindInfo, loadJobKinds } from '../../service/job-kinds';
import { colorTone } from '../../constants';

/**
 * 0.14: Chip der Job-Art (ND „Nachdruck“, REKLA „Reklamation“, eigene Arten) mit Name und Farbe aus der Einstellung
 * „Job-Arten“. Aussehen wie ldd-chip (getönt, Farbbalken links), aber mit der frei gewählten Farbe der Art statt c1–c4.
 * Mit Zähler (zweiter, dritter … Job derselben Art) steht die Zahl dahinter, z. B. „Nachdruck 2“.
 * Ohne Art (normale Produktion) zeigt der Chip nichts.
 */
export default {
    template: `
<span
    v-if="kind"
    class="ldd-chip lu-kind-chip"
    :class="toneClass"
    :style="{ '--ldd-t': info.color }"
    :title="title"
>
    <mt-icon class="ldd-chip__icon" :name="icon" size="12px" />
    <span class="ldd-chip__label">{{ label }}</span>
</span>`,

    props: {
        /** Kürzel der Art, z. B. „ND“; null = normale Produktion (kein Chip) */
        kind: { type: String, default: null },
        /** Zähler im Präfix (2, 3 …), null beim ersten */
        counter: { type: Number, default: null },
        /** Jobnummer für den Hilfetext, z. B. „ND2_270001 - 1“ */
        jobNumber: { type: String, default: null },
    },

    computed: {
        info() {
            return jobKindInfo(this.kind);
        },
        /** Dunkelmodus: lesbare Schrift auf sehr dunklen bzw. sehr hellen Datenfarben (colorTone). */
        toneClass() {
            const tone = colorTone(this.info.color);
            return tone ? `is--${tone}-color` : null;
        },
        icon() {
            return this.kind === 'REKLA' ? 'regular-exclamation-circle' : 'regular-repeat';
        },
        label() {
            return this.counter ? `${this.info.label} ${this.counter}` : this.info.label;
        },
        title() {
            // Drei Formen: ohne Zähler (erster Job), Zähler 2 („zweite“), ab 3 „{counter}.“ – vue-i18n wählt bei 0 / 1 / ≥ 2 die
            // Form 1 / 2 / 3. Der Parameter heißt bewusst nicht n oder count: die nähme vue-i18n 9 statt der Form als Zahl.
            const params = { label: this.info.label, code: this.kind, counter: this.counter || '' };
            const form = !this.counter ? 0 : (this.counter === 2 ? 1 : 2);
            const key = { REKLA: 'chipHelpComplaint', ND: 'chipHelpReprint' }[this.kind] || 'chipHelpOwn';
            const text = this.$tc(`ld-opus.kind.${key}`, form, params);
            // Ohne Jobnummer (z. B. Liste der Job-Arten) ohne den Satz „Jobnummer …“
            return this.jobNumber ? `${text} ${this.$tc('ld-opus.kind.chipHelpNumber', 0, { number: this.jobNumber })}` : text;
        },
    },

    created() {
        if (this.kind) {
            loadJobKinds();
        }
    },
};
