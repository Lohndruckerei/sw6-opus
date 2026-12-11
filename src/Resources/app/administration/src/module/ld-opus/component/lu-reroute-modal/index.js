import opusApi, { apiError } from '../../service/opus-api';

/** Grund-Codes (admin-job.schema.json#/$defs/rerouteReasonCode) in der Reihenfolge der Auswahl. */
export const REROUTE_REASONS = ['reprint', 'data_error', 'other_machine', 'packing_error', 'other'];

/** Darstellung der Schritte in der Vorschau (plannedStep.kind): nie nur Farbe, immer Wort. */
const KIND_DESIGN = { new_target: 'ok', new_follow_up: 'ok', reused_target: 'ok', skipped: 'off' };

/**
 * Dialog „Umleiten“ (Vertrag 0.8, README „Umleiten und Verschieben“) an der Station und in der Akte:
 * 1. Ziel wählen – jede aktive Station (0.8.1 GET stations/targets, auch für Mitarbeiter), nach Prozess gegliedert (ldd-picker)
 * 2. Grund-Code (Hilfetext mit Beispiel), Hinweis; bei „Sonstiges“ ist der Hinweis Pflicht
 * 3. Vorschau aus reroute-preview: neue, vorgeschlagene, wiederverwendete und übersprungene Schritte, Maschinenwahl der
 *    Folgeschritte; „Vorschlag übernehmen | keiner“ lädt die Vorschau neu
 * 4. Häkchen „Ich habe die Vorschau geprüft“, erst dann „Umleiten“ (reroute)
 * 0.11: Aus einer Abweichung der Prüfliste kommt er mit Vorschlag (presetStationId, presetReason reprint, Hinweis).
 *
 * Lädt die Akte selbst (expectedRevision, Status des Schritts), damit er von der Station (queueItem ohne revision)
 * und aus der Akte gleich arbeitet. 422 markiert die Felder; 409 reicht er als `conflict` an den Aufrufer weiter.
 */
