/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { widgetSize } from '../../widget';

/** Finger/Stift: so lange am Griff halten, bis die Box „aufgenommen“ ist */
const HOLD_MS = 250;
/** Maus: ab dieser Strecke wird aus dem Klick ein Ziehen */
const DRAG_PX = 5;
/** Finger: wer sich während des Haltens weiter bewegt, will scrollen */
const SCROLL_PX = 10;
/** Rand des Fensters, an dem beim Ziehen mitgescrollt wird */
const EDGE_PX = 70;
const UNDO_MS = 12000;
/** Hier beginnt kein Ziehen (außer am Griff) */
const CONTROLS = 'button, input, textarea, select, a, label';

/**
 * Widget-Raster (ab 4.6, DESIGN.md 7.34, KONZEPT-STATIONEN §11.11): ordnet Widgets nach Größe an und lässt sie verschieben
 * (Ziehen mit Maus, Finger oder Stift, oder Griff fokussieren und Pfeiltasten). Speichert nichts: meldet nur die neue Reihenfolge.
 *
 *   <ldd-widget-grid :items="widgets" :editing="editing" :arrangement="arrangement"
 *       @update:items="widgets = $event; save()" @update:arrangement="arrangement = $event">
 *       <template #item="{ item }"><ldd-widget :widget="catalog[item.key]" :item="item" … /></template>
 *   </ldd-widget-grid>
 *
 * - `groups` (ab 4.17): [{ id, title, icon? }] und je Widget `group: <id>` → Überschrift je Gruppe (z. B. je Arbeitsplatz auf „Mein Tag“),
 *   Reihenfolge wie in `groups`. Pflicht-Widgets ohne Gruppe stehen ganz oben.
 * - `items`: [{ id, key, size: 's'|'m'|'l', required?, movable?, group? }]. S = eine Spalte, M = zwei Spalten, L = zwei Spalten und doppelt hoch.
 * - Pflicht-Widgets (`required`, z. B. „Jetzt zu tun“) stehen immer vorn, lassen sich nicht ziehen und nichts davor schieben.
 *   `movable: true` (ab 4.24) = Pflicht (nicht entfernbar), aber verschiebbar.
 * - `arrangement` (ab 4.24) 'grouped' | 'free'. **Ohne die Eigenschaft wie bisher:** ziehen nur im Bearbeiten-Modus, nur in der Gruppe.
 *   Gesetzt: verschieben auch ohne Bearbeiten-Modus (Griff beim Überfahren bzw. Fokus) und über Gruppen hinweg. Eine Box in eine andere
 *   Gruppe meldet `update:arrangement` 'free' (Reihenfolge bleibt, wie sichtbar); 'free' = ein Raster ohne Überschriften, die
 *   Gruppe steht klein an der Box. Zurück im Bearbeiten-Modus mit „Nach Arbeitsplatz ordnen“. Nach jeder Änderung „Rückgängig“.
 * - Lücken füllt das Raster selbst (dichtes Packen); die Reihenfolge der Liste bleibt die Lesereihenfolge.
 */
