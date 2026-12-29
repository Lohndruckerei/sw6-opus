/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Kachelübersicht mit Durchlaufbalken (DESIGN.md 7.13), z. B. Stationen je Prozess.
 *
 * Oben ein Balken über alle Gruppen (Breite = offene Einträge, Farbe = schlechtester Zustand, ein Klick springt
 * zur Gruppe), dazu Filter „Mit Arbeit | Alle“. Darunter je Gruppe eine Überschrift und ein Kachelraster.
 * Kacheln ohne Arbeit (count 0, kein warn/err) werden im Filter „Mit Arbeit“ zu einer blassen Sammelkachel.
 *
 *   <ldd-tile-board :groups="groups" @select="openStation" />
 *
 *   groups: [{ key, label, color?: 'c1'…'c4', state?: 'ok'|'warn'|'err', stateLabel?, items: [{
 *       name, label, icon?, count, parts?: { active, waiting, blocked }, meta?, state?: 'ok'|'warn'|'err'|'off',
 *       stateText?, inactive? }] }]
 *
 * `state` der Gruppe fehlt → schlechtester Zustand ihrer Kacheln. `stateLabel` z. B. „Engpass“ (Snippet des Plugins).
 * `meta` ist die kleine Zeile unter der Zahl (z. B. „1 in Arbeit · 9 fertig“), `stateText` ersetzt sie bei warn/err.
 */
const RANK = { off: 0, ok: 1, warn: 2, err: 3 };
const worst = (states) => states.reduce((a, b) => ((RANK[b] || 0) > (RANK[a] || 0) ? b : a), 'ok');
const hasWork = (item) => item.count > 0 || ['warn', 'err'].includes(item.state);

