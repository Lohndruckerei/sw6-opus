import opusApi, { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * 0.33: Fenster „Laufzettel“ (Karte und Akte): derselbe Laufzettel wie im PDF, bei jedem Öffnen frisch aus dem aktuellen Stand, mit
 * Änderungen gegenüber der Bestellung. Ansehen darf ihn jeder, der die Station sehen darf; „Drucken“ legt das PDF an.
 * `changedJob` gesetzt: Der Start wurde abgelehnt, weil die Karte einen alten Stand zeigte. Dann stehen oben der Hinweis und
 * unten der Knopf, der die Aktion mit den neuen Werten ausführt (Ereignis `retry` mit dem aktuellen Schritt).
 */
export default {
    template: `
<sw-modal class="lu-modal lu-ticket-modal" :class="lddDesignClass" :title="$tc('ld-opus.ticket.windowTitle', 0, { number: jobNumber })" variant="large" @modal-close="$emit('close')">
    <mt-banner v-if="changedJob" variant="attention" :title="$tc('ld-opus.configuration.changedTitle')">
        {{ $tc(retryStep ? 'ld-opus.configuration.changedText' : 'ld-opus.configuration.changedGone') }}
    </mt-banner>
    <mt-banner v-if="outdated && !printed" variant="attention">{{ $tc('ld-opus.ticket.outdated') }}</mt-banner>
    <p v-if="error" class="lu-form__error" role="alert">{{ error }}</p>
    <mt-loader v-if="isLoading && !preview" />
    <!-- eigenes Dokument ohne Skripte: Die Stile des Laufzettels bleiben unter sich, Papier bleibt auch im dunklen Design weiß -->
    <iframe
        v-if="preview"
        ref="paper"
        class="lu-ticket-modal__paper"
        sandbox="allow-same-origin"
        :srcdoc="paper"
        :style="{ height: height + 'px' }"
        :title="$tc('ld-opus.ticket.windowTitle', 0, { number: jobNumber })"
        @load="fit"
    ></iframe>
    <template #modal-footer>
        <span v-if="printing" class="ldd-muted lu-ticket-modal__wait" role="status">{{ $tc('ld-opus.ticket.printing') }}</span>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canPrint" :variant="retryStep ? 'secondary' : 'primary'" size="small" :disabled="printing" :is-loading="printing" @click="print">
            <mt-icon name="regular-printer" size="14px" /> {{ $tc('ld-opus.ticket.print') }}
        </mt-button>
        <mt-button v-if="retryStep" variant="primary" size="small" :disabled="printing" @click="$emit('retry', retryStep)">{{ $tc('ld-opus.configuration.retry.' + action) }}</mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    emits: ['close', 'retry', 'printed'],

    props: {
        jobId: { type: String, required: true },
        jobNumber: { type: String, required: true },
        stepId: { type: String, default: null },
        /** Station, in der das Fenster offen ist: Liegt der Schritt inzwischen woanders, gibt es keinen Knopf */
        stationId: { type: String, default: null },
        /** Kennwert der Karte bzw. Revision; ändert er sich beim Neuladen, lädt das Fenster nach */
        version: { type: [String, Number], default: null },
        /** seit dem letzten Druck hat sich etwas geändert */
        outdated: { type: Boolean, default: false },
        canPrint: { type: Boolean, default: false },
        /** neue Akte aus 409 OPUS__CONFIGURATION_CHANGED */
        changedJob: { type: Object, default: null },
        /** abgelehnte Aktion: start | finish */
        action: { type: String, default: 'start' },
    },

    data() {
        return { preview: null, isLoading: false, printing: false, printed: false, error: null, height: 480 };
    },

    computed: {
        paper() {
            return `<!doctype html><html><head><meta charset="utf-8"><style>body{margin:16px;background:#fff;color:#000;font-family:Arial,Helvetica,sans-serif;font-size:10pt}h1{font-size:14pt;margin:0 0 8px}</style></head><body>${this.preview.html}</body></html>`;
        },
        retryStep() {
            const step = this.changedJob?.steps.find((s) => s.id === this.stepId) || null;
            return step && step.status === 'waiting' && step.allowedActions.includes(this.action)
                && (!this.stationId || step.station?.id === this.stationId) ? step : null;
        },
    },

    watch: {
        version() {
            this.load();
        },
        changedJob() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            this.error = null;
            try {
                this.preview = await opusApi.ticketPreview(this.jobId);
            } catch (error) {
                const { code, detail } = apiError(error);
                this.error = code === 'DEMO' ? this.$tc('ld-opus.ticket.demo') : (detail || this.$tc('ld-opus.errors.load'));
            } finally {
                this.isLoading = false;
            }
        },

        /** so hoch wie der Zettel, gescrollt wird nur im Fenster */
        fit() {
            const body = this.$refs.paper?.contentDocument?.body;
            if (body) {
                this.height = Math.max(240, body.scrollHeight + 32);
            }
        },

        async print() {
            this.printing = true;
            this.error = null;
            try {
                const ticket = await opusApi.ticket(this.jobId);
                this.printed = true;
                this.$emit('printed', ticket);
                if (!(await opusApi.openDocument(ticket.documentId, ticket.deepLinkCode))) {
                    this.createNotificationInfo({ message: this.$tc('ld-opus.ticket.demo') });
                }
            } catch (error) {
                this.error = apiError(error).detail || this.$tc('ld-opus.ticket.openFailed');
            } finally {
                this.printing = false;
            }
        },
    },
};
