/** Höchstens so viele Prüfpunkte je Prozess (admin-process.schema.json#/$defs/checklistDef). */
export const CHECKLIST_MAX = 20;

const TYPES = ['quantity', 'material', 'setting', 'option', 'text'];
const KEY_PATTERN = /^[a-z][a-z0-9_]{0,31}$/;

// Kennzeichen am Punkt selbst (Symbole landen nicht im JSON des Speicherns): neu angelegt, Schlüssel von Hand
const FRESH = Symbol('fresh');
const MANUAL_KEY = Symbol('manualKey');

/** Schlüssel aus einem Text, passend zum Muster des Vertrags, z. B. „Cut type“ → „cut_type“. */
function slug(text) {
    const s = String(text || '').toLowerCase()
        .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
        .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    const key = /^[a-z]/.test(s) ? s : `p_${s}`;
    return key.slice(0, 32).replace(/_+$/, '') || 'pruefpunkt';
}

/**
 * 0.11 (N9): Prüfpunkte eines Prozesses bearbeiten (process.checklist, checklistItemDef). Arbeitet direkt auf der
 * übergebenen Liste (wie lu-action-row auf der Aktion); der Prozess-Dialog bereinigt sie vor dem Speichern.
 * Je Punkt: Art (Stückzahl, Material, Einstellung, Option, Prüfsatz), bei Einstellung die Einstellungsart, bei Option die
 * Gruppe; Anzeige und „kein Wert“-Text je Sprache, „ausblenden ohne Wert“ und der Umleit-Vorschlag. Der Schlüssel
 * entsteht beim Anlegen aus der Art und ist danach fest (Ergebnisse in fertigen Schritten verweisen darauf).
 */
