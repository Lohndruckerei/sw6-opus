import { TRACKING_MAX, TRACKING_MAX_LENGTH, parseTrackingCodes, vecturaDetail, vecturaText } from '../../constants';

/**
 * 0.12 (N6a): „Versand fertig“ (groupFinish) bzw. bei Abholung „Abholbereit“ (groupPickupReady) für eine ganze
 * Sendungsgruppe. Versand: Sendungsnummern von Hand (mehrere oder keine, getrennt durch Zeilenumbruch, Leerzeichen
 * oder Komma) und Häkchen „Kunden benachrichtigen“ (Vorgabe an; die Mail schickt Vectura, auch ohne Nummer). Ohne
 * Vectura gibt es keine Meldung und keine Kundenmail – dann kein Häkchen, nur der Hinweis.
 * Lehnt Vectura ab (422 SHIPMENT_REPORT_FAILED), stehen Vecturas Gründe im Dialog; nichts wurde geändert.
 *
 * 0.13 (N6c): je Position ein Block mit
 * - Menge, die jetzt geht (1 bis groupQuantity, Vorgabe alles). Weniger = Teilsendung: der Rest kommt automatisch in
 *   eine neue Sendung (origin partial). Nur Positionen mit weniger als der ganzen Menge gehen als quantities mit.
 * - Prüfliste des Schritts an der Sammelstation (groupJob.checklist), bei jeder Teilsendung. Der Sollwert der Stückzahl
 *   folgt der eingegebenen Menge; bei Stückzahl je Motiv und Teilmenge gibt es keinen Sollwert („Teilmenge“), abgehakt
 *   wird trotzdem. Bei Pflicht-Prüfliste geht der Knopf erst, wenn alles abgehakt ist.
 * - 422 CHECKLIST_INCOMPLETE (missingSteps): Dialog bleibt offen, je Position rot, was noch fehlt.
 * „Abweichung“ in der Prüfliste emittiert deviate({ job, keys }) – der Aufrufer öffnet „Problem melden“.
 * Emits confirm({ trackingCodes, notifyCustomer, note, quantities?, checklists? }) bzw. bei Abholung
 * confirm({ note, quantities?, checklists? }); draftKey(job) ist der Schlüssel des Zwischenstands der Haken.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc(pickup ? 'ld-opus.shipping.finish.titlePickup' : 'ld-opus.shipping.finish.title', 0, { label: group.label })"
    :variant="hasChecklist ? 'large' : 'default'" @modal-close="$emit('close')">
    <p class="lu-finish__text">
        {{ $tc(pickup ? 'ld-opus.shipping.finish.textPickup' : 'ld-opus.shipping.finish.text', active.length, { n: active.length }) }}
    </p>

    <section
        v-for="job in active"
        :key="job.jobId"
        class="lu-shipment-modal__line"
        :class="{ 'is--missing': missingFor(job).length }"
        :aria-label="job.jobNumber"
    >
        <h3 class="lu-shipment-modal__line-title">
            <span>{{ job.jobNumber }} · {{ job.lineItemLabel }}</span>
            <span class="ldd-muted">{{ inGroupText(job) }}</span>
        </h3>

        <template v-if="groupQuantity(job) > 1">
            <mt-number-field
                :model-value="quantities[job.jobId]"
                number-type="int"
                :min="1"
                :max="groupQuantity(job)"
                :label="$tc('ld-opus.shipping.finish.quantity')"
                :help-text="$tc('ld-opus.shipping.finish.quantityHelp', 0, { max: groupQuantity(job) })"
                :error="quantityError(job) ? { detail: quantityError(job) } : null"
                :disabled="busy"
                @update:model-value="setQuantity(job, $event)"
            />
            <p v-if="isPartial(job)" class="ldd-muted lu-shipment-modal__hint lu-shipment-modal__partial">
                <mt-icon name="regular-boxes" size="12px" />
                {{ $tc(pickup ? 'ld-opus.shipping.finish.partialPickup' : 'ld-opus.shipping.finish.partial', 0, { n: quantities[job.jobId], rest: groupQuantity(job) - quantities[job.jobId] }) }}
            </p>
        </template>

        <template v-if="job.checklist">
            <h4 class="lu-finish__checklist-title">
                <mt-icon name="regular-check-square" size="16px" /> {{ $tc('ld-opus.checklist.title') }}
                <ldd-chip v-if="job.checklist.required" color="c1" :label="$tc('ld-opus.checklist.requiredChip')" :title="$tc('ld-opus.checklist.requiredHelp')" />
            </h4>
            <lu-checklist
                :model-value="checked[job.stepId] || []"
                :checklist="checklistFor(job)"
                :step-id="draftKey(job)"
                :disabled="busy"
                @update:model-value="setChecked(job, $event)"
                @deviate="$emit('deviate', { job, keys: $event })"
            />
            <p v-if="missingFor(job).length" class="lu-shipment-modal__missing">
                <mt-icon name="regular-times-circle" size="12px" />
                {{ $tc('ld-opus.shipping.finish.missing', 0, { items: missingFor(job).join(', ') }) }}
            </p>
        </template>
    </section>

    <template v-if="!pickup">
        <mt-textarea
            v-model="codesText"
            :label="$tc('ld-opus.shipping.finish.codes')"
            :help-text="$tc('ld-opus.shipping.finish.codesHelp')"
            :placeholder="$tc('ld-opus.shipping.finish.codesPlaceholder')"
            :error="codesError ? { detail: codesError } : null"
            :disabled="busy"
        />
        <p class="ldd-muted lu-shipment-modal__hint">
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
    <p v-else class="ldd-muted lu-shipment-modal__hint">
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

    <mt-banner v-if="error" variant="critical" :title="$tc(missingSteps.length ? 'ld-opus.shipping.finish.checklistTitle' : 'ld-opus.shipping.finish.failedTitle')">
        {{ error }}
        <ul v-if="vecturaErrors.length" class="lu-shipment-modal__errors">
            <li v-for="(e, index) in vecturaErrors" :key="index">
                {{ errorText(e) }} <code v-if="errorText(e) !== e.code" class="ldd-muted">{{ e.code }}</code>
                <small v-if="errorDetail(e)" class="lu-vectura-detail">{{ errorDetail(e) }}</small>
            </li>
        </ul>
    </mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button
            v-tooltip="{ message: blockedText, disabled: !blockedText }"
            variant="primary"
            size="small"
            :disabled="busy || !!codesError || !!blockedText"
            @click="submit"
        >
            <mt-icon :name="pickup ? 'regular-checkmark-s' : 'regular-truck'" size="14px" />
            {{ $tc(pickup ? 'ld-opus.shipping.pickupButton' : 'ld-opus.shipping.finishButton') }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'confirm', 'deviate'],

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
        /** 0.13: 422 CHECKLIST_INCOMPLETE: meta.missingSteps [{stepId, jobId, jobNumber, missing}] */
        missingSteps: { type: Array, default: () => [] },
    },

    data() {
        const quantities = {};
        this.group.jobs.forEach((job) => {
            quantities[job.jobId] = job.groupQuantity ?? job.quantity;
        });
        return { codesText: '', notifyCustomer: true, note: '', quantities, checked: {} };
    },

    computed: {
        active() {
            return this.group.jobs.filter((j) => j.jobStatus !== 'cancelled');
        },
        hasChecklist() {
            return this.active.some((j) => j.checklist);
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
        /** Grund, warum der Knopf nicht geht: Menge falsch oder Pflicht-Prüfliste nicht vollständig; null = geht */
        blockedText() {
            if (this.active.some((job) => this.quantityError(job))) {
                return this.$tc('ld-opus.shipping.finish.quantityBlocked');
            }
            const open = this.active.some((job) => job.checklist?.required
                && job.checklist.items.some((i) => !(this.checked[job.stepId] || []).includes(i.key)));
            return open ? this.$tc('ld-opus.checklist.finishBlocked') : null;
        },
    },

    methods: {
        /** Ablehnung von Vectura: unser Text je Code */
        errorText(error) {
            return vecturaText(this.$tc.bind(this), error, { withDetail: false });
        },

        /** R21-1: Grund im Klartext (detail, vom Kern aufgelöst) darunter – nur, wenn ihn die Meldung oben nicht schon nennt */
        errorDetail(error) {
            return vecturaDetail(this.$tc.bind(this), error, [this.error]);
        },

        groupQuantity(job) {
            return job.groupQuantity ?? job.quantity;
        },

        /** „500 Stück“ bzw. „200 von 500 Stück“ bei einem Rest */
        inGroupText(job) {
            const n = this.groupQuantity(job);
            return n === job.quantity
                ? this.$tc('ld-opus.shipping.job.quantity', n, { n })
                : this.$tc('ld-opus.shipping.job.quantityOf', n, { n, total: job.quantity });
        },

        setQuantity(job, value) {
            this.quantities = { ...this.quantities, [job.jobId]: value };
        },

        quantityError(job) {
            const value = this.quantities[job.jobId];
            const max = this.groupQuantity(job);
            if (!Number.isInteger(value) || value < 1 || value > max) {
                return this.$tc('ld-opus.shipping.finish.quantityInvalid', 0, { max });
            }
            return null;
        },

        isPartial(job) {
            return !this.quantityError(job) && this.quantities[job.jobId] < this.groupQuantity(job);
        },

        /** Haken je Teilsendung merken: Gruppe + Schritt (der Schritt bleibt bei einer Teilmenge derselbe) */
        draftKey(job) {
            return `${this.group.id}:${job.stepId}`;
        },

        setChecked(job, keys) {
            this.checked = { ...this.checked, [job.stepId]: keys };
        },

        /**
         * Prüfliste mit dem Sollwert dieser Teilsendung: Stückzahl = eingegebene Menge; Stückzahl je Motiv bei Teilmenge
         * ohne Sollwert („Teilmenge“). Ohne gültige Menge bleibt der Sollwert vom Server (groupQuantity).
         */
        checklistFor(job) {
            if (!this.isPartial(job)) {
                return job.checklist;
            }
            const n = this.quantities[job.jobId];
            return {
                ...job.checklist,
                items: job.checklist.items.map((item) => {
                    if (item.type !== 'quantity') {
                        return item;
                    }
                    if (item.motif) {
                        return { ...item, expected: null, expectedLabel: this.$tc('ld-opus.shipping.finish.partialLabel') };
                    }
                    return { ...item, expected: n, expectedLabel: this.$tc('ld-opus.shipping.finish.expectedPieces', n, { n }) };
                }),
            };
        },

        /** 422 CHECKLIST_INCOMPLETE: Bezeichnungen der Punkte, die für diese Position noch fehlen (abgehakte fallen weg) */
        missingFor(job) {
            const entry = this.missingSteps.find((m) => m.stepId === job.stepId);
            if (!entry) {
                return [];
            }
            const done = this.checked[job.stepId] || [];
            const items = job.checklist?.items || [];
            return entry.missing
                .filter((key) => !done.includes(key))
                .map((key) => items.find((i) => i.key === key)?.label || key);
        },

        submit() {
            const note = this.note.trim() || null;
            const quantities = this.active
                .filter((job) => this.isPartial(job))
                .map((job) => ({ jobId: job.jobId, quantity: this.quantities[job.jobId] }));
            const checklists = this.active
                .filter((job) => job.checklist)
                .map((job) => ({ stepId: job.stepId, checklist: [...(this.checked[job.stepId] || [])] }));
            const extra = {
                ...(quantities.length ? { quantities } : {}),
                ...(checklists.length ? { checklists } : {}),
            };
            if (this.pickup) {
                this.$emit('confirm', { note, ...extra });
                return;
            }
            this.$emit('confirm', { trackingCodes: this.codes, notifyCustomer: this.vectura ? this.notifyCustomer : false, note, ...extra });
        },
    },
};
