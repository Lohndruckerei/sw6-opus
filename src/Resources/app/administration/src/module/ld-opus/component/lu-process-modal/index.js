import setupApi, { fieldErrors } from '../../service/setup-api';
import { apiError } from '../../service/opus-api';
import { cleanChecklist } from '../lu-checklist-editor';

import { ROUTE_LEVELS } from '../../constants';

const { Mixin } = Shopware;

/**
 * Prozess anlegen oder bearbeiten (0.7). Ohne ld_opus.admin nur lesen. Fehler aus 422 stehen am Feld, Ändern schickt
 * nur geänderte Felder. Die Standardstation kann erst gewählt werden, wenn dem Prozess Stationen gehören (das
 * legt man an der Station fest). Warnungen sagen vor dem Speichern, was sich für neue Jobs ändert.
 * 0.11 (N9): Prüfliste des Prozesses (lu-checklist-editor) und „Prüfliste ist Pflicht“; Änderungen gelten für alle
 * Schritte, die noch nicht fertig sind.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="isNew ? $tc('ld-opus.setup.processes.create') : process.label" variant="large" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.nameDe" :label="$tc('ld-opus.setup.processes.fieldName')" :help-text="$tc('ld-opus.setup.processes.helpName')"
            :error="err('name/de-DE') || err('name')" :disabled="!canAdmin" :maxlength="255" required />
        <mt-text-field v-model="form.nameEn" :label="$tc('ld-opus.setup.processes.fieldNameEn')" :help-text="$tc('ld-opus.setup.processes.helpNameEn')"
            :error="err('name/en-GB')" :disabled="!canAdmin" :maxlength="255" />
        <mt-select v-model="form.mode" :label="$tc('ld-opus.setup.processes.fieldMode')" :help-text="$tc('ld-opus.setup.processes.helpMode')"
            :options="modeOptions" :error="err('mode')" :disabled="!canAdmin" />
        <mt-select v-model="form.defaultStationId" :label="$tc('ld-opus.setup.processes.fieldDefault')" :help-text="$tc('ld-opus.setup.processes.helpDefault')"
            :options="stationOptions" :error="err('defaultStationId')" :disabled="!canAdmin || !stations.length" />
        <p v-if="!stations.length" class="ldd-muted lu-form__hint">{{ $tc('ld-opus.setup.processes.defaultLater') }}</p>
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.processes.fieldActive')" :help-text="$tc('ld-opus.setup.processes.helpActive')" :disabled="!canAdmin" />

        <mt-select v-model="form.routeLevel" :label="$tc('ld-opus.setup.routeLevel.label')" :help-text="$tc('ld-opus.setup.routeLevel.helpProcess')"
            :options="routeLevelOptions" :error="err('routeLevel')" :disabled="!canAdmin" />
        <section class="lu-process-modal__fields" :aria-label="$tc('ld-opus.setup.processes.fieldFields')">
            <h3 class="lu-process-modal__checklist-title">
                <mt-icon name="regular-sliders-v" size="16px" /> {{ $tc('ld-opus.setup.processes.fieldFields') }}
                <sw-help-text :text="$tc('ld-opus.setup.processes.helpFields')" />
            </h3>
            <ol v-if="form.fields.length" class="lu-process-modal__field-list">
                <li v-for="(key, index) in form.fields" :key="key">
                    <span>{{ fieldLabel(key) }}</span>
                    <template v-if="canAdmin">
                        <button type="button" class="lu-setup__move" :disabled="index === 0" :aria-label="$tc('ld-opus.actions.moveUp', 0, { station: fieldLabel(key) })" @click="moveField(index, -1)">
                            <mt-icon name="regular-chevron-up-s" size="14px" />
                        </button>
                        <button type="button" class="lu-setup__move" :disabled="index === form.fields.length - 1" :aria-label="$tc('ld-opus.actions.moveDown', 0, { station: fieldLabel(key) })" @click="moveField(index, 1)">
                            <mt-icon name="regular-chevron-down-s" size="14px" />
                        </button>
                        <button type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.processes.fieldRemove', 0, { name: fieldLabel(key) })" @click="form.fields.splice(index, 1)">
                            <mt-icon name="regular-trash" size="14px" />
                        </button>
                    </template>
                </li>
            </ol>
            <p v-else class="ldd-muted">{{ $tc('ld-opus.setup.processes.fieldsNone') }}</p>
            <mt-select v-if="canAdmin && fieldOptions.length" :key="'add-' + form.fields.length" :model-value="null" :label="$tc('ld-opus.setup.processes.fieldAdd')"
                :help-text="$tc('ld-opus.setup.processes.fieldAddHelp')" :options="fieldOptions" @update:model-value="addField" />
            <p v-if="fieldsError" class="lu-form__error">{{ fieldsError }}</p>
        </section>

        <section class="lu-process-modal__checklist" :aria-label="$tc('ld-opus.checklist.edit.title')">
            <h3 class="lu-process-modal__checklist-title">
                <mt-icon name="regular-check-square" size="16px" /> {{ $tc('ld-opus.checklist.edit.title') }}
                <sw-help-text :text="$tc('ld-opus.checklist.edit.titleHelp')" />
            </h3>
            <p class="ldd-muted">{{ $tc('ld-opus.checklist.edit.intro') }}</p>
            <mt-switch v-if="form.checklist.length" v-model="form.checklistRequired" :label="$tc('ld-opus.checklist.edit.required')"
                :help-text="$tc('ld-opus.checklist.edit.requiredHelp')" :disabled="!canAdmin" />
            <lu-checklist-editor :items="form.checklist" :setting-types="settingTypes" :option-groups="optionGroups" :processes="processes"
                :errors="errors" :disabled="!canAdmin" />
            <p v-if="err('checklist')" class="lu-form__error">{{ errors.checklist }}</p>
        </section>

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
        <mt-banner v-if="!isNew && changedBase" variant="info">{{ $tc('ld-opus.setup.processes.onlyNewJobs') }}</mt-banner>
        <mt-banner v-if="!isNew && changedChecklist" variant="info">{{ $tc('ld-opus.checklist.edit.openSteps') }}</mt-banner>
    </div>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.processes.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'saved'],

    props: {
        process: { type: Object, required: true },
        /** Stationen dieses Prozesses (für die Standardstation) */
        stations: { type: Array, default: () => [] },
        canAdmin: { type: Boolean, default: false },
        /** 0.11: alle Prozesse (Umleit-Vorschlag der Prüfpunkte) */
        processes: { type: Array, default: () => [] },
    },

    data() {
        const p = this.process;
        return {
            form: {
                nameDe: p.name?.['de-DE'] || '',
                nameEn: p.name?.['en-GB'] || '',
                mode: p.mode || 'required',
                defaultStationId: p.defaultStationId || '',
                active: p.active ?? true,
                checklist: JSON.parse(JSON.stringify(p.checklist || [])),
                checklistRequired: p.checklistRequired ?? true,
                routeLevel: p.routeLevel || 'view',
                fields: [...(p.fields || [])],
            },
            errors: {},
            isSaving: false,
            settingTypes: [],
            optionGroups: [],
        };
    },

    computed: {
        isNew() {
            return !this.process.id;
        },
        modeOptions() {
            return ['required', 'rule'].map((m) => ({ value: m, label: this.$tc(`ld-opus.setup.processes.modes.${m}`) }));
        },
        routeLevelOptions() {
            return ROUTE_LEVELS.map((level) => ({ value: level, label: this.$tc(`ld-opus.setup.routeLevel.levels.${level}`) }));
        },
        fieldOptions() {
            return this.settingTypes.filter((t) => t.active !== false && !this.form.fields.includes(t.key)).map((t) => ({ value: t.key, label: t.label }));
        },
        fieldsError() {
            const path = Object.keys(this.errors).find((key) => key === 'fields' || key.startsWith('fields/'));
            return path ? this.errors[path] : null;
        },
        stationOptions() {
            return [
                { value: '', label: this.$tc('ld-opus.setup.processes.defaultNone') },
                ...this.stations.map((s) => ({ value: s.id, label: s.active === false ? this.$tc('ld-opus.setup.stations.inactiveStation', 0, { name: s.name }) : s.name })),
            ];
        },
        payload() {
            const f = this.form;
            const payload = {
                name: { 'de-DE': f.nameDe.trim(), 'en-GB': f.nameEn.trim() || null },
                mode: f.mode,
                active: f.active,
            };
            if (!this.isNew) {
                payload.defaultStationId = f.defaultStationId || null;
            }
            payload.checklist = cleanChecklist(f.checklist);
            payload.checklistRequired = f.checklistRequired;
            payload.routeLevel = f.routeLevel;
            payload.fields = [...f.fields];
            return payload;
        },
        changes() {
            if (this.isNew) {
                return this.payload;
            }
            const p = this.process;
            const before = {
                name: { 'de-DE': p.name?.['de-DE'] || '', 'en-GB': p.name?.['en-GB'] || null },
                mode: p.mode,
                active: p.active,
                defaultStationId: p.defaultStationId || null,
                checklist: cleanChecklist(p.checklist),
                checklistRequired: p.checklistRequired ?? true,
                routeLevel: p.routeLevel || 'view',
                fields: p.fields || [],
            };
            return Object.fromEntries(Object.entries(this.payload).filter(([k, v]) => JSON.stringify(v) !== JSON.stringify(before[k])));
        },
        changed() {
            return Object.keys(this.changes).length > 0;
        },
        changedChecklist() {
            return 'checklist' in this.changes || 'checklistRequired' in this.changes;
        },
        changedBase() {
            return Object.keys(this.changes).some((k) => !['checklist', 'checklistRequired', 'routeLevel', 'fields'].includes(k));
        },
        /** Warnungen beim Speichern (DESIGN.md 7.9): was sich für neue Jobs ändert. */
        warnings() {
            const list = [];
            const p = this.process;
            if (!this.isNew && p.active && !this.form.active) {
                list.push(this.$tc('ld-opus.setup.processes.warnDeactivate'));
            }
            if (!this.isNew && p.mode === 'rule' && this.form.mode === 'required') {
                list.push(this.$tc('ld-opus.setup.processes.warnRequired'));
            }
            if (!this.isNew && p.mode === 'required' && this.form.mode === 'rule') {
                list.push(this.$tc('ld-opus.setup.processes.warnRule'));
            }
            if (this.stations.length > 1 && !this.form.defaultStationId) {
                list.push(this.$tc('ld-opus.setup.processes.warnNoDefault'));
            }
            if (this.form.active && this.stations.length && !this.stations.some((s) => s.active !== false)) {
                list.push(this.$tc('ld-opus.setup.processes.warnNoActive'));
            }
            if (!this.isNew && (p.checklistRequired ?? true) && !this.form.checklistRequired && this.form.checklist.length) {
                list.push(this.$tc('ld-opus.checklist.edit.warnOptional'));
            }
            if (!this.isNew && (p.checklist || []).length && !this.form.checklist.length) {
                list.push(this.$tc('ld-opus.checklist.edit.warnRemoved'));
            }
            return list;
        },
    },

    async created() {
        // Auswahlhilfen für die Prüfpunkte; ohne sie bleiben Einstellung leer bzw. Gruppe frei
        const [types, conditions] = await Promise.all([
            setupApi.settingTypes().catch(() => ({ settingTypes: [] })),
            setupApi.conditions().catch(() => ({ vocabulary: { options: [] } })),
        ]);
        this.settingTypes = types.settingTypes || [];
        this.optionGroups = conditions.vocabulary?.options || [];
    },

    methods: {
        err(field) {
            return this.errors[field] ? { detail: this.errors[field] } : null;
        },

        fieldLabel(key) {
            return this.settingTypes.find((t) => t.key === key)?.label || key;
        },

        addField(key) {
            if (key && !this.form.fields.includes(key)) {
                this.form.fields.push(key);
            }
        },

        moveField(index, delta) {
            const [key] = this.form.fields.splice(index, 1);
            this.form.fields.splice(index + delta, 0, key);
        },

        async save() {
            this.isSaving = true;
            this.errors = {};
            try {
                const saved = this.isNew
                    ? await setupApi.createProcess(this.payload)
                    : await setupApi.updateProcess(this.process.id, this.changes);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.processes.saved', 0, { name: saved.label }) });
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
