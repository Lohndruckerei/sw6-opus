import{s as c,f as d}from"./setup-api-ClTN-9LW.js";import{a as m,o as h}from"./opus-api-CLGOd-pN.js";import"./ld-opus-C4OGX6VJ.js";const{Mixin:f}=Shopware,v={template:`
<section class="lu-simulator" :class="{ 'is--compact': compact }">
    <lu-info-card v-if="!compact" name="setup-simulator" :title="$tc('ld-opus.setup.sim.infoTitle')">
        {{ $tc('ld-opus.setup.sim.infoText') }}
    </lu-info-card>

    <mt-card :title="compact ? $tc('ld-opus.setup.sim.testTitle') : $tc('ld-opus.setup.sim.inputTitle')" position-identifier="lu-simulator-input">
        <div class="lu-form" :class="{ 'lu-form--grid': !compact }">
            <div class="lu-simulator__job">
                <mt-text-field v-model="jobTerm" :label="$tc('ld-opus.setup.sim.job')" :help-text="$tc('ld-opus.setup.sim.jobHelp')"
                    :placeholder="$tc('ld-opus.search.placeholder')" @keydown.enter.prevent="takeJob" />
                <mt-button variant="secondary" size="small" :disabled="jobTerm.trim().length < 2" @click="takeJob">{{ $tc('ld-opus.setup.sim.takeJob') }}</mt-button>
            </div>
            <p v-if="job" class="lu-muted">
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
            </template>
        </div>
        <mt-button v-if="!compact" variant="primary" :disabled="isRunning" @click="run">
            <mt-icon name="regular-play" size="14px" /> {{ $tc('ld-opus.setup.sim.run') }}
        </mt-button>
    </mt-card>

    <mt-card v-if="result" :title="$tc('ld-opus.setup.sim.resultTitle')" position-identifier="lu-simulator-result">
        <p v-if="draftRule" class="lu-muted">{{ $tc('ld-opus.setup.sim.withDraft') }}</p>
        <ol class="lu-simulator__route">
            <li v-for="(step, index) in result.steps" :key="stepKey(step, index)" :class="{ 'is--warn': !step.station }">
                <span class="lu-job-file__pos">{{ index + 1 }}</span>
                <div>
                    <strong v-if="step.station">{{ step.station.name }}</strong>
                    <strong v-else class="lu-simulator__nomachine">{{ $tc('ld-opus.machine.none') }}</strong>
                    <span v-if="step.process" class="lu-muted"> · {{ step.process.label }}</span>
                    <lu-chip v-if="step.origin.type === 'rule'" :color="step.origin.draft ? 'c2' : 'c1'" icon="regular-sliders-v"
                        :label="step.origin.ruleName" :title="$tc(step.origin.draft ? 'ld-opus.setup.sim.fromDraft' : 'ld-opus.job.origin.rule')" />
                    <lu-chip v-else color="c3" icon="regular-list" :label="$tc('ld-opus.setup.sim.fromRoute')" />
                    <div v-if="step.note" class="lu-job-file__note">{{ step.note }}</div>
                    <lu-machine-choice v-if="step.machine || (step.settings && step.settings.length)" :settings="step.settings || []" :machine="step.machine || null" />
                </div>
            </li>
        </ol>
        <p class="lu-muted">
            {{ $tc('ld-opus.setup.sim.priority', 0, { n: result.priority }) }} ·
            {{ $tc(result.express ? 'ld-opus.setup.sim.expressYes' : 'ld-opus.setup.sim.expressNo') }}
        </p>
        <p v-if="actualText" class="lu-muted">
            {{ $tc('ld-opus.setup.sim.actualRoute') }} {{ actualText }}
            <template v-if="routeDiffers"> · <strong>{{ $tc('ld-opus.setup.sim.routeDiffers') }}</strong></template>
        </p>

        <details class="lu-simulator__trace" :open="!compact">
            <summary>{{ $tc('ld-opus.setup.sim.traceTitle', result.trace.length, { n: result.trace.length }) }}</summary>
            <ul>
                <li v-for="(entry, index) in result.trace" :key="index" :class="{ 'is--off': !entry.matched }">
                    <lu-status :state="entry.matched ? 'ok' : 'off'" :label="$tc(entry.matched ? 'ld-opus.setup.sim.matched' : 'ld-opus.setup.sim.notMatched')" />
                    <strong>{{ entry.name }}</strong>
                    <lu-chip v-if="entry.draft" color="c2" :label="$tc('ld-opus.setup.sim.draft')" />
                    <span class="lu-muted">· {{ $tc('ld-opus.setup.rules.columnPriority') }} {{ entry.priority }}</span>
                    <ul v-if="entry.actions.length">
                        <li v-for="(action, i) in entry.actions" :key="i">
                            <mt-icon :name="actionIcon(action)" size="12px" />
                            {{ actionText(action) }}
                            <lu-status v-if="action.reason && orderReasons.includes(action.reason)" :state="action.reason === 'unmapped' ? 'warn' : 'off'"
                                :label="$tc('ld-opus.setup.sim.orderReasons.' + action.reason)" />
                            <span v-if="action.info" class="lu-muted"> – {{ action.info }}</span>
                        </li>
                    </ul>
                </li>
            </ul>
        </details>
    </mt-card>

    <mt-banner v-if="draftErrors" variant="attention">{{ draftErrors }}</mt-banner>
</section>`,mixins:[f.getByName("notification")],props:{draftRule:{type:Object,default:null},compact:{type:Boolean,default:!1}},data(){return{vocabulary:{calculation:[],material:[],options:[]},config:{calculation:"folie",material:"",widthMm:500,heightMm:300,quantity:50,options:{},express:"auto"},jobTerm:"",job:null,result:null,draftErrors:null,isRunning:!1,timer:null,orderReasons:["unmapped","order_value_ignored","order_value_missing"]}},computed:{expressOptions(){return[{value:"auto",label:this.$tc("ld-opus.setup.sim.expressAuto")},{value:"yes",label:this.$tc("ld-opus.setup.sim.expressYes")},{value:"no",label:this.$tc("ld-opus.setup.sim.expressNo")}]},request(){const t={};if(this.job)t.jobId=this.job.id;else{const e=this.config,s={calculation:e.calculation?{key:e.calculation}:null,material:e.material?{key:e.material}:null,format:e.widthMm>0&&e.heightMm>0?{widthMm:Number(e.widthMm),heightMm:Number(e.heightMm)}:null,options:Object.entries(e.options).filter(([,i])=>i).map(([i,o])=>({group:i,value:o}))};Object.assign(t,{configuration:s,quantity:Math.max(1,Number(e.quantity)||1),express:e.express==="auto"?null:e.express==="yes"})}return this.draftRule&&(t.draftRule=this.draftRule),t},actualList(){var t,e;return Array.isArray((t=this.result)==null?void 0:t.actualSteps)?this.result.actualSteps.map(s=>{var i,o,l,a;return{id:((i=s.station)==null?void 0:i.id)||`p:${(o=s.process)==null?void 0:o.id}`,text:((l=s.station)==null?void 0:l.shortName)||`${((a=s.process)==null?void 0:a.label)||"?"} (${this.$tc("ld-opus.machine.noneShort")})`}}):(((e=this.result)==null?void 0:e.actualRoute)||[]).map(s=>({id:s.id,text:s.shortName}))},actualText(){return this.actualList.map(t=>t.text).join(" → ")},routeDiffers(){const t=this.actualList.map(e=>e.id).join();return t&&t!==this.result.steps.map(e=>{var s,i;return((s=e.station)==null?void 0:s.id)||`p:${(i=e.process)==null?void 0:i.id}`}).join()}},watch:{request:{deep:!0,handler(){this.compact&&(window.clearTimeout(this.timer),this.timer=window.setTimeout(()=>this.run(),400))}}},async created(){var t;try{this.vocabulary=(await c.conditions()).vocabulary;const e=(s,i)=>{var o;return(o=this.vocabulary.options.find(l=>l.group===s))!=null&&o.values.some(l=>l.key===i)?i:""};this.config.options=Object.fromEntries(this.vocabulary.options.map(s=>[s.group,""])),Object.assign(this.config.options,{laminat:e("laminat","glaenzend"),schnitt:e("schnitt","freiform")}),this.config.material=((t=this.vocabulary.material[0])==null?void 0:t.key)||""}catch{}this.compact&&this.run()},beforeUnmount(){window.clearTimeout(this.timer)},methods:{keyOptions(t){return[{value:"",label:this.$tc("ld-opus.setup.sim.none")},...(this.vocabulary[t]||[]).map(e=>({value:e.key,label:e.label}))]},optionValues(t){return[{value:"",label:this.$tc("ld-opus.setup.sim.none")},...t.values.map(e=>({value:e.key,label:e.label}))]},async takeJob(){try{const{items:t}=await h.search(this.jobTerm.trim());if(!t.length){this.createNotificationInfo({message:this.$tc("ld-opus.search.none",0,{term:this.jobTerm.trim()})});return}this.job=t[0],this.run()}catch(t){this.createNotificationError({message:m(t).detail||this.$tc("ld-opus.errors.load")})}},clearJob(){this.job=null,this.jobTerm="",this.run()},async run(){this.isRunning=!0;try{this.result=await c.simulate(this.request),this.draftErrors=null}catch(t){const{status:e,detail:s}=m(t);e===422&&this.draftRule?this.draftErrors=Object.values(d(t,"draftRule/")).join(" · ")||s:this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.isRunning=!1}},stepKey(t,e){var s,i;return`${e}-${((s=t.station)==null?void 0:s.id)||""}-${((i=t.process)==null?void 0:i.id)||""}`},actionIcon(t){return t.reason==="unmapped"?"regular-exclamation-triangle":t.applied?"regular-checkmark-s":"regular-times-circle"},orderText(t){return t?`${t.type==="material"?this.$tc("ld-opus.machine.origin.orderMaterial"):t.groupLabel||t.group}: ${t.label||t.key}`:this.$tc("ld-opus.setup.sim.orderNone")},actionText(t){var i,o,l,a,r,u;if(t.type==="setSettingFromOrder"){const n=((i=t.process)==null?void 0:i.label)||"?",p=this.orderText(t.orderValue);return t.setting?this.$tc("ld-opus.setup.sim.actions.setSettingFromOrder",0,{process:n,setting:t.setting.label,value:t.setting.valueLabel,order:p}):this.$tc("ld-opus.setup.sim.actions.setSettingFromOrderNone",0,{process:n,order:p})}const e=`ld-opus.setup.sim.actions.${t.type}`,s=this.$tc(e,0,{station:((o=t.station)==null?void 0:o.name)||"?",with:((l=t.withStation)==null?void 0:l.name)||"?",process:((a=t.process)==null?void 0:a.label)||"?",setting:((r=t.setting)==null?void 0:r.label)||"?",value:((u=t.setting)==null?void 0:u.valueLabel)||"?"});return s===e?t.type:s}}};export{v as default};
