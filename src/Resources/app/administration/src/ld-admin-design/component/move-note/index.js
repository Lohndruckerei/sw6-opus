/* GENERIERT aus ld-admin-design 4.21.0 (e6dfe96) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { apiErrorText } from '../../api';
import { announceMoved, moveClient } from '../../move';

/**
 * Kennzeichen beim Empfänger (4.20, DESIGN.md 7.51): „von Produktion, Sepp: Material fehlt“ mit „Zurück an Absender“ und, solange
 * der Empfänger nicht begonnen hat, „Rückgängig“. Daten: `moveIn` aus Ordo (Vertrag 1.52 §5.34.4). Ein Klick, kein Grund nötig.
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
        <button v-if="moveIn.canReturn" type="button" class="ldd-move-note__action" :disabled="busy" @click="act('return')">
            {{ $tc('ldd-design.move.returnToSender') }}
        </button>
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
            (this.client || moveClient()).post(`/move/${this.moveIn.moveId}/${type}`, {})
                .then((result) => {
                    this.done = true;
                    announceMoved({ type, moveId: this.moveIn.moveId, result });
                    this.$emit('changed', { type, moveId: this.moveIn.moveId });
                })
                .catch((error) => {
                    this.error = apiErrorText(error, this.$tc('ldd-design.move.failed'));
                })
                .finally(() => {
                    this.busy = false;
                });
        },
    },
};
