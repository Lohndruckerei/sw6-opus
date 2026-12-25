/* GENERIERT aus ld-admin-design 4.25.1 (d5937cb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { formatWidgetValue, widgetSchema, widgetSize, widgetText, WIDGET_SIZES } from '../../widget';

/**
 * Widget-Rahmen (ab 4.6, DESIGN.md 7.34, KONZEPT-STATIONEN §11.11). Reine Anzeige; Daten und Speichern liefert Ordo.
 *
 *   <ldd-widget :widget="w" :loading :error :editing                       // w = Widget aus Ordo GET /widgets (mit data)
 *       @open="to => …" @settings="w => …" @remove="w => …" @resize="(size, w) => …" />
 *   oder einzeln: :title :size :sizes :required :to :data (bzw. :tile) :empty="Text" — einzelne Props gehen dem Widget-Objekt vor.
 *
 * Größen: **S** = Zahl (Wert, Einheit, Kurztext, Vergleich), **M** = Liste (zusätzlich bis 8 Zeilen `rows`), **L** = Diagramm
 * (zusätzlich Balken aus `series`, bis 31 Punkte). Kopf: Icon, Titel, Zahnrad (nur mit `settings`), ✕ Entfernen (nie bei `required`).
 * Im Bearbeiten-Modus Größenwahl S/M/L (nur die `sizes` des Widgets) und kein Klick ins Ziel.
 * Slot default: eigener Inhalt statt der Standardanzeige (Props bleiben, z. B. für Wetter oder Notizzettel).
 */
