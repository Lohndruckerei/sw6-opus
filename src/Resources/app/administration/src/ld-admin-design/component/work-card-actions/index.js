/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Fuß einer Arbeitskarte (ab 4.12, 7.41): rechts unten Hauptknopf `ldd-next-step`, „Verschieben“ und Menü „⋯“ (in dieser Reihenfolge).
 * Nur intern von `ldd-work-card` benutzt; Reihenfolge der Nebenaktionen wie in `ldd-station-actions` (7.20).
 */
export default {
    template: `
<div v-if="items.length || nextStep || showBox" class="ldd-work-card-actions">
    <ldd-position-tools
        v-if="showBox"
        :move="move"
        :move-button="moveButton"
        :return-button="returnButton"
        :move-in="moveIn"
        :busy="busy"
        @moved="$emit('moved', $event)"
    >
        <template v-if="nextStep" #next>
            <ldd-next-step v-bind="nextStep" truncate :busy="busy" @next="$emit('next', $event)" @substep="$emit('substep', $event)" />
        </template>
    </ldd-position-tools>
    <ldd-next-step
        v-else-if="nextStep"
        v-bind="nextStep"
        truncate
        :busy="busy"
        @next="$emit('next', $event)"
        @substep="$emit('substep', $event)"
    />
    <div v-if="showBox && !items.length" class="ldd-work-card-actions__more is--empty" aria-hidden="true">
        <mt-button size="small" variant="secondary" class="is--icon" disabled tabindex="-1"><mt-icon name="regular-ellipsis-h" size="12px" /></mt-button>
    </div>
    <div v-if="items.length" class="ldd-work-card-actions__more">
        <mt-button
            size="small"
            variant="secondary"
            class="is--icon"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            :aria-label="$tc('ldd-design.stationActions.more')"
            :disabled="busy"
            v-tooltip="$tc('ldd-design.stationActions.more')"
            @click.stop="open = !open"
        >
            <mt-icon name="regular-ellipsis-h" size="12px" />
        </mt-button>
        <div v-if="open" class="ldd-work-card-actions__menu" role="menu">
            <button
                v-for="item in items"
                :key="item.key"
                type="button"
                role="menuitem"
                class="ldd-work-card-actions__item"
                :disabled="!!item.disabled"
                :title="item.tooltip || null"
                @click.stop="pick(item)"
            >{{ item.text }}</button>
        </div>
    </div>
</div>`,

    emits: ['action', 'next', 'substep', 'moved'],

    props: {
        actions: { type: Array, default: () => [] },
        nextStep: { type: Object, default: null },
        /** Props für `ldd-move` (4.20); `back`, `move`, `reroute` entfallen dann aus dem Menü */
        move: { type: Object, default: null },
        moveButton: { type: Object, default: null },
        returnButton: { type: Object, default: null },
        moveIn: { type: Object, default: null },
        busy: { type: Boolean, default: false },
    },

    data() {
        return { open: false };
    },

    computed: {
        showBox() {
            const canMove = !!this.move && (Shopware.Service('acl')?.can('ld_ordo.move') ?? true);

            return canMove || !!(this.moveButton || this.returnButton || this.moveIn);
        },

        items() {
            const order = ['back', 'problem', 'followup', 'reroute', 'move', 'skip', 'hold', 'resume'];
            const rank = (item) => {
                const index = order.indexOf(item.key);

                return index === -1 ? order.length : index;
            };

            return this.actions
                .filter((item) => !this.showBox || !['back', 'move', 'reroute', 'return'].includes(item.key))
                .map((item, position) => ({ item, position }))
                .sort((a, b) => (rank(a.item) - rank(b.item)) || (a.position - b.position))
                .map(({ item }) => ({
                    ...item,
                    text: item.label || (order.includes(item.key) ? this.$tc(`ldd-design.stationActions.${item.key}`) : item.key),
                }));
        },
    },

    created() {
        document.addEventListener('click', this.close);
    },

    beforeUnmount() {
        document.removeEventListener('click', this.close);
    },

    methods: {
        close() {
            this.open = false;
        },

        pick(item) {
            this.open = false;
            this.$emit('action', item.key);
        },
    },
};
