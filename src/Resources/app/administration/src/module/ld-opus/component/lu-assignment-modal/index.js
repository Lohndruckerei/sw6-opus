import setupApi, { fieldErrors } from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * Stationen eines Mitarbeiters zuordnen (Admin-API 0.5, PUT user/{userId}/stations). Ersetzt die ganze Zuordnung und
 * schickt den Stand mit, den der Planer gesehen hat. Hat ein anderer inzwischen geändert (409), zeigt der Dialog den
 * neuen Stand und lässt neu entscheiden; unbekannte Station (422) steht als Hinweis über der Liste.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.assign.modalTitle', 0, { name: user.name })" @modal-close="$emit('close')">
    <mt-banner v-if="user.seesAll" variant="info">
        {{ $tc('ld-opus.setup.assign.seesAllHint') }}
    </mt-banner>
    <mt-banner v-if="!user.active" variant="info">
        {{ $tc('ld-opus.setup.assign.inactiveHint') }}
    </mt-banner>
    <mt-banner v-if="conflict" variant="attention" :title="$tc('ld-opus.setup.assign.conflictTitle')">
        {{ conflict }}
    </mt-banner>
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <p v-if="!stations.length" class="ldd-muted">{{ $tc('ld-opus.setup.assign.noStations') }}</p>
    <div v-else class="lu-assignment-modal__stations" role="group" :aria-label="$tc('ld-opus.setup.assign.columnStations')">
        <mt-checkbox
            v-for="station in stations"
            :key="station.id"
            :checked="selected.includes(station.id)"
            :label="station.active === false ? $tc('ld-opus.setup.assign.inactiveStation', 0, { name: station.name }) : station.name"
            :help-text="$tc('ld-opus.setup.assign.stationHelp', 0, { name: station.name })"
            @update:checked="toggle(station.id, $event)"
        />
    </div>
    <p v-if="!selected.length && stations.length && !user.seesAll" class="ldd-muted lu-assignment-modal__hint">
        {{ $tc('ld-opus.setup.assign.emptySelection') }}
    </p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc('ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'saved', 'reload'],

    props: {
        user: { type: Object, required: true },
        stations: { type: Array, required: true },
    },

    data() {
        return {
            selected: [...this.user.stationIds],
            expected: [...this.user.stationIds],
            isSaving: false,
            conflict: null,
            error: null,
        };
    },

    computed: {
        changed() {
            return [...this.selected].sort().join() !== [...this.expected].sort().join();
        },
    },

    methods: {
        toggle(id, checked) {
            this.selected = checked ? [...new Set([...this.selected, id])] : this.selected.filter((entry) => entry !== id);
        },

        async save() {
            this.isSaving = true;
            this.error = null;
            try {
                // in Routen-Reihenfolge schicken, damit Protokoll und Liste gleich aussehen
                const ids = this.stations.map((station) => station.id).filter((id) => this.selected.includes(id));
                const user = await setupApi.setUserStations(this.user.userId, ids, this.expected);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.assign.saved', 0, { name: user.name }) });
                this.$emit('saved', user);
            } catch (error) {
                const { status, detail, meta } = apiError(error);
                if (status === 409 && meta?.assignment) {
                    // neuer Stand vom Server: als Grundlage übernehmen, Auswahl des Planers bleibt zum Vergleichen
                    this.expected = [...meta.assignment.stationIds];
                    this.conflict = detail || this.$tc('ld-opus.setup.assign.conflictText');
                    this.$emit('reload');
                } else if (status === 422) {
                    this.error = Object.values(fieldErrors(error)).join(' ') || detail;
                } else {
                    this.error = detail || this.$tc('ld-opus.errors.action');
                }
            } finally {
                this.isSaving = false;
            }
        },
    },
};
