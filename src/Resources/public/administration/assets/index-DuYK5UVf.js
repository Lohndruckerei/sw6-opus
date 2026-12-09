import{a as h,o as n}from"./opus-api-CShkTXug.js";import{R as m,C as b}from"./constants-bavFkSiw.js";import{f as g}from"./format-BG42crvs.js";import{clearChecklistDraft as d}from"./index-Dh_fa2cN.js";import"./ld-opus-CcD81du5.js";const{Mixin:f}=Shopware,j={template:`
<section class="lu-station-view">
    <lu-info-card name="station" :title="$tc('ld-opus.station.infoTitle')">
        {{ $tc('ld-opus.station.infoText') }}
    </lu-info-card>

    <div class="lu-station-view__toolbar">
        <mt-text-field
            v-model="term"
            class="lu-station-view__term"
            :label="$tc('ld-opus.station.filterLabel')"
            :help-text="$tc('ld-opus.station.filterHelp')"
            :placeholder="$tc('ld-opus.station.filterPlaceholder')"
            @update:model-value="onTermInput"
        />
        <div v-if="materials.length > 1" class="lu-filters" role="group" :aria-label="$tc('ld-opus.station.materialLabel')">
            <button
                type="button"
                class="lu-filter"
                :class="{ 'is--active': !material }"
                :aria-pressed="!material ? 'true' : 'false'"
                @click="material = null"
            >
                {{ $tc('ld-opus.station.materialAll') }} <b>{{ openItems.length }}</b>
            </button>
            <button
                v-for="entry in materials"
                :key="entry.key"
                type="button"
                class="lu-filter"
                :class="{ 'is--active': material === entry.key }"
                :aria-pressed="material === entry.key ? 'true' : 'false'"
                @click="material = entry.key"
            >
                {{ entry.label }} <b>{{ entry.count }}</b>
            </button>
        </div>
        <span class="lu-station-view__spacer"></span>
        <span v-if="queue" class="lu-muted lu-station-view__stand">
            {{ $tc('ld-opus.station.upcoming', queue.upcoming, { n: queue.upcoming }) }} ·
            {{ $tc('ld-opus.station.updated', 0, { time: formatTime(queue.generatedAt) }) }}
        </span>
        <mt-button variant="secondary" size="small" :disabled="isLoading" @click="load">
            <mt-icon name="regular-sync" size="14px" />
            {{ $tc('ld-opus.station.reload') }}
        </mt-button>
    </div>

    <mt-empty-state
        v-if="queue && !hasAnything"
        :headline="$tc('ld-opus.station.emptyTitle', 0, { station: station.name })"
        :description="$tc('ld-opus.station.emptyText')"
        icon="regular-checkmark-s"
        :button-text="$tc('ld-opus.station.reload')"
        @button-click="load"
    />

    <div v-else class="lu-station-view__columns" :class="'lu-station-view__columns--' + columns.length">
        <section
            v-for="column in columns"
            :key="column.key"
            class="lu-station-view__column"
            :class="'lu-station-view__column--' + column.key"
            :aria-label="column.title"
        >
            <h2 class="lu-station-view__column-title">
                <mt-icon :name="column.icon" size="16px" />
                {{ column.title }}
                <span class="lu-station-view__count">{{ column.items.length }}</span>
            </h2>
            <lu-job-card
                v-for="item in column.items"
                :key="item.stepId"
                :item="item"
                :can-work="canWork"
                :shipping-held="!!item.collect && heldGroups.has(item.collect.groupId)"
                :busy="busyStep === item.stepId"
                @start="start"
                @finish="askFinish"
                @block="openBlock"
                @unblock="unblocking = $event"
                @reroute="rerouting = $event"
                @shipping="openShipping"
                @pack-start="packStart"
                @open="$emit('open-job', $event.job.id)"
            />
            <p v-if="!column.items.length" class="lu-station-view__none lu-muted">{{ column.empty }}</p>
        </section>
    </div>

    <!-- sw-modal hängt sein Element an body an. Darum sitzt v-if je Dialog auf einem eigenen div: Vue entfernt beim
         Schließen das div (sw-modal räumt sich selbst weg) und setzt den Platzhalter nicht neben das verschobene
         Element in body – sonst stimmen die Anker nicht mehr (insertBefore-Fehler, doppelte Karten). -->
    <div class="lu-station-view__modals">
    <div v-if="finishing">
        <lu-finish-modal
            :job-number="finishing.job.jobNumber"
            :station-name="station.name"
            :next-station="finishing.nextStation"
            :busy="busyStep === finishing.stepId"
            :checklist="stepChecklist"
            :loading="checklistLoading"
            :step-id="finishing.stepId"
            :error="modalError"
            @close="finishing = null; modalError = null"
            @confirm="finish"
            @deviate="deviate"
        />
    </div>

    <div v-if="blocking">
        <lu-problem-modal
            :job-number="blocking.job.jobNumber"
            :station-name="station.name"
            :busy="busyStep === blocking.stepId"
            :error="modalError"
            :checklist="stepChecklist"
            :preset-keys="presetKeys"
            @close="blocking = null; modalError = null; presetKeys = null"
            @confirm="block"
        />
    </div>

    <div v-if="unblocking">
        <lu-note-modal
            :title="$tc('ld-opus.unblock.title', 0, { number: unblocking.job.jobNumber, station: station.name })"
            :text="unblocking.blockReason ? $tc('ld-opus.unblock.textReason', 0, { reason: unblocking.blockReason }) : $tc('ld-opus.unblock.text')"
            :label="$tc('ld-opus.unblock.note')"
            :help="$tc('ld-opus.unblock.noteHelp')"
            :placeholder="$tc('ld-opus.unblock.notePlaceholder')"
            :button="$tc('ld-opus.unblock.button')"
            :busy="busyStep === unblocking.stepId"
            @close="unblocking = null"
            @confirm="unblock"
        />
    </div>

    <div v-if="rerouting">
        <lu-reroute-modal
            :job-id="rerouting.job.id"
            :step-id="rerouting.stepId"
            :job-number="rerouting.job.jobNumber"
            :preset-station-id="reroutePreset ? reroutePreset.stationId : null"
            :preset-reason="reroutePreset ? reroutePreset.reason : null"
            :preset-note="reroutePreset ? reroutePreset.note : null"
            @close="rerouting = null; reroutePreset = null"
            @done="rerouted"
            @conflict="rerouteConflict"
        />
    </div>
    </div>
</section>`,mixins:[f.getByName("notification")],emits:["open-job","open-shipping","changed"],props:{station:{type:Object,required:!0},canWork:{type:Boolean,default:!1}},data(){return{queue:null,isLoading:!1,term:"",material:null,busyStep:null,finishing:null,blocking:null,unblocking:null,rerouting:null,modalError:null,stepChecklist:null,checklistLoading:!1,presetKeys:null,reroutePreset:null,timer:null,termTimer:null}},computed:{openItems(){return this.queue?[...this.queue.waiting,...this.queue.inProgress,...this.queue.blocked||[]]:[]},materials(){const t=new Map;return this.openItems.forEach(e=>{const i=e.job.lineItem.material;if(i){const s=t.get(i.key)||{key:i.key,label:i.label,count:0};s.count+=1,t.set(i.key,s)}}),[...t.values()]},columns(){const t=e=>this.material?e.filter(i=>{var s;return((s=i.job.lineItem.material)==null?void 0:s.key)===this.material}):e;return b.map(e=>{var i;return{...e,title:this.$tc(`ld-opus.station.columns.${e.key}`),empty:this.$tc(`ld-opus.station.columnsEmpty.${e.key}`),items:t(((i=this.queue)==null?void 0:i[e.key])||[])}}).filter(e=>!e.hideEmpty||e.items.length)},heldGroups(){return new Set(this.openItems.filter(t=>t.collect&&t.status==="blocked").map(t=>t.collect.groupId))},hasAnything(){return!!this.queue&&["waiting","inProgress","blocked","done"].some(t=>(this.queue[t]||[]).length)||!!this.term}},watch:{"station.id"(){this.queue=null,this.material=null,this.load()}},created(){this.load(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&!this.finishing&&!this.blocking&&!this.unblocking&&!this.rerouting&&!this.busyStep&&this.load()},m)},beforeUnmount(){window.clearInterval(this.timer),window.clearTimeout(this.termTimer)},methods:{formatTime:g,onTermInput(){window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>this.load(),300)},async load(){this.isLoading=!0;try{const t=this.term.trim()?{term:this.term.trim()}:{};this.queue=await n.queue(this.station.id,t),this.$emit("changed",this.queue.station)}catch(t){this.showError(t,"ld-opus.errors.load")}finally{this.isLoading=!1}},async start(t){this.busyStep=t.stepId;try{await n.start(t.stepId,t.status),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.started",0,{number:t.job.jobNumber,station:this.station.name})})}catch(e){this.showError(e,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},openShipping({item:t,finish:e}){this.$emit("open-shipping",t.job.order.id,e?t.collect.groupId:null)},async packStart(t){this.busyStep=t.stepId;try{const i=(await n.shippingView(t.job.order.id)).groups.find(o=>o.id===t.collect.groupId);if(!i){this.createNotificationWarning({message:this.$tc("ld-opus.shipping.changed")});return}await n.shipmentGroup(i.id,"start",{note:null},i.revision);const s=i.jobs.filter(o=>o.jobStatus!=="cancelled"&&!o.started).length;this.createNotificationSuccess({message:this.$tc("ld-opus.shipping.notify.started",s,{n:s,label:i.label})})}catch(e){this.showError(e,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},askFinish(t){this.modalError=null,this.finishing=t,this.loadChecklist(t)},openBlock(t){this.modalError=null,this.presetKeys=null,this.loadChecklist(t).then(()=>{this.blocking=t})},async loadChecklist(t){var e;if(this.stepChecklist=null,!!t.checklist){this.checklistLoading=!0;try{const i=await n.job(t.job.id);this.stepChecklist=((e=i.steps.find(s=>s.id===t.stepId))==null?void 0:e.checklist)||null}catch(i){this.showError(i,"ld-opus.errors.load")}finally{this.checklistLoading=!1}}},async deviate(t){const e=this.finishing;this.finishing=null,this.modalError=null,await this.$nextTick(),this.presetKeys=t,this.blocking=e},async finish(t,e){var s,o;const i=this.finishing;this.busyStep=i.stepId;try{await n.finish(i.stepId,i.status,t,e),d(i.stepId),this.createNotificationSuccess({message:i.nextStation?this.$tc("ld-opus.notify.finishedNext",0,{number:i.job.jobNumber,station:i.nextStation.name}):this.$tc("ld-opus.notify.finishedLast",0,{number:i.job.jobNumber})})}catch(a){const{code:u,meta:l,detail:c}=h(a);if(u==="OPUS__CHECKLIST_INCOMPLETE"){const r=(o=(s=l==null?void 0:l.job)==null?void 0:s.steps)==null?void 0:o.find(p=>p.id===i.stepId);r!=null&&r.checklist&&(this.stepChecklist=r.checklist),this.modalError=c,this.busyStep=null;return}this.showError(a,"ld-opus.errors.action")}this.busyStep=null,this.finishing=null,this.load()},async block({reasonCode:t,note:e,checkKeys:i,rerouteHint:s}){const o=this.blocking;this.busyStep=o.stepId,this.modalError=null;try{await n.block(o.stepId,o.status,t,e,i),this.createNotificationWarning({message:this.$tc("ld-opus.notify.blocked",0,{number:o.job.jobNumber,station:this.station.name})}),this.blocking=null,this.presetKeys=null,i&&d(o.stepId),s!=null&&s.station&&(await this.$nextTick(),this.reroutePreset={stationId:s.station.id,reason:"reprint",note:e},this.rerouting={...o,status:"blocked"})}catch(a){const{status:u,meta:l,detail:c}=h(a);if(u===422){this.modalError=((l==null?void 0:l.errors)||[]).map(r=>r.message).join(" ")||c;return}this.blocking=null,this.showError(a,"ld-opus.errors.action")}finally{this.busyStep=null,this.blocking||this.load()}},async unblock(t){const e=this.unblocking;this.busyStep=e.stepId;try{await n.unblock(e.stepId,t),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:e.job.jobNumber,station:this.station.name})})}catch(i){this.showError(i,"ld-opus.errors.action")}finally{this.busyStep=null,this.unblocking=null,this.load()}},async rerouted({toStation:t}){const e=this.rerouting;this.rerouting=null,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.rerouted",0,{number:e.job.jobNumber,station:(t==null?void 0:t.name)||"–"})}),await this.$nextTick(),this.load()},async rerouteConflict(t){this.rerouting=null,this.showError(t,"ld-opus.errors.action"),await this.$nextTick(),this.load()},showError(t,e){const{status:i,detail:s}=h(t);if(i===409){this.createNotificationWarning({message:s||this.$tc("ld-opus.errors.conflict")});return}this.createNotificationError({message:s||this.$tc(e)})}}};export{j as default};
