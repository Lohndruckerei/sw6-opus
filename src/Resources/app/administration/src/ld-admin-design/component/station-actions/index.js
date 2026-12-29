/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { workspaces } from '../../workspace';
import { ACTION_ORDER, ACTION_RARE } from '../../constants';

/**
 * Einheitliche Aktionsleiste einer Station bzw. eines Eintrags (DESIGN.md 7.20; ab 4.4 feste Reihenfolge, Wiedervorlage, Kontakt und
 * kompakte Form für Listenzeilen, 7.30, Konzept §11.10).
 *
 * **Feste Reihenfolge (ab 4.4):** Hauptschritt (primär) · Zurück · Problem melden · Wiedervorlage · Kontakt (Mail/Anrufen) · Fachaktionen ·
 * Seltenes (Anhalten/Fortsetzen, Lieferant wechseln, Verschieben, Überspringen). Hauptschritt ist die Aktion mit `main: true`, sonst `forward`
 * („Weiter“ = quittieren), sonst `specific`. Die Reihenfolge im Array spielt keine Rolle mehr; so steht jeder Knopf an jeder Station
 * an derselben Stelle.
 *
 *   <template #station-actions>   <!-- Slot des Arbeitsplatz-Rahmens, in der Akte unter der Überschrift -->
 *       <ldd-station-actions :actions="[
 *           { key: 'specific', label: 'Für Produktion freigeben', main: true },
 *           { key: 'back' }, { key: 'problem' }, { key: 'followup' },
 *           { key: 'contact', contact: { email, phone, name, subject } },
 *       ]" :busy="saving" @action="run" />
 *   </template>
 *   <!-- in einer Listenzeile: -->
 *   <ldd-station-actions compact :actions="…" @action="run" />
 *
 * **Weiter-Knopf (ab 4.10, 7.38):** hat die Hauptaktion `next: { label, final }` (Ordo `forward.next`), erscheint statt des Knopfes `ldd-next-step`
 * (Name „Weiter an <Station>“ bzw. „Abschließen“; optional `targets`, `checks`, `substeps`, `requiresSubsteps`, `reasonRequired`).
 *
 * Je Eintrag: `key` (forward, back, move, skip, reroute, hold, resume, problem, followup, contact; Beschriftung und Icon aus der Vorlage;
 * jeder andere Schlüssel oder `specific` = Fachaktion mit `label`/`icon` vom Plugin), `main`, `disabled`, `tooltip`, `variant`,
 * `reason: true|false` (Vorgabe siehe STANDARD) und optional `handler(context)` (context = `context`-Prop plus `reason`, bei
 * Wiedervorlage zusätzlich `date`). `contact`: Props für `ldd-contact` (email, phone, name, subject, templates …).
 * Ereignis `@action` mit `{ key, reason, date? }`; danach lädt die Leiste die Zähler neu (`refresh()`). Ausführen tut das Plugin.
 * **Grund:** in der Akte als Feld unter der Leiste, in der kompakten Form (oder mit `reason-dialog`) als `ldd-reason-modal`.
 * **Wiedervorlage:** Dialog mit Datum (tippbar, ab heute) und Text (Pflicht).
 * **Verschieben (ab 4.20, 7.51):** mit `:move="{ positionIds: [id], labels, workspaceId }"` steht rechts neben dem Hauptschritt der Knopf
 * `ldd-move`; alles Übrige wandert ins Menü „…“ (außer `keep: true`), `back`/`move`/`reroute` entfallen.
 * Slot `contact` (ab 4.22): eigener Kontakt-Baustein des Plugins, fest nach Hauptschritt und „Verschieben“ und vor „…“, auch bei `compact`.
 * Im Modus „Nur ansehen“ (`lddWorkspace.canEdit` false) bleibt die Leiste leer, außer Kontakt (Mail/Anrufen ist kein Bearbeiten).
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
    followup: { icon: 'regular-calendar', variant: 'secondary', reason: false },
    contact: { icon: 'regular-envelope', variant: 'secondary', reason: false },
    specific: { icon: 'regular-checkmark', variant: 'primary', reason: false },
};

const MOVE_REPLACES = ['back', 'move', 'reroute'];

const today = () => {
    const now = new Date();
    const pad = (value) => String(value).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
};

export default {
    template: `
<div v-if="ordered.length || showBox || hasSlot()" class="ldd-station-actions" :class="[lddDesignClass, { 'is--compact': compact }]" role="toolbar" :aria-label="$tc('ldd-design.stationActions.label')">
    <div class="ldd-station-actions__buttons">
        <ldd-position-tools
            v-if="showBox"
            :compact="compact"
            :move="move"
            :move-button="moveButton"
            :return-button="returnButton"
            :move-in="moveIn"
            :busy="isBusy"
            @moved="onMoved"
        >
            <template v-if="mainAction" #next>
                <ldd-next-step
                    v-if="mainAction.next"
                    ref="nextStep"
                    :next="mainAction.next"
                    :targets="mainAction.targets || []"
                    :checks="mainAction.checks || []"
                    :substeps="mainAction.substeps || []"
                    :requires-substeps="!!mainAction.requiresSubsteps"
                    :reason-required="!!mainAction.reasonRequired"
                    :text="mainAction.text || ''"
                    :compact="compact"
                    truncate
                    :busy="isBusy"
                    :disabled="!!mainAction.disabled"
                    :error="nextError"
                    @substep="onSubstep(mainAction, $event)"
                    @next="onNext(mainAction, $event)"
                />
                <mt-button
                    v-else
                    size="small"
                    variant="primary"
                    class="is--main"
                    :disabled="isBusy || !!mainAction.disabled"
                    v-tooltip="{ message: tooltipOf(mainAction), disabled: !tooltipOf(mainAction), showOnDisabledElements: true }"
                    @click="start(mainAction)"
                >
                    <mt-icon v-if="mainAction.icon" :name="mainAction.icon" size="12px" />
                    {{ mainAction.text }}
                </mt-button>
            </template>
        </ldd-position-tools>
        <template v-for="action in beside" :key="action.key">
            <ldd-contact
                v-if="action.key === 'contact'"
                class="ldd-station-actions__contact"
                v-bind="action.contact || {}"
                :compact="compact"
                @contact="onContact(action, $event)"
            />
            <ldd-next-step
                v-else-if="action.isMain && action.next"
                ref="nextStep"
                :next="action.next"
                :targets="action.targets || []"
                :checks="action.checks || []"
                :substeps="action.substeps || []"
                :requires-substeps="!!action.requiresSubsteps"
                :reason-required="!!action.reasonRequired"
                :text="action.text || ''"
                :compact="compact"
                :busy="isBusy"
                :disabled="!!action.disabled"
                :error="nextError"
                @substep="onSubstep(action, $event)"
                @next="onNext(action, $event)"
            />
            <mt-button
                v-else
                size="small"
                :variant="action.isMain ? 'primary' : action.variant"
                :class="{ 'is--main': action.isMain, 'is--icon': compact && !action.isMain }"
                :disabled="isBusy || !!action.disabled"
                :aria-label="compact && !action.isMain ? action.text : null"
                v-tooltip="{ message: tooltipOf(action), disabled: !tooltipOf(action), showOnDisabledElements: true }"
                @click="start(action)"
            >
                <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
                <template v-if="!compact || action.isMain">{{ action.text }}</template>
            </mt-button>
        </template>
        <slot name="contact" />
        <div v-if="rare.length" class="ldd-station-actions__more">
            <mt-button
                size="small"
                variant="secondary"
                class="is--icon"
                aria-haspopup="menu"
                :aria-expanded="moreOpen ? 'true' : 'false'"
                :aria-label="$tc('ldd-design.stationActions.more')"
                :disabled="isBusy"
                v-tooltip="$tc('ldd-design.stationActions.more')"
                @click="moreOpen = !moreOpen"
            >
                <mt-icon name="regular-ellipsis-h" size="12px" />
            </mt-button>
            <div v-if="moreOpen" class="ldd-station-actions__menu" role="menu">
                <template v-for="action in rare" :key="action.key">
                    <ldd-contact
                        v-if="action.key === 'contact'"
                        class="ldd-station-actions__contact"
                        v-bind="action.contact || {}"
                        @contact="onContact(action, $event)"
                    />
                    <button
                        v-else
                        type="button"
                        role="menuitem"
                        class="ldd-station-actions__menu-item"
                        :disabled="!!action.disabled"
                        :title="action.tooltip || null"
                        @click="moreOpen = false; start(action)"
                    >
                        <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
                        {{ action.text }}
                    </button>
                </template>
            </div>
        </div>
        <!-- ohne „…“ bleibt sein Platz frei, sonst verrutscht der Kasten gegenüber anderen Zeilen -->
        <div v-if="showBox && !rare.length" class="ldd-station-actions__more is--empty" aria-hidden="true">
            <mt-button size="small" variant="secondary" class="is--icon" disabled tabindex="-1"><mt-icon name="regular-ellipsis-h" size="12px" /></mt-button>
        </div>
        <slot />
    </div>
    <form v-if="pending && !useDialog" class="ldd-station-actions__reason" @submit.prevent="confirm">
        <label>
            <span>{{ $tc('ldd-design.stationActions.reasonLabel', 0, { action: pending.text }) }}</span>
            <textarea v-model="reason" rows="2" required></textarea>
        </label>
        <div class="ldd-station-actions__reason-buttons">
            <mt-button size="small" variant="primary" :disabled="isBusy || !reason.trim()" @click="confirm">{{ pending.text }}</mt-button>
            <mt-button size="small" variant="secondary" @click="cancel">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
        </div>
    </form>
    <ldd-reason-modal
        v-if="pending && useDialog"
        :title="pending.text"
        :confirm-label="pending.text"
        :variant="pending.key === 'problem' ? 'critical' : 'primary'"
        :busy="isBusy"
        @confirm="({ reason: text }) => { reason = text; confirm(); }"
        @close="cancel"
    />
    <sw-modal
        v-if="followup"
        class="ldd-station-actions__followup"
        :class="lddDesignClass"
        :title="followup.text"
        variant="small"
        @modal-close="followup = null"
    >
        <label class="ldd-station-actions__field">
            <span>{{ $tc('ldd-design.stationActions.followupDate') }}</span>
            <input v-model="followupDate" type="date" :min="minDate" required />
        </label>
        <mt-textarea
            v-model="followupNote"
            :label="$tc('ldd-design.stationActions.followupNote')"
            :help-text="$tc('ldd-design.stationActions.followupHelp')"
            :maxlength="1000"
            required
        />
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="followup = null">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="isBusy || !followupDate || !followupNote.trim()" @click="confirmFollowup">
                {{ followup.text }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,

    inject: { lddWorkspace: { default: null } },

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['action', 'moved'],

    props: {
        /** 4.20: Props für `ldd-move` ({ positionIds, labels, workspaceId, level, orderIds, orderIdType, fromStationId }). Dann: Hauptschritt, „Verschieben“, alles Übrige im
         * Menü „…“ (Ausnahme `keep: true`); `back`, `move` und `reroute` entfallen (7.51). */
        move: { type: Object, required: false, default: null },
        /** 4.25 (7.53): `moveButton` / `returnButton` aus Ordo (1.53.7): feste Plätze 2 und 3, alles Übrige im Menü „…“. */
        moveButton: { type: Object, required: false, default: null },
        returnButton: { type: Object, required: false, default: null },
        /** Ordo `moveIn` der Position, Rückfall für „Zurückgeben“ ohne `returnButton` */
        moveIn: { type: Object, required: false, default: null },
        /** [{ key, label?, icon?, main?, variant?, disabled?, tooltip?, reason?, handler?, contact? }]; nur was der Server erlaubt. */
        actions: { type: Array, required: false, default: null },
        /** Station (z. B. lddWorkspace.station): ohne `actions` liefert ihr Typ die Aktionen (registerStationType actions) */
        station: { type: Object, required: false, default: null },
        /** an `actions(station, context)` und `handler(context)`, z. B. { positionId } */
        context: { type: Object, required: false, default: () => ({}) },
        busy: { type: Boolean, required: false, default: false },
        /** 4.4: kompakte Form für Listenzeilen: nur der Hauptschritt mit Text, sonst Icons; Seltenes im Menü „Mehr“; Grund im Dialog */
        compact: { type: Boolean, required: false, default: false },
        /** 4.4: Grund immer im Dialog statt im Feld unter der Leiste */
        reasonDialog: { type: Boolean, required: false, default: false },
    },

    data() {
        return {
            pending: null,
            reason: '',
            loadedActions: [],
            running: false,
            moreOpen: false,
            followup: null,
            followupDate: '',
            followupNote: '',
            nextError: null,
        };
    },

    computed: {
        isBusy() {
            return this.busy || this.running;
        },

        useDialog() {
            return this.compact || this.reasonDialog;
        },

        minDate() {
            return today();
        },

        readOnly() {
            return !!this.lddWorkspace && this.lddWorkspace.canEdit === false;
        },

        /** „Verschieben“ nur beim Bearbeiten und mit Recht; sonst bleibt die Leiste wie ohne `move` */
        showMove() {
            const acl = Shopware.Service('acl');

            return !!this.move && !this.readOnly && (!acl || acl.can('ld_ordo.move'));
        },

        /** Werkzeugkasten mit festen Plätzen; die Rechte stecken in den Objekten vom Server */
        showBox() {
            return !this.readOnly && (this.showMove || !!(this.moveButton || this.returnButton || this.moveIn));
        },

        /** Alle erlaubten Aktionen in fester Reihenfolge (Hauptschritt, gemeinsame, Fachaktionen, Seltenes). */
        ordered() {
            const list = (this.actions || this.loadedActions)
                .filter((action) => action && action.key)
                .filter((action) => !this.readOnly || action.key === 'contact')
                .filter((action) => !this.showBox || !MOVE_REPLACES.includes(action.key))
                .filter((action) => !this.showBox || action.key !== 'return');
            const main = list.find((action) => action.main) || list.find((action) => action.key === 'forward')
                || list.find((action) => action.key === 'specific');
            const rank = (action) => {
                if (action === main) {
                    return -1;
                }
                const index = ACTION_ORDER.indexOf(action.key);
                if (index === -1) {
                    // Fachaktionen nach den gemeinsamen Knöpfen (back, problem, followup, contact), vor dem Seltenen
                    return ACTION_ORDER.indexOf('contact') + 0.5;
                }

                return index;
            };

            return list
                .map((action, position) => ({ action, position }))
                .sort((a, b) => (rank(a.action) - rank(b.action)) || (a.position - b.position))
                .map(({ action }) => {
                    const standard = STANDARD[action.key] && action.key !== 'specific';
                    const base = STANDARD[action.key] || STANDARD.specific;

                    return {
                        ...base,
                        ...action,
                        isMain: action === main,
                        variant: action === main ? 'primary' : (action.variant || (standard ? base.variant : 'secondary')),
                        text: action.label || (standard ? this.$tc(`ldd-design.stationActions.${action.key}`) : action.key),
                    };
                });
        },

        shown() {
            return this.ordered.filter((action) => !this.inMenu(action));
        },

        rare() {
            return this.ordered.filter((action) => this.inMenu(action));
        },

        mainAction() {
            return this.ordered.find((action) => action.isMain) || null;
        },

        /** Neben dem Kasten: im Kasten steht die Hauptaktion schon */
        beside() {
            return this.showBox ? this.shown.filter((action) => !action.isMain) : this.shown;
        },

        /** Übergang: `visible` hieß vor 4.4 die Liste der Knöpfe */
        visible() {
            return this.ordered;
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
        document.addEventListener('click', this.onDocumentClick);
    },

    beforeUnmount() {
        document.removeEventListener('click', this.onDocumentClick);
    },

    methods: {
        // $slots ist nicht reaktiv (Vue 3): Methode statt computed
        hasSlot() {
            return !!this.$slots.contact || (!!this.$slots.default && !this.readOnly);
        },

        inMenu(action) {
            if (this.showBox) {
                return !action.isMain && !action.keep;
            }

            return this.compact && ACTION_RARE.includes(action.key);
        },

        onMoved(event) {
            this.$emit('moved', event);
            this.load();
        },

        tooltipOf(action) {
            if (action.tooltip) {
                return action.tooltip;
            }

            return this.compact && !action.isMain ? action.text : '';
        },

        load() {
            if (this.actions || !this.station) {
                this.loadedActions = [];

                return;
            }
            workspaces()?.stationActions?.(this.station, this.context).then((list) => {
                this.loadedActions = list || [];
            });
        },

        start(action) {
            if (action.key === 'followup') {
                this.followup = action;
                this.followupDate = action.date || '';
                this.followupNote = '';

                return;
            }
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

        confirmFollowup() {
            if (!this.followup || !this.followupDate || !this.followupNote.trim()) {
                return;
            }
            const action = this.followup;
            const date = this.followupDate;
            const note = this.followupNote.trim();
            this.followup = null;
            this.run(action, note, { date });
        },

        cancel() {
            this.pending = null;
            this.reason = '';
        },

        onContact(action, event) {
            this.$emit('action', { key: 'contact', reason: null, contact: event });
            if (typeof action.handler === 'function') {
                Promise.resolve().then(() => action.handler({ ...this.context, contact: event })).catch(() => null);
            }
        },

        /** ab 4.10 (7.38): Hauptknopf mit `next` ist der Weiter-Knopf; Dialog bleibt bei Fehler offen */
        onNext(action, { target, reason, checks }) {
            this.nextError = null;
            const close = () => this.$refs.nextStep?.[0]?.closeDialog?.() ?? this.$refs.nextStep?.closeDialog?.();
            this.$emit('action', { key: action.key, reason: reason || null, target, checks });
            if (typeof action.handler !== 'function') {
                close();

                return;
            }
            this.running = true;
            Promise.resolve()
                .then(() => action.handler({ ...this.context, reason: reason || null, target, checks }))
                .then(close)
                .catch((error) => {
                    this.nextError = error?.response?.data?.errors?.[0]?.detail || error?.message || this.$tc('ldd-design.nextStep.failed');
                })
                .finally(() => {
                    this.running = false;
                    workspaces()?.refresh?.();
                    this.load();
                });
        },

        onSubstep(action, key) {
            const step = (action.substeps || []).find((item) => item.key === key);
            this.$emit('action', { key: `substep:${key}`, reason: null });
            if (typeof step?.handler === 'function') {
                Promise.resolve().then(() => step.handler({ ...this.context })).catch(() => null).finally(() => this.load());
            }
        },

        run(action, reason, extra = {}) {
            this.$emit('action', { key: action.key, reason, ...extra });
            if (typeof action.handler !== 'function') {
                return;
            }
            this.running = true;
            Promise.resolve()
                .then(() => action.handler({ ...this.context, reason, ...extra }))
                .catch(() => null)
                .finally(() => {
                    this.running = false;
                    workspaces()?.refresh?.();
                    this.load();
                });
        },

        onDocumentClick(event) {
            if (this.moreOpen && this.$el?.querySelector && !this.$el.querySelector('.ldd-station-actions__more')?.contains(event.target)) {
                this.moreOpen = false;
            }
        },
    },
};
