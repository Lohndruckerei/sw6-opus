import l from"./opus-api-B0PAh9WQ.js";import{S as b,p as d,U as h,J as f}from"./constants-_LMzsqjQ.js";import{f as g,a as j}from"./format-CI0EC6MI.js";import{r as k}from"./format-CPP2iFCZ.js";import{clearChecklistDraft as p}from"./index-C-5ldvS3.js";import{k as r}from"./ld-opus-DzQ-9vw-.js";const{Mixin:m}=Shopware,x={template:`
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
</section>`,mixins:[m.getByName("notification"),m.getByName("lu-edit")],emits:["loaded","open-shipping"],props:{jobId:{type:String,required:!0},canWork:{type:Boolean,default:!1},canPlan:{type:Boolean,default:!1},shippingStationIds:{type:Array,default:()=>[]}},data(){return{job:null,isLoading:!1,busy:!1,finishing:null,blocking:null,unblocking:null,skipping:null,adding:!1,modalError:null,addErrors:{},stations:[],assigning:null,rerouting:null,presetKeys:null,reroutePreset:null,replacing:!1,replacementErrors:{},olderLog:[],logCursor:null,logLoading:!1}},computed:{repeatChip(){return k(this.job.repeatOf,this.$tc.bind(this))},jobDesign(){return f[this.job.status]||"off"},urgencyState(){return h[this.job.urgency]||null},customerName(){return this.job.customer.company?`${this.job.customer.company} (${this.job.customer.name})`:this.job.customer.name},timeline(){return this.logEntries.map((t,e)=>{var s;return{key:e,at:t.createdAt,who:((s=t.actor)==null?void 0:s.name)||"",text:t.stationName?`${this.logLabel(t)} · ${t.stationName}`:this.logLabel(t),reason:t.reason||null,state:/blocked|cancel/.test(t.action||"")?"warn":/finished/.test(t.action||"")?"ok":"info"}})},configSummary(){var e,s;const t=(e=this.job)==null?void 0:e.lineItem;return t?[(s=t.material)==null?void 0:s.label,t.format?`${t.format.widthMm} × ${t.format.heightMm} mm`:null,`${this.$tc("ld-opus.job.quantity")} ${t.quantity}`].filter(Boolean).join(" · "):""},logEntries(){var t;return[...((t=this.job)==null?void 0:t.log)||[],...this.olderLog]},logRemaining(){var e;const t=((e=this.job)==null?void 0:e.logTotal)??this.logEntries.length;return Math.max(t-this.logEntries.length,0)},rights(){return{canWork:this.canWork&&this.luCanEdit,canPlan:this.canPlan&&this.luCanEdit}},jobActions(){var t;return d((t=this.job)==null?void 0:t.allowedActions,this.rights)},cancelWarning(){var e,s;const t=(s=(e=this.job)==null?void 0:e.replacement)==null?void 0:s.cancelRequested;return!t||t.result!=="warning"?null:t.warning||this.$tc("ld-opus.replacement.cancelRequestedText",0,{reason:t.reason||"–"})}},watch:{jobId(){this.load()}},created(){this.load()},methods:{formatDate:j,formatDateTime:g,async load(){this.isLoading=!0;try{this.setJob(await l.job(this.jobId))}catch(t){this.job=null;const{status:e,detail:s}=r(t);e!==404&&this.createNotificationError({message:s||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},setJob(t){this.job=t,this.olderLog=[],this.logCursor=(t==null?void 0:t.logCursor)||null,this.$emit("loaded",t)},async loadMoreLog(){this.logLoading=!0;try{const t=await l.jobLog(this.job.id,this.logCursor);this.olderLog=[...this.olderLog,...t.items],this.logCursor=t.nextCursor,this.job={...this.job,logTotal:t.total}}catch(t){const{detail:e}=r(t);this.createNotificationError({message:e||this.$tc("ld-opus.errors.load")})}finally{this.logLoading=!1}},actions(t){return d(t.allowedActions,this.rights)},collectText(t){const e=this.$tc(`ld-opus.shipping.status.${t.status}`,0,{arrived:t.arrived,total:t.total}),s=t.waitingFor.map(i=>{var n;const o=[(n=i.station)==null?void 0:n.name,i.blocked?this.$tc("ld-opus.shipping.card.blocked"):null].filter(Boolean);return o.length?`${i.jobNumber} (${o.join(", ")})`:i.jobNumber}).concat(t.pending?[this.$tc("ld-opus.shipping.pending.count",t.pending,{n:t.pending})]:[]).join(", ");return this.$tc(s?"ld-opus.shipping.file.textMissing":"ld-opus.shipping.file.text",0,{label:t.label,status:e,jobs:s})},stepName(t){var e,s;return((e=t.station)==null?void 0:e.name)||((s=t.process)==null?void 0:s.label)||this.$tc("ld-opus.machine.noneShort")},isManualMachine(t){if(!t.machine||!t.station)return!1;const e=t.machine.candidates.find(s=>s.result==="chosen");return(e==null?void 0:e.station.id)!==t.station.id},async loadStations(){if(!this.stations.length)try{this.stations=(await l.stations()).stations}catch(t){return this.createNotificationError({message:r(t).detail||this.$tc("ld-opus.errors.load")}),!1}return!0},async openAssign(t){await this.loadStations()&&(this.modalError=null,this.assigning=t)},async assignStation({stationId:t,reason:e}){var o;const s=this.assigning,i=await this.run(()=>l.assignStation(s.id,t,this.job.revision??0,e));if(i===!0){this.assigning=null;const n=((o=this.stations.find(a=>a.id===t))==null?void 0:o.name)||"";this.createNotificationSuccess({message:this.$tc("ld-opus.notify.stationAssigned",0,{number:this.job.jobNumber,station:n})})}else if(i){const{meta:n,detail:a,code:c}=r(i);this.modalError=c==="DEMO"?this.$tc("ld-opus.machine.demo"):((n==null?void 0:n.errors)||[]).map(u=>u.message).join(" ")||a}else this.assigning=null},rerouteFromName(t){const e=this.job.steps.find(s=>s.id===t.origin.fromStepId);return e?this.stepName(e):"–"},async rerouted({job:t,toStation:e}){this.rerouting=null,await this.$nextTick(),this.setJob(t),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.rerouted",0,{number:t.jobNumber,station:(e==null?void 0:e.name)||"–"})})},async rerouteConflict(t){this.rerouting=null,await this.$nextTick(),this.handleError(t)},canMove(t,e){const s=this.job.steps.find(i=>i.position===t.position+e);return!!s&&s.status==="waiting"},async run(t,e){this.busy=!0;try{return this.setJob(await t()),e&&e(),!0}catch(s){const{status:i}=r(s);return i===422?s:(this.handleError(s),!1)}finally{this.busy=!1}},async block({reasonCode:t,note:e,checkKeys:s,rerouteHint:i}){const o=this.blocking,n=await this.run(()=>l.block(o.id,o.status,t,e,s));if(n===!0){this.blocking=null,this.presetKeys=null,this.createNotificationWarning({message:this.$tc("ld-opus.notify.blocked",0,{number:this.job.jobNumber,station:this.stepName(o)})}),s&&p(o.id);const a=this.job.steps.find(c=>c.id===o.id);i!=null&&i.station&&a&&this.actions(a).includes("reroute")&&(await this.$nextTick(),this.rerouteFromHint(a,i,e))}else if(n){const{meta:a,detail:c}=r(n);this.modalError=((a==null?void 0:a.errors)||[]).map(u=>u.message).join(" ")||c}else this.blocking=null},async unblock(t){const e=this.unblocking;this.unblocking=null,await this.run(()=>l.unblock(e.id,t))===!0&&this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:this.job.jobNumber,station:this.stepName(e)})})},async skip(t){const e=this.skipping;this.skipping=null;const s=await this.run(()=>l.skip(e.id,t));s===!0?this.createNotificationSuccess({message:this.$tc("ld-opus.notify.skipped",0,{number:this.job.jobNumber,station:this.stepName(e)})}):s&&this.createNotificationError({message:r(s).detail||this.$tc("ld-opus.errors.action")})},async move(t,e){var i;const s=await this.run(()=>l.move(t.id,t.position+e,this.job.revision??0));s&&s!==!0&&this.createNotificationError({message:(((i=r(s).meta)==null?void 0:i.errors)||[]).map(o=>o.message).join(" ")||this.$tc("ld-opus.errors.action")})},async openAddStep(){await this.loadStations()&&(this.addErrors={},this.adding=!0)},async addStep({stationId:t,position:e,note:s}){var o;const i=await this.run(()=>l.addStep(this.job.id,t,e,s,this.job.revision??0));i===!0?(this.adding=!1,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.stepAdded",0,{number:this.job.jobNumber})})):i?this.addErrors=Object.fromEntries((((o=r(i).meta)==null?void 0:o.errors)||[]).map(n=>[n.path,n.message])):this.adding=!1},async createTicket(){this.busy=!0;try{const t=await l.ticket(this.job.id);this.job={...this.job,ticket:t},this.createNotificationSuccess({message:this.$tc("ld-opus.notify.ticket",0,{number:t.documentNumber||this.job.jobNumber})}),await this.openDocument(t)}catch(t){this.handleError(t)}finally{this.busy=!1}},async openDocument(t){try{await l.openDocument(t.documentId,t.deepLinkCode)||this.createNotificationInfo({message:this.$tc("ld-opus.ticket.demo")})}catch(e){this.createNotificationError({message:r(e).detail||this.$tc("ld-opus.ticket.openFailed")})}},stepDesign(t){return t.status==="waiting"&&t.ready?"warn":b[t.status]||"off"},stepLabel(t){return t.status==="waiting"?this.$tc(t.ready?"ld-opus.stepStatus.ready":"ld-opus.stepStatus.waiting"):this.$tc(`ld-opus.stepStatus.${t.status}`)},async createReplacement(t){var e;this.busy=!0,this.modalError=null,this.replacementErrors={};try{const s=await l.replacement(this.job.id,{...t,expectedRevision:this.job.revision});this.replacing=!1,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.replacementCreated",0,{number:s.jobNumber,original:this.job.jobNumber})}),this.openRepeatJob(s.id)}catch(s){const{status:i,code:o,detail:n,meta:a}=r(s);i===422&&((e=a==null?void 0:a.errors)!=null&&e.length)&&(this.replacementErrors=Object.fromEntries(a.errors.map(c=>[c.path,c.message]))),this.modalError=n||this.$tc("ld-opus.errors.action"),(o==="OPUS__JOB_CHANGED"||o==="OPUS__REPLACEMENT_NOT_ALLOWED")&&this.load()}finally{this.busy=!1}},openRepeatJob(t){this.$router.push({name:"ld.opus.job",params:{stationId:this.$route.params.stationId||"-",jobId:t}})},logLabel(t){const e=`ld-opus.log.${t.action}`,s=this.$tc(e);return s===e?t.action:s},nextOf(t){var s;const e=this.job.steps.indexOf(t);return((s=this.job.steps.slice(e+1).find(i=>i.status!=="skipped"))==null?void 0:s.station)||null},async start(t){this.busy=!0;try{this.setJob(await l.start(t.id,t.status))}catch(e){this.handleError(e)}finally{this.busy=!1}},async finish(t,e){const s=this.finishing;this.busy=!0;try{this.setJob(await l.finish(s.id,s.status,t,e)),p(s.id),this.finishing=null}catch(i){const{code:o,meta:n,detail:a}=r(i);o==="OPUS__CHECKLIST_INCOMPLETE"&&(n!=null&&n.job)?(this.setJob(n.job),this.finishing=n.job.steps.find(c=>c.id===s.id)||null,this.modalError=a):(this.finishing=null,this.handleError(i))}finally{this.busy=!1}},async deviate(t){const e=this.finishing;this.finishing=null,this.modalError=null,await this.$nextTick(),this.presetKeys=t,this.blocking=e},rerouteFromHint(t,e,s=null){var i;this.reroutePreset={stationId:((i=e.station)==null?void 0:i.id)||null,reason:"reprint",note:s},this.rerouting=t},checklistState(t){const e=t.checklist.items;return e.some(s=>s.ok===!1)?"err":e.every(s=>s.ok===!0)?"ok":"off"},checklistSummary(t){const e=t.checklist.items,s=e.filter(o=>o.ok===!1).length;if(s)return this.$tc("ld-opus.checklist.summaryFailed",s,{n:s});const i=e.filter(o=>o.ok===!0).length;return i===e.length?this.$tc("ld-opus.checklist.summaryDone",e.length,{n:e.length}):this.$tc("ld-opus.checklist.summaryOpen",e.length,{n:e.length,done:i})},handleError(t){const{status:e,detail:s,meta:i}=r(t);if(e===409){if(this.createNotificationWarning({message:s||this.$tc("ld-opus.errors.conflict")}),i!=null&&i.job){this.setJob(i.job);return}this.load();return}this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}}};export{x as default};