export default {
    template: `
<article
    class="ldd-widget"
    :class="classes"
    :aria-busy="loading ? 'true' : 'false'"
>
    <header class="ldd-widget__head">
        <mt-icon v-if="widget.icon" :name="widget.icon" size="14px" class="ldd-widget__icon" />
        <h3 class="ldd-widget__title" :title="heading">{{ heading }}</h3>
        <mt-icon v-if="isRequired" name="regular-lock" size="12px" class="ldd-widget__lock" v-tooltip="$tc('ldd-design.widget.' + (widget.movable || item?.movable ? 'requiredMovable' : 'required'))" />
        <span class="ldd-widget__tools">
            <button
                v-if="hasSettings"
                type="button"
                class="ldd-widget__tool"
                :aria-label="$t('ldd-design.widget.settingsOf', { name: heading })"
                v-tooltip="$tc('ldd-design.widget.settings')"
                @click.stop="$emit('settings', current)"
            ><mt-icon name="regular-cog-s" size="14px" /></button>
            <button
                v-if="editing && !isRequired"
                type="button"
                class="ldd-widget__tool is--remove"
                :aria-label="$t('ldd-design.widget.removeOf', { name: heading })"
                v-tooltip="$tc('ldd-design.widget.remove')"
                @click.stop="$emit('remove', current)"
            ><mt-icon name="regular-times-s" size="14px" /></button>
        </span>
    </header>

    <div v-if="editing && sizeOptions.length > 1" class="ldd-widget__sizes" role="group" :aria-label="$tc('ldd-design.widget.size')">
        <button
            v-for="option in sizeOptions"
            :key="option"
            type="button"
            :aria-pressed="option === currentSize ? 'true' : 'false'"
            :class="{ 'is--active': option === currentSize }"
            v-tooltip="$tc('ldd-design.widget.sizes.' + option)"
            @click.stop="$emit('resize', option, current)"
        >{{ option.toUpperCase() }}</button>
    </div>

    <component
        :is="target ? 'a' : 'div'"
        class="ldd-widget__body"
        :href="target ? '#' : null"
        @click="onOpen"
    >
        <slot :size="currentSize" :data="tileData" :widget="widget" :loading="loading" :error="error">
            <p v-if="error" class="ldd-widget__error">
                <mt-icon name="regular-exclamation-triangle" size="14px" />
                {{ $tc('ldd-design.widget.error') }}
            </p>
            <template v-else>
                <b v-if="loading || !isEmpty" class="ldd-widget__value">
                    {{ loading ? '…' : value }}<small v-if="unit" class="ldd-widget__unit">{{ unit }}</small>
                </b>
                <span v-if="compare" class="ldd-widget__text">{{ compare }}</span>
                <span v-if="hint" class="ldd-widget__text">{{ hint }}</span>

                <ul v-if="currentSize !== 's' && rows.length" class="ldd-widget__rows">
                    <li v-for="(row, index) in rows" :key="index">
                        <a v-if="row.to && !editing && !target" href="#" @click.prevent.stop="$emit('open', row.to)">{{ row.label }}</a>
                        <span v-else>{{ row.label }}</span>
                        <b v-if="row.value">{{ row.value }}</b>
                    </li>
                </ul>

                <div v-if="currentSize === 'l' && bars.length" class="ldd-widget__chart" role="img" :aria-label="chartLabel">
                    <i
                        v-for="(bar, index) in bars"
                        :key="index"
                        :style="{ height: bar.height + '%' }"
                        :title="bar.title"
                    />
                </div>
                <p v-if="!loading && isEmpty" class="ldd-widget__empty">{{ empty || $tc('ldd-design.widget.empty') }}</p>
            </template>
        </slot>
    </component>
</article>`,

    emits: ['open', 'settings', 'remove', 'resize'],

    props: {
        /** Widget aus Ordo (mit `data`) oder Katalog-Eintrag: { id?, key, label, icon?, size, sizes?, required?, settingsSchema?, to?, data? } */
        widget: { type: Object, required: false, default: () => ({}) },
        /** Widget auf der Seite, wenn getrennt vom Katalog-Eintrag geführt: { id, key, size, settings, required? } */
        item: { type: Object, required: false, default: null },
        /** Kachel-Daten (7.23); Vorgabe `widget.data`. `tile` ist derselbe Wert unter anderem Namen. */
        data: { type: Object, required: false, default: null },
        tile: { type: Object, required: false, default: null },
        title: { type: String, required: false, default: null },
        size: { type: String, required: false, default: null },
        sizes: { type: Array, required: false, default: null },
        required: { type: Boolean, required: false, default: undefined },
        /** Ziel der ganzen Fläche; Vorgabe `data.to`, sonst `widget.to` */
        to: { type: Object, required: false, default: null },
        state: { type: String, required: false, default: null },
        /** Text für den ruhigen leeren Zustand; Vorgabe „Keine Daten“ */
        empty: { type: String, required: false, default: null },
        loading: { type: Boolean, required: false, default: false },
        error: { type: Boolean, required: false, default: false },
        /** Startseite wird bearbeitet: Größe, Entfernen, Ziehen; kein Sprung ins Ziel */
        editing: { type: Boolean, required: false, default: false },
    },

    computed: {
        /** Das Widget, das die Ereignisse tragen: `item`, sonst `widget`. */
        current() {
            return this.item || this.widget;
        },

        tileData() {
            return this.data || this.tile || this.widget.data || null;
        },

        currentSize() {
            return widgetSize(this.size || this.item?.size || this.widget.size);
        },

        sizeOptions() {
            const source = this.sizes || this.widget.sizes;
            const list = Array.isArray(source) && source.length ? source.map(widgetSize) : [this.currentSize];

            return WIDGET_SIZES.filter((size) => list.includes(size));
        },

        isRequired() {
            return this.required !== undefined ? this.required : !!(this.widget.required || this.item?.required);
        },

        hasSettings() {
            return widgetSchema(this.widget).length > 0;
        },

        heading() {
            return this.title || widgetText(this, this.widget.label || this.tileData?.label) || this.widget.key || '';
        },

        target() {
            return this.editing ? null : (this.to || this.tileData?.to || this.widget.to || null);
        },

        format() {
            return this.tileData?.format || 'number';
        },

        value() {
            return formatWidgetValue(this.tileData?.value, this.format);
        },

        unit() {
            return ['number', 'text'].includes(this.format) && !this.loading ? (this.tileData?.unit || '') : '';
        },

        hint() {
            return widgetText(this, this.tileData?.hint || this.tileData?.text || '');
        },

        compare() {
            const compare = this.tileData?.compare;
            if (!compare || compare.value === undefined || compare.value === null) {
                return '';
            }
            const arrow = { up: '↑ ', down: '↓ ', flat: '→ ' }[compare.trend] || '';
            const label = widgetText(this, compare.label) || this.$tc('ldd-design.home.compare');

            return `${arrow}${label}: ${formatWidgetValue(compare.value, this.format)}${this.unit ? ` ${this.unit}` : ''}`;
        },

        rows() {
            const limit = this.currentSize === 'l' ? 5 : 8;

            return (this.tileData?.rows || this.tileData?.items || []).slice(0, limit).map((row) => ({
                label: widgetText(this, row.label),
                value: row.value === undefined || row.value === null ? '' : formatWidgetValue(row.value, row.format || this.format),
                to: row.to || null,
            }));
        },

        bars() {
            const series = Array.isArray(this.tileData?.series) ? this.tileData.series.slice(-31) : [];
            const max = Math.max(0, ...series.map((bar) => Number(bar.value) || 0));

            return series.map((bar) => ({
                height: max ? Math.max(3, Math.round((Number(bar.value) || 0) / max * 100)) : 3,
                title: `${widgetText(this, bar.label)}: ${formatWidgetValue(bar.value, this.format)}`,
            }));
        },

        chartLabel() {
            return this.bars.map((bar) => bar.title).join(', ');
        },

        isEmpty() {
            return !this.tileData || (this.tileData.value === undefined && !this.rows.length && !this.bars.length);
        },

        classes() {
            return [
                `is--${this.currentSize}`,
                (this.state || this.tileData?.state) ? `is--${this.state || this.tileData.state}` : null,
                {
                    'is--editing': this.editing,
                    'is--required': this.isRequired,
                    'is--link': !!this.target,
                    'is--error': this.error,
                },
            ];
        },
    },

    methods: {
        onOpen(event) {
            if (!this.target) {
                return;
            }
            event.preventDefault();
            this.$emit('open', this.target);
        },
    },
};
