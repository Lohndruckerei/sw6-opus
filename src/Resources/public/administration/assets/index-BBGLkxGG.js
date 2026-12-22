import d,{refreshWorkspaces as u}from"./opus-api-CX8q1O2p.js";import{s as p}from"./setup-api-DsaTLLRa.js";import{L as c}from"./constants-_LMzsqjQ.js";import{k as h,M as m,q as f}from"./ld-opus-IgJBn8M_.js";const b="overview",{Mixin:r}=Shopware,a="lo-order-panel";function g(){return Shopware.Component.getComponentRegistry().has(a)}const w={template:`
<ldd-workspace-frame
    class="lu-workspace"
    route="ld.opus.workspace"
    :title="$tc('ld-opus.workspace.title')"
    icon="regular-printer"
    :active="activeEntry"
    :heading="heading"
    :station-id="ordoStationId"
    :station-ws="ordoStationWs"
    :side-title="$tc('ld-opus.workspace.orderPanel')"
    @nav="onNav"
>
    <template v-if="headingStation" #heading-actions>
        <ldd-status
            v-if="headingStation.counts.overdue"
            state="err"
            :label="$tc('ld-opus.station.overdueCount', headingStation.counts.overdue, { n: headingStation.counts.overdue })"
        />
        <ldd-status
            v-if="headingStation.counts.blocked"
            state="err"
            :label="$tc('ld-opus.station.blockedCount', headingStation.counts.blocked, { n: headingStation.counts.blocked })"
        />
    </template>

    <!-- Admin-Design 3.0 (DESIGN.md 7.18): Stationen, Einrichtung stehen in der linken Leiste
         (registerWorkspace entries), die Kopfleiste trägt nur noch die Suche -->
    <template #search>
        <lu-job-search :initial-term="addressTerm" @open-job="onSearchOpen" @term-handled="clearAddressTerm" />
    </template>

<div class="lu-workspace__content">
        <mt-banner v-if="isDemo && !setupTab" class="lu-workspace__demo" variant="attention" :title="$tc('ld-opus.workspace.demoTitle')">
            {{ $tc('ld-opus.workspace.demoText') }}
        </mt-banner>

        <lu-metrics v-if="metrics && canMetrics" />

        <mt-empty-state
            v-else-if="metrics"
            :headline="$tc('ld-opus.metrics.noPermissionTitle')"
            :description="$tc('ld-opus.metrics.noPermissionText')"
            icon="regular-lock"
        />

        <ldd-view-note
            v-else-if="setupTab && !canView"
            :who="$tc('ld-opus.setup.viewNoteWho')"
            :action="$tc('ld-opus.setup.viewNoteAction')"
        />

        <lu-setup v-else-if="setupTab" :tab="setupTab" :rule-id="ruleId" @stations-changed="onStationsChanged" />

        <mt-empty-state
            v-else-if="showNotFound"
            class="lu-workspace__not-found"
            :headline="$tc('ld-opus.workspace.notFoundTitle')"
            :description="$tc('ld-opus.workspace.notFoundText', 0, { term: notFound.term })"
            icon="regular-search"
            :button-text="$tc('ld-opus.workspace.notFoundButton')"
            @button-click="leaveNotFound"
        />

        <template v-else-if="orderId">
            <mt-button class="lu-workspace__back" variant="secondary" @click="closeJob">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ activeStation ? $tc('ld-opus.workspace.backTo', 0, { station: activeStation.name }) : $tc('ld-opus.workspace.back') }}
            </mt-button>
            <lu-shipping-view ref="shippingView" :order-id="orderId" :open-group-id="$route.query.group || null" :current-station-name="activeStation ? activeStation.name : null" :can-work="canWork" :can-plan="canPlan" @open-job="openJob($event, stationId)" />
        </template>

        <template v-else-if="jobId">
            <mt-button class="lu-workspace__back" variant="secondary" @click="closeJob">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ activeStation ? $tc('ld-opus.workspace.backTo', 0, { station: activeStation.name }) : $tc('ld-opus.workspace.back') }}
            </mt-button>
            <lu-job-file ref="jobFile" :job-id="jobId" :can-work="canWork" :can-plan="canPlan" :shipping-station-ids="shippingStationIds" @loaded="onJobLoaded" @open-shipping="openShipping" />
        </template>

        <template v-else-if="activeStation">
            <!-- Welle 5: Maschinenwahl (Ordo-Station mit mehreren Maschinen) als ldd-picker rechts in der Stationsleiste -->
            <lu-station-view
                :station="activeStation"
                :can-work="canWork"
                :machines="machineChoices"
                @select-machine="selectStation($event, true)"
                @open-job="openJob($event, activeStation.id)"
                @open-shipping="openShipping"
                @changed="updateStation"
            />
        </template>

        <!-- Volltest 2 (A-31): Station in der Adresse, Liste noch nicht da → laden, nicht die Übersicht mit Hilfetext oder
             „Noch keine Maschine“ zeigen (auf der ausgelasteten VM dauert das mehrere Sekunden) -->
        <mt-loader v-else-if="stationId && !stationsLoaded" size="32px" />

        <!-- A-31: Station in der Adresse, aber nicht unter den sichtbaren – sagen, was fehlt -->
        <mt-empty-state
            v-else-if="stationId && stationId !== '-'"
            class="lu-workspace__not-assigned"
            :headline="$tc('ld-opus.workspace.stationHiddenTitle')"
            :description="$tc('ld-opus.workspace.stationHiddenText')"
            icon="regular-user"
            :button-text="$tc('ld-opus.workspace.allStations')"
            @button-click="toPicker"
        />

        <template v-else>
            <ldd-info-card name="workspace" :title="$tc('ld-opus.workspace.infoTitle')">
                {{ $tc('ld-opus.workspace.infoText') }}
            </ldd-info-card>

            <template v-if="stations.length">
                <p class="ldd-muted lu-workspace__board-help">
                    <mt-icon name="regular-info-circle" size="12px" />
                    {{ $tc('ld-opus.workspace.bottleneckHelp') }}
                </p>
                <ldd-tile-board :groups="boardGroups" @select="selectStation" />
            </template>

            <mt-empty-state
                v-else-if="stationsLoaded && visibility && visibility.hint"
                class="lu-workspace__unassigned"
                :headline="$tc('ld-opus.workspace.unassignedTitle')"
                :description="visibility.hint"
                icon="regular-user"
            />

            <mt-empty-state
                v-else-if="stationsLoaded"
                :headline="$tc('ld-opus.workspace.noStationsTitle')"
                :description="$tc('ld-opus.workspace.noStationsText')"
                icon="regular-cog"
            />
        </template>
    </div>

    <!-- A3 (Bedienung Runde 2, DESIGN.md 7.17): Ordos Seitenleiste „Auftrag“ neben Akte und Versand-Ansicht, nur wenn Ordo
         sie registriert hat (lose Kopplung über den Namen, Ordo-Vertrag 1.20, 5.11) -->
    <template v-if="orderPanel" #side>
        <component :is="orderPanel.component" :order-id="orderPanel.orderId" :line-item-id="orderPanel.lineItemId" :station-id="$route.query.station || null" @changed="onOrderPanelChanged" />
    </template>
</ldd-workspace-frame>`,inject:["acl"],mixins:[r.getByName("ldd-design"),r.getByName("notification"),r.getByName("ldd-page-title")],props:{stationId:{type:String,default:null},jobId:{type:String,default:null},orderId:{type:String,default:null},setupTab:{type:String,default:null},ruleId:{type:String,default:null},metrics:{type:Boolean,default:!1}},metaInfo(){return{title:this.activeStation?`${this.activeStation.name} · Opus`:this.$tc("ld-opus.workspace.title")}},data(){return{stations:[],processes:[],visibility:null,isLoading:!1,stationsLoaded:!1,isDemo:!1,notFound:null,fileOrder:null,firstOpen:!0,stationNav:null}},computed:{shippingStationIds(){return this.stations.filter(t=>t.shipping).map(t=>t.id)},showNotFound(){return!!this.notFound&&this.notFound.path===this.$route.fullPath},addressTerm(){const t=this.$route.query.term;return typeof t=="string"&&t.trim()?t.trim():null},activeStation(){return this.stations.find(t=>t.id===this.stationId)||null},ordoStationId(){const t=this.$route.query.station;return typeof t=="string"&&t?t:null},ordoStationWs(){const t=this.$route.query.ws;return typeof t=="string"&&t?t:null},ordoStation(){var o;if(!this.ordoStationId||!this.stationNav||!this.activeStation)return null;const e=(this.stationNav.workspaces||[]).flatMap(s=>s.stations||[]).find(s=>s.id===this.ordoStationId),i=(((o=e==null?void 0:e.config)==null?void 0:o.opusStationIds)||[]).map(String);return e&&i.includes(this.activeStation.id)?{...e,machineIds:i}:null},machineGroup(){if(!this.ordoStation)return null;const t=this.ordoStation.machineIds.map(e=>this.stations.find(i=>i.id===e)).filter(Boolean);return t.length>1?t:null},machineChoices(){return this.machineGroup?this.machineGroup.map(t=>({id:t.id,name:t.name,icon:t.icon,open:this.openOf(t)})):null},headingStation(){return this.activeStation&&!this.jobId&&!this.orderId&&!this.setupTab&&!this.metrics&&!this.showNotFound?this.activeStation:null},heading(){var t,e;return this.metrics?this.$tc("ld-opus.metrics.title"):this.setupTab||this.ruleId?this.$tc("ld-opus.setup.title"):this.jobId||this.orderId||this.showNotFound?null:this.activeStation?((t=this.ordoStation)==null?void 0:t.label)||((e=this.ordoStation)==null?void 0:e.name)||this.activeStation.name:this.stationId?null:this.$tc("ld-opus.workspace.allStations")},activeEntry(){return this.metrics?m:this.setupTab||this.ruleId?f:this.stationId&&this.stationId!=="-"?this.stationId:this.jobId||this.orderId?null:b},sortedStations(){const t=e=>{const i=this.processOf(e);return i?i.position:Number.MAX_SAFE_INTEGER};return[...this.stations].sort((e,i)=>t(e)-t(i)||e.position-i.position)},boardGroups(){const t=new Map;return this.sortedStations.forEach(e=>{const i=this.processOf(e),o=(i==null?void 0:i.id)||"none";t.has(o)||t.set(o,{key:o,label:(i==null?void 0:i.label)||this.$tc("ld-opus.workspace.stationsLabel"),color:null,defaultColor:null,bottleneck:!1,items:[]});const s=t.get(o),n=this.tileOf(e);s.items.push(n),s.color=s.color||e.color||null,i&&i.defaultStationId===e.id&&e.color&&(s.defaultColor=e.color),s.bottleneck=s.bottleneck||n.state!=="ok"}),[...t.values()].map(({defaultColor:e,bottleneck:i,...o})=>({...o,color:e||o.color,state:i?"err":"ok",stateLabel:i?this.$tc("ld-opus.workspace.bottleneck"):null}))},orderPanel(){return g()?this.orderId?{component:a,orderId:this.orderId,lineItemId:null}:this.jobId&&this.fileOrder&&this.fileOrder.jobId===this.jobId&&this.fileOrder.orderId?{component:a,orderId:this.fileOrder.orderId,lineItemId:this.fileOrder.lineItemId}:null:null},canView(){return this.acl.can("ld_opus.viewer")},canWork(){return this.acl.can("ld_opus.worker")},canPlan(){return this.acl.can("ld_opus.planner")},canMetrics(){return this.acl.can("ld_opus.metrics")}},watch:{jobId(){this.scrollTop()},orderId(){this.scrollTop()},setupTab(){this.scrollTop()},metrics(){this.scrollTop()},stationId(t){this.scrollTop(),this.remember(t),!this.jobId&&!this.orderId&&this.loadStations()}},created(){this.loadStations(),this.remember(this.stationId)},methods:{scrollTop(){this.$el&&typeof this.$el.scrollTo=="function"&&this.$el.scrollTo({top:0})},async loadStations(){if(!this.canView){this.stationsLoaded=!0;return}this.isLoading=!0;try{this.isDemo=await d.isDemo();const[{stations:t,visibility:e},i]=await Promise.all([d.stations(),p.processes().then(o=>o.processes||[]).catch(()=>[])]);this.stations=t,this.processes=i,this.visibility=e||null,this.stationsLoaded=!0,this.firstOpen&&!this.stationId&&!this.jobId&&!this.orderId&&!this.setupTab&&!this.metrics&&this.openLastStation(),this.firstOpen=!1}catch(t){this.createNotificationError({message:h(t).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},openLastStation(){if(this.$route.query.pick||this.$route.query.term)return;let t=null;try{t=window.localStorage.getItem(c)}catch{t=null}t&&this.stations.some(e=>e.id===t)&&this.selectStation(t,!0)},remember(t){if(!(!t||!this.stations.length||!this.stations.some(e=>e.id===t)))try{window.localStorage.setItem(c,t)}catch{}},processOf(t){return t.processId&&this.processes.find(e=>e.id===t.processId)||null},tileOf(t){const e=t.counts,i=e.waiting+e.inProgress+e.blocked,o=t.capacity&&i>t.capacity,s=[e.overdue?this.$tc("ld-opus.station.overdueCount",e.overdue,{n:e.overdue}):null,e.blocked?this.$tc("ld-opus.station.blockedCount",e.blocked,{n:e.blocked}):null,o?this.$tc("ld-opus.workspace.overCapacity",0,{n:t.capacity}):null].filter(Boolean),n=e.overdue||e.blocked?"err":o?"warn":"ok",l=e.offRoute?this.$tc("ld-opus.workspace.tileOffRoute",e.offRoute,{n:e.offRoute}):null;return{name:t.id,label:t.name,icon:t.icon||"regular-cog",count:i,parts:{active:e.inProgress,waiting:e.waiting,blocked:e.blocked},meta:[this.$tc("ld-opus.workspace.tileMeta",0,{active:e.inProgress,done:e.doneToday}),l].filter(Boolean).join(" · "),state:n,stateText:[...s,l].filter(Boolean).join(" · ")||null,inactive:!t.active}},updateStation(t){const e=this.stations.findIndex(i=>i.id===t.id);e>=0&&this.stations.splice(e,1,t),this.remember(t.id)},navQuery(){const t={};return this.ordoStationId&&(t.station=this.ordoStationId),this.ordoStationWs&&(t.ws=this.ordoStationWs),t},openOf(t){const e=t.counts||{};return(e.waiting||0)+(e.inProgress||0)+(e.blocked||0)},onNav(t){this.stationNav=t||null},selectStation(t,e=!1){const i={name:"ld.opus.workspace",params:{stationId:t},query:this.navQuery()};return e?this.$router.replace(i):this.$router.push(i)},toPicker(){this.$router.push({name:"ld.opus.workspace",params:{stationId:null},query:{pick:"1"}})},openJob(t,e,i=!1){const o={name:"ld.opus.job",params:{stationId:this.stationId||e||"-",jobId:t},query:this.navQuery()};return i?this.$router.replace(o):this.$router.push(o)},onSearchOpen(t,e=!1){var i;this.openJob(t.id,(i=t.currentStation)==null?void 0:i.id,e)},clearAddressTerm(t=0,e=""){if(!this.$route.query.term)return;const i=Object.fromEntries(Object.entries(this.$route.query).filter(([s])=>s!=="term")),o={...this.$route,query:this.stationId?i:{...i,pick:"1"}};this.notFound=t===0?{term:e||this.addressTerm,path:this.$router.resolve(o).fullPath}:null,this.$router.replace(o)},leaveNotFound(){this.notFound=null,this.stationId||this.toPicker()},openShipping(t,e=null){this.$router.push({name:"ld.opus.shipping",params:{stationId:this.stationId||"-",orderId:t},query:{...this.navQuery(),...e?{group:e}:{}}})},onStationsChanged(){this.loadStations(),u()},onJobLoaded(t){var e,i;this.fileOrder=t?{jobId:t.id,orderId:((e=t.order)==null?void 0:e.id)||null,lineItemId:((i=t.lineItem)==null?void 0:i.id)||null}:null},onOrderPanelChanged(){const t=this.$refs.jobFile||this.$refs.shippingView;t&&typeof t.load=="function"&&t.load()},closeJob(){if(this.activeStation){this.selectStation(this.activeStation.id);return}this.toPicker()}}};export{w as default};
