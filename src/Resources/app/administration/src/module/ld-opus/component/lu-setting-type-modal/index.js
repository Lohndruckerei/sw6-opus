import setupApi, { fieldErrors } from '../../service/setup-api';
import { apiError } from '../../service/opus-api';
import { foldUmlauts } from '../../format';

const { Mixin } = Shopware;

/** Vorschlag für einen technischen Schlüssel aus dem Namen, z. B. „WS+4C“ → „ws_4c“, „Max. Breite“ → „max_breite“. */
export function slug(text, pattern = 'option') {
    const base = foldUmlauts(text)
        .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '')
        .slice(0, 64);
    return pattern === 'setting' ? base.replace(/^[0-9_]+/, '') : base;
}

/**
 * Einstellungsart anlegen oder bearbeiten (0.7). Schlüssel und Typ sind nach dem Anlegen fest. Bei „Auswahl“ pflegt
 * man die Auswahlwerte (Schlüssel fest, Name je Sprache, aktiv); ein Wert, den noch eine Station oder Regel nutzt,
 * lässt sich nicht entfernen, nur deaktivieren (Server 422). Hilfetext mit Beispiel ist Pflicht laut DESIGN.md –
 * fehlt er, warnt der Dialog vor dem Speichern.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="isNew ? $tc('ld-opus.setup.settingTypes.create') : settingType.label" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.nameDe" :label="$tc('ld-opus.setup.settingTypes.fieldName')" :help-text="$tc('ld-opus.setup.settingTypes.helpName')"
            :error="err('name/de-DE') || err('name')" :disabled="!canAdmin" :maxlength="255" required @blur="suggestKey" />
        <mt-text-field v-model="form.nameEn" :label="$tc('ld-opus.setup.settingTypes.fieldNameEn')" :help-text="$tc('ld-opus.setup.settingTypes.helpNameEn')"
            :error="err('name/en-GB')" :disabled="!canAdmin" :maxlength="255" />
        <mt-text-field v-model="form.key" :label="$tc('ld-opus.setup.settingTypes.fieldKey')" :help-text="$tc('ld-opus.setup.settingTypes.helpKey')"
            :error="err('key')" :disabled="!canAdmin || !isNew" :maxlength="64" required />
        <mt-select v-model="form.kind" :label="$tc('ld-opus.setup.settingTypes.fieldKind')" :help-text="$tc('ld-opus.setup.settingTypes.helpKind')"
            :options="kindOptions" :error="err('kind')" :disabled="!canAdmin || !isNew" />
        <mt-text-field v-if="form.kind === 'number'" v-model="form.unit" :label="$tc('ld-opus.setup.settingTypes.fieldUnit')"
            :help-text="$tc('ld-opus.setup.settingTypes.helpUnit')" :error="err('unit')" :disabled="!canAdmin" :maxlength="16" />
    </div>

    <fieldset v-if="form.kind === 'select'" class="lu-setting-type-modal__options">
        <legend>
            {{ $tc('ld-opus.setup.settingTypes.optionsTitle') }}
            <sw-help-text :text="$tc('ld-opus.setup.settingTypes.helpOptions')" />
        </legend>
        <p v-if="err('options')" class="lu-form__error">{{ errors.options }}</p>
        <div v-for="(option, index) in form.options" :key="index" class="lu-setting-type-modal__option" :class="{ 'is--inactive': !option.active }">
            <mt-text-field v-model="option.nameDe" :label="$tc('ld-opus.setup.settingTypes.optionName')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionName')"
                :error="err('options/' + index + '/name/de-DE') || err('options/' + index + '/name')" :disabled="!canAdmin" :maxlength="255" @blur="suggestOptionKey(option)" />
            <mt-text-field v-model="option.nameEn" :label="$tc('ld-opus.setup.settingTypes.optionNameEn')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionNameEn')"
                :error="err('options/' + index + '/name/en-GB')" :disabled="!canAdmin" :maxlength="255" />
            <mt-text-field v-model="option.key" :label="$tc('ld-opus.setup.settingTypes.optionKey')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionKey')"
                :error="err('options/' + index + '/key')" :disabled="!canAdmin || option.saved" :maxlength="64" />
            <mt-switch v-model="option.active" :label="$tc('ld-opus.setup.settingTypes.optionActive')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionActive')" :disabled="!canAdmin" />
            <button v-if="canAdmin" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.settingTypes.optionRemove')" @click="form.options.splice(index, 1)">
                <mt-icon name="regular-trash" size="14px" />
            </button>
        </div>
        <mt-button v-if="canAdmin" variant="secondary" size="small" @click="addOption">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.settingTypes.optionAdd') }}
        </mt-button>
    </fieldset>

    <div class="lu-form">
        <mt-textarea v-model="form.helpDe" :label="$tc('ld-opus.setup.settingTypes.fieldHelp')" :help-text="$tc('ld-opus.setup.settingTypes.helpHelp')"
            :error="err('help/de-DE') || err('help')" :disabled="!canAdmin" :maxlength="1000" />
        <mt-textarea v-model="form.helpEn" :label="$tc('ld-opus.setup.settingTypes.fieldHelpEn')" :help-text="$tc('ld-opus.setup.settingTypes.helpHelpEn')"
            :error="err('help/en-GB')" :disabled="!canAdmin" :maxlength="1000" />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.settingTypes.fieldActive')" :help-text="$tc('ld-opus.setup.settingTypes.helpActive')" :disabled="!canAdmin" />
        <mt-switch v-model="form.reportDeviation" :label="$tc('ld-opus.setup.settingTypes.fieldReportDeviation')"
            :help-text="$tc('ld-opus.setup.settingTypes.helpReportDeviation')" :disabled="!canAdmin" />
        <mt-switch v-model="form.repeat" :label="$tc('ld-opus.setup.settingTypes.fieldRepeat')" :help-text="$tc('ld-opus.setup.settingTypes.helpRepeat')" :disabled="!canAdmin" />

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
    </div>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.settingTypes.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'saved'],

    props: {
        settingType: { type: Object, required: true },
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        const t = this.settingType;
        return {
            form: {
                key: t.key || '',
                kind: t.kind || 'select',
                nameDe: t.name?.['de-DE'] || '',
                nameEn: t.name?.['en-GB'] || '',
                unit: t.unit || '',
                helpDe: t.help?.['de-DE'] || '',
                helpEn: t.help?.['en-GB'] || '',
                active: t.active ?? true,
                repeat: t.repeat === true,
                reportDeviation: t.reportDeviation === true,
                options: (t.options || []).map((o) => ({
                    key: o.key, nameDe: o.name?.['de-DE'] || '', nameEn: o.name?.['en-GB'] || '', active: o.active !== false, saved: true,
                })),
            },
            errors: {},
            isSaving: false,
        };
    },

    computed: {
        isNew() {
            return !this.settingType.id;
        },
        kindOptions() {
            return ['select', 'number', 'bool', 'text'].map((k) => ({ value: k, label: this.$tc(`ld-opus.setup.settingTypes.kinds.${k}`) }));
        },
        payload() {
            const f = this.form;
            const translated = (de, en) => (de.trim() ? { 'de-DE': de.trim(), 'en-GB': en.trim() || null } : null);
            const payload = {
                name: { 'de-DE': f.nameDe.trim(), 'en-GB': f.nameEn.trim() || null },
                options: f.kind === 'select'
                    ? f.options.map((o) => ({ key: o.key.trim(), name: { 'de-DE': o.nameDe.trim(), 'en-GB': o.nameEn.trim() || null }, active: o.active }))
                    : [],
                unit: f.kind === 'number' ? (f.unit.trim() || null) : null,
                help: translated(f.helpDe, f.helpEn),
                active: f.active,
                repeat: f.repeat,
                reportDeviation: f.reportDeviation,
            };
            return this.isNew ? { key: f.key.trim(), kind: f.kind, ...payload } : payload;
        },
        changes() {
            if (this.isNew) {
                return this.payload;
            }
            const t = this.settingType;
            const before = {
                name: { 'de-DE': t.name?.['de-DE'] || '', 'en-GB': t.name?.['en-GB'] || null },
                options: (t.options || []).map((o) => ({ key: o.key, name: { 'de-DE': o.name?.['de-DE'] || '', 'en-GB': o.name?.['en-GB'] || null }, active: o.active !== false })),
                unit: t.unit ?? null,
                help: t.help ? { 'de-DE': t.help['de-DE'], 'en-GB': t.help['en-GB'] || null } : null,
                active: t.active,
                repeat: t.repeat === true,
                reportDeviation: t.reportDeviation === true,
            };
            return Object.fromEntries(Object.entries(this.payload).filter(([k, v]) => JSON.stringify(v) !== JSON.stringify(before[k])));
        },
        changed() {
            return Object.keys(this.changes).length > 0;
        },
        removedOptions() {
            const keys = this.form.options.map((o) => o.key);
            return (this.settingType.options || []).filter((o) => !keys.includes(o.key));
        },
        /** Warnungen beim Speichern (DESIGN.md 7.9). */
        warnings() {
            const list = [];
            if (!this.form.helpDe.trim()) {
                list.push(this.$tc('ld-opus.setup.settingTypes.warnNoHelp'));
            }
            if (this.form.kind === 'select' && !this.form.options.length) {
                list.push(this.$tc('ld-opus.setup.settingTypes.warnNoOptions'));
            }
            if (!this.isNew && this.settingType.inUse && this.removedOptions.length) {
                list.push(this.$tc('ld-opus.setup.settingTypes.warnRemoved', 0, { values: this.removedOptions.map((o) => o.label).join(', ') }));
            }
            if (!this.isNew && this.settingType.active && !this.form.active) {
                list.push(this.$tc('ld-opus.setup.settingTypes.warnDeactivate'));
            }
            return list;
        },
    },

    methods: {
        err(field) {
            return this.errors[field] ? { detail: this.errors[field] } : null;
        },

        suggestKey() {
            if (this.isNew && !this.form.key.trim()) {
                this.form.key = slug(this.form.nameDe, 'setting');
            }
        },

        suggestOptionKey(option) {
            if (!option.saved && !option.key.trim()) {
                option.key = slug(option.nameDe);
            }
        },

        addOption() {
            this.form.options.push({ key: '', nameDe: '', nameEn: '', active: true, saved: false });
        },

        async save() {
            this.isSaving = true;
            this.errors = {};
            try {
                const saved = this.isNew
                    ? await setupApi.createSettingType(this.payload)
                    : await setupApi.updateSettingType(this.settingType.id, this.changes);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.settingTypes.saved', 0, { name: saved.label }) });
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