export default {
    template: `
<div class="lu-checklist-editor">
    <div v-for="(item, index) in items" :key="index" class="lu-action lu-checklist-editor__item">
        <span class="lu-action__pos">{{ index + 1 }}</span>
        <div class="lu-action__fields">
            <mt-select :model-value="item.type" :label="$tc('ld-opus.checklist.edit.type')" :help-text="$tc('ld-opus.checklist.edit.typeHelp')"
                :options="typeOptions" :error="err(index, 'type')" :disabled="disabled || !isNewItem(item)" @update:model-value="setType(item, $event)" />
            <mt-select v-if="item.type === 'setting'" :model-value="item.settingKey || ''" :label="$tc('ld-opus.checklist.edit.setting')"
                :help-text="$tc('ld-opus.checklist.edit.settingHelp')" :options="settingOptions(item)" :error="err(index, 'settingKey')" :disabled="disabled"
                @update:model-value="setSource(item, 'settingKey', $event)" />
            <mt-select v-if="item.type === 'option' && groupOptions(item).length" :model-value="item.group || ''" :label="$tc('ld-opus.checklist.edit.group')"
                :help-text="$tc('ld-opus.checklist.edit.groupHelp')" :options="groupOptions(item)" :error="err(index, 'group')" :disabled="disabled"
                @update:model-value="setSource(item, 'group', $event)" />
            <mt-text-field v-else-if="item.type === 'option'" :model-value="item.group || ''" :label="$tc('ld-opus.checklist.edit.group')"
                :help-text="$tc('ld-opus.checklist.edit.groupHelp')" :maxlength="100" :error="err(index, 'group')" :disabled="disabled"
                @update:model-value="setSource(item, 'group', $event.trim())" />
            <mt-text-field :model-value="item.key" :label="$tc('ld-opus.checklist.edit.key')" :help-text="$tc('ld-opus.checklist.edit.keyHelp')"
                :maxlength="32" :error="err(index, 'key') || keyError(item)" :disabled="disabled || !isNewItem(item)"
                @update:model-value="setKey(item, $event)" />

            <mt-text-field :model-value="text(item.label, 'de-DE')" :label="$tc(item.type === 'text' ? 'ld-opus.checklist.edit.textDe' : 'ld-opus.checklist.edit.labelDe')"
                :help-text="$tc(item.type === 'text' ? 'ld-opus.checklist.edit.textHelp' : 'ld-opus.checklist.edit.labelHelp')"
                :placeholder="item.type === 'text' ? '' : defaultLabel(item)" :maxlength="255" :error="err(index, 'label/de-DE') || err(index, 'label')"
                :required="item.type === 'text'" :disabled="disabled" @update:model-value="setText(item, 'label', 'de-DE', $event)" />
            <mt-text-field :model-value="text(item.label, 'en-GB')" :label="$tc('ld-opus.checklist.edit.labelEn')" :help-text="$tc('ld-opus.checklist.edit.labelEnHelp')"
                :maxlength="255" :error="err(index, 'label/en-GB')" :disabled="disabled || !text(item.label, 'de-DE')"
                @update:model-value="setText(item, 'label', 'en-GB', $event)" />

            <template v-if="item.type !== 'text' && item.type !== 'quantity'">
                <mt-text-field :model-value="text(item.emptyLabel, 'de-DE')" :label="$tc('ld-opus.checklist.edit.emptyDe')" :help-text="$tc('ld-opus.checklist.edit.emptyHelp')"
                    placeholder="–" :maxlength="255" :error="err(index, 'emptyLabel/de-DE') || err(index, 'emptyLabel')" :disabled="disabled || item.hideIfEmpty"
                    @update:model-value="setText(item, 'emptyLabel', 'de-DE', $event)" />
                <mt-text-field :model-value="text(item.emptyLabel, 'en-GB')" :label="$tc('ld-opus.checklist.edit.emptyEn')" :help-text="$tc('ld-opus.checklist.edit.labelEnHelp')"
                    :maxlength="255" :error="err(index, 'emptyLabel/en-GB')" :disabled="disabled || item.hideIfEmpty || !text(item.emptyLabel, 'de-DE')"
                    @update:model-value="setText(item, 'emptyLabel', 'en-GB', $event)" />
                <mt-checkbox :checked="!!item.hideIfEmpty" :label="$tc('ld-opus.checklist.edit.hideIfEmpty')" :help-text="$tc('ld-opus.checklist.edit.hideIfEmptyHelp')"
                    :disabled="disabled" @update:checked="item.hideIfEmpty = $event" />
            </template>

            <mt-select v-if="item.type !== 'text'" :model-value="item.rerouteProcessId || ''" :label="$tc('ld-opus.checklist.edit.reroute')"
                :help-text="$tc(item.type === 'setting' ? 'ld-opus.checklist.edit.rerouteHelpSetting' : 'ld-opus.checklist.edit.rerouteHelp')"
                :options="processOptions" :error="err(index, 'rerouteProcessId')" :disabled="disabled"
                @update:model-value="item.rerouteProcessId = $event || null" />
        </div>
        <div v-if="!disabled" class="lu-checklist-editor__tools">
            <button type="button" class="lu-setup__move" :disabled="index === 0" :aria-label="$tc('ld-opus.checklist.edit.up')" @click="move(index, -1)">
                <mt-icon name="regular-chevron-up-s" size="14px" />
            </button>
            <button type="button" class="lu-setup__move" :disabled="index === items.length - 1" :aria-label="$tc('ld-opus.checklist.edit.down')" @click="move(index, 1)">
                <mt-icon name="regular-chevron-down-s" size="14px" />
            </button>
            <button type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.checklist.edit.remove')" @click="items.splice(index, 1)">
                <mt-icon name="regular-trash" size="14px" />
            </button>
        </div>
    </div>

    <p v-if="!items.length" class="lu-muted">{{ $tc('ld-opus.checklist.edit.empty') }}</p>
    <div v-if="!disabled" class="lu-checklist-editor__add">
        <mt-button variant="secondary" size="small" :disabled="items.length >= max" @click="add">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.checklist.edit.add') }}
        </mt-button>
        <span v-if="items.length >= max" class="lu-muted">{{ $tc('ld-opus.checklist.edit.max', 0, { n: max }) }}</span>
    </div>
</div>`,

    props: {
        /** process.checklist (wird direkt geändert) */
        items: { type: Array, required: true },
        settingTypes: { type: Array, default: () => [] },
        /** Auswahlhilfe der Optionsgruppen (routing/conditions vocabulary.options); leer = Gruppe frei eingeben */
        optionGroups: { type: Array, default: () => [] },
        processes: { type: Array, default: () => [] },
        /** Fehler aus 422 (fieldErrors), Pfade checklist/<i>/<feld> */
        errors: { type: Object, default: () => ({}) },
        disabled: { type: Boolean, default: false },
    },

    data() {
        return { max: CHECKLIST_MAX };
    },

    computed: {
        typeOptions() {
            return TYPES.map((t) => ({ value: t, label: this.$tc(`ld-opus.checklist.edit.types.${t}`) }));
        },
        processOptions() {
            return [
                { value: '', label: this.$tc('ld-opus.checklist.edit.rerouteNone') },
                ...this.processes.map((p) => ({ value: p.id, label: `${p.label}${p.active === false ? ` – ${this.$tc('ld-opus.setup.inactive')}` : ''}` })),
            ];
        },
    },

    methods: {
        /** Art und Schlüssel sind nur bei neuen Punkten änderbar (fertige Schritte verweisen auf den Schlüssel). */
        isNewItem(item) {
            return !!item[FRESH];
        },

        err(index, field) {
            const message = this.errors[`checklist/${index}/${field}`];
            return message ? { detail: message } : null;
        },

        keyError(item) {
            if (!KEY_PATTERN.test(item.key || '')) {
                return { detail: this.$tc('ld-opus.checklist.edit.keyInvalid') };
            }
            return this.items.filter((i) => i.key === item.key).length > 1 ? { detail: this.$tc('ld-opus.checklist.edit.keyTaken') } : null;
        },

        settingOptions(item) {
            return this.settingTypes
                .filter((t) => t.active || t.key === item.settingKey)
                .map((t) => ({ value: t.key, label: `${t.label}${t.active ? '' : ` – ${this.$tc('ld-opus.setup.inactive')}`}` }));
        },

        groupOptions(item) {
            const groups = this.optionGroups.map((g) => ({ value: g.group, label: `${g.label} (${g.group})` }));
            if (groups.length && item.group && !groups.some((g) => g.value === item.group)) {
                groups.unshift({ value: item.group, label: item.group });
            }
            return groups;
        },

        /** Vorgabe-Anzeige, wenn label leer bleibt (README 0.11), z. B. „Stückzahl“, „Laminat“. */
        defaultLabel(item) {
            if (item.type === 'setting') {
                return this.settingTypes.find((t) => t.key === item.settingKey)?.label || '';
            }
            if (item.type === 'option') {
                return this.optionGroups.find((g) => g.group === item.group)?.label || item.group || '';
            }
            return this.$tc(`ld-opus.checklist.edit.types.${item.type}`);
        },

        text(value, locale) {
            return value?.[locale] || '';
        },

        setText(item, field, locale, value) {
            const next = { 'de-DE': this.text(item[field], 'de-DE'), 'en-GB': this.text(item[field], 'en-GB'), [locale]: value };
            item[field] = next['de-DE'].trim() ? { 'de-DE': next['de-DE'], 'en-GB': next['en-GB'].trim() ? next['en-GB'] : null } : null;
        },

        setType(item, type) {
            item.type = type;
            delete item.settingKey;
            delete item.group;
            if (type === 'text' || type === 'quantity') {
                item.emptyLabel = null;
                item.hideIfEmpty = false;
            }
            if (type === 'text') {
                item.rerouteProcessId = null;
            }
            this.autoKey(item);
        },

        setSource(item, field, value) {
            item[field] = value || '';
            this.autoKey(item);
        },

        setKey(item, value) {
            item.key = value.trim();
            item[MANUAL_KEY] = true;
        },

        /** Neuer Punkt: Schlüssel aus Art bzw. Einstellung/Gruppe, eindeutig im Prozess (z. B. „laminate“, „laminate_2“). */
        autoKey(item) {
            if (!this.isNewItem(item) || item[MANUAL_KEY]) {
                return;
            }
            const base = {
                quantity: 'quantity',
                material: 'material',
                setting: item.settingKey ? slug(item.settingKey) : 'setting',
                option: item.group ? slug(item.group) : 'option',
                text: 'check',
            }[item.type];
            let key = base;
            let n = 2;
            while (this.items.some((i) => i !== item && i.key === key)) {
                key = `${base.slice(0, 29)}_${n}`;
                n += 1;
            }
            item.key = key;
        },

        /**
         * Nachschliff N9: Vorbelegung eines neuen Punkts mit der ersten Art, die noch kein Punkt prüft – Stückzahl, dann
         * Material –, sonst „Text“. Material gilt auch als geprüft, wenn ein Punkt die Einstellung „material“ prüft
         * (z. B. Verpacken: „Material – erwartet Aluverbund 3 mm“ als Einstellung).
         */
        add() {
            const covered = new Set(this.items.map((i) => (i.type === 'setting' && i.settingKey === 'material' ? 'material' : i.type)));
            const type = ['quantity', 'material'].find((t) => !covered.has(t)) || 'text';
            const item = { key: '', type, label: null, emptyLabel: null, hideIfEmpty: false, rerouteProcessId: null, [FRESH]: true };
            this.items.push(item);
            this.autoKey(this.items[this.items.length - 1]);
        },

        move(index, delta) {
            const [item] = this.items.splice(index, 1);
            this.items.splice(index + delta, 0, item);
        },
    },
};

/** Prüfliste für das Speichern bzw. den Vergleich: nur die Felder des Vertrags, je Art die passenden. */
export function cleanChecklist(list) {
    return (list || []).map((item) => {
        const clean = {
            key: item.key,
            type: item.type,
            label: item.label || null,
            emptyLabel: ['text', 'quantity'].includes(item.type) ? null : (item.emptyLabel || null),
            hideIfEmpty: ['text', 'quantity'].includes(item.type) ? false : !!item.hideIfEmpty,
            rerouteProcessId: item.type === 'text' ? null : (item.rerouteProcessId || null),
        };
        if (item.type === 'setting') {
            clean.settingKey = item.settingKey || '';
        }
        if (item.type === 'option') {
            clean.group = item.group || '';
        }
        return clean;
    });
}
