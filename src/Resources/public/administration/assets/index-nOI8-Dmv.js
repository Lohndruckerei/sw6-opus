import n,{apiError as p}from"./opus-api-DHS-tsPd.js";import"./ld-opus-DgQ8hA9Y.js";const d=["reprint","data_error","other_machine","packing_error","other"],u={new_target:"ok",new_follow_up:"ok",reused_target:"ok",skipped:"off"},m={template:`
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
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","done","conflict"],props:{jobId:{type:String,required:!0},stepId:{type:String,required:!0},jobNumber:{type:String,default:""},presetStationId:{type:String,default:null},presetReason:{type:String,default:null},presetNote:{type:String,default:null}},data(){return{job:null,loading:!1,targets:[],toStationId:null,reasonCode:this.presetReason,note:this.presetNote||"",followUp:"recommended",plan:null,previewLoading:!1,previewError:null,confirmed:!1,busy:!1,error:null,errors:{}}},computed:{step(){var e;return((e=this.job)==null?void 0:e.steps.find(t=>t.id===this.stepId))||null},fromName(){var e,t,r,o;return((t=(e=this.step)==null?void 0:e.station)==null?void 0:t.name)||((o=(r=this.step)==null?void 0:r.process)==null?void 0:o.label)||"–"},targetItems(){return this.targets.filter(e=>{var t,r;return e.active!==!1&&e.id!==((r=(t=this.step)==null?void 0:t.station)==null?void 0:r.id)}).map(e=>({name:e.id,label:e.name,icon:e.icon||(e.dataCheck?"regular-search":"regular-cog"),group:e.processId||"",groupLabel:e.processLabel||""}))},reasonOptions(){return d.map(e=>({value:e,label:this.$tc(`ld-opus.reroute.reasons.${e}`)}))},offersFollowUp(){return!!this.plan&&["back","data_check"].includes(this.plan.case)},noteMissing(){return this.reasonCode==="other"&&!this.note.trim()},canSubmit(){return!this.busy&&!!this.plan&&!this.previewLoading&&!!this.reasonCode&&!this.noteMissing&&this.confirmed}},watch:{reasonCode(){this.errors={...this.errors,reasonCode:null}},note(){this.errors={...this.errors,note:null}}},created(){this.load()},methods:{async load(){this.loading=!0;try{const[e,t]=await Promise.all([n.job(this.jobId),n.rerouteTargets()]);this.job=e,this.targets=t.targets||[],this.presetStationId&&this.targetItems.some(r=>r.name===this.presetStationId)&&this.selectTarget(this.presetStationId)}catch(e){this.error=p(e).detail||this.$tc("ld-opus.errors.load")}finally{this.loading=!1}},kindDesign(e){return u[e.kind]||"off"},fieldError(e){return this.errors[e]?{detail:this.errors[e]}:null},selectTarget(e){!e||e===this.toStationId||(this.toStationId=e,this.followUp="recommended",this.errors={...this.errors,toStationId:null},this.preview())},setFollowUp(e){e!==this.followUp&&(this.followUp=e,this.preview())},async preview(){this.confirmed=!1,this.previewLoading=!0,this.previewError=null,this.plan=null;try{this.plan=await n.reroutePreview(this.stepId,this.toStationId,this.followUp)}catch(e){const{status:t,meta:r,detail:o}=p(e);if(t===409){this.previewLoading=!1,this.$emit("conflict",e);return}const i=(r==null?void 0:r.errors)||[],a=i.find(s=>s.path==="toStationId");a?this.errors={...this.errors,toStationId:a.message}:this.previewError=i.map(s=>s.message).join(" ")||o||this.$tc("ld-opus.errors.action")}finally{this.previewLoading=!1}},async submit(){if(!this.canSubmit)return;this.busy=!0,this.error=null;let e=null;try{e=await n.reroute(this.stepId,{expectedStatus:this.step.status,expectedRevision:this.job.revision??0,toStationId:this.toStationId,reasonCode:this.reasonCode,note:this.note.trim()||null,followUp:this.offersFollowUp?this.followUp:"none"})}catch(t){this.busy=!1;const{status:r,meta:o,detail:i,code:a}=p(t);if(a==="DEMO")this.error=this.$tc("ld-opus.reroute.demo");else if(r===409)this.$emit("conflict",t);else if(r===422){const s=Object.fromEntries(((o==null?void 0:o.errors)||[]).map(l=>[l.path.replace(/^\//,""),l.message]));this.errors=s,this.error=Object.keys(s).some(l=>!["toStationId","reasonCode","note"].includes(l))?((o==null?void 0:o.errors)||[]).map(l=>l.message).join(" "):null}else this.error=i||this.$tc("ld-opus.errors.action");return}this.busy=!1,this.$emit("done",{job:e,toStation:this.plan.toStation})}}};export{d as REROUTE_REASONS,m as default};
