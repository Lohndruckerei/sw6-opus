import { jobKindsApi } from '../../service/job-kinds';
import { fieldErrors } from '../../service/setup-api';
import { apiError } from '../../service/opus-api';
import { foldUmlauts } from '../../format';
import { colorTone } from '../../constants';

const { Mixin } = Shopware;

/**
 * Feste Chip-Farben c1–c4 aus dem Admin-Design (DESIGN.md, Kategorie-Farben), gespeichert als Hex-Wert (Vertrag 0.14).
 * Eigene Arten bekommen keine freie Farbe; ND und REKLA behalten ihre vorbelegten Farben, bis jemand c1–c4 wählt.
 */
export const KIND_COLORS = { c1: '#009fe3', c2: '#e5007e', c3: '#e0a800', c4: '#2b2b33' };

/**
 * 0.14: Job-Art anlegen oder bearbeiten (POST job-kind, PATCH job-kind/{code}). Das Kürzel (2–6 Großbuchstaben) steht
 * danach in Jobnummern, z. B. „MUSTER_270001 - 1“, und ist deshalb nach dem Anlegen fest. ND und REKLA sind vorbelegt:
 * Name und Farbe änderbar; REKLA bleibt immer aktiv. Warnungen beim Speichern (DESIGN.md 7.9).
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="isNew ? $tc('ld-opus.setup.jobKinds.create') : jobKind.label" variant="default" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.nameDe" :label="$tc('ld-opus.setup.jobKinds.fieldName')" :help-text="$tc('ld-opus.setup.jobKinds.helpName')"
            :error="err('name/de-DE') || err('name')" :disabled="!canAdmin" :maxlength="60" required @blur="suggestCode" />
        <mt-text-field v-model="form.nameEn" :label="$tc('ld-opus.setup.jobKinds.fieldNameEn')" :help-text="$tc('ld-opus.setup.jobKinds.helpNameEn')"
            :error="err('name/en-GB')" :disabled="!canAdmin" :maxlength="60" />
        <mt-text-field :model-value="form.code" :label="$tc('ld-opus.setup.jobKinds.fieldCode')" :help-text="$tc('ld-opus.setup.jobKinds.helpCode')"
            :error="err('code') || codeError" :disabled="!canAdmin || !isNew" :maxlength="6" required @update:model-value="form.code = upper($event)" />
        <mt-select v-model="form.color" :label="$tc('ld-opus.setup.jobKinds.fieldColor')" :help-text="$tc('ld-opus.setup.jobKinds.helpColor')"
            :options="colorOptions" :error="err('color')" :disabled="!canAdmin" required />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.jobKinds.fieldActive')"
            :help-text="$tc(jobKind.code === 'REKLA' ? 'ld-opus.setup.jobKinds.helpActiveRekla' : 'ld-opus.setup.jobKinds.helpActive')"
            :disabled="!canAdmin || jobKind.code === 'REKLA'" />

        <p class="ldd-muted">
            {{ $tc('ld-opus.setup.jobKinds.preview') }}
            <span class="ldd-chip lu-kind-chip" :class="toneClass" :style="{ '--ldd-t': color }">
                <mt-icon class="ldd-chip__icon" name="regular-repeat" size="12px" />
                <span class="ldd-chip__label">{{ form.nameDe.trim() || form.code || $tc('ld-opus.setup.jobKinds.previewName') }}</span>
            </span>
            <code>{{ (form.code || 'ART') + '_270001 - 1' }}</code>
        </p>

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
    </div>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed || !valid" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.jobKinds.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    emits: ['close', 'saved'],

    props: {
        /** {} = neu, sonst die Art aus GET job-kinds */
        jobKind: { type: Object, required: true },
        canAdmin: { type: Boolean, default: false },
        /** Anzahl vorhandener Arten, für den Farbvorschlag */
        count: { type: Number, default: 0 },
    },

    data() {
        const k = this.jobKind;
        return {
            form: {
                code: k.code || '',
                nameDe: k.name?.['de-DE'] || '',
                nameEn: k.name?.['en-GB'] || '',
                color: normalizeColor(k.color) || Object.values(KIND_COLORS)[this.count % 4],
                active: k.active ?? true,
            },
            errors: {},
            isSaving: false,
        };
    },

    computed: {
        /** Vorschau im Dunkelmodus lesbar wie der Chip (colorTone). */
        toneClass() {
            const tone = colorTone(this.color);
            return tone ? `is--${tone}-color` : null;
        },
        isNew() {
            return !this.jobKind.code;
        },
        /** Farbe klein geschrieben als #rrggbb (Vertrag), aus dem Farbwähler ggf. umgerechnet */
        color() {
            return normalizeColor(this.form.color);
        },
        /** c1–c4; eine bisherige andere Farbe (ND, REKLA, ältere Arten) bleibt wählbar und wird nicht umgestellt. */
        colorOptions() {
            const fixed = Object.entries(KIND_COLORS).map(([c, hex]) => ({ value: hex, label: this.$tc(`ld-opus.setup.stations.colors.${c}`) }));
            const current = normalizeColor(this.jobKind.color);
            return current && !Object.values(KIND_COLORS).includes(current)
                ? [{ value: current, label: this.$tc('ld-opus.setup.jobKinds.colorCurrent', 0, { color: current }) }, ...fixed]
                : fixed;
        },
        codeError() {
            if (!this.isNew || !this.form.code || /^[A-Z]{2,6}$/.test(this.form.code)) {
                return null;
            }
            return { detail: this.$tc('ld-opus.setup.jobKinds.codeInvalid') };
        },
        valid() {
            return !!this.form.nameDe.trim() && /^[A-Z]{2,6}$/.test(this.form.code) && !!this.color;
        },
        payload() {
            const f = this.form;
            const payload = {
                name: { 'de-DE': f.nameDe.trim(), 'en-GB': f.nameEn.trim() || null },
                color: this.color,
                active: this.jobKind.code === 'REKLA' ? true : f.active,
            };
            return this.isNew ? { code: f.code, ...payload } : payload;
        },
        changes() {
            if (this.isNew) {
                return this.payload;
            }
            const k = this.jobKind;
            const before = {
                name: { 'de-DE': k.name?.['de-DE'] || '', 'en-GB': k.name?.['en-GB'] || null },
                color: k.color,
                active: k.active,
            };
            return Object.fromEntries(Object.entries(this.payload).filter(([key, v]) => JSON.stringify(v) !== JSON.stringify(before[key])));
        },
        changed() {
            return Object.keys(this.changes).length > 0;
        },
        warnings() {
            const list = [];
            if (this.isNew && this.form.code) {
                list.push(this.$tc('ld-opus.setup.jobKinds.warnCodeFixed', 0, { code: this.form.code }));
            }
            if (!this.isNew && this.jobKind.active && !this.form.active) {
                list.push(this.$tc('ld-opus.setup.jobKinds.warnDeactivate', this.jobKind.jobCount || 0, { n: this.jobKind.jobCount || 0 }));
            }
            if (!this.isNew && this.changes.color && this.jobKind.jobCount) {
                list.push(this.$tc('ld-opus.setup.jobKinds.warnColor'));
            }
            return list;
        },
    },

    methods: {
        err(field) {
            return this.errors[field] ? { detail: this.errors[field] } : null;
        },

        upper(value) {
            return String(value || '').toUpperCase().replace(/[^A-Z]/g, '').slice(0, 6);
        },

        /** Kürzel aus dem Namen vorschlagen, z. B. „Muster“ → „MUSTER“, „Andruck Kunde“ → „ANDRUC“ */
        suggestCode() {
            if (this.isNew && !this.form.code) {
                this.form.code = this.upper(foldUmlauts(this.form.nameDe));
            }
        },

        async save() {
            this.isSaving = true;
            this.errors = {};
            try {
                const saved = this.isNew
                    ? await jobKindsApi.create(this.payload)
                    : await jobKindsApi.update(this.jobKind.code, this.changes);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.jobKinds.saved', 0, { name: saved.label }) });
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

/** „#D97706“, „#d97706“ oder „rgb(217, 119, 6)“ → „#d97706“; sonst null. */
export function normalizeColor(value) {
    const text = String(value || '').trim().toLowerCase();
    if (/^#[0-9a-f]{6}$/.test(text)) {
        return text;
    }
    if (/^#[0-9a-f]{3}$/.test(text)) {
        return `#${text.slice(1).split('').map((c) => c + c).join('')}`;
    }
    const rgb = text.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
    if (rgb) {
        return `#${rgb.slice(1, 4).map((n) => Math.min(255, Number(n)).toString(16).padStart(2, '0')).join('')}`;
    }
    return null;
}
