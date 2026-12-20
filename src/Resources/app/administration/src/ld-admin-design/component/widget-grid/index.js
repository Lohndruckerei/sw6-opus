/* GENERIERT aus ld-admin-design 4.14.1 (d25a691) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { widgetSize } from '../../widget';

/**
 * Widget-Raster (ab 4.6, DESIGN.md 7.34, KONZEPT-STATIONEN §11.11): ordnet Widgets nach Größe an und lässt sie im Bearbeiten-Modus
 * verschieben (Ziehen mit der Maus, oder Griff fokussieren und Pfeiltasten). Speichert nichts: meldet nur die neue Reihenfolge.
 *
 *   <ldd-widget-grid :items="widgets" :editing="editing" @update:items="widgets = $event; save()">
 *       <template #item="{ item }"><ldd-widget :widget="catalog[item.key]" :item="item" … /></template>
 *   </ldd-widget-grid>
 *
 * - `items`: [{ id, key, size: 's'|'m'|'l', required? }]. S = eine Spalte, M = zwei Spalten, L = zwei Spalten und doppelt hoch.
 * - Pflicht-Widgets (`required`, z. B. „Jetzt zu tun“) stehen immer vorn, lassen sich nicht ziehen und nichts davor schieben.
 * - Lücken füllt das Raster selbst (dichtes Packen); die Reihenfolge der Liste bleibt die Lesereihenfolge.
 */
export default {
    template: `
<div class="ldd-widget-grid" :class="{ 'is--editing': editing }" role="list">
    <div
        v-for="(item, index) in ordered"
        :key="item.id"
        class="ldd-widget-grid__cell"
        :class="['is--' + size(item), { 'is--drag': dragId === item.id, 'is--over': overId === item.id && dragId !== item.id, 'is--required': item.required }]"
        role="listitem"
        :draggable="editing && !item.required ? 'true' : 'false'"
        @dragstart="onDragStart($event, item)"
        @dragover="onDragOver($event, item)"
        @dragleave="onDragLeave(item)"
        @drop.prevent="onDrop(item)"
        @dragend="dragId = null; overId = null"
    >
        <button
            v-if="editing && !item.required"
            type="button"
            class="ldd-widget-grid__grip"
            :aria-label="$tc('ldd-design.widget.moveHelp')"
            v-tooltip="$tc('ldd-design.widget.moveHelp')"
            @keydown="onKey($event, item, index)"
        ><mt-icon name="regular-grip-vertical-s" size="12px" /></button>
        <slot name="item" :item="item" :index="index" />
    </div>
    <slot name="after" />
    <p class="ldd-widget-grid__live" aria-live="polite">{{ live }}</p>
</div>`,

    emits: ['update:items', 'move'],

    props: {
        items: { type: Array, required: true },
        editing: { type: Boolean, required: false, default: false },
    },

    data() {
        return { dragId: null, overId: null, live: '' };
    },

    computed: {
        /** Pflicht-Widgets zuerst, sonst die gegebene Reihenfolge. */
        ordered() {
            return [...this.items.filter((item) => item.required), ...this.items.filter((item) => !item.required)];
        },

        firstFree() {
            return this.ordered.findIndex((item) => !item.required);
        },
    },

    methods: {
        size(item) {
            return widgetSize(item.size);
        },

        onDragStart(event, item) {
            if (!this.editing || item.required) {
                event.preventDefault();

                return;
            }
            this.dragId = item.id;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', item.id);
        },

        onDragOver(event, item) {
            if (!this.dragId || item.required) {
                return;
            }
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            this.overId = item.id;
        },

        onDragLeave(item) {
            if (this.overId === item.id) {
                this.overId = null;
            }
        },

        onDrop(target) {
            const id = this.dragId;
            this.dragId = null;
            this.overId = null;
            if (!id || id === target.id || target.required) {
                return;
            }
            const from = this.ordered.findIndex((item) => item.id === id);
            const to = this.ordered.findIndex((item) => item.id === target.id);
            this.moveTo(from, to);
        },

        onKey(event, item, index) {
            const step = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }[event.key];
            if (!step) {
                return;
            }
            event.preventDefault();
            const target = index + step;
            if (target < this.firstFree || target >= this.ordered.length) {
                return;
            }
            this.moveTo(index, target);
            this.$nextTick(() => {
                this.$el.querySelectorAll('.ldd-widget-grid__cell')[target]?.querySelector('.ldd-widget-grid__grip')?.focus();
            });
        },

        moveTo(from, to) {
            if (from < 0 || to < this.firstFree || from === to) {
                return;
            }
            const list = [...this.ordered];
            const [moved] = list.splice(from, 1);
            list.splice(to, 0, moved);
            this.live = this.$t('ldd-design.widget.moved', { position: to + 1, total: list.length });
            this.$emit('move', { id: moved.id, from, to });
            this.$emit('update:items', list);
        },
    },
};
