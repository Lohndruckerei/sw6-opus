/**
 * U3 (umg-30-6): Bestätigung für „Alle gefilterten starten“ bzw. „Alle gefilterten fertig“ (Sammeldruck).
 * Zeigt, welche Jobs mitgehen und welche nicht (mit Grund, z. B. Prüfliste), beim Fertigmelden ein
 * gemeinsamer Hinweis für die nächste Station. Die Stationsansicht führt die Schritte danach einzeln aus (kein
 * Sammel-Endpunkt im Vertrag) und meldet, was nicht geklappt hat.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ text }}</p>
    <ul class="lu-bulk__list" :aria-label="$tc('ld-opus.bulk.included')">
        <li v-for="item in items" :key="item.stepId">
            <mt-icon :name="mode === 'start' ? 'regular-play' : 'regular-checkmark-s'" size="12px" />
            <strong>{{ item.job.jobNumber }}</strong>
            <span class="ldd-muted">{{ item.job.lineItem.label }}</span>
            <span v-if="mode === 'finish'" class="ldd-muted">
                → {{ item.nextStation ? item.nextStation.name : $tc('ld-opus.station.last') }}
            </span>
        </li>
    </ul>
    <template v-if="skipped.length">
        <p class="lu-finish__text lu-bulk__skipped-title">
            {{ $tc('ld-opus.bulk.skippedTitle', skipped.length, { n: skipped.length }) }}
        </p>
        <ul class="lu-bulk__list lu-bulk__list--skipped">
            <li v-for="entry in skipped" :key="entry.item.stepId">
                <mt-icon name="regular-minus-circle" size="12px" />
                <strong>{{ entry.item.job.jobNumber }}</strong>
                <span class="ldd-muted">{{ $tc('ld-opus.bulk.reason.' + entry.reason) }}</span>
            </li>
        </ul>
    </template>
    <mt-textarea
        v-if="hasNext"
        v-model="note"
        :label="$tc('ld-opus.finish.noteLabel')"
        :help-text="$tc('ld-opus.bulk.noteHelp')"
        :placeholder="$tc('ld-opus.finish.notePlaceholder')"
        :maxlength="1000"
    />
    <p v-if="progress" class="ldd-muted">{{ $tc('ld-opus.bulk.progress', 0, progress) }}</p>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="busy" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !items.length" @click="$emit('confirm', (hasNext && note.trim()) || null)">
            {{ $tc(mode === 'start' ? 'ld-opus.bulk.startButton' : 'ld-opus.bulk.finishButton', items.length, { n: items.length }) }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm'],

    props: {
        /** 'start' | 'finish' */
        mode: { type: String, required: true },
        stationName: { type: String, required: true },
        /** queueItems, die mitgehen */
        items: { type: Array, required: true },
        /** [{ item, reason }] – reason: checklist | notAllowed */
        skipped: { type: Array, default: () => [] },
        busy: { type: Boolean, default: false },
        /** { done, total } während der Ausführung */
        progress: { type: Object, default: null },
    },

    data() {
        return { note: '' };
    },

    computed: {
        /** W-29 (Volltest 3): Hinweisfeld nur, wenn mindestens ein Arbeitsauftrag noch an eine Maschine weitergeht */
        hasNext() {
            return this.mode === 'finish' && this.items.some((item) => item.nextStation);
        },
        title() {
            return this.$tc(this.mode === 'start' ? 'ld-opus.bulk.startTitle' : 'ld-opus.bulk.finishTitle', 0, { station: this.stationName });
        },
        text() {
            const n = this.items.length;
            return this.$tc(this.mode === 'start' ? 'ld-opus.bulk.startText' : 'ld-opus.bulk.finishText', n, { n, station: this.stationName });
        },
    },
};
