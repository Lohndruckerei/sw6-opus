import{o as i,a as n}from"./opus-api-D65w_vmA.js";import{L as a}from"./constants-BAAxM3Ui.js";import{i as c}from"./ld-opus-BTsUanzY.js";const{Mixin:o}=Shopware,p={template:`
<div class="lu-workspace" :class="luDesignClass">
    <header class="lu-workspace__bar">
        <a href="#" class="lu-workspace__brand" @click.prevent="toPicker">
            <mt-icon name="regular-printer" size="20px" />
            {{ $tc('ld-opus.workspace.title') }}
        </a>
        <lu-tabs
            v-if="stationItems.length"
            class="lu-workspace__tabs"
            :items="stationItems"
            :active="activeStation ? activeStation.id : ''"
            :aria-label="$tc('ld-opus.workspace.stationsLabel')"
            @select="selectStation"
        />
        <span class="lu-workspace__spacer"></span>
        <lu-job-search @open-job="openJob($event.id, $event.currentStation?.id)" />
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

        <template v-else-if="jobId">
            <mt-button class="lu-workspace__back" variant="secondary" @click="closeJob">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ activeStation ? $tc('ld-opus.workspace.backTo', 0, { station: activeStation.name }) : $tc('ld-opus.workspace.back') }}
            </mt-button>
            <lu-job-file :job-id="jobId" :can-work="canWork" :can-plan="canPlan" />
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
                @changed="updateStation"
            />
        </template>

        <template v-else>
            <h1 class="lu-workspace__heading">{{ $tc('ld-opus.workspace.pickTitle') }}</h1>
            <lu-info-card name="workspace" :title="$tc('ld-opus.workspace.infoTitle')">
                {{ $tc('ld-opus.workspace.infoText') }}
            </lu-info-card>

            <table v-if="stations.length" class="lu-setup__table lu-workspace__stations">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-opus.setup.stations.columnName') }}</th>
                        <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                        <th class="is--num">{{ $tc('ld-opus.station.columns.waiting') }}</th>
                        <th class="is--num">{{ $tc('ld-opus.station.columns.inProgress') }}</th>
                        <th class="is--num">{{ $tc('ld-opus.station.columns.blocked') }}</th>
                        <th class="is--num">{{ $tc('ld-opus.station.columns.done') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="station in stations"
                        :key="station.id"
                        :class="{ 'is--inactive': !station.active }"
                        @click="selectStation(station.id)"
                    >
                        <td>
                            <span class="lu-namecell">
                                <span class="lu-sicon"><mt-icon :name="station.icon || 'regular-cog'" size="18px" /></span>
                                <span>
                                    <a href="#" @click.prevent.stop="selectStation(station.id)">{{ station.name }}</a>
                                    <small>
                                        <template v-if="station.shortName">{{ station.shortName }} · </template>{{ $tc('ld-opus.station.upcoming', station.counts.upcoming, { n: station.counts.upcoming }) }}<template v-if="station.capacity"> · {{ $tc('ld-opus.station.capacity', 0, { n: station.capacity }) }}</template>
                                    </small>
                                </span>
                            </span>
                        </td>
                        <td>
                            <lu-status
                                v-if="station.counts.overdue"
                                state="err"
                                :label="$tc('ld-opus.station.overdueCount', station.counts.overdue, { n: station.counts.overdue })"
                            />
                        </td>
                        <td class="is--num">{{ station.counts.waiting }}</td>
                        <td class="is--num">{{ station.counts.inProgress }}</td>
                        <td class="is--num" :class="{ 'is--err': station.counts.blocked }">{{ station.counts.blocked }}</td>
                        <td class="is--num">{{ station.counts.doneToday }}</td>
                    </tr>
                </tbody>
            </table>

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
</div>`,inject:["acl","loginService"],mixins:[o.getByName("lu-design"),o.getByName("notification")],props:{stationId:{type:String,default:null},jobId:{type:String,default:null},setupTab:{type:String,default:null},ruleId:{type:String,default:null},metrics:{type:Boolean,default:!1}},metaInfo(){return{title:this.activeStation?`${this.activeStation.name} · Opus`:this.$tc("ld-opus.workspace.title")}},data(){return{stations:[],visibility:null,isLoading:!1,isDemo:!1}},computed:{activeStation(){return this.stations.find(t=>t.id===this.stationId)||null},stationItems(){return this.stations.map(t=>({name:t.id,label:t.name,icon:t.icon||"regular-cog",count:t.counts.waiting+t.counts.inProgress+t.counts.blocked,warn:t.counts.overdue>0||t.counts.blocked>0,warnText:[t.counts.overdue?this.$tc("ld-opus.station.overdueCount",t.counts.overdue,{n:t.counts.overdue}):null,t.counts.blocked?this.$tc("ld-opus.station.blockedCount",t.counts.blocked,{n:t.counts.blocked}):null].filter(Boolean).join(" · ")}))},canWork(){return this.acl.can("ld_opus.worker")},canPlan(){return this.acl.can("ld_opus.planner")},canMetrics(){return this.acl.can("ld_opus.metrics")},opusOnly(){return c()},userName(){const t=Shopware.Store.get("session").currentUser;return t?`${t.firstName||""} ${t.lastName||""}`.trim()||t.username:""}},watch:{jobId(){this.scrollTop()},setupTab(){this.scrollTop()},metrics(){this.scrollTop()},stationId(t){this.scrollTop(),this.remember(t),this.jobId||this.loadStations()}},created(){this.loadStations(),this.remember(this.stationId)},methods:{scrollTop(){this.$el&&typeof this.$el.scrollTo=="function"&&this.$el.scrollTo({top:0})},async loadStations(){this.isLoading=!0;try{this.isDemo=await i.isDemo();const{stations:t,visibility:s}=await i.stations();this.stations=t,this.visibility=s||null,!this.stationId&&!this.jobId&&!this.setupTab&&!this.metrics&&this.openLastStation()}catch(t){this.createNotificationError({message:n(t).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},openLastStation(){if(this.$route.query.pick)return;let t=null;try{t=window.localStorage.getItem(a)}catch{t=null}t&&this.stations.some(s=>s.id===t)&&this.selectStation(t,!0)},remember(t){if(!(!t||!this.stations.length||!this.stations.some(s=>s.id===t)))try{window.localStorage.setItem(a,t)}catch{}},updateStation(t){const s=this.stations.findIndex(e=>e.id===t.id);s>=0&&this.stations.splice(s,1,t),this.remember(t.id)},selectStation(t,s=!1){const e={name:"ld.opus.workspace",params:{stationId:t}};return s?this.$router.replace(e):this.$router.push(e)},toPicker(){this.$router.push({name:"ld.opus.workspace",params:{stationId:null},query:{pick:"1"}})},openJob(t,s){this.$router.push({name:"ld.opus.job",params:{stationId:this.stationId||s||"-",jobId:t}})},closeJob(){if(this.activeStation){this.selectStation(this.activeStation.id);return}this.toPicker()},toAdministration(){this.$router.push({name:"sw.dashboard.index"})},toMetrics(){this.$router.push({name:"ld.opus.metrics"})},toSetup(){this.$router.push({name:"ld.opus.setup",params:{tab:"stationen"}})},logout(){this.loginService.logout(),this.$router.push({name:"sw.login.index"})}}};export{p as default};
