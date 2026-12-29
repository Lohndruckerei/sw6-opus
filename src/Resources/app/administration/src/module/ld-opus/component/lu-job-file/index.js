import opusApi, { apiError } from '../../service/opus-api';
import { JOB_DESIGN, STEP_DESIGN, URGENCY_DESIGN, permittedActions } from '../../constants';
import { formatDate, formatDateTime } from '../../../../ld-admin-design/format';
import { moveReason, repeatLabel } from '../../format';
import { onMoved } from '../../../../ld-admin-design/move';
import { clearChecklistDraft } from '../lu-checklist';
import { moveProps } from '../../move';

const { Mixin } = Shopware;

/**
 * Job-Akte (GET job/{id}): Kopfkarte, Konfiguration der Position, Schritte mit Herkunft (Route/Regel/Hand),
 * Start/Fertig am aktuellen Schritt, Protokoll. Schritte von Hand ändern kommt mit Admin-API 0.2.
 * 0.7: je Schritt Prozess, Maschine (auch „ohne Maschine – bitte in RIP wählen“), Einstellungen mit Herkunft und die
 * automatische Maschinenwahl; der Planer wählt die Maschine eines wartenden Schritts von Hand (assignStation), danach
 * zeigt die Akte, was die Automatik gewählt hätte.
 * 0.8: Umleiten vom Schritt, an dem der Job ist (lu-reroute-modal); Kennzeichen „verlässt den geplanten Weg“ im Kopf,
 * „umgeleitet von …“ und „Vorschlag“ an den neuen Schritten, Ziel und Grund am Ausgangsschritt.
 * 0.9: Kennzeichen „wie Best.-Nr. …“ im Kopf und Karte „Wie Vorauftrag“ (lu-repeat-of) mit Link zur Akte des Vorauftrags.
 * 0.31: Oben, wo der Auftrag liegt und was jetzt geht, darunter der Produktionsweg (lu-route; ersetzt Maschine wählen, Überspringen,
 * Umordnen und Schritt hinzufügen). Einzelheiten je Schritt (Zeiten, Maschinenwahl, Prüfliste) stehen eingeklappt darunter.
 * 0.11: Prüfliste am Schritt (step.checklist) – vor dem „Fertig“ die Sollwerte, danach wer wann abgehakt hat;
 * Abweichung (check_failed) mit Umleit-Vorschlag. Abhaken im Fertig-Dialog wie an der Station.
 */
