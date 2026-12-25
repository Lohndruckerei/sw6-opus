/**
 * 0.33: am bisherigen Schritt sehen, wer den Auftrag geholt oder verschoben hat und warum (`moveOut` aus Ordos `ordo.move_info`).
 */
import { formatDateTime } from '../../../../ld-admin-design/format';

export default {
    template: `
<p v-if="moveOut" class="lu-move-out" role="note">
    <mt-icon name="regular-arrows" size="12px" />
    <span>{{ text }}<template v-if="moveOut.reason">: {{ moveOut.reason }}</template><span v-if="moveOut.at" class="ldd-muted"> · {{ formatDateTime(moveOut.at, { short: true }) }}</span></span>
</p>`,

    props: {
        moveOut: { type: Object, default: null },
    },

    computed: {
        text() {
            return this.$tc(`ld-opus.moveOut.${this.moveOut.kind === 'fetch' ? 'fetched' : 'moved'}`, 0, {
                name: [this.moveOut.byUserName, this.moveOut.workspaceName].filter(Boolean).join(', ') || '–',
                station: this.moveOut.toStationName || '–',
            });
        },
    },

    methods: { formatDateTime },
};
