/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { apiErrorText } from '../../api';
import { announceMoved, holdMoveBar, moveClient } from '../../move';

/**
 * Kennzeichen beim Empfänger (4.20, DESIGN.md 7.51): „von Produktion, Sepp: Material fehlt“ und, solange
 * der Empfänger nicht begonnen hat, „Rückgängig“. „Zurückgeben“ steht seit 4.25 nur im Werkzeugkasten (`ldd-position-tools`). Daten: `moveIn` aus Ordo (Vertrag 1.52 §5.34.4). Ein Klick, kein Grund nötig.
 *
 *   <ldd-move-note :move-in="item.moveIn" @changed="load()" />
 */
export default {
    template: `
<div v-if="moveIn && !done" class="ldd-move-note" :class="lddDesignClass" role="note" @click.stop @keydown.stop>
    <mt-icon name="regular-long-arrow-right" size="14px" class="ldd-move-note__icon" />
    <span class="ldd-move-note__text">
        <strong>{{ sender }}</strong><template v-if="why">: {{ why }}</template>
    </span>
    <span class="ldd-move-note__actions">
        <button v-if="moveIn.canUndo" type="button" class="ldd-move-note__action" :disabled="busy" @click="act('undo')">
            {{ $tc('ldd-design.move.undo') }}
        </button>
    </span>
    <span v-if="error" class="ldd-move-note__error" role="alert">{{ error }}</span>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['changed'],

    props: {
        moveIn: { type: Object, default: null },
        /** eigener Client (Tests); Vorgabe Admin-API von Ordo */
        client: { type: Object, default: null },
    },

    data() {
        return { busy: false, error: null, done: false };
    },

    computed: {
        sender() {
            const from = [this.moveIn.fromWorkspaceName || this.moveIn.fromStationName, this.moveIn.userName].filter(Boolean).join(', ');

            // Ordo-Vertrag 1.53.9 (`kind`): selbst geholt statt geschickt; ohne `kind` der alte Text
            if (this.moveIn.kind === 'fetch' && this.moveIn.userName) {
                return this.$tc('ldd-design.move.fromFetched', 0, {
                    from: this.moveIn.fromWorkspaceName || this.moveIn.fromStationName,
                    user: this.moveIn.userName,
                });
            }

            return this.$tc('ldd-design.move.from', 0, { from });
        },

        why() {
            return [this.moveIn.reason || this.moveIn.reasonLabel, this.moveIn.text].filter(Boolean).join(' – ');
        },
    },

    watch: {
        'moveIn.moveId'() {
            this.done = false;
            this.error = null;
        },
    },

    methods: {
        act(type) {
            this.busy = true;
            this.error = null;
            const release = holdMoveBar(this.moveIn.moveId);
            (this.client || moveClient()).post(`/move/${this.moveIn.moveId}/${type}`, {})
                .then((result) => {
                    this.done = true;
                    announceMoved({ type, moveId: this.moveIn.moveId, result });
                    this.$emit('changed', { type, moveId: this.moveIn.moveId });
                })
                .catch((error) => {
                    release();
                    this.error = apiErrorText(error, this.$tc('ldd-design.move.failed'));
                })
                .finally(() => {
                    this.busy = false;
                });
        },
    },
};
