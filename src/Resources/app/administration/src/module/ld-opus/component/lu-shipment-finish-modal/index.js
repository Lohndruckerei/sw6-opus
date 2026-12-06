import { TRACKING_MAX, TRACKING_MAX_LENGTH, parseTrackingCodes, vecturaText } from '../../constants';

/**
 * 0.12 (N6a): „Versand fertig“ (groupFinish) bzw. bei Abholung „Abholbereit“ (groupPickupReady) für eine ganze
 * Sendungsgruppe. Versand: Sendungsnummern von Hand (mehrere oder keine, getrennt durch Zeilenumbruch, Leerzeichen
 * oder Komma) und Häkchen „Kunden benachrichtigen“ (Vorgabe an; die Mail schickt Vectura, auch ohne Nummer). Ohne
 * Vectura gibt es keine Meldung und keine Kundenmail – dann kein Häkchen, nur der Hinweis.
 * Lehnt Vectura ab (422 SHIPMENT_REPORT_FAILED), stehen Vecturas Gründe im Dialog; nichts wurde geändert.
 * Emits confirm({ trackingCodes, notifyCustomer, note }) bzw. bei Abholung confirm({ note }).
 */
export default {
    template: `
<sw-modal :title="$tc(pickup ? 'ld-opus.shipping.finish.titlePickup' : 'ld-opus.shipping.finish.title', 0, { label: group.label })"
    variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">
        {{ $tc(pickup ? 'ld-opus.shipping.finish.textPickup' : 'ld-opus.shipping.finish.text', active.length, { n: active.length }) }}
    </p>
    <ul class="lu-shipment-modal__list">
        <li v-for="job in active" :key="job.jobId">{{ job.jobNumber }} · {{ job.lineItemLabel }}</li>
    </ul>

    <template v-if="!pickup">
        <mt-textarea
            v-model="codesText"
            :label="$tc('ld-opus.shipping.finish.codes')"
            :help-text="$tc('ld-opus.shipping.finish.codesHelp')"
            :placeholder="$tc('ld-opus.shipping.finish.codesPlaceholder')"
            :error="codesError ? { detail: codesError } : null"
            :disabled="busy"
        />
        <p class="lu-muted lu-shipment-modal__hint">
            <template v-if="codes.length">
                {{ $tc('ld-opus.shipping.finish.codesCount', codes.length, { n: codes.length }) }}
                <code v-for="code in codes" :key="code" class="lu-shipment__code">{{ code }}</code>
            </template>
            <template v-else>{{ $tc('ld-opus.shipping.finish.codesNone') }}</template>
        </p>

        <mt-checkbox
            v-if="vectura"
            :checked="notifyCustomer"
            @update:checked="notifyCustomer = $event"
            :label="$tc('ld-opus.shipping.finish.notify')"
            :help-text="$tc('ld-opus.shipping.finish.notifyHelp')"
            :disabled="busy"
        />
        <mt-banner v-else variant="info" :title="$tc('ld-opus.shipping.finish.noVecturaTitle')">
            {{ $tc('ld-opus.shipping.finish.noVecturaText') }}
        </mt-banner>
    </template>
    <p v-else class="lu-muted lu-shipment-modal__hint">
        <mt-icon name="regular-info-circle" size="12px" /> {{ $tc(vectura ? 'ld-opus.shipping.finish.pickupHint' : 'ld-opus.shipping.finish.pickupHintNoVectura') }}
    </p>

    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.shipping.finish.note')"
        :help-text="$tc('ld-opus.shipping.finish.noteHelp')"
        :placeholder="$tc('ld-opus.shipping.finish.notePlaceholder')"
        :maxlength="1000"
        :disabled="busy"
    />

    <mt-banner v-if="error" variant="critical" :title="$tc('ld-opus.shipping.finish.failedTitle')">
        {{ error }}
        <ul v-if="vecturaErrors.length" class="lu-shipment-modal__errors">
            <li v-for="(e, index) in vecturaErrors" :key="index">{{ errorText(e) }} <code v-if="errorText(e) !== e.code" class="lu-muted">{{ e.code }}</code></li>
        </ul>
    </mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !!codesError" @click="submit">
            <mt-icon :name="pickup ? 'regular-checkmark-s' : 'regular-truck'" size="14px" />
            {{ $tc(pickup ? 'ld-opus.shipping.pickupButton' : 'ld-opus.shipping.finishButton') }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'confirm'],

    props: {
        group: { type: Object, required: true },
        /** Abholung: „Abholbereit“ statt „Versand fertig“ */
        pickup: { type: Boolean, default: false },
        /** Vectura aktiv (shippingView.vectura): Meldung und Kundenmail */
        vectura: { type: Boolean, default: true },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
        /** 422 SHIPMENT_REPORT_FAILED: meta.vecturaErrors */
        vecturaErrors: { type: Array, default: () => [] },
    },

    data() {
        return { codesText: '', notifyCustomer: true, note: '' };
    },

    computed: {
        active() {
            return this.group.jobs.filter((j) => j.jobStatus !== 'cancelled');
        },
        codes() {
            return parseTrackingCodes(this.codesText);
        },
        codesError() {
            if (this.codes.length > TRACKING_MAX) {
                return this.$tc('ld-opus.shipping.finish.codesTooMany', 0, { max: TRACKING_MAX });
            }
            const long = this.codes.find((c) => c.length > TRACKING_MAX_LENGTH);
            return long ? this.$tc('ld-opus.shipping.finish.codesTooLong', 0, { code: long, max: TRACKING_MAX_LENGTH }) : null;
        },
    },

    methods: {
        /** Ablehnung von Vectura: unser Text je Code; Vecturas Grund (detail) nur, wenn ihn die Meldung oben nicht schon nennt */
        errorText(error) {
            const detail = String(error?.detail || '').trim();
            return vecturaText(this.$tc.bind(this), error, { withDetail: !detail || !String(this.error || '').includes(detail) });
        },

        submit() {
            const note = this.note.trim() || null;
            if (this.pickup) {
                this.$emit('confirm', { note });
                return;
            }
            this.$emit('confirm', { trackingCodes: this.codes, notifyCustomer: this.vectura ? this.notifyCustomer : false, note });
        },
    },
};
