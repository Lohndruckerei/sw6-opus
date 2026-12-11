/** Felder je Aktionstyp (Vertrag admin-routing.schema.json#/$defs/action). */
const FIELDS = {
    addStation: ['stationId', 'note'],
    removeStation: ['stationId'],
    replaceStation: ['stationId', 'withStationId', 'note'],
    setNote: ['stationId', 'note'],
    setPriority: ['value'],
    // 0.7: Absicht (Prozesse, Einstellungen) und Maschinenwahl
    addProcess: ['processId', 'note'],
    removeProcess: ['processId'],
    setSetting: ['processId', 'settingKey', 'value'],
    // 0.10 (N11): Wert aus der Bestellung (Optionsgruppe oder Material), optional mit Zuordnungstabelle
    setSettingFromOrder: ['processId', 'settingKey', 'source', 'map'],
    preferStation: ['stationId'],
    excludeStation: ['stationId'],
};

/** Reihenfolge in der Auswahl: zuerst die neuen Prozessaktionen, Stationsaktionen wie vor 0.7 dahinter. */
const PROCESS_TYPES = ['addProcess', 'removeProcess', 'setSetting', 'setSettingFromOrder', 'preferStation', 'excludeStation'];
const SETTING_TYPES = ['setSetting', 'setSettingFromOrder'];
const STATION_TYPES = ['addStation', 'removeStation', 'replaceStation', 'setNote', 'setPriority'];

/**
 * Eine Aktion im Regel-Editor. 0.2: Station hinzufügen, entfernen, ersetzen, Hinweis setzen, Priorität setzen.
 * 0.7: Prozess hinzufügen/entfernen, Einstellung setzen, Station bevorzugen/ausschließen (Maschinenwahl).
 * 0.10: Einstellung aus der Bestellung (Quelle Optionsgruppe oder Material, Zuordnungstabelle in lu-order-map).
 * Arbeitet direkt auf dem Aktionsobjekt des Editors; überflüssige Felder werden beim Wechsel des Typs entfernt.
 * Ohne Prozesse (Kern vor 0.7, Testdaten) gibt es nur die Stationsaktionen.
 */
