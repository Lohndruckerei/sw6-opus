import opusApi, { apiError } from '../../service/opus-api';
import { JOB_DESIGN, STEP_DESIGN, URGENCY_DESIGN, permittedActions } from '../../constants';
import { formatDate, formatDateTime } from '../../../../ld-admin-design/format';
import { repeatLabel } from '../../format';
import { clearChecklistDraft } from '../lu-checklist';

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
 * 0.11: Prüfliste am Schritt (step.checklist) – vor dem „Fertig“ die Sollwerte, danach wer wann abgehakt hat;
 * Abweichung (check_failed) mit Umleit-Vorschlag. Abhaken im Fertig-Dialog wie an der Station.
 * 0.12 (N6a): Am Versand-Schritt die Sendungsgruppe (step.collect) mit Link zur Versand-Ansicht; „Fertig“ gibt es
 * dort nicht (der Server liefert finish an solchen Schritten nie), versendet wird je Sendung.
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
                            reason: job.offRoute.lastReason,
                        }) }}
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

        <div class="lu-job-file__grid">
            <mt-card :title="$tc('ld-opus.job.stepsTitle')" position-identifier="lu-job-file-steps">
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
                                    {{ $tc('ld-opus.reroute.stepRerouted', 0, { station: step.reroute.toStation.name, reason: step.reroute.reason }) }}
                                    · {{ step.reroute.by?.name || '–' }}, {{ formatDateTime(step.reroute.at, { short: true }) }}
                                </span>
                            </p>
                            <p v-else-if="step.status === 'skipped' && step.skipReason" class="lu-job-file__note">
                                {{ $tc('ld-opus.job.skipReason', 0, { reason: step.skipReason }) }}
                            </p>
                            <p v-if="step.note" class="lu-job-file__note">{{ step.note }}</p>
                            <p v-if="!step.station && step.status === 'waiting'" class="lu-job-file__blocked">
                                <mt-icon name="regular-exclamation-triangle" size="12px" />
                                <span>{{ $tc(actions(step).includes('assignStation') ? 'ld-opus.machine.missingPlanner' : 'ld-opus.machine.missing') }}</span>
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
                            <p v-if="step.collect" class="lu-job-file__collect">
                                <mt-icon name="regular-truck" size="12px" />
                                <span>
                                    {{ collectText(step.collect) }}
                                    <a href="#" @click.prevent="$emit('open-shipping', job.order.id)">{{ $tc('ld-opus.shipping.file.open') }}</a>
                                </span>
                            </p>
                            <div v-if="actions(step).length" class="lu-job-file__actions">
                                <mt-button v-if="actions(step).includes('assignStation')" :variant="step.station ? 'secondary' : 'primary'"
                                    :size="step.station ? 'small' : 'large'" :disabled="busy" @click="openAssign(step)">
                                    <mt-icon name="regular-cog" size="14px" /> {{ $tc(step.station ? 'ld-opus.machine.change' : 'ld-opus.machine.choose') }}
                                </mt-button>
                                <mt-button v-if="actions(step).includes('start')" variant="primary" size="large" :disabled="busy" @click="start(step)">
                                    <mt-icon name="regular-play" size="16px" /> {{ $tc('ld-opus.actions.start') }}
                                </mt-button>
                                <mt-button
                                    v-if="actions(step).includes('finish')"
                                    :variant="actions(step).includes('start') ? 'secondary' : 'primary'"
                                    size="large"
                                    :disabled="busy"
                                    @click="finishing = step"
                                >
                                    <mt-icon name="regular-checkmark-s" size="16px" /> {{ $tc('ld-opus.actions.finish') }}
                                </mt-button>
                                <mt-button v-if="actions(step).includes('unblock')" variant="primary" size="large" :disabled="busy" @click="unblocking = step">
                                    <mt-icon name="regular-play" size="16px" /> {{ $tc('ld-opus.actions.unblock') }}
                                </mt-button>
                                <mt-button v-if="actions(step).includes('block')" variant="secondary" size="small" :disabled="busy" @click="blocking = step">
                                    <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ $tc('ld-opus.actions.block') }}
                                </mt-button>
                                <mt-button v-if="actions(step).includes('reroute')" variant="secondary" size="small" :disabled="busy" @click="rerouting = step">
                                    <mt-icon name="regular-shuffle" size="14px" /> {{ $tc('ld-opus.actions.reroute') }}
                                </mt-button>
                                <mt-button v-if="actions(step).includes('skip')" variant="secondary" size="small" :disabled="busy" @click="skipping = step">
                                    {{ $tc('ld-opus.actions.skip') }}
                                </mt-button>
                                <template v-if="actions(step).includes('move')">
                                    <button type="button" class="lu-setup__move" :disabled="busy || !canMove(step, -1)"
                                        :aria-label="$tc('ld-opus.actions.moveUp', 0, { station: stepName(step) })" @click="move(step, -1)">
                                        <mt-icon name="regular-chevron-up-s" size="14px" />
                                    </button>
                                    <button type="button" class="lu-setup__move" :disabled="busy || !canMove(step, 1)"
                                        :aria-label="$tc('ld-opus.actions.moveDown', 0, { station: stepName(step) })" @click="move(step, 1)">
                                        <mt-icon name="regular-chevron-down-s" size="14px" />
                                    </button>
                                </template>
                            </div>
                        </div>
                    </li>
                </ol>
                <mt-button v-if="jobActions.includes('addStep')" variant="secondary" size="small" :disabled="busy" @click="openAddStep">
                    <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.addStep.open') }}
                </mt-button>
            </mt-card>

            <div class="lu-job-file__side">
                <mt-card :title="$tc('ld-opus.ticket.title')" position-identifier="lu-job-file-ticket">
                    <p v-if="job.ticket" class="ldd-muted">
                        {{ $tc('ld-opus.ticket.last', 0, { number: job.ticket.documentNumber || '–', time: formatDateTime(job.ticket.createdAt, { short: true }) }) }}
                        <template v-if="job.ticket.createdBy"> · {{ job.ticket.createdBy.name }}</template>
                    </p>
                    <p v-else class="ldd-muted">{{ $tc('ld-opus.ticket.none') }}</p>
                    <mt-banner v-if="job.ticket && !job.ticket.qr" variant="attention">{{ $tc('ld-opus.ticket.noQr') }}</mt-banner>
                    <div v-if="rights.canWork" class="lu-job-file__actions">
                        <mt-button v-if="job.ticket" variant="secondary" size="small" @click="openDocument(job.ticket)">
                            <mt-icon name="regular-external-link" size="14px" /> {{ $tc('ld-opus.ticket.open') }}
                        </mt-button>
                        <mt-button v-if="job.ticket && job.ticket.jobSheet" variant="secondary" size="small" @click="openDocument(job.ticket.jobSheet)">
                            <mt-icon name="regular-external-link" size="14px" /> {{ $tc('ld-opus.ticket.openSheet') }}
                        </mt-button>
                        <mt-button
                            v-tooltip="{ message: $tc('ld-opus.ticket.noPermission'), disabled: jobActions.includes('ticket') }"
                            variant="primary"
                            size="small"
                            :disabled="busy || !jobActions.includes('ticket')"
                            @click="createTicket"
                        >
                            <mt-icon name="regular-printer" size="14px" />
                            {{ $tc(job.ticket ? 'ld-opus.ticket.reprint' : 'ld-opus.ticket.create') }}
                        </mt-button>
                    </div>
                </mt-card>

                <!-- Welle 5 (DESIGN.md 7.31): Zusatzinfos eingeklappt in fester Reihenfolge; offen vorgegeben nur
                     „Auftrag & Positionen“ (die Daten, nach denen produziert wird) -->
                <ldd-sections>
                    <ldd-section kind="order" name="opus-akte" :title="$tc('ld-opus.job.configurationTitle')" :summary="configSummary" default-open>
                        <dl class="lu-job-file__facts">
                            <template v-if="job.lineItem.calculation">
                                <dt>{{ $tc('ld-opus.job.calculation') }}</dt><dd>{{ job.lineItem.calculation.label }}</dd>
                            </template>
                            <template v-if="job.lineItem.material">
                                <dt>{{ $tc('ld-opus.job.material') }}</dt><dd>{{ job.lineItem.material.label }}</dd>
                            </template>
                            <template v-if="job.lineItem.format">
                                <dt>{{ $tc('ld-opus.job.format') }}</dt><dd class="lu-num-inline">{{ job.lineItem.format.widthMm }} × {{ job.lineItem.format.heightMm }} mm</dd>
                            </template>
                            <dt>{{ $tc('ld-opus.job.quantity') }}</dt><dd class="lu-num-inline">{{ job.lineItem.quantity }}</dd>
                            <template v-if="job.lineItem.motifs">
                                <dt>{{ $tc('ld-opus.job.motifs') }}</dt><dd class="lu-num-inline">{{ job.lineItem.motifs }}</dd>
                            </template>
                            <template v-for="option in job.lineItem.options" :key="option.group">
                                <dt>{{ option.groupLabel }}</dt><dd>{{ option.valueLabel }}</dd>
                            </template>
                            <template v-if="job.lineItem.printLabel">
                                <dt>{{ $tc('ld-opus.job.print') }}</dt><dd>{{ job.lineItem.printLabel }}</dd>
                            </template>
                        </dl>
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

    <div v-if="skipping">
        <lu-note-modal
            :title="$tc('ld-opus.skip.title', 0, { number: job.jobNumber, station: stepName(skipping) })"
            :text="$tc('ld-opus.skip.text')"
            :label="$tc('ld-opus.skip.reason')"
            :help="$tc('ld-opus.skip.reasonHelp')"
            :placeholder="$tc('ld-opus.skip.reasonPlaceholder')"
            :button="$tc('ld-opus.skip.button')"
            variant="critical"
            required
            :busy="busy"
            @close="skipping = null"
            @confirm="skip"
        />
    </div>

    <div v-if="assigning">
        <lu-assign-station-modal
            :job-number="job.jobNumber"
            :step="assigning"
            :stations="stations"
            :busy="busy"
            :error="modalError"
            @close="assigning = null; modalError = null"
            @confirm="assignStation"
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

    <div v-if="adding">
        <lu-add-step-modal
            :job="job"
            :stations="stations"
            :busy="busy"
            :errors="addErrors"
            @close="adding = false; addErrors = {}"
            @confirm="addStep"
        />
    </div>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lu-edit')],

    emits: ['loaded', 'open-shipping'],

    props: {
        jobId: { type: String, required: true },
        canWork: { type: Boolean, default: false },
        canPlan: { type: Boolean, default: false },
        /** Testtag 15.12. (A9): Stationen mit Code shipping (Verpackung) – dort Prüfliste ohne Einzel-Haken */
        shippingStationIds: { type: Array, default: () => [] },
    },

    data() {
        return {
            job: null, isLoading: false, busy: false, finishing: null,
            blocking: null, unblocking: null, skipping: null, adding: false,
            modalError: null, addErrors: {}, stations: [], assigning: null, rerouting: null,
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
            const item = this.job?.lineItem;
            if (!item) {
                return '';
            }
            return [
                item.material?.label,
                item.format ? `${item.format.widthMm} × ${item.format.heightMm} mm` : null,
                `${this.$tc('ld-opus.job.quantity')} ${item.quantity}`,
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
    },

    methods: {
        formatDate,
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

        /** 0.12: „Sammelversand Sendung 1: 2 von 3 da · fehlt noch 10070-3 (Laminieren, angehalten)“ */
        collectText(collect) {
            const status = this.$tc(`ld-opus.shipping.status.${collect.status}`, 0, { arrived: collect.arrived, total: collect.total });
            const missing = collect.waitingFor.map((w) => {
                const parts = [w.station?.name, w.blocked ? this.$tc('ld-opus.shipping.card.blocked') : null].filter(Boolean);
                return parts.length ? `${w.jobNumber} (${parts.join(', ')})` : w.jobNumber;
            }).concat(collect.pending ? [this.$tc('ld-opus.shipping.pending.count', collect.pending, { n: collect.pending })] : []).join(', ');
            return this.$tc(missing ? 'ld-opus.shipping.file.textMissing' : 'ld-opus.shipping.file.text', 0, { label: collect.label, status, jobs: missing });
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

        async loadStations() {
            if (!this.stations.length) {
                try {
                    this.stations = (await opusApi.stations()).stations;
                } catch (error) {
                    this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
                    return false;
                }
            }
            return true;
        },

        async openAssign(step) {
            if (await this.loadStations()) {
                this.modalError = null;
                this.assigning = step;
            }
        },

        async assignStation({ stationId, reason }) {
            const step = this.assigning;
            const result = await this.run(() => opusApi.assignStation(step.id, stationId, this.job.revision ?? 0, reason));
            if (result === true) {
                this.assigning = null;
                const name = this.stations.find((s) => s.id === stationId)?.name || '';
                this.createNotificationSuccess({ message: this.$tc('ld-opus.notify.stationAssigned', 0, { number: this.job.jobNumber, station: name }) });
            } else if (result) {
                const { meta, detail, code } = apiError(result);
                this.modalError = code === 'DEMO' ? this.$tc('ld-opus.machine.demo') : ((meta?.errors || []).map((e) => e.message).join(' ') || detail);
            } else {
                this.assigning = null;
            }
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

        /** Verschieben nur zwischen wartenden Schritten hinter allen festen (Vertrag 0.3, Punkt 5). */
        canMove(step, delta) {
            const target = this.job.steps.find((s) => s.position === step.position + delta);
            return !!target && target.status === 'waiting';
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

        async skip(reason) {
            const step = this.skipping;
            this.skipping = null;
            const result = await this.run(() => opusApi.skip(step.id, reason));
            if (result === true) {
                this.createNotificationSuccess({ message: this.$tc('ld-opus.notify.skipped', 0, { number: this.job.jobNumber, station: this.stepName(step) }) });
            } else if (result) {
                this.createNotificationError({ message: apiError(result).detail || this.$tc('ld-opus.errors.action') });
            }
        },

        async move(step, delta) {
            const result = await this.run(() => opusApi.move(step.id, step.position + delta, this.job.revision ?? 0));
            if (result && result !== true) {
                this.createNotificationError({ message: (apiError(result).meta?.errors || []).map((e) => e.message).join(' ') || this.$tc('ld-opus.errors.action') });
            }
        },

        async openAddStep() {
            if (!(await this.loadStations())) {
                return;
            }
            this.addErrors = {};
            this.adding = true;
        },

        async addStep({ stationId, position, note }) {
            const result = await this.run(() => opusApi.addStep(this.job.id, stationId, position, note, this.job.revision ?? 0));
            if (result === true) {
                this.adding = false;
                this.createNotificationSuccess({ message: this.$tc('ld-opus.notify.stepAdded', 0, { number: this.job.jobNumber }) });
            } else if (result) {
                this.addErrors = Object.fromEntries((apiError(result).meta?.errors || []).map((e) => [e.path, e.message]));
            } else {
                this.adding = false;
            }
        },

        async createTicket() {
            this.busy = true;
            try {
                const ticket = await opusApi.ticket(this.job.id);
                this.job = { ...this.job, ticket };
                this.createNotificationSuccess({ message: this.$tc('ld-opus.notify.ticket', 0, { number: ticket.documentNumber || this.job.jobNumber }) });
                await this.openDocument(ticket);
            } catch (error) {
                this.handleError(error);
            } finally {
                this.busy = false;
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
            const index = this.job.steps.indexOf(step);
            return this.job.steps.slice(index + 1).find((s) => s.status !== 'skipped')?.station || null;
        },

        async start(step) {
            this.busy = true;
            try {
                this.setJob(await opusApi.start(step.id, step.status));
            } catch (error) {
                this.handleError(error);
            } finally {
                this.busy = false;
            }
        },

        async finish(note, checklist) {
            const step = this.finishing;
            this.busy = true;
            try {
                this.setJob(await opusApi.finish(step.id, step.status, note, checklist));
                clearChecklistDraft(step.id);
                this.finishing = null;
            } catch (error) {
                const { code, meta, detail } = apiError(error);
                if (code === 'OPUS__CHECKLIST_INCOMPLETE' && meta?.job) {
                    // Liste hat sich geändert: neue Akte übernehmen, Dialog mit der aktuellen Liste offen lassen
                    this.setJob(meta.job);
                    this.finishing = meta.job.steps.find((s) => s.id === step.id) || null;
                    this.modalError = detail;
                } else {
                    this.finishing = null;
                    this.handleError(error);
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
