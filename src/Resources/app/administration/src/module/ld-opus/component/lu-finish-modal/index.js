/**
 * „Fertig“ bestätigen: sagt, wohin der Job weitergeht, und nimmt einen optionalen Hinweis für die nächste Station
 * auf (Vertrag: stepFinish.note, max. 1000 Zeichen). Der Hinweis landet im Protokoll und am nächsten Schritt.
 */
export default {
    template: `
<sw-modal :title="$tc('ld-opus.finish.title', 0, { number: jobNumber, station: stationName })" variant="small" @modal-close="$emit('close')">
    <p class="lu-finish__text">
        {{ nextStation
            ? $tc('ld-opus.finish.textNext', 0, { station: nextStation.name })
            : $tc('ld-opus.finish.textLast') }}
    </p>
    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.finish.noteLabel')"
        :help-text="$tc('ld-opus.finish.noteHelp')"
        :placeholder="$tc('ld-opus.finish.notePlaceholder')"
        :maxlength="1000"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy" @click="$emit('confirm', note.trim() || null)">
            {{ nextStation
                ? $tc('ld-opus.finish.buttonNext', 0, { station: nextStation.name })
                : $tc('ld-opus.finish.buttonLast') }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'confirm'],

    props: {
        jobNumber: { type: String, required: true },
        stationName: { type: String, required: true },
        nextStation: { type: Object, default: null },
        busy: { type: Boolean, default: false },
    },

    data() {
        return { note: '' };
    },
};
