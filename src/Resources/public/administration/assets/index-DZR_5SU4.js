import p from"./opus-api-xbI6gr2k.js";import{l as u}from"./ld-opus-7PrVPL0E.js";const{Mixin:c}=Shopware,n="auto",h="later",f={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="default" @modal-close="$emit('close')">
    <mt-loader v-if="isLoading" />
    <p v-if="error" class="lu-form__error" role="alert">{{ error }}</p>
    <template v-if="plan && !failed.length">
        <p v-if="!steps.length">{{ $tc('ld-opus.relocate.nothing') }}</p>
        <p v-else-if="!options.length">{{ $tc('ld-opus.relocate.noOther') }}</p>
        <template v-else>
            <p v-if="intro" class="lu-finish__text">{{ intro }}</p>
            <p v-if="gangAdded" class="ldd-muted">{{ $tc('ld-opus.relocate.gangAdded', gangAdded, { n: gangAdded }) }}</p>
            <ldd-choice-list v-model="target" :label="$tc('ld-opus.relocate.where', steps.length, { n: steps.length })" :options="options" :disabled="busy" />
            <ul class="lu-bulk__list" :aria-label="$tc('ld-opus.relocate.list')">
                <li v-for="step in steps" :key="step.stepId">
                    <strong>{{ step.job.jobNumber }}</strong>
                    <span class="ldd-muted">{{ step.job.label }}</span>
                    <span>→ {{ targetName(step) }}</span>
                </li>
            </ul>
            <p v-if="missing" class="lu-relocate__missing">
                <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ $tc('ld-opus.relocate.noMachine', missing, { n: missing }) }}
            </p>
        </template>
    </template>
    <template v-if="failed.length">
        <p>{{ $tc('ld-opus.relocate.partial', failed.length, { n: failed.length, done: moved }) }}</p>
        <ul class="lu-bulk__list lu-bulk__list--skipped">
            <li v-for="entry in failed" :key="entry.stepId">
                <mt-icon name="regular-minus-circle" size="12px" />
                <strong>{{ entry.number }}</strong> <span>{{ entry.message }}</span>
            </li>
        </ul>
    </template>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="busy" @click="$emit('close')">
            {{ $tc(failed.length ? 'ld-opus.setup.close' : 'global.default.cancel') }}
        </mt-button>
        <mt-button v-if="failed.length" variant="primary" size="small" @click="load">{{ $tc('ld-opus.relocate.again') }}</mt-button>
        <mt-button v-else variant="primary" size="small" :disabled="busy || !movable.length" :is-loading="busy" @click="save">
            {{ $tc(button || 'ld-opus.relocate.button', movable.length, { n: movable.length }) }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[c.getByName("notification"),c.getByName("ldd-design")],emits:["close","done","changed"],props:{stationId:{type:String,required:!0},stationName:{type:String,required:!0},stepIds:{type:Array,default:null},intro:{type:String,default:""},button:{type:String,default:""}},data(){return{plan:null,isLoading:!1,busy:!1,error:null,target:n,failed:[],moved:0}},computed:{title(){return this.$tc("ld-opus.relocate.title",0,{station:this.stationName})},steps(){var e;const t=((e=this.plan)==null?void 0:e.steps)||[];if(!this.stepIds)return t;const s=new Set(t.filter(i=>i.gangId&&this.stepIds.includes(i.stepId)).map(i=>i.gangId));return t.filter(i=>this.stepIds.includes(i.stepId)||s.has(i.gangId))},gangAdded(){return this.stepIds?this.steps.filter(t=>!this.stepIds.includes(t.stepId)).length:0},options(){const t=new Map;this.steps.forEach(e=>e.machines.forEach(i=>{const a=t.get(i.station.id)||{machine:i,count:0,issues:new Map};a.count+=1,i.issues.forEach(l=>a.issues.set(l.message,(a.issues.get(l.message)||0)+1)),t.set(i.station.id,a)}));const s=[];return this.steps.some(e=>e.suggestedStationId)&&s.push({value:n,title:this.$tc("ld-opus.relocate.auto"),tags:[this.$tc("ld-opus.route.suggested")]}),t.forEach(({machine:e,count:i,issues:a},l)=>{const o=[...a].map(([r,d])=>this.steps.length>1?this.$tc("ld-opus.relocate.issue",d,{n:d,message:r}):r);i<this.steps.length&&o.push(this.$tc("ld-opus.relocate.notForAll",i,{n:i,all:this.steps.length})),s.push({value:l,title:e.station.name,meta:this.$tc("ld-opus.route.waiting",e.waiting,{n:e.waiting}),warnings:o})}),this.steps.every(e=>!e.ready)&&s.push({value:h,title:this.$tc("ld-opus.relocate.later")}),s},movable(){return this.steps.map(t=>({step:t,to:this.targetOf(t)})).filter(({to:t})=>t!==void 0).map(({step:t,to:s})=>({stepId:t.stepId,toStationId:s,expectedRevision:t.revision,...s&&!t.machines.find(e=>e.station.id===s).suitable?{confirmUnsuitable:!0}:{}}))},missing(){return this.steps.length-this.movable.length}},created(){this.load()},methods:{async load(){var t;this.isLoading=!0,this.error=null,this.failed=[];try{this.plan=await p.relocatePreview(this.stationId),this.options.some(s=>s.value===this.target)||(this.target=((t=this.options[0])==null?void 0:t.value)??n)}catch(s){this.error=u(s).detail||this.$tc("ld-opus.errors.load")}finally{this.isLoading=!1}},targetOf(t){if(this.target===h)return null;const s=this.target===n?t.suggestedStationId:this.target;return t.machines.some(e=>e.station.id===s)?s:void 0},targetName(t){var e;const s=this.targetOf(t);return s===null?this.$tc("ld-opus.relocate.later"):((e=t.machines.find(i=>i.station.id===s))==null?void 0:e.station.name)||this.$tc("ld-opus.relocate.stays")},async save(){this.busy=!0,this.error=null;try{const t=this.steps.length,s=Object.fromEntries(this.steps.map(l=>[l.stepId,l.job.jobNumber])),{results:e,openWork:i}=await p.relocate(this.stationId,this.movable),a=e.filter(l=>l.result!=="moved");if(this.moved=e.length-a.length,this.moved&&(this.createNotificationSuccess({message:this.$tc("ld-opus.relocate.done",this.moved,{n:this.moved})}),this.$emit("changed")),a.length){this.failed=a.map(l=>({stepId:l.stepId,number:s[l.stepId],message:l.message}));return}this.$emit("done",{openWork:i,complete:this.moved===t})}catch(t){const{detail:s,meta:e}=u(t);this.error=((e==null?void 0:e.errors)||[]).map(i=>i.message).join(" ")||s||this.$tc("ld-opus.errors.action")}finally{this.busy=!1}}}};export{f as default};