export default {
    template: `
<section class="lu-job-file">
    <mt-loader v-if="!job && isLoading" />

    <template v-if="job">
        <header class="ldd-header lu-job-file__header">
            <span class="ldd-header__icon"><mt-icon name="regular-printer" size="24px" /></span>
            <div class="ldd-header__main">
                <h1 class="ldd-header__title">
                    {{ job.jobNumber }}
                    <lu-job-kind-chip :kind="job.kind || null" :counter="job.counter || null" :job-number="job.jobNumber" />
                    <ldd-status :state="jobDesign" :label="$tc('ld-opus.jobStatus.' + job.status)" />
                    <ldd-status v-if="urgencyState" :state="urgencyState" :label="$tc('ld-opus.urgency.' + job.urgency)" />
                    <ldd-chip v-if="job.express" color="c2" icon="regular-exclamation-triangle" :label="$tc('ld-opus.job.express')" />
                    <ldd-chip v-if="job.offRoute" color="c3" icon="regular-shuffle" :label="$tc('ld-opus.reroute.offRoute')" :title="$tc('ld-opus.reroute.offRouteHelp')" />
                    <ldd-chip v-if="job.orderDeviation" color="c3" icon="regular-exclamation-triangle" :label="$tc('ld-opus.route.deviationChip')" :title="$tc('ld-opus.route.deviationHelp')" />
                    <ldd-chip v-if="job.repeatOf" color="c2" icon="regular-repeat" :label="repeatChip" :title="$tc('ld-opus.repeat.chipHelp')" />
                </h1>
                <p class="lu-job-file__label">
                    {{ job.lineItem.label }}
                </p>
                <p class="ldd-header__meta">
                    <lu-order-link :order="job.order" :line-item-id="job.lineItem.id || null" />
                    · {{ customerName }}
                    · {{ $tc('ld-opus.job.dueDate') }} {{ formatDate(job.dueDate, { weekday: true, year: false }) }}
                    <template v-if="job.currentStation"> · {{ $tc('ld-opus.station.nowAt', 0, { station: job.currentStation.name }) }}</template>
                    <span v-if="job.version" :title="$tc('ld-opus.job.versionHelp')"> · {{ $tc('ld-opus.job.version', 0, { n: job.version }) }}</span>
                </p>
                <p v-if="job.replacement" class="lu-replacement-line">
                    <mt-icon :name="job.replacement.source === 'complaint' ? 'regular-exclamation-circle' : 'regular-repeat'" size="12px" />
                    <span>
                        {{ job.replacement.summary }}
                        <template v-if="job.replacement.originalJob">
                            ·
                            <a href="#" @click.prevent="openRepeatJob(job.replacement.originalJob.jobId)">
                                {{ $tc('ld-opus.replacement.openOriginal', 0, { number: job.replacement.originalJob.jobNumber }) }}</a>
                            <template v-if="job.replacement.originalJob.status === 'cancelled'"> ({{ $tc('ld-opus.jobStatus.cancelled') }})</template>
                        </template>
                        <template v-if="job.replacement.complaint && job.replacement.complaint.complaintNumber">
                            · {{ $tc('ld-opus.replacement.complaintNumber', 0, { number: job.replacement.complaint.complaintNumber }) }}
                        </template>
                        · {{ job.replacement.requestedBy?.name || '–' }}, {{ formatDateTime(job.replacement.requestedAt, { short: true }) }}
                    </span>
                </p>
                <p v-if="job.offRoute" class="lu-job-file__offroute">
                    <mt-icon name="regular-shuffle" size="12px" />
                    <span>
                        {{ $tc('ld-opus.reroute.offRouteLast', job.offRoute.count, {
                            n: job.offRoute.count,
                            from: job.offRoute.lastFromStationName,
                            to: job.offRoute.lastToStationName,
                        }) }}<template v-if="moveReason(job.offRoute.lastReason)"> – {{ moveReason(job.offRoute.lastReason) }}</template>
                        · {{ job.offRoute.lastBy?.name || '–' }}, {{ formatDateTime(job.offRoute.lastAt, { short: true }) }}
                    </span>
                </p>
            </div>
            <div class="ldd-header__chips lu-job-file__header-actions">
                <!-- Ü1 (DESIGN 7.15): derselbe Auftrag in Ordo, Proba, Versand; Opus selbst erscheint nicht -->
                <ldd-workplace-jump
                    :order-id="job.order.id || null"
                    :order-number="job.order.orderNumber || null"
                    :line-item-id="job.lineItem.id || null"
                    :position-number="job.lineItem.position || null"
                />
                <mt-button
                    v-if="rights.canPlan && job.status !== 'cancelled'"
                    v-tooltip="{ message: $tc('ld-opus.replacement.notAllowed'), disabled: jobActions.includes('replacement') }"
                    variant="secondary"
                    size="small"
                    :disabled="busy || !jobActions.includes('replacement')"
                    @click="replacing = true"
                >
                    <mt-icon name="regular-repeat" size="14px" /> {{ $tc('ld-opus.replacement.open') }}
                </mt-button>
            </div>
        </header>

        <mt-banner
            v-if="cancelWarning"
            class="lu-job-file__banner"
            variant="attention"
            :title="$tc('ld-opus.replacement.cancelRequestedTitle')"
        >
            {{ cancelWarning }}
            <template v-if="job.replacement.cancelRequested.at"> · {{ formatDateTime(job.replacement.cancelRequested.at, { short: true }) }}</template>
            <br>{{ $tc('ld-opus.replacement.cancelRequestedHint') }}
        </mt-banner>

        <mt-banner v-if="job.replacement && job.replacement.originalRouteChanged && job.replacement.originalJob" class="lu-job-file__banner" variant="info">
            {{ $tc('ld-opus.replacement.originalRouteChanged', 0, { number: job.replacement.originalJob.jobNumber }) }}
            <a href="#" @click.prevent="openRepeatJob(job.replacement.originalJob.jobId)">{{ $tc('ld-opus.replacement.openOriginal', 0, { number: job.replacement.originalJob.jobNumber }) }}</a>
        </mt-banner>

        <!-- über den Karten in ganzer Breite: der nächste Handgriff ist ohne Scrollen zu sehen (Gesamttest G5, G3) -->
        <div v-if="current || job.moveIn || job.moveOut" class="lu-job-file__now">
            <ldd-move-note v-if="job.moveIn" :move-in="job.moveIn" @changed="load" />
            <lu-move-out :move-out="job.moveOut || null" />
            <div v-if="current" class="lu-job-file__current">
                <p class="lu-job-file__here">
                    <span class="ldd-muted">{{ $tc('ld-opus.route.here') }}</span> <strong>{{ stepName(current) }}</strong>
                    <ldd-status :state="stepDesign(current)" :label="stepLabel(current)" />
                </p>
                <p v-if="current.status === 'blocked'" class="lu-job-file__blocked">
                    <mt-icon name="regular-ban" size="12px" /> <span>{{ current.blockReason || $tc('ld-opus.station.blockedNoReason') }}</span>
                </p>
                <ldd-station-actions v-if="currentActions.length || move || (rights.canWork && job.moveButton)" :actions="currentActions" :move="move" :move-button="job.moveButton || null" :return-button="job.returnButton || null" :move-in="job.moveIn || null" :busy="busy" @action="onAction" />
            </div>
        </div>

        <div class="lu-job-file__grid">
            <div class="lu-job-file__main">
            <mt-card :title="$tc('ld-opus.route.title')" position-identifier="lu-job-file-route">
                <lu-route
                    ref="route"
                    :job-id="job.id"
                    :revision="job.revision || 0"
                    :can-edit="luCanEdit"
                    :can-forward="canRelease"
                    :busy="busy"
                    @loaded="routeLevel = $event"
                    @next="routeNext = $event"
                    @saved="routeSaved"
                    @forward="forward"
                />
                <details class="lu-job-file__details">
                    <summary>{{ $tc('ld-opus.route.details') }}</summary>
                <ol class="lu-job-file__steps">
                    <li
                        v-for="step in job.steps"
                        :key="step.id"
                        class="lu-job-file__step"
                        :class="{ 'is--current': step.id === job.currentStepId, 'is--off': step.status === 'skipped' }"
                    >
                        <span class="lu-job-file__pos">{{ step.position }}</span>
                        <div class="lu-job-file__step-main">
                            <div class="lu-job-file__step-head">
                                <strong v-if="step.station">{{ step.station.name }}</strong>
                                <strong v-else class="lu-job-file__nomachine">{{ $tc('ld-opus.machine.none') }}</strong>
                                <span v-if="step.process && step.process.label !== (step.station && step.station.name)" class="ldd-muted">{{ step.process.label }}</span>
                                <ldd-status :state="stepDesign(step)" :label="stepLabel(step)" />
                                <ldd-chip v-if="isManualMachine(step)" color="c4" icon="regular-user" :label="$tc('ld-opus.machine.manualChip')" />
                                <ldd-chip
                                    v-if="step.origin.type === 'reroute'"
                                    color="c3"
                                    icon="regular-shuffle"
                                    :label="$tc('ld-opus.reroute.originFrom', 0, { station: rerouteFromName(step) })"
                                    :title="$tc('ld-opus.job.origin.reroute')"
                                />
                                <ldd-chip
                                    v-if="step.origin.type === 'reroute' && step.origin.followUp"
                                    color="c4"
                                    icon="regular-lightbulb"
                                    :label="$tc('ld-opus.reroute.originFollowUp')"
                                    :title="$tc('ld-opus.reroute.originFollowUpHelp')"
                                />
                                <ldd-chip
                                    v-else-if="step.origin.type !== 'route' && step.origin.type !== 'reroute'"
                                    color="c1"
                                    :icon="step.origin.type === 'rule' ? 'regular-sliders-v' : 'regular-user'"
                                    :label="step.origin.type === 'rule' ? step.origin.ruleName : $tc('ld-opus.job.originManual')"
                                    :title="$tc('ld-opus.job.origin.' + step.origin.type)"
                                />
                            </div>
                            <div class="ldd-muted lu-job-file__step-times">
                                <template v-if="step.startedAt">{{ $tc('ld-opus.station.startedBy', 0, { name: step.startedBy?.name || '–', time: formatDateTime(step.startedAt, { short: true }) }) }}</template>
                                <template v-if="step.finishedAt"> · {{ $tc('ld-opus.station.finishedBy', 0, { name: step.finishedBy?.name || '–', time: formatDateTime(step.finishedAt, { short: true }) }) }}</template>
                                <template v-if="!step.startedAt && step.waitingSince && ['waiting', 'blocked'].includes(step.status)">{{ $tc('ld-opus.job.readySince', 0, { time: formatDateTime(step.waitingSince, { short: true }) }) }}</template>
                            </div>
                            <p v-if="step.status === 'blocked'" class="lu-job-file__blocked">
                                <mt-icon name="regular-ban" size="12px" />
                                <span>
                                    {{ step.blockReason || $tc('ld-opus.station.blockedNoReason') }}
                                    <template v-if="step.blockedBy"> · {{ step.blockedBy.name }}, {{ formatDateTime(step.blockedAt, { short: true }) }}</template>
                                    <template v-if="step.blockReasonCode === 'exchange'"><br>{{ $tc('ld-opus.problem.exchangeHint') }}</template>
                                    <template v-if="step.blockReasonCode === 'data_missing'"><br>{{ $tc('ld-opus.problem.dataMissingHint') }}</template>
                                </span>
                            </p>
                            <p v-if="step.reroute" class="lu-job-file__rerouted">
                                <mt-icon name="regular-shuffle" size="12px" />
                                <span>
                                    {{ $tc('ld-opus.reroute.stepRerouted', 0, { station: step.reroute.toStation.name }) }}<template v-if="moveReason(step.reroute.reason)">: {{ moveReason(step.reroute.reason) }}</template>
                                    · {{ step.reroute.by?.name || '–' }}, {{ formatDateTime(step.reroute.at, { short: true }) }}
                                </span>
                            </p>
                            <p v-else-if="step.status === 'skipped' && step.skipReason" class="lu-job-file__note">
                                {{ $tc('ld-opus.job.skipReason', 0, { reason: step.skipReason }) }}
                            </p>
                            <p v-if="step.note" class="lu-job-file__note">{{ step.note }}</p>
                            <p v-if="!step.station && step.status === 'waiting'" class="lu-job-file__blocked">
                                <mt-icon name="regular-exclamation-triangle" size="12px" />
                                <span>{{ $tc('ld-opus.machine.missing') }}</span>
                            </p>
                            <lu-machine-choice
                                v-if="(step.settings && step.settings.length) || step.machine"
                                :settings="step.settings || []"
                                :machine="step.machine || null"
                                :manual="isManualMachine(step)"
                            />
                            <details v-if="step.checklist && step.checklist.items.length" class="lu-job-file__checklist"
                                :open="step.checklist.items.some((i) => i.ok === false) || ['in_progress', 'waiting', 'blocked'].includes(step.status) && step.ready">
                                <summary>
                                    <mt-icon name="regular-check-square" size="12px" />
                                    {{ $tc('ld-opus.checklist.title') }}
                                    <ldd-status :state="checklistState(step)" :label="checklistSummary(step)" />
                                </summary>
                                <lu-checklist mode="result" :checklist="step.checklist" :can-reroute="actions(step).includes('reroute')"
                                    @reroute="rerouteFromHint(step, $event)" />
                            </details>
                        </div>
                    </li>
                </ol>
                </details>
            </mt-card>
            </div>

            <div class="lu-job-file__side">
                <mt-card :title="$tc('ld-opus.ticket.title')" position-identifier="lu-job-file-ticket">
                    <p v-if="job.ticket" class="ldd-muted">
                        {{ $tc('ld-opus.ticket.last', 0, { number: job.ticket.documentNumber || '–', time: formatDateTime(job.ticket.createdAt, { short: true }) }) }}
                        <template v-if="job.ticket.createdBy"> · {{ job.ticket.createdBy.name }}</template>
                    </p>
                    <p v-else class="ldd-muted">{{ $tc('ld-opus.ticket.none') }}</p>
                    <mt-banner v-if="job.ticket && job.ticket.outdated" variant="attention">{{ $tc('ld-opus.ticket.outdated') }}</mt-banner>
                    <mt-banner v-if="job.ticket && !job.ticket.qr" variant="attention">{{ $tc('ld-opus.ticket.noQr') }}</mt-banner>
                    <div class="lu-job-file__actions">
                        <mt-button v-if="rights.canWork && job.ticket && job.ticket.jobSheet" variant="secondary" size="small" @click="openDocument(job.ticket.jobSheet)">
                            <mt-icon name="regular-external-link" size="14px" /> {{ $tc('ld-opus.ticket.openSheet') }}
                        </mt-button>
                        <mt-button variant="secondary" size="small" aria-haspopup="dialog" @click="ticketOpen = true">
                            <mt-icon name="regular-file-text" size="14px" /> {{ $tc('ld-opus.ticket.title') }}
                        </mt-button>
                    </div>
                </mt-card>

                <!-- Welle 5 (DESIGN.md 7.31): Zusatzinfos eingeklappt in fester Reihenfolge; offen vorgegeben nur
                     „Auftrag & Positionen“ (die Daten, nach denen produziert wird) -->
                <ldd-sections>
                    <ldd-section kind="order" name="opus-akte" :title="$tc('ld-opus.job.configurationTitle')" :summary="configSummary" default-open>
                        <lu-configuration :job="job" />
                    </ldd-section>
                    <ldd-section v-if="job.gang" name="opus-akte" :title="$tc('ld-opus.gang.cardTitle')" icon="regular-layer-group">
                        <lu-gang-card :gang="job.gang" :job-id="job.id" :can-work="rights.canWork" @changed="load" @open-job="openRepeatJob" />
                    </ldd-section>
                    <ldd-section v-if="job.repeatOf" name="opus-akte" :title="$tc('ld-opus.repeat.title')" icon="regular-repeat">
                        <lu-repeat-of :repeat-of="job.repeatOf" @open-job="openRepeatJob" />
                    </ldd-section>
                    <ldd-section kind="log" name="opus-akte" :count="job.logTotal ?? logEntries.length">
                        <ldd-timeline :entries="timeline" :limit="5" group-by-day />
                        <div v-if="logCursor" class="lu-job-file__more">
                            <mt-button variant="secondary" size="small" :is-loading="logLoading" :disabled="logLoading" @click="loadMoreLog">
                                {{ $tc('ld-opus.job.logMore', logRemaining, { n: logRemaining }) }}
                            </mt-button>
                            <sw-help-text :text="$tc('ld-opus.job.logMoreHelp')" />
                        </div>
                    </ldd-section>
                </ldd-sections>
            </div>
        </div>
    </template>

    <mt-empty-state
        v-if="!job && !isLoading"
        :headline="$tc('ld-opus.job.notFoundTitle')"
        :description="$tc('ld-opus.job.notFoundText')"
        icon="regular-search"
    />

    <!-- sw-modal hängt sein Element an body an. Darum sitzt v-if je Dialog auf einem eigenen div: Vue entfernt beim
         Schließen das div (sw-modal räumt sich selbst weg) und setzt den Platzhalter nicht neben das verschobene
         Element in body – sonst stimmen die Anker nicht mehr (insertBefore-Fehler, doppelte Karten). -->
    <div class="lu-job-file__modals">
    <div v-if="finishing">
        <lu-finish-modal
            :job-number="job.jobNumber"
            :station-name="stepName(finishing)"
            :next-station="nextOf(finishing)"
            :busy="busy"
            :checklist="finishing.checklist || null"
            :step-id="finishing.id"
            :error="modalError"
            :quick-check="shippingStationIds.includes(finishing.station?.id)"
            @close="finishing = null; modalError = null"
            @confirm="finish"
            @deviate="deviate"
        />
    </div>

    <div v-if="changed || ticketOpen">
        <lu-ticket-modal
            :job-id="job.id"
            :job-number="job.jobNumber"
            :step-id="changed ? changed.stepId : null"
            :version="job.revision || null"
            :outdated="!!(job.ticket && job.ticket.outdated)"
            :can-print="jobActions.includes('ticket')"
            :changed-job="changed ? changed.job : null"
            :action="changed ? changed.action : 'start'"
            @close="changed = null; ticketOpen = false"
            @retry="retryChanged"
            @printed="load"
        />
    </div>

    <div v-if="blocking">
        <lu-problem-modal
            :job-number="job.jobNumber"
            :station-name="stepName(blocking)"
            :busy="busy"
            :error="modalError"
            :checklist="blocking.checklist || null"
            :preset-keys="presetKeys"
            @close="blocking = null; modalError = null; presetKeys = null"
            @confirm="block"
        />
    </div>

    <div v-if="unblocking">
        <lu-note-modal
            :title="$tc('ld-opus.unblock.title', 0, { number: job.jobNumber, station: stepName(unblocking) })"
            :text="unblocking.blockReason ? $tc('ld-opus.unblock.textReason', 0, { reason: unblocking.blockReason }) : $tc('ld-opus.unblock.text')"
            :label="$tc('ld-opus.unblock.note')"
            :help="$tc('ld-opus.unblock.noteHelp')"
            :placeholder="$tc('ld-opus.unblock.notePlaceholder')"
            :button="$tc('ld-opus.unblock.button')"
            :busy="busy"
            @close="unblocking = null"
            @confirm="unblock"
        />
    </div>

    <div v-if="rerouting">
        <lu-reroute-modal
            :job-id="job.id"
            :step-id="rerouting.id"
            :job-number="job.jobNumber"
            :preset-station-id="reroutePreset ? reroutePreset.stationId : null"
            :preset-reason="reroutePreset ? reroutePreset.reason : null"
            :preset-note="reroutePreset ? reroutePreset.note : null"
            @close="rerouting = null; reroutePreset = null"
            @done="rerouted"
            @conflict="rerouteConflict"
        />
    </div>

    <div v-if="replacing">
        <lu-replacement-modal
            :job="job"
            :busy="busy"
            :error="modalError"
            :errors="replacementErrors"
            @close="replacing = false; modalError = null; replacementErrors = {}"
            @confirm="createReplacement"
        />
    </div>

    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lu-edit')],

    emits: ['loaded'],

    props: {
        jobId: { type: String, required: true },
        canWork: { type: Boolean, default: false },
        canPlan: { type: Boolean, default: false },
        /** Testtag 15.12. (A9): Stationen mit Code shipping (Verpackung) – dort Prüfliste ohne Einzel-Haken */
        shippingStationIds: { type: Array, default: () => [] },
        /** Stationen, die den Weg freigeben (geltende Stufe full, z. B. RIP): dort ist „Weg bestätigen“ der Hauptknopf, sonst „Start“ */
        releaseStationIds: { type: Array, default: () => [] },
    },

    data() {
        return {
            /** 0.32: abgelehnte Aktion, weil die Konfiguration inzwischen anders ist { stepId, job, action } */
            changed: null,
            ticketOpen: false,
            job: null, isLoading: false, busy: false, finishing: null,
            blocking: null, unblocking: null,
            modalError: null, rerouting: null,
            // 0.31: Stufe des Benutzers an diesem Weg (lu-route) und die nächste Station für „Weg bestätigen und weiter an …“
            routeLevel: 'view', routeNext: '',
            presetKeys: null, reroutePreset: null, replacing: false, replacementErrors: {},
            // 0.16: nachgeladene ältere Protokolleinträge und Marke der nächsten Seite
            olderLog: [], logCursor: null, logLoading: false,
        };
    },

    computed: {
        repeatChip() {
            return repeatLabel(this.job.repeatOf, this.$tc.bind(this));
        },
        jobDesign() {
            return JOB_DESIGN[this.job.status] || 'off';
        },
        urgencyState() {
            return URGENCY_DESIGN[this.job.urgency] || null;
        },
        customerName() {
            return this.job.customer.company ? `${this.job.customer.company} (${this.job.customer.name})` : this.job.customer.name;
        },
        /** 0.16: Protokoll der Akte plus nachgeladene Seiten, unten angehängt (neueste zuerst). */
        /** Welle 5: Protokoll für ldd-timeline (Text = was geschah · Station, Grund als Zitat). */
        timeline() {
            return this.logEntries.map((entry, index) => ({
                key: index,
                at: entry.createdAt,
                who: entry.actor?.name || '',
                text: entry.stationName ? `${this.logLabel(entry)} · ${entry.stationName}` : this.logLabel(entry),
                reason: entry.reason || null,
                state: /blocked|cancel/.test(entry.action || '') ? 'warn' : (/finished/.test(entry.action || '') ? 'ok' : 'info'),
            }));
        },
        /** Zugeklappt sichtbar: Material · Format · Menge */
        configSummary() {
            const rows = Object.fromEntries((this.job?.configuration || []).map((row) => [row.key, row]));
            return [
                rows.material?.value,
                rows.format?.value,
                rows.quantity ? `${rows.quantity.label} ${rows.quantity.value}` : null,
            ].filter(Boolean).join(' · ');
        },
        logEntries() {
            return [...(this.job?.log || []), ...this.olderLog];
        },
        logRemaining() {
            const total = this.job?.logTotal ?? this.logEntries.length;
            return Math.max(total - this.logEntries.length, 0);
        },
        rights() {
            // „Nur ansehen“ (lu-edit): ohne Bearbeiten keine Aktionen, auch wenn die Rechte sie erlauben würden
            return { canWork: this.canWork && this.luCanEdit, canPlan: this.canPlan && this.luCanEdit };
        },
        jobActions() {
            return permittedActions(this.job?.allowedActions, this.rights);
        },
        /** Der Schritt, an dem der Auftrag liegt. */
        current() {
            return this.job.steps.find((s) => s.id === this.job.currentStepId) || null;
        },
        canForward() {
            return !!this.current && this.actions(this.current).includes('finish');
        },
        /** Hier wird der Weg freigegeben: Bestätigen statt „Start“ und „Fertig“ als Hauptknopf. */
        canRelease() {
            return this.canForward && this.routeLevel === 'full' && this.releaseStationIds.includes(this.current.station?.id);
        },
        currentActions() {
            const has = (key) => this.actions(this.current).includes(key);
            const list = [];
            if (this.canRelease) {
                list.push({
                    key: 'confirm', icon: 'regular-long-arrow-right', main: true,
                    label: this.routeNext ? this.$tc('ldd-design.route.confirmNext', 0, { station: this.routeNext }) : this.$tc('ldd-design.route.confirm'),
                });
            }
            if (has('start')) {
                list.push({ key: 'start', label: this.$tc('ld-opus.actions.start'), icon: 'regular-play', main: !this.canRelease, reason: false });
            }
            if (has('finish') && !this.canRelease) {
                list.push({ key: 'finish', label: this.$tc('ld-opus.actions.finish'), icon: 'regular-checkmark-s', main: !has('start') });
            }
            if (has('unblock')) {
                list.push({ key: 'unblock', label: this.$tc('ld-opus.actions.unblock'), icon: 'regular-play', main: true });
            }
            if (has('block')) {
                list.push({ key: 'problem', reason: false });
            }
            if (has('reroute') && !this.move && !this.job.moveButton) {
                list.push({ key: 'reroute', label: this.$tc('ld-opus.actions.reroute'), icon: 'regular-arrows', reason: false });
            }
            return list;
        },
        move() {
            return moveProps(this.job.ordoPositionId, this.job, this.rights.canWork, !!this.current);
        },
        /** 0.14: Ordo hat den Ersatz zurückgenommen, der Job lief aber schon (result warning) */
        cancelWarning() {
            const cancel = this.job?.replacement?.cancelRequested;
            if (!cancel || cancel.result !== 'warning') {
                return null;
            }
            return cancel.warning || this.$tc('ld-opus.replacement.cancelRequestedText', 0, { reason: cancel.reason || '–' });
        },
    },

    watch: {
        jobId() {
            this.load();
        },
    },

    created() {
        this.load();
        // auch nach „Rückgängig“ und „Zurückgeben“, dafür gibt es kein Ereignis an der Komponente
        this.offMoved = onMoved(() => this.load());
    },

    beforeUnmount() {
        this.offMoved();
    },

    methods: {
        formatDate,
        moveReason,
        formatDateTime,

        async load() {
            this.isLoading = true;
            try {
                this.setJob(await opusApi.job(this.jobId));
            } catch (error) {
                this.job = null;
                const { status, detail } = apiError(error);
                if (status !== 404) {
                    this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.load') });
                }
            } finally {
                this.isLoading = false;
            }
        },

        setJob(job) {
            this.job = job;
            // Neu geladene Akte: Protokoll beginnt wieder mit den neuesten Einträgen (Vertrag 0.16); vor 0.16 ohne Marke
            this.olderLog = [];
            this.logCursor = job?.logCursor || null;
            this.$emit('loaded', job);
        },

        async loadMoreLog() {
            this.logLoading = true;
            try {
                const page = await opusApi.jobLog(this.job.id, this.logCursor);
                this.olderLog = [...this.olderLog, ...page.items];
                this.logCursor = page.nextCursor;
                this.job = { ...this.job, logTotal: page.total };
            } catch (error) {
                const { detail } = apiError(error);
                this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.logLoading = false;
            }
        },

        actions(step) {
            return permittedActions(step.allowedActions, this.rights);
        },

        /** Station oder – ohne Maschine – der Prozess, für Titel und Meldungen. */
        stepName(step) {
            return step.station?.name || step.process?.label || this.$tc('ld-opus.machine.noneShort');
        },

        /** Maschine weicht von der automatischen Wahl beim Anlegen ab (von Hand gewählt bzw. geändert). */
        isManualMachine(step) {
            if (!step.machine || !step.station) {
                return false;
            }
            const chosen = step.machine.candidates.find((c) => c.result === 'chosen');
            return chosen?.station.id !== step.station.id;
        },

        /** 0.8: Station des Ausgangsschritts eines umgeleiteten Schritts („umgeleitet von Laminieren“). */
        rerouteFromName(step) {
            const from = this.job.steps.find((s) => s.id === step.origin.fromStepId);
            return from ? this.stepName(from) : '–';
        },

        async rerouted({ job, toStation }) {
            this.rerouting = null;
            await this.$nextTick();
            this.setJob(job);
            this.createNotificationSuccess({ message: this.$tc('ld-opus.notify.rerouted', 0, { number: job.jobNumber, station: toStation?.name || '–' }) });
        },

        async rerouteConflict(error) {
            this.rerouting = null;
            await this.$nextTick();
            this.handleError(error);
        },

        async run(action, done) {
            this.busy = true;
            try {
                this.setJob(await action());
                if (done) {
                    done();
                }
                return true;
            } catch (error) {
                const { status } = apiError(error);
                if (status === 422) {
                    return error;
                }
                if (this.configurationChanged(error, 'start')) {
                    return false;
                }
                this.handleError(error);
                return false;
            } finally {
                this.busy = false;
            }
        },

        async block({ reasonCode, note, checkKeys, rerouteHint }) {
            const step = this.blocking;
            const result = await this.run(() => opusApi.block(step.id, step.status, reasonCode, note, checkKeys));
            if (result === true) {
                this.blocking = null;
                this.presetKeys = null;
                this.createNotificationWarning({ message: this.$tc('ld-opus.notify.blocked', 0, { number: this.job.jobNumber, station: this.stepName(step) }) });
                if (checkKeys) {
                    clearChecklistDraft(step.id);
                }
                const fresh = this.job.steps.find((s) => s.id === step.id);
                if (rerouteHint?.station && fresh && this.actions(fresh).includes('reroute')) {
                    await this.$nextTick();
                    this.rerouteFromHint(fresh, rerouteHint, note);
                }
            } else if (result) {
                const { meta, detail } = apiError(result);
                this.modalError = (meta?.errors || []).map((e) => e.message).join(' ') || detail;
            } else {
                this.blocking = null;
            }
        },

        async unblock(note) {
            const step = this.unblocking;
            this.unblocking = null;
            if (await this.run(() => opusApi.unblock(step.id, note)) === true) {
                this.createNotificationSuccess({ message: this.$tc('ld-opus.notify.unblocked', 0, { number: this.job.jobNumber, station: this.stepName(step) }) });
            }
        },

        async openDocument(document) {
            try {
                if (!(await opusApi.openDocument(document.documentId, document.deepLinkCode))) {
                    this.createNotificationInfo({ message: this.$tc('ld-opus.ticket.demo') });
                }
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.ticket.openFailed') });
            }
        },

        stepDesign(step) {
            if (step.status === 'waiting' && step.ready) {
                return 'warn';
            }
            return STEP_DESIGN[step.status] || 'off';
        },

        stepLabel(step) {
            if (step.status === 'waiting') {
                return this.$tc(step.ready ? 'ld-opus.stepStatus.ready' : 'ld-opus.stepStatus.waiting');
            }
            return this.$tc(`ld-opus.stepStatus.${step.status}`);
        },

        /** 0.9: Akte des Vorauftrags öffnen (gleiche Station im Pfad, sonst „-“ wie bei der Suche). */
        /** 0.14: „Ersatz produzieren“ – neuer Job derselben Position; danach in dessen Akte wechseln. */
        async createReplacement(request) {
            this.busy = true;
            this.modalError = null;
            this.replacementErrors = {};
            try {
                const created = await opusApi.replacement(this.job.id, { ...request, expectedRevision: this.job.revision });
                this.replacing = false;
                this.createNotificationSuccess({
                    message: this.$tc('ld-opus.notify.replacementCreated', 0, { number: created.jobNumber, original: this.job.jobNumber }),
                });
                this.openRepeatJob(created.id);
            } catch (error) {
                const { status, code, detail, meta } = apiError(error);
                if (status === 422 && meta?.errors?.length) {
                    this.replacementErrors = Object.fromEntries(meta.errors.map((e) => [e.path, e.message]));
                }
                this.modalError = detail || this.$tc('ld-opus.errors.action');
                if (code === 'OPUS__JOB_CHANGED' || code === 'OPUS__REPLACEMENT_NOT_ALLOWED') {
                    this.load();
                }
            } finally {
                this.busy = false;
            }
        },

        openRepeatJob(jobId) {
            this.$router.push({ name: 'ld.opus.job', params: { stationId: this.$route.params.stationId || '-', jobId } });
        },

        logLabel(entry) {
            const key = `ld-opus.log.${entry.action}`;
            const text = this.$tc(key);
            return text === key ? entry.action : text;
        },

        nextOf(step) {
            const index = this.job.steps.findIndex((s) => s.id === step.id);
            return this.job.steps.slice(index + 1).find((s) => s.status !== 'skipped')?.station || null;
        },

        async onAction({ key }) {
            const step = this.current;
            if (key === 'confirm') {
                await this.$refs.route?.confirm();
            } else if (key === 'start') {
                const result = await this.run(() => opusApi.start(step.id, step.status, step.configurationVersion));
                if (result && result !== true) {
                    this.createNotificationError({ message: apiError(result).detail || this.$tc('ld-opus.errors.action') });
                }
            } else if (key === 'finish') {
                this.finishing = step;
            } else if (key === 'unblock') {
                this.unblocking = step;
            } else if (key === 'problem') {
                this.blocking = step;
            } else if (key === 'reroute') {
                this.rerouting = step;
            }
        },

        /** 0.32: Die Akte zeigte einen alten Stand: neue Werte zeigen statt still starten. */
        configurationChanged(error, action) {
            const { code, meta } = apiError(error);
            if (code !== 'OPUS__CONFIGURATION_CHANGED' || !meta?.job) {
                return false;
            }
            this.setJob(meta.job);
            this.changed = { stepId: meta.stepId, job: meta.job, action };
            return true;
        },

        async retryChanged(step) {
            const { action } = this.changed;
            this.changed = null;
            await this.$nextTick();
            if (action === 'start') {
                await this.onAction({ key: 'start' });
            } else if (step.checklist && step.checklist.items.length) {
                this.finishing = step;
            } else {
                await this.finish(null, null, step);
            }
        },

        /** „Weg bestätigen und weiter an …“: ohne Prüfliste sofort fertig, sonst fragt der Fertig-Dialog die Punkte ab. */
        forward() {
            const step = this.current;
            if (!step || !this.actions(step).includes('finish')) {
                return;
            }
            if (step.checklist && step.checklist.items.length) {
                this.finishing = step;
            } else {
                this.finish(null, null, step);
            }
        },

        async routeSaved({ forward }) {
            await this.load();
            if (forward) {
                this.forward();
            }
        },

        async finish(note, checklist, step = this.finishing) {
            this.busy = true;
            try {
                this.setJob(await opusApi.finish(step.id, step.status, note, checklist, step.configurationVersion));
                clearChecklistDraft(step.id);
                this.finishing = null;
                const next = this.nextOf(step);
                this.createNotificationSuccess({
                    message: next
                        ? this.$tc('ld-opus.notify.finishedNext', 0, { number: this.job.jobNumber, station: next.name })
                        : this.$tc('ld-opus.notify.finishedLast', 0, { number: this.job.jobNumber }),
                });
            } catch (error) {
                const { code, meta, detail } = apiError(error);
                if (code === 'OPUS__CHECKLIST_INCOMPLETE' && meta?.job) {
                    // Liste hat sich geändert: neue Akte übernehmen, Dialog mit der aktuellen Liste offen lassen
                    this.setJob(meta.job);
                    this.finishing = meta.job.steps.find((s) => s.id === step.id) || null;
                    this.modalError = detail;
                } else {
                    this.finishing = null;
                    await this.$nextTick();
                    if (!this.configurationChanged(error, 'finish')) {
                        this.handleError(error);
                    }
                }
            } finally {
                this.busy = false;
            }
        },

        /** 0.11: Abweichung aus dem Fertig-Dialog → „Problem melden“ mit check_failed und den gewählten Punkten. */
        async deviate(keys) {
            const step = this.finishing;
            this.finishing = null;
            this.modalError = null;
            await this.$nextTick();
            this.presetKeys = keys;
            this.blocking = step;
        },

        /** 0.11: Umleiten zum Vorschlag der Prüfliste (rerouteHint), Grund „neu drucken“ vorbelegt. */
        rerouteFromHint(step, hint, note = null) {
            this.reroutePreset = { stationId: hint.station?.id || null, reason: 'reprint', note };
            this.rerouting = step;
        },

        checklistState(step) {
            const items = step.checklist.items;
            if (items.some((i) => i.ok === false)) {
                return 'err';
            }
            return items.every((i) => i.ok === true) ? 'ok' : 'off';
        },

        checklistSummary(step) {
            const items = step.checklist.items;
            const failed = items.filter((i) => i.ok === false).length;
            if (failed) {
                return this.$tc('ld-opus.checklist.summaryFailed', failed, { n: failed });
            }
            const done = items.filter((i) => i.ok === true).length;
            return done === items.length
                ? this.$tc('ld-opus.checklist.summaryDone', items.length, { n: items.length })
                : this.$tc('ld-opus.checklist.summaryOpen', items.length, { n: items.length, done });
        },

        handleError(error) {
            const { status, detail, meta } = apiError(error);
            if (status === 409) {
                this.createNotificationWarning({ message: detail || this.$tc('ld-opus.errors.conflict') });
                if (meta?.job) {
                    this.setJob(meta.job);
                    return;
                }
                this.load();
                return;
            }
            this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
        },
    },
};
