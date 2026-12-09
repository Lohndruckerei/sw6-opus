import{o as l,a as p}from"./opus-api-o1L1lQSP.js";import{s as d}from"./setup-api-Cvh4d7QS.js";import{a as c,L as u}from"./constants-bavFkSiw.js";import"./ld-opus-CJNKfhEF.js";const{Mixin:r}=Shopware,f={template:`
<lu-workspace-frame
    class="lu-workspace"
    route="ld.opus.workspace"
    :title="$tc('ld-opus.workspace.title')"
    icon="regular-printer"
    :active="activeStation ? activeStation.id : 'opus'"
    :design-switch="true"
>
    <template #brand>
        <a href="#" class="lu-workspace-frame__brand" @click.prevent="toPicker">
            <mt-icon name="regular-printer" size="20px" />
            {{ $tc('ld-opus.workspace.title') }}
        </a>
    </template>

    <template #tabs>
        <lu-picker
            v-if="stationItems.length"
            class="lu-workspace__picker"
            :items="stationItems"
            :active="activeStation && !setupTab && !metrics ? activeStation.id : null"
            :recent="recent"
            :overview-label="$tc('ld-opus.workspace.allStations')"
            @select="onPick"
        />
    </template>

    <template #actions>
        <lu-job-search :initial-term="addressTerm" @open-job="onSearchOpen" @term-handled="clearAddressTerm" />
        <mt-button
            v-if="canMetrics"
            :variant="metrics ? 'primary' : 'secondary'"
            size="small"
            :aria-pressed="metrics ? 'true' : 'false'"
            @click="toMetrics"
        >
            <mt-icon name="regular-chart-line" size="14px" />
            {{ $tc('ld-opus.metrics.button') }}
        </mt-button>
        <mt-button
            :variant="setupTab ? 'primary' : 'secondary'"
            size="small"
            :aria-pressed="setupTab ? 'true' : 'false'"
            @click="toSetup"
        >
            <mt-icon name="regular-cog" size="14px" />
            {{ $tc('ld-opus.setup.button') }}
        </mt-button>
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

        <lu-setup v-else-if="setupTab" :tab="setupTab" :rule-id="ruleId" @stations-changed="loadStations" />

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
            <lu-shipping-view :order-id="orderId" :open-group-id="$route.query.group || null" :current-station-name="activeStation ? activeStation.name : null" :can-work="canWork" :can-plan="canPlan" @open-job="openJob($event, stationId)" />
        </template>

        <template v-else-if="jobId">
            <mt-button class="lu-workspace__back" variant="secondary" @click="closeJob">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ activeStation ? $tc('ld-opus.workspace.backTo', 0, { station: activeStation.name }) : $tc('ld-opus.workspace.back') }}
            </mt-button>
            <lu-job-file :job-id="jobId" :can-work="canWork" :can-plan="canPlan" @open-shipping="openShipping" />
        </template>

        <template v-else-if="activeStation">
            <h1 class="lu-workspace__heading">
                <span class="lu-sicon"><mt-icon :name="activeStation.icon || 'regular-cog'" size="18px" /></span>
                {{ activeStation.name }}
                <lu-status
                    v-if="activeStation.counts.overdue"
                    state="err"
                    :label="$tc('ld-opus.station.overdueCount', activeStation.counts.overdue, { n: activeStation.counts.overdue })"
                />
                <lu-status
                    v-if="activeStation.counts.blocked"
                    state="err"
                    :label="$tc('ld-opus.station.blockedCount', activeStation.counts.blocked, { n: activeStation.counts.blocked })"
                />
            </h1>
            <lu-station-view
                :station="activeStation"
                :can-work="canWork"
                @open-job="openJob($event, activeStation.id)"
                @open-shipping="openShipping"
                @changed="updateStation"
            />
        </template>

        <template v-else>
            <h1 class="lu-workspace__heading">{{ $tc('ld-opus.workspace.pickTitle') }}</h1>
            <lu-info-card name="workspace" :title="$tc('ld-opus.workspace.infoTitle')">
                {{ $tc('ld-opus.workspace.infoText') }}
            </lu-info-card>

            <template v-if="stations.length">
                <p class="lu-muted lu-workspace__board-help">
                    <mt-icon name="regular-info-circle" size="12px" />
                    {{ $tc('ld-opus.workspace.bottleneckHelp') }}
                </p>
                <lu-tile-board :groups="boardGroups" @select="selectStation" />
            </template>

            <mt-empty-state
                v-else-if="!isLoading && visibility && visibility.hint"
                class="lu-workspace__unassigned"
                :headline="$tc('ld-opus.workspace.unassignedTitle')"
                :description="visibility.hint"
                icon="regular-user"
            />

            <mt-empty-state
                v-else-if="!isLoading"
                :headline="$tc('ld-opus.workspace.noStationsTitle')"
                :description="$tc('ld-opus.workspace.noStationsText')"
                icon="regular-cog"
            />
        </template>
    </div>
</lu-workspace-frame>`,inject:["acl"],mixins:[r.getByName("lu-design"),r.getByName("notification"),r.getByName("lu-page-title")],props:{stationId:{type:String,default:null},jobId:{type:String,default:null},orderId:{type:String,default:null},setupTab:{type:String,default:null},ruleId:{type:String,default:null},metrics:{type:Boolean,default:!1}},metaInfo(){return{title:this.activeStation?`${this.activeStation.name} · Opus`:this.$tc("ld-opus.workspace.title")}},data(){return{stations:[],processes:[],visibility:null,isLoading:!1,isDemo:!1,recent:this.readRecent(),notFound:null}},computed:{showNotFound(){return!!this.notFound&&this.notFound.path===this.$route.fullPath},addressTerm(){const t=this.$route.query.term;return typeof t=="string"&&t.trim()?t.trim():null},activeStation(){return this.stations.find(t=>t.id===this.stationId)||null},stationItems(){return this.sortedStations.map(t=>{var e,o;return{name:t.id,label:t.name,icon:t.icon||"regular-cog",count:t.counts.waiting+t.counts.inProgress+t.counts.blocked,warn:t.counts.overdue>0||t.counts.blocked>0,group:((e=this.processOf(t))==null?void 0:e.id)||"",groupLabel:((o=this.processOf(t))==null?void 0:o.label)||"",warnText:[t.counts.overdue?this.$tc("ld-opus.station.overdueCount",t.counts.overdue,{n:t.counts.overdue}):null,t.counts.blocked?this.$tc("ld-opus.station.blockedCount",t.counts.blocked,{n:t.counts.blocked}):null].filter(Boolean).join(" · ")}})},sortedStations(){const t=e=>{const o=this.processOf(e);return o?o.position:Number.MAX_SAFE_INTEGER};return[...this.stations].sort((e,o)=>t(e)-t(o)||e.position-o.position)},boardGroups(){const t=new Map;return this.sortedStations.forEach(e=>{const o=this.processOf(e),s=(o==null?void 0:o.id)||"none";t.has(s)||t.set(s,{key:s,label:(o==null?void 0:o.label)||this.$tc("ld-opus.workspace.stationsLabel"),color:null,defaultColor:null,bottleneck:!1,items:[]});const i=t.get(s),a=this.tileOf(e);i.items.push(a),i.color=i.color||e.color||null,o&&o.defaultStationId===e.id&&e.color&&(i.defaultColor=e.color),i.bottleneck=i.bottleneck||a.state!=="ok"}),[...t.values()].map(({defaultColor:e,bottleneck:o,...s})=>({...s,color:e||s.color,state:o?"err":"ok",stateLabel:o?this.$tc("ld-opus.workspace.bottleneck"):null}))},canWork(){return this.acl.can("ld_opus.worker")},canPlan(){return this.acl.can("ld_opus.planner")},canMetrics(){return this.acl.can("ld_opus.metrics")}},watch:{jobId(){this.scrollTop()},orderId(){this.scrollTop()},setupTab(){this.scrollTop()},metrics(){this.scrollTop()},stationId(t){this.scrollTop(),this.remember(t),this.addRecent(t),!this.jobId&&!this.orderId&&this.loadStations()}},created(){this.loadStations(),this.remember(this.stationId)},methods:{scrollTop(){this.$el&&typeof this.$el.scrollTo=="function"&&this.$el.scrollTo({top:0})},async loadStations(){this.isLoading=!0;try{this.isDemo=await l.isDemo();const[{stations:t,visibility:e},o]=await Promise.all([l.stations(),d.processes().then(s=>s.processes||[]).catch(()=>[])]);this.stations=t,this.processes=o,this.addRecent(this.stationId),this.visibility=e||null,!this.stationId&&!this.jobId&&!this.orderId&&!this.setupTab&&!this.metrics&&this.openLastStation()}catch(t){this.createNotificationError({message:p(t).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},openLastStation(){if(this.$route.query.pick||this.$route.query.term)return;let t=null;try{t=window.localStorage.getItem(u)}catch{t=null}t&&this.stations.some(e=>e.id===t)&&this.selectStation(t,!0)},remember(t){if(!(!t||!this.stations.length||!this.stations.some(e=>e.id===t)))try{window.localStorage.setItem(u,t)}catch{}},processOf(t){return t.processId&&this.processes.find(e=>e.id===t.processId)||null},tileOf(t){const e=t.counts,o=e.waiting+e.inProgress+e.blocked,s=t.capacity&&o>t.capacity,i=[e.overdue?this.$tc("ld-opus.station.overdueCount",e.overdue,{n:e.overdue}):null,e.blocked?this.$tc("ld-opus.station.blockedCount",e.blocked,{n:e.blocked}):null,s?this.$tc("ld-opus.workspace.overCapacity",0,{n:t.capacity}):null].filter(Boolean),a=e.overdue||e.blocked?"err":s?"warn":"ok",n=e.offRoute?this.$tc("ld-opus.workspace.tileOffRoute",e.offRoute,{n:e.offRoute}):null;return{name:t.id,label:t.name,icon:t.icon||"regular-cog",count:o,parts:{active:e.inProgress,waiting:e.waiting,blocked:e.blocked},meta:[this.$tc("ld-opus.workspace.tileMeta",0,{active:e.inProgress,done:e.doneToday}),n].filter(Boolean).join(" · "),state:a,stateText:[...i,n].filter(Boolean).join(" · ")||null,inactive:!t.active}},onPick(t){if(t){this.selectStation(t);return}this.toPicker()},readRecent(){try{const t=JSON.parse(window.localStorage.getItem(c)||"[]");return Array.isArray(t)?t.filter(e=>typeof e=="string").slice(0,3):[]}catch{return[]}},addRecent(t){if(!(!t||!this.stations.some(e=>e.id===t))){this.recent=[t,...this.recent.filter(e=>e!==t)].slice(0,3);try{window.localStorage.setItem(c,JSON.stringify(this.recent))}catch{}}},updateStation(t){const e=this.stations.findIndex(o=>o.id===t.id);e>=0&&this.stations.splice(e,1,t),this.remember(t.id)},selectStation(t,e=!1){const o={name:"ld.opus.workspace",params:{stationId:t}};return e?this.$router.replace(o):this.$router.push(o)},toPicker(){this.$router.push({name:"ld.opus.workspace",params:{stationId:null},query:{pick:"1"}})},openJob(t,e,o=!1){const s={name:"ld.opus.job",params:{stationId:this.stationId||e||"-",jobId:t}};return o?this.$router.replace(s):this.$router.push(s)},onSearchOpen(t,e=!1){var o;this.openJob(t.id,(o=t.currentStation)==null?void 0:o.id,e)},clearAddressTerm(t=0,e=""){if(!this.$route.query.term)return;const o=Object.fromEntries(Object.entries(this.$route.query).filter(([i])=>i!=="term")),s={...this.$route,query:this.stationId?o:{...o,pick:"1"}};this.notFound=t===0?{term:e||this.addressTerm,path:this.$router.resolve(s).fullPath}:null,this.$router.replace(s)},leaveNotFound(){this.notFound=null,this.stationId||this.toPicker()},openShipping(t,e=null){this.$router.push({name:"ld.opus.shipping",params:{stationId:this.stationId||"-",orderId:t},query:e?{group:e}:{}})},closeJob(){if(this.activeStation){this.selectStation(this.activeStation.id);return}this.toPicker()},toMetrics(){this.$router.push({name:"ld.opus.metrics"})},toSetup(){this.$router.push({name:"ld.opus.setup",params:{tab:"stationen"}})}}};export{f as default};
