/**
 * Eine Bedingung oder Gruppe im Regel-Editor (rekursiv, höchstens 5 Ebenen). Arbeitet direkt auf dem übergebenen
 * Objekt des Editors. Eingaben je Art aus routing/conditions (kind: keys, optionKeys, printKeys, number, boolean); bekannte
 * Schlüssel aus vocabulary, freie Eingabe bleibt möglich. Fehler aus 422 stehen am Feld (Pfad wie im Vertrag).
 */
const MAX_DEPTH = 5;

export default {
    name: 'lu-condition-node',

    template: `
<div class="lu-cond" :class="isGroup ? 'lu-cond--group' : 'lu-cond--leaf'">
    <template v-if="isGroup">
        <div class="lu-cond__head">
            <mt-select
                v-model="node.type"
                class="lu-cond__join"
                :label="depth === 0 ? $tc('ld-opus.setup.cond.joinLabel') : $tc('ld-opus.setup.cond.joinLabelNested')"
                :help-text="$tc('ld-opus.setup.cond.joinHelp')"
                :options="joinOptions"
                :disabled="disabled"
            />
            <mt-button v-if="depth > 0 && !disabled" variant="secondary" size="small" @click="$emit('remove')">
                <mt-icon name="regular-trash" size="14px" /> {{ $tc('ld-opus.setup.cond.removeGroup') }}
            </mt-button>
        </div>
        <p v-if="!node.conditions.length" class="ldd-muted lu-cond__always">{{ $tc('ld-opus.setup.cond.always') }}</p>
        <lu-condition-node
            v-for="(child, index) in node.conditions"
            :key="index"
            :node="child"
            :types="types"
            :vocabulary="vocabulary"
            :errors="errors"
            :path="path + '/conditions/' + index"
            :depth="depth + 1"
            :disabled="disabled"
            @remove="node.conditions.splice(index, 1)"
        />
        <div v-if="!disabled" class="lu-cond__add">
            <mt-select
                v-model="addType"
                class="lu-cond__add-type"
                :label="$tc('ld-opus.setup.cond.addLabel')"
                :help-text="$tc('ld-opus.setup.cond.addHelp')"
                :options="typeOptions"
            />
            <mt-button variant="secondary" size="small" :disabled="!addType" @click="addCondition">
                <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.cond.add') }}
            </mt-button>
            <mt-button v-if="depth < maxDepth - 1" variant="secondary" size="small" @click="addGroup">
                {{ $tc('ld-opus.setup.cond.addGroup') }}
            </mt-button>
        </div>
    </template>

    <template v-else>
        <div class="lu-cond__row">
            <strong class="lu-cond__type">{{ type ? type.label : node.type }}</strong>

            <template v-if="kind === 'optionKeys'">
                <mt-select v-model="node.group" :label="$tc('ld-opus.setup.cond.group')" :help-text="$tc('ld-opus.setup.cond.groupHelp')"
                    :options="groupOptions" :error="err('/group')" :disabled="disabled" />
            </template>

            <template v-if="kind === 'keys' || kind === 'optionKeys'">
                <mt-select v-model="node.operator" :label="$tc('ld-opus.setup.cond.operator')" :help-text="$tc('ld-opus.setup.cond.operatorListHelp')"
                    :options="listOperators" :disabled="disabled" />
                <mt-select v-model="node.values" :label="$tc('ld-opus.setup.cond.values')" :help-text="$tc('ld-opus.setup.cond.valuesHelp')"
                    :options="valueOptions" enable-multi-selection :error="err('/values')" :disabled="disabled" />
                <mt-text-field v-if="!disabled" v-model="freeValue" :label="$tc('ld-opus.setup.cond.freeValue')"
                    :help-text="$tc('ld-opus.setup.cond.freeValueHelp')" @keydown.enter.prevent="addFreeValue" />
            </template>

            <template v-if="kind === 'printKeys'">
                <mt-select v-model="node.field" :label="$tc('ld-opus.setup.cond.printField')" :help-text="$tc('ld-opus.setup.cond.printFieldHelp')"
                    :options="printFieldOptions" :error="err('/field')" :disabled="disabled" @update:model-value="node.values = []" />
                <mt-select v-model="node.operator" :label="$tc('ld-opus.setup.cond.operator')" :help-text="$tc('ld-opus.setup.cond.operatorPrintHelp')"
                    :options="listOperators" :disabled="disabled" />
                <mt-select v-model="node.values" :label="$tc('ld-opus.setup.cond.values')" :help-text="$tc('ld-opus.setup.cond.printValuesHelp')"
                    :options="printValueOptions" enable-multi-selection :error="err('/values')" :disabled="disabled" />
            </template>

            <template v-if="kind === 'number'">
                <mt-select v-if="type && type.dimensions && type.dimensions.length" v-model="node.dimension" :label="$tc('ld-opus.setup.cond.dimension')"
                    :help-text="$tc('ld-opus.setup.cond.dimensionHelp')" :options="dimensionOptions" :error="err('/dimension')" :disabled="disabled" />
                <mt-select v-model="node.operator" :label="$tc('ld-opus.setup.cond.operator')" :help-text="$tc('ld-opus.setup.cond.operatorNumberHelp')"
                    :options="numberOperators" :error="err('/operator')" :disabled="disabled" />
                <mt-number-field v-model="node.value" :label="valueLabel" :help-text="$tc('ld-opus.setup.cond.valueHelp')"
                    :error="err('/value')" :disabled="disabled" />
            </template>

            <template v-if="kind === 'boolean'">
                <mt-switch v-model="node.value" :label="$tc('ld-opus.setup.cond.expressYes')" :help-text="$tc('ld-opus.setup.cond.expressHelp')" :disabled="disabled" />
            </template>

            <p v-if="kind === 'custom'" class="ldd-muted">{{ $tc('ld-opus.setup.cond.custom') }}</p>

            <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.cond.remove')" @click="$emit('remove')">
                <mt-icon name="regular-trash" size="14px" />
            </button>
        </div>
        <p v-if="err('/type')" class="lu-form__error">{{ errors[path + '/type'] }}</p>
        <p v-if="err('')" class="lu-form__error">{{ errors[path] }}</p>
    </template>
</div>`,

    emits: ['remove'],

    props: {
        node: { type: Object, required: true },
        types: { type: Array, default: () => [] },
        vocabulary: { type: Object, default: () => ({ calculation: [], material: [], options: [], print: [] }) },
        errors: { type: Object, default: () => ({}) },
        path: { type: String, default: 'conditions' },
        depth: { type: Number, default: 0 },
        disabled: { type: Boolean, default: false },
    },

    data() {
        return { addType: null, freeValue: '', maxDepth: MAX_DEPTH };
    },

    computed: {
        isGroup() {
            return this.node.type === 'all' || this.node.type === 'any';
        },
        type() {
            return this.types.find((t) => t.type === this.node.type) || null;
        },
        kind() {
            return this.type ? this.type.kind : 'custom';
        },
        joinOptions() {
            return [
                { value: 'all', label: this.$tc('ld-opus.setup.cond.all') },
                { value: 'any', label: this.$tc('ld-opus.setup.cond.any') },
            ];
        },
        typeOptions() {
            return this.types.map((t) => ({ value: t.type, label: t.label }));
        },
        listOperators() {
            return [
                { value: 'in', label: this.$tc('ld-opus.setup.cond.ops.in') },
                { value: 'notIn', label: this.$tc('ld-opus.setup.cond.ops.notIn') },
            ];
        },
        numberOperators() {
            return ['gt', 'gte', 'lt', 'lte', 'eq'].map((op) => ({ value: op, label: this.$tc(`ld-opus.setup.cond.ops.${op}`) }));
        },
        dimensionOptions() {
            return (this.type?.dimensions || []).map((d) => ({ value: d, label: this.$tc(`ld-opus.setup.cond.dims.${d}`) }));
        },
        groupOptions() {
            const known = this.vocabulary.options || [];
            const list = known.map((g) => ({ value: g.group, label: `${g.label} (${g.group})` }));
            if (this.node.group && !known.some((g) => g.group === this.node.group)) {
                list.push({ value: this.node.group, label: this.node.group });
            }
            return list;
        },
        valueOptions() {
            let known = [];
            if (this.kind === 'optionKeys') {
                known = (this.vocabulary.options || []).find((g) => g.group === this.node.group)?.values || [];
            } else {
                known = this.vocabulary[this.node.type] || [];
            }
            const list = known.map((v) => ({ value: v.key, label: `${v.label} (${v.key})` }));
            (this.node.values || []).forEach((v) => {
                if (!list.some((o) => o.value === v)) {
                    list.push({ value: v, label: v });
                }
            });
            return list;
        },
        /** 0.15: Felder der Druckangabe (vocabulary.print, immer vollständig) */
        printFieldOptions() {
            const known = this.vocabulary.print || [];
            const list = known.map((f) => ({ value: f.field, label: f.label }));
            if (this.node.field && !known.some((f) => f.field === this.node.field)) {
                list.push({ value: this.node.field, label: this.node.field });
            }
            return list;
        },
        /** 0.15: Werte des gewählten Felds, z. B. Weißdruck „partiell“, „vollflächig“; sides als Zahl 1/2 */
        printValueOptions() {
            const known = (this.vocabulary.print || []).find((f) => f.field === this.node.field)?.values || [];
            const list = known.map((v) => ({ value: v.key, label: v.label }));
            (this.node.values || []).forEach((v) => {
                if (!list.some((o) => o.value === v)) {
                    list.push({ value: v, label: String(v) });
                }
            });
            return list;
        },
        valueLabel() {
            const unit = this.node.dimension === 'area' ? 'm²' : (this.type?.unit || '');
            return unit ? `${this.$tc('ld-opus.setup.cond.value')} (${unit})` : this.$tc('ld-opus.setup.cond.value');
        },
    },

    methods: {
        err(suffix) {
            const message = this.errors[this.path + suffix];
            return message ? { detail: message } : null;
        },

        addCondition() {
            const type = this.types.find((t) => t.type === this.addType);
            if (!type) {
                return;
            }
            const node = { type: type.type };
            if (type.kind === 'keys' || type.kind === 'optionKeys') {
                Object.assign(node, { operator: 'in', values: [] });
                if (type.kind === 'optionKeys') {
                    node.group = this.vocabulary.options?.[0]?.group || '';
                }
            } else if (type.kind === 'printKeys') {
                Object.assign(node, { field: this.vocabulary.print?.[0]?.field || 'sides', operator: 'in', values: [] });
            } else if (type.kind === 'number') {
                Object.assign(node, { operator: 'gte', value: 0 });
                if (type.dimensions?.length) {
                    node.dimension = type.dimensions.includes('longSide') ? 'longSide' : type.dimensions[0];
                }
            } else if (type.kind === 'boolean') {
                node.value = true;
            }
            this.node.conditions.push(node);
            this.addType = null;
        },

        addGroup() {
            this.node.conditions.push({ type: this.node.type === 'all' ? 'any' : 'all', conditions: [] });
        },

        addFreeValue() {
            const value = this.freeValue.trim();
            if (value && !(this.node.values || []).includes(value)) {
                this.node.values = [...(this.node.values || []), value];
            }
            this.freeValue = '';
        },
    },
};
