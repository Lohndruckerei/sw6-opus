/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Auswahl mit Zusatzangaben (4.20, DESIGN.md 7.52): z. B. Maschine je Schritt mit Zahl der Wartenden und Hinweisen. Ohne Rahmen
 * je Eintrag; echte Radioknöpfe, also Pfeiltasten und Vorleseprogramme wie gewohnt.
 *
 *   <ldd-choice-list v-model="step.stationId" :label="$tc('…machine')" :options="[
 *       { value: 'a', title: 'Mimaki A', meta: '6 warten', tags: ['Vorschlag'] },
 *       { value: 'b', title: 'Mimaki B', meta: '1 wartet', warnings: ['Kann kein Weiß.'] },
 *       { value: 'c', title: 'Plotter', warnings: ['Keinem Arbeitsplatz zugeordnet.'] },   // wählbar, bestätigt wird beim Speichern
 *   ]" />
 */
export default {
    template: `
<fieldset class="ldd-choice-list" :class="lddDesignClass" :disabled="disabled">
    <legend v-if="label" class="ldd-choice-list__label">{{ label }}</legend>
    <p v-if="!options.length" class="ldd-choice-list__empty">{{ emptyText || $tc('ldd-design.route.noChoice') }}</p>
    <label
        v-for="option in options"
        :key="String(option.value)"
        class="ldd-choice-list__option"
        :class="{ 'is--active': option.value === modelValue, 'is--disabled': option.disabled }"
    >
        <input
            type="radio"
            :name="name"
            :checked="option.value === modelValue"
            :disabled="!!option.disabled"
            @change="$emit('update:modelValue', option.value)"
        />
        <span class="ldd-choice-list__main">
            <span class="ldd-choice-list__title">{{ option.title }}</span>
            <span v-for="tag in option.tags || []" :key="tag" class="ldd-choice-list__tag">{{ tag }}</span>
            <span v-for="warning in option.warnings || []" :key="warning" class="ldd-choice-list__warning">
                <mt-icon name="regular-exclamation-triangle" size="12px" /> {{ warning }}
            </span>
            <span v-if="option.disabled && option.reason" class="ldd-choice-list__reason">{{ option.reason }}</span>
        </span>
        <span v-if="option.meta" class="ldd-choice-list__meta">{{ option.meta }}</span>
    </label>
</fieldset>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['update:modelValue'],

    props: {
        modelValue: { type: [String, Number], default: null },
        /** [{ value, title, meta?, tags?, warnings?, disabled?, reason? }] */
        options: { type: Array, default: () => [] },
        label: { type: String, default: '' },
        emptyText: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
    },

    data() {
        return { name: `ldd-choice-${Math.random().toString(36).slice(2, 8)}` };
    },
};
