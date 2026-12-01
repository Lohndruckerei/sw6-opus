import setupApi, { fieldErrors } from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/** Icons für Stationen (alle im Meteor Icon Kit vorhanden, DESIGN.md 6). */
const ICONS = ['regular-search', 'regular-file-export', 'regular-printer', 'regular-layer-group', 'regular-crop',
    'regular-archive', 'regular-truck', 'regular-cog', 'regular-sliders-v', 'regular-view-grid'];

/**
 * Station anlegen oder bearbeiten (0.2). Ohne ld_opus.admin nur lesen. Fehler aus 422 (meta.errors) stehen am Feld.
 * Ändern schickt nur geänderte Felder (PATCH).
 */
export default {
    template: `
<sw-modal :title="title" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.name" :label="$tc('ld-opus.setup.stations.fieldName')" :help-text="$tc('ld-opus.setup.stations.helpName')"
            :error="err('name')" :disabled="!canAdmin" required />
        <mt-text-field v-model="form.shortName" :label="$tc('ld-opus.setup.stations.fieldShortName')" :help-text="$tc('ld-opus.setup.stations.helpShortName')"
            :error="err('shortName')" :disabled="!canAdmin" :maxlength="8" required />
        <mt-select v-model="form.color" :label="$tc('ld-opus.setup.stations.fieldColor')" :help-text="$tc('ld-opus.setup.stations.helpColor')"
            :options="colorOptions" :error="err('color')" :disabled="!canAdmin" />
        <mt-select v-model="form.icon" :label="$tc('ld-opus.setup.stations.fieldIcon')" :help-text="$tc('ld-opus.setup.stations.helpIcon')"
            :options="iconOptions" :error="err('icon')" :disabled="!canAdmin" />
        <mt-number-field v-model="form.capacity" number-type="int" :min="1" :label="$tc('ld-opus.setup.stations.fieldCapacity')"
            :help-text="$tc('ld-opus.setup.stations.helpCapacity')" :error="err('capacity')" :disabled="!canAdmin" />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.stations.fieldActive')" :help-text="$tc('ld-opus.setup.stations.helpActive')" :disabled="!canAdmin" />
        <mt-switch v-model="form.inDefaultRoute" :label="$tc('ld-opus.setup.stations.fieldDefaultRoute')" :help-text="$tc('ld-opus.setup.stations.helpDefaultRoute')" :disabled="!canAdmin" />
        <mt-switch v-model="form.dataCheck" :label="$tc('ld-opus.setup.stations.fieldDataCheck')" :help-text="$tc('ld-opus.setup.stations.helpDataCheck')"
            :error="err('dataCheck')" :disabled="!canAdmin" />
        <p v-if="err('dataCheck')" class="lu-form__error">{{ errors.dataCheck }}</p>
        <mt-banner v-if="isNew === false && station.active && !form.active" variant="attention">
            {{ $tc('ld-opus.setup.stations.deactivateHint') }}
        </mt-banner>
    </div>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.stations.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'saved'],

    props: {
        station: { type: Object, required: true },
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        const s = this.station;
        return {
            form: {
                name: s.name || '',
                shortName: s.shortName || '',
                color: s.color || '',
                icon: s.icon || '',
                capacity: s.capacity ?? null,
                active: s.active ?? true,
                inDefaultRoute: s.inDefaultRoute ?? true,
                dataCheck: s.dataCheck ?? false,
            },
            errors: {},
            isSaving: false,
        };
    },

    computed: {
        isNew() {
            return !this.station.id;
        },
        title() {
            return this.isNew ? this.$tc('ld-opus.setup.stations.create') : this.station.name;
        },
        colorOptions() {
            return [
                { value: '', label: this.$tc('ld-opus.setup.stations.colorNone') },
                ...['c1', 'c2', 'c3', 'c4'].map((c) => ({ value: c, label: this.$tc(`ld-opus.setup.stations.colors.${c}`) })),
            ];
        },
        iconOptions() {
            return [{ value: '', label: this.$tc('ld-opus.setup.stations.iconNone') }, ...ICONS.map((i) => ({ value: i, label: i.replace('regular-', '') }))];
        },
        payload() {
            const f = this.form;
            return {
                name: f.name.trim(),
                shortName: f.shortName.trim(),
                color: f.color || null,
                icon: f.icon || null,
                capacity: f.capacity ? Number(f.capacity) : null,
                active: f.active,
                inDefaultRoute: f.inDefaultRoute,
                dataCheck: f.dataCheck,
            };
        },
        changes() {
            if (this.isNew) {
                return this.payload;
            }
            const s = this.station;
            return Object.fromEntries(Object.entries(this.payload).filter(([k, v]) => (s[k] ?? (k === 'inDefaultRoute' ? true : k === 'dataCheck' ? false : null)) !== v));
        },
        changed() {
            return Object.keys(this.changes).length > 0;
        },
    },

    methods: {
        err(field) {
            return this.errors[field] ? { detail: this.errors[field] } : null;
        },

        async save() {
            this.isSaving = true;
            this.errors = {};
            try {
                const saved = this.isNew
                    ? await setupApi.createStation(this.payload)
                    : await setupApi.updateStation(this.station.id, this.changes);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.stations.saved', 0, { name: saved.name }) });
                this.$emit('saved', saved);
            } catch (error) {
                const { status, detail } = apiError(error);
                if (status === 422) {
                    this.errors = fieldErrors(error);
                }
                this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.isSaving = false;
            }
        },
    },
};