export default {
    template: `
<div class="lu-action">
    <span class="lu-action__pos">{{ index + 1 }}</span>
    <div class="lu-action__fields">
        <mt-select v-model="action.type" :label="$tc('ld-opus.setup.act.type')" :help-text="$tc('ld-opus.setup.act.typeHelp')"
            :options="typeOptions" :error="err('/type')" :disabled="disabled" @update:model-value="cleanup" />
        <mt-select v-if="has('processId')" v-model="action.processId" :label="$tc('ld-opus.setup.act.process')"
            :help-text="$tc(isSettingAction ? 'ld-opus.setup.act.processSettingHelp' : 'ld-opus.setup.act.processHelp')"
            :options="processOptions" :error="err('/processId')" :disabled="disabled" />
        <mt-select v-if="has('stationId')" v-model="action.stationId"
            :label="$tc(action.type === 'replaceStation' ? 'ld-opus.setup.act.replaceStation' : 'ld-opus.setup.act.station')"
            :help-text="$tc(stationHelp)" :options="stationOptions" :error="err('/stationId')" :disabled="disabled" />
        <mt-select v-if="has('withStationId')" v-model="action.withStationId" :label="$tc('ld-opus.setup.act.withStation')"
            :help-text="$tc('ld-opus.setup.act.withStationHelp')" :options="stationOptions" :error="err('/withStationId')" :disabled="disabled" />
        <mt-select v-if="has('settingKey')" v-model="action.settingKey" :label="$tc('ld-opus.setup.act.setting')"
            :help-text="$tc('ld-opus.setup.act.settingHelp')" :options="settingOptions" :error="err('/settingKey')" :disabled="disabled"
            @update:model-value="onSettingKey" />
        <lu-setting-value v-if="action.type === 'setSetting' && settingType" v-model="action.value" :setting-type="settingType"
            :label="$tc('ld-opus.setup.act.settingValue')" :help-text="settingType.helpText || $tc('ld-opus.setup.act.settingValueHelp')"
            :error="err('/value')" :disabled="disabled" />
        <template v-if="action.type === 'setSettingFromOrder'">
            <mt-select :model-value="sourceType" :label="$tc('ld-opus.setup.act.sourceType')" :help-text="$tc('ld-opus.setup.act.sourceTypeHelp')"
                :options="sourceTypeOptions" :error="err('/source/type') || err('/source')" :disabled="disabled" @update:model-value="setSourceType" />
            <mt-select v-if="sourceType === 'option'" :model-value="action.source.group || ''" :label="$tc('ld-opus.setup.act.sourceGroup')"
                :help-text="$tc('ld-opus.setup.act.sourceGroupHelp')" :options="groupOptions" :error="err('/source/group')" :disabled="disabled"
                @update:model-value="setGroup" />
            <p v-if="settingType" class="ldd-muted lu-action__hint">{{ $tc('ld-opus.setup.act.fromOrderKinds.' + settingType.kind) }}</p>
            <p v-if="settingType && settingType.repeat" class="ldd-muted lu-action__hint">
                <mt-icon name="regular-repeat" size="12px" /> {{ $tc('ld-opus.setup.act.fromOrderRepeat') }}
            </p>
            <lu-order-map v-if="settingType && sourceReady" class="lu-action__map" :action="action" :setting-type="settingType"
                :vocabulary="vocabulary" :errors="errors" :path="path" :disabled="disabled" />
        </template>
        <mt-text-field v-if="has('note')" v-model="action.note"
            :label="$tc(action.type === 'setNote' ? 'ld-opus.setup.act.noteRequired' : 'ld-opus.setup.act.note')"
            :help-text="$tc(action.type === 'addProcess' ? 'ld-opus.setup.act.processNoteHelp' : 'ld-opus.setup.act.noteHelp')"
            :maxlength="500" :error="err('/note')" :disabled="disabled" />
        <mt-number-field v-if="action.type === 'setPriority'" v-model="action.value" number-type="int" :label="$tc('ld-opus.setup.act.priority')"
            :help-text="$tc('ld-opus.setup.act.priorityHelp')" :error="err('/value')" :disabled="disabled" />
        <p v-if="hint" class="ldd-muted lu-action__hint">{{ hint }}</p>
    </div>
    <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.act.remove')" @click="$emit('remove')">
        <mt-icon name="regular-trash" size="14px" />
    </button>
</div>`,

    emits: ['remove'],

    props: {
        action: { type: Object, required: true },
        index: { type: Number, required: true },
        stations: { type: Array, default: () => [] },
        /** 0.7: Prozesse und Einstellungsarten; leer = nur Stationsaktionen */
        processes: { type: Array, default: () => [] },
        settingTypes: { type: Array, default: () => [] },
        /** 0.10: Auswahlhilfe aus routing/conditions (Optionsgruppen mit Werten, Materialien) */
        vocabulary: { type: Object, default: () => ({ calculation: [], material: [], options: [] }) },
        errors: { type: Object, default: () => ({}) },
        path: { type: String, required: true },
        disabled: { type: Boolean, default: false },
    },

    computed: {
        typeOptions() {
            const types = this.processes.length || PROCESS_TYPES.includes(this.action.type) ? [...PROCESS_TYPES, ...STATION_TYPES] : STATION_TYPES;
            return types.map((t) => ({ value: t, label: this.$tc(`ld-opus.setup.act.types.${t}`) }));
        },
        stationOptions() {
            const process = (s) => this.processes.find((p) => p.id === s.processId)?.label;
            return this.stations.map((s) => ({
                value: s.id,
                label: `${s.name} (${s.shortName})${process(s) ? ` · ${process(s)}` : ''}${s.active ? '' : ` – ${this.$tc('ld-opus.setup.inactive')}`}`,
            }));
        },
        processOptions() {
            return this.processes.map((p) => ({
                value: p.id,
                label: `${p.label} · ${this.$tc(`ld-opus.setup.processes.modes.${p.mode}`)}${p.active ? '' : ` – ${this.$tc('ld-opus.setup.inactive')}`}`,
            }));
        },
        settingOptions() {
            return this.settingTypes
                .filter((t) => t.active || t.key === this.action.settingKey)
                .map((t) => ({ value: t.key, label: `${t.label}${t.active ? '' : ` – ${this.$tc('ld-opus.setup.inactive')}`}` }));
        },
        isSettingAction() {
            return SETTING_TYPES.includes(this.action.type);
        },
        sourceType() {
            return this.action.source?.type || '';
        },
        sourceTypeOptions() {
            return ['option', 'material'].map((t) => ({ value: t, label: this.$tc(`ld-opus.setup.act.sourceTypes.${t}`) }));
        },
        /** Optionsgruppen aus der Auswahlhilfe; eine gespeicherte, dort unbekannte Gruppe bleibt wählbar (Vertrag: group frei). */
        groupOptions() {
            const groups = (this.vocabulary.options || []).map((g) => ({ value: g.group, label: `${g.label} (${g.group})` }));
            const current = this.action.source?.group;
            return current && !groups.some((g) => g.value === current) ? [{ value: current, label: current }, ...groups] : groups;
        },
        sourceReady() {
            return this.sourceType === 'material' || (this.sourceType === 'option' && !!this.action.source.group);
        },
        settingType() {
            return this.settingTypes.find((t) => t.key === this.action.settingKey) || null;
        },
        stationHelp() {
            return {
                preferStation: 'ld-opus.setup.act.preferHelp',
                excludeStation: 'ld-opus.setup.act.excludeHelp',
            }[this.action.type] || 'ld-opus.setup.act.stationHelp';
        },
        /** Kurzer Satz, wie die Aktion wirkt (vor allem bei den neuen Aktionen und den alten an Maschinenstationen). */
        hint() {
            if (this.action.type === 'addStation' && this.processes.length) {
                return this.$tc('ld-opus.setup.act.addStationPinned');
            }
            if (PROCESS_TYPES.includes(this.action.type)) {
                return this.$tc(`ld-opus.setup.act.hints.${this.action.type}`);
            }
            return null;
        },
    },

    methods: {
        has(field) {
            return (FIELDS[this.action.type] || []).includes(field);
        },

        err(suffix) {
            const message = this.errors[this.path + suffix];
            return message ? { detail: message } : null;
        },

        onSettingKey() {
            if (this.action.type === 'setSetting') {
                this.action.value = null;
            } else {
                // Zuordnungen passen nur zur bisherigen Einstellungsart
                delete this.action.map;
            }
        },

        setSourceType(type) {
            this.action.source = type === 'option' ? { type, group: this.action.source?.group || '' } : { type };
            delete this.action.map;
        },

        setGroup(group) {
            if (group !== this.action.source.group) {
                delete this.action.map;
            }
            this.action.source = { type: 'option', group: group || '' };
        },

        cleanup() {
            const keep = FIELDS[this.action.type] || [];
            ['stationId', 'withStationId', 'note', 'value', 'processId', 'settingKey', 'source', 'map'].forEach((k) => {
                if (!keep.includes(k)) {
                    delete this.action[k];
                }
            });
            if (this.action.type === 'setPriority' && typeof this.action.value !== 'number') {
                this.action.value = 20;
            }
            if (this.action.type === 'setSetting' && this.action.value === undefined) {
                this.action.value = null;
            }
            if (this.action.type === 'setSettingFromOrder' && !this.action.source) {
                // Vorbelegung wie das häufigste Beispiel (Laminat aus der Option „laminat“), wenn es die Gruppe gibt
                const laminat = (this.vocabulary.options || []).some((g) => g.group === 'laminat');
                this.action.source = laminat ? { type: 'option', group: 'laminat' } : { type: 'option', group: '' };
            }
        },
    },
};