export default {
    template: `
<sw-modal class="lu-modal" :class="lddDesignClass"
    class="lu-reroute"
    :title="$tc('ld-opus.reroute.title', 0, { number: jobNumber, station: fromName })"
    variant="large"
    @modal-close="$emit('close')"
>
    <mt-loader v-if="!job && loading" />

    <template v-if="job && step">
        <p class="ldd-muted">{{ $tc('ld-opus.reroute.text') }}</p>

        <div class="lu-reroute__field">
            <span class="lu-reroute__label">
                {{ $tc('ld-opus.reroute.target') }}
                <sw-help-text :text="$tc('ld-opus.reroute.targetHelp')" />
            </span>
            <ldd-picker
                v-if="targetItems.length"
                class="lu-reroute__picker"
                :items="targetItems"
                :active="toStationId"
                :placeholder="$tc('ld-opus.reroute.targetPlaceholder')"
                @select="selectTarget"
            />
            <p v-else class="ldd-muted">{{ $tc('ld-opus.reroute.noTargets') }}</p>
            <p v-if="errors.toStationId" class="lu-form__error">{{ errors.toStationId }}</p>
        </div>

        <mt-select
            v-model="reasonCode"
            :label="$tc('ld-opus.reroute.reason')"
            :help-text="$tc('ld-opus.reroute.reasonHelp')"
            :options="reasonOptions"
            :error="fieldError('reasonCode')"
        />
        <p v-if="reasonCode" class="ldd-muted lu-form__hint">{{ $tc('ld-opus.reroute.reasonHints.' + reasonCode) }}</p>

        <mt-textarea
            v-model="note"
            :label="$tc(reasonCode === 'other' ? 'ld-opus.reroute.noteRequired' : 'ld-opus.reroute.note')"
            :help-text="$tc('ld-opus.reroute.noteHelp')"
            :placeholder="$tc('ld-opus.reroute.notePlaceholder')"
            :maxlength="1000"
            :error="fieldError('note')"
        />

        <section v-if="toStationId" class="lu-reroute__preview" :aria-label="$tc('ld-opus.reroute.previewTitle')">
            <h3 class="lu-reroute__preview-title">
                <mt-icon name="regular-shuffle" size="14px" />
                {{ $tc('ld-opus.reroute.previewTitle') }}
                <ldd-chip v-if="plan" color="c1" :label="$tc('ld-opus.reroute.cases.' + plan.case)" :title="$tc('ld-opus.reroute.caseHelp.' + plan.case)" />
            </h3>
            <mt-loader v-if="previewLoading" size="24px" />
            <template v-else-if="plan">
                <p class="lu-reroute__info">{{ plan.info }}</p>
                <ol class="lu-reroute__steps">
                    <li class="lu-reroute__step is--from">
                        <ldd-status state="off" :label="$tc('ld-opus.reroute.kinds.from')" />
                        <strong>{{ fromName }}</strong>
                        <span class="ldd-muted">{{ $tc('ld-opus.reroute.fromHint') }}</span>
                    </li>
                    <li v-for="(entry, index) in plan.steps" :key="index" class="lu-reroute__step" :class="'is--' + entry.kind">
                        <span class="lu-reroute__pos">{{ entry.position }}</span>
                        <ldd-status :state="kindDesign(entry)" :label="$tc('ld-opus.reroute.kinds.' + entry.kind)" />
                        <strong>{{ entry.station ? entry.station.name : $tc('ld-opus.machine.none') }}</strong>
                        <span v-if="entry.process && (!entry.station || entry.process.label !== entry.station.name)" class="ldd-muted">{{ entry.process.label }}</span>
                        <lu-machine-choice v-if="entry.machine" class="lu-reroute__machine" :machine="entry.machine" />
                    </li>
                </ol>
                <p v-if="!plan.steps.length" class="ldd-muted">{{ $tc('ld-opus.reroute.noSteps') }}</p>

                <div v-if="offersFollowUp" class="ldd-filters lu-reroute__followup" role="group" :aria-label="$tc('ld-opus.reroute.followUp')">
                    <span class="lu-reroute__label">
                        {{ $tc('ld-opus.reroute.followUp') }}
                        <sw-help-text :text="$tc('ld-opus.reroute.followUpHelp')" />
                    </span>
                    <button type="button" class="ldd-filter" :class="{ 'is--active': followUp === 'recommended' }"
                        :aria-pressed="followUp === 'recommended' ? 'true' : 'false'" @click="setFollowUp('recommended')">
                        {{ $tc('ld-opus.reroute.followUpRecommended') }}
                    </button>
                    <button type="button" class="ldd-filter" :class="{ 'is--active': followUp === 'none' }"
                        :aria-pressed="followUp === 'none' ? 'true' : 'false'" @click="setFollowUp('none')">
                        {{ $tc('ld-opus.reroute.followUpNone') }}
                    </button>
                </div>
            </template>
            <p v-if="previewError" class="lu-form__error">{{ previewError }}</p>
        </section>

        <mt-banner v-if="step.status === 'in_progress'" variant="attention">{{ $tc('ld-opus.reroute.warnInProgress') }}</mt-banner>
        <mt-banner v-if="plan && plan.case === 'data_check'" variant="info">{{ $tc('ld-opus.reroute.infoDataCheck') }}</mt-banner>

        <mt-checkbox
            class="lu-reroute__confirm"
            :checked="confirmed"
            :disabled="!plan"
            :label="$tc('ld-opus.reroute.confirm')"
            :help-text="$tc('ld-opus.reroute.confirmHelp')"
            @update:checked="confirmed = $event"
        />
        <p v-if="error" class="lu-form__error">{{ error }}</p>
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" @click="submit">
            <mt-icon name="regular-shuffle" size="14px" />
            {{ $tc('ld-opus.reroute.button') }}
        </mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['close', 'done', 'conflict'],

    props: {
        jobId: { type: String, required: true },
        stepId: { type: String, required: true },
        /** für den Titel, bevor die Akte geladen ist */
        jobNumber: { type: String, default: '' },
        /** 0.11 (N9): Umleit-Vorschlag der Prüfliste – Ziel und Grund vorbelegt, beides bleibt änderbar */
        presetStationId: { type: String, default: null },
        presetReason: { type: String, default: null },
        presetNote: { type: String, default: null },
    },

    data() {
        return {
            job: null, loading: false, targets: [],
            toStationId: null, reasonCode: this.presetReason, note: this.presetNote || '', followUp: 'recommended',
            plan: null, previewLoading: false, previewError: null,
            confirmed: false, busy: false, error: null, errors: {},
        };
    },

    computed: {
        step() {
            return this.job?.steps.find((s) => s.id === this.stepId) || null;
        },
        fromName() {
            return this.step?.station?.name || this.step?.process?.label || '–';
        },
        /** Ziele außer der eigenen Station; die Liste kommt nach Prozess und Station sortiert (stations/targets). */
        targetItems() {
            return this.targets
                .filter((t) => t.active !== false && t.id !== this.step?.station?.id)
                .map((t) => ({
                    name: t.id,
                    label: t.name,
                    icon: t.icon || (t.dataCheck ? 'regular-search' : 'regular-cog'),
                    group: t.processId || '',
                    groupLabel: t.processLabel || '',
                }));
        },
        reasonOptions() {
            return REROUTE_REASONS.map((value) => ({ value, label: this.$tc(`ld-opus.reroute.reasons.${value}`) }));
        },
        /** „Vorschlag übernehmen | keiner“ nur, wenn es einen Vorschlag geben kann (Rücksprung, Datenprüfung). */
        offersFollowUp() {
            return !!this.plan && ['back', 'data_check'].includes(this.plan.case);
        },
        noteMissing() {
            return this.reasonCode === 'other' && !this.note.trim();
        },
        canSubmit() {
            return !this.busy && !!this.plan && !this.previewLoading && !!this.reasonCode && !this.noteMissing && this.confirmed;
        },
    },

    watch: {
        reasonCode() {
            this.errors = { ...this.errors, reasonCode: null };
        },
        note() {
            this.errors = { ...this.errors, note: null };
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.loading = true;
            try {
                const [job, targets] = await Promise.all([opusApi.job(this.jobId), opusApi.rerouteTargets()]);
                this.job = job;
                this.targets = targets.targets || [];
                if (this.presetStationId && this.targetItems.some((t) => t.name === this.presetStationId)) {
                    this.selectTarget(this.presetStationId);
                }
            } catch (error) {
                this.error = apiError(error).detail || this.$tc('ld-opus.errors.load');
            } finally {
                this.loading = false;
            }
        },

        kindDesign(entry) {
            return KIND_DESIGN[entry.kind] || 'off';
        },

        fieldError(field) {
            return this.errors[field] ? { detail: this.errors[field] } : null;
        },

        selectTarget(id) {
            if (!id || id === this.toStationId) {
                return;
            }
            this.toStationId = id;
            this.followUp = 'recommended';
            this.errors = { ...this.errors, toStationId: null };
            this.preview();
        },

        setFollowUp(value) {
            if (value !== this.followUp) {
                this.followUp = value;
                this.preview();
            }
        },

        /** Jede Änderung von Ziel oder Vorschlag lädt die Vorschau neu; das Häkchen muss danach neu gesetzt werden. */
        async preview() {
            this.confirmed = false;
            this.previewLoading = true;
            this.previewError = null;
            this.plan = null;
            try {
                this.plan = await opusApi.reroutePreview(this.stepId, this.toStationId, this.followUp);
            } catch (error) {
                const { status, meta, detail } = apiError(error);
                if (status === 409) {
                    this.previewLoading = false;
                    this.$emit('conflict', error);
                    return;
                }
                const messages = (meta?.errors || []);
                const target = messages.find((e) => e.path === 'toStationId');
                if (target) {
                    this.errors = { ...this.errors, toStationId: target.message };
                } else {
                    this.previewError = messages.map((e) => e.message).join(' ') || detail || this.$tc('ld-opus.errors.action');
                }
            } finally {
                this.previewLoading = false;
            }
        },

        /**
         * Nach dem Erfolg zuerst den eigenen Zustand zurücksetzen und dann `done` melden: Der Aufrufer entfernt den
         * Dialog sofort; danach darf er nichts mehr an sich ändern (sonst Vue-Fehler insertBefore beim Schließen).
         */
        async submit() {
            if (!this.canSubmit) {
                return;
            }
            this.busy = true;
            this.error = null;
            let job = null;
            try {
                job = await opusApi.reroute(this.stepId, {
                    expectedStatus: this.step.status,
                    expectedRevision: this.job.revision ?? 0,
                    toStationId: this.toStationId,
                    reasonCode: this.reasonCode,
                    note: this.note.trim() || null,
                    followUp: this.offersFollowUp ? this.followUp : 'none',
                });
            } catch (error) {
                this.busy = false;
                const { status, meta, detail, code } = apiError(error);
                if (code === 'DEMO') {
                    this.error = this.$tc('ld-opus.reroute.demo');
                } else if (status === 409) {
                    this.$emit('conflict', error);
                } else if (status === 422) {
                    const map = Object.fromEntries((meta?.errors || []).map((e) => [e.path.replace(/^\//, ''), e.message]));
                    this.errors = map;
                    this.error = Object.keys(map).some((k) => !['toStationId', 'reasonCode', 'note'].includes(k))
                        ? (meta?.errors || []).map((e) => e.message).join(' ')
                        : null;
                } else {
                    this.error = detail || this.$tc('ld-opus.errors.action');
                }
                return;
            }
            this.busy = false;
            this.$emit('done', { job, toStation: this.plan.toStation });
        },
    },
};
