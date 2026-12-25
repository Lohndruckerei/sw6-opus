import { formatDateTime } from '../../../../ld-admin-design/format';

/**
 * 0.31: Anweisungen an die Kollegen (für alle Stationen und für diesen Schritt), gut sichtbar auf Karte und Akte. Nur intern.
 */
export default {
    template: `
<div v-if="entries.length" class="lu-instructions">
    <p v-for="entry in entries" :key="entry.key" class="lu-instructions__item" :title="entry.title">
        <mt-icon name="regular-exclamation-circle" size="16px" />
        <span><strong>{{ entry.label }}</strong> {{ entry.text }}</span>
    </p>
</div>`,

    props: {
        /** { text, by, at } oder null: Anweisung für alle Stationen */
        job: { type: Object, default: null },
        /** { text, by, at } oder null: Anweisung für diesen Schritt */
        step: { type: Object, default: null },
    },

    computed: {
        entries() {
            return [['step', this.step], ['job', this.job]].filter(([, value]) => value && value.text).map(([key, value]) => ({
                key,
                text: value.text,
                label: this.$tc(key === 'step' ? 'ld-opus.route.instructionHere' : 'ld-opus.route.instructionAllShort'),
                title: this.$tc('ld-opus.route.instructionBy', 0, { name: value.by?.name || '–', time: formatDateTime(value.at, { short: true }) }),
            }));
        },
    },
};
