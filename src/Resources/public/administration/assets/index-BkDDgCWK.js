import{o as a,a as n}from"./opus-api-CdP5Sgfx.js";import"./ld-opus-q0zi_PNg.js";const u=["reprint","data_error","other_machine","packing_error","other"],p={new_target:"ok",new_follow_up:"ok",reused_target:"ok",skipped:"off"},m={template:`
<sw-modal
    class="lu-reroute"
    :title="$tc('ld-opus.reroute.title', 0, { number: jobNumber, station: fromName })"
    variant="large"
    @modal-close="$emit('close')"
>
    <mt-loader v-if="!job && loading" />

    <template v-if="job && step">
        <p class="lu-muted">{{ $tc('ld-opus.reroute.text') }}</p>

        <div class="lu-reroute__field">
            <span class="lu-reroute__label">
                {{ $tc('ld-opus.reroute.target') }}
                <sw-help-text :text="$tc('ld-opus.reroute.targetHelp')" />
            </span>
            <lu-picker
                v-if="targetItems.length"
                class="lu-reroute__picker"
                :items="targetItems"
                :active="toStationId"
                @select="selectTarget"
            />
            <p v-else class="lu-muted">{{ $tc('ld-opus.reroute.noTargets') }}</p>
            <p v-if="errors.toStationId" class="lu-form__error">{{ errors.toStationId }}</p>
        </div>

        <mt-select
            v-model="reasonCode"
            :label="$tc('ld-opus.reroute.reason')"
            :help-text="$tc('ld-opus.reroute.reasonHelp')"
            :options="reasonOptions"
            :error="fieldError('reasonCode')"
        />
        <p v-if="reasonCode" class="lu-muted lu-form__hint">{{ $tc('ld-opus.reroute.reasonHints.' + reasonCode) }}</p>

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
                <lu-chip v-if="plan" color="c1" :label="$tc('ld-opus.reroute.cases.' + plan.case)" :title="$tc('ld-opus.reroute.caseHelp.' + plan.case)" />
            </h3>
            <mt-loader v-if="previewLoading" size="24px" />
            <template v-else-if="plan">
                <p class="lu-reroute__info">{{ plan.info }}</p>
                <ol class="lu-reroute__steps">
                    <li class="lu-reroute__step is--from">
                        <lu-status state="off" :label="$tc('ld-opus.reroute.kinds.from')" />
                        <strong>{{ fromName }}</strong>
                        <span class="lu-muted">{{ $tc('ld-opus.reroute.fromHint') }}</span>
                    </li>
                    <li v-for="(entry, index) in plan.steps" :key="index" class="lu-reroute__step" :class="'is--' + entry.kind">
                        <span class="lu-reroute__pos">{{ entry.position }}</span>
                        <lu-status :state="kindDesign(entry)" :label="$tc('ld-opus.reroute.kinds.' + entry.kind)" />
                        <strong>{{ entry.station ? entry.station.name : $tc('ld-opus.machine.none') }}</strong>
                        <span v-if="entry.process && (!entry.station || entry.process.label !== entry.station.name)" class="lu-muted">{{ entry.process.label }}</span>
                        <lu-machine-choice v-if="entry.machine" class="lu-reroute__machine" :machine="entry.machine" />
                    </li>
                </ol>
                <p v-if="!plan.steps.length" class="lu-muted">{{ $tc('ld-opus.reroute.noSteps') }}</p>

                <div v-if="offersFollowUp" class="lu-filters lu-reroute__followup" role="group" :aria-label="$tc('ld-opus.reroute.followUp')">
                    <span class="lu-reroute__label">
                        {{ $tc('ld-opus.reroute.followUp') }}
                        <sw-help-text :text="$tc('ld-opus.reroute.followUpHelp')" />
                    </span>
                    <button type="button" class="lu-filter" :class="{ 'is--active': followUp === 'recommended' }"
                        :aria-pressed="followUp === 'recommended' ? 'true' : 'false'" @click="setFollowUp('recommended')">
                        {{ $tc('ld-opus.reroute.followUpRecommended') }}
                    </button>
                    <button type="button" class="lu-filter" :class="{ 'is--active': followUp === 'none' }"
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
</sw-modal>`,emits:["close","done","conflict"],props:{jobId:{type:String,required:!0},stepId:{type:String,required:!0},jobNumber:{type:String,default:""}},data(){return{job:null,loading:!1,targets:[],toStationId:null,reasonCode:null,note:"",followUp:"recommended",plan:null,previewLoading:!1,previewError:null,confirmed:!1,busy:!1,error:null,errors:{}}},computed:{step(){var e;return((e=this.job)==null?void 0:e.steps.find(r=>r.id===this.stepId))||null},fromName(){var e,r,t,s;return((r=(e=this.step)==null?void 0:e.station)==null?void 0:r.name)||((s=(t=this.step)==null?void 0:t.process)==null?void 0:s.label)||"–"},targetItems(){return this.targets.filter(e=>{var r,t;return e.active!==!1&&e.id!==((t=(r=this.step)==null?void 0:r.station)==null?void 0:t.id)}).map(e=>({name:e.id,label:e.name,icon:e.icon||(e.dataCheck?"regular-search":"regular-cog"),group:e.processId||"",groupLabel:e.processLabel||""}))},reasonOptions(){return u.map(e=>({value:e,label:this.$tc(`ld-opus.reroute.reasons.${e}`)}))},offersFollowUp(){return!!this.plan&&["back","data_check"].includes(this.plan.case)},noteMissing(){return this.reasonCode==="other"&&!this.note.trim()},canSubmit(){return!this.busy&&!!this.plan&&!this.previewLoading&&!!this.reasonCode&&!this.noteMissing&&this.confirmed}},watch:{reasonCode(){this.errors={...this.errors,reasonCode:null}},note(){this.errors={...this.errors,note:null}}},created(){this.load()},methods:{async load(){this.loading=!0;try{const[e,r]=await Promise.all([a.job(this.jobId),a.rerouteTargets()]);this.job=e,this.targets=r.targets||[]}catch(e){this.error=n(e).detail||this.$tc("ld-opus.errors.load")}finally{this.loading=!1}},kindDesign(e){return p[e.kind]||"off"},fieldError(e){return this.errors[e]?{detail:this.errors[e]}:null},selectTarget(e){!e||e===this.toStationId||(this.toStationId=e,this.followUp="recommended",this.errors={...this.errors,toStationId:null},this.preview())},setFollowUp(e){e!==this.followUp&&(this.followUp=e,this.preview())},async preview(){this.confirmed=!1,this.previewLoading=!0,this.previewError=null,this.plan=null;try{this.plan=await a.reroutePreview(this.stepId,this.toStationId,this.followUp)}catch(e){const{status:r,meta:t,detail:s}=n(e);if(r===409){this.$emit("conflict",e);return}const i=(t==null?void 0:t.errors)||[],l=i.find(o=>o.path==="toStationId");l?this.errors={...this.errors,toStationId:l.message}:this.previewError=i.map(o=>o.message).join(" ")||s||this.$tc("ld-opus.errors.action")}finally{this.previewLoading=!1}},async submit(){if(this.canSubmit){this.busy=!0,this.error=null;try{const e=await a.reroute(this.stepId,{expectedStatus:this.step.status,expectedRevision:this.job.revision??0,toStationId:this.toStationId,reasonCode:this.reasonCode,note:this.note.trim()||null,followUp:this.offersFollowUp?this.followUp:"none"});this.$emit("done",{job:e,toStation:this.plan.toStation})}catch(e){const{status:r,meta:t,detail:s,code:i}=n(e);if(i==="DEMO")this.error=this.$tc("ld-opus.reroute.demo");else if(r===409)this.$emit("conflict",e);else if(r===422){const l=Object.fromEntries(((t==null?void 0:t.errors)||[]).map(o=>[o.path.replace(/^\//,""),o.message]));this.errors=l,this.error=Object.keys(l).some(o=>!["toStationId","reasonCode","note"].includes(o))?((t==null?void 0:t.errors)||[]).map(o=>o.message).join(" "):null}else this.error=s||this.$tc("ld-opus.errors.action")}finally{this.busy=!1}}}}};export{u as REROUTE_REASONS,m as default};
