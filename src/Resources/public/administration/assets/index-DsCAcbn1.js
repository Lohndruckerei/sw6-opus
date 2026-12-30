import h from"./opus-api-Di38q7JN.js";import{l as p}from"./ld-opus-DU73LtXn.js";const{Mixin:g}=Shopware,v=250,u=t=>t.id||t.ref,c=(t,e)=>(t??null)===(e??null),w={template:`
<div class="lu-route">
    <mt-loader v-if="!view && isLoading" />
    <p v-if="loadError" class="lu-route__failed">
        {{ loadError }}
        <a href="#" @click.prevent="load()">{{ $tc('ld-opus.station.reload') }}</a>
    </p>
    <template v-if="view">
        <!-- erst auf Klick offen, damit der Weg ohne Scrollen zu sehen ist (Gesamttest G5) -->
        <div v-if="editable && !writingAll" class="lu-route__all-closed">
            <p v-if="jobInstruction" class="lu-route__all-text">
                <mt-icon name="regular-exclamation-circle" size="16px" />
                <span><strong>{{ $tc('ld-opus.route.instructionAll') }}:</strong> {{ jobInstruction }}</span>
            </p>
            <mt-button size="small" variant="secondary" :disabled="saving" @click="writeAll">
                <mt-icon name="regular-pencil-s" size="12px" /> {{ $tc(jobInstruction ? 'ld-opus.route.instructionAllEdit' : 'ld-opus.route.instructionAllAdd') }}
            </mt-button>
        </div>
        <mt-textarea
            v-if="editable && writingAll"
            class="lu-route__all"
            :model-value="jobInstruction"
            :label="$tc('ld-opus.route.instructionAll')"
            :help-text="$tc('ld-opus.route.instructionAllHelp')"
            :placeholder="$tc('ld-opus.route.instructionAllPlaceholder')"
            :maxlength="1000"
            @update:model-value="setJobInstruction"
        />

        <ldd-route
            v-model:open="open"
            :steps="rows"
            :editable="editable"
            :access-reason="accessReason"
            :instruction="editable ? '' : jobInstruction"
            :warnings="hints"
            :next-label="nextLabel"
            :confirmable="false"
            :dirty="dirty"
            :busy="busy || saving"
            :error="error"
            @confirm="confirm"
            @save="save()"
            @discard="discard"
            @move="reorder"
            @drop="drop"
        >
            <template #edit="{ step }">
                <div class="lu-route__edit">
                    <ldd-choice-list
                        v-if="may(step.key, 'station') && stepOf(step.key).machines.length"
                        :model-value="stationId(step.key)"
                        :label="$tc('ld-opus.route.machine')"
                        :options="machineOptions(step.key)"
                        @update:model-value="setStation(step.key, $event)"
                    />
                    <div v-if="may(step.key, 'settings') && stepOf(step.key).fields.length" class="lu-route__fields">
                        <div v-for="field in stepOf(step.key).fields" :key="field.key">
                            <lu-setting-value
                                :setting-type="field"
                                :model-value="fieldValue(step.key, field)"
                                :label="field.label"
                                :help-text="field.helpText || $tc('ld-opus.route.fieldHelp', 0, { name: field.label })"
                                @update:model-value="setField(step.key, field, $event)"
                            />
                            <p v-if="field.deviation" class="lu-route__ordered">
                                {{ $tc('ld-opus.route.ordered', 0, { value: field.deviation.orderedLabel }) }}
                            </p>
                        </div>
                    </div>
                    <mt-textarea
                        v-if="may(step.key, 'instruction')"
                        :model-value="instructionOf(step.key)"
                        :label="$tc('ld-opus.route.instructionStep')"
                        :help-text="$tc('ld-opus.route.instructionStepHelp')"
                        :placeholder="$tc('ld-opus.route.instructionStepPlaceholder')"
                        :maxlength="1000"
                        @update:model-value="setInstruction(step.key, $event)"
                    />
                    <p v-if="stepOf(step.key).note" class="ldd-muted">{{ $tc('ld-opus.route.note', 0, { note: stepOf(step.key).note }) }}</p>
                </div>
            </template>
            <template v-if="isFull && view.addable.length" #add>
                <mt-button v-if="!adding" size="small" variant="secondary" :disabled="saving" @click="adding = true">
                    <mt-icon name="regular-plus-circle" size="12px" /> {{ $tc('ld-opus.route.add') }}
                </mt-button>
                <div v-else class="lu-route__add" role="group" :aria-label="$tc('ld-opus.route.addWhich')">
                    <span>{{ $tc('ld-opus.route.addWhich') }}</span>
                    <mt-button v-for="entry in view.addable" :key="entry.process.id" size="small" variant="secondary" @click="addStep(entry)">
                        {{ entry.process.label }}
                    </mt-button>
                    <mt-button size="small" variant="secondary" @click="adding = false">{{ $tc('global.default.cancel') }}</mt-button>
                </div>
            </template>
            <template v-if="canSuggest || (dirty && canForward)" #footer>
                <!-- der Hauptknopf steht oben im Werkzeugkasten; nach einer Änderung geht es auch von hier weiter -->
                <mt-button v-if="dirty && canForward" size="small" variant="secondary" :disabled="busy || saving" @click="confirm">
                    <mt-icon name="regular-long-arrow-right" size="12px" />
                    {{ nextLabel ? $tc('ld-opus.route.saveForward', 0, { station: nextLabel }) : $tc('ld-opus.route.saveFinish') }}
                </mt-button>
                <mt-button v-if="canSuggest" size="small" variant="secondary" :disabled="saving" :title="$tc('ld-opus.route.suggestHelp')" @click="useSuggestion">
                    <mt-icon name="regular-undo" size="12px" /> {{ $tc('ld-opus.route.suggest') }}
                </mt-button>
            </template>
        </ldd-route>
    </template>

    <!-- v-if je Dialog auf einem eigenen div (sw-modal hängt sich an body, siehe lu-station-view) -->
    <div class="lu-route__modals">
        <div v-if="asking">
            <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.route.confirmTitle')" variant="small" @modal-close="asking = null">
                <ul class="lu-route__asking">
                    <li v-for="warning in distinct(asking.warnings)" :key="warning.key">
                        <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ warning.message }}
                    </li>
                </ul>
                <template #modal-footer>
                    <mt-button variant="secondary" size="small" @click="asking = null">{{ $tc('ld-opus.route.confirmBack') }}</mt-button>
                    <mt-button variant="primary" size="small" @click="answerWarnings">{{ $tc('ld-opus.route.confirmSave') }}</mt-button>
                </template>
            </sw-modal>
        </div>
        <div v-if="gangAsking">
            <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.route.gangTitle', 0, { number: gangAsking.number })" variant="small" @modal-close="gangAsking = null">
                <p>{{ gangAsking.text }}</p>
                <template #modal-footer>
                    <mt-button variant="secondary" size="small" @click="gangAsking = null">{{ $tc('global.default.cancel') }}</mt-button>
                    <mt-button variant="secondary" size="small" @click="answerGang('leave')">{{ $tc('ld-opus.route.gangLeave') }}</mt-button>
                    <mt-button variant="primary" size="small" @click="answerGang('gang')">{{ $tc('ld-opus.route.gangAll') }}</mt-button>
                </template>
            </sw-modal>
        </div>
    </div>
</div>`,mixins:[g.getByName("notification"),g.getByName("ldd-design")],emits:["saved","forward","dirty","loaded","next"],props:{jobId:{type:String,required:!0},revision:{type:Number,default:0},canEdit:{type:Boolean,default:!0},canForward:{type:Boolean,default:!1},busy:{type:Boolean,default:!1}},data(){return{base:null,view:null,order:[],edits:{},allInstruction:void 0,open:[],adding:!1,writingAll:!1,isLoading:!1,saving:!1,loadError:null,error:null,asking:null,gangAsking:null}},computed:{isFull(){return this.editable&&this.view.access.level==="full"},editable(){return this.canEdit&&!!this.view&&this.view.access.level!=="view"},accessReason(){return this.view.access.reason||""},jobInstruction(){var t;return this.allInstruction!==void 0?this.allInstruction||"":((t=this.view.instruction)==null?void 0:t.text)||""},baseOrder(){return this.base?this.writable(this.base.steps).map(u):[]},dirty(){return this.allInstruction!==void 0||Object.keys(this.edits).length>0||this.order.join()!==this.baseOrder.join()},canSuggest(){return this.isFull&&!this.base.suggestion.matches&&this.base.suggestion.steps.length>0},nextLabel(){var s,n,a;const t=((s=this.view)==null?void 0:s.steps)||[],e=t.findIndex(l=>l.state==="current"),i=e<0?null:t.slice(e+1).find(l=>l.state==="planned");return i&&(((n=i.station)==null?void 0:n.name)||((a=i.process)==null?void 0:a.label))||""},hints(){const t=this.base.warnings.map(e=>e.key);return this.editable?this.distinct(this.view.warnings.filter(e=>e.code!=="order_deviation"||!t.includes(e.key))):[]},rows(){const t={};return this.view.steps.map(e=>{var a,l;const i=u(e),s=e.allowedChanges,n=this.editable&&s.length>0;return{key:i,title:((a=e.process)==null?void 0:a.label)||((l=e.station)==null?void 0:l.name)||"–",state:e.status==="skipped"?"dropped":e.state,station:e.station,values:e.fields.filter(r=>r.value!==null&&r.value!=="").filter(r=>{var d;const o=t[r.key]===r.value&&!r.deviation&&((d=r.origin)==null?void 0:d.type)!=="manual";return t[r.key]=r.value,!o}).map(r=>{var o;return{label:r.label,value:r.valueLabel??String(r.value),manual:((o=r.origin)==null?void 0:o.type)==="manual",deviation:!!r.deviation}}),instruction:this.instructionOf(i),manual:e.origin==="manual",deviation:e.fields.filter(r=>r.deviation).map(r=>this.$tc("ld-opus.route.orderedField",0,{name:r.label,value:r.deviation.orderedLabel})).join(" · "),canEdit:n,canDrop:n&&(s.includes("drop")||s.includes("restore")),canMoveUp:n&&this.canMove(i,-1),canMoveDown:n&&this.canMove(i,1),lockedReason:e.lockedReason}})}},watch:{jobId(){this.reset(),this.load()},revision(t){this.base&&t!==this.base.job.revision&&!this.saving&&this.load(!0)},dirty(t){this.$emit("dirty",t)},nextLabel(t){this.$emit("next",t)}},created(){this.request=0,this.timer=null,this.newSteps=0,this.load()},beforeUnmount(){window.clearTimeout(this.timer)},methods:{writable(t){return t.filter(e=>["current","planned"].includes(e.state)&&e.status==="waiting")},stepOf(t){return this.view.steps.find(e=>u(e)===t)},may(t,e){var i;return!!((i=this.stepOf(t))!=null&&i.allowedChanges.includes(e))},reset(){window.clearTimeout(this.timer),this.request+=1,this.order=this.baseOrder.slice(),this.edits={},this.allInstruction=void 0,this.adding=!1,this.writingAll=!1,this.error=null,this.view=this.base},async load(t=!1){const e=t&&this.dirty,i=this.baseOrder.slice().sort().join();this.isLoading=!0,this.loadError=null;try{if(this.base=await h.route(this.jobId),this.$emit("loaded",this.canEdit?this.base.access.level:"view"),e&&i===this.baseOrder.slice().sort().join()){await this.preview();return}this.reset(),e&&this.createNotificationWarning({message:this.$tc("ld-opus.route.changedElsewhere")})}catch(s){this.base=null,this.view=null,this.$emit("loaded","view"),this.loadError=p(s).detail||this.$tc("ld-opus.route.loadFailed")}finally{this.isLoading=!1}},edit(t,e){var a,l;const i={...this.edits[t],...e},s=this.base.steps.find(r=>u(r)===t);s&&("stationId"in i&&c(i.stationId,(a=s.station)==null?void 0:a.id)&&delete i.stationId,i.settings&&(i.settings=Object.fromEntries(Object.entries(i.settings).filter(([r,o])=>{var d;return!c(o,(d=s.fields.find(m=>m.key===r))==null?void 0:d.value)})),Object.keys(i.settings).length||delete i.settings),"instruction"in i&&c(i.instruction||null,(l=s.instruction)==null?void 0:l.text)&&delete i.instruction,"drop"in i&&i.drop===(s.state==="dropped")&&delete i.drop);const n={...this.edits};Object.keys(i).length?n[t]=i:delete n[t],this.edits=n,this.schedule()},stationId(t){var i;const e=this.edits[t];return e&&"stationId"in e?e.stationId:((i=this.stepOf(t).station)==null?void 0:i.id)??null},fieldValue(t,e){var s;const i=(s=this.edits[t])==null?void 0:s.settings;return i&&e.key in i?i[e.key]:e.value},instructionOf(t){var i,s;const e=this.edits[t];return e&&"instruction"in e?e.instruction||"":((s=(i=this.stepOf(t))==null?void 0:i.instruction)==null?void 0:s.text)||""},setStation(t,e){this.edit(t,{stationId:e})},setField(t,e,i){var s;this.edit(t,{settings:{...(s=this.edits[t])==null?void 0:s.settings,[e.key]:i}})},setInstruction(t,e){this.edit(t,{instruction:e||null})},async writeAll(){var t;this.writingAll=!0,await this.$nextTick(),(t=this.$el.querySelector(".lu-route__all textarea"))==null||t.focus()},setJobInstruction(t){var e;this.allInstruction=c(t||null,(e=this.base.instruction)==null?void 0:e.text)?void 0:t||null,this.schedule()},neighbour(t,e){var s;let i=this.order.indexOf(t);if(i<0||!this.may(t,"move"))return-1;do i+=e;while(((s=this.stepOf(this.order[i]))==null?void 0:s.state)==="dropped");return this.order[i]&&this.may(this.order[i],"move")?i:-1},canMove(t,e){return this.neighbour(t,e)>=0},reorder({key:t,delta:e}){if(!this.canMove(t,e))return;const i=this.order.slice(),s=this.neighbour(t,e);i.splice(s,0,i.splice(i.indexOf(t),1)[0]),this.order=i,this.schedule(0)},drop({key:t,drop:e}){var i;if((i=this.edits[t])!=null&&i.processId){this.order=this.order.filter(n=>n!==t);const s={...this.edits};delete s[t],this.edits=s,this.schedule(0);return}if(!e&&!this.order.includes(t)){const s=this.view.steps.map(u),n=s.slice(s.indexOf(t)+1).find(l=>this.order.includes(l)),a=this.order.slice();a.splice(n?a.indexOf(n):a.length,0,t),this.order=a}else e&&!this.baseOrder.includes(t)&&(this.order=this.order.filter(s=>s!==t));this.edit(t,{drop:e}),this.schedule(0)},addStep(t){var n;this.newSteps+=1;const e=`neu-${this.newSteps}`,i=this.order.slice();let s=i.length;for(;s>0&&!this.may(i[s-1],"move")&&((n=this.stepOf(i[s-1]))==null?void 0:n.state)!=="current";)s-=1;i.splice(s,0,e),this.order=i,this.edits={...this.edits,[e]:{processId:t.process.id}},this.adding=!1,this.open=[...this.open,e],this.schedule(0)},useSuggestion(){const t={};Object.entries(this.edits).forEach(([e,i])=>{"instruction"in i&&!i.processId&&(t[e]={instruction:i.instruction})}),this.base.suggestion.steps.forEach(({id:e,ref:i,...s})=>{Object.keys(s).length&&(t[e||i]={...t[e||i],...s})}),this.edits=t,this.order=this.base.suggestion.steps.map(e=>e.id||e.ref),this.schedule(0)},discard(){this.reset()},body(){const t=this.order.map(s=>{const{processId:n,...a}=this.edits[s]||{};return n?{ref:s,processId:n,...a}:{id:s,...a}}),i=[...Object.entries(this.edits).filter(([s,n])=>!this.order.includes(s)&&"instruction"in n).map(([s,n])=>({id:s,instruction:n.instruction})),...t];return{expectedRevision:this.base.job.revision,...this.allInstruction!==void 0?{instruction:this.allInstruction}:{},...i.length?{steps:i}:{}}},schedule(t=v){window.clearTimeout(this.timer),this.error=null,this.timer=window.setTimeout(()=>this.preview(),t)},async preview(){window.clearTimeout(this.timer),this.request+=1;const t=this.request;if(!this.dirty){this.view=this.base;return}try{const e=await h.routePreview(this.jobId,this.body());t===this.request&&(this.view=e)}catch(e){t===this.request&&this.fail(e)}},distinct(t){return t.filter((e,i)=>t.findIndex(s=>s.message===e.message)===i)},openWarnings(){const t=this.base.warnings.map(e=>e.key);return this.view.warnings.filter(e=>e.confirm&&!t.includes(e.key))},async confirm(){if(!(!this.view||this.saving)){if(!this.dirty){this.$emit("forward");return}await this.save({forward:!0})}},async save({forward:t=!1,confirmed:e=null,gang:i=null}={}){if(!this.saving){this.error=null,this.saving=!0;try{if(await this.preview(),this.error){this.$nextTick(()=>{var a,l,r;return(r=(l=(a=this.$el).querySelector)==null?void 0:l.call(a,".ldd-route__error"))==null?void 0:r.scrollIntoView({block:"center"})});return}const s=this.openWarnings();if(e===null&&s.length){this.asking={warnings:s,forward:t,gang:i};return}const n=await h.routeSave(this.jobId,{...this.body(),confirmedWarnings:e||[],...i?{gang:i}:{}});this.base=n,this.reset(),this.open=[],this.createNotificationSuccess({message:this.$tc("ld-opus.route.saved",0,{number:n.job.jobNumber})}),this.$emit("saved",{forward:t,revision:n.job.revision})}catch(s){this.fail(s,{forward:t,confirmed:e,gang:i})}finally{this.saving=!1}}},async answerWarnings(){const{warnings:t,forward:e,gang:i}=this.asking;this.asking=null,await this.$nextTick(),this.save({forward:e,gang:i,confirmed:t.map(s=>s.key)})},async answerGang(t){const{revision:e,forward:i,confirmed:s}=this.gangAsking;this.gangAsking=null,await this.$nextTick(),this.save({forward:i,confirmed:s,gang:{scope:t,expectedRevision:e}})},fail(t,{forward:e=!1,confirmed:i=null,gang:s=null}={}){const{code:n,detail:a,meta:l}=p(t);n==="OPUS__ROUTE_CONFIRMATION_REQUIRED"?this.asking={warnings:l.warnings.filter(r=>r.confirm),forward:e,gang:s}:n==="OPUS__GANG_DECISION_REQUIRED"?this.gangAsking={text:a,number:l.gang.number,revision:l.gang.revision,forward:e,confirmed:i}:n==="OPUS__JOB_CHANGED"?(this.createNotificationWarning({message:a||this.$tc("ld-opus.errors.conflict")}),this.load(!0)):(this.error=((l==null?void 0:l.errors)||[]).map(r=>r.message).join(" ")||a||this.$tc("ld-opus.errors.action"),e&&this.$nextTick(()=>{var r,o,d;return(d=(o=(r=this.$el).querySelector)==null?void 0:o.call(r,".ldd-route__error"))==null?void 0:d.scrollIntoView({block:"center"})}))},machineOptions(t){return this.stepOf(t).machines.map(e=>({value:e.station.id,title:e.station.name,meta:this.$tc("ld-opus.route.waiting",e.waiting,{n:e.waiting}),tags:e.suggested?[this.$tc("ld-opus.route.suggested")]:[],warnings:e.issues.map(i=>i.message)}))}}};export{w as default};