export default {
    template: `
<div class="ldd-tile-board">
    <div class="ldd-tile-board__head">
        <div
            v-if="flow && groupList.length > 1"
            class="ldd-tile-board__flow"
            role="group"
            :aria-label="$tc('ldd-design.tileBoard.flowLabel')"
        >
            <button
                v-for="group in groupList"
                :key="group.key"
                type="button"
                class="ldd-tile-board__segment"
                :class="'is--' + group.flowState"
                :style="{ flexGrow: group.weight }"
                :title="group.label + ': ' + group.total + ' ' + $tc('ldd-design.tileBoard.open')"
                @click="scrollTo(group.key)"
            >
                <span class="ldd-tile-board__segment-label">
                    <mt-icon v-if="group.state === 'err' || group.state === 'warn'" name="regular-exclamation-triangle" size="12px" />
                    {{ group.label }} <b>{{ group.total }}</b>
                    <template v-if="group.stateLabel && group.state !== 'ok'"> · {{ group.stateLabel }}</template>
                </span>
                <span class="ldd-tile-board__segment-bar"></span>
            </button>
        </div>
        <div class="ldd-filters ldd-tile-board__filter" role="group" :aria-label="$tc('ldd-design.tileBoard.filterLabel')">
            <button type="button" class="ldd-filter" :class="{ 'is--active': !showAll }" :aria-pressed="!showAll ? 'true' : 'false'" @click="showAll = false">
                {{ $tc('ldd-design.tileBoard.withWork') }} <b>{{ workCount }}</b>
            </button>
            <button type="button" class="ldd-filter" :class="{ 'is--active': showAll }" :aria-pressed="showAll ? 'true' : 'false'" @click="showAll = true">
                {{ $tc('ldd-design.tileBoard.all') }} <b>{{ itemCount }}</b>
            </button>
        </div>
    </div>

    <section
        v-for="group in groupList"
        :key="group.key"
        :ref="'group-' + group.key"
        class="ldd-tile-board__group"
        :class="'is--' + group.state"
        :aria-label="group.label"
    >
        <h3 class="ldd-tile-board__title">
            <span class="ldd-tile-board__dot" :style="group.color ? { background: 'var(--ldd-' + group.color + ')' } : null"></span>
            {{ group.label }}
            <span class="ldd-tile-board__sub">
                {{ group.total }} {{ $tc('ldd-design.tileBoard.open') }}<template v-if="group.stateLabel && group.state !== 'ok'"> · {{ group.stateLabel }}</template>
            </span>
        </h3>
        <div class="ldd-tile-board__grid">
            <button
                v-for="item in group.visible"
                :key="item.name"
                type="button"
                class="ldd-tile-board__tile"
                :class="['is--' + (item.state || 'ok'), { 'is--idle': !hasWork(item), 'is--inactive': item.inactive }]"
                @click="$emit('select', item.name)"
            >
                <span class="ldd-tile-board__name">
                    <mt-icon :name="item.icon || 'regular-cog'" size="14px" />
                    {{ item.label }}
                </span>
                <span class="ldd-tile-board__count">{{ item.count }}</span>
                <span v-if="item.parts && item.count" class="ldd-tile-board__parts" aria-hidden="true">
                    <span class="is--active" :style="{ flexGrow: item.parts.active || 0 }"></span>
                    <span class="is--waiting" :style="{ flexGrow: item.parts.waiting || 0 }"></span>
                    <span class="is--blocked" :style="{ flexGrow: item.parts.blocked || 0 }"></span>
                </span>
                <span class="ldd-tile-board__meta">
                    {{ (item.state === 'warn' || item.state === 'err') && item.stateText ? item.stateText : (item.meta || (hasWork(item) ? '' : $tc('ldd-design.tileBoard.idle'))) }}
                </span>
            </button>
            <button
                v-if="group.idle.length"
                type="button"
                class="ldd-tile-board__tile is--idle is--summary"
                :title="$tc('ldd-design.tileBoard.showIdle')"
                @click="showAll = true"
            >
                <span class="ldd-tile-board__name">{{ group.idle.map((item) => item.label).join(', ') }}</span>
                <span class="ldd-tile-board__meta">{{ $tc('ldd-design.tileBoard.idle') }}</span>
            </button>
        </div>
    </section>

    <div class="ldd-tile-board__legend" aria-hidden="true">
        <span><i class="is--active"></i>{{ $tc('ldd-design.tileBoard.parts.active') }}</span>
        <span><i class="is--waiting"></i>{{ $tc('ldd-design.tileBoard.parts.waiting') }}</span>
        <span><i class="is--blocked"></i>{{ $tc('ldd-design.tileBoard.parts.blocked') }}</span>
    </div>
</div>`,

    emits: ['select'],

    props: {
        groups: { type: Array, required: true },
        /** Durchlaufbalken oben zeigen. */
        flow: { type: Boolean, default: true },
        /** Startwert des Filters: true = alle Kacheln, false = nur mit Arbeit. */
        showAllDefault: { type: Boolean, default: false },
    },

    data() {
        return { showAll: this.showAllDefault };
    },

    computed: {
        groupList() {
            return this.groups.filter((group) => group.items?.length).map((group) => {
                const total = group.items.reduce((sum, item) => sum + (item.count || 0), 0);
                const state = group.state || worst(group.items.map((item) => item.state || 'ok'));
                const idle = this.showAll ? [] : group.items.filter((item) => !hasWork(item));

                return {
                    ...group,
                    total,
                    state,
                    flowState: total || state !== 'ok' ? state : 'off',
                    weight: Math.max(total, 1),
                    idle,
                    visible: this.showAll ? group.items : group.items.filter(hasWork),
                };
            });
        },
        itemCount() {
            return this.groupList.reduce((sum, group) => sum + group.items.length, 0);
        },
        workCount() {
            return this.groupList.reduce((sum, group) => sum + group.items.filter(hasWork).length, 0);
        },
    },

    methods: {
        hasWork,

        scrollTo(key) {
            const ref = this.$refs[`group-${key}`];
            (Array.isArray(ref) ? ref[0] : ref)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },
    },
};
