import a,{apiError as d}from"./opus-api-BbI950HL.js";import{p as m,R as w,i as f,C as v}from"./constants-_LMzsqjQ.js";import{f as $}from"./format-BG42crvs.js";import{clearChecklistDraft as b}from"./index-DaFrvYlx.js";import"./ld-opus-CyB_WHGY.js";const S=3e3;function g(t){return String(t||"").replace(/\s+/g,"").toUpperCase()}function k(t,s){const e=String(s).trim(),i=e.replace(/-/g,"").toLowerCase();return/^[0-9a-f]{32}$/.test(i)&&String(t.id).toLowerCase()===i||g(t.jobNumber)===g(e)}const{Mixin:y}=Shopware,N={template:`
<section class="lu-station-view">
    <ldd-info-card name="station" :title="$tc('ld-opus.station.infoTitle')">
        {{ $tc('ld-opus.station.infoText') }}
    </ldd-info-card>

    <div class="lu-station-view__toolbar">
        <form v-if="mayWork" class="lu-station-view__scan" @submit.prevent="scan">
            <mt-text-field
                v-model="scanTerm"
                :label="$tc('ld-opus.scan.label')"
                :help-text="$tc('ld-opus.scan.help')"
                :placeholder="$tc('ld-opus.scan.placeholder')"
                :disabled="scanning"
            />
        </form>
        <mt-text-field
            v-model="term"
            class="lu-station-view__term"
            :label="$tc('ld-opus.station.filterLabel')"
            :help-text="$tc('ld-opus.station.filterHelp')"
            :placeholder="$tc('ld-opus.station.filterPlaceholder')"
            @update:model-value="onTermInput"
        />
        <div v-if="materials.length > 1" class="ldd-filters" role="group" :aria-label="$tc('ld-opus.station.materialLabel')">
            <button
                type="button"
                class="ldd-filter"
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
                class="ldd-filter"
                :class="{ 'is--active': material === entry.key }"
                :aria-pressed="material === entry.key ? 'true' : 'false'"
                @click="material = entry.key"
            >
                {{ entry.label }} <b>{{ entry.count }}</b>
            </button>
        </div>
        <div v-if="queue" class="ldd-filters" role="group" :aria-label="$tc('ld-opus.station.dueLabel')">
            <button
                type="button"
                class="ldd-filter"
                :class="{ 'is--active': !showAll }"
                :aria-pressed="!showAll ? 'true' : 'false'"
                :title="$tc('ld-opus.station.dueTodayHelp')"
                @click="showAll = false"
            >
                {{ $tc('ld-opus.station.dueToday') }} <b>{{ dueSoonCount }}</b>
            </button>
            <button
                type="button"
                class="ldd-filter"
                :class="{ 'is--active': showAll }"
                :aria-pressed="showAll ? 'true' : 'false'"
                @click="showAll = true"
            >
                {{ $tc('ld-opus.station.dueAll') }} <b>{{ waitingAll.length }}</b>
            </button>
        </div>
        <span class="lu-station-view__spacer"></span>
        <span v-if="queue" class="ldd-muted lu-station-view__stand">
            {{ $tc('ld-opus.station.upcoming', queue.upcoming, { n: queue.upcoming }) }} ·
            {{ $tc('ld-opus.station.updated', 0, { time: formatTime(queue.generatedAt) }) }}
        </span>
        <mt-button variant="secondary" size="small" :disabled="isLoading" @click="load">
            <mt-icon name="regular-sync" size="14px" />
            {{ $tc('ld-opus.station.reload') }}
        </mt-button>
    </div>

    <div v-if="mayWork && isFiltered && queue" class="lu-station-view__bulk" role="group" :aria-label="$tc('ld-opus.bulk.label')">
        <mt-button
            variant="secondary"
            size="small"
            :disabled="!bulkStart.items.length || !!busyStep"
            :title="$tc('ld-opus.bulk.startHelp')"
            @click="openBulk('start')"
        >
            <mt-icon name="regular-play" size="14px" />
            {{ $tc('ld-opus.bulk.start', bulkStart.items.length, { n: bulkStart.items.length }) }}
        </mt-button>
        <mt-button
            variant="secondary"
            size="small"
            :disabled="!bulkFinish.items.length || !!busyStep"
            :title="$tc('ld-opus.bulk.finishHelp')"
            @click="openBulk('finish')"
        >
            <mt-icon name="regular-checkmark-s" size="14px" />
            {{ $tc('ld-opus.bulk.finish', bulkFinish.items.length, { n: bulkFinish.items.length }) }}
        </mt-button>
        <span class="ldd-muted">{{ $tc('ld-opus.bulk.hint') }}</span>
    </div>

    <p v-if="queue && hiddenLater" class="ldd-muted lu-station-view__hidden">
        <mt-icon name="regular-info-circle" size="12px" />
        {{ $tc('ld-opus.station.hiddenLater', hiddenLater, { n: hiddenLater }) }}
        <a href="#" @click.prevent="showAll = true">{{ $tc('ld-opus.station.showAll') }}</a>
    </p>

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
                :can-work="mayWork"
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
            <p v-if="!column.items.length" class="lu-station-view__none ldd-muted">{{ column.empty }}</p>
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
            :already-blocked="blocking.status === 'blocked'"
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

    <div v-if="bulk">
        <lu-bulk-modal
            :mode="bulk.mode"
            :station-name="station.name"
            :items="bulk.items"
            :skipped="bulk.skipped"
            :busy="bulk.busy"
            :progress="bulk.progress"
            @close="bulk = null"
            @confirm="runBulk"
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
</section>`,mixins:[y.getByName("notification"),y.getByName("lu-edit")],emits:["open-job","open-shipping","changed"],props:{station:{type:Object,required:!0},canWork:{type:Boolean,default:!1}},data(){return{queue:null,isLoading:!1,term:"",material:null,showAll:!1,busyStep:null,finishing:null,blocking:null,unblocking:null,rerouting:null,modalError:null,stepChecklist:null,checklistLoading:!1,presetKeys:null,reroutePreset:null,bulk:null,scanTerm:"",scanning:!1,lastScan:null,timer:null,termTimer:null}},computed:{mayWork(){return this.canWork&&this.luCanEdit},openItems(){return this.queue?[...this.queue.waiting,...this.queue.inProgress,...this.queue.blocked||[]]:[]},materials(){const t=new Map;return this.openItems.forEach(s=>{const e=s.job.lineItem.material;if(e){const i=t.get(e.key)||{key:e.key,label:e.label,count:0};i.count+=1,t.set(e.key,i)}}),[...t.values()]},columns(){const t=s=>this.material?s.filter(e=>{var i;return((i=e.job.lineItem.material)==null?void 0:i.key)===this.material}):s;return v.map(s=>{var e;return{...s,title:this.$tc(`ld-opus.station.columns.${s.key}`),empty:this.$tc(`ld-opus.station.columnsEmpty.${s.key}`),items:t(s.key==="waiting"?this.waitingVisible:((e=this.queue)==null?void 0:e[s.key])||[])}}).filter(s=>!s.hideEmpty||s.items.length)},waitingAll(){var t;return((t=this.queue)==null?void 0:t.waiting)||[]},waitingVisible(){return this.showAll?this.waitingAll:this.waitingAll.filter(f)},dueSoonCount(){return this.waitingAll.filter(f).length},hiddenLater(){return this.waitingAll.length-this.waitingVisible.length},heldGroups(){return new Set(this.openItems.filter(t=>t.collect&&t.status==="blocked").map(t=>t.collect.groupId))},isFiltered(){return!!this.material||!!this.term.trim()},bulkStart(){return this.bulkCandidates("waiting","start")},bulkFinish(){return this.bulkCandidates("inProgress","finish")},hasAnything(){return!!this.queue&&["waiting","inProgress","blocked","done"].some(t=>(this.queue[t]||[]).length)||!!this.term}},watch:{"station.id"(){this.queue=null,this.material=null,this.showAll=!1,this.load()}},created(){this.load(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&!this.finishing&&!this.blocking&&!this.unblocking&&!this.rerouting&&!this.bulk&&!this.busyStep&&!this.scanning&&this.load()},w)},beforeUnmount(){window.clearInterval(this.timer),window.clearTimeout(this.termTimer)},methods:{formatTime:$,onTermInput(){window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>this.load(),300)},async load(){this.isLoading=!0;try{const t=this.term.trim()?{term:this.term.trim()}:{};this.queue=await a.queue(this.station.id,t),this.$emit("changed",this.queue.station)}catch(t){this.showError(t,"ld-opus.errors.load")}finally{this.isLoading=!1}},bulkCandidates(t,s){const e=this.columns.find(l=>l.key===t),i=[],n=[];return((e==null?void 0:e.items)||[]).forEach(l=>{var o;l.collect?n.push({item:l,reason:"shipping"}):m(l.allowedActions,{canWork:this.mayWork}).includes(s)?s==="finish"&&((o=l.checklist)!=null&&o.required)?n.push({item:l,reason:"checklist"}):i.push(l):n.push({item:l,reason:"notAllowed"})}),{items:i,skipped:n}},openBulk(t){const{items:s,skipped:e}=t==="start"?this.bulkStart:this.bulkFinish;this.bulk={mode:t,items:[...s],skipped:[...e],busy:!1,progress:null}},async runBulk(t){const s=this.bulk;s.busy=!0;const e=[];let i=0;for(const l of s.items){s.progress={done:i,total:s.items.length};try{s.mode==="start"?await a.start(l.stepId,l.status):(await a.finish(l.stepId,l.status,t,null),b(l.stepId)),i+=1}catch(o){e.push(`${l.job.jobNumber} (${d(o).detail||this.$tc("ld-opus.errors.action")})`)}}const n=s.mode==="start"?"ld-opus.bulk.notify.started":"ld-opus.bulk.notify.finished";i&&this.createNotificationSuccess({message:this.$tc(n,i,{n:i,station:this.station.name})}),e.length&&this.createNotificationWarning({message:this.$tc("ld-opus.bulk.notify.failed",e.length,{n:e.length,jobs:e.join(", ")})}),this.bulk=null,await this.$nextTick(),this.load()},async start(t){this.busyStep=t.stepId;try{await a.start(t.stepId,t.status),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.started",0,{number:t.job.jobNumber,station:this.station.name})})}catch(s){this.showError(s,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},openShipping({item:t,finish:s}){this.$emit("open-shipping",t.job.order.id,s?t.collect.groupId:null)},async packStart(t){this.busyStep=t.stepId;try{const e=(await a.shippingView(t.job.order.id)).groups.find(n=>n.id===t.collect.groupId);if(!e){this.createNotificationWarning({message:this.$tc("ld-opus.shipping.changed")});return}await a.shipmentGroup(e.id,"start",{note:null},e.revision);const i=e.jobs.filter(n=>n.jobStatus!=="cancelled"&&!n.started).length;this.createNotificationSuccess({message:this.$tc("ld-opus.shipping.notify.started",i,{n:i,label:e.label})})}catch(s){this.showError(s,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},askFinish(t){this.modalError=null,this.finishing=t,this.loadChecklist(t)},openBlock(t){this.modalError=null,this.presetKeys=null,this.loadChecklist(t).then(()=>{this.blocking=t})},async loadChecklist(t){var s;if(this.stepChecklist=null,!!t.checklist){this.checklistLoading=!0;try{const e=await a.job(t.job.id);this.stepChecklist=((s=e.steps.find(i=>i.id===t.stepId))==null?void 0:s.checklist)||null}catch(e){this.showError(e,"ld-opus.errors.load")}finally{this.checklistLoading=!1}}},async deviate(t){const s=this.finishing;this.finishing=null,this.modalError=null,await this.$nextTick(),this.presetKeys=t,this.blocking=s},async scan(){const t=this.scanTerm.trim();if(t.length<2||this.scanning)return;const s=Date.now();if(this.lastScan&&this.lastScan.code===t&&s-this.lastScan.at<S){this.scanTerm="";return}this.lastScan={code:t,at:s},this.scanning=!0;try{const e=await a.queue(this.station.id,{}),n=["waiting","inProgress","blocked","done"].flatMap(l=>e[l]||[]).find(l=>k(l.job,t));n?await this.scanAction(n):await this.scanElsewhere(t)}catch(e){this.showError(e,"ld-opus.errors.load")}finally{this.scanning=!1,this.scanTerm="",this.focusScan()}},async scanAction(t){const s=t.job.jobNumber,e=this.station.name,i=m(t.allowedActions,{canWork:this.mayWork});if(t.collect&&t.status!=="done"){if(t.status!=="blocked"&&Array.isArray(t.collect.allowedActions)&&t.collect.allowedActions.includes("start"))await this.packStart(t);else{const n=Array.isArray(t.collect.allowedActions)&&(t.collect.allowedActions.includes("finish")||t.collect.allowedActions.includes("pickupReady"));this.openShipping({item:t,finish:n&&t.status!=="blocked"})}return}t.status==="waiting"&&i.includes("start")?await this.start(t):t.status==="in_progress"&&i.includes("finish")?t.checklist?this.askFinish(t):await this.finish(null,null,t):t.status==="blocked"?this.createNotificationWarning({message:this.$tc("ld-opus.scan.blocked",0,{number:s,station:e,reason:t.blockReason||this.$tc("ld-opus.station.blockedNoReason")})}):t.status==="done"?this.createNotificationInfo({message:this.$tc("ld-opus.scan.alreadyDone",0,{number:s,station:e})}):this.createNotificationWarning({message:this.$tc("ld-opus.scan.notAllowed",0,{number:s,station:e})})},async scanElsewhere(t){const{items:s}=await a.search(t),e=s.filter(n=>k(n,t)),i=e.length===1?e[0]:s.length===1?s[0]:null;if(i){const n=i.currentStation?i.currentStation.name:this.$tc("ld-opus.jobStatus."+i.status);this.createNotificationWarning({message:this.$tc("ld-opus.scan.elsewhere",0,{number:i.jobNumber,station:this.station.name,where:n})})}else s.length?this.createNotificationInfo({message:this.$tc("ld-opus.scan.several",s.length,{n:s.length,code:t})}):this.createNotificationWarning({message:this.$tc("ld-opus.scan.none",0,{code:t})})},focusScan(){this.$nextTick(()=>{var t,s,e;(e=(s=(t=this.$el)==null?void 0:t.querySelector)==null?void 0:s.call(t,".lu-station-view__scan input"))==null||e.focus()})},async finish(t,s,e=null){var n,l;const i=e||this.finishing;this.busyStep=i.stepId;try{await a.finish(i.stepId,i.status,t,s),b(i.stepId),this.createNotificationSuccess({message:i.nextStation?this.$tc("ld-opus.notify.finishedNext",0,{number:i.job.jobNumber,station:i.nextStation.name}):this.$tc("ld-opus.notify.finishedLast",0,{number:i.job.jobNumber})})}catch(o){const{code:h,meta:c,detail:u}=d(o);if(h==="OPUS__CHECKLIST_INCOMPLETE"){const r=(l=(n=c==null?void 0:c.job)==null?void 0:n.steps)==null?void 0:l.find(p=>p.id===i.stepId);r!=null&&r.checklist&&(this.stepChecklist=r.checklist),this.modalError=u,this.busyStep=null,e&&(this.finishing=i);return}this.showError(o,"ld-opus.errors.action")}this.busyStep=null,this.finishing=null,this.load()},async block({reasonCode:t,note:s,checkKeys:e,rerouteHint:i,holdJob:n=!0,workspaceId:l=null}){const o=this.blocking;this.busyStep=o.stepId,this.modalError=null;try{await a.block(o.stepId,o.status,t,s,e,{holdJob:n,workspaceId:l}),this.createNotificationWarning({message:this.$tc(n?"ld-opus.notify.blocked":"ld-opus.notify.problemReported",0,{number:o.job.jobNumber,station:this.station.name})}),this.blocking=null,this.presetKeys=null,e&&b(o.stepId),i!=null&&i.station&&(await this.$nextTick(),this.reroutePreset={stationId:i.station.id,reason:"reprint",note:s},this.rerouting={...o,status:"blocked"})}catch(h){const{status:c,meta:u,detail:r}=d(h);if(c===422){this.modalError=((u==null?void 0:u.errors)||[]).map(p=>p.message).join(" ")||r;return}this.blocking=null,this.showError(h,"ld-opus.errors.action")}finally{this.busyStep=null,this.blocking||this.load()}},async unblock(t){const s=this.unblocking;this.busyStep=s.stepId;try{await a.unblock(s.stepId,t),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:s.job.jobNumber,station:this.station.name})})}catch(e){this.showError(e,"ld-opus.errors.action")}finally{this.busyStep=null,this.unblocking=null,this.load()}},async rerouted({toStation:t}){const s=this.rerouting;this.rerouting=null,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.rerouted",0,{number:s.job.jobNumber,station:(t==null?void 0:t.name)||"–"})}),await this.$nextTick(),this.load()},async rerouteConflict(t){this.rerouting=null,this.showError(t,"ld-opus.errors.action"),await this.$nextTick(),this.load()},showError(t,s){const{status:e,detail:i}=d(t);if(e===409){this.createNotificationWarning({message:i||this.$tc("ld-opus.errors.conflict")});return}this.createNotificationError({message:i||this.$tc(s)})}}};export{N as default};
