/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Kartenliste (ab 4.12, DESIGN.md 7.41): Liste aus `ldd-work-card`, an jeder Station gleich: Sammelleiste, „Alle auswählen“, Blättern **und**
 * „Mehr laden“, Leerzustand. Das Plugin liefert die Einträge und baut die Karten im Slot `card`.
 *
 *   <ldd-work-list :items="rows" item-key="id" selectable v-model:selected="picked" :total="total" :page="page" :limit="25"
 *       :loading="loading" :next-label="'Verpackung'" @page="load" @more="loadMore" @next-all="forwardPicked">
 *       <template #card="{ item, selected, toggle }">
 *           <ldd-work-card :number="item.number" … :selected="selected" selectable @update:selected="toggle" />
 *       </template>
 *       <template #empty>…eigener Leerzustand…</template>
 *   </ldd-work-list>
 *
 * - **Auswahl** (`v-model:selected`, Array von Schlüsseln): „Alle auswählen“ wählt die gezeigten Einträge; Slot `card` bekommt `selected` und `toggle(on)`.
 *   Bei gruppierten Karten (`ldd-work-card positions`) mit `:selection-keys="(item) => item.positions.map((p) => p.id)"` zählen Auswahl, „Alle auswählen“ und Zähler je Position (4.14); `toggle(on)` setzt alle Positionen der Karte.
 * - **Sammelleiste** erscheint bei Auswahl: „{n} gewählt“, `Auswahl aufheben`, dann wie an Karte und Akte „Weiter an …“, „Verschieben“ (Prop `move`,
 *   `positionIds` = Auswahl), Slot `bulk` für weitere Sammelaktionen. „Weiter“ → Ereignis `next-all` mit den gewählten Schlüsseln.
 *   Ab 4.22 mit `:next-step-of="(item, key) => item.nextStep"` (dasselbe Objekt wie `next-step` der Karte): Knopf „Weiter an {Station} ({n})“ bzw.
 *   „Fertig ({n})“ nur, wenn alle Gewählten denselben Schritt haben und keiner einen Grund braucht, sonst ein Hinweis. Ohne die Prop wie bisher `next-label`.
 * - **Blättern und Mehr laden:** `total`, `page`, `limit` → Seitenschalter unten (Ereignis `page`) und „Mehr laden“, solange nicht alles gezeigt wird (`more`).
 * - Tastatur: Pfeil auf/ab wechselt zwischen Karten, Leertaste wählt (Scanner: das Plugin ruft `select(key)`, z. B. `ref.select('2610019')`).
 */
