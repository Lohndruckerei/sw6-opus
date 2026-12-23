import{s as c,f as m}from"./setup-api-DcaEy7dw.js";import h from"./opus-api-B0-mSVX-.js";import{k as d}from"./ld-opus-B4oM3QlY.js";const{Mixin:f}=Shopware,$={template:`
<section class="lu-simulator" :class="{ 'is--compact': compact }">
    <ldd-info-card v-if="!compact" name="setup-simulator" :title="$tc('ld-opus.setup.sim.infoTitle')">
        {{ $tc('ld-opus.setup.sim.infoText') }}
    </ldd-info-card>

    <mt-card :title="compact ? $tc('ld-opus.setup.sim.testTitle') : $tc('ld-opus.setup.sim.inputTitle')" position-identifier="lu-simulator-input">
        <div class="lu-form" :class="{ 'lu-form--grid': !compact }">
            <div class="lu-simulator__job">
                <mt-text-field v-if="canSearchJobs" v-model="jobTerm" :label="$tc('ld-opus.setup.sim.job')" :help-text="$tc('ld-opus.setup.sim.jobHelp')"
                    :placeholder="$tc('ld-opus.search.placeholder')" @keydown.enter.prevent="takeJob" />
                <mt-button v-if="canSearchJobs" variant="secondary" size="small" :disabled="jobTerm.trim().length < 2" @click="takeJob">{{ $tc('ld-opus.setup.sim.takeJob') }}</mt-button>
            </div>
            <p v-if="job" class="ldd-muted">
                {{ $tc('ld-opus.setup.sim.usingJob', 0, { number: job.jobNumber }) }}
                <a href="#" @click.prevent="clearJob">{{ $tc('ld-opus.setup.sim.clearJob') }}</a>
            </p>

            <template v-if="!job">
                <mt-select v-model="config.calculation" :label="$tc('ld-opus.job.calculation')" :help-text="$tc('ld-opus.setup.sim.calculationHelp')"
                    :options="keyOptions('calculation')" />
                <mt-select v-model="config.material" :label="$tc('ld-opus.job.material')" :help-text="$tc('ld-opus.setup.sim.materialHelp')"
                    :options="keyOptions('material')" />
                <mt-number-field v-model="config.widthMm" :min="0" :label="$tc('ld-opus.setup.sim.width')" :help-text="$tc('ld-opus.setup.sim.widthHelp')" />
                <mt-number-field v-model="config.heightMm" :min="0" :label="$tc('ld-opus.setup.sim.height')" :help-text="$tc('ld-opus.setup.sim.heightHelp')" />
                <mt-number-field v-model="config.quantity" number-type="int" :min="1" :label="$tc('ld-opus.job.quantity')" :help-text="$tc('ld-opus.setup.sim.quantityHelp')" />
                <mt-select v-for="group in vocabulary.options" :key="group.group" v-model="config.options[group.group]" :label="group.label"
                    :help-text="$tc('ld-opus.setup.sim.optionHelp', 0, { group: group.label })" :options="optionValues(group)" />
                <mt-select v-model="config.express" :label="$tc('ld-opus.job.express')" :help-text="$tc('ld-opus.setup.sim.expressHelp')" :options="expressOptions" />
                <p v-if="(vocabulary.print || []).length" class="lu-simulator__group">
                    {{ $tc('ld-opus.setup.sim.printGroup') }} <sw-help-text :text="$tc('ld-opus.setup.sim.printGroupHelp')" />
                </p>
                <mt-select v-for="field in vocabulary.print || []" :key="'print-' + field.field" v-model="config.print[field.field]" :label="field.label"
                    :help-text="$tc('ld-opus.setup.sim.printHelp', 0, { field: field.label })" :options="printValues(field)" />
            </template>
        </div>
        <mt-button v-if="!compact" variant="primary" :disabled="isRunning" @click="run">
            <mt-icon name="regular-play" size="14px" /> {{ $tc('ld-opus.setup.sim.run') }}
        </mt-button>
    </mt-card>

    <mt-card v-if="result" :title="$tc('ld-opus.setup.sim.resultTitle')" position-identifier="lu-simulator-result">
        <p v-if="draftRule" class="ldd-muted">{{ $tc('ld-opus.setup.sim.withDraft') }}</p>
        <ol class="lu-simulator__route">
            <li v-for="(step, index) in result.steps" :key="stepKey(step, index)" :class="{ 'is--warn': !step.station }">
                <span class="lu-job-file__pos">{{ index + 1 }}</span>
                <div>
                    <strong v-if="step.station">{{ step.station.name }}</strong>
                    <strong v-else class="lu-simulator__nomachine">{{ $tc('ld-opus.machine.none') }}</strong>
                    <span v-if="step.process" class="ldd-muted"> · {{ step.process.label }}</span>
                    <ldd-chip v-if="step.origin.type === 'rule'" :color="step.origin.draft ? 'c2' : 'c1'" icon="regular-sliders-v"
                        :label="step.origin.ruleName" :title="$tc(step.origin.draft ? 'ld-opus.setup.sim.fromDraft' : 'ld-opus.job.origin.rule')" />
                    <ldd-chip v-else color="c3" icon="regular-list" :label="$tc('ld-opus.setup.sim.fromRoute')" />
                    <div v-if="step.note" class="lu-job-file__note">{{ step.note }}</div>
                    <lu-machine-choice v-if="step.machine || (step.settings && step.settings.length)" :settings="step.settings || []" :machine="step.machine || null" />
                </div>
            </li>
        </ol>
        <p class="ldd-muted">
            {{ $tc('ld-opus.setup.sim.priority', 0, { n: result.priority }) }} ·
            {{ $tc(result.express ? 'ld-opus.setup.sim.expressYes' : 'ld-opus.setup.sim.expressNo') }}
        </p>
        <p v-if="actualText" class="ldd-muted">
            {{ $tc('ld-opus.setup.sim.actualRoute') }} {{ actualText }}
            <template v-if="routeDiffers"> · <strong>{{ $tc('ld-opus.setup.sim.routeDiffers') }}</strong></template>
        </p>

        <details class="lu-simulator__trace" :open="!compact">
            <summary>{{ $tc('ld-opus.setup.sim.traceTitle', result.trace.length, { n: result.trace.length }) }}</summary>
            <ul>
                <li v-for="(entry, index) in result.trace" :key="index" :class="{ 'is--off': !entry.matched }">
                    <ldd-status :state="entry.matched ? 'ok' : 'off'" :label="$tc(entry.matched ? 'ld-opus.setup.sim.matched' : 'ld-opus.setup.sim.notMatched')" />
                    <strong>{{ entry.name }}</strong>
                    <ldd-chip v-if="entry.draft" color="c2" :label="$tc('ld-opus.setup.sim.draft')" />
                    <span class="ldd-muted">· {{ $tc('ld-opus.setup.rules.columnPriority') }} {{ entry.priority }}</span>
                    <ul v-if="entry.actions.length">
                        <li v-for="(action, i) in entry.actions" :key="i">
                            <mt-icon :name="actionIcon(action)" size="12px" />
                            {{ actionText(action) }}
                            <ldd-status v-if="action.reason && orderReasons.includes(action.reason)" :state="action.reason === 'unmapped' ? 'warn' : 'off'"
                                :label="$tc('ld-opus.setup.sim.orderReasons.' + action.reason)" />
                            <span v-if="action.info" class="ldd-muted"> – {{ action.info }}</span>
                        </li>
                    </ul>
                </li>
            </ul>
        </details>
    </mt-card>

    <mt-banner v-if="draftErrors" variant="attention">{{ draftErrors }}</mt-banner>
</section>`,mixins:[f.getByName("notification")],props:{draftRule:{type:Object,default:null},compact:{type:Boolean,default:!1}},data(){return{vocabulary:{calculation:[],material:[],options:[],print:[]},config:{calculation:"folie",material:"",widthMm:500,heightMm:300,quantity:50,options:{},print:{sides:"",white:"",whiteOrder:""},express:"auto"},jobTerm:"",job:null,result:null,draftErrors:null,isRunning:!1,timer:null,orderReasons:["unmapped","order_value_ignored","order_value_missing"]}},computed:{canSearchJobs(){return Shopware.Service("acl").can("ld_opus.viewer")},expressOptions(){return[{value:"auto",label:this.$tc("ld-opus.setup.sim.expressAuto")},{value:"yes",label:this.$tc("ld-opus.setup.sim.expressYes")},{value:"no",label:this.$tc("ld-opus.setup.sim.expressNo")}]},request(){const t={};if(this.job)t.jobId=this.job.id;else{const e=this.config,s={calculation:e.calculation?{key:e.calculation}:null,material:e.material?{key:e.material}:null,format:e.widthMm>0&&e.heightMm>0?{widthMm:Number(e.widthMm),heightMm:Number(e.heightMm)}:null,options:Object.entries(e.options).filter(([,l])=>l).map(([l,r])=>({group:l,value:r}))},i=Object.fromEntries(Object.entries(e.print).map(([l,r])=>[l,r===""?null:r]));Object.values(i).some(l=>l!==null)&&(s.print=i),Object.assign(t,{configuration:s,quantity:Math.max(1,Number(e.quantity)||1),express:e.express==="auto"?null:e.express==="yes"})}return this.draftRule&&(t.draftRule=this.draftRule),t},actualList(){var t,e;return Array.isArray((t=this.result)==null?void 0:t.actualSteps)?this.result.actualSteps.map(s=>{var i,l,r,o;return{id:((i=s.station)==null?void 0:i.id)||`p:${(l=s.process)==null?void 0:l.id}`,text:((r=s.station)==null?void 0:r.shortName)||`${((o=s.process)==null?void 0:o.label)||"?"} (${this.$tc("ld-opus.machine.noneShort")})`}}):(((e=this.result)==null?void 0:e.actualRoute)||[]).map(s=>({id:s.id,text:s.shortName}))},actualText(){return this.actualList.map(t=>t.text).join(" → ")},routeDiffers(){const t=this.actualList.map(e=>e.id).join();return t&&t!==this.result.steps.map(e=>{var s,i;return((s=e.station)==null?void 0:s.id)||`p:${(i=e.process)==null?void 0:i.id}`}).join()}},watch:{request:{deep:!0,handler(){this.compact&&(window.clearTimeout(this.timer),this.timer=window.setTimeout(()=>this.run(),400))}}},async created(){var t;try{this.vocabulary=(await c.conditions()).vocabulary;const e=(s,i)=>{var l;return(l=this.vocabulary.options.find(r=>r.group===s))!=null&&l.values.some(r=>r.key===i)?i:""};this.config.options=Object.fromEntries(this.vocabulary.options.map(s=>[s.group,""])),Object.assign(this.config.options,{laminat:e("laminat","glaenzend"),schnitt:e("schnitt","freiform")}),this.config.material=((t=this.vocabulary.material[0])==null?void 0:t.key)||""}catch{}this.compact&&this.run()},beforeUnmount(){window.clearTimeout(this.timer)},methods:{keyOptions(t){return[{value:"",label:this.$tc("ld-opus.setup.sim.none")},...(this.vocabulary[t]||[]).map(e=>({value:e.key,label:e.label}))]},printValues(t){return[{value:"",label:this.$tc("ld-opus.setup.sim.printNone")},...t.values.map(e=>({value:e.key,label:e.label}))]},optionValues(t){return[{value:"",label:this.$tc("ld-opus.setup.sim.none")},...t.values.map(e=>({value:e.key,label:e.label}))]},async takeJob(){try{const{items:t}=await h.search(this.jobTerm.trim());if(!t.length){this.createNotificationInfo({message:this.$tc("ld-opus.search.none",0,{term:this.jobTerm.trim()})});return}this.job=t[0],this.run()}catch(t){this.createNotificationError({message:d(t).detail||this.$tc("ld-opus.errors.load")})}},clearJob(){this.job=null,this.jobTerm="",this.run()},async run(){this.isRunning=!0;try{this.result=this.withNames(await c.simulate(this.request)),this.draftErrors=null}catch(t){const{status:e,detail:s}=d(t);e===422&&this.draftRule?this.draftErrors=Object.values(m(t,"draftRule/")).join(" · ")||s:this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.isRunning=!1}},withNames(t){const e=s=>{if(!s||!s.key)return s;if(s.type==="material"){const r=(this.vocabulary.material||[]).find(o=>o.key===s.key);return{...s,label:s.label||(r==null?void 0:r.label)||null}}const i=(this.vocabulary.options||[]).find(r=>r.group===s.group),l=i==null?void 0:i.values.find(r=>r.key===s.key);return{...s,groupLabel:s.groupLabel||(i==null?void 0:i.label)||null,label:s.label||(l==null?void 0:l.label)||null}};return(t.trace||[]).forEach(s=>(s.actions||[]).forEach(i=>{var l,r;i.orderValue&&(i.orderValue=e(i.orderValue)),(r=(l=i.setting)==null?void 0:l.origin)!=null&&r.orderSource&&(i.setting.origin.orderSource=e(i.setting.origin.orderSource))})),(t.steps||[]).forEach(s=>(s.settings||[]).forEach(i=>{var l;(l=i.origin)!=null&&l.orderSource&&(i.origin.orderSource=e(i.origin.orderSource))})),t},stepKey(t,e){var s,i;return`${e}-${((s=t.station)==null?void 0:s.id)||""}-${((i=t.process)==null?void 0:i.id)||""}`},actionIcon(t){return t.reason==="unmapped"?"regular-exclamation-triangle":t.applied?"regular-checkmark-s":"regular-times-circle"},orderText(t){return t?`${t.type==="material"?this.$tc("ld-opus.machine.origin.orderMaterial"):t.groupLabel||t.group}: ${t.label||t.key}`:this.$tc("ld-opus.setup.sim.orderNone")},actionText(t){var i,l,r,o,a,n;if(t.type==="setSettingFromOrder"){const u=((i=t.process)==null?void 0:i.label)||"?",p=this.orderText(t.orderValue);return t.setting?this.$tc("ld-opus.setup.sim.actions.setSettingFromOrder",0,{process:u,setting:t.setting.label,value:t.setting.valueLabel,order:p}):this.$tc("ld-opus.setup.sim.actions.setSettingFromOrderNone",0,{process:u,order:p})}const e=`ld-opus.setup.sim.actions.${t.type}`,s=this.$tc(e,0,{station:((l=t.station)==null?void 0:l.name)||"?",with:((r=t.withStation)==null?void 0:r.name)||"?",process:((o=t.process)==null?void 0:o.label)||"?",setting:((a=t.setting)==null?void 0:a.label)||"?",value:((n=t.setting)==null?void 0:n.valueLabel)||"?"});return s===e?t.type:s}}};export{$ as default};
