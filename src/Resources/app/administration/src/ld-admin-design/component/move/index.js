/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { apiError, apiErrorText } from '../../api';
import { announceMoved, moveClient, showMoveBar } from '../../move';

/**
 * „Verschieben“ (4.20, DESIGN.md 7.51, Ordo-Vertrag 1.52 §5.34, Benutzer 25.12.): **ein** Knopf, immer direkt rechts neben
 * „Weiter an …“, an Karte, Listenzeile und Akte gleich. Zwei Klicks: Verschieben → Ziel. Der Grund ist freiwillig.
 *
 *   <ldd-move :position-ids="[item.id]" :labels="{ [item.id]: item.number }" :workspace-id="wsId" @moved="load()" />
 *   <ldd-move :position-ids="selected" :labels="numbers" />                      <!-- Mehrfachauswahl (Listen-Balken) -->
 *   <ldd-move level="order" :order-ids="[order.id]" :labels="…" />               <!-- Buchhaltung: ganze Bestellung -->
 *   <ldd-move level="order" order-id-type="shop" :order-ids="[shopOrder.id]" :from-station-id="stationId" />   <!-- 4.21 -->
 *
 * Eigene Beschriftung (4.23): `label` (Knopf und Fenstertitel) und `icon`, z. B. „Zu mir holen“ mit
 * `regular-long-arrow-left`; das Fenster bleibt sonst gleich.
 *
 * Ziele mit `more: true` liegen eingeklappt unter „Weitere Ziele (n)“ (4.22.1); die Suche findet alle.
 *
 * Ziele, Sperren, Warnungen, Gründe und Rechte kommen vom Server (`move-targets`); hier steht nichts über Stationen oder
 * Arbeitsplätze. Ohne Recht `ld_ordo.move` erscheint nichts. In `ldd-station-actions` und `ldd-work-card` über die Prop `move`.
 * Ereignis `@moved` mit `{ results, toStationId }`; Listen hören besser auf `onMoved()` (move.js), das deckt Rückgängig ab.
 */
const SEARCH_FROM = 8;

