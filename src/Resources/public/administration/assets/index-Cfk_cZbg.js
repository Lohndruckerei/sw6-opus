import{w as a}from"./ld-opus-CyB_WHGY.js";const l={template:`
<ldd-workspace-frame
    :route="homeRoute"
    :title="pageTitle"
    icon="regular-home"
    :home="true"
    :home-workspace="workspaceId"
    admin-route="sw.dashboard.index"
    @nav="onNav"
>
    <div class="ldd-workspace-home" :class="lddDesignClass">
        <div class="ldd-workspace-frame__head">
            <h1 class="ldd-workspace-frame__heading">{{ pageTitle }}</h1>
            <mt-button v-if="sections.length" variant="secondary" size="small" :disabled="saving" @click="toggleEdit">
                <mt-icon :name="editing ? 'regular-checkmark-xs' : 'regular-pencil-s'" size="12px" />
                {{ editing ? $tc('ldd-design.home.done') : $tc('ldd-design.home.customize') }}
            </mt-button>
        </div>

        <p v-if="editing" class="ldd-workspace-home__hint">{{ $tc('ldd-design.home.customizeHelp') }}</p>

        <mt-empty-state
            v-if="loaded && !sections.length"
            :headline="$tc('ldd-design.home.emptyTitle')"
            :description="$tc('ldd-design.home.emptyText')"
            icon="regular-home"
        />

        <section v-for="section in visibleSections" :key="section.id" class="ldd-workspace-home__section">
            <h2 v-if="!workspaceId" class="ldd-workspace-home__title">
                <mt-icon :name="section.icon || 'regular-users'" size="16px" />
                <a href="#" @click.prevent="openWorkspace(section)">{{ section.name }}</a>
                <mt-icon v-if="section.mode === 'view'" name="regular-eye" size="12px" v-tooltip="$tc('ldd-design.workspace.readOnly')" />
            </h2>
            <div class="ldd-workspace-home__tiles">
                <template v-for="station in section.stations" :key="station.id">
                    <button
                        v-if="editing"
                        type="button"
                        class="ldd-workspace-home__tile is--edit"
                        :class="{ 'is--off': !isPinned(station) }"
                        :aria-pressed="isPinned(station) ? 'true' : 'false'"
                        @click="togglePin(station)"
                    >
                        <span class="ldd-workspace-home__tile-head">
                            <mt-icon :name="isPinned(station) ? 'regular-checkmark-xs' : 'regular-plus-xs'" size="14px" />
                            {{ station.label }}
                        </span>
                    </button>
                    <template v-else-if="isPinned(station)">
                        <a
                            href="#"
                            class="ldd-workspace-home__tile"
                            :class="{ 'is--warn': station.warn, 'is--empty': station.count === 0 }"
                            @click.prevent="openStation(section, station)"
                        >
                            <span class="ldd-workspace-home__tile-head">
                                <mt-icon :name="station.icon || 'regular-circle'" size="14px" />
                                {{ station.label }}
                            </span>
                            <b class="ldd-workspace-home__tile-value">{{ station.count === null || station.count === undefined ? '–' : station.count }}</b>
                        </a>
                        <a
                            v-for="tile in (extraTiles[station.id] || [])"
                            :key="station.id + '.' + tile.key"
                            href="#"
                            class="ldd-workspace-home__tile"
                            :class="tile.state ? 'is--' + tile.state : null"
                            @click.prevent="openTile(section, station, tile)"
                        >
                            <span class="ldd-workspace-home__tile-head">{{ tile.label }}</span>
                            <b class="ldd-workspace-home__tile-value">{{ tile.value }}</b>
                        </a>
                    </template>
                </template>
            </div>
        </section>
    </div>
</ldd-workspace-frame>`,mixins:[Shopware.Mixin.getByName("ldd-design")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{nav:null,loaded:!1,editing:!1,saving:!1,pinned:null,configFor:null,extraTiles:{},tilesAt:0}},computed:{registry(){return a()},source(){var e,i;return((i=(e=this.registry)==null?void 0:e.navSource)==null?void 0:i.call(e))||null},homeRoute(){var e,i;return((e=this.source)==null?void 0:e.homeRoute)||((i=this.$route)==null?void 0:i.name)||"ldd.home"},configKey(){var i;const e=((i=this.source)==null?void 0:i.homeConfigKey)||"ld.ordo.home";return this.workspaceId?`${e}.${this.workspaceId}`:e},workspace(){var e;return this.workspaceId&&(((e=this.nav)==null?void 0:e.workspaces)||[]).find(i=>i.id===this.workspaceId)||null},pageTitle(){return this.workspace?this.workspace.name:this.$tc("ldd-design.workspace.home")},sections(){var s;const e=((s=this.nav)==null?void 0:s.workspaces)||[];if(this.workspaceId)return this.workspace?[this.workspace]:[];const i=new Set;return[...e.filter(o=>o.mode!=="view"),...e.filter(o=>o.mode==="view")].map(o=>({...o,stations:o.stations.filter(n=>!i.has(n.id)&&i.add(n.id))})).filter(o=>o.stations.length)},visibleSections(){return this.editing?this.sections:this.sections.filter(e=>e.stations.some(i=>this.isPinned(i)))},defaultPinned(){const e=[];return this.sections.forEach(i=>{if(!this.workspaceId&&i.mode==="view")return;const t=Array.isArray(i.homeTiles)&&i.homeTiles.length?i.homeTiles:null;i.stations.forEach(s=>{(!t||t.includes(s.id))&&e.push(s.id)})}),e}},watch:{configKey(){this.editing=!1,this.loadConfig()}},created(){this.loadConfig()},methods:{onNav(e){this.nav=e,this.loaded=!0,this.loadExtraTiles()},isPinned(e){return(this.pinned||this.defaultPinned).includes(e.id)},togglePin(e){const i=[...this.pinned||this.defaultPinned];this.pinned=i.includes(e.id)?i.filter(t=>t!==e.id):[...i,e.id]},toggleEdit(){this.editing&&this.saveConfig(),this.editing=!this.editing},loadConfig(){const e=this.configKey;this.configFor=e,this.pinned=null;const i=Shopware.Service("userConfigService");i&&Promise.resolve(i.search([e])).then(t=>{var o;const s=(o=t==null?void 0:t.data)==null?void 0:o[e];this.configFor===e&&s&&Array.isArray(s.tiles)&&(this.pinned=s.tiles)}).catch(()=>null)},saveConfig(){if(!this.pinned)return;const e=Shopware.Service("userConfigService");this.saving=!0,Promise.resolve(e==null?void 0:e.upsert({[this.configKey]:{tiles:this.pinned}})).catch(()=>{var i,t;(t=(i=Shopware.Store.get("notification"))==null?void 0:i.createNotification)==null||t.call(i,{variant:"error",message:this.$tc("ldd-design.home.saveError")})}).finally(()=>{this.saving=!1})},loadExtraTiles(){var i;if(!((i=this.registry)!=null&&i.loadTiles)||Date.now()-this.tilesAt<55e3)return;this.tilesAt=Date.now();const e=this.sections.flatMap(t=>t.stations).filter(t=>{var s;return((s=t.resolved)==null?void 0:s.source)==="type"&&this.isPinned(t)});e.length&&this.registry.loadTiles(e).then(t=>{this.extraTiles=t})},openWorkspace(e){this.$router.push({name:this.homeRoute,params:{workspaceId:e.id}})},openStation(e,i){this.rememberWorkspace(e.id),this.$router.push(i.to)},openTile(e,i,t){this.rememberWorkspace(e.id),this.$router.push(t.to||i.to)},rememberWorkspace(e){try{const i=Shopware.Store.get("session").currentUser;window.sessionStorage.setItem(`ld-admin-workspace.ws.${i?i.id:"x"}`,e)}catch{}}}};export{l as default};
