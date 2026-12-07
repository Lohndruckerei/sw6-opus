import { jobKindInfo, loadJobKinds } from '../../service/job-kinds';

/**
 * 0.14: Chip der Job-Art (ND „Nachdruck“, REKLA „Reklamation“, eigene Arten) mit Name und Farbe aus der Einstellung
 * „Job-Arten“. Aussehen wie lu-chip (getönt, Farbbalken links), aber mit der frei gewählten Farbe der Art statt c1–c4.
 * Mit Zähler (zweiter, dritter … Job derselben Art) steht die Zahl dahinter, z. B. „Nachdruck 2“.
 * Ohne Art (normale Produktion) zeigt der Chip nichts.
 */
export default {
    template: `
<span
    v-if="kind"
    class="lu-chip lu-kind-chip"
    :style="{ '--lu-t': info.color }"
    :title="title"
>
    <mt-icon class="lu-chip__icon" :name="icon" size="12px" />
    <span class="lu-chip__label">{{ label }}</span>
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
        icon() {
            return this.kind === 'REKLA' ? 'regular-exclamation-circle' : 'regular-repeat';
        },
        label() {
            return this.counter ? `${this.info.label} ${this.counter}` : this.info.label;
        },
        title() {
            const params = { label: this.info.label, code: this.kind, n: this.counter || 1, number: this.jobNumber || '' };
            // Drei Formen: ohne Zähler (erster Job), Zähler 2 („zweite“), ab 3 „{n}.“ – vue-i18n wählt bei 0 / 1 / ≥ 2 die Form 1 / 2 / 3
            const form = !this.counter ? 0 : (this.counter === 2 ? 1 : 2);
            if (this.kind === 'REKLA') {
                return this.$tc('ld-opus.kind.chipHelpComplaint', form, params);
            }
            return this.$tc(this.kind === 'ND' ? 'ld-opus.kind.chipHelpReprint' : 'ld-opus.kind.chipHelpOwn', form, params);
        },
    },

    created() {
        if (this.kind) {
            loadJobKinds();
        }
    },
};
