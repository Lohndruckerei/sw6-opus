/** Darstellung der Vorschau je Wert aus der Bestellung: nie nur Farbe, immer Wort. */
const RESULT_DESIGN = {
    mapped: 'ok',
    auto: 'ok',
    ignored: 'off',
    unmapped: 'warn',
};

/**
 * 0.10 (N11): Zuordnungstabelle der Aktion „Einstellung aus der Bestellung“ (setSettingFromOrder.map). Je Zeile ein
 * Schlüssel aus der Bestellung (Optionswert bzw. Material-Schlüssel) und der Wert der Einstellung oder „ignorieren“
 * (null im Vertrag). Darunter eine Vorschau aller bekannten Werte (Auswahlhilfe aus routing/conditions) mit dem
 * Ergebnis nach den Regeln des Vertrags: map → bei select gleicher Schlüssel → bei text Name aus der Bestellung →
 * sonst „nicht abgebildet“. Unvollständige Zeilen (ohne Schlüssel oder ohne Wert) kommen nicht in die Regel.
 * Nachschliff N11: Steht derselbe Bestellwert in zwei Zeilen, warnt jede dieser Zeilen; in die Regel kommt nur die
 * letzte (map ist je Schlüssel eindeutig).
 */
export default {
    template: `
<div class="lu-order-map">
    <p class="lu-order-map__title">
        <strong>{{ $tc('ld-opus.setup.act.map.title') }}</strong>
        <span class="ldd-muted"> · {{ $tc('ld-opus.setup.act.map.intro') }}</span>
    </p>

    <div v-for="(row, index) in rows" :key="row.uid" class="lu-order-map__row">
        <mt-select v-if="fromOptions.length" :model-value="row.from" :label="$tc('ld-opus.setup.act.map.from')"
            :help-text="$tc('ld-opus.setup.act.map.fromHelp')" :options="fromOptionsFor(row)" :error="err(row)" :disabled="disabled"
            @update:model-value="row.from = $event || ''; sync()" />
        <mt-text-field v-else :model-value="row.from" :label="$tc('ld-opus.setup.act.map.from')" :help-text="$tc('ld-opus.setup.act.map.fromHelp')"
            :maxlength="100" :error="err(row)" :disabled="disabled" @update:model-value="row.from = $event.trim(); sync()" />
        <lu-setting-value v-if="!row.ignore" :model-value="row.value" :setting-type="settingType"
            :label="$tc('ld-opus.setup.act.map.to')" :help-text="$tc('ld-opus.setup.act.map.toHelp')" :disabled="disabled"
            @update:model-value="row.value = $event; sync()" />
        <p v-else class="ldd-muted lu-order-map__ignored">{{ $tc('ld-opus.setup.act.map.ignoredText') }}</p>
        <mt-checkbox :checked="row.ignore" :label="$tc('ld-opus.setup.act.map.ignore')" :help-text="$tc('ld-opus.setup.act.map.ignoreHelp')"
            :disabled="disabled" @update:checked="row.ignore = $event; sync()" />
        <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.act.map.remove')" @click="removeRow(index)">
            <mt-icon name="regular-trash" size="14px" />
        </button>
        <p v-if="incomplete(row)" class="lu-order-map__incomplete">
            <mt-icon name="regular-exclamation-triangle" size="12px" /> {{ $tc('ld-opus.setup.act.map.incomplete') }}
        </p>
        <p v-else-if="duplicates.has(row.from)" class="lu-order-map__incomplete">
            <mt-icon name="regular-exclamation-triangle" size="12px" />
            {{ $tc(isLastOf(row, index) ? 'ld-opus.setup.act.map.duplicateLast' : 'ld-opus.setup.act.map.duplicate', 0, { value: fromLabel(row.from) }) }}
        </p>
    </div>

    <mt-button v-if="!disabled" variant="secondary" size="small" @click="addRow('')">
        <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.act.map.add') }}
    </mt-button>

    <details v-if="preview.length" class="lu-order-map__preview" :open="unmappedCount > 0">
        <summary>
            {{ $tc('ld-opus.setup.act.map.preview', preview.length, { n: preview.length }) }}
            <ldd-status v-if="unmappedCount" state="warn" :label="$tc('ld-opus.setup.act.map.unmappedCount', unmappedCount, { n: unmappedCount })" />
        </summary>
        <p class="ldd-muted">{{ $tc('ld-opus.setup.act.map.previewHelp') }}</p>
        <ul>
            <li v-for="entry in preview" :key="entry.key">
                <ldd-status :state="design(entry.result)" :label="$tc('ld-opus.setup.act.map.results.' + entry.result)" />
                <span>{{ entry.label }} <code class="ldd-muted">{{ entry.key }}</code></span>
                <template v-if="entry.valueLabel"> → <strong>{{ entry.valueLabel }}</strong></template>
                <a v-if="entry.result === 'unmapped' && !disabled" href="#" @click.prevent="addRow(entry.key)">{{ $tc('ld-opus.setup.act.map.mapIt') }}</a>
            </li>
        </ul>
    </details>
</div>`,

    props: {
        action: { type: Object, required: true },
        settingType: { type: Object, required: true },
        vocabulary: { type: Object, default: () => ({ material: [], options: [] }) },
        errors: { type: Object, default: () => ({}) },
        path: { type: String, required: true },
        disabled: { type: Boolean, default: false },
    },

    data() {
        return { rows: [], uid: 0 };
    },

    computed: {
        /** Bekannte Werte der gewählten Quelle (Auswahlhilfe), z. B. alle Werte der Optionsgruppe „laminat“. */
        known() {
            const source = this.action.source || {};
            if (source.type === 'material') {
                return (this.vocabulary.material || []).map((m) => ({ key: m.key, label: m.label }));
            }
            const group = (this.vocabulary.options || []).find((g) => g.group === source.group);
            return group ? group.values.map((v) => ({ key: v.key, label: v.label })) : [];
        },
        fromOptions() {
            return this.known.map((v) => ({ value: v.key, label: `${v.label} (${v.key})` }));
        },
        preview() {
            const map = this.action.map || {};
            return this.known.map((v) => {
                if (Object.prototype.hasOwnProperty.call(map, v.key)) {
                    return map[v.key] === null
                        ? { ...v, result: 'ignored', valueLabel: null }
                        : { ...v, result: 'mapped', valueLabel: this.valueLabel(map[v.key]) };
                }
                const auto = this.automatic(v);
                return auto === null ? { ...v, result: 'unmapped', valueLabel: null } : { ...v, result: 'auto', valueLabel: auto };
            });
        },
        /** Bestellwerte, die in mehr als einer vollständigen Zeile stehen */
        duplicates() {
            const seen = new Set();
            const twice = new Set();
            this.rows.filter((r) => !this.incomplete(r)).forEach((r) => (seen.has(r.from) ? twice.add(r.from) : seen.add(r.from)));
            return twice;
        },
        unmappedCount() {
            return this.preview.filter((e) => e.result === 'unmapped').length;
        },
    },

    watch: {
        // neue Aktion an dieser Stelle (Aktion entfernt, Regel nach 409 neu geladen): Zeilen neu aufbauen
        action: {
            immediate: true,
            handler() {
                this.rows = Object.entries(this.action.map || {}).map(([from, value]) => this.row(from, value));
            },
        },
    },

    methods: {
        row(from, value) {
            this.uid += 1;
            return { uid: this.uid, from, value: value ?? null, ignore: value === null };
        },

        addRow(from) {
            this.rows.push(this.row(from, undefined));
            this.sync();
        },

        removeRow(index) {
            this.rows.splice(index, 1);
            this.sync();
        },

        incomplete(row) {
            return !row.from || (!row.ignore && (row.value === null || row.value === undefined));
        },

        /** Vollständige Zeilen als map in die Aktion; ohne Zeilen fällt map weg (optional im Vertrag). */
        sync() {
            const map = {};
            this.rows.filter((r) => !this.incomplete(r)).forEach((r) => {
                map[r.from] = r.ignore ? null : r.value;
            });
            if (Object.keys(map).length) {
                this.action.map = map;
            } else {
                delete this.action.map;
            }
        },

        /** letzte vollständige Zeile mit diesem Bestellwert – nur sie gilt */
        isLastOf(row, index) {
            return !this.rows.slice(index + 1).some((r) => !this.incomplete(r) && r.from === row.from);
        },

        fromLabel(key) {
            const known = this.known.find((v) => v.key === key);
            return known ? `${known.label} (${key})` : key;
        },

        fromOptionsFor(row) {
            if (!row.from || this.fromOptions.some((o) => o.value === row.from)) {
                return this.fromOptions;
            }
            return [{ value: row.from, label: row.from }, ...this.fromOptions];
        },

        /** Abbildung ohne map (Vertrag 0.10): select = gleicher Schlüssel, text = Name aus der Bestellung, sonst nichts. */
        automatic(value) {
            const kind = this.settingType.kind;
            if (kind === 'select') {
                const option = (this.settingType.options || []).find((o) => o.key === value.key);
                return option ? option.label : null;
            }
            if (kind === 'text') {
                return value.label || value.key;
            }
            return null;
        },

        valueLabel(value) {
            const kind = this.settingType.kind;
            if (kind === 'select') {
                return (this.settingType.options || []).find((o) => o.key === value)?.label || value;
            }
            if (kind === 'bool') {
                return this.$tc(value ? 'ld-opus.setup.settingValue.yes' : 'ld-opus.setup.settingValue.no');
            }
            if (kind === 'number' && this.settingType.unit) {
                return `${value} ${this.settingType.unit}`;
            }
            return String(value);
        },

        err(row) {
            const message = row.from ? this.errors[`${this.path}/map/${row.from}`] : null;
            return message ? { detail: message } : null;
        },

        design(result) {
            return RESULT_DESIGN[result] || 'off';
        },
    },
};
