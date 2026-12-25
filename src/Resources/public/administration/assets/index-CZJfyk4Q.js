import c from"./opus-api-xbI6gr2k.js";import{p as f,R as $,i as b,C as I}from"./constants-B7HO9a6W.js";import{h as k,f as j}from"./format-CI0EC6MI.js";import{o as _}from"./move-CIfZ1xDm.js";import{clearChecklistDraft as p}from"./index-C-5ldvS3.js";import{A as N,a as g,m as A,b as E}from"./move-BQG-ZIjM.js";import{l as m}from"./ld-opus-7PrVPL0E.js";const S="lu.opus.station.dueFilter";function C(){try{return window.localStorage.getItem(S)!=="today"}catch{return!0}}function T(t){try{window.localStorage.setItem(S,t?"all":"today")}catch{}}const B=3e3,x=50,q=4;function L(t){return!!t&&(t.isContentEditable||["INPUT","TEXTAREA","SELECT"].includes(t.tagName))}function y(t){return String(t||"").replace(/\s+/g,"").toUpperCase()}function w(t,e){const i=String(e).trim(),s=i.replace(/-/g,"").toLowerCase();return/^[0-9a-f]{32}$/.test(s)&&String(t.id).toLowerCase()===s||y(t.jobNumber)===y(i)}const{Mixin:v}=Shopware,O={template:`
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

    <div v-if="selectedItems.length" class="lu-station-view__marked" role="toolbar" :aria-label="$tc('ld-opus.mark.count', selectedItems.length, { n: selectedItems.length })">
        <strong>{{ $tc('ld-opus.mark.count', selectedItems.length, { n: selectedItems.length }) }}</strong>
        <!-- 0.33 (DESIGN.md 7.53): derselbe Werkzeugkasten wie an der Karte, für alle markierten -->
        <ldd-position-tools :move="marked.move" :move-button="marked.moveButton" :return-button="marked.returnButton" :busy="!!busyStep || !!bulk" @moved="afterMove">
            <template #next>
                <mt-button size="small" variant="primary" class="is--main" :disabled="!markedFinish.items.length || !!busyStep" @click="openMarked">
                    <mt-icon name="regular-checkmark-s" size="12px" /> {{ $tc('ld-opus.mark.finish', 0, { n: markedFinish.items.length }) }}
                </mt-button>
            </template>
        </ldd-position-tools>
        <span v-if="marked.hint" class="ldd-muted">{{ marked.hint }}</span>
        <mt-button size="small" variant="secondary" @click="selected = []">{{ $tc('ld-opus.mark.clear') }}</mt-button>
    </div>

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
                :busy="busyStep === item.stepId || doneSteps.some((d) => d.id === item.stepId)"
                :selectable="mayWork"
                :selected="selected.includes(item.stepId)"
                @select="toggle"
                @moved="afterMove"
                @start="start"
                @finish="askFinish"
                @block="openBlock"
                @unblock="unblocking = $event"
                @reroute="rerouting = $event"
                @open="$emit('open-job', $event.job.id)"
                @ticket="showTicket"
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

    <div v-if="ticket">
        <lu-ticket-modal
            :key="ticket.item.stepId + ticket.action"
            :job-id="ticket.item.job.id"
            :job-number="ticket.item.job.jobNumber"
            :step-id="ticket.item.stepId"
            :station-id="station.id"
            :version="ticketCard ? ticketCard.configurationVersion : null"
            :outdated="!!(ticketCard || ticket.item).ticketOutdated"
            :can-print="mayWork"
            :changed-job="ticket.job"
            :action="ticket.action"
            @close="ticket = null"
            @retry="retryChanged"
            @printed="load"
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
</section>`,mixins:[v.getByName("notification"),v.getByName("lu-edit")],emits:["open-job","changed","select-machine"],props:{station:{type:Object,required:!0},canWork:{type:Boolean,default:!1},machines:{type:Array,default:null},hasOtherMachine:{type:Boolean,default:!0}},data(){return{queue:null,isLoading:!1,gangs:[],gangCreating:!1,term:"",material:null,showAll:C(),busyStep:null,ticket:null,finishing:null,doneSteps:[],blocking:null,unblocking:null,rerouting:null,selected:[],modalError:null,stepChecklist:null,checklistLoading:!1,presetKeys:null,reroutePreset:null,bulk:null,scanTerm:"",scanning:!1,lastScan:null,timer:null,termTimer:null}},computed:{mayWork(){return this.canWork&&this.luCanEdit},selectedItems(){return this.columns.flatMap(t=>t.items).filter(t=>this.selected.includes(t.stepId))},canRelocate(){var i,s;const t=Shopware.Service("acl"),e=((s=(i=this.queue)==null?void 0:i.station)==null?void 0:s.effectiveRouteLevel)??this.station.effectiveRouteLevel??"view";return this.mayWork&&(t.can("ld_opus.planner")||t.can("ld_opus.route_all")||t.can("ld_opus.route")&&e!=="view")},marked(){var r,d,h;const t=this.selectedItems,e=t.filter(a=>{var u;return((u=a.moveButton)==null?void 0:u.mode)!=="none"&&(a.ordoPositionId||a.job.kind||this.canRelocate)}),i=e.filter(a=>{var u;return((u=a.moveButton)==null?void 0:u.mode)!=="fetch"}),s=i.length?i:e,o=((r=t.find(a=>{var u;return((u=a.moveButton)==null?void 0:u.mode)==="none"}))==null?void 0:r.moveButton.reason)||"",n=s.length&&s.length<t.length?this.$tc("ld-opus.mark.partly",0,{n:s.length,all:t.length,reason:o}).trim():"";if(!s.length)return{move:null,moveButton:((d=t[0])==null?void 0:d.moveButton)||null,returnButton:((h=t[0])==null?void 0:h.returnButton)||null,hint:n};const l=s.length===1?A(s[0].ordoPositionId,s[0].job,this.mayWork,!0):null;return l?{move:l,moveButton:s[0].moveButton||null,returnButton:s[0].returnButton||null,hint:n}:{move:{positionIds:s.map(g),labels:Object.fromEntries(s.map(a=>[g(a),a.job.jobNumber])),client:E({stationId:this.station.id,items:s,tc:this.$tc.bind(this),canRelocate:this.canRelocate&&this.hasOtherMachine})},moveButton:null,returnButton:this.markedReturn(s),hint:n}},markedFinish(){return this.splitByAction(this.selectedItems,"finish")},activeFilters(){return(this.showAll?0:1)+(this.material?1:0)},filterSummary(){const t=[];if(this.showAll||t.push(this.$tc("ld-opus.station.dueToday")),this.material){const e=this.materials.find(i=>i.key===this.material);t.push(`${this.$tc("ld-opus.job.material")}: ${e?e.label:this.material}`)}return t.join(" · ")},machineItems(){return(this.machines||[]).map(t=>({name:t.id,label:t.name,icon:t.icon||"regular-cog",count:t.open??null}))},tools(){var e,i;const t=[];return this.mayWork&&this.isFiltered&&this.queue&&(t.push({key:"bulk-start",icon:"regular-play",edit:!0,disabled:!this.bulkStart.items.length||!!this.busyStep,label:this.$tc("ld-opus.bulk.start",this.bulkStart.items.length,{n:this.bulkStart.items.length}),tooltip:this.$tc("ld-opus.bulk.startHelp")}),t.push({key:"bulk-finish",icon:"regular-checkmark-s",edit:!0,disabled:!this.bulkFinish.items.length||!!this.busyStep,label:this.$tc("ld-opus.bulk.finish",this.bulkFinish.items.length,{n:this.bulkFinish.items.length}),tooltip:this.$tc("ld-opus.bulk.finishHelp")})),this.mayWork&&this.station.gangs&&t.push({key:"gang",icon:"regular-layer-group",edit:!0,disabled:(((e=this.queue)==null?void 0:e.waiting)||[]).length<2&&!this.gangs.length,label:this.$tc("ld-opus.gang.create.open"),tooltip:(((i=this.queue)==null?void 0:i.waiting)||[]).length<2&&!this.gangs.length?this.$tc("ld-opus.gang.create.openDisabledHelp"):this.$tc("ld-opus.gang.create.openHelp")}),t.push({key:"reload",icon:"regular-sync",label:this.$tc("ld-opus.station.reload"),disabled:this.isLoading}),t},openItems(){return this.queue?[...this.queue.waiting,...this.queue.inProgress,...this.queue.blocked||[]]:[]},materials(){const t=new Map;return this.openItems.forEach(e=>{const i=e.material||e.job.lineItem.material;if(i){const s=t.get(i.key)||{key:i.key,label:i.label,count:0};s.count+=1,t.set(i.key,s)}}),[...t.values()]},ticketCard(){return this.openItems.find(t=>{var e;return t.stepId===((e=this.ticket)==null?void 0:e.item.stepId)})||null},columns(){return I.filter(t=>t.key!=="done").map(t=>{var e;return{...t,title:this.$tc(`ld-opus.station.columns.${t.key}`),empty:this.$tc(`ld-opus.station.columnsEmpty.${t.key}`),items:this.keepMaterial(t.key==="waiting"?this.waitingVisible:((e=this.queue)==null?void 0:e[t.key])||[])}}).filter(t=>!t.hideEmpty||t.items.length)},doneItems(){var t;return this.keepMaterial(((t=this.queue)==null?void 0:t.done)||[])},doneSummary(){const t=this.doneItems[0];return t&&t.finishedAt?this.$tc("ld-opus.station.doneSummary",0,{number:t.job.jobNumber,time:k(t.finishedAt)}):""},waitingAll(){var t;return((t=this.queue)==null?void 0:t.waiting)||[]},waitingVisible(){return this.showAll?this.waitingAll:this.waitingAll.filter(b)},dueSoonCount(){return this.waitingAll.filter(b).length},hiddenLater(){return this.waitingAll.length-this.waitingVisible.length},filteredOutWaiting(){return!this.showAll&&this.hiddenLater>0&&!this.waitingVisible.length&&!this.material},isFiltered(){return!!this.material||!!this.term.trim()},bulkStart(){return this.bulkCandidates("waiting","start")},bulkFinish(){return this.bulkCandidates("inProgress","finish")},hasAnything(){return!!this.queue&&["waiting","inProgress","blocked","done"].some(t=>(this.queue[t]||[]).length)||!!this.term}},watch:{"station.id"(){this.queue=null,this.selected=[],this.material=null,this.load()},showAll(t){T(t)}},created(){this.load(),this.offMoved=_(()=>this.load()),this.scanBuffer={text:"",at:0,first:0},this.onScannerKey=t=>this.scannerKey(t),window.addEventListener("keydown",this.onScannerKey,!0),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&!this.finishing&&!this.blocking&&!this.unblocking&&!this.rerouting&&!this.bulk&&!this.busyStep&&!this.scanning&&!document.querySelector("dialog[open]")&&this.load()},$)},beforeUnmount(){this.offMoved(),window.removeEventListener("keydown",this.onScannerKey,!0),window.clearInterval(this.timer),window.clearTimeout(this.termTimer)},methods:{formatDateTime:j,formatTime:k,toggle(t){this.selected=this.selected.includes(t.stepId)?this.selected.filter(e=>e!==t.stepId):[...this.selected,t.stepId]},afterMove(t){const e=((t==null?void 0:t.results)||[]).filter(i=>!i.ok);this.selected=this.selectedItems.filter(i=>e.some(s=>(s.positionId||s.id)===g(i))).map(i=>i.stepId),e.length&&e.length<t.results.length&&!document.querySelector("dialog[open]")&&this.createNotificationWarning({message:e.map(i=>`${i.label||""} ${i.error||""}`.trim()).join(" ")})},markedReturn(t){var s,o;const e=t.find(n=>{var l;return!((l=n.returnButton)!=null&&l.enabled)}),i=[...new Set(t.map(n=>{var l,r;return(r=(l=n.returnButton)==null?void 0:l.target)==null?void 0:r.stationName}).filter(Boolean))];return{positionId:N,enabled:!e,text:((s=t.find(n=>{var l;return(l=n.returnButton)==null?void 0:l.text}))==null?void 0:s.returnButton.text)||"",reason:e?[e.job.jobNumber,(o=e.returnButton)==null?void 0:o.reason].filter(Boolean).join(": "):null,target:e?null:{stationId:null,stationName:i.join(", "),workspaceName:null}}},keepMaterial(t){return this.material?t.filter(e=>{var i;return((i=e.material||e.job.lineItem.material)==null?void 0:i.key)===this.material}):t},onTool(t){t==="bulk-start"?this.openBulk("start"):t==="bulk-finish"?this.openBulk("finish"):t==="gang"?this.gangCreating=!0:t==="reload"&&this.load()},resetFilters(){this.showAll=!0,this.material=null},onTermInput(){window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>this.load(),300)},async load(){this.isLoading=!0;const t=Date.now();try{const e=this.term.trim()?{term:this.term.trim()}:{};this.queue=await c.queue(this.station.id,e),this.doneSteps=this.doneSteps.filter(i=>i.at>=t),this.$emit("changed",this.queue.station),await this.loadGangs()}catch(e){this.showError(e,"ld-opus.errors.load")}finally{this.isLoading=!1}},async loadGangs(){const t=[...new Set([...this.queue.waiting,...this.queue.inProgress,...this.queue.blocked||[]].filter(i=>i.gang&&i.gang.here>0).map(i=>i.gang.id))],e=await Promise.all(t.map(i=>c.gang(i).then(s=>s.gang).catch(()=>null)));this.gangs=e.filter(i=>i&&i.status==="open")},bulkCandidates(t,e){var i;return this.splitByAction(((i=this.columns.find(s=>s.key===t))==null?void 0:i.items)||[],e)},splitByAction(t,e){const i=[],s=[];return t.forEach(o=>{var n;f(o.allowedActions,{canWork:this.mayWork}).includes(e)?e==="finish"&&((n=o.checklist)!=null&&n.required)?s.push({item:o,reason:"checklist"}):i.push(o):s.push({item:o,reason:"notAllowed"})}),{items:i,skipped:s}},openBulk(t){const{items:e,skipped:i}=t==="start"?this.bulkStart:this.bulkFinish;this.bulk={mode:t,items:[...e],skipped:[...i],busy:!1,progress:null}},openMarked(){const{items:t,skipped:e}=this.markedFinish;this.bulk={mode:"finish",items:[...t],skipped:[...e],busy:!1,progress:null}},async runBulk(t){const e=this.bulk;e.busy=!0;const i=[];let s=0;for(const n of e.items){e.progress={done:s,total:e.items.length};try{e.mode==="start"?await c.start(n.stepId,n.status,n.configurationVersion):(await c.finish(n.stepId,n.status,t,null,n.configurationVersion),this.doneSteps.push({id:n.stepId,at:Date.now()}),p(n.stepId)),s+=1}catch(l){i.push(`${n.job.jobNumber} (${m(l).detail||this.$tc("ld-opus.errors.action")})`)}}const o=e.mode==="start"?"ld-opus.bulk.notify.started":"ld-opus.bulk.notify.finished";s&&this.createNotificationSuccess({message:this.$tc(o,s,{n:s,station:this.station.name})}),i.length&&this.createNotificationWarning({message:this.$tc("ld-opus.bulk.notify.failed",i.length,{n:i.length,jobs:i.join(", ")})}),this.bulk=null,await this.$nextTick(),this.load()},async start(t){this.busyStep=t.stepId;try{await c.start(t.stepId,t.status,t.configurationVersion),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.started",0,{number:t.job.jobNumber,station:this.station.name})})}catch(e){this.configurationChanged(e,t,"start")||this.showError(e,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},showTicket(t){this.ticket={item:t,job:null,action:"start"}},configurationChanged(t,e,i){const{code:s,meta:o}=m(t);return s!=="OPUS__CONFIGURATION_CHANGED"||!(o!=null&&o.job)?!1:(this.ticket={item:e,job:o.job,action:i},!0)},async retryChanged(t){const{item:e,action:i}=this.ticket,s={...e,status:t.status,configurationVersion:t.configurationVersion};this.ticket=null,await this.$nextTick(),i==="start"?await this.start(s):e.checklist?this.askFinish(s):await this.finish(null,null,s)},askFinish(t){this.doneSteps.some(e=>e.id===t.stepId)||(this.modalError=null,this.finishing=t,this.loadChecklist(t))},openBlock(t){this.modalError=null,this.presetKeys=null,this.loadChecklist(t).then(()=>{this.blocking=t})},async loadChecklist(t){var e;if(this.stepChecklist=null,!!t.checklist){this.checklistLoading=!0;try{const i=await c.job(t.job.id);this.stepChecklist=((e=i.steps.find(s=>s.id===t.stepId))==null?void 0:e.checklist)||null}catch(i){this.showError(i,"ld-opus.errors.load")}finally{this.checklistLoading=!1}}},async deviate(t){const e=this.finishing;this.finishing=null,this.modalError=null,await this.$nextTick(),this.presetKeys=t,this.blocking=e},async scan(){const t=this.scanTerm.trim();if(t.length<2)return;const e=Date.now();if(!(this.scanning&&!(this.lastScan&&this.lastScan.code===t))){if(this.lastScan&&this.lastScan.code===t&&e-this.lastScan.at<B){this.scanTerm="",this.createNotificationInfo({message:this.$tc("ld-opus.scan.repeat",0,{code:t})});return}if(!this.scanning){this.lastScan={code:t,at:e},this.scanning=!0;try{const i=await c.queue(this.station.id,{}),o=["waiting","inProgress","blocked","done"].flatMap(n=>i[n]||[]).find(n=>w(n.job,t));if(o){const n=this.openItems.find(l=>l.stepId===o.stepId);await this.scanAction(n!=null&&n.configurationVersion?{...o,configurationVersion:n.configurationVersion}:o)}else await this.scanElsewhere(t)}catch(i){this.showError(i,"ld-opus.errors.load")}finally{this.scanning=!1,this.scanTerm="",this.focusScan()}}}},scannerKey(t){var o,n;const e=!!((n=(o=t.target)==null?void 0:o.closest)!=null&&n.call(o,".lu-station-view__scan"));if(!this.mayWork||L(t.target)&&!e||t.ctrlKey||t.altKey||t.metaKey||this.finishing||this.ticket||this.blocking||this.unblocking||this.rerouting||this.bulk||this.gangCreating||document.querySelector("dialog[open]"))return;const i=Date.now(),s=this.scanBuffer;if(i-s.at>500&&(s.text=""),s.at=i,t.key==="Enter"){const l=s.text,r=l.length>1&&(i-s.first)/l.length<=x;s.text="",r&&l.length>=q&&(t.preventDefault(),this.scanTerm=l,this.scan());return}t.key.length===1&&(s.text===""&&(s.first=i),s.text+=t.key)},async scanAction(t){const e=t.job.jobNumber,i=this.station.name,s=f(t.allowedActions,{canWork:this.mayWork});t.status==="waiting"&&!s.includes("finish")&&s.includes("start")?await this.start(t):["waiting","in_progress"].includes(t.status)&&s.includes("finish")?t.checklist?this.askFinish(t):await this.finish(null,null,t):t.status==="blocked"?this.createNotificationWarning({message:this.$tc("ld-opus.scan.blocked",0,{number:e,station:i,reason:t.blockReason||this.$tc("ld-opus.station.blockedNoReason")})}):t.status==="done"?this.createNotificationInfo({message:this.$tc("ld-opus.scan.alreadyDone",0,{number:e,station:i})}):this.createNotificationWarning({message:this.$tc("ld-opus.scan.notAllowed",0,{number:e,station:i})})},async scanElsewhere(t){const{items:e}=await c.search(t),i=e.filter(o=>w(o,t)),s=i.length===1?i[0]:e.length===1?e[0]:null;if(s){const o=s.currentStation?s.currentStation.name:this.$tc("ld-opus.jobStatus."+s.status);this.createNotificationWarning({message:this.$tc("ld-opus.scan.elsewhere",0,{number:s.jobNumber,station:this.station.name,where:o})})}else e.length?this.createNotificationInfo({message:this.$tc("ld-opus.scan.several",e.length,{n:e.length,code:t})}):this.createNotificationWarning({message:this.$tc("ld-opus.scan.none",0,{code:t})})},focusScan(){this.$nextTick(()=>{var t,e,i;(i=(e=(t=this.$el)==null?void 0:t.querySelector)==null?void 0:e.call(t,".lu-station-view__scan input"))==null||i.focus()})},async finish(t,e,i=null){var o,n;const s=i||this.finishing;this.busyStep=s.stepId;try{await c.finish(s.stepId,s.status,t,e,s.configurationVersion),this.doneSteps.push({id:s.stepId,at:Date.now()}),p(s.stepId),this.createNotificationSuccess({message:s.nextStation?this.$tc("ld-opus.notify.finishedNext",0,{number:s.job.jobNumber,station:s.nextStation.name}):this.$tc("ld-opus.notify.finishedLast",0,{number:s.job.jobNumber})})}catch(l){const{code:r,meta:d,detail:h}=m(l);if(r==="OPUS__CHECKLIST_INCOMPLETE"){const a=(n=(o=d==null?void 0:d.job)==null?void 0:o.steps)==null?void 0:n.find(u=>u.id===s.stepId);a!=null&&a.checklist&&(this.stepChecklist=a.checklist),this.modalError=h,this.busyStep=null,i&&(this.finishing=s);return}r==="OPUS__CONFIGURATION_CHANGED"?(this.finishing=null,await this.$nextTick(),this.configurationChanged(l,s,"finish")):this.showError(l,"ld-opus.errors.action")}this.busyStep=null,this.finishing=null,this.load()},async block({reasonCode:t,note:e,checkKeys:i,rerouteHint:s,holdJob:o=!0,workspaceId:n=null}){const l=this.blocking;this.busyStep=l.stepId,this.modalError=null;try{await c.block(l.stepId,l.status,t,e,i,{holdJob:o,workspaceId:n}),this.createNotificationWarning({message:this.$tc(o?"ld-opus.notify.blocked":"ld-opus.notify.problemReported",0,{number:l.job.jobNumber,station:this.station.name})}),this.blocking=null,this.presetKeys=null,i&&p(l.stepId),s!=null&&s.station&&(await this.$nextTick(),this.reroutePreset={stationId:s.station.id,reason:"reprint",note:e},this.rerouting={...l,status:"blocked"})}catch(r){const{status:d,meta:h,detail:a}=m(r);if(d===422){this.modalError=((h==null?void 0:h.errors)||[]).map(u=>u.message).join(" ")||a;return}this.blocking=null,this.showError(r,"ld-opus.errors.action")}finally{this.busyStep=null,this.blocking||this.load()}},async unblock(t){const e=this.unblocking;this.busyStep=e.stepId;try{await c.unblock(e.stepId,t),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:e.job.jobNumber,station:this.station.name})})}catch(i){this.showError(i,"ld-opus.errors.action")}finally{this.busyStep=null,this.unblocking=null,this.load()}},async rerouted({toStation:t}){const e=this.rerouting;this.rerouting=null,this.createNotificationSuccess({message:this.$tc("ld-opus.notify.rerouted",0,{number:e.job.jobNumber,station:(t==null?void 0:t.name)||"–"})}),await this.$nextTick(),this.load()},async rerouteConflict(t){this.rerouting=null,this.showError(t,"ld-opus.errors.action"),await this.$nextTick(),this.load()},showError(t,e){const{status:i,detail:s}=m(t);if(i===409){this.createNotificationWarning({message:s||this.$tc("ld-opus.errors.conflict")});return}this.createNotificationError({message:s||this.$tc(e)})}}};export{O as default};