export default {
    template: `
<div v-if="allowed" class="ldd-move" :class="lddDesignClass" @click.stop @keydown.stop>
    <mt-button
        size="small"
        variant="secondary"
        class="ldd-move__button"
        aria-haspopup="dialog"
        :disabled="disabled || !ids.length"
        :aria-label="label || $tc('ldd-design.move.button')"
        v-tooltip="{ message: tooltip, disabled: !tooltip, showOnDisabledElements: true }"
        @click="openDialog"
    >
        <mt-icon :name="icon || 'regular-arrows'" size="12px" />
        <span class="ldd-move__caption">{{ label || $tc('ldd-design.move.button') }}</span>
    </mt-button>

    <dialog
        v-if="open"
        ref="dialog"
        class="ldd-move__dialog"
        :aria-labelledby="titleId"
        @cancel.prevent="close"
        @click="onBackdrop"
    >
        <div class="ldd-move__panel" tabindex="-1" autofocus>
            <header class="ldd-move__head">
                <div class="ldd-move__heading">
                    <h2 :id="titleId">{{ label || $tc('ldd-design.move.title') }}</h2>
                    <p class="ldd-move__what">
                        {{ what }}<template v-if="sourceName"><template v-if="what"> · </template>{{ $tc('ldd-design.move.now', 0, { station: sourceName }) }}</template>
                    </p>
                </div>
                <button type="button" class="ldd-move__close" :aria-label="$tc('ldd-design.move.close')" :disabled="busy" @click="close">×</button>
            </header>

            <div v-if="showReason" class="ldd-move__reason" role="group" :aria-label="$tc('ldd-design.move.reason')">
                <span class="ldd-move__label">{{ $tc('ldd-design.move.reason') }}</span>
                <div class="ldd-move__reasons">
                    <button
                        v-for="item in reasons"
                        :key="item.id"
                        type="button"
                        class="ldd-move__chip"
                        :class="{ 'is--active': reasonId === item.id }"
                        :aria-pressed="reasonId === item.id ? 'true' : 'false'"
                        @click="reasonId = reasonId === item.id ? null : item.id"
                    >{{ item.label }}</button>
                </div>
                <input
                    v-model="text"
                    type="text"
                    maxlength="1000"
                    class="ldd-move__text"
                    :placeholder="$tc('ldd-design.move.reasonPlaceholder')"
                    :aria-label="$tc('ldd-design.move.reasonPlaceholder')"
                />
            </div>

            <div class="ldd-move__body" :aria-busy="loading || busy ? 'true' : 'false'">
                <ldd-move-note v-if="data && data.moveIn && !results" :move-in="data.moveIn" :client="client" @changed="onNoteChanged" />
                <p v-if="error" class="ldd-move__error" role="alert">{{ error }}</p>

                <div v-if="loading" class="ldd-move__loading" role="status" :aria-label="$tc('ldd-design.emptyState.loading')">
                    <span v-for="line in 4" :key="line"></span>
                </div>

                <template v-else-if="results">
                    <p class="ldd-move__summary" role="status">{{ summary }}</p>
                    <ul class="ldd-move__results">
                        <li v-for="result in results" :key="result.id" :class="result.ok ? 'is--ok' : 'is--err'">
                            <mt-icon :name="result.ok ? 'regular-checkmark' : 'regular-exclamation-triangle'" size="14px" />
                            <span class="ldd-move__result-label">{{ result.label }}</span>
                            <span class="ldd-move__result-text">{{ result.ok ? $tc('ldd-design.move.done') : result.error }}</span>
                        </li>
                    </ul>
                    <div class="ldd-move__results-actions">
                        <mt-button v-if="results.some((result) => result.ok)" size="small" variant="secondary" :disabled="busy" @click="undoFromDialog">
                            {{ $tc('ldd-design.move.undo') }}
                        </mt-button>
                        <mt-button size="small" variant="primary" :disabled="busy" @click="close">{{ $tc('ldd-design.move.close') }}</mt-button>
                    </div>
                </template>

                <p v-else-if="data && !data.movable" class="ldd-move__empty">{{ data.reason?.text || $tc('ldd-design.move.notMovable') }}</p>
                <p v-else-if="data && !targetCount" class="ldd-move__empty">{{ $tc('ldd-design.move.noTargets') }}</p>

                <template v-else-if="data">
                    <h3 class="ldd-move__label ldd-move__where">{{ $tc('ldd-design.move.where') }}</h3>
                    <input
                        v-if="targetCount > searchFrom"
                        v-model="query"
                        type="search"
                        class="ldd-move__search"
                        ref="search"
                        :placeholder="$tc('ldd-design.move.search')"
                        :aria-label="$tc('ldd-design.move.search')"
                        @keydown.enter.prevent="pickOnlyMatch"
                        @keydown.down.prevent="focusTarget(1)"
                    />
                    <p v-if="!rows.length" class="ldd-move__empty">{{ $tc('ldd-design.move.noMatch') }}</p>
                    <template v-for="group in rows" :key="group.key">
                    <button
                        v-if="group.toggle"
                        type="button"
                        class="ldd-move__more"
                        :aria-expanded="expanded ? 'true' : 'false'"
                        @click="expanded = !expanded"
                        @keydown.down.prevent="focusTarget(1, $event)"
                        @keydown.up.prevent="focusTarget(-1, $event)"
                    >
                        <mt-icon :name="expanded ? 'regular-chevron-up' : 'regular-chevron-down'" size="12px" />
                        {{ $tc('ldd-design.move.more', 0, { count: group.toggle }) }}
                    </button>
                    <section v-else class="ldd-move__group">
                        <h3>{{ group.label }}</h3>
                        <ul>
                            <li v-for="target in group.targets" :key="target.stationId">
                                <button
                                    type="button"
                                    class="ldd-move__target"
                                    :class="{ 'is--blocked': !target.enabled, 'is--confirm': confirming === target.stationId }"
                                    :aria-disabled="!target.enabled || busy ? 'true' : null"
                                    @click="pick(target)"
                                    @keydown.down.prevent="focusTarget(1, $event)"
                                    @keydown.up.prevent="focusTarget(-1, $event)"
                                >
                                    <span class="ldd-move__target-main">
                                        <span class="ldd-move__target-name">{{ target.name }}</span>
                                        <span v-if="target.workspaceName && target.workspaceName !== target.name" class="ldd-move__target-ws">{{ target.workspaceName }}</span>
                                    </span>
                                    <span v-if="target.waiting !== null && target.waiting !== undefined" class="ldd-move__waiting">
                                        {{ $tc('ldd-design.move.waiting', target.waiting, { count: target.waiting }) }}
                                    </span>
                                    <span v-if="!target.enabled" class="ldd-move__target-note is--blocked">
                                        <mt-icon name="regular-lock" size="12px" />
                                        {{ target.blocked?.text || $tc('ldd-design.move.blocked') }}
                                    </span>
                                    <span v-else-if="target.warning" class="ldd-move__target-note is--warn">
                                        <mt-icon name="regular-exclamation-triangle" size="12px" />
                                        {{ target.warning.text }}
                                    </span>
                                    <span v-else-if="target.hint" class="ldd-move__target-note">{{ target.hint }}</span>
                                </button>
                                <div v-if="confirming === target.stationId" class="ldd-move__confirm" role="alertdialog" :aria-label="target.warning?.text">
                                                    <mt-button ref="confirmButton" size="small" variant="primary" :disabled="busy" @click="send(target, true)">
                                        {{ $tc(fetch ? 'ldd-design.move.confirmFetch' : 'ldd-design.move.confirm') }}
                                    </mt-button>
                                    <mt-button size="small" variant="secondary" :disabled="busy" @click="confirming = null">{{ $tc('ldd-design.move.cancel') }}</mt-button>
                                </div>
                            </li>
                        </ul>
                    </section>
                    </template>
                </template>
            </div>

        </div>
    </dialog>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['moved', 'open', 'close'],

    props: {
        positionIds: { type: Array, default: () => [] },
        /** bei `level="order"`: Bestellungen (Buchhaltung), Art siehe `orderIdType` */
        orderIds: { type: Array, default: () => [] },
        /** 4.21: `ordo` = `orderIds` sind Ordo-Akten (`ordoOrderIds[]`), `shop` = Shopware-Bestellungen (`orderIds[]`) */
        orderIdType: { type: String, default: 'ordo', validator: (value) => ['ordo', 'shop'].includes(value) },
        /** 4.21: Absender-Station bei `level="order"`; ohne sie kann der Empfänger die Arbeit nicht zurückgeben */
        fromStationId: { type: String, default: null },
        level: { type: String, default: 'position' },
        /** geöffneter Arbeitsplatz (wie `?ws=`), optional */
        workspaceId: { type: String, default: null },
        /** Anzeigenamen je ID, z. B. { [positionId]: '270061 - 1' } */
        labels: { type: Object, default: () => ({}) },
        disabled: { type: Boolean, default: false },
        tooltip: { type: String, default: '' },
        /** 4.23: eigener Text für Knopf und Fenstertitel, fertig übersetzt (z. B. „Zu mir holen“); leer = „Verschieben“. */
        label: { type: String, default: '' },
        /** 4.23: eigenes Icon am Knopf; leer = Pfeilkreuz. */
        icon: { type: String, default: '' },
        /** 4.25.5: „Zu mir holen“; die Rückfrage bei Warnungen heißt dann „Trotzdem holen“. */
        fetch: { type: Boolean, default: false },
        /** 4.25: nur diese Zielgruppe zeigen (z. B. 'back' für „Zurückgeben“) */
        only: { type: String, default: '' },
        /**
         * Eigene Quelle statt Ordos Admin-API (Vorgabe). Nicht nur für Tests: **Opus nutzt sie im Betrieb** für Ersatz-Aufträge
         * ohne Ordo-Position, auch über `:move` von `ldd-station-actions`. Die Quelle antwortet wie Ordo (GET
         * /position/{id}/move-targets, POST /move-targets, /move, /move/{moveId}/undo, Fehlercode LD_ORDO__MOVE_WARNING);
         * diese Schnittstelle bleibt erhalten.
         */
        client: { type: Object, default: null },
    },

    data() {
        return {
            open: false,
            loading: false,
            busy: false,
            data: null,
            error: null,
            query: '',
            expanded: false,
            reasonId: null,
            text: '',
            confirming: null,
            results: null,
            targetName: '',
            toStationId: null,
            searchFrom: SEARCH_FROM,
            titleId: `ldd-move-${Math.random().toString(36).slice(2, 8)}`,
        };
    },

    computed: {
        ids() {
            return this.level === 'order' ? this.orderIds : this.positionIds;
        },

        /** Felder für eine ganze Bestellung, gleich für `/move-targets` und `/move` */
        orderBody() {
            return {
                [this.orderIdType === 'shop' ? 'orderIds' : 'ordoOrderIds']: this.ids,
                level: 'order',
                ...(this.fromStationId ? { fromStationId: this.fromStationId } : {}),
            };
        },

        allowed() {
            const acl = Shopware.Service('acl');

            return !acl || acl.can('ld_ordo.move');
        },

        what() {
            if (this.ids.length === 1) {
                return this.labels[this.ids[0]] || '';
            }
            const key = this.level === 'order' ? 'ldd-design.move.orders' : 'ldd-design.move.positions';

            return this.$tc(key, this.ids.length, { count: this.ids.length });
        },

        sourceName() {
            return this.data?.source?.stationName || '';
        },

        reasons() {
            return this.data?.reasons || [];
        },

        targetCount() {
            return (this.data?.groups || []).reduce((sum, group) => sum + group.targets.length, 0);
        },

        groups() {
            const query = this.query.trim().toLowerCase();

            return (this.data?.groups || [])
                .map((group) => ({
                    ...group,
                    targets: group.targets.filter((target) => !query
                        || `${target.name} ${target.workspaceName || ''}`.toLowerCase().includes(query)),
                }))
                .filter((group) => group.targets.length);
        },

        /** Zeilen der Zielliste: direkte Gruppen, darunter eingeklappt die Ziele mit `more` (4.22.1) */
        rows() {
            const all = this.groups;
            const part = (more) => all
                .map((group) => ({ ...group, targets: group.targets.filter((target) => !!target.more === more) }))
                .filter((group) => group.targets.length);
            const direct = part(false);
            const further = part(true);
            // Die Suche findet immer alles; ohne direkte Ziele ist die Liste gleich offen
            if (this.query.trim() || !direct.length || !further.length) {
                return all;
            }
            const byWorkspace = (a, b) => String(a.workspaceName || '').localeCompare(String(b.workspaceName || ''), 'de');
            const rows = [...direct, { key: 'ldd-toggle', toggle: further.reduce((sum, group) => sum + group.targets.length, 0) }];

            return this.expanded
                ? rows.concat(further.map((group) => ({ ...group, key: `more-${group.key}`, targets: [...group.targets].sort(byWorkspace) })))
                : rows;
        },

        showReason() {
            return !this.results && !this.loading && !!this.data?.movable && this.targetCount > 0;
        },

        summary() {
            const ok = this.results.filter((result) => result.ok).length;
            const failed = this.results.length - ok;

            return failed
                ? this.$tc('ldd-design.move.partial', 0, { ok, total: this.results.length, failed })
                : this.$tc('ldd-design.move.movedCount', 0, { count: ok, target: this.targetName });
        },
    },

    methods: {
        api() {
            return this.client || moveClient();
        },

        openDialog() {
            this.open = true;
            this.query = '';
            this.expanded = false;
            this.reasonId = null;
            this.text = '';
            this.confirming = null;
            this.results = null;
            this.error = null;
            this.data = null;
            this.$emit('open');
            this.$nextTick(() => {
                this.$refs.dialog?.showModal?.();
            });
            this.load();
        },

        load() {
            this.loading = true;
            const workspace = this.workspaceId ? { workspaceId: this.workspaceId } : {};
            let request;
            if (this.level === 'order') {
                request = this.api().post('/move-targets', { ...this.orderBody, ...workspace });
            } else if (this.ids.length === 1) {
                request = this.api().get(`/position/${this.ids[0]}/move-targets`, { params: workspace });
            } else {
                request = this.api().post('/move-targets', { positionIds: this.ids, ...workspace });
            }

            return request
                .then((data) => {
                    this.data = data;
                })
                .catch((error) => {
                    this.error = apiErrorText(error, this.$tc('ldd-design.move.loadFailed'));
                })
                .finally(() => {
                    this.loading = false;
                    // Suchfeld nur mit Maus und Tastatur anspringen, auf dem Tablet ginge sonst die Tastatur auf
                    this.$nextTick(() => {
                        if (window.matchMedia?.('(pointer: fine)').matches) {
                            this.$refs.search?.focus();
                        }
                    });
                });
        },

        close() {
            if (this.busy) {
                return;
            }
            this.$refs.dialog?.close?.();
            this.open = false;
            this.$emit('close');
        },

        onBackdrop(event) {
            if (event.target === this.$refs.dialog) {
                this.close();
            }
        },

        pick(target) {
            if (!target.enabled || this.busy) {
                return;
            }
            if (target.warning) {
                this.confirming = target.stationId;

                return;
            }
            this.send(target, false);
        },

        pickOnlyMatch() {
            const all = this.groups.flatMap((group) => group.targets).filter((target) => target.enabled);
            if (all.length === 1) {
                this.pick(all[0]);
            }
        },

        focusTarget(step, event) {
            const buttons = [...(this.$refs.dialog?.querySelectorAll('.ldd-move__target, .ldd-move__more') || [])];
            const index = event ? buttons.indexOf(event.currentTarget) : -1;
            buttons[Math.max(0, Math.min(buttons.length - 1, index + step))]?.focus();
        },

        send(target, confirmed) {
            this.busy = true;
            this.error = null;
            this.targetName = target.name;
            this.toStationId = target.stationId;
            const body = {
                toStationId: target.stationId,
                ...(this.level === 'order' ? this.orderBody : { positionIds: this.ids }),
                ...(this.reasonId ? { reasonId: this.reasonId } : {}),
                ...(this.text.trim() ? { text: this.text.trim() } : {}),
                ...(this.workspaceId ? { workspaceId: this.workspaceId } : {}),
                ...(confirmed ? { confirmWarnings: true } : {}),
            };
            this.api().post('/move', body)
                .then((response) => this.onMoveResult(response))
                .catch((error) => {
                    // Warnung, die beim Laden noch nicht da war: im selben Fenster nachfragen
                    if (apiError(error).code === 'LD_ORDO__MOVE_WARNING') {
                        target.warning = { code: 'warning', text: apiErrorText(error) };
                        this.confirming = target.stationId;

                        return;
                    }
                    this.error = apiErrorText(error, this.$tc('ldd-design.move.failed'));
                })
                .finally(() => {
                    this.busy = false;
                });
        },

        onMoveResult(response) {
            const results = (response?.results || []).map((result) => {
                // bei `shop` antwortet Ordo mit `orderId` = angefragte ID; danach richten sich die `labels`
                const id = result.positionId || (this.orderIdType === 'shop' && result.orderId) || result.ordoOrderId;

                return { ...result, id, label: this.labels[id] || (this.ids.length === 1 ? this.what : id) };
            });
            const moved = results.filter((result) => result.ok);
            const failed = results.length - moved.length;
            if (moved.length) {
                announceMoved({ type: 'move', results, toStationId: this.toStationId });
                this.$emit('moved', { results, toStationId: this.toStationId });
            }
            if (failed || !results.length) {
                this.results = results;
                if (!results.length) {
                    this.results = null;
                    this.error = this.$tc('ldd-design.move.failed');
                }

                return;
            }
            this.busy = false;
            this.close();
            this.showBar(moved);
        },

        /** Rückgängig für alle gelungenen Verschiebungen dieses Vorgangs. */
        undo(moved) {
            const api = this.api();

            return moved.reduce((chain, result) => chain.then(() => api.post(`/move/${result.moveId}/undo`, {})), Promise.resolve())
                .finally(() => announceMoved({ type: 'undo', results: moved }));
        },

        showBar(moved) {
            // Texte jetzt holen: Die Zeile (und damit diese Komponente) ist nach dem Neuladen der Liste oft schon weg
            const failedText = this.$tc('ldd-design.move.undoFailed');
            showMoveBar({
                text: moved.length === 1
                    ? this.$tc('ldd-design.move.movedOne', 0, { target: this.targetName })
                    : this.$tc('ldd-design.move.movedCount', 0, { count: moved.length, target: this.targetName }),
                undoLabel: this.$tc('ldd-design.move.undo'),
                undoneText: this.$tc('ldd-design.move.undone'),
                closeLabel: this.$tc('ldd-design.move.close'),
                errorText: (error) => apiErrorText(error, failedText),
                onUndo: () => this.undo(moved),
                moveIds: moved.map((result) => result.moveId),
            });
        },

        undoFromDialog() {
            this.busy = true;
            this.undo(this.results.filter((result) => result.ok))
                .then(() => {
                    this.busy = false;
                    this.close();
                })
                .catch((error) => {
                    this.busy = false;
                    this.error = apiErrorText(error, this.$tc('ldd-design.move.undoFailed'));
                });
        },

        onNoteChanged() {
            this.$emit('moved', { results: [], toStationId: null });
            this.close();
        },
    },
};
