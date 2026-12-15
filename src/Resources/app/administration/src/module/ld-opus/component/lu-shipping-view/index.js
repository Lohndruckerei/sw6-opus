import opusApi, { apiError } from '../../service/opus-api';
import { vecturaDetail, vecturaText } from '../../constants';
import { clearChecklistDraft } from '../lu-checklist';

const { Mixin } = Shopware;

/** Aktion der Gruppe → Pfad der Route (admin-api.yaml 0.12) */
const ROUTES = { move: 'move', release: 'release', finish: 'finish', pickupReady: 'pickup-ready', start: 'start' };

/**
 * 0.12 (N6a): Versand-Ansicht einer Bestellung (GET shipping/order/{orderId}). Sendungsgruppen als Karten mit ihren
 * Jobs, darunter die Aktionen Verschieben, Trotzdem freigeben, Versand fertig und Abholbereit (je ein Dialog). Jede
 * Aktion schickt expectedRevision der Gruppe; die Antwort ist die neue Ansicht. Bei 409 (Gruppe geändert bzw.
 * unvollständig) kommt die aktuelle Ansicht in meta.shipping: Dialog schließen, Ansicht übernehmen, Hinweis zeigen.
 * Warnungen von Vectura (z. B. doppelte Sendungsnummer) stehen nach „Versand fertig“ als Hinweis oben, als Text je Code
 * (vecturaText, unbekannte Codes mit dem Code selbst).
 * 0.13 (N6c): „Verpacken beginnen“ geht mit einem Klick (ohne Dialog). Im Dialog „Versand fertig“/„Abholbereit“ Menge
 * und Prüfliste je Position; 422 CHECKLIST_INCOMPLETE lässt den Dialog offen und markiert die fehlenden Punkte
 * (meta.missingSteps). „Abweichung“ in der Prüfliste bzw. „Problem melden“ je Position hält den Schritt an
 * (step/{id}/block, wie an der Station); „Weiter“ gibt ihn wieder frei. openGroupId (aus der Jobkarte) öffnet nach dem
 * Laden gleich den Dialog dieser Sendung, wenn sie raus kann.
 */
