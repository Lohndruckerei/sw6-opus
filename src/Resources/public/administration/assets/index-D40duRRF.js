import{s as a,f as u}from"./setup-api-B2IfOT3K.js";import{a as r,o as n}from"./opus-api-Cd7TKy-6.js";import"./ld-opus-DvmkxrVu.js";const{Mixin:p}=Shopware,h={template:`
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
            <li v-for="(step, index) in result.steps" :key="step.station.id">
                <span class="lu-job-file__pos">{{ index + 1 }}</span>
                <div>
                    <strong>{{ step.station.name }}</strong>
                    <lu-chip v-if="step.origin.type === 'rule'" :color="step.origin.draft ? 'c2' : 'c1'" icon="regular-sliders-v"
                        :label="step.origin.ruleName" :title="$tc(step.origin.draft ? 'ld-opus.setup.sim.fromDraft' : 'ld-opus.job.origin.rule')" />
                    <div v-if="step.note" class="lu-job-file__note">{{ step.note }}</div>
                </div>
            </li>
        </ol>
        <p class="lu-muted">
            {{ $tc('ld-opus.setup.sim.priority', 0, { n: result.priority }) }} ·
            {{ $tc(result.express ? 'ld-opus.setup.sim.expressYes' : 'ld-opus.setup.sim.expressNo') }}
        </p>
        <p v-if="result.actualRoute" class="lu-muted">
            {{ $tc('ld-opus.setup.sim.actualRoute') }} {{ result.actualRoute.map((s) => s.shortName).join(' → ') }}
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
                            <mt-icon :name="action.applied ? 'regular-checkmark-s' : 'regular-times-circle'" size="12px" />
                            {{ actionText(action) }}
                            <span v-if="action.info" class="lu-muted"> – {{ action.info }}</span>
                        </li>
                    </ul>
                </li>
            </ul>
        </details>
    </mt-card>

    <mt-banner v-if="draftErrors" variant="attention">{{ draftErrors }}</mt-banner>
</section>`,mixins:[p.getByName("notification")],props:{draftRule:{type:Object,default:null},compact:{type:Boolean,default:!1}},data(){return{vocabulary:{calculation:[],material:[],options:[]},config:{calculation:"folie",material:"",widthMm:500,heightMm:300,quantity:50,options:{},express:"auto"},jobTerm:"",job:null,result:null,draftErrors:null,isRunning:!1,timer:null}},computed:{expressOptions(){return[{value:"auto",label:this.$tc("ld-opus.setup.sim.expressAuto")},{value:"yes",label:this.$tc("ld-opus.setup.sim.expressYes")},{value:"no",label:this.$tc("ld-opus.setup.sim.expressNo")}]},request(){const e={};if(this.job)e.jobId=this.job.id;else{const t=this.config,s={calculation:t.calculation?{key:t.calculation}:null,material:t.material?{key:t.material}:null,format:t.widthMm>0&&t.heightMm>0?{widthMm:Number(t.widthMm),heightMm:Number(t.heightMm)}:null,options:Object.entries(t.options).filter(([,i])=>i).map(([i,l])=>({group:i,value:l}))};Object.assign(e,{configuration:s,quantity:Math.max(1,Number(t.quantity)||1),express:t.express==="auto"?null:t.express==="yes"})}return this.draftRule&&(e.draftRule=this.draftRule),e},routeDiffers(){var t;const e=(((t=this.result)==null?void 0:t.actualRoute)||[]).map(s=>s.id).join();return e&&e!==this.result.steps.map(s=>s.station.id).join()}},watch:{request:{deep:!0,handler(){this.compact&&(window.clearTimeout(this.timer),this.timer=window.setTimeout(()=>this.run(),400))}}},async created(){var e;try{this.vocabulary=(await a.conditions()).vocabulary;const t=(s,i)=>{var l;return(l=this.vocabulary.options.find(o=>o.group===s))!=null&&l.values.some(o=>o.key===i)?i:""};this.config.options=Object.fromEntries(this.vocabulary.options.map(s=>[s.group,""])),Object.assign(this.config.options,{laminat:t("laminat","glaenzend"),schnitt:t("schnitt","freiform")}),this.config.material=((e=this.vocabulary.material[0])==null?void 0:e.key)||""}catch{}this.compact&&this.run()},beforeUnmount(){window.clearTimeout(this.timer)},methods:{keyOptions(e){return[{value:"",label:this.$tc("ld-opus.setup.sim.none")},...(this.vocabulary[e]||[]).map(t=>({value:t.key,label:t.label}))]},optionValues(e){return[{value:"",label:this.$tc("ld-opus.setup.sim.none")},...e.values.map(t=>({value:t.key,label:t.label}))]},async takeJob(){try{const{items:e}=await n.search(this.jobTerm.trim());if(!e.length){this.createNotificationInfo({message:this.$tc("ld-opus.search.none",0,{term:this.jobTerm.trim()})});return}this.job=e[0],this.run()}catch(e){this.createNotificationError({message:r(e).detail||this.$tc("ld-opus.errors.load")})}},clearJob(){this.job=null,this.jobTerm="",this.run()},async run(){this.isRunning=!0;try{this.result=await a.simulate(this.request),this.draftErrors=null}catch(e){const{status:t,detail:s}=r(e);t===422&&this.draftRule?this.draftErrors=Object.values(u(e,"draftRule/")).join(" · ")||s:this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.isRunning=!1}},actionText(e){var i,l;const t=((i=e.station)==null?void 0:i.name)||"?",s=((l=e.withStation)==null?void 0:l.name)||"?";return this.$tc(`ld-opus.setup.sim.actions.${e.type}`,0,{station:t,with:s})}}};export{h as default};
