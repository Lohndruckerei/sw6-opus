/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { widgetSize, widgetText, WIDGET_AREAS, WIDGET_SIZES } from '../../widget';

/**
 * Katalog-Dialog (ab 4.6, DESIGN.md 7.34, KONZEPT-STATIONEN §11.11): Widgets der Bibliothek suchen und hinzufügen.
 *
 *   <ldd-widget-catalog v-model:open="catalogOpen" :widgets="catalog.widgets" :areas="catalog.areas" :active="page.map(w => w.key)"
 *       @add="(key, size) => …" @close="catalogOpen = false" />
 *   (Ordo GET /widgets/catalog: `areas` [{ key, label }] und `widgets`; `active` = `added`, beide Namen gehen.)
 *
 * - `widgets`: Katalog-Einträge { key, label, description?, area, areaLabel?, icon?, sizes?, size?, required?, multiple? }; die Rechte
 *   prüft der Server (die Bibliothek enthält nur Erlaubtes).
 * - Suche über Name, Kurztext und Bereich; Bereich-Chips mit Zahl (Bereiche in fester Reihenfolge, unbekannte am Ende).
 * - Schon vorhandene Widgets (`added`) sind markiert und nicht doppelt wählbar (außer `multiple`); Pflicht-Widgets erscheinen nicht.
 * - Größe wählbar, wenn das Widget mehrere `sizes` kennt. `@add` lässt den Dialog offen (mehrere hinzufügen), „Fertig“ schließt.
 */