export default {
    template: `
<div ref="root" class="ldd-widget-groups" :class="{ 'is--moving': !!dragId }">
    <div v-if="editing && isFree && groups.length" class="ldd-widget-groups__tools">
        <mt-button variant="secondary" size="small" @click="byGroup">
            <mt-icon name="regular-bars-s" size="12px" />
            {{ $tc('ldd-design.widget.byWorkspace') }}
        </mt-button>
    </div>
    <section v-for="(block, blockIndex) in blocks" :key="block.key" class="ldd-widget-groups__block">
        <h2 v-if="block.group" class="ldd-widget-groups__title">
            <mt-icon v-if="block.group.icon" :name="block.group.icon" size="16px" />
            {{ block.group.title }}
        </h2>
        <div class="ldd-widget-grid" :class="{ 'is--editing': editing, 'is--flexible': flexible }" role="list" :data-block="block.key" :aria-label="block.group ? block.group.title : null">
            <div
                v-for="item in block.items"
                :key="item.id"
                class="ldd-widget-grid__cell"
                :class="['is--' + size(item), {
                    'is--lifted': dragId === item.id,
                    'is--before': over && over.id === item.id && !over.after,
                    'is--after': over && over.id === item.id && over.after,
                    'is--required': isFixed(item),
                    'has--origin': origin(item),
                }]"
                role="listitem"
                :data-id="item.id"
                @pointerdown="onPointerDown($event, item)"
            >
                <button
                    v-if="canDrag(item)"
                    type="button"
                    class="ldd-widget-grid__grip"
                    :aria-label="$tc('ldd-design.widget.moveHelp')"
                    :title="$tc('ldd-design.widget.moveHelp')"
                    @keydown="onKey($event, item)"
                    @click.stop.prevent
                    @contextmenu.prevent
                ><mt-icon name="regular-grip-vertical-s" size="12px" /></button>
                <slot name="item" :item="item" :index="ordered.indexOf(item)" />
                <span v-if="origin(item)" class="ldd-widget-grid__origin">{{ origin(item) }}</span>
            </div>
            <slot v-if="blockIndex === blocks.length - 1" name="after" />
        </div>
    </section>
    <p v-if="over && over.frees" class="ldd-widget-groups__note is--hint">{{ $tc('ldd-design.widget.freeHint') }}</p>
    <p v-else-if="undo" class="ldd-widget-groups__note">
        <span>{{ undo.text }}</span>
        <button type="button" @click="revert">{{ $tc('ldd-design.widget.undo') }}</button>
    </p>
    <p class="ldd-widget-grid__live" aria-live="polite">{{ live }}</p>
</div>`,

    emits: ['update:items', 'update:arrangement', 'move', 'drag-start', 'drag-end'],

    props: {
        items: { type: Array, required: true },
        editing: { type: Boolean, required: false, default: false },
        groups: { type: Array, required: false, default: () => [] },
        arrangement: { type: String, required: false, default: null, validator: (value) => value === null || ['grouped', 'free'].includes(value) },
    },

    data() {
        return { dragId: null, over: null, undo: null, live: '' };
    },

    computed: {
        flexible() {
            return this.arrangement !== null;
        },

        isFree() {
            return this.arrangement === 'free';
        },

        /** Blöcke in Anzeigereihenfolge: Pflicht ohne Gruppe, die Gruppen, Rest ohne Gruppe; ohne `groups` oder frei ein Block. */
        blocks() {
            const pinned = (list) => [...list.filter((item) => this.isFixed(item)), ...list.filter((item) => !this.isFixed(item))];
            if (!this.groups.length || this.isFree) {
                return [{ key: 'all', group: null, items: pinned(this.items) }];
            }
            const known = new Set(this.groups.map((group) => group.id));
            const loose = this.items.filter((item) => !known.has(item.group));

            const blocks = [
                { key: 'top', group: null, items: pinned(loose.filter((item) => item.required)) },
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

    beforeUnmount() {
        this.endDrag();
        window.clearTimeout(this.undoTimer);
    },

    methods: {
        size(item) {
            return widgetSize(item.size);
        },

        isFixed(item) {
            return !!item.required && !(this.flexible && item.movable);
        },

        canDrag(item) {
            return (this.editing || this.flexible) && !this.isFixed(item);
        },

        origin(item) {
            return this.isFree ? (this.groups.find((group) => group.id === item.group)?.title || '') : '';
        },

        blockOf(item) {
            return this.blocks.find((block) => block.items.includes(item));
        },

        /** Nie ein Pflicht-Widget und nie davor; über Gruppen hinweg nur mit `arrangement`. */
        mayDrop(source, target) {
            return !!source && !!target && source !== target && !this.isFixed(source) && !this.isFixed(target)
                && (this.flexible || this.blockOf(source) === this.blockOf(target));
        },

        onPointerDown(event, item) {
            if (event.button !== 0 || !event.isPrimary || !this.canDrag(item)) {
                return;
            }
            const grip = event.target.closest('.ldd-widget-grid__grip');
            const mouse = event.pointerType === 'mouse';
            // Maus: am Griff, im Bearbeiten-Modus auch auf der Fläche. Finger/Stift: nur am Griff.
            if (!grip && (!mouse || !this.editing || event.target.closest(CONTROLS))) {
                return;
            }
            this.endDrag();
            if (mouse) {
                event.preventDefault();
            }
            const press = { id: item.id, pointer: event.pointerId, x: event.clientX, y: event.clientY, px: event.clientX, py: event.clientY, mouse, active: false };
            press.move = (e) => this.onPointerMove(e);
            press.up = (e) => this.onPointerUp(e);
            press.cancel = () => this.endDrag();
            press.key = (e) => {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    this.endDrag();
                }
            };
            press.touch = (e) => { if (press.active) { e.preventDefault(); } };
            window.addEventListener('pointermove', press.move);
            window.addEventListener('pointerup', press.up);
            window.addEventListener('pointercancel', press.cancel);
            window.addEventListener('blur', press.cancel);
            window.addEventListener('keydown', press.key, true);
            window.addEventListener('touchmove', press.touch, { passive: false });
            this.press = press;
            if (!mouse) {
                press.hold = window.setTimeout(() => this.startDrag(), HOLD_MS);
            }
        },

        startDrag() {
            const press = this.press;
            if (!press) {
                return;
            }
            press.active = true;
            this.dragId = press.id;
            this.undo = null;
            this.$emit('drag-start', press.id);
            if (!press.mouse) {
                window.navigator.vibrate?.(15);
            }
            const scroller = this.scroller();
            const step = () => {
                if (this.press !== press) {
                    return;
                }
                const box = scroller === document.scrollingElement ? { top: 0, bottom: window.innerHeight } : scroller.getBoundingClientRect();
                const speed = press.py < box.top + EDGE_PX ? -12 : (press.py > box.bottom - EDGE_PX ? 12 : 0);
                if (speed) {
                    scroller.scrollTop += speed;
                    this.aim(press.px, press.py);
                }
                press.frame = window.requestAnimationFrame(step);
            };
            press.frame = window.requestAnimationFrame(step);
        },

        scroller() {
            let node = this.$refs.root?.parentElement;
            while (node) {
                if (node.scrollHeight > node.clientHeight + 1 && /auto|scroll/.test(window.getComputedStyle(node).overflowY)) {
                    return node;
                }
                node = node.parentElement;
            }

            return document.scrollingElement;
        },

        onPointerMove(event) {
            const press = this.press;
            if (!press || event.pointerId !== press.pointer) {
                return;
            }
            press.px = event.clientX;
            press.py = event.clientY;
            if (!press.active) {
                const distance = Math.hypot(event.clientX - press.x, event.clientY - press.y);
                if (press.mouse && distance > DRAG_PX) {
                    this.startDrag();
                } else if (!press.mouse && distance > SCROLL_PX) {
                    this.endDrag();
                }

                return;
            }
            event.preventDefault();
            this.aim(event.clientX, event.clientY);
        },

        /** Wohin fiele die Box? Auf einer Box: an ihre Stelle. Auf der freien Fläche eines Blocks: an sein Ende. */
        aim(x, y) {
            const source = this.ordered.find((item) => item.id === this.dragId);
            const under = document.elementFromPoint(x, y);
            if (!source || !under || !this.$refs.root.contains(under)) {
                this.over = null;

                return;
            }
            const cell = under.closest('.ldd-widget-grid__cell');
            let target = null;
            let after = false;
            if (cell) {
                target = this.ordered.find((item) => item.id === cell.dataset.id);
                after = this.ordered.indexOf(source) < this.ordered.indexOf(target);
            } else {
                // Lücke innerhalb eines Blocks (auch die Überschrift): hinter die letzte Box
                const section = under.closest('.ldd-widget-groups__block');
                const key = section?.querySelector('.ldd-widget-grid')?.dataset.block;
                const items = this.blocks.find((block) => block.key === key)?.items || [];
                target = items[items.length - 1] || null;
                after = true;
                if (target === source) {
                    target = null;
                }
            }
            if (!this.mayDrop(source, target)) {
                this.over = null;

                return;
            }
            this.over = { id: target.id, after, frees: !this.isFree && this.groups.length > 0 && this.blockOf(source) !== this.blockOf(target) };
        },

        onPointerUp(event) {
            const press = this.press;
            if (!press || event.pointerId !== press.pointer) {
                return;
            }
            const { active, id } = press;
            if (active) {
                this.aim(event.clientX, event.clientY);
            }
            const over = this.over;
            this.endDrag();
            if (!active) {
                return;
            }
            // Der Klick, den der Browser nach dem Loslassen auslöst, darf das Ziel der Box nicht öffnen
            const swallow = (e) => { e.preventDefault(); e.stopPropagation(); };
            window.addEventListener('click', swallow, true);
            window.setTimeout(() => window.removeEventListener('click', swallow, true), 0);
            if (over) {
                this.place(id, over.id, over.after);
            }
        },

        endDrag() {
            const press = this.press;
            this.press = null;
            this.dragId = null;
            this.over = null;
            if (!press) {
                return;
            }
            window.clearTimeout(press.hold);
            window.cancelAnimationFrame(press.frame);
            window.removeEventListener('pointermove', press.move);
            window.removeEventListener('pointerup', press.up);
            window.removeEventListener('pointercancel', press.cancel);
            window.removeEventListener('blur', press.cancel);
            window.removeEventListener('keydown', press.key, true);
            window.removeEventListener('touchmove', press.touch);
            if (press.active) {
                this.$emit('drag-end', press.id);
            }
        },

        onKey(event, item) {
            const step = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }[event.key];
            if (!step) {
                return;
            }
            event.preventDefault();
            const target = this.ordered[this.ordered.indexOf(item) + step];
            if (!this.mayDrop(item, target)) {
                return;
            }
            this.place(item.id, target.id, step > 0);
            this.$nextTick(() => {
                [...this.$refs.root.querySelectorAll('.ldd-widget-grid__cell')]
                    .find((cell) => cell.dataset.id === item.id)?.querySelector('.ldd-widget-grid__grip')?.focus();
            });
        },

        /** Box vor bzw. hinter die Zielbox setzen (Reihenfolge = sichtbare Reihenfolge). */
        place(id, targetId, after) {
            const source = this.ordered.find((item) => item.id === id);
            const target = this.ordered.find((item) => item.id === targetId);
            if (!this.mayDrop(source, target)) {
                return;
            }
            const from = this.ordered.indexOf(source);
            const list = this.ordered.filter((item) => item !== source);
            const to = list.indexOf(target) + (after ? 1 : 0);
            list.splice(to, 0, source);
            const frees = this.flexible && !this.isFree && this.groups.length > 0 && this.blockOf(source) !== this.blockOf(target);
            if (!frees && to === from) {
                return;
            }
            this.live = this.$t('ldd-design.widget.moved', { position: to + 1, total: list.length });
            if (this.flexible) {
                this.remember(this.$tc(`ldd-design.widget.${frees ? 'nowFree' : 'boxMoved'}`));
            }
            this.$emit('move', { id, from, to });
            if (frees) {
                this.$emit('update:arrangement', 'free');
            }
            this.$emit('update:items', list);
        },

        byGroup() {
            this.remember(this.$tc('ldd-design.widget.sorted'));
            this.live = this.undo.text;
            this.$emit('update:arrangement', 'grouped');
            this.$emit('update:items', [...this.ordered]);
        },

        /** Stand vor der Änderung für „Rückgängig“ merken (nur die Reihenfolge, die Daten bleiben aktuell). */
        remember(text) {
            window.clearTimeout(this.undoTimer);
            this.undo = { text, ids: this.ordered.map((item) => item.id), arrangement: this.arrangement };
            this.undoTimer = window.setTimeout(() => { this.undo = null; }, UNDO_MS);
        },

        revert() {
            const undo = this.undo;
            this.undo = null;
            if (!undo) {
                return;
            }
            const byId = new Map(this.items.map((item) => [item.id, item]));
            const list = undo.ids.map((id) => byId.get(id)).filter(Boolean);
            list.push(...this.items.filter((item) => !undo.ids.includes(item.id)));
            this.live = this.$tc('ldd-design.widget.undone');
            if (undo.arrangement !== this.arrangement) {
                this.$emit('update:arrangement', undo.arrangement);
            }
            this.$emit('update:items', list);
        },
    },
};
