import l from"./opus-api-D3oWHWTC.js";import{v as b,a as f}from"./constants-_LMzsqjQ.js";import{clearChecklistDraft as u}from"./index-C0mActTi.js";import{h as a}from"./ld-opus-DMu-vZPK.js";import"./format-CDK1nuCj.js";const{Mixin:d}=Shopware,v={move:"move",release:"release",finish:"finish",pickupReady:"pickup-ready",start:"start"},E={template:`
<section class="lu-shipping">
    <mt-loader v-if="isLoading && !view" size="32px" />

    <mt-empty-state
        v-else-if="!view"
        :headline="$tc('ld-opus.shipping.notFoundTitle')"
        :description="$tc('ld-opus.shipping.notFoundText')"
        icon="regular-truck"
        :button-text="$tc('ld-opus.station.reload')"
        @button-click="load"
    />

    <template v-else>
        <header class="ldd-header lu-shipping__header">
            <span class="ldd-header__icon"><mt-icon name="regular-truck" size="24px" /></span>
            <div class="ldd-header__main">
                <h1 class="ldd-header__title">
                    {{ $tc('ld-opus.shipping.title', 0, { number: view.order.orderNumber }) }}
                    <ldd-chip v-if="view.pickup" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.pickupChip')"
                        :title="$tc('ld-opus.shipping.pickupChipHelp')" />
                    <ldd-status :state="view.vectura ? 'ok' : 'off'" :label="$tc(view.vectura ? 'ld-opus.shipping.vecturaOn' : 'ld-opus.shipping.vecturaOff')"
                        :title="$tc(view.vectura ? 'ld-opus.shipping.vecturaOnHelp' : 'ld-opus.shipping.vecturaOffHelp')" />
                </h1>
                <p class="ldd-header__meta">
                    <lu-order-link :order="view.order" />
                    · {{ $tc('ld-opus.shipping.groupCount', view.groups.length, { n: view.groups.length }) }}
                    <template v-if="view.externalLineItems">
                        · <span :title="$tc('ld-opus.shipping.externalHelp')">{{ $tc('ld-opus.shipping.external', view.externalLineItems, { n: view.externalLineItems }) }}</span>
                    </template>
                </p>
            </div>
            <mt-button variant="secondary" size="small" :disabled="isLoading" @click="load">
                <mt-icon name="regular-sync" size="14px" /> {{ $tc('ld-opus.station.reload') }}
            </mt-button>
        </header>

        <mt-banner v-if="warnings.length" variant="attention" :title="$tc('ld-opus.shipping.warningsTitle')" closable @close="warnings = []">
            <ul class="lu-shipping__warnings">
                <li v-for="(w, index) in warnings" :key="index">
                    {{ noticeText(w) }} <code v-if="noticeText(w) !== w.code" class="ldd-muted">{{ w.code }}</code>
                    <small v-if="noticeDetail(w)" class="lu-vectura-detail">{{ noticeDetail(w) }}</small>
                </li>
            </ul>
        </mt-banner>

        <mt-empty-state
            v-if="!view.groups.length"
            :headline="$tc('ld-opus.shipping.emptyTitle')"
            :description="$tc('ld-opus.shipping.emptyText')"
            icon="regular-truck"
        />

        <div class="lu-shipping__groups">
            <lu-shipment-group
                v-for="group in view.groups"
                :key="group.id"
                :group="group"
                :can-work="mayWork"
                :can-plan="mayPlan"
                :busy="busy"
                :groups="view.groups"
                @action="openAction"
                @job-action="openJobAction"
                @open-job="$emit('open-job', $event)"
            />
        </div>

        <!-- Welle 5 (DESIGN.md 7.30/7.31): langer Erklärtext „Sammelversand“ unten als eingeklappter Hilfe-Abschnitt -->
        <ldd-sections plain>
            <ldd-section kind="help" name="opus-versand" :title="$tc('ld-opus.shipping.infoTitle')">
                <p class="lu-shipping__help">{{ $tc('ld-opus.shipping.infoText') }}</p>
            </ldd-section>
        </ldd-sections>
    </template>

    <!-- je Dialog ein eigenes div mit v-if (sw-modal hängt sich an body, siehe lu-station-view) -->
    <div class="lu-shipping__modals">
    <div v-if="acting && acting.action === 'move'">
        <lu-shipment-move-modal :group="acting.group" :groups="view.groups" :busy="busy" :error="modalError"
            @close="closeAction" @confirm="run" />
    </div>
    <div v-if="acting && acting.action === 'release'">
        <lu-shipment-release-modal :group="acting.group" :busy="busy" :error="modalError"
            @close="closeAction" @confirm="run" />
    </div>
    <div v-if="acting && (acting.action === 'finish' || acting.action === 'pickupReady')">
        <lu-shipment-finish-modal :group="acting.group" :pickup="acting.action === 'pickupReady'" :vectura="view.vectura"
            :busy="busy" :error="modalError" :vectura-errors="vecturaErrors" :missing-steps="missingSteps"
            @close="closeAction" @confirm="run" @deviate="deviate" />
    </div>
    <div v-if="jobActing && jobActing.action === 'block'">
        <lu-problem-modal :job-number="jobActing.job.jobNumber" :station-name="stationName" :busy="busy" :error="modalError"
            :checklist="jobActing.job.checklist" :preset-keys="jobActing.keys"
            @close="closeJobAction" @confirm="block" />
    </div>
    <div v-if="jobActing && jobActing.action === 'unblock'">
        <lu-note-modal
            :title="$tc('ld-opus.unblock.title', 0, { number: jobActing.job.jobNumber, station: stationName })"
            :text="jobActing.job.blocked && jobActing.job.blocked.reason ? $tc('ld-opus.unblock.textReason', 0, { reason: jobActing.job.blocked.reason }) : $tc('ld-opus.unblock.text')"
            :label="$tc('ld-opus.unblock.note')"
            :help="$tc('ld-opus.unblock.noteHelp')"
            :placeholder="$tc('ld-opus.unblock.notePlaceholder')"
            :button="$tc('ld-opus.unblock.button')"
            :busy="busy"
            @close="closeJobAction"
            @confirm="unblock"
        />
    </div>
    </div>
</section>`,mixins:[d.getByName("notification"),d.getByName("lu-edit")],emits:["open-job","loaded"],props:{orderId:{type:String,required:!0},canWork:{type:Boolean,default:!1},canPlan:{type:Boolean,default:!1},currentStationName:{type:String,default:null},openGroupId:{type:String,default:null}},data(){return{view:null,isLoading:!1,busy:!1,acting:null,jobActing:null,modalError:null,vecturaErrors:[],missingSteps:[],warnings:[],autoOpened:!1}},computed:{mayWork(){return this.canWork&&this.luCanEdit},mayPlan(){return this.canPlan&&this.luCanEdit},stationName(){var i,e;if(this.currentStationName)return this.currentStationName;const t=(((i=this.view)==null?void 0:i.groups)||[]).flatMap(s=>s.jobs).find(s=>s.arrived&&s.currentStation);return((e=t==null?void 0:t.currentStation)==null?void 0:e.name)||this.$tc("ld-opus.shipping.stationFallback")}},watch:{orderId(){this.view=null,this.load()}},created(){this.load()},methods:{async load(){this.isLoading=!0;try{this.setView(await l.shippingView(this.orderId))}catch(t){const{status:i,detail:e}=a(t);this.view=null,i!==404&&this.createNotificationError({message:e||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},noticeText(t){return f(this.$tc.bind(this),t,{withDetail:!1})},noticeDetail(t){return b(this.$tc.bind(this),t)},setView(t){this.view=t,this.$emit("loaded",t),this.autoOpen()},autoOpen(){if(this.autoOpened||!this.openGroupId||!this.view||!this.mayWork)return;this.autoOpened=!0;const t=this.view.groups.find(e=>e.id===this.openGroupId),i=["pickupReady","finish"].find(e=>{var s;return(s=t==null?void 0:t.allowedActions)==null?void 0:s.includes(e)});i&&this.openAction({action:i,group:t})},openAction({action:t,group:i}){if(this.modalError=null,this.vecturaErrors=[],this.missingSteps=[],t==="start"){this.acting={action:t,group:i},this.run({note:null});return}this.acting={action:t,group:i}},closeAction(){this.acting=null,this.modalError=null,this.vecturaErrors=[],this.missingSteps=[]},openJobAction({action:t,job:i,group:e}){this.modalError=null,this.jobActing={action:t,job:i,group:e,keys:null}},closeJobAction(){this.jobActing=null,this.modalError=null},async deviate({job:t,keys:i}){var s;const e=(s=this.acting)==null?void 0:s.group;this.closeAction(),await this.$nextTick(),this.jobActing={action:"block",job:t,group:e,keys:i&&i.length?i:null}},async block({reasonCode:t,note:i,checkKeys:e,holdJob:s=!0,workspaceId:o=null}){const{job:n,group:r}=this.jobActing;this.busy=!0,this.modalError=null;try{await l.block(n.stepId,n.started?"in_progress":"waiting",t,i,e,{holdJob:s,workspaceId:o}),e&&r&&u(`${r.id}:${n.stepId}`),this.createNotificationWarning({message:this.$tc(s?"ld-opus.notify.blocked":"ld-opus.notify.problemReported",0,{number:n.jobNumber,station:this.stationName})}),this.closeJobAction(),this.load()}catch(h){const{status:g,meta:c,detail:p}=a(h);if(g===422){this.modalError=((c==null?void 0:c.errors)||[]).map(m=>m.message).join(" ")||p||this.$tc("ld-opus.errors.action");return}this.closeJobAction(),this.createNotificationError({message:p||this.$tc("ld-opus.errors.action")}),this.load()}finally{this.busy=!1}},async unblock(t){const{job:i}=this.jobActing;this.busy=!0;try{await l.unblock(i.stepId,t),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:i.jobNumber,station:this.stationName})})}catch(e){const{detail:s}=a(e);this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.busy=!1,this.closeJobAction(),this.load()}},async run(t){const{action:i,group:e}=this.acting;this.busy=!0,this.modalError=null,this.vecturaErrors=[];try{const s=await l.shipmentGroup(e.id,v[i],t,e.revision);this.warnings=s.warnings||[],this.setView(s),this.createNotificationSuccess({message:this.successText(i,e,t)}),(t.checklists||[]).forEach(o=>u(`${e.id}:${o.stepId}`)),this.closeAction()}catch(s){this.handleError(s)}finally{this.busy=!1}},handleError(t){const{status:i,code:e,detail:s,meta:o}=a(t),n=this.acting&&this.acting.action!=="start";if(e==="DEMO"){n?this.modalError=this.$tc("ld-opus.shipping.demo"):(this.closeAction(),this.createNotificationInfo({message:this.$tc("ld-opus.shipping.demo")}));return}if(i===422&&n&&e==="OPUS__CHECKLIST_INCOMPLETE"){this.modalError=s||this.$tc("ld-opus.shipping.finish.checklistText"),this.missingSteps=(o==null?void 0:o.missingSteps)||[];return}if(i===422&&n){this.modalError=((o==null?void 0:o.errors)||[]).map(r=>r.message).join(" ")||s||this.$tc("ld-opus.errors.action"),this.vecturaErrors=(o==null?void 0:o.vecturaErrors)||[];return}if(this.closeAction(),i===409){o!=null&&o.shipping?this.setView(o.shipping):this.load(),this.createNotificationWarning({message:s||this.$tc("ld-opus.shipping.changed")});return}this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")}),this.load()},successText(t,i,e){if(t==="move")return this.$tc("ld-opus.shipping.notify.moved",e.jobIds.length,{n:e.jobIds.length,label:i.label});if(t==="release")return this.$tc("ld-opus.shipping.notify.released",0,{label:i.label});if(t==="start"){const o=i.jobs.filter(n=>n.jobStatus!=="cancelled"&&!n.started).length;return this.$tc("ld-opus.shipping.notify.started",o,{n:o,label:i.label})}const s=(e.quantities||[]).length>0;return t==="pickupReady"?this.$tc(s?"ld-opus.shipping.notify.pickupReadyPartial":"ld-opus.shipping.notify.pickupReady",0,{label:i.label}):s?this.$tc("ld-opus.shipping.notify.finishedPartial",0,{label:i.label}):this.$tc(e.notifyCustomer?"ld-opus.shipping.notify.finishedNotified":"ld-opus.shipping.notify.finished",0,{label:i.label})}}};export{E as default};
