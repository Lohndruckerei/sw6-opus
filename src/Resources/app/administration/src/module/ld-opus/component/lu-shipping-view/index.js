import opusApi, { apiError } from '../../service/opus-api';
import { vecturaText } from '../../constants';

const { Mixin } = Shopware;

/** Aktion der Gruppe → Pfad der Route (admin-api.yaml 0.12) */
const ROUTES = { move: 'move', release: 'release', finish: 'finish', pickupReady: 'pickup-ready' };

/**
 * 0.12 (N6a): Versand-Ansicht einer Bestellung (GET shipping/order/{orderId}). Sendungsgruppen als Karten mit ihren
 * Jobs, darunter die Aktionen Verschieben, Trotzdem freigeben, Versand fertig und Abholbereit (je ein Dialog). Jede
 * Aktion schickt expectedRevision der Gruppe; die Antwort ist die neue Ansicht. Bei 409 (Gruppe geändert bzw.
 * unvollständig) kommt die aktuelle Ansicht in meta.shipping: Dialog schließen, Ansicht übernehmen, Hinweis zeigen.
 * Warnungen von Vectura (z. B. doppelte Sendungsnummer) stehen nach „Versand fertig“ als Hinweis oben, als Text je Code
 * (vecturaText, unbekannte Codes mit dem Code selbst).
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
        <header class="lu-header lu-shipping__header">
            <span class="lu-header__icon"><mt-icon name="regular-truck" size="24px" /></span>
            <div class="lu-header__main">
                <h1 class="lu-header__title">
                    {{ $tc('ld-opus.shipping.title', 0, { number: view.order.orderNumber }) }}
                    <lu-chip v-if="view.pickup" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.pickupChip')"
                        :title="$tc('ld-opus.shipping.pickupChipHelp')" />
                    <lu-status :state="view.vectura ? 'ok' : 'off'" :label="$tc(view.vectura ? 'ld-opus.shipping.vecturaOn' : 'ld-opus.shipping.vecturaOff')"
                        :title="$tc(view.vectura ? 'ld-opus.shipping.vecturaOnHelp' : 'ld-opus.shipping.vecturaOffHelp')" />
                </h1>
                <p class="lu-header__meta">
                    <a v-if="view.order.adminUrl" :href="view.order.adminUrl">{{ $tc('ld-opus.job.order', 0, { number: view.order.orderNumber }) }}</a>
                    <span v-else>{{ $tc('ld-opus.job.order', 0, { number: view.order.orderNumber }) }}</span>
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

        <lu-info-card name="shipping" :title="$tc('ld-opus.shipping.infoTitle')">
            {{ $tc('ld-opus.shipping.infoText') }}
        </lu-info-card>

        <mt-banner v-if="warnings.length" variant="attention" :title="$tc('ld-opus.shipping.warningsTitle')" closable @close="warnings = []">
            <ul class="lu-shipping__warnings">
                <li v-for="(w, index) in warnings" :key="index">{{ noticeText(w) }} <code v-if="noticeText(w) !== w.code" class="lu-muted">{{ w.code }}</code></li>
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
                :can-work="canWork"
                :can-plan="canPlan"
                :busy="busy"
                @action="openAction"
                @open-job="$emit('open-job', $event)"
            />
        </div>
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
            :busy="busy" :error="modalError" :vectura-errors="vecturaErrors"
            @close="closeAction" @confirm="run" />
    </div>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['open-job', 'loaded'],

    props: {
        orderId: { type: String, required: true },
        canWork: { type: Boolean, default: false },
        canPlan: { type: Boolean, default: false },
    },

    data() {
        return { view: null, isLoading: false, busy: false, acting: null, modalError: null, vecturaErrors: [], warnings: [] };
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
            return vecturaText(this.$tc.bind(this), warning);
        },

        setView(view) {
            this.view = view;
            this.$emit('loaded', view);
        },

        openAction({ action, group }) {
            this.modalError = null;
            this.vecturaErrors = [];
            this.acting = { action, group };
        },

        closeAction() {
            this.acting = null;
            this.modalError = null;
            this.vecturaErrors = [];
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
                this.closeAction();
            } catch (error) {
                this.handleError(error);
            } finally {
                this.busy = false;
            }
        },

        handleError(error) {
            const { status, code, detail, meta } = apiError(error);
            if (code === 'DEMO') {
                this.modalError = this.$tc('ld-opus.shipping.demo');
                return;
            }
            if (status === 422) {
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
            if (action === 'pickupReady') {
                return this.$tc('ld-opus.shipping.notify.pickupReady', 0, { label: group.label });
            }
            return this.$tc(body.notifyCustomer ? 'ld-opus.shipping.notify.finishedNotified' : 'ld-opus.shipping.notify.finished', 0, { label: group.label });
        },
    },
};
