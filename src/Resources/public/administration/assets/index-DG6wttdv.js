import{a,o}from"./opus-api-n_xJmA-E.js";import{S as u,p as r,U as d,J as p}from"./constants-DoxC6oSJ.js";import{f as b,a as m}from"./format-BYUQwuya.js";import"./ld-opus-DX7iIVIS.js";const{Mixin:f}=Shopware,y={template:`
<section class="lu-job-file">
    <mt-loader v-if="!job && isLoading" />

    <template v-if="job">
        <header class="lu-header lu-job-file__header">
            <span class="lu-header__icon"><mt-icon name="regular-printer" size="24px" /></span>
            <div class="lu-header__main">
                <h1 class="lu-header__title">
                    {{ job.jobNumber }}
                    <lu-status :state="jobDesign" :label="$tc('ld-opus.jobStatus.' + job.status)" />
                    <lu-status v-if="urgencyState" :state="urgencyState" :label="$tc('ld-opus.urgency.' + job.urgency)" />
                    <lu-chip v-if="job.express" color="c2" icon="regular-exclamation-triangle" :label="$tc('ld-opus.job.express')" />
                </h1>
                <p class="lu-job-file__label">
                    {{ job.lineItem.label }}
                </p>
                <p class="lu-header__meta">
                    <a v-if="job.order.adminUrl" :href="job.order.adminUrl">{{ $tc('ld-opus.job.order', 0, { number: job.order.orderNumber }) }}</a>
                    <span v-else>{{ $tc('ld-opus.job.order', 0, { number: job.order.orderNumber }) }}</span>
                    · {{ customerName }}
                    · {{ $tc('ld-opus.job.dueDate') }} {{ formatDate(job.dueDate) }}
                    <template v-if="job.currentStation"> · {{ $tc('ld-opus.station.nowAt', 0, { station: job.currentStation.name }) }}</template>
                </p>
            </div>
        </header>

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
                                <strong>{{ step.station.name }}</strong>
                                <lu-status :state="stepDesign(step)" :label="stepLabel(step)" />
                                <lu-chip
                                    v-if="step.origin.type !== 'route'"
                                    color="c1"
                                    :icon="step.origin.type === 'rule' ? 'regular-sliders-v' : 'regular-user'"
                                    :label="step.origin.type === 'rule' ? step.origin.ruleName : $tc('ld-opus.job.originManual')"
                                    :title="$tc('ld-opus.job.origin.' + step.origin.type)"
                                />
                            </div>
                            <div class="lu-muted lu-job-file__step-times">
                                <template v-if="step.startedAt">{{ $tc('ld-opus.station.startedBy', 0, { name: step.startedBy?.name || '–', time: formatTime(step.startedAt) }) }}</template>
                                <template v-if="step.finishedAt"> · {{ $tc('ld-opus.station.finishedBy', 0, { name: step.finishedBy?.name || '–', time: formatTime(step.finishedAt) }) }}</template>
                                <template v-if="!step.startedAt && step.waitingSince">{{ $tc('ld-opus.job.readySince', 0, { time: formatTime(step.waitingSince) }) }}</template>
                            </div>
                            <p v-if="step.status === 'blocked'" class="lu-job-file__blocked">
                                <mt-icon name="regular-ban" size="12px" />
                                <span>
                                    {{ step.blockReason || $tc('ld-opus.station.blockedNoReason') }}
                                    <template v-if="step.blockedBy"> · {{ step.blockedBy.name }}, {{ formatTime(step.blockedAt) }}</template>
                                    <template v-if="step.blockReasonCode === 'exchange'"><br>{{ $tc('ld-opus.problem.exchangeHint') }}</template>
                                </span>
                            </p>
                            <p v-if="step.status === 'skipped' && step.skipReason" class="lu-job-file__note">
                                {{ $tc('ld-opus.job.skipReason', 0, { reason: step.skipReason }) }}
                            </p>
                            <p v-if="step.note" class="lu-job-file__note">{{ step.note }}</p>
                            <div v-if="actions(step).length" class="lu-job-file__actions">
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
                                <mt-button v-if="actions(step).includes('skip')" variant="secondary" size="small" :disabled="busy" @click="skipping = step">
                                    {{ $tc('ld-opus.actions.skip') }}
                                </mt-button>
                                <template v-if="actions(step).includes('move')">
                                    <button type="button" class="lu-setup__move" :disabled="busy || !canMove(step, -1)"
                                        :aria-label="$tc('ld-opus.actions.moveUp', 0, { station: step.station.name })" @click="move(step, -1)">
                                        <mt-icon name="regular-chevron-up-s" size="14px" />
                                    </button>
                                    <button type="button" class="lu-setup__move" :disabled="busy || !canMove(step, 1)"
                                        :aria-label="$tc('ld-opus.actions.moveDown', 0, { station: step.station.name })" @click="move(step, 1)">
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
                    <p v-if="job.ticket" class="lu-muted">
                        {{ $tc('ld-opus.ticket.last', 0, { number: job.ticket.documentNumber || '–', time: formatTime(job.ticket.createdAt) }) }}
                        <template v-if="job.ticket.createdBy"> · {{ job.ticket.createdBy.name }}</template>
                    </p>
                    <p v-else class="lu-muted">{{ $tc('ld-opus.ticket.none') }}</p>
                    <mt-banner v-if="job.ticket && !job.ticket.qr" variant="attention">{{ $tc('ld-opus.ticket.noQr') }}</mt-banner>
                    <div class="lu-job-file__actions">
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

                <mt-card :title="$tc('ld-opus.job.configurationTitle')" position-identifier="lu-job-file-config">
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
                    </dl>
                </mt-card>

                <mt-card :title="$tc('ld-opus.job.logTitle')" position-identifier="lu-job-file-log">
                    <ul class="lu-job-file__log">
                        <li v-for="(entry, index) in job.log" :key="index">
                            <div>
                                <strong>{{ logLabel(entry) }}</strong>
                                <template v-if="entry.stationName"> · {{ entry.stationName }}</template>
                            </div>
                            <div class="lu-muted">{{ entry.actor.name }} · {{ formatTime(entry.createdAt) }}</div>
                            <div v-if="entry.reason" class="lu-job-file__reason">{{ entry.reason }}</div>
                        </li>
                    </ul>
                </mt-card>
            </div>
        </div>
    </template>

    <mt-empty-state
        v-if="!job && !isLoading"
        :headline="$tc('ld-opus.job.notFoundTitle')"
        :description="$tc('ld-opus.job.notFoundText')"
        icon="regular-search"
    />

    <lu-finish-modal
        v-if="finishing"
        :job-number="job.jobNumber"
        :station-name="finishing.station.name"
        :next-station="nextOf(finishing)"
        :busy="busy"
        @close="finishing = null"
        @confirm="finish"
    />

    <lu-problem-modal
        v-if="blocking"
        :job-number="job.jobNumber"
        :station-name="blocking.station.name"
        :busy="busy"
        :error="modalError"
        @close="blocking = null; modalError = null"
        @confirm="block"
    />

    <lu-note-modal
        v-if="unblocking"
        :title="$tc('ld-opus.unblock.title', 0, { number: job.jobNumber, station: unblocking.station.name })"
        :text="unblocking.blockReason ? $tc('ld-opus.unblock.textReason', 0, { reason: unblocking.blockReason }) : $tc('ld-opus.unblock.text')"
        :label="$tc('ld-opus.unblock.note')"
        :help="$tc('ld-opus.unblock.noteHelp')"
        :placeholder="$tc('ld-opus.unblock.notePlaceholder')"
        :button="$tc('ld-opus.unblock.button')"
        :busy="busy"
        @close="unblocking = null"
        @confirm="unblock"
    />

    <lu-note-modal
        v-if="skipping"
        :title="$tc('ld-opus.skip.title', 0, { number: job.jobNumber, station: skipping.station.name })"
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

    <lu-add-step-modal
        v-if="adding"
        :job="job"
        :stations="stations"
        :busy="busy"
        :errors="addErrors"
        @close="adding = false; addErrors = {}"
        @confirm="addStep"
    />
</section>`,mixins:[f.getByName("notification")],emits:["loaded"],props:{jobId:{type:String,required:!0},canWork:{type:Boolean,default:!1},canPlan:{type:Boolean,default:!1}},data(){return{job:null,isLoading:!1,busy:!1,finishing:null,blocking:null,unblocking:null,skipping:null,adding:!1,modalError:null,addErrors:{},stations:[]}},computed:{jobDesign(){return p[this.job.status]||"off"},urgencyState(){return d[this.job.urgency]||null},customerName(){return this.job.customer.company?`${this.job.customer.company} (${this.job.customer.name})`:this.job.customer.name},rights(){return{canWork:this.canWork,canPlan:this.canPlan}},jobActions(){var t;return r((t=this.job)==null?void 0:t.allowedActions,this.rights)}},watch:{jobId(){this.load()}},created(){this.load()},methods:{formatDate:m,formatTime:b,async load(){this.isLoading=!0;try{this.setJob(await o.job(this.jobId))}catch(t){this.job=null;const{status:s,detail:e}=a(t);s!==404&&this.createNotificationError({message:e||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},setJob(t){this.job=t,this.$emit("loaded",t)},actions(t){return r(t.allowedActions,this.rights)},canMove(t,s){const e=this.job.steps.find(i=>i.position===t.position+s);return!!e&&e.status==="waiting"},async run(t,s){this.busy=!0;try{return this.setJob(await t()),s&&s(),!0}catch(e){const{status:i}=a(e);return i===422?e:(this.handleError(e),!1)}finally{this.busy=!1}},async block({reasonCode:t,note:s}){const e=this.blocking,i=await this.run(()=>o.block(e.id,e.status,t,s));if(i===!0)this.blocking=null,this.createNotificationWarning({message:this.$tc("ld-opus.notify.blocked",0,{number:this.job.jobNumber,station:e.station.name})});else if(i){const{meta:n,detail:l}=a(i);this.modalError=((n==null?void 0:n.errors)||[]).map(c=>c.message).join(" ")||l}else this.blocking=null},async unblock(t){const s=this.unblocking;this.unblocking=null,await this.run(()=>o.unblock(s.id,t))===!0&&this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:this.job.jobNumber,station:s.station.name})})},async skip(t){const s=this.skipping;this.skipping=null;const e=await this.run(()=>o.skip(s.id,t));e===!0?this.createNotificationSuccess({message:this.$tc("ld-opus.notify.skipped",0,{number:this.job.jobNumber,station:s.station.name})}):e&&this.createNotificationError({message:a(e).detail||this.$tc("ld-opus.errors.action")})},async move(t,s){var i;const e=await this.run(()=>o.move(t.id,t.position+s,this.job.revision??0));e&&e!==!0&&this.createNotificationError({message:(((i=a(e).meta)==null?void 0:i.errors)||[]).map(n=>n.message).join(" ")||this.$tc("ld-opus.errors.action")})},async openAddStep(){if(!this.stations.length)try{this.stations=(await o.stations()).stations}catch(t){this.createNotificationError({message:a(t).detail||this.$tc("ld-opus.errors.load")});return}this.addErrors={},this.adding=!0},async addStep({stationId:t,position:s,note:e}){var n;const i=await this.run(()=>o.addStep(this.job.id,t,s,e,this.job.revision??0));i===!0?(this.adding=!1,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.stepAdded",0,{number:this.job.jobNumber})})):i?this.addErrors=Object.fromEntries((((n=a(i).meta)==null?void 0:n.errors)||[]).map(l=>[l.path,l.message])):this.adding=!1},async createTicket(){this.busy=!0;try{const t=await o.ticket(this.job.id);this.job={...this.job,ticket:t},this.createNotificationSuccess({message:this.$tc("ld-opus.notify.ticket",0,{number:t.documentNumber||this.job.jobNumber})}),await this.openDocument(t)}catch(t){this.handleError(t)}finally{this.busy=!1}},async openDocument(t){try{await o.openDocument(t.documentId,t.deepLinkCode)||this.createNotificationInfo({message:this.$tc("ld-opus.ticket.demo")})}catch(s){this.createNotificationError({message:a(s).detail||this.$tc("ld-opus.ticket.openFailed")})}},stepDesign(t){return t.status==="waiting"&&t.ready?"warn":u[t.status]||"off"},stepLabel(t){return t.status==="waiting"?this.$tc(t.ready?"ld-opus.stepStatus.ready":"ld-opus.stepStatus.waiting"):this.$tc(`ld-opus.stepStatus.${t.status}`)},logLabel(t){const s=`ld-opus.log.${t.action}`,e=this.$tc(s);return e===s?t.action:e},nextOf(t){var e;const s=this.job.steps.indexOf(t);return((e=this.job.steps.slice(s+1).find(i=>i.status!=="skipped"))==null?void 0:e.station)||null},async start(t){this.busy=!0;try{this.setJob(await o.start(t.id,t.status))}catch(s){this.handleError(s)}finally{this.busy=!1}},async finish(t){const s=this.finishing;this.busy=!0;try{this.setJob(await o.finish(s.id,s.status,t)),this.finishing=null}catch(e){this.finishing=null,this.handleError(e)}finally{this.busy=!1}},handleError(t){const{status:s,detail:e,meta:i}=a(t);if(s===409){if(this.createNotificationWarning({message:e||this.$tc("ld-opus.errors.conflict")}),i!=null&&i.job){this.setJob(i.job);return}this.load();return}this.createNotificationError({message:e||this.$tc("ld-opus.errors.action")})}}};export{y as default};