export default {
    template: `
<sw-modal
    v-if="open"
    class="ldd-widget-catalog"
    :class="lddDesignClass"
    :title="$tc('ldd-design.widget.catalogTitle')"
    variant="large"
    @modal-close="close"
>
        <div class="ldd-widget-catalog__bar">
            <mt-text-field
                v-model="term"
                class="ldd-widget-catalog__search"
                :placeholder="$tc('ldd-design.widget.catalogSearch')"
                :aria-label="$tc('ldd-design.widget.catalogSearch')"
            />
        </div>
        <div class="ldd-widget-catalog__areas" role="group" :aria-label="$tc('ldd-design.widget.areaLabel')">
            <button
                v-for="area in areaChips"
                :key="area.key"
                type="button"
                class="ldd-widget-catalog__area"
                :class="{ 'is--active': area.key === activeArea }"
                :aria-pressed="area.key === activeArea ? 'true' : 'false'"
                @click="activeArea = area.key"
            >{{ area.label }} <b>{{ area.count }}</b></button>
        </div>

        <p v-if="!filtered.length" class="ldd-widget-catalog__empty">{{ $tc('ldd-design.widget.catalogEmpty') }}</p>

        <section v-for="group in groups" :key="group.key" class="ldd-widget-catalog__group">
            <h3 class="ldd-widget-catalog__group-title">{{ group.label }}</h3>
            <ul class="ldd-widget-catalog__list">
                <li v-for="widget in group.items" :key="widget.key" class="ldd-widget-catalog__item" :class="{ 'is--added': isAdded(widget) }">
                    <span class="ldd-widget-catalog__icon"><mt-icon :name="widget.icon || 'regular-dashboard'" size="16px" /></span>
                    <span class="ldd-widget-catalog__text">
                        <strong>{{ text(widget.label) }}</strong>
                        <small v-if="widget.description">{{ text(widget.description) }}</small>
                    </span>
                    <span v-if="sizesOf(widget).length > 1" class="ldd-widget__sizes" role="group" :aria-label="$tc('ldd-design.widget.size')">
                        <button
                            v-for="option in sizesOf(widget)"
                            :key="option"
                            type="button"
                            :class="{ 'is--active': option === chosenSize(widget) }"
                            :aria-pressed="option === chosenSize(widget) ? 'true' : 'false'"
                            v-tooltip="$tc('ldd-design.widget.sizes.' + option)"
                            @click="sizes[widget.key] = option"
                        >{{ option.toUpperCase() }}</button>
                    </span>
                    <span v-if="isAdded(widget)" class="ldd-widget-catalog__added">
                        <mt-icon name="regular-checkmark-xs" size="12px" /> {{ $tc('ldd-design.widget.added') }}
                    </span>
                    <mt-button v-else variant="secondary" size="small" @click="add(widget)">
                        <mt-icon name="regular-plus-xs" size="12px" /> {{ $tc('ldd-design.widget.add') }}
                    </mt-button>
                </li>
            </ul>
        </section>
    <template #modal-footer>
        <mt-button variant="primary" @click="close">{{ $tc('ldd-design.widget.done') }}</mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body: Design-Tokens über lddDesignClass am Dialog (DESIGN.md 1)
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['update:open', 'add', 'close'],

    props: {
        open: { type: Boolean, required: false, default: false },
        widgets: { type: Array, required: true },
        /** Schlüssel der Widgets, die schon auf der Seite stehen (`active` ist derselbe Wert) */
        added: { type: Array, required: false, default: () => [] },
        active: { type: Array, required: false, default: null },
        /** Bereiche mit Namen und Reihenfolge, z. B. von Ordo: [{ key, label }]; sonst die Bereiche der Vorlage */
        areas: { type: Array, required: false, default: null },
    },

    data() {
        return { term: '', activeArea: 'any', sizes: {} };
    },

    computed: {
        available() {
            return this.widgets.filter((widget) => !widget.required);
        },

        searched() {
            const words = this.term.trim().toLowerCase().split(/\s+/).filter(Boolean);
            if (!words.length) {
                return this.available;
            }

            return this.available.filter((widget) => {
                const haystack = [widget.label, widget.description, this.areaLabel(widget)]
                    .map((value) => this.text(value).toLowerCase()).join(' ');

                return words.every((word) => haystack.includes(word));
            });
        },

        filtered() {
            return this.activeArea === 'any' ? this.searched : this.searched.filter((widget) => this.areaKey(widget) === this.activeArea);
        },

        areaKeys() {
            const keys = [...new Set(this.available.map((widget) => this.areaKey(widget)))];

            return keys.sort((a, b) => this.areaRank(a) - this.areaRank(b));
        },

        areaChips() {
            const count = (key) => this.searched.filter((widget) => this.areaKey(widget) === key).length;

            return [
                { key: 'any', label: this.$tc('ldd-design.widget.areaAny'), count: this.searched.length },
                ...this.areaKeys.map((key) => ({ key, label: this.areaLabel(this.available.find((widget) => this.areaKey(widget) === key)), count: count(key) })),
            ];
        },

        groups() {
            return this.areaKeys
                .map((key) => ({
                    key,
                    label: this.areaLabel(this.available.find((widget) => this.areaKey(widget) === key)),
                    items: this.filtered.filter((widget) => this.areaKey(widget) === key),
                }))
                .filter((group) => group.items.length);
        },
    },

    watch: {
        open(value) {
            if (value) {
                this.term = '';
                this.activeArea = 'any';
            }
        },
    },

    methods: {
        text(value) {
            return widgetText(this, value) || '';
        },

        areaKey(widget) {
            return widget.area || 'general';
        },

        areaRank(key) {
            if (this.areas?.length) {
                const own = this.areas.findIndex((area) => area.key === key);
                if (own !== -1) {
                    return own;
                }
            }
            const index = WIDGET_AREAS.indexOf(key);

            return index === -1 ? WIDGET_AREAS.length : index;
        },

        areaLabel(widget) {
            if (!widget) {
                return '';
            }
            if (widget.areaLabel) {
                return this.text(widget.areaLabel);
            }
            const key = this.areaKey(widget);
            const given = this.areas?.find((area) => area.key === key);
            if (given?.label) {
                return this.text(given.label);
            }

            return WIDGET_AREAS.includes(key) ? this.$tc(`ldd-design.widget.area.${key}`) : key;
        },

        sizesOf(widget) {
            const list = Array.isArray(widget.sizes) && widget.sizes.length ? widget.sizes.map(widgetSize) : [widgetSize(widget.size)];

            return WIDGET_SIZES.filter((size) => list.includes(size));
        },

        chosenSize(widget) {
            return this.sizes[widget.key] || widgetSize(widget.size || this.sizesOf(widget)[0]);
        },

        isAdded(widget) {
            return !widget.multiple && (this.active || this.added).includes(widget.key);
        },

        add(widget) {
            // Ereignis mit Schlüssel und Größe ('s'|'m'|'l'); wer nur den Schlüssel braucht, nimmt das erste Argument
            this.$emit('add', widget.key, this.chosenSize(widget));
        },

        close() {
            this.$emit('update:open', false);
            this.$emit('close');
        },
    },
};
