import{a,o}from"./opus-api-C-Ny79NT.js";import{S as l,U as n,J as r}from"./constants-BP1eQhBt.js";import{f as d,a as u}from"./format-BYUQwuya.js";import"./ld-opus-BzIDmq43.js";const{Mixin:c}=Shopware,h={template:`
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
                                <span>{{ step.blockReason || $tc('ld-opus.station.blockedNoReason') }}</span>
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
                            </div>
                        </div>
                    </li>
                </ol>
            </mt-card>

            <div class="lu-job-file__side">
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
</section>`,mixins:[c.getByName("notification")],emits:["loaded"],props:{jobId:{type:String,required:!0},canWork:{type:Boolean,default:!1}},data(){return{job:null,isLoading:!1,busy:!1,finishing:null}},computed:{jobDesign(){return r[this.job.status]||"off"},urgencyState(){return n[this.job.urgency]||null},customerName(){return this.job.customer.company?`${this.job.customer.company} (${this.job.customer.name})`:this.job.customer.name}},watch:{jobId(){this.load()}},created(){this.load()},methods:{formatDate:u,formatTime:d,async load(){this.isLoading=!0;try{this.setJob(await o.job(this.jobId))}catch(t){this.job=null;const{status:e,detail:i}=a(t);e!==404&&this.createNotificationError({message:i||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},setJob(t){this.job=t,this.$emit("loaded",t)},actions(t){return this.canWork?t.allowedActions||[]:[]},stepDesign(t){return t.status==="waiting"&&t.ready?"warn":l[t.status]||"off"},stepLabel(t){return t.status==="waiting"?this.$tc(t.ready?"ld-opus.stepStatus.ready":"ld-opus.stepStatus.waiting"):this.$tc(`ld-opus.stepStatus.${t.status}`)},logLabel(t){const e=`ld-opus.log.${t.action}`,i=this.$tc(e);return i===e?t.action:i},nextOf(t){var i;const e=this.job.steps.indexOf(t);return((i=this.job.steps.slice(e+1).find(s=>s.status!=="skipped"))==null?void 0:i.station)||null},async start(t){this.busy=!0;try{this.setJob(await o.start(t.id,t.status))}catch(e){this.handleError(e)}finally{this.busy=!1}},async finish(t){const e=this.finishing;this.busy=!0;try{this.setJob(await o.finish(e.id,e.status,t)),this.finishing=null}catch(i){this.finishing=null,this.handleError(i)}finally{this.busy=!1}},handleError(t){const{status:e,detail:i,meta:s}=a(t);if(e===409){if(this.createNotificationWarning({message:i||this.$tc("ld-opus.errors.conflict")}),s!=null&&s.job){this.setJob(s.job);return}this.load();return}this.createNotificationError({message:i||this.$tc("ld-opus.errors.action")})}}};export{h as default};
