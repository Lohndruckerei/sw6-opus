import{a as r,o as a}from"./opus-api-CKka-rJ8.js";import{v as h,b as g}from"./constants-C-S6xf4b.js";import{clearChecklistDraft as p}from"./index-tHwVnOOs.js";import"./ld-opus-DRGJK_2s.js";import"./format-yz_fAD-I.js";const{Mixin:b}=Shopware,m={move:"move",release:"release",finish:"finish",pickupReady:"pickup-ready",start:"start"},k={template:`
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
        <header class="lu-header lu-shipping__header">
            <span class="lu-header__icon"><mt-icon name="regular-truck" size="24px" /></span>
            <div class="lu-header__main">
                <h1 class="lu-header__title">
                    {{ $tc('ld-opus.shipping.title', 0, { number: view.order.orderNumber }) }}
                    <lu-chip v-if="view.pickup" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.pickupChip')"
                        :title="$tc('ld-opus.shipping.pickupChipHelp')" />
                    <lu-status :state="view.vectura ? 'ok' : 'off'" :label="$tc(view.vectura ? 'ld-opus.shipping.vecturaOn' : 'ld-opus.shipping.vecturaOff')"
                        :title="$tc(view.vectura ? 'ld-opus.shipping.vecturaOnHelp' : 'ld-opus.shipping.vecturaOffHelp')" />
                </h1>
                <p class="lu-header__meta">
                    <a v-if="view.order.adminUrl" :href="view.order.adminUrl">{{ $tc('ld-opus.job.order', 0, { number: view.order.orderNumber }) }}</a>
                    <span v-else>{{ $tc('ld-opus.job.order', 0, { number: view.order.orderNumber }) }}</span>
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

        <lu-info-card name="shipping" :title="$tc('ld-opus.shipping.infoTitle')">
            {{ $tc('ld-opus.shipping.infoText') }}
        </lu-info-card>

        <mt-banner v-if="warnings.length" variant="attention" :title="$tc('ld-opus.shipping.warningsTitle')" closable @close="warnings = []">
            <ul class="lu-shipping__warnings">
                <li v-for="(w, index) in warnings" :key="index">
                    {{ noticeText(w) }} <code v-if="noticeText(w) !== w.code" class="lu-muted">{{ w.code }}</code>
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
                :can-work="canWork"
                :can-plan="canPlan"
                :busy="busy"
                :groups="view.groups"
                @action="openAction"
                @job-action="openJobAction"
                @open-job="$emit('open-job', $event)"
            />
        </div>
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
</section>`,mixins:[b.getByName("notification")],emits:["open-job","loaded"],props:{orderId:{type:String,required:!0},canWork:{type:Boolean,default:!1},canPlan:{type:Boolean,default:!1},currentStationName:{type:String,default:null},openGroupId:{type:String,default:null}},data(){return{view:null,isLoading:!1,busy:!1,acting:null,jobActing:null,modalError:null,vecturaErrors:[],missingSteps:[],warnings:[],autoOpened:!1}},computed:{stationName(){var t,e;if(this.currentStationName)return this.currentStationName;const i=(((t=this.view)==null?void 0:t.groups)||[]).flatMap(s=>s.jobs).find(s=>s.arrived&&s.currentStation);return((e=i==null?void 0:i.currentStation)==null?void 0:e.name)||this.$tc("ld-opus.shipping.stationFallback")}},watch:{orderId(){this.view=null,this.load()}},created(){this.load()},methods:{async load(){this.isLoading=!0;try{this.setView(await a.shippingView(this.orderId))}catch(i){const{status:t,detail:e}=r(i);this.view=null,t!==404&&this.createNotificationError({message:e||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},noticeText(i){return g(this.$tc.bind(this),i,{withDetail:!1})},noticeDetail(i){return h(this.$tc.bind(this),i)},setView(i){this.view=i,this.$emit("loaded",i),this.autoOpen()},autoOpen(){if(this.autoOpened||!this.openGroupId||!this.view||!this.canWork)return;this.autoOpened=!0;const i=this.view.groups.find(e=>e.id===this.openGroupId),t=["pickupReady","finish"].find(e=>{var s;return(s=i==null?void 0:i.allowedActions)==null?void 0:s.includes(e)});t&&this.openAction({action:t,group:i})},openAction({action:i,group:t}){if(this.modalError=null,this.vecturaErrors=[],this.missingSteps=[],i==="start"){this.acting={action:i,group:t},this.run({note:null});return}this.acting={action:i,group:t}},closeAction(){this.acting=null,this.modalError=null,this.vecturaErrors=[],this.missingSteps=[]},openJobAction({action:i,job:t,group:e}){this.modalError=null,this.jobActing={action:i,job:t,group:e,keys:null}},closeJobAction(){this.jobActing=null,this.modalError=null},async deviate({job:i,keys:t}){var s;const e=(s=this.acting)==null?void 0:s.group;this.closeAction(),await this.$nextTick(),this.jobActing={action:"block",job:i,group:e,keys:t&&t.length?t:null}},async block({reasonCode:i,note:t,checkKeys:e}){const{job:s,group:o}=this.jobActing;this.busy=!0,this.modalError=null;try{await a.block(s.stepId,s.started?"in_progress":"waiting",i,t,e),e&&o&&p(`${o.id}:${s.stepId}`),this.createNotificationWarning({message:this.$tc("ld-opus.notify.blocked",0,{number:s.jobNumber,station:this.stationName})}),this.closeJobAction(),this.load()}catch(n){const{status:l,meta:c,detail:u}=r(n);if(l===422){this.modalError=((c==null?void 0:c.errors)||[]).map(d=>d.message).join(" ")||u||this.$tc("ld-opus.errors.action");return}this.closeJobAction(),this.createNotificationError({message:u||this.$tc("ld-opus.errors.action")}),this.load()}finally{this.busy=!1}},async unblock(i){const{job:t}=this.jobActing;this.busy=!0;try{await a.unblock(t.stepId,i),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:t.jobNumber,station:this.stationName})})}catch(e){const{detail:s}=r(e);this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.busy=!1,this.closeJobAction(),this.load()}},async run(i){const{action:t,group:e}=this.acting;this.busy=!0,this.modalError=null,this.vecturaErrors=[];try{const s=await a.shipmentGroup(e.id,m[t],i,e.revision);this.warnings=s.warnings||[],this.setView(s),this.createNotificationSuccess({message:this.successText(t,e,i)}),(i.checklists||[]).forEach(o=>p(`${e.id}:${o.stepId}`)),this.closeAction()}catch(s){this.handleError(s)}finally{this.busy=!1}},handleError(i){const{status:t,code:e,detail:s,meta:o}=r(i),n=this.acting&&this.acting.action!=="start";if(e==="DEMO"){n?this.modalError=this.$tc("ld-opus.shipping.demo"):(this.closeAction(),this.createNotificationInfo({message:this.$tc("ld-opus.shipping.demo")}));return}if(t===422&&n&&e==="OPUS__CHECKLIST_INCOMPLETE"){this.modalError=s||this.$tc("ld-opus.shipping.finish.checklistText"),this.missingSteps=(o==null?void 0:o.missingSteps)||[];return}if(t===422&&n){this.modalError=((o==null?void 0:o.errors)||[]).map(l=>l.message).join(" ")||s||this.$tc("ld-opus.errors.action"),this.vecturaErrors=(o==null?void 0:o.vecturaErrors)||[];return}if(this.closeAction(),t===409){o!=null&&o.shipping?this.setView(o.shipping):this.load(),this.createNotificationWarning({message:s||this.$tc("ld-opus.shipping.changed")});return}this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")}),this.load()},successText(i,t,e){if(i==="move")return this.$tc("ld-opus.shipping.notify.moved",e.jobIds.length,{n:e.jobIds.length,label:t.label});if(i==="release")return this.$tc("ld-opus.shipping.notify.released",0,{label:t.label});if(i==="start"){const o=t.jobs.filter(n=>n.jobStatus!=="cancelled"&&!n.started).length;return this.$tc("ld-opus.shipping.notify.started",o,{n:o,label:t.label})}const s=(e.quantities||[]).length>0;return i==="pickupReady"?this.$tc(s?"ld-opus.shipping.notify.pickupReadyPartial":"ld-opus.shipping.notify.pickupReady",0,{label:t.label}):s?this.$tc("ld-opus.shipping.notify.finishedPartial",0,{label:t.label}):this.$tc(e.notifyCustomer?"ld-opus.shipping.notify.finishedNotified":"ld-opus.shipping.notify.finished",0,{label:t.label})}}};export{k as default};
