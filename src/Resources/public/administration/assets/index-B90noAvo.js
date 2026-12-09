import{o as l,a as p}from"./opus-api-CShkTXug.js";import{s as d}from"./setup-api-BZTVYaip.js";import{a as c,L as u}from"./constants-bavFkSiw.js";import{i as m}from"./ld-opus-CcD81du5.js";const{Mixin:r}=Shopware,v={template:`
<div class="lu-workspace" :class="luDesignClass">
    <header class="lu-workspace__bar">
        <a href="#" class="lu-workspace__brand" @click.prevent="toPicker">
            <mt-icon name="regular-printer" size="20px" />
            {{ $tc('ld-opus.workspace.title') }}
        </a>
        <lu-picker
            v-if="stationItems.length"
            class="lu-workspace__picker"
            :items="stationItems"
            :active="activeStation && !setupTab && !metrics ? activeStation.id : null"
            :recent="recent"
            :overview-label="$tc('ld-opus.workspace.allStations')"
            @select="onPick"
        />
        <span class="lu-workspace__spacer"></span>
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
        <lu-design-switch />
        <span class="lu-workspace__user">{{ userName }}</span>
        <mt-button v-if="!opusOnly" variant="secondary" size="small" @click="toAdministration">
            {{ $tc('ld-opus.workspace.toAdministration') }}
        </mt-button>
        <mt-button variant="secondary" size="small" @click="logout">{{ $tc('ld-opus.workspace.logout') }}</mt-button>
    </header>

    <main class="lu-workspace__main">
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
    </main>
</div>`,inject:["acl","loginService"],mixins:[r.getByName("lu-design"),r.getByName("notification"),r.getByName("lu-page-title")],props:{stationId:{type:String,default:null},jobId:{type:String,default:null},orderId:{type:String,default:null},setupTab:{type:String,default:null},ruleId:{type:String,default:null},metrics:{type:Boolean,default:!1}},metaInfo(){return{title:this.activeStation?`${this.activeStation.name} · Opus`:this.$tc("ld-opus.workspace.title")}},data(){return{stations:[],processes:[],visibility:null,isLoading:!1,isDemo:!1,recent:this.readRecent(),notFound:null}},computed:{showNotFound(){return!!this.notFound&&this.notFound.path===this.$route.fullPath},addressTerm(){const t=this.$route.query.term;return typeof t=="string"&&t.trim()?t.trim():null},activeStation(){return this.stations.find(t=>t.id===this.stationId)||null},stationItems(){return this.sortedStations.map(t=>{var e,s;return{name:t.id,label:t.name,icon:t.icon||"regular-cog",count:t.counts.waiting+t.counts.inProgress+t.counts.blocked,warn:t.counts.overdue>0||t.counts.blocked>0,group:((e=this.processOf(t))==null?void 0:e.id)||"",groupLabel:((s=this.processOf(t))==null?void 0:s.label)||"",warnText:[t.counts.overdue?this.$tc("ld-opus.station.overdueCount",t.counts.overdue,{n:t.counts.overdue}):null,t.counts.blocked?this.$tc("ld-opus.station.blockedCount",t.counts.blocked,{n:t.counts.blocked}):null].filter(Boolean).join(" · ")}})},sortedStations(){const t=e=>{const s=this.processOf(e);return s?s.position:Number.MAX_SAFE_INTEGER};return[...this.stations].sort((e,s)=>t(e)-t(s)||e.position-s.position)},boardGroups(){const t=new Map;return this.sortedStations.forEach(e=>{const s=this.processOf(e),o=(s==null?void 0:s.id)||"none";t.has(o)||t.set(o,{key:o,label:(s==null?void 0:s.label)||this.$tc("ld-opus.workspace.stationsLabel"),color:null,defaultColor:null,bottleneck:!1,items:[]});const i=t.get(o),a=this.tileOf(e);i.items.push(a),i.color=i.color||e.color||null,s&&s.defaultStationId===e.id&&e.color&&(i.defaultColor=e.color),i.bottleneck=i.bottleneck||a.state!=="ok"}),[...t.values()].map(({defaultColor:e,bottleneck:s,...o})=>({...o,color:e||o.color,state:s?"err":"ok",stateLabel:s?this.$tc("ld-opus.workspace.bottleneck"):null}))},canWork(){return this.acl.can("ld_opus.worker")},canPlan(){return this.acl.can("ld_opus.planner")},canMetrics(){return this.acl.can("ld_opus.metrics")},opusOnly(){return m()},userName(){const t=Shopware.Store.get("session").currentUser;return t?`${t.firstName||""} ${t.lastName||""}`.trim()||t.username:""}},watch:{jobId(){this.scrollTop()},orderId(){this.scrollTop()},setupTab(){this.scrollTop()},metrics(){this.scrollTop()},stationId(t){this.scrollTop(),this.remember(t),this.addRecent(t),!this.jobId&&!this.orderId&&this.loadStations()}},created(){this.loadStations(),this.remember(this.stationId)},methods:{scrollTop(){this.$el&&typeof this.$el.scrollTo=="function"&&this.$el.scrollTo({top:0})},async loadStations(){this.isLoading=!0;try{this.isDemo=await l.isDemo();const[{stations:t,visibility:e},s]=await Promise.all([l.stations(),d.processes().then(o=>o.processes||[]).catch(()=>[])]);this.stations=t,this.processes=s,this.addRecent(this.stationId),this.visibility=e||null,!this.stationId&&!this.jobId&&!this.orderId&&!this.setupTab&&!this.metrics&&this.openLastStation()}catch(t){this.createNotificationError({message:p(t).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},openLastStation(){if(this.$route.query.pick||this.$route.query.term)return;let t=null;try{t=window.localStorage.getItem(u)}catch{t=null}t&&this.stations.some(e=>e.id===t)&&this.selectStation(t,!0)},remember(t){if(!(!t||!this.stations.length||!this.stations.some(e=>e.id===t)))try{window.localStorage.setItem(u,t)}catch{}},processOf(t){return t.processId&&this.processes.find(e=>e.id===t.processId)||null},tileOf(t){const e=t.counts,s=e.waiting+e.inProgress+e.blocked,o=t.capacity&&s>t.capacity,i=[e.overdue?this.$tc("ld-opus.station.overdueCount",e.overdue,{n:e.overdue}):null,e.blocked?this.$tc("ld-opus.station.blockedCount",e.blocked,{n:e.blocked}):null,o?this.$tc("ld-opus.workspace.overCapacity",0,{n:t.capacity}):null].filter(Boolean),a=e.overdue||e.blocked?"err":o?"warn":"ok",n=e.offRoute?this.$tc("ld-opus.workspace.tileOffRoute",e.offRoute,{n:e.offRoute}):null;return{name:t.id,label:t.name,icon:t.icon||"regular-cog",count:s,parts:{active:e.inProgress,waiting:e.waiting,blocked:e.blocked},meta:[this.$tc("ld-opus.workspace.tileMeta",0,{active:e.inProgress,done:e.doneToday}),n].filter(Boolean).join(" · "),state:a,stateText:[...i,n].filter(Boolean).join(" · ")||null,inactive:!t.active}},onPick(t){if(t){this.selectStation(t);return}this.toPicker()},readRecent(){try{const t=JSON.parse(window.localStorage.getItem(c)||"[]");return Array.isArray(t)?t.filter(e=>typeof e=="string").slice(0,3):[]}catch{return[]}},addRecent(t){if(!(!t||!this.stations.some(e=>e.id===t))){this.recent=[t,...this.recent.filter(e=>e!==t)].slice(0,3);try{window.localStorage.setItem(c,JSON.stringify(this.recent))}catch{}}},updateStation(t){const e=this.stations.findIndex(s=>s.id===t.id);e>=0&&this.stations.splice(e,1,t),this.remember(t.id)},selectStation(t,e=!1){const s={name:"ld.opus.workspace",params:{stationId:t}};return e?this.$router.replace(s):this.$router.push(s)},toPicker(){this.$router.push({name:"ld.opus.workspace",params:{stationId:null},query:{pick:"1"}})},openJob(t,e,s=!1){const o={name:"ld.opus.job",params:{stationId:this.stationId||e||"-",jobId:t}};return s?this.$router.replace(o):this.$router.push(o)},onSearchOpen(t,e=!1){var s;this.openJob(t.id,(s=t.currentStation)==null?void 0:s.id,e)},clearAddressTerm(t=0,e=""){if(!this.$route.query.term)return;const s=Object.fromEntries(Object.entries(this.$route.query).filter(([i])=>i!=="term")),o={...this.$route,query:this.stationId?s:{...s,pick:"1"}};this.notFound=t===0?{term:e||this.addressTerm,path:this.$router.resolve(o).fullPath}:null,this.$router.replace(o)},leaveNotFound(){this.notFound=null,this.stationId||this.toPicker()},openShipping(t,e=null){this.$router.push({name:"ld.opus.shipping",params:{stationId:this.stationId||"-",orderId:t},query:e?{group:e}:{}})},closeJob(){if(this.activeStation){this.selectStation(this.activeStation.id);return}this.toPicker()},toAdministration(){this.$router.push({name:"sw.dashboard.index"})},toMetrics(){this.$router.push({name:"ld.opus.metrics"})},toSetup(){this.$router.push({name:"ld.opus.setup",params:{tab:"stationen"}})},logout(){this.loginService.logout(),this.$router.push({name:"sw.login.index"})}}};export{v as default};
