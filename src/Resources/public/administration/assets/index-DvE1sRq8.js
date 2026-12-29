import c from"./opus-api-Cfru061g.js";import{S as b,p as u,U as h,J as f}from"./constants-B7HO9a6W.js";import{f as g,a as j}from"./format-CI0EC6MI.js";import{m as v,r as k}from"./format-Co_0RvD_.js";import{o as y}from"./move-YpXk7-Yj.js";import{clearChecklistDraft as d}from"./index-C-5ldvS3.js";import{m as $}from"./move-DaY1L0lJ.js";import{l as a}from"./ld-opus-IpYba-sc.js";const{Mixin:p}=Shopware,C={template:`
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
</section>`,mixins:[p.getByName("notification"),p.getByName("lu-edit")],emits:["loaded"],props:{jobId:{type:String,required:!0},canWork:{type:Boolean,default:!1},canPlan:{type:Boolean,default:!1},shippingStationIds:{type:Array,default:()=>[]},releaseStationIds:{type:Array,default:()=>[]}},data(){return{changed:null,ticketOpen:!1,job:null,isLoading:!1,busy:!1,finishing:null,blocking:null,unblocking:null,modalError:null,rerouting:null,routeLevel:"view",routeNext:"",presetKeys:null,reroutePreset:null,replacing:!1,replacementErrors:{},olderLog:[],logCursor:null,logLoading:!1}},computed:{repeatChip(){return k(this.job.repeatOf,this.$tc.bind(this))},jobDesign(){return f[this.job.status]||"off"},urgencyState(){return h[this.job.urgency]||null},customerName(){return this.job.customer.company?`${this.job.customer.company} (${this.job.customer.name})`:this.job.customer.name},timeline(){return this.logEntries.map((e,t)=>{var i;return{key:t,at:e.createdAt,who:((i=e.actor)==null?void 0:i.name)||"",text:e.stationName?`${this.logLabel(e)} · ${e.stationName}`:this.logLabel(e),reason:e.reason||null,state:/blocked|cancel/.test(e.action||"")?"warn":/finished/.test(e.action||"")?"ok":"info"}})},configSummary(){var t,i,o;const e=Object.fromEntries((((t=this.job)==null?void 0:t.configuration)||[]).map(s=>[s.key,s]));return[(i=e.material)==null?void 0:i.value,(o=e.format)==null?void 0:o.value,e.quantity?`${e.quantity.label} ${e.quantity.value}`:null].filter(Boolean).join(" · ")},logEntries(){var e;return[...((e=this.job)==null?void 0:e.log)||[],...this.olderLog]},logRemaining(){var t;const e=((t=this.job)==null?void 0:t.logTotal)??this.logEntries.length;return Math.max(e-this.logEntries.length,0)},rights(){return{canWork:this.canWork&&this.luCanEdit,canPlan:this.canPlan&&this.luCanEdit}},jobActions(){var e;return u((e=this.job)==null?void 0:e.allowedActions,this.rights)},current(){return this.job.steps.find(e=>e.id===this.job.currentStepId)||null},canForward(){return!!this.current&&this.actions(this.current).includes("finish")},canRelease(){var e;return this.canForward&&this.routeLevel==="full"&&this.releaseStationIds.includes((e=this.current.station)==null?void 0:e.id)},currentActions(){const e=i=>this.actions(this.current).includes(i),t=[];return this.canRelease&&t.push({key:"confirm",icon:"regular-long-arrow-right",main:!0,label:this.routeNext?this.$tc("ldd-design.route.confirmNext",0,{station:this.routeNext}):this.$tc("ldd-design.route.confirm")}),e("start")&&t.push({key:"start",label:this.$tc("ld-opus.actions.start"),icon:"regular-play",main:!this.canRelease,reason:!1}),e("finish")&&!this.canRelease&&t.push({key:"finish",label:this.$tc("ld-opus.actions.finish"),icon:"regular-checkmark-s",main:!e("start")}),e("unblock")&&t.push({key:"unblock",label:this.$tc("ld-opus.actions.unblock"),icon:"regular-play",main:!0}),e("block")&&t.push({key:"problem",reason:!1}),e("reroute")&&!this.move&&!this.job.moveButton&&t.push({key:"reroute",label:this.$tc("ld-opus.actions.reroute"),icon:"regular-arrows",reason:!1}),t},move(){return $(this.job.ordoPositionId,this.job,this.rights.canWork,!!this.current)},cancelWarning(){var t,i;const e=(i=(t=this.job)==null?void 0:t.replacement)==null?void 0:i.cancelRequested;return!e||e.result!=="warning"?null:e.warning||this.$tc("ld-opus.replacement.cancelRequestedText",0,{reason:e.reason||"–"})}},watch:{jobId(){this.load()}},created(){this.load(),this.offMoved=y(()=>this.load())},beforeUnmount(){this.offMoved()},methods:{formatDate:j,moveReason:v,formatDateTime:g,async load(){this.isLoading=!0;try{this.setJob(await c.job(this.jobId))}catch(e){this.job=null;const{status:t,detail:i}=a(e);t!==404&&this.createNotificationError({message:i||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},setJob(e){this.job=e,this.olderLog=[],this.logCursor=(e==null?void 0:e.logCursor)||null,this.$emit("loaded",e)},async loadMoreLog(){this.logLoading=!0;try{const e=await c.jobLog(this.job.id,this.logCursor);this.olderLog=[...this.olderLog,...e.items],this.logCursor=e.nextCursor,this.job={...this.job,logTotal:e.total}}catch(e){const{detail:t}=a(e);this.createNotificationError({message:t||this.$tc("ld-opus.errors.load")})}finally{this.logLoading=!1}},actions(e){return u(e.allowedActions,this.rights)},stepName(e){var t,i;return((t=e.station)==null?void 0:t.name)||((i=e.process)==null?void 0:i.label)||this.$tc("ld-opus.machine.noneShort")},isManualMachine(e){if(!e.machine||!e.station)return!1;const t=e.machine.candidates.find(i=>i.result==="chosen");return(t==null?void 0:t.station.id)!==e.station.id},rerouteFromName(e){const t=this.job.steps.find(i=>i.id===e.origin.fromStepId);return t?this.stepName(t):"–"},async rerouted({job:e,toStation:t}){this.rerouting=null,await this.$nextTick(),this.setJob(e),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.rerouted",0,{number:e.jobNumber,station:(t==null?void 0:t.name)||"–"})})},async rerouteConflict(e){this.rerouting=null,await this.$nextTick(),this.handleError(e)},async run(e,t){this.busy=!0;try{return this.setJob(await e()),t&&t(),!0}catch(i){const{status:o}=a(i);return o===422?i:(this.configurationChanged(i,"start")||this.handleError(i),!1)}finally{this.busy=!1}},async block({reasonCode:e,note:t,checkKeys:i,rerouteHint:o}){const s=this.blocking,r=await this.run(()=>c.block(s.id,s.status,e,t,i));if(r===!0){this.blocking=null,this.presetKeys=null,this.createNotificationWarning({message:this.$tc("ld-opus.notify.blocked",0,{number:this.job.jobNumber,station:this.stepName(s)})}),i&&d(s.id);const n=this.job.steps.find(l=>l.id===s.id);o!=null&&o.station&&n&&this.actions(n).includes("reroute")&&(await this.$nextTick(),this.rerouteFromHint(n,o,t))}else if(r){const{meta:n,detail:l}=a(r);this.modalError=((n==null?void 0:n.errors)||[]).map(m=>m.message).join(" ")||l}else this.blocking=null},async unblock(e){const t=this.unblocking;this.unblocking=null,await this.run(()=>c.unblock(t.id,e))===!0&&this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:this.job.jobNumber,station:this.stepName(t)})})},async openDocument(e){try{await c.openDocument(e.documentId,e.deepLinkCode)||this.createNotificationInfo({message:this.$tc("ld-opus.ticket.demo")})}catch(t){this.createNotificationError({message:a(t).detail||this.$tc("ld-opus.ticket.openFailed")})}},stepDesign(e){return e.status==="waiting"&&e.ready?"warn":b[e.status]||"off"},stepLabel(e){return e.status==="waiting"?this.$tc(e.ready?"ld-opus.stepStatus.ready":"ld-opus.stepStatus.waiting"):this.$tc(`ld-opus.stepStatus.${e.status}`)},async createReplacement(e){var t;this.busy=!0,this.modalError=null,this.replacementErrors={};try{const i=await c.replacement(this.job.id,{...e,expectedRevision:this.job.revision});this.replacing=!1,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.replacementCreated",0,{number:i.jobNumber,original:this.job.jobNumber})}),this.openRepeatJob(i.id)}catch(i){const{status:o,code:s,detail:r,meta:n}=a(i);o===422&&((t=n==null?void 0:n.errors)!=null&&t.length)&&(this.replacementErrors=Object.fromEntries(n.errors.map(l=>[l.path,l.message]))),this.modalError=r||this.$tc("ld-opus.errors.action"),(s==="OPUS__JOB_CHANGED"||s==="OPUS__REPLACEMENT_NOT_ALLOWED")&&this.load()}finally{this.busy=!1}},openRepeatJob(e){this.$router.push({name:"ld.opus.job",params:{stationId:this.$route.params.stationId||"-",jobId:e}})},logLabel(e){const t=`ld-opus.log.${e.action}`,i=this.$tc(t);return i===t?e.action:i},nextOf(e){var i;const t=this.job.steps.findIndex(o=>o.id===e.id);return((i=this.job.steps.slice(t+1).find(o=>o.status!=="skipped"))==null?void 0:i.station)||null},async onAction({key:e}){var i;const t=this.current;if(e==="confirm")await((i=this.$refs.route)==null?void 0:i.confirm());else if(e==="start"){const o=await this.run(()=>c.start(t.id,t.status,t.configurationVersion));o&&o!==!0&&this.createNotificationError({message:a(o).detail||this.$tc("ld-opus.errors.action")})}else e==="finish"?this.finishing=t:e==="unblock"?this.unblocking=t:e==="problem"?this.blocking=t:e==="reroute"&&(this.rerouting=t)},configurationChanged(e,t){const{code:i,meta:o}=a(e);return i!=="OPUS__CONFIGURATION_CHANGED"||!(o!=null&&o.job)?!1:(this.setJob(o.job),this.changed={stepId:o.stepId,job:o.job,action:t},!0)},async retryChanged(e){const{action:t}=this.changed;this.changed=null,await this.$nextTick(),t==="start"?await this.onAction({key:"start"}):e.checklist&&e.checklist.items.length?this.finishing=e:await this.finish(null,null,e)},forward(){const e=this.current;!e||!this.actions(e).includes("finish")||(e.checklist&&e.checklist.items.length?this.finishing=e:this.finish(null,null,e))},async routeSaved({forward:e}){await this.load(),e&&this.forward()},async finish(e,t,i=this.finishing){this.busy=!0;try{this.setJob(await c.finish(i.id,i.status,e,t,i.configurationVersion)),d(i.id),this.finishing=null;const o=this.nextOf(i);this.createNotificationSuccess({message:o?this.$tc("ld-opus.notify.finishedNext",0,{number:this.job.jobNumber,station:o.name}):this.$tc("ld-opus.notify.finishedLast",0,{number:this.job.jobNumber})})}catch(o){const{code:s,meta:r,detail:n}=a(o);s==="OPUS__CHECKLIST_INCOMPLETE"&&(r!=null&&r.job)?(this.setJob(r.job),this.finishing=r.job.steps.find(l=>l.id===i.id)||null,this.modalError=n):(this.finishing=null,await this.$nextTick(),this.configurationChanged(o,"finish")||this.handleError(o))}finally{this.busy=!1}},async deviate(e){const t=this.finishing;this.finishing=null,this.modalError=null,await this.$nextTick(),this.presetKeys=e,this.blocking=t},rerouteFromHint(e,t,i=null){var o;this.reroutePreset={stationId:((o=t.station)==null?void 0:o.id)||null,reason:"reprint",note:i},this.rerouting=e},checklistState(e){const t=e.checklist.items;return t.some(i=>i.ok===!1)?"err":t.every(i=>i.ok===!0)?"ok":"off"},checklistSummary(e){const t=e.checklist.items,i=t.filter(s=>s.ok===!1).length;if(i)return this.$tc("ld-opus.checklist.summaryFailed",i,{n:i});const o=t.filter(s=>s.ok===!0).length;return o===t.length?this.$tc("ld-opus.checklist.summaryDone",t.length,{n:t.length}):this.$tc("ld-opus.checklist.summaryOpen",t.length,{n:t.length,done:o})},handleError(e){const{status:t,detail:i,meta:o}=a(e);if(t===409){if(this.createNotificationWarning({message:i||this.$tc("ld-opus.errors.conflict")}),o!=null&&o.job){this.setJob(o.job);return}this.load();return}this.createNotificationError({message:i||this.$tc("ld-opus.errors.action")})}}};export{C as default};
