/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { apiError, apiErrorText } from '../../api';
import { announceMoved, moveClient, showMoveBar } from '../../move';

/**
 * **Werkzeugkasten „Position bewegen“** (ab 4.25, DESIGN.md 7.53, BEGRIFFE-VERSCHIEBEN.md, Benutzer 25.12.): an jeder Position
 * derselbe umrandete Kasten mit festen Plätzen: 1 „Weiter an …“, 2 „Verschieben“ bzw. „Zu mir holen“, 3 „Zurückgeben“.
 * Was gerade nicht geht, ist grau und nennt den Grund (per Klick, Finger und Tastatur), nichts rückt nach.
 * `ldd-station-actions`, `ldd-work-card` und `ldd-work-list` benutzen ihn selbst; eigene Ansichten (Tabellen, Listen) so:
 *
 *   <ldd-position-tools compact :move="{ positionIds: [id], labels }" :move-button="item.moveButton"
 *       :return-button="item.returnButton" :move-in="item.moveIn" @moved="load()">
 *       <template #next><ldd-next-step compact … /></template>      <!-- fehlt er: grauer Platzhalter -->
 *   </ldd-position-tools>
 *
 * - `moveButton` { mode: 'move'|'fetch'|'none', text, reason } (Ordo 1.53.7); ohne Angabe „Verschieben“ über `move`.
 * - `returnButton` { enabled, text, reason, target: { stationId, stationName, workspaceName } }: ein Klick ruft
 *   `POST /position/{id}/return`. Ohne Angabe: `moveIn.canReturn` → Rückgabe der Verschiebung, sonst das Fenster von
 *   `ldd-move`, beschränkt auf die Zielgruppe „back“.
 * Die Texte vom Server kommen fertig übersetzt. `compact` und schmale Fenster zeigen nur Symbole (Name als Tooltip).
 */