export default {
    template: `
<section class="lu-shipping">
    <mt-loader v-if="isLoading && !view" size="32px" />

    <mt-empty-state
        v-else-if="!view"
        :headline="$tc('ld-opus.shipping.notFoundTitle')"
        :description="$tc('ld-opus.shipping.notFoundText')"
        icon="regular-truck"
        :button-text="$tc('ld-opus.station.reload')"
        @button-click="load"
    />

    <template v-else>
        <header class="ldd-header lu-shipping__header">
            <span class="ldd-header__icon"><mt-icon name="regular-truck" size="24px" /></span>
            <div class="ldd-header__main">
                <h1 class="ldd-header__title">
                    {{ $tc('ld-opus.shipping.title', 0, { number: view.order.orderNumber }) }}
                    <ldd-chip v-if="view.pickup" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.pickupChip')"
                        :title="$tc('ld-opus.shipping.pickupChipHelp')" />
                    <ldd-status :state="view.vectura ? 'ok' : 'off'" :label="$tc(view.vectura ? 'ld-opus.shipping.vecturaOn' : 'ld-opus.shipping.vecturaOff')"
                        :title="$tc(view.vectura ? 'ld-opus.shipping.vecturaOnHelp' : 'ld-opus.shipping.vecturaOffHelp')" />
                </h1>
                <p class="ldd-header__meta">
                    <lu-order-link :order="view.order" />
                    · {{ $tc('ld-opus.shipping.groupCount', view.groups.length, { n: view.groups.length }) }}
                    <template v-if="view.externalLineItems">
                        · <span :title="$tc('ld-opus.shipping.externalHelp')">{{ $tc('ld-opus.shipping.external', view.externalLineItems, { n: view.externalLineItems }) }}</span>
                    </template>
                </p>
            </div>
            <mt-button variant="secondary" size="small" :disabled="isLoading" @click="load">
                <mt-icon name="regular-sync" size="14px" /> {{ $tc('ld-opus.station.reload') }}
            </mt-button>
        </header>

        <mt-banner v-if="warnings.length" variant="attention" :title="$tc('ld-opus.shipping.warningsTitle')" closable @close="warnings = []">
            <ul class="lu-shipping__warnings">
                <li v-for="(w, index) in warnings" :key="index">
                    {{ noticeText(w) }} <code v-if="noticeText(w) !== w.code" class="ldd-muted">{{ w.code }}</code>
                    <small v-if="noticeDetail(w)" class="lu-vectura-detail">{{ noticeDetail(w) }}</small>
                </li>
            </ul>
        </mt-banner>

        <mt-empty-state
            v-if="!view.groups.length"
            :headline="$tc('ld-opus.shipping.emptyTitle')"
            :description="$tc('ld-opus.shipping.emptyText')"
            icon="regular-truck"
        />

        <div class="lu-shipping__groups">
            <lu-shipment-group
                v-for="group in view.groups"
                :key="group.id"
                :group="group"
                :can-work="mayWork"
                :can-plan="mayPlan"
                :busy="busy"
                :groups="view.groups"
                @action="openAction"
                @job-action="openJobAction"
                @open-job="$emit('open-job', $event)"
            />
        </div>

        <!-- Welle 5 (DESIGN.md 7.30/7.31): langer Erklärtext „Sammelversand“ unten als eingeklappter Hilfe-Abschnitt -->
        <ldd-sections plain>
            <ldd-section kind="help" name="opus-versand" :title="$tc('ld-opus.shipping.infoTitle')">
                <p class="lu-shipping__help">{{ $tc('ld-opus.shipping.infoText') }}</p>
            </ldd-section>
        </ldd-sections>
    </template>

    <!-- je Dialog ein eigenes div mit v-if (sw-modal hängt sich an body, siehe lu-station-view) -->
    <div class="lu-shipping__modals">
    <div v-if="acting && acting.action === 'move'">
        <lu-shipment-move-modal :group="acting.group" :groups="view.groups" :busy="busy" :error="modalError"
            @close="closeAction" @confirm="run" />
    </div>
    <div v-if="acting && acting.action === 'release'">
        <lu-shipment-release-modal :group="acting.group" :busy="busy" :error="modalError"
            @close="closeAction" @confirm="run" />
    </div>
    <div v-if="acting && (acting.action === 'finish' || acting.action === 'pickupReady')">
        <lu-shipment-finish-modal :group="acting.group" :pickup="acting.action === 'pickupReady'" :vectura="view.vectura"
            :busy="busy" :error="modalError" :vectura-errors="vecturaErrors" :missing-steps="missingSteps"
            @close="closeAction" @confirm="run" @deviate="deviate" />
    </div>
    <div v-if="jobActing && jobActing.action === 'block'">
        <lu-problem-modal :job-number="jobActing.job.jobNumber" :station-name="stationName" :busy="busy" :error="modalError"
            :checklist="jobActing.job.checklist" :preset-keys="jobActing.keys"
            @close="closeJobAction" @confirm="block" />
    </div>
    <div v-if="jobActing && jobActing.action === 'unblock'">
        <lu-note-modal
            :title="$tc('ld-opus.unblock.title', 0, { number: jobActing.job.jobNumber, station: stationName })"
            :text="jobActing.job.blocked && jobActing.job.blocked.reason ? $tc('ld-opus.unblock.textReason', 0, { reason: jobActing.job.blocked.reason }) : $tc('ld-opus.unblock.text')"
            :label="$tc('ld-opus.unblock.note')"
            :help="$tc('ld-opus.unblock.noteHelp')"
            :placeholder="$tc('ld-opus.unblock.notePlaceholder')"
            :button="$tc('ld-opus.unblock.button')"
            :busy="busy"
            @close="closeJobAction"
            @confirm="unblock"
        />
    </div>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lu-edit')],

    emits: ['open-job', 'loaded'],

    props: {
        orderId: { type: String, required: true },
        canWork: { type: Boolean, default: false },
        canPlan: { type: Boolean, default: false },
        /** Name der Station, von der die Ansicht geöffnet wurde (z. B. „Verpackung“), für „Problem melden“ */
        currentStationName: { type: String, default: null },
        /** 0.13: Sendung, deren Dialog „Versand fertig“/„Abholbereit“ nach dem Laden gleich aufgeht (aus der Jobkarte) */
        openGroupId: { type: String, default: null },
    },

    data() {
        return {
            view: null,
            isLoading: false,
            busy: false,
            acting: null,
            jobActing: null,
            modalError: null,
            vecturaErrors: [],
            missingSteps: [],
            warnings: [],
            autoOpened: false,
        };
    },

    computed: {
        /** Rechte und „Nur ansehen“ (lu-edit): ohne Bearbeiten keine Knöpfe der Sendungen. */
        mayWork() {
            return this.canWork && this.luCanEdit;
        },
        mayPlan() {
            return this.canPlan && this.luCanEdit;
        },
        /**
         * Name der Sammelstation für „Problem melden“: die Station, von der die Ansicht kam; sonst die aktuelle Station
         * eines angekommenen Jobs (groupJob.currentStation ist dort meist null) bzw. „Sammelstation“.
         */
        stationName() {
            if (this.currentStationName) {
                return this.currentStationName;
            }
            const job = (this.view?.groups || []).flatMap((g) => g.jobs).find((j) => j.arrived && j.currentStation);
            return job?.currentStation?.name || this.$tc('ld-opus.shipping.stationFallback');
        },
    },

    watch: {
        orderId() {
            this.view = null;
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                this.setView(await opusApi.shippingView(this.orderId));
            } catch (error) {
                const { status, detail } = apiError(error);
                this.view = null;
                if (status !== 404) {
                    this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.load') });
                }
            } finally {
                this.isLoading = false;
            }
        },

        /** Hinweis von Vectura als Text (Code allein ist für Mitarbeiter nicht lesbar) */
        noticeText(warning) {
            return vecturaText(this.$tc.bind(this), warning, { withDetail: false });
        },

        /** R21-1: Klartext mit Nummer bzw. Position (detail vom Kern) als Zeile darunter */
        noticeDetail(warning) {
            return vecturaDetail(this.$tc.bind(this), warning);
        },

        setView(view) {
            this.view = view;
            this.$emit('loaded', view);
            this.autoOpen();
        },

        /** 0.13: einmal nach dem ersten Laden den Dialog der Sendung aus der Jobkarte öffnen, wenn sie raus kann */
        autoOpen() {
            if (this.autoOpened || !this.openGroupId || !this.view || !this.mayWork) {
                return;
            }
            this.autoOpened = true;
            const group = this.view.groups.find((g) => g.id === this.openGroupId);
            const action = ['pickupReady', 'finish'].find((a) => group?.allowedActions?.includes(a));
            if (action) {
                this.openAction({ action, group });
            }
        },

        openAction({ action, group }) {
            this.modalError = null;
            this.vecturaErrors = [];
            this.missingSteps = [];
            if (action === 'start') {
                // „Verpacken beginnen“: ein Klick, kein Dialog
                this.acting = { action, group };
                this.run({ note: null });
                return;
            }
            this.acting = { action, group };
        },

        closeAction() {
            this.acting = null;
            this.modalError = null;
            this.vecturaErrors = [];
            this.missingSteps = [];
        },

        openJobAction({ action, job, group }) {
            this.modalError = null;
            this.jobActing = { action, job, group, keys: null };
        },

        closeJobAction() {
            this.jobActing = null;
            this.modalError = null;
        },

        /** „Abweichung“ aus der Prüfliste im Dialog: Dialog schließen, „Problem melden“ mit den Punkten öffnen */
        async deviate({ job, keys }) {
            const group = this.acting?.group;
            this.closeAction();
            await this.$nextTick();
            this.jobActing = { action: 'block', job, group, keys: keys && keys.length ? keys : null };
        },

        /** Schritt an der Sammelstation anhalten (step/{id}/block; erwarteter Status nach groupJob.started) */
        async block({ reasonCode, note, checkKeys, holdJob = true, workspaceId = null }) {
            const { job, group } = this.jobActing;
            this.busy = true;
            this.modalError = null;
            try {
                await opusApi.block(job.stepId, job.started ? 'in_progress' : 'waiting', reasonCode, note, checkKeys, { holdJob, workspaceId });
                if (checkKeys && group) {
                    clearChecklistDraft(`${group.id}:${job.stepId}`);
                }
                this.createNotificationWarning({ message: this.$tc(holdJob ? 'ld-opus.notify.blocked' : 'ld-opus.notify.problemReported', 0, { number: job.jobNumber, station: this.stationName }) });
                this.closeJobAction();
                this.load();
            } catch (error) {
                const { status, meta, detail } = apiError(error);
                if (status === 422) {
                    this.modalError = (meta?.errors || []).map((e) => e.message).join(' ') || detail || this.$tc('ld-opus.errors.action');
                    return;
                }
                this.closeJobAction();
                this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
                this.load();
            } finally {
                this.busy = false;
            }
        },

        async unblock(note) {
            const { job } = this.jobActing;
            this.busy = true;
            try {
                await opusApi.unblock(job.stepId, note);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.notify.unblocked', 0, { number: job.jobNumber, station: this.stationName }) });
            } catch (error) {
                const { detail } = apiError(error);
                this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.busy = false;
                this.closeJobAction();
                this.load();
            }
        },

        async run(body) {
            const { action, group } = this.acting;
            this.busy = true;
            this.modalError = null;
            this.vecturaErrors = [];
            try {
                const view = await opusApi.shipmentGroup(group.id, ROUTES[action], body, group.revision);
                this.warnings = view.warnings || [];
                this.setView(view);
                this.createNotificationSuccess({ message: this.successText(action, group, body) });
                (body.checklists || []).forEach((c) => clearChecklistDraft(`${group.id}:${c.stepId}`));
                this.closeAction();
            } catch (error) {
                this.handleError(error);
            } finally {
                this.busy = false;
            }
        },

        handleError(error) {
            const { status, code, detail, meta } = apiError(error);
            const withDialog = this.acting && this.acting.action !== 'start';
            if (code === 'DEMO') {
                if (withDialog) {
                    this.modalError = this.$tc('ld-opus.shipping.demo');
                } else {
                    this.closeAction();
                    this.createNotificationInfo({ message: this.$tc('ld-opus.shipping.demo') });
                }
                return;
            }
            if (status === 422 && withDialog && code === 'OPUS__CHECKLIST_INCOMPLETE') {
                // 0.13: Prüfliste unvollständig – Dialog bleibt offen, fehlende Punkte je Position rot; nichts geändert
                this.modalError = detail || this.$tc('ld-opus.shipping.finish.checklistText');
                this.missingSteps = meta?.missingSteps || [];
                return;
            }
            if (status === 422 && withDialog) {
                // Eingaben (meta.errors) bzw. Vectura lehnt ab (meta.vecturaErrors): Dialog bleibt offen, nichts geändert
                this.modalError = (meta?.errors || []).map((e) => e.message).join(' ') || detail || this.$tc('ld-opus.errors.action');
                this.vecturaErrors = meta?.vecturaErrors || [];
                return;
            }
            this.closeAction();
            if (status === 409) {
                if (meta?.shipping) {
                    this.setView(meta.shipping);
                } else {
                    this.load();
                }
                this.createNotificationWarning({ message: detail || this.$tc('ld-opus.shipping.changed') });
                return;
            }
            this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
            this.load();
        },

        successText(action, group, body) {
            if (action === 'move') {
                return this.$tc('ld-opus.shipping.notify.moved', body.jobIds.length, { n: body.jobIds.length, label: group.label });
            }
            if (action === 'release') {
                return this.$tc('ld-opus.shipping.notify.released', 0, { label: group.label });
            }
            if (action === 'start') {
                const n = group.jobs.filter((j) => j.jobStatus !== 'cancelled' && !j.started).length;
                return this.$tc('ld-opus.shipping.notify.started', n, { n, label: group.label });
            }
            const partial = (body.quantities || []).length > 0;
            if (action === 'pickupReady') {
                return this.$tc(partial ? 'ld-opus.shipping.notify.pickupReadyPartial' : 'ld-opus.shipping.notify.pickupReady', 0, { label: group.label });
            }
            if (partial) {
                return this.$tc('ld-opus.shipping.notify.finishedPartial', 0, { label: group.label });
            }
            return this.$tc(body.notifyCustomer ? 'ld-opus.shipping.notify.finishedNotified' : 'ld-opus.shipping.notify.finished', 0, { label: group.label });
        },
    },
};