export default {
    template: `
<section class="ldd-work-list" :class="lddDesignClass" :aria-busy="loading ? 'true' : 'false'">
    <div v-if="selectable && items.length" class="ldd-work-list__bar" :class="{ 'is--active': selected.length > 0 }">
        <label class="ldd-work-list__all">
            <input type="checkbox" :checked="allSelected" :indeterminate.prop="someSelected" @change="toggleAll($event.target.checked)" />
            <span>{{ $tc('ldd-design.workList.selectAll') }}</span>
        </label>
        <template v-if="selected.length">
            <span class="ldd-work-list__count">{{ $tc('ldd-design.workList.selected', selected.length, { count: selected.length }) }}</span>
            <button type="button" class="ldd-work-list__clear" @click="$emit('update:selected', [])">{{ $tc('ldd-design.workList.clear') }}</button>
            <span class="ldd-work-list__spacer"></span>
            <ldd-position-tools v-if="bulkMove" :move="bulkMove.move" :move-button="bulkMove.button" :busy="loading" @moved="$emit('moved', $event)">
                <template v-if="bulk.text" #next>
                    <mt-button size="small" variant="primary" class="ldd-work-list__next" :disabled="loading" @click="$emit('next-all', selected)">
                        <mt-icon :name="bulk.final ? 'regular-checkmark' : 'regular-long-arrow-right'" size="12px" />
                        {{ bulk.text }}
                    </mt-button>
                </template>
            </ldd-position-tools>
            <mt-button v-else-if="bulk.text" size="small" variant="primary" class="ldd-work-list__next" :disabled="loading" @click="$emit('next-all', selected)">
                <mt-icon :name="bulk.final ? 'regular-checkmark' : 'regular-long-arrow-right'" size="12px" />
                {{ bulk.text }}
            </mt-button>
            <span v-if="!bulk.text && bulk.hint" class="ldd-work-list__hint" role="status">{{ bulk.hint }}</span>
            <span v-if="bulkMove && bulkMove.hint" class="ldd-work-list__hint" role="status">{{ bulkMove.hint }}</span>
            <slot name="bulk" />
        </template>
    </div>

    <ul v-if="items.length" class="ldd-work-list__items" @keydown.down.prevent="focusStep(1)" @keydown.up.prevent="focusStep(-1)" @keydown.space.self.prevent>
        <li v-for="item in items" :key="item[itemKey]" class="ldd-work-list__item">
            <slot name="card" :item="item" :selected="isSelected(item)" :toggle="(on) => toggle(item, on)" />
        </li>
    </ul>
    <div v-else-if="!loading" class="ldd-work-list__empty">
        <slot name="empty"><mt-empty-state :title="$tc('ldd-design.workList.emptyTitle')" :description="$tc('ldd-design.workList.emptyText')" icon="regular-checkmark-circle" /></slot>
    </div>

    <footer v-if="total > items.length || pages > 1" class="ldd-work-list__pager">
        <span class="ldd-work-list__shown">{{ $tc('ldd-design.workList.shown', 0, { shown: items.length, total }) }}</span>
        <mt-button v-if="total > items.length" size="small" variant="secondary" :disabled="loading" @click="$emit('more')">{{ $tc('ldd-design.workList.more') }}</mt-button>
        <span v-if="pages > 1" class="ldd-work-list__pages">
            <mt-button size="small" variant="secondary" :disabled="loading || page <= 1" @click="$emit('page', page - 1)">{{ $tc('ldd-design.workList.prev') }}</mt-button>
            <span>{{ page }} / {{ pages }}</span>
            <mt-button size="small" variant="secondary" :disabled="loading || page >= pages" @click="$emit('page', page + 1)">{{ $tc('ldd-design.workList.next') }}</mt-button>
        </span>
    </footer>
</section>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['update:selected', 'next-all', 'page', 'more', 'moved'],

    props: {
        items: { type: Array, default: () => [] },
        itemKey: { type: String, default: 'id' },
        selectable: { type: Boolean, default: false },
        selected: { type: Array, default: () => [] },
        total: { type: Number, default: 0 },
        page: { type: Number, default: 1 },
        limit: { type: Number, default: 25 },
        loading: { type: Boolean, default: false },
        /** Name der nächsten Station für die Sammelleiste: „Weiter an {Station} ({n})“ */
        nextLabel: { type: String, default: '' },
        /** 4.22: `(item, key) => next-step` der Karte bzw. Position; hat Vorrang vor `nextLabel` */
        nextStepOf: { type: Function, default: null },
        /** 4.22: Props für `ldd-move` ({ labels, workspaceId, … }); `positionIds` ist ohne Angabe die Auswahl */
        move: { type: Object, default: null },
        /** 4.25: (item, key) => ({ moveButton }) je Eintrag bzw. Position; Vorgabe: `positions[]`/`rows[]` zum Schlüssel, sonst der Eintrag (4.25.2). Für den Hinweis bei gemischter Auswahl. */
        toolsOf: { type: Function, default: null },
        /**
         * Auswahl je Position (4.14): `(item) => [positionId, …]` für gruppierte Karten. „Alle auswählen“ und der Zähler
         * arbeiten dann mit diesen Schlüsseln statt mit dem `item-key` der Karte; ohne Angabe wie bisher ein Schlüssel je Karte.
         */
        selectionKeys: { type: Function, default: null },
    },

    computed: {
        /** Sammelleiste (4.25): derselbe Kasten für alle markierten; was nicht geht, wird gezählt und begründet. */
        bulkMove() {
            if (!this.move || !(Shopware.Service('acl')?.can('ld_ordo.move') ?? true)) {
                return null;
            }
            // wie beim „Weiter“: Schlüssel je Karte bzw. je Position (`selection-keys`)
            const items = new Map(this.items.flatMap((item) => this.keysOf(item).map((key) => [key, item])));
            const picked = this.selected.map((key) => {
                const item = items.get(key);
                const tools = item ? (this.toolsOf ? this.toolsOf(item, key) : this.entryOf(item, key)) : null;

                return { key, button: tools?.moveButton || null };
            });
            const movable = picked.filter((entry) => entry.button?.mode !== 'none');
            const blocked = picked.filter((entry) => entry.button?.mode === 'none');
            const reasons = [...new Set(blocked.map((entry) => entry.button.reason).filter(Boolean))].join(' ');
            const fetch = movable.length && movable.every((entry) => entry.button?.mode === 'fetch');
            let button = null;
            if (!movable.length) {
                button = { mode: 'none', reason: reasons };
            } else if (fetch) {
                button = { mode: 'fetch', text: movable[0].button.text };
            }

            return {
                button,
                move: { ...this.move, positionIds: this.move.positionIds || movable.map((entry) => entry.key) },
                hint: blocked.length && movable.length
                    ? this.$tc('ldd-design.tools.partial', 0, { ok: movable.length, total: picked.length, reasons })
                    : '',
            };
        },

        pages() {
            return this.limit > 0 ? Math.ceil(this.total / this.limit) : 1;
        },

        /** Sammel-„Weiter“: Knopftext oder Hinweis, warum es keinen gibt */
        bulk() {
            const count = this.selected.length;
            const to = (station) => this.$tc('ldd-design.workList.nextAll', 0, { station, count });
            if (!this.nextStepOf) {
                return { text: this.nextLabel ? to(this.nextLabel) : '' };
            }
            const items = new Map(this.items.flatMap((item) => this.keysOf(item).map((key) => [key, item])));
            // nicht geladene Schlüssel (andere Seite) lassen sich nicht prüfen
            const steps = this.selected.map((key) => (items.has(key) ? this.nextStepOf(items.get(key), key) : null));
            if (!steps.some((step) => step?.next)) {
                return {};
            }
            if (steps.some((step) => !step?.next)) {
                return { hint: this.$tc('ldd-design.workList.bulkMissing') };
            }
            const { label, final } = steps[0].next;
            if (steps.some((step) => step.next.label !== label || !!step.next.final !== !!final)) {
                return { hint: this.$tc('ldd-design.workList.bulkDiffers') };
            }
            if (steps.some((step) => step.reasonRequired)) {
                return { hint: this.$tc('ldd-design.workList.bulkReason') };
            }

            return final
                ? { final: true, text: this.$tc('ldd-design.workList.finishAll', 0, { count }) }
                : { text: to(label) };
        },

        keys() {
            return this.items.flatMap((item) => this.keysOf(item));
        },

        allSelected() {
            return this.keys.length > 0 && this.keys.every((key) => this.selected.includes(key));
        },

        someSelected() {
            return !this.allSelected && this.keys.some((key) => this.selected.includes(key));
        },
    },

    methods: {
        keysOf(item) {
            return this.selectionKeys ? this.selectionKeys(item) : [item[this.itemKey]];
        },

        /** Gruppierte Karte: die Position zum Schlüssel (`positions[]` bzw. `rows[]`), sonst der Eintrag selbst */
        entryOf(item, key) {
            return (item.positions || item.rows || []).find((row) => row.id === key || row.positionId === key) || item;
        },

        /** Karte gilt als gewählt, wenn alle ihre Schlüssel gewählt sind (mindestens einer vorhanden) */
        isSelected(item) {
            const keys = this.keysOf(item);

            return keys.length > 0 && keys.every((key) => this.selected.includes(key));
        },

        toggle(item, on) {
            const keys = this.keysOf(item);
            const rest = this.selected.filter((value) => !keys.includes(value));
            this.$emit('update:selected', on ? [...rest, ...keys] : rest);
        },

        /** auch für Scanner: `select(key)` wählt, `select(key, false)` löst */
        select(key, on = true) {
            const rest = this.selected.filter((value) => value !== key);
            this.$emit('update:selected', on ? [...rest, key] : rest);
        },

        toggleAll(on) {
            const rest = this.selected.filter((key) => !this.keys.includes(key));
            this.$emit('update:selected', on ? [...rest, ...this.keys] : rest);
        },

        focusStep(step) {
            const cards = Array.from(this.$el.querySelectorAll('.ldd-work-card.is--clickable, .ldd-work-card[tabindex]'));
            const index = cards.indexOf(document.activeElement);
            cards[Math.min(cards.length - 1, Math.max(0, index + step))]?.focus();
        },
    },
};
