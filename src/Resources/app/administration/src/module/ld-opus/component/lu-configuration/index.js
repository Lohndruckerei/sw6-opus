/**
 * 0.32: aktuelle Konfiguration eines Auftrags (job.configuration), gemeinsam für das Fenster „Konfiguration“ und die Akte.
 * Weicht ein Wert ab, steht dahinter „bestellt: …“ mit Zeichen und Wort, also auch ohne Farbe erkennbar.
 */
export default {
    template: `
<dl class="lu-configuration">
    <template v-for="row in job.configuration || []" :key="row.key">
        <dt>{{ row.label }}</dt>
        <dd :class="{ 'is--changed': row.ordered !== null }">
            <mt-icon v-if="row.ordered !== null" name="regular-exclamation-triangle" size="12px" />
            <span>{{ row.value }}</span>
            <span v-if="row.ordered !== null" class="lu-ordered" :title="changedBy(row)">{{ $tc('ld-opus.configuration.ordered', 0, { value: row.ordered || '–' }) }}</span>
        </dd>
    </template>
</dl>`,

    props: {
        job: { type: Object, required: true },
    },

    methods: {
        changedBy(row) {
            return row.by ? this.$tc('ld-opus.configuration.changedBy', 0, { name: row.by }) : null;
        },
    },
};
