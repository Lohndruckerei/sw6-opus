import setupApi, { fieldErrors } from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

import { ROUTE_LEVELS } from '../../constants';

const { Mixin } = Shopware;

/** Icons für Stationen (alle im Meteor Icon Kit vorhanden, DESIGN.md 6). */
const ICONS = ['regular-search', 'regular-file-export', 'regular-printer', 'regular-layer-group', 'regular-crop',
    'regular-archive', 'regular-truck', 'regular-cog', 'regular-sliders-v', 'regular-view-grid'];

const clone = (value) => JSON.parse(JSON.stringify(value ?? null));
const MARK_KEY = /^[a-z0-9][a-z0-9_.-]{0,63}$/;

/**
 * Station anlegen oder bearbeiten (0.2, 0.6 Stände, 0.7 Stations-Editor). Drei Reiter:
 * - Allgemein: Name, Kürzel, Prozess, Kapazität, Stände für Ordo (statusOnStart/statusOnFinish) …
 * - Fähigkeiten und Vorgaben: je Einstellungsart, was die Station kann (Filter der Maschinenwahl) und welcher Wert
 *   gilt, wenn keine Regel etwas setzt.
 * - Vorlagen: benannte Sätze Einstellungen („Quick Set“), in Stufe 1 nur gepflegt.
 * Ohne ld_opus.admin nur lesen. Fehler aus 422 (meta.errors) stehen am Feld und am Reiter; Ändern schickt nur
 * geänderte Felder (PATCH; capabilities, defaults, presets ersetzen jeweils das Ganze).
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="large" @modal-close="$emit('close')">
    <ldd-tabs class="lu-station-modal__tabs" :items="tabItems" :active="tab" :aria-label="title" @select="tab = $event" />

    <div v-show="tab === 'general'" class="lu-form lu-form--grid">
        <mt-text-field v-model="form.name" :label="$tc('ld-opus.setup.stations.fieldName')" :help-text="$tc('ld-opus.setup.stations.helpName')"
            :error="err('name')" :disabled="!canAdmin" required />
        <mt-text-field v-model="form.shortName" :label="$tc('ld-opus.setup.stations.fieldShortName')" :help-text="$tc('ld-opus.setup.stations.helpShortName')"
            :error="err('shortName')" :disabled="!canAdmin" :maxlength="8" required />
        <mt-select v-if="processes.length" v-model="form.processId" :label="$tc('ld-opus.setup.stations.fieldProcess')"
            :help-text="$tc('ld-opus.setup.stations.helpProcess')" :options="processOptions" :error="err('processId')" :disabled="!canAdmin" />
        <mt-number-field v-model="form.capacity" number-type="int" :min="1" :label="$tc('ld-opus.setup.stations.fieldCapacity')"
            :help-text="$tc('ld-opus.setup.stations.helpCapacity')" :error="err('capacity')" :disabled="!canAdmin" />
        <mt-select v-model="form.color" :label="$tc('ld-opus.setup.stations.fieldColor')" :help-text="$tc('ld-opus.setup.stations.helpColor')"
            :options="colorOptions" :error="err('color')" :disabled="!canAdmin" />
        <mt-select v-model="form.icon" :label="$tc('ld-opus.setup.stations.fieldIcon')" :help-text="$tc('ld-opus.setup.stations.helpIcon')"
            :options="iconOptions" :error="err('icon')" :disabled="!canAdmin" />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.stations.fieldActive')" :help-text="$tc('ld-opus.setup.stations.helpActive')" :disabled="!canAdmin" />
        <mt-select v-model="form.routeLevel" :label="$tc('ld-opus.setup.routeLevel.label')" :help-text="$tc('ld-opus.setup.routeLevel.helpStation')"
            :options="routeLevelOptions" :error="err('routeLevel')" :disabled="!canAdmin" />
        <mt-switch v-if="!processes.length" v-model="form.inDefaultRoute" :label="$tc('ld-opus.setup.stations.fieldDefaultRoute')"
            :help-text="$tc('ld-opus.setup.stations.helpDefaultRoute')" :disabled="!canAdmin" />
        <mt-switch v-model="form.dataCheck" :label="$tc('ld-opus.setup.stations.fieldDataCheck')" :help-text="$tc('ld-opus.setup.stations.helpDataCheck')"
            :error="err('dataCheck')" :disabled="!canAdmin" />
        <mt-switch v-model="form.shipping" :label="$tc('ld-opus.setup.stations.fieldShipping')" :help-text="$tc('ld-opus.setup.stations.helpShipping')"
            :error="err('shipping')" :disabled="!canAdmin" />
        <mt-switch v-model="form.gangs" :label="$tc('ld-opus.setup.stations.fieldGangs')"
            :help-text="$tc(form.shipping ? 'ld-opus.setup.stations.helpGangsShipping' : 'ld-opus.setup.stations.helpGangs')"
            :error="err('gangs')" :disabled="!canAdmin || form.shipping" />

        <fieldset class="lu-station-modal__marks">
            <legend>
                {{ $tc('ld-opus.setup.stations.marksTitle') }}
                <sw-help-text :text="$tc('ld-opus.setup.stations.helpMarks')" />
            </legend>
            <mt-text-field v-model="form.startKey" :label="$tc('ld-opus.setup.stations.fieldStartKey')" :help-text="$tc('ld-opus.setup.stations.helpStartKey')"
                :error="err('statusOnStart/key') || err('statusOnStart')" :disabled="!canAdmin" :maxlength="64" />
            <mt-text-field v-model="form.startLabel" :label="$tc('ld-opus.setup.stations.fieldStartLabel')" :help-text="$tc('ld-opus.setup.stations.helpStartLabel')"
                :error="err('statusOnStart/label')" :disabled="!canAdmin" :maxlength="255" />
            <mt-text-field v-model="form.finishKey" :label="$tc('ld-opus.setup.stations.fieldFinishKey')" :help-text="$tc('ld-opus.setup.stations.helpFinishKey')"
                :error="err('statusOnFinish/key') || err('statusOnFinish')" :disabled="!canAdmin" :maxlength="64" />
            <mt-text-field v-model="form.finishLabel" :label="$tc('ld-opus.setup.stations.fieldFinishLabel')" :help-text="$tc('ld-opus.setup.stations.helpFinishLabel')"
                :error="err('statusOnFinish/label')" :disabled="!canAdmin" :maxlength="255" />
        </fieldset>
    </div>

    <div v-show="tab === 'capabilities'" class="lu-station-modal__settings">
        <p class="ldd-muted">{{ $tc('ld-opus.setup.stations.capabilitiesIntro') }}</p>
        <p v-if="!types.length" class="ldd-muted">{{ $tc('ld-opus.setup.stations.noSettingTypes') }}</p>
        <table v-else class="lu-setup__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-opus.setup.settingTypes.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnCapability') }} <sw-help-text :text="$tc('ld-opus.setup.stations.helpCapability')" /></th>
                    <th>{{ $tc('ld-opus.setup.stations.columnDefault') }} <sw-help-text :text="$tc('ld-opus.setup.stations.helpDefault')" /></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="type in types" :key="type.key" :class="{ 'is--inactive': !type.active }">
                    <td>
                        <strong>{{ type.label }}</strong>
                        <sw-help-text v-if="type.helpText" :text="type.helpText" />
                        <small class="ldd-muted lu-station-modal__key">{{ type.key }}</small>
                    </td>
                    <td>
                        <div v-if="type.kind === 'select'" class="lu-station-modal__values">
                            <mt-checkbox
                                v-for="option in visibleOptions(type, capabilityValues(type))"
                                :key="option.key"
                                :checked="capabilityValues(type).includes(option.key)"
                                :label="option.label"
                                :help-text="$tc('ld-opus.setup.stations.helpCapabilityValue', 0, { value: option.label, station: form.name || '…' })"
                                :disabled="!canAdmin"
                                @update:checked="toggleValue(type, option.key, $event)"
                            />
                        </div>
                        <div v-else-if="type.kind === 'number'" class="lu-station-modal__range">
                            <mt-number-field :model-value="capability(type).min ?? null" number-type="float" :label="$tc('ld-opus.setup.stations.min')"
                                :help-text="$tc('ld-opus.setup.stations.helpMin', 0, { name: type.label })" :disabled="!canAdmin" @update:model-value="setRange(type, 'min', $event)" />
                            <mt-number-field :model-value="capability(type).max ?? null" number-type="float" :label="$tc('ld-opus.setup.stations.max')"
                                :help-text="$tc('ld-opus.setup.stations.helpMax', 0, { name: type.label })" :disabled="!canAdmin" @update:model-value="setRange(type, 'max', $event)" />
                        </div>
                        <mt-select v-else-if="type.kind === 'bool'" :model-value="boolCapability(type)" :label="$tc('ld-opus.setup.stations.columnCapability')"
                            :help-text="$tc('ld-opus.setup.stations.helpBool', 0, { name: type.label })" :options="boolOptions" :disabled="!canAdmin"
                            @update:model-value="setBool(type, $event)" />
                        <span v-else class="ldd-muted">{{ $tc('ld-opus.setup.stations.textNoCapability') }}</span>
                        <p v-if="err('capabilities/' + type.key)" class="lu-form__error">{{ errors['capabilities/' + type.key] }}</p>
                    </td>
                    <td>
                        <lu-setting-value
                            :setting-type="type"
                            :model-value="form.defaults[type.key] ?? null"
                            :label="$tc('ld-opus.setup.stations.columnDefault')"
                            :help-text="$tc('ld-opus.setup.stations.helpDefaultValue', 0, { name: type.label })"
                            :error="err('defaults/' + type.key)"
                            :disabled="!canAdmin"
                            @update:model-value="setDefault(type, $event)"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div v-show="tab === 'presets'" class="lu-station-modal__presets">
        <p class="ldd-muted">{{ $tc('ld-opus.setup.stations.presetsIntro') }}</p>
        <mt-card
            v-for="(preset, index) in form.presets"
            :key="preset.uid"
            :title="preset.name || $tc('ld-opus.setup.stations.presetNew')"
            :position-identifier="'lu-station-preset-' + index"
        >
            <div class="lu-form lu-form--grid">
                <mt-text-field v-model="preset.name" :label="$tc('ld-opus.setup.stations.presetName')" :help-text="$tc('ld-opus.setup.stations.helpPresetName')"
                    :error="err('presets/' + index + '/name')" :disabled="!canAdmin" :maxlength="255" required />
                <lu-setting-value
                    v-for="type in types"
                    :key="type.key"
                    :setting-type="type"
                    :model-value="preset.settings[type.key] ?? null"
                    :label="type.label"
                    :help-text="type.helpText || $tc('ld-opus.setup.stations.helpPresetValue', 0, { name: type.label })"
                    :error="err('presets/' + index + '/settings/' + type.key)"
                    :disabled="!canAdmin"
                    @update:model-value="setPresetValue(preset, type, $event)"
                />
            </div>
            <mt-button v-if="canAdmin" variant="secondary" size="small" @click="form.presets.splice(index, 1)">
                <mt-icon name="regular-trash" size="14px" /> {{ $tc('ld-opus.setup.stations.presetRemove') }}
            </mt-button>
        </mt-card>
        <p v-if="!form.presets.length" class="ldd-muted">{{ $tc('ld-opus.setup.stations.presetsEmpty') }}</p>
        <mt-button v-if="canAdmin" variant="secondary" size="small" :disabled="!types.length" @click="addPreset">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.stations.presetAdd') }}
        </mt-button>
    </div>

    <div class="lu-station-modal__warnings">
        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
    </div>

    <div v-if="relocating">
        <lu-relocate-modal
            :station-id="station.id"
            :station-name="station.name"
            :intro="workText"
            button="ld-opus.relocate.buttonDeactivate"
            @close="relocating = false"
            @done="relocated"
        />
    </div>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save()">
            {{ $tc(isNew ? 'ld-opus.setup.stations.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'saved'],

    props: {
        station: { type: Object, required: true },
        canAdmin: { type: Boolean, default: false },
        /** 0.7: alle Prozesse; leer = Kern vor 0.7 bzw. Testdaten → Schalter „im Standardweg“ wie bisher */
        processes: { type: Array, default: () => [] },
        /** 0.7: alle Einstellungsarten (auch inaktive, damit vorhandene Werte sichtbar bleiben) */
        settingTypes: { type: Array, default: () => [] },
    },

    data() {
        const s = this.station;
        let uid = 0;
        return {
            tab: 'general',
            form: {
                name: s.name || '',
                shortName: s.shortName || '',
                color: s.color || '',
                icon: s.icon || '',
                capacity: s.capacity ?? null,
                active: s.active ?? true,
                routeLevel: s.routeLevel || '',
                inDefaultRoute: s.inDefaultRoute ?? true,
                dataCheck: s.dataCheck ?? false,
                shipping: s.shipping ?? false,
                gangs: s.gangs ?? false,
                processId: s.processId || '',
                startKey: s.statusOnStart?.key || '',
                startLabel: s.statusOnStart?.label || '',
                finishKey: s.statusOnFinish?.key || '',
                finishLabel: s.statusOnFinish?.label || '',
                capabilities: clone(s.capabilities || {}),
                defaults: clone(s.defaults || {}),
                presets: (s.presets || []).map((p) => ({ uid: (uid += 1), id: p.id, name: p.name, settings: clone(p.settings || {}) })),
            },
            nextUid: uid + 1,
            errors: {},
            // 0.31: Abschalten mit offener Arbeit → erst verlegen
            relocating: false,
            workText: '',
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
        /** Aktive Einstellungsarten und inaktive, für die an der Station schon etwas steht. */
        types() {
            const used = new Set([...Object.keys(this.form.capabilities), ...Object.keys(this.form.defaults),
                ...this.form.presets.flatMap((p) => Object.keys(p.settings))]);
            return this.settingTypes.filter((t) => t.active || used.has(t.key));
        },
        tabItems() {
            const has = (prefix) => Object.keys(this.errors).some((k) => k.startsWith(prefix));
            return [
                { name: 'general', label: this.$tc('ld-opus.setup.stations.tabGeneral'), icon: 'regular-cog',
                    warn: Object.keys(this.errors).some((k) => !k.startsWith('capabilities') && !k.startsWith('defaults') && !k.startsWith('presets')),
                    warnText: this.$tc('ld-opus.setup.stations.tabError') },
                { name: 'capabilities', label: this.$tc('ld-opus.setup.stations.tabCapabilities'), icon: 'regular-sliders-v',
                    count: Object.keys(this.form.capabilities).length || null,
                    warn: has('capabilities') || has('defaults'), warnText: this.$tc('ld-opus.setup.stations.tabError') },
                { name: 'presets', label: this.$tc('ld-opus.setup.stations.tabPresets'), icon: 'regular-layer-group',
                    count: this.form.presets.length || null, warn: has('presets'), warnText: this.$tc('ld-opus.setup.stations.tabError') },
            ];
        },
        processOptions() {
            const own = this.isNew ? [{ value: '', label: this.$tc('ld-opus.setup.stations.processOwn') }] : [];
            return [...own, ...this.processes.map((p) => ({
                value: p.id,
                label: `${p.label} · ${this.$tc(`ld-opus.setup.processes.modes.${p.mode}`)}${p.active ? '' : ` – ${this.$tc('ld-opus.setup.inactive')}`}`,
            }))];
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
        boolOptions() {
            return [
                { value: '', label: this.$tc('ld-opus.setup.stations.boolAny') },
                { value: 'yes', label: this.$tc('ld-opus.setup.stations.boolYes') },
                { value: 'no', label: this.$tc('ld-opus.setup.stations.boolNo') },
            ];
        },
        payload() {
            const f = this.form;
            const mark = (key, label) => (key.trim() || label.trim() ? { key: key.trim(), label: label.trim() } : null);
            const payload = {
                name: f.name.trim(),
                shortName: f.shortName.trim(),
                color: f.color || null,
                icon: f.icon || null,
                capacity: f.capacity ? Number(f.capacity) : null,
                active: f.active,
                routeLevel: f.routeLevel || null,
                dataCheck: f.dataCheck,
                shipping: f.shipping,
                // 0.26: nie zusammen mit shipping (sonst 422, Pfad gangs)
                gangs: f.gangs && !f.shipping,
                statusOnStart: mark(f.startKey, f.startLabel),
                statusOnFinish: mark(f.finishKey, f.finishLabel),
            };
            if (this.processes.length) {
                if (f.processId) {
                    payload.processId = f.processId;
                }
                payload.capabilities = clone(f.capabilities);
                payload.defaults = clone(f.defaults);
                payload.presets = f.presets.map((p) => ({ id: p.id || null, name: p.name.trim(), settings: clone(p.settings) }));
            } else {
                payload.inDefaultRoute = f.inDefaultRoute;
            }
            return payload;
        },
        routeLevelOptions() {
            const inherited = this.processes.find((p) => p.id === this.form.processId)?.routeLevel || 'view';
            return [
                { value: '', label: this.$tc('ld-opus.setup.routeLevel.inherit', 0, { level: this.$tc(`ld-opus.setup.routeLevel.levels.${inherited}`) }) },
                ...ROUTE_LEVELS.map((level) => ({ value: level, label: this.$tc(`ld-opus.setup.routeLevel.levels.${level}`) })),
            ];
        },
        changes() {
            if (this.isNew) {
                return this.payload;
            }
            const s = this.station;
            const before = {
                name: s.name, shortName: s.shortName, color: s.color ?? null, icon: s.icon ?? null, capacity: s.capacity ?? null,
                active: s.active, routeLevel: s.routeLevel ?? null, dataCheck: s.dataCheck ?? false, shipping: s.shipping ?? false, gangs: s.gangs ?? false, inDefaultRoute: s.inDefaultRoute ?? true,
                statusOnStart: s.statusOnStart ?? null, statusOnFinish: s.statusOnFinish ?? null,
                processId: s.processId, capabilities: s.capabilities || {}, defaults: s.defaults || {},
                presets: (s.presets || []).map((p) => ({ id: p.id, name: p.name, settings: p.settings || {} })),
            };
            const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
            return Object.fromEntries(Object.entries(this.payload).filter(([k, v]) => !same(v, before[k])));
        },
        changed() {
            return Object.keys(this.changes).length > 0;
        },
        /** Warnungen beim Speichern (DESIGN.md 7.9): was fehlt und wo, was sich für neue Jobs ändert. */
        warnings() {
            const list = [];
            const f = this.form;
            const s = this.station;
            if (!this.isNew && s.active && !f.active) {
                list.push(this.$tc('ld-opus.setup.stations.deactivateHint'));
            }
            const markIncomplete = (key, label) => (key.trim() || label.trim()) && (!key.trim() || !label.trim());
            if (markIncomplete(f.startKey, f.startLabel) || markIncomplete(f.finishKey, f.finishLabel)) {
                list.push(this.$tc('ld-opus.setup.stations.warnMarkIncomplete'));
            }
            if ([f.startKey, f.finishKey].some((k) => k.trim() && !MARK_KEY.test(k.trim()))) {
                list.push(this.$tc('ld-opus.setup.stations.warnMarkKey'));
            }
            if (!this.isNew && this.processes.length && s.processId && f.processId !== s.processId) {
                const old = this.processes.find((p) => p.id === s.processId);
                list.push(this.$tc(old?.defaultStationId === s.id ? 'ld-opus.setup.stations.warnMoveDefault' : 'ld-opus.setup.stations.warnMove', 0, { process: old?.label || '–' }));
            }
            if (f.presets.some((p) => !p.name.trim())) {
                list.push(this.$tc('ld-opus.setup.stations.warnPresetName'));
            }
            if (f.presets.some((p) => !Object.keys(p.settings).length)) {
                list.push(this.$tc('ld-opus.setup.stations.warnPresetEmpty'));
            }
            // Vorgabe, die die eigene Fähigkeit ausschließt: die Maschinenwahl würde die Station dafür nie wählen
            const conflicting = this.types.filter((t) => t.kind === 'select' && f.defaults[t.key] && f.capabilities[t.key]?.values
                && !f.capabilities[t.key].values.includes(f.defaults[t.key]));
            if (conflicting.length) {
                list.push(this.$tc('ld-opus.setup.stations.warnDefaultCapability', 0, { names: conflicting.map((t) => t.label).join(', ') }));
            }
            return list;
        },
    },

    methods: {
        err(field) {
            return this.errors[field] ? { detail: this.errors[field] } : null;
        },

        capability(type) {
            return this.form.capabilities[type.key] || {};
        },

        capabilityValues(type) {
            return this.capability(type).values || [];
        },

        visibleOptions(type, selected) {
            return (type.options || []).filter((o) => o.active !== false || selected.includes(o.key));
        },

        /** Leere Auswahl = keine Einschränkung (Schlüssel fällt weg; der Vertrag verlangt mindestens einen Wert). */
        toggleValue(type, key, checked) {
            const current = this.capabilityValues(type);
            const values = checked ? [...new Set([...current, key])] : current.filter((v) => v !== key);
            const ordered = (type.options || []).map((o) => o.key).filter((k) => values.includes(k));
            this.setCapability(type, ordered.length ? { values: ordered } : null);
        },

        setRange(type, field, value) {
            const next = { ...this.capability(type) };
            if (value === null || value === '' || Number.isNaN(Number(value))) {
                delete next[field];
            } else {
                next[field] = Number(value);
            }
            this.setCapability(type, Object.keys(next).length ? next : null);
        },

        boolCapability(type) {
            const c = this.form.capabilities[type.key];
            return c ? (c.supported ? 'yes' : 'no') : '';
        },

        setBool(type, value) {
            this.setCapability(type, value ? { supported: value === 'yes' } : null);
        },

        setCapability(type, capability) {
            const next = { ...this.form.capabilities };
            if (capability) {
                next[type.key] = capability;
            } else {
                delete next[type.key];
            }
            this.form.capabilities = next;
        },

        setDefault(type, value) {
            const next = { ...this.form.defaults };
            if (value === null) {
                delete next[type.key];
            } else {
                next[type.key] = value;
            }
            this.form.defaults = next;
        },

        setPresetValue(preset, type, value) {
            const next = { ...preset.settings };
            if (value === null) {
                delete next[type.key];
            } else {
                next[type.key] = value;
            }
            preset.settings = next;
        },

        addPreset() {
            this.form.presets.push({ uid: this.nextUid, id: null, name: '', settings: clone(this.form.defaults) });
            this.nextUid += 1;
        },

        /** 0.31 §7: Arbeit ist verlegt, jetzt abschalten; was nicht ging, nennt der Server mit Satz. */
        async relocated() {
            this.relocating = false;
            await this.$nextTick();
            this.save(true);
        },

        async save(afterRelocate = false) {
            this.isSaving = true;
            this.errors = {};
            try {
                const saved = this.isNew
                    ? await setupApi.createStation(this.payload)
                    : await setupApi.updateStation(this.station.id, this.changes);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.stations.saved', 0, { name: saved.name }) });
                this.$emit('saved', saved);
            } catch (error) {
                const { status, code, detail } = apiError(error);
                if (code === 'OPUS__STATION_HAS_WORK' && afterRelocate !== true) {
                    this.workText = detail;
                    this.relocating = true;
                    return;
                }
                if (status === 422) {
                    this.errors = fieldErrors(error);
                    const first = Object.keys(this.errors)[0] || '';
                    if (/^(capabilities|defaults)/.test(first)) {
                        this.tab = 'capabilities';
                    } else if (first.startsWith('presets')) {
                        this.tab = 'presets';
                    } else if (first) {
                        this.tab = 'general';
                    }
                }
                this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.isSaving = false;
            }
        },
    },
};
