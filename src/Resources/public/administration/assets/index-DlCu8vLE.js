import o from"./opus-api-Q_rIBh7E.js";import{p as g,R as v,i as b,C as $}from"./constants-_LMzsqjQ.js";import{h as f,f as j}from"./format-CI0EC6MI.js";import{clearChecklistDraft as m}from"./index-C-5ldvS3.js";import{k as d}from"./ld-opus-BX_oq3y_.js";const S="lu.opus.station.dueFilter";function I(){try{return window.localStorage.getItem(S)!=="today"}catch{return!0}}function A(t){try{window.localStorage.setItem(S,t?"all":"today")}catch{}}const _=3e3,E=50,N=4;function T(t){return!!t&&(t.isContentEditable||["INPUT","TEXTAREA","SELECT"].includes(t.tagName))}function k(t){return String(t||"").replace(/\s+/g,"").toUpperCase()}function y(t,i){const e=String(i).trim(),s=e.replace(/-/g,"").toLowerCase();return/^[0-9a-f]{32}$/.test(s)&&String(t.id).toLowerCase()===s||k(t.jobNumber)===k(e)}const{Mixin:w}=Shopware,F={template:`
<section class="lu-station-view">
    <!-- Welle 5 (DESIGN.md 7.30, Konzept §11.10): eine Stationsleiste direkt unter der Überschrift. Links Filter (eingeklappt,
         „Heute fällig“ ist ein Filter wie die anderen) und Suche/Scan, rechts die Sonderfunktionen: Maschinenwahl (ldd-picker,
         nur wenn die Ordo-Station mehrere Maschinen hat), Sammelform, Charge (alle gefilterten starten/fertig), Neu laden. -->
    <ldd-station-bar
        :name="'opus-station'"
        :active-filters="activeFilters"
        :filter-summary="filterSummary"
        :tools="tools"
        @tool="onTool"
        @reset-filters="resetFilters"
    >
        <template #search>
            <form v-if="mayWork" class="lu-station-view__scan" @submit.prevent="scan">
                <mt-text-field
                    v-model="scanTerm"
                    :aria-label="$tc('ld-opus.scan.label')"
                    :placeholder="$tc('ld-opus.scan.placeholder')"
                    v-tooltip="$tc('ld-opus.scan.help')"
                />
            </form>
            <mt-text-field
                v-model="term"
                class="lu-station-view__term"
                :aria-label="$tc('ld-opus.station.filterLabel')"
                :placeholder="$tc('ld-opus.station.filterPlaceholder')"
                v-tooltip="$tc('ld-opus.station.filterHelp')"
                @update:model-value="onTermInput"
            />
        </template>
        <template #filters>
            <div class="ldd-filters" role="group" :aria-label="$tc('ld-opus.station.dueLabel')">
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
        </template>
        <template v-if="machines && machines.length > 1" #tools>
            <ldd-picker
                class="lu-station-view__machine"
                :items="machineItems"
                :active="station.id"
                @select="(id) => id && $emit('select-machine', id)"
            />
        </template>
    </ldd-station-bar>

    <ldd-info-card name="station" :title="$tc('ld-opus.station.infoTitle')" start-closed>
        {{ $tc('ld-opus.station.infoText') }}
    </ldd-info-card>

    <p v-if="queue" class="ldd-muted lu-station-view__stand">
        {{ $tc('ld-opus.station.upcoming', queue.upcoming, { n: queue.upcoming }) }} ·
        {{ $tc('ld-opus.station.updated', 0, { time: formatDateTime(queue.generatedAt, { short: true }) }) }}
    </p>

    <!-- 0.21: Sammelformen, deren Mitglieder gerade an dieser Maschine stehen -->
    <div v-if="gangs.length" class="lu-station-view__gangs">
        <lu-gang-card
            v-for="gang in gangs"
            :key="gang.id"
            :gang="gang"
            :station-id="station.id"
            :can-work="mayWork"
            @changed="load"
            @open-job="$emit('open-job', $event)"
        />
    </div>

    <p v-if="queue && hiddenLater && waitingVisible.length" class="ldd-muted lu-station-view__hidden">
        <mt-icon name="regular-info-circle" size="12px" />
        {{ $tc('ld-opus.station.hiddenLater', hiddenLater, { n: hiddenLater }) }}
        <a href="#" @click.prevent="showAll = true">{{ $tc('ld-opus.station.showAll') }}</a>
    </p>

    <!-- Volltest 2 (A-30): immer dieselben Spalten, auch wenn nichts offen ist; der leere Zustand steht je Spalte
         („Kein Job wartet.“), statt einer eigenen Seite „Nichts zu tun“ mit zweitem „Neu laden“ -->
    <div class="lu-station-view__columns" :class="'lu-station-view__columns--' + columns.length">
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
                :busy="busyStep === item.stepId || doneSteps.some((d) => d.id === item.stepId)"
                @start="start"
                @finish="askFinish"
                @block="openBlock"
                @unblock="unblocking = $event"
                @reroute="rerouting = $event"
                @shipping="openShipping"
                @pack-start="packStart"
                @open="$emit('open-job', $event.job.id)"
            />
            <!-- U1 (Korrekturen vor Neuaufbau): Blendet der Vorfilter „Heute fällig“ alles in „Wartet“ aus, nennt der leere
                 Zustand den Filter und bietet „Alle zeigen“ an, statt „Kein Job wartet“ zu behaupten -->
            <mt-empty-state
                v-if="column.key === 'waiting' && !column.items.length && filteredOutWaiting"
                class="lu-station-view__filtered-empty"
                :headline="$tc('ld-opus.station.dueEmptyTitle')"
                :description="$tc('ld-opus.station.dueEmptyText', hiddenLater, { n: hiddenLater, filter: $tc('ld-opus.station.dueToday') })"
                icon="regular-filter"
                :button-text="$tc('ld-opus.station.showAll')"
                @button-click="showAll = true"
            />
            <p v-else-if="!column.items.length" class="lu-station-view__none ldd-muted">{{ column.empty }}</p>
        </section>
    </div>

    <!-- Testtag 15.12. (A8): „Heute fertig“ als eingeklappter, waagerechter Streifen unter den Spalten; aufgeklappt eine schlichte
         Liste (Job, Uhrzeit, wer, weiter an). Offen/zu merkt ldd-section je Browser. -->
    <ldd-section
        v-if="queue && hasAnything && doneItems.length"
        class="lu-station-view__done"
        name="opus-station"
        :title="$tc('ld-opus.station.columns.done')"
        icon="regular-checkmark-s"
        :count="doneItems.length"
        :summary="doneSummary"
    >
        <ul class="lu-station-view__done-list">
            <li v-for="item in doneItems" :key="item.stepId" class="lu-station-view__done-row">
                <a href="#" class="lu-station-view__done-job" @click.prevent="$emit('open-job', item.job.id)">{{ item.job.jobNumber }}</a>
                <span class="lu-station-view__done-label">{{ item.job.lineItem.label }}</span>
                <span class="lu-station-view__done-time">{{ item.finishedAt ? formatTime(item.finishedAt) : '–' }}</span>
                <span class="ldd-muted">{{ item.finishedBy ? item.finishedBy.name : '–' }}</span>
                <span class="ldd-muted">
                    {{ item.nextStation ? $tc('ld-opus.station.doneNext', 0, { station: item.nextStation.name }) : $tc('ld-opus.station.doneLast') }}
                </span>
            </li>
        </ul>
    </ldd-section>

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
            :quick-check="!!station.shipping"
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

    <div v-if="gangCreating">
        <lu-gang-modal
            :station-id="station.id"
            :station-name="station.name"
            @close="gangCreating = false"
            @changed="gangCreating = false; load()"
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
</section>`,mixins:[w.getByName("notification"),w.getByName("lu-edit")],emits:["open-job","open-shipping","changed","select-machine"],props:{station:{type:Object,required:!0},canWork:{type:Boolean,default:!1},machines:{type:Array,default:null}},data(){return{queue:null,isLoading:!1,gangs:[],gangCreating:!1,term:"",material:null,showAll:I(),busyStep:null,finishing:null,doneSteps:[],blocking:null,unblocking:null,rerouting:null,modalError:null,stepChecklist:null,checklistLoading:!1,presetKeys:null,reroutePreset:null,bulk:null,scanTerm:"",scanning:!1,lastScan:null,timer:null,termTimer:null}},computed:{mayWork(){return this.canWork&&this.luCanEdit},activeFilters(){return(this.showAll?0:1)+(this.material?1:0)},filterSummary(){const t=[];if(this.showAll||t.push(this.$tc("ld-opus.station.dueToday")),this.material){const i=this.materials.find(e=>e.key===this.material);t.push(`${this.$tc("ld-opus.job.material")}: ${i?i.label:this.material}`)}return t.join(" · ")},machineItems(){return(this.machines||[]).map(t=>({name:t.id,label:t.name,icon:t.icon||"regular-cog",count:t.open??null}))},tools(){var i,e;const t=[];return this.mayWork&&this.isFiltered&&this.queue&&(t.push({key:"bulk-start",icon:"regular-play",edit:!0,disabled:!this.bulkStart.items.length||!!this.busyStep,label:this.$tc("ld-opus.bulk.start",this.bulkStart.items.length,{n:this.bulkStart.items.length}),tooltip:this.$tc("ld-opus.bulk.startHelp")}),t.push({key:"bulk-finish",icon:"regular-checkmark-s",edit:!0,disabled:!this.bulkFinish.items.length||!!this.busyStep,label:this.$tc("ld-opus.bulk.finish",this.bulkFinish.items.length,{n:this.bulkFinish.items.length}),tooltip:this.$tc("ld-opus.bulk.finishHelp")})),this.mayWork&&this.station.gangs&&t.push({key:"gang",icon:"regular-layer-group",edit:!0,disabled:(((i=this.queue)==null?void 0:i.waiting)||[]).length<2&&!this.gangs.length,label:this.$tc("ld-opus.gang.create.open"),tooltip:(((e=this.queue)==null?void 0:e.waiting)||[]).length<2&&!this.gangs.length?this.$tc("ld-opus.gang.create.openDisabledHelp"):this.$tc("ld-opus.gang.create.openHelp")}),t.push({key:"reload",icon:"regular-sync",label:this.$tc("ld-opus.station.reload"),disabled:this.isLoading}),t},openItems(){return this.queue?[...this.queue.waiting,...this.queue.inProgress,...this.queue.blocked||[]]:[]},materials(){const t=new Map;return this.openItems.forEach(i=>{const e=i.job.lineItem.material;if(e){const s=t.get(e.key)||{key:e.key,label:e.label,count:0};s.count+=1,t.set(e.key,s)}}),[...t.values()]},columns(){return $.filter(t=>t.key!=="done").map(t=>{var i;return{...t,title:this.$tc(`ld-opus.station.columns.${t.key}`),empty:this.$tc(`ld-opus.station.columnsEmpty.${t.key}`),items:this.keepMaterial(t.key==="waiting"?this.waitingVisible:((i=this.queue)==null?void 0:i[t.key])||[])}}).filter(t=>!t.hideEmpty||t.items.length)},doneItems(){var t;return this.keepMaterial(((t=this.queue)==null?void 0:t.done)||[])},doneSummary(){const t=this.doneItems[0];return t&&t.finishedAt?this.$tc("ld-opus.station.doneSummary",0,{number:t.job.jobNumber,time:f(t.finishedAt)}):""},waitingAll(){var t;return((t=this.queue)==null?void 0:t.waiting)||[]},waitingVisible(){return this.showAll?this.waitingAll:this.waitingAll.filter(b)},dueSoonCount(){return this.waitingAll.filter(b).length},hiddenLater(){return this.waitingAll.length-this.waitingVisible.length},filteredOutWaiting(){return!this.showAll&&this.hiddenLater>0&&!this.waitingVisible.length&&!this.material},heldGroups(){return new Set(this.openItems.filter(t=>t.collect&&t.status==="blocked").map(t=>t.collect.groupId))},isFiltered(){return!!this.material||!!this.term.trim()},bulkStart(){return this.bulkCandidates("waiting","start")},bulkFinish(){return this.bulkCandidates("inProgress","finish")},hasAnything(){return!!this.queue&&["waiting","inProgress","blocked","done"].some(t=>(this.queue[t]||[]).length)||!!this.term}},watch:{"station.id"(){this.queue=null,this.material=null,this.load()},showAll(t){A(t)}},created(){this.load(),this.scanBuffer={text:"",at:0,first:0},this.onScannerKey=t=>this.scannerKey(t),window.addEventListener("keydown",this.onScannerKey,!0),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&!this.finishing&&!this.blocking&&!this.unblocking&&!this.rerouting&&!this.bulk&&!this.busyStep&&!this.scanning&&this.load()},v)},beforeUnmount(){window.removeEventListener("keydown",this.onScannerKey,!0),window.clearInterval(this.timer),window.clearTimeout(this.termTimer)},methods:{formatDateTime:j,formatTime:f,keepMaterial(t){return this.material?t.filter(i=>{var e;return((e=i.job.lineItem.material)==null?void 0:e.key)===this.material}):t},onTool(t){t==="bulk-start"?this.openBulk("start"):t==="bulk-finish"?this.openBulk("finish"):t==="gang"?this.gangCreating=!0:t==="reload"&&this.load()},resetFilters(){this.showAll=!0,this.material=null},onTermInput(){window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>this.load(),300)},async load(){this.isLoading=!0;const t=Date.now();try{const i=this.term.trim()?{term:this.term.trim()}:{};this.queue=await o.queue(this.station.id,i),this.doneSteps=this.doneSteps.filter(e=>e.at>=t),this.$emit("changed",this.queue.station),await this.loadGangs()}catch(i){this.showError(i,"ld-opus.errors.load")}finally{this.isLoading=!1}},async loadGangs(){const t=[...new Set([...this.queue.waiting,...this.queue.inProgress,...this.queue.blocked||[]].filter(e=>e.gang&&e.gang.here>0).map(e=>e.gang.id))],i=await Promise.all(t.map(e=>o.gang(e).then(s=>s.gang).catch(()=>null)));this.gangs=i.filter(e=>e&&e.status==="open")},bulkCandidates(t,i){const e=this.columns.find(l=>l.key===t),s=[],n=[];return((e==null?void 0:e.items)||[]).forEach(l=>{var a;l.collect?n.push({item:l,reason:"shipping"}):g(l.allowedActions,{canWork:this.mayWork}).includes(i)?i==="finish"&&((a=l.checklist)!=null&&a.required)?n.push({item:l,reason:"checklist"}):s.push(l):n.push({item:l,reason:"notAllowed"})}),{items:s,skipped:n}},openBulk(t){const{items:i,skipped:e}=t==="start"?this.bulkStart:this.bulkFinish;this.bulk={mode:t,items:[...i],skipped:[...e],busy:!1,progress:null}},async runBulk(t){const i=this.bulk;i.busy=!0;const e=[];let s=0;for(const l of i.items){i.progress={done:s,total:i.items.length};try{i.mode==="start"?await o.start(l.stepId,l.status):(await o.finish(l.stepId,l.status,t,null),this.doneSteps.push({id:l.stepId,at:Date.now()}),m(l.stepId)),s+=1}catch(a){e.push(`${l.job.jobNumber} (${d(a).detail||this.$tc("ld-opus.errors.action")})`)}}const n=i.mode==="start"?"ld-opus.bulk.notify.started":"ld-opus.bulk.notify.finished";s&&this.createNotificationSuccess({message:this.$tc(n,s,{n:s,station:this.station.name})}),e.length&&this.createNotificationWarning({message:this.$tc("ld-opus.bulk.notify.failed",e.length,{n:e.length,jobs:e.join(", ")})}),this.bulk=null,await this.$nextTick(),this.load()},async start(t){this.busyStep=t.stepId;try{await o.start(t.stepId,t.status),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.started",0,{number:t.job.jobNumber,station:this.station.name})})}catch(i){this.showError(i,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},openShipping({item:t,finish:i}){this.$emit("open-shipping",t.job.order.id,i?t.collect.groupId:null)},async packStart(t){this.busyStep=t.stepId;try{const e=(await o.shippingView(t.job.order.id)).groups.find(n=>n.id===t.collect.groupId);if(!e){this.createNotificationWarning({message:this.$tc("ld-opus.shipping.changed")});return}await o.shipmentGroup(e.id,"start",{note:null},e.revision);const s=e.jobs.filter(n=>n.jobStatus!=="cancelled"&&!n.started).length;this.createNotificationSuccess({message:this.$tc("ld-opus.shipping.notify.started",s,{n:s,label:e.label})})}catch(i){this.showError(i,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},askFinish(t){this.doneSteps.some(i=>i.id===t.stepId)||(this.modalError=null,this.finishing=t,this.loadChecklist(t))},openBlock(t){this.modalError=null,this.presetKeys=null,this.loadChecklist(t).then(()=>{this.blocking=t})},async loadChecklist(t){var i;if(this.stepChecklist=null,!!t.checklist){this.checklistLoading=!0;try{const e=await o.job(t.job.id);this.stepChecklist=((i=e.steps.find(s=>s.id===t.stepId))==null?void 0:i.checklist)||null}catch(e){this.showError(e,"ld-opus.errors.load")}finally{this.checklistLoading=!1}}},async deviate(t){const i=this.finishing;this.finishing=null,this.modalError=null,await this.$nextTick(),this.presetKeys=t,this.blocking=i},async scan(){const t=this.scanTerm.trim();if(t.length<2)return;const i=Date.now();if(!(this.scanning&&!(this.lastScan&&this.lastScan.code===t))){if(this.lastScan&&this.lastScan.code===t&&i-this.lastScan.at<_){this.scanTerm="",this.createNotificationInfo({message:this.$tc("ld-opus.scan.repeat",0,{code:t})});return}if(!this.scanning){this.lastScan={code:t,at:i},this.scanning=!0;try{const e=await o.queue(this.station.id,{}),n=["waiting","inProgress","blocked","done"].flatMap(l=>e[l]||[]).find(l=>y(l.job,t));n?await this.scanAction(n):await this.scanElsewhere(t)}catch(e){this.showError(e,"ld-opus.errors.load")}finally{this.scanning=!1,this.scanTerm="",this.focusScan()}}}},scannerKey(t){var n,l;const i=!!((l=(n=t.target)==null?void 0:n.closest)!=null&&l.call(n,".lu-station-view__scan"));if(!this.mayWork||T(t.target)&&!i||t.ctrlKey||t.altKey||t.metaKey||this.finishing||this.blocking||this.unblocking||this.rerouting||this.bulk||this.gangCreating)return;const e=Date.now(),s=this.scanBuffer;if(e-s.at>500&&(s.text=""),s.at=e,t.key==="Enter"){const a=s.text,r=a.length>1&&(e-s.first)/a.length<=E;s.text="",r&&a.length>=N&&(t.preventDefault(),this.scanTerm=a,this.scan());return}t.key.length===1&&(s.text===""&&(s.first=e),s.text+=t.key)},async scanAction(t){const i=t.job.jobNumber,e=this.station.name,s=g(t.allowedActions,{canWork:this.mayWork});if(t.collect&&t.status!=="done"){if(t.status!=="blocked"&&Array.isArray(t.collect.allowedActions)&&t.collect.allowedActions.includes("start"))await this.packStart(t);else{const n=Array.isArray(t.collect.allowedActions)&&(t.collect.allowedActions.includes("finish")||t.collect.allowedActions.includes("pickupReady"));this.openShipping({item:t,finish:n&&t.status!=="blocked"})}return}t.status==="waiting"&&!s.includes("finish")&&s.includes("start")?await this.start(t):["waiting","in_progress"].includes(t.status)&&s.includes("finish")?t.checklist?this.askFinish(t):await this.finish(null,null,t):t.status==="blocked"?this.createNotificationWarning({message:this.$tc("ld-opus.scan.blocked",0,{number:i,station:e,reason:t.blockReason||this.$tc("ld-opus.station.blockedNoReason")})}):t.status==="done"?this.createNotificationInfo({message:this.$tc("ld-opus.scan.alreadyDone",0,{number:i,station:e})}):this.createNotificationWarning({message:this.$tc("ld-opus.scan.notAllowed",0,{number:i,station:e})})},async scanElsewhere(t){const{items:i}=await o.search(t),e=i.filter(n=>y(n,t)),s=e.length===1?e[0]:i.length===1?i[0]:null;if(s){const n=s.currentStation?s.currentStation.name:this.$tc("ld-opus.jobStatus."+s.status);this.createNotificationWarning({message:this.$tc("ld-opus.scan.elsewhere",0,{number:s.jobNumber,station:this.station.name,where:n})})}else i.length?this.createNotificationInfo({message:this.$tc("ld-opus.scan.several",i.length,{n:i.length,code:t})}):this.createNotificationWarning({message:this.$tc("ld-opus.scan.none",0,{code:t})})},focusScan(){this.$nextTick(()=>{var t,i,e;(e=(i=(t=this.$el)==null?void 0:t.querySelector)==null?void 0:i.call(t,".lu-station-view__scan input"))==null||e.focus()})},async finish(t,i,e=null){var n,l;const s=e||this.finishing;this.busyStep=s.stepId;try{await o.finish(s.stepId,s.status,t,i),this.doneSteps.push({id:s.stepId,at:Date.now()}),m(s.stepId),this.createNotificationSuccess({message:s.nextStation?this.$tc("ld-opus.notify.finishedNext",0,{number:s.job.jobNumber,station:s.nextStation.name}):this.$tc("ld-opus.notify.finishedLast",0,{number:s.job.jobNumber})})}catch(a){const{code:r,meta:c,detail:h}=d(a);if(r==="OPUS__CHECKLIST_INCOMPLETE"){const u=(l=(n=c==null?void 0:c.job)==null?void 0:n.steps)==null?void 0:l.find(p=>p.id===s.stepId);u!=null&&u.checklist&&(this.stepChecklist=u.checklist),this.modalError=h,this.busyStep=null,e&&(this.finishing=s);return}this.showError(a,"ld-opus.errors.action")}this.busyStep=null,this.finishing=null,this.load()},async block({reasonCode:t,note:i,checkKeys:e,rerouteHint:s,holdJob:n=!0,workspaceId:l=null}){const a=this.blocking;this.busyStep=a.stepId,this.modalError=null;try{await o.block(a.stepId,a.status,t,i,e,{holdJob:n,workspaceId:l}),this.createNotificationWarning({message:this.$tc(n?"ld-opus.notify.blocked":"ld-opus.notify.problemReported",0,{number:a.job.jobNumber,station:this.station.name})}),this.blocking=null,this.presetKeys=null,e&&m(a.stepId),s!=null&&s.station&&(await this.$nextTick(),this.reroutePreset={stationId:s.station.id,reason:"reprint",note:i},this.rerouting={...a,status:"blocked"})}catch(r){const{status:c,meta:h,detail:u}=d(r);if(c===422){this.modalError=((h==null?void 0:h.errors)||[]).map(p=>p.message).join(" ")||u;return}this.blocking=null,this.showError(r,"ld-opus.errors.action")}finally{this.busyStep=null,this.blocking||this.load()}},async unblock(t){const i=this.unblocking;this.busyStep=i.stepId;try{await o.unblock(i.stepId,t),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:i.job.jobNumber,station:this.station.name})})}catch(e){this.showError(e,"ld-opus.errors.action")}finally{this.busyStep=null,this.unblocking=null,this.load()}},async rerouted({toStation:t}){const i=this.rerouting;this.rerouting=null,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.rerouted",0,{number:i.job.jobNumber,station:(t==null?void 0:t.name)||"–"})}),await this.$nextTick(),this.load()},async rerouteConflict(t){this.rerouting=null,this.showError(t,"ld-opus.errors.action"),await this.$nextTick(),this.load()},showError(t,i){const{status:e,detail:s}=d(t);if(e===409){this.createNotificationWarning({message:s||this.$tc("ld-opus.errors.conflict")});return}this.createNotificationError({message:s||this.$tc(i)})}}};export{F as default};
