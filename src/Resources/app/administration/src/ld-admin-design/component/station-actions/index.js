/* GENERIERT aus ld-admin-design 4.2.0 (275f882) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { workspaces } from '../../workspace';

/**
 * Einheitliche Aktionsleiste einer Station (DESIGN.md 7.20, ab 4.0; Knöpfe ab Stufe 2, Konzept 4.5).
 * Regelweg: Weiterleiten (= quittieren), Zurück, Anhalten/Fortsetzen, Problem melden und die **eine** Fachaktion (`specific`).
 * Ausnahmen: Verschieben (`move`) und Überspringen (`skip`), dazu Umleiten (`reroute`). Die Leiste zeigt nur, was der Server erlaubt, und
 * sammelt bei Zurück, Verschieben, Überspringen, Umleiten und Problem melden einen Grund ein (Pflicht, Textfeld).
 *
 *   <template #station-actions>   <!-- Slot des Arbeitsplatz-Rahmens, in der Akte unter der Überschrift -->
 *       <ldd-station-actions :actions="[{ key: 'forward' }, { key: 'back' }, { key: 'specific', label: 'Prüfen', icon: 'regular-checkmark' }]"
 *                            :busy="saving" @action="run" />
 *       <!-- oder vom Stationstyp (registerStationType actions): -->
 *       <ldd-station-actions :station="lddWorkspace.station" :context="{ positionId }" @action="…" />
 *   </template>
 *
 * Je Eintrag: `key` (forward, back, move, skip, reroute, hold, resume, problem; Beschriftung und Icon aus der Vorlage; jeder andere
 * Schlüssel oder `specific` = Fachaktion mit `label`/`icon` vom Plugin), `disabled`, `tooltip`, `variant`, `reason: true|false`
 * (Vorgabe siehe STANDARD) und optional `handler(context)` (context = `context`-Prop plus `reason`).
 * Ereignis `@action` mit `{ key, reason }`; danach lädt die Leiste die Zähler neu (`refresh()`). Ausführen tut das Plugin (Event oder handler).
 * Im Modus „Nur ansehen“ (`lddWorkspace.canEdit` false) bleibt die Leiste leer.
 */
const STANDARD = {
    forward: { icon: 'regular-long-arrow-right', variant: 'primary', reason: false },
    back: { icon: 'regular-undo', variant: 'secondary', reason: true },
    move: { icon: 'regular-arrows', variant: 'secondary', reason: true },
    skip: { icon: 'regular-forward', variant: 'secondary', reason: true },
    reroute: { icon: 'regular-exchange-s', variant: 'secondary', reason: true },
    hold: { icon: 'regular-pause', variant: 'secondary', reason: false },
    resume: { icon: 'regular-play', variant: 'secondary', reason: false },
    problem: { icon: 'regular-exclamation-triangle', variant: 'secondary', reason: true },
    specific: { icon: 'regular-checkmark', variant: 'primary', reason: false },
};

export default {
    template: `
<div v-if="visible.length || hasSlot()" class="ldd-station-actions" :class="lddDesignClass" role="toolbar" :aria-label="$tc('ldd-design.stationActions.label')">
    <div class="ldd-station-actions__buttons">
        <mt-button
            v-for="action in visible"
            :key="action.key"
            size="small"
            :variant="action.variant"
            :disabled="isBusy || !!action.disabled"
            v-tooltip="{ message: action.tooltip || '', disabled: !action.tooltip }"
            @click="start(action)"
        >
            <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
            {{ action.text }}
        </mt-button>
        <slot />
    </div>
    <form v-if="pending" class="ldd-station-actions__reason" @submit.prevent="confirm">
        <label>
            <span>{{ $tc('ldd-design.stationActions.reasonLabel', 0, { action: pending.text }) }}</span>
            <textarea v-model="reason" rows="2" required></textarea>
        </label>
        <div class="ldd-station-actions__reason-buttons">
            <mt-button size="small" variant="primary" :disabled="isBusy || !reason.trim()" @click="confirm">{{ pending.text }}</mt-button>
            <mt-button size="small" variant="secondary" @click="cancel">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
        </div>
    </form>
</div>`,

    inject: { lddWorkspace: { default: null } },

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['action'],

    props: {
        /** [{ key, label?, icon?, variant?, disabled?, tooltip?, reason?, handler? }]; nur was der Server erlaubt. Ohne Angabe vom Stationstyp. */
        actions: { type: Array, required: false, default: null },
        /** Station (z. B. lddWorkspace.station): ohne `actions` liefert ihr Typ die Aktionen (registerStationType actions) */
        station: { type: Object, required: false, default: null },
        /** an `actions(station, context)` und `handler(context)`, z. B. { positionId } */
        context: { type: Object, required: false, default: () => ({}) },
        busy: { type: Boolean, required: false, default: false },
    },

    data() {
        return { pending: null, reason: '', loadedActions: [], running: false };
    },

    computed: {
        isBusy() {
            return this.busy || this.running;
        },

        visible() {
            if (this.lddWorkspace && this.lddWorkspace.canEdit === false) {
                return [];
            }

            return (this.actions || this.loadedActions).filter((action) => action && action.key).map((action) => {
                const standard = STANDARD[action.key] && action.key !== 'specific';
                const base = STANDARD[action.key] || STANDARD.specific;

                return {
                    ...base,
                    ...action,
                    text: action.label || (standard ? this.$tc(`ldd-design.stationActions.${action.key}`) : action.key),
                };
            });
        },
    },

    watch: {
        station() {
            this.load();
        },
        context() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        // $slots ist nicht reaktiv (Vue 3): Methode statt computed
        hasSlot() {
            return !!this.$slots.default && !(this.lddWorkspace && this.lddWorkspace.canEdit === false);
        },

        load() {
            if (this.actions || !this.station) {
                this.loadedActions = [];

                return;
            }
            workspaces()?.stationActions?.(this.station, this.context).then((list) => {
                this.loadedActions = list;
            });
        },

        start(action) {
            if (action.reason) {
                this.pending = action;
                this.reason = '';

                return;
            }
            this.run(action, null);
        },

        confirm() {
            if (!this.pending || !this.reason.trim()) {
                return;
            }
            const action = this.pending;
            const reason = this.reason.trim();
            this.cancel();
            this.run(action, reason);
        },

        cancel() {
            this.pending = null;
            this.reason = '';
        },

        run(action, reason) {
            this.$emit('action', { key: action.key, reason });
            if (typeof action.handler !== 'function') {
                return;
            }
            this.running = true;
            Promise.resolve()
                .then(() => action.handler({ ...this.context, reason }))
                .catch(() => null)
                .finally(() => {
                    this.running = false;
                    workspaces()?.refresh?.();
                    this.load();
                });
        },
    },
};