export default {
    template: `
<div class="ldd-tools" :class="[lddDesignClass, { 'is--compact': compact }]" role="group" :aria-label="$tc('ldd-design.tools.label')" @click.stop @keydown.stop>
    <span class="ldd-tools__slot is--next">
        <slot name="next">
            <button type="button" class="ldd-tools__off" aria-disabled="true" :title="noNext" :aria-label="nextLabel + ': ' + noNext" @click="explain('next')" @blur="why = null">
                <mt-icon name="regular-long-arrow-right" size="12px" /><span class="ldd-tools__text">{{ nextLabel }}</span>
                <span v-if="why === 'next'" class="ldd-tools__why" role="status">{{ noNext }}</span>
            </button>
        </slot>
    </span>

    <span class="ldd-tools__slot is--move">
        <ldd-move
            v-if="moveState === 'open'"
            v-bind="move"
            :label="moveText"
            :icon="moveIcon"
            :fetch="moveButton?.mode === 'fetch'"
            :disabled="busy || running || !!move.disabled"
            @moved="$emit('moved', $event)"
        />
        <button v-else type="button" class="ldd-tools__off" aria-disabled="true" :title="moveReason" :aria-label="moveText + ': ' + moveReason" @click="explain('move')" @blur="why = null">
            <mt-icon name="regular-arrows" size="12px" /><span class="ldd-tools__text">{{ moveText }}</span>
            <span v-if="why === 'move'" class="ldd-tools__why" role="status">{{ moveReason }}</span>
        </button>
    </span>

    <span class="ldd-tools__slot is--return">
        <mt-button
            v-if="returnState === 'direct'"
            size="small"
            variant="secondary"
            class="ldd-tools__return"
            :disabled="busy || running"
            :aria-label="returnText"
            v-tooltip="{ message: returnTarget || returnText }"
            @click="giveBack(false)"
        >
            <mt-icon name="regular-undo" size="12px" /><span class="ldd-tools__text">{{ returnText }}</span>
        </mt-button>
        <ldd-move
            v-else-if="returnState === 'pick'"
            v-bind="move"
            only="back"
            :label="returnText"
            icon="regular-undo"
            :disabled="busy || running || !!move.disabled"
            @moved="$emit('moved', $event)"
        />
        <button v-else type="button" class="ldd-tools__off" aria-disabled="true" :title="returnReason" :aria-label="returnText + ': ' + returnReason" @click="explain('return')" @blur="why = null">
            <mt-icon name="regular-undo" size="12px" /><span class="ldd-tools__text">{{ returnText }}</span>
            <span v-if="why === 'return'" class="ldd-tools__why" role="status">{{ returnReason }}</span>
        </button>
    </span>

    <span v-if="warning" class="ldd-tools__confirm" role="alertdialog" :aria-label="warning">
        <span>{{ warning }}</span>
        <mt-button size="small" variant="primary" :disabled="running" @click="giveBack(true)">{{ $tc('ldd-design.tools.returnAnyway') }}</mt-button>
        <mt-button size="small" variant="secondary" :disabled="running" @click="warning = null">{{ $tc('ldd-design.move.cancel') }}</mt-button>
    </span>
    <span v-if="error" class="ldd-tools__error" role="alert">{{ error }}</span>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['moved'],

    props: {
        /** Props für `ldd-move` ({ positionIds, labels, workspaceId, client }) */
        move: { type: Object, default: null },
        moveButton: { type: Object, default: null },
        returnButton: { type: Object, default: null },
        /** Kennzeichen „von …“ (Ordo `moveIn`), Rückfall für „Zurückgeben“ ohne `returnButton` */
        moveIn: { type: Object, default: null },
        compact: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
    },

    data() {
        return { running: false, warning: null, error: null, why: null };
    },

    computed: {
        allowed() {
            const acl = Shopware.Service('acl');

            return !acl || acl.can('ld_ordo.move');
        },

        canOpen() {
            return !!this.move && this.allowed && (this.level === 'order' ? !!this.move.orderIds?.length : !!this.move.positionIds?.length);
        },

        level() {
            return this.move?.level || 'position';
        },

        nextLabel() {
            return this.$tc('ldd-design.tools.next');
        },

        noNext() {
            return this.$tc('ldd-design.tools.noNext');
        },

        moveState() {
            const mode = this.moveButton?.mode;

            return this.canOpen && mode !== 'none' ? 'open' : 'off';
        },

        moveText() {
            return this.moveButton?.text || this.$tc(`ldd-design.move.${this.moveButton?.mode === 'fetch' ? 'fetch' : 'button'}`);
        },

        moveIcon() {
            return this.moveButton?.mode === 'fetch' ? 'regular-long-arrow-left' : '';
        },

        moveReason() {
            return this.moveButton?.reason || this.$tc(`ldd-design.tools.${this.allowed ? 'noMove' : 'noRight'}`);
        },

        positionId() {
            return this.returnButton?.positionId || (this.move?.positionIds?.length === 1 ? this.move.positionIds[0] : null);
        },

        returnState() {
            if (this.returnButton) {
                return this.returnButton.enabled && this.positionId ? 'direct' : 'off';
            }
            if (this.moveIn?.canReturn) {
                return 'direct';
            }

            return this.canOpen && !['fetch', 'none'].includes(this.moveButton?.mode) ? 'pick' : 'off';
        },

        returnText() {
            return this.returnButton?.text || this.$tc('ldd-design.tools.return');
        },

        returnTarget() {
            const target = this.returnButton
                ? this.returnButton.target
                : { stationName: this.moveIn?.fromStationName, workspaceName: this.moveIn?.fromWorkspaceName };

            return [target?.stationName, target?.workspaceName].filter((part, index, all) => part && all.indexOf(part) === index).join(' · ');
        },

        returnReason() {
            return this.returnButton?.reason || this.$tc(`ldd-design.tools.${this.allowed ? 'noReturn' : 'noRight'}`);
        },
    },

    watch: {
        returnButton() {
            this.warning = null;
            this.error = null;
        },
    },

    methods: {
        explain(key) {
            this.why = this.why === key ? null : key;
        },

        api() {
            return this.move?.client || moveClient();
        },

        giveBack(confirmed) {
            if (this.running) {
                return;
            }
            this.running = true;
            this.error = null;
            const id = this.positionId;
            // Ohne `returnButton` ist es die Rückgabe der offenen Verschiebung (moveIn)
            const path = this.returnButton ? `/position/${id}/return` : `/move/${this.moveIn.moveId}/return`;
            this.api().post(path, confirmed ? { confirm: true } : {})
                .then((response) => this.onReturned(response, id))
                .catch((error) => {
                    if (!confirmed && apiError(error).code === 'LD_ORDO__MOVE_WARNING') {
                        this.warning = apiErrorText(error);

                        return;
                    }
                    this.warning = null;
                    this.error = apiErrorText(error, this.$tc('ldd-design.move.failed'));
                })
                .finally(() => {
                    this.running = false;
                });
        },

        onReturned(response, id) {
            this.warning = null;
            const toStationId = this.returnButton?.target?.stationId || null;
            const results = (response?.results || []).map((result) => ({
                ...result,
                id: result.positionId || id,
                label: this.move?.labels?.[result.positionId || id] || '',
            }));
            const moved = results.filter((result) => result.ok);
            if (results.length && !moved.length) {
                this.error = results[0].error || this.$tc('ldd-design.move.failed');

                return;
            }
            // Texte und Aufrufer jetzt festhalten: Die Zeile ist nach dem Neuladen oft schon weg
            const api = this.api();
            const failedText = this.$tc('ldd-design.move.undoFailed');
            if (moved.length) {
                showMoveBar({
                    text: this.$tc('ldd-design.tools.returned', 0, { target: this.returnTarget }),
                    undoLabel: this.$tc('ldd-design.move.undo'),
                    undoneText: this.$tc('ldd-design.move.undone'),
                    closeLabel: this.$tc('ldd-design.move.close'),
                    errorText: (error) => apiErrorText(error, failedText),
                    onUndo: () => moved
                        .reduce((chain, result) => chain.then(() => api.post(`/move/${result.moveId}/undo`, {})), Promise.resolve())
                        .finally(() => announceMoved({ type: 'undo', results: moved })),
                    moveIds: moved.map((result) => result.moveId),
                });
            }
            announceMoved({ type: 'return', results, toStationId });
            this.$emit('moved', { results, toStationId });
        },
    },
};
