/* GENERIERT aus ld-admin-design 4.22.1 (aa50274) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { widgetSize } from '../../widget';

/**
 * Widget-Raster (ab 4.6, DESIGN.md 7.34, KONZEPT-STATIONEN §11.11): ordnet Widgets nach Größe an und lässt sie im Bearbeiten-Modus
 * verschieben (Ziehen mit der Maus, oder Griff fokussieren und Pfeiltasten). Speichert nichts: meldet nur die neue Reihenfolge.
 *
 *   <ldd-widget-grid :items="widgets" :editing="editing" @update:items="widgets = $event; save()">
 *       <template #item="{ item }"><ldd-widget :widget="catalog[item.key]" :item="item" … /></template>
 *   </ldd-widget-grid>
 *
 * - `groups` (ab 4.17): [{ id, title, icon? }] und je Widget `group: <id>` → Überschrift je Gruppe (z. B. je Arbeitsplatz auf „Mein Tag“),
 *   Reihenfolge wie in `groups`. Verschoben wird nur innerhalb der Gruppe. Pflicht-Widgets ohne Gruppe stehen ganz oben.
 * - `items`: [{ id, key, size: 's'|'m'|'l', required?, group? }]. S = eine Spalte, M = zwei Spalten, L = zwei Spalten und doppelt hoch.
 * - Pflicht-Widgets (`required`, z. B. „Jetzt zu tun“) stehen immer vorn, lassen sich nicht ziehen und nichts davor schieben.
 * - Lücken füllt das Raster selbst (dichtes Packen); die Reihenfolge der Liste bleibt die Lesereihenfolge.
 */
export default {
    template: `
<div class="ldd-widget-groups">
    <section v-for="(block, blockIndex) in blocks" :key="block.key" class="ldd-widget-groups__block">
        <h2 v-if="block.group" class="ldd-widget-groups__title">
            <mt-icon v-if="block.group.icon" :name="block.group.icon" size="16px" />
            {{ block.group.title }}
        </h2>
        <div class="ldd-widget-grid" :class="{ 'is--editing': editing }" role="list" :aria-label="block.group ? block.group.title : null">
            <div
                v-for="item in block.items"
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
                    @keydown="onKey($event, item, ordered.indexOf(item))"
                ><mt-icon name="regular-grip-vertical-s" size="12px" /></button>
                <slot name="item" :item="item" :index="ordered.indexOf(item)" />
            </div>
            <slot v-if="blockIndex === blocks.length - 1" name="after" />
        </div>
    </section>
    <p class="ldd-widget-grid__live" aria-live="polite">{{ live }}</p>
</div>`,

    emits: ['update:items', 'move'],

    props: {
        items: { type: Array, required: true },
        editing: { type: Boolean, required: false, default: false },
        groups: { type: Array, required: false, default: () => [] },
    },

    data() {
        return { dragId: null, overId: null, live: '' };
    },

    computed: {
        /** Blöcke in Anzeigereihenfolge: Pflicht ohne Gruppe, die Gruppen, Rest ohne Gruppe; ohne `groups` ein Block. */
        blocks() {
            const pinned = (list) => [...list.filter((item) => item.required), ...list.filter((item) => !item.required)];
            if (!this.groups.length) {
                return [{ key: 'all', group: null, items: pinned(this.items) }];
            }
            const known = new Set(this.groups.map((group) => group.id));
            const loose = this.items.filter((item) => !known.has(item.group));

            const blocks = [
                { key: 'top', group: null, items: loose.filter((item) => item.required) },
                ...this.groups.map((group) => ({ key: `g:${group.id}`, group, items: pinned(this.items.filter((item) => item.group === group.id)) })),
                { key: 'rest', group: null, items: loose.filter((item) => !item.required) },
            ].filter((block) => block.items.length);

            // Ein Block bleibt immer, damit der Slot `after` erscheint
            return blocks.length ? blocks : [{ key: 'rest', group: null, items: [] }];
        },

        /** Alle Widgets in Lesereihenfolge (so meldet `update:items` sie auch). */
        ordered() {
            return this.blocks.flatMap((block) => block.items);
        },
    },

    methods: {
        size(item) {
            return widgetSize(item.size);
        },

        /** Verschieben nur innerhalb des Blocks und nie vor ein Pflicht-Widget */
        mayMove(from, to) {
            const source = this.ordered[from];
            const target = this.ordered[to];

            return !!source && !!target && from !== to && !source.required && !target.required
                && this.blocks.some((block) => block.items.includes(source) && block.items.includes(target));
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
            const from = this.ordered.findIndex((entry) => entry.id === this.dragId);
            if (!this.dragId || (this.dragId !== item.id && !this.mayMove(from, this.ordered.indexOf(item)))) {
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
            if (!this.mayMove(index, target)) {
                return;
            }
            this.moveTo(index, target);
            this.$nextTick(() => {
                this.$el.querySelectorAll('.ldd-widget-grid__cell')[target]?.querySelector('.ldd-widget-grid__grip')?.focus();
            });
        },

        moveTo(from, to) {
            if (!this.mayMove(from, to)) {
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
