import{w as u}from"./ld-opus-BSD0rCmX.js";const m="tile:",h=55e3,f={template:`
<ldd-workspace-frame
    :route="homeRoute"
    :title="pageTitle"
    icon="regular-home"
    :home="true"
    :home-workspace="workspaceId"
    admin-route="sw.dashboard.index"
    @nav="onNav"
>
    <div class="ldd-workspace-home" :class="[lddDesignClass, { 'is--editing': editing }]">
        <div class="ldd-workspace-frame__head">
            <h1 class="ldd-workspace-frame__heading">{{ pageTitle }}</h1>
            <mt-button v-if="!workspaceId && sections.length" variant="secondary" size="small" :disabled="saving" @click="toggleEdit">
                <mt-icon :name="editing ? 'regular-checkmark-xs' : 'regular-pencil-s'" size="12px" />
                {{ editing ? $tc('ldd-design.home.done') : $tc('ldd-design.home.customize') }}
            </mt-button>
            <mt-button v-if="editing && custom" variant="secondary" size="small" :disabled="saving" @click="resetConfig">
                {{ $tc('ldd-design.home.reset') }}
            </mt-button>
        </div>

        <ldd-view-note v-if="workspace && workspace.mode === 'view'" :station="workspace.name" />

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
                <a v-if="!section.overview" href="#" @click.prevent="openWorkspace(section)">{{ section.name }}</a>
                <span v-else>{{ section.name }}</span>
                <mt-icon v-if="section.mode === 'view'" name="regular-eye" size="12px" v-tooltip="$tc('ldd-design.workspace.readOnly')" />
            </h2>
            <div class="ldd-workspace-home__tiles">
                <template v-for="(item, index) in itemsOf(section)" :key="item.id">
                    <div
                        v-if="editing"
                        class="ldd-workspace-home__tile is--edit"
                        :class="[{ 'is--off': !isShown(item), 'is--drag': dragId === item.id }, item.tile ? 'is--' + (item.tile.size || 'small') : null]"
                        draggable="true"
                        @dragstart="dragStart(item)"
                        @dragover.prevent
                        @drop.prevent="dropOn(section, item)"
                        @dragend="dragId = null"
                    >
                        <button
                            type="button"
                            class="ldd-workspace-home__pin"
                            :aria-pressed="isShown(item) ? 'true' : 'false'"
                            @click="toggleShown(item)"
                        >
                            <mt-icon :name="isShown(item) ? 'regular-checkmark-xs' : 'regular-plus-xs'" size="14px" />
                            <span>{{ item.label }}</span>
                        </button>
                        <span class="ldd-workspace-home__move">
                            <mt-icon name="regular-grip-vertical-s" size="12px" class="ldd-workspace-home__grip" />
                            <button
                                type="button"
                                :disabled="index === 0"
                                :aria-label="$t('ldd-design.home.moveBack', { name: item.label })"
                                @click="move(section, item, -1)"
                            ><mt-icon name="regular-chevron-left-xs" size="12px" /></button>
                            <button
                                type="button"
                                :disabled="index === itemsOf(section).length - 1"
                                :aria-label="$t('ldd-design.home.moveForward', { name: item.label })"
                                @click="move(section, item, 1)"
                            ><mt-icon name="regular-chevron-right-xs" size="12px" /></button>
                        </span>
                    </div>

                    <template v-else>
                        <a
                            v-if="item.station"
                            href="#"
                            class="ldd-workspace-home__tile"
                            :class="{ 'is--warn': item.station.warn, 'is--info': item.station.info, 'is--empty': item.station.count === 0 }"
                            @click.prevent="openStation(section, item.station)"
                        >
                            <span class="ldd-workspace-home__tile-head" :title="item.label">
                                <mt-icon :name="item.station.icon || 'regular-circle'" size="14px" />
                                {{ item.label }}
                            </span>
                            <b class="ldd-workspace-home__tile-value">{{ item.station.count === null || item.station.count === undefined ? '–' : item.station.count }}</b>
                        </a>
                        <component
                            v-if="item.tile && item.tile.component"
                            :is="item.tile.component"
                            class="ldd-workspace-home__tile"
                            :class="'is--' + (item.tile.size || 'small')"
                            :tile="item.tile"
                            :data="tileData[item.tile.key] || null"
                            :workspace-id="workspaceId"
                        />
                        <a
                            v-for="card in cardsOf(item)"
                            :key="card.id"
                            href="#"
                            class="ldd-workspace-home__tile ldd-workspace-home__card"
                            :class="card.classes"
                            :aria-busy="card.loading ? 'true' : null"
                            @click.prevent="openCard(section, item, card)"
                        >
                            <span class="ldd-workspace-home__tile-head" :title="card.label">
                                <mt-icon v-if="card.icon" :name="card.icon" size="14px" />
                                {{ card.label }}
                            </span>
                            <b class="ldd-workspace-home__tile-value">
                                {{ card.value }}<small v-if="card.unit" class="ldd-workspace-home__tile-unit">{{ card.unit }}</small>
                            </b>
                            <span v-if="card.compare" class="ldd-workspace-home__tile-text">{{ card.compare }}</span>
                            <span v-if="card.hint" class="ldd-workspace-home__tile-text">{{ card.hint }}</span>
                            <span v-if="card.series.length" class="ldd-workspace-home__series" aria-hidden="true">
                                <i
                                    v-for="(bar, barIndex) in card.series"
                                    :key="barIndex"
                                    :style="{ height: bar.height + '%' }"
                                    :title="bar.title"
                                ></i>
                            </span>
                            <ul v-if="card.rows.length" class="ldd-workspace-home__tile-list">
                                <li v-for="(row, rowIndex) in card.rows" :key="rowIndex">
                                    <a v-if="row.to" href="#" @click.prevent.stop="go(row.to)">{{ row.label }}</a>
                                    <span v-else>{{ row.label }}</span>
                                    <b v-if="row.value !== ''">{{ row.value }}</b>
                                </li>
                            </ul>
                        </a>
                    </template>
                </template>
            </div>
        </section>
    </div>
</ldd-workspace-frame>`,mixins:[Shopware.Mixin.getByName("ldd-design")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{nav:null,loaded:!1,editing:!1,saving:!1,config:null,configFor:null,extraTiles:{},tilesAt:0,tileData:{},pluginTilesAt:0,serverHome:null,serverFor:null,serverAt:0,dragId:null}},computed:{registry(){return u()},source(){var e,t;return((t=(e=this.registry)==null?void 0:e.navSource)==null?void 0:t.call(e))||null},homeRoute(){var e,t;return((e=this.source)==null?void 0:e.homeRoute)||((t=this.$route)==null?void 0:t.name)||"ldd.home"},configKey(){var t;const e=((t=this.source)==null?void 0:t.homeConfigKey)||"ld.ordo.home";return this.workspaceId?`${e}.${this.workspaceId}`:e},workspace(){var e;return this.workspaceId&&(((e=this.nav)==null?void 0:e.workspaces)||[]).find(t=>t.id===this.workspaceId)||null},pageTitle(){return this.workspace?this.workspace.name:this.$tc("ldd-design.workspace.home")},custom(){return!!this.config},pluginTiles(){var e;return this.workspaceId||!((e=this.registry)!=null&&e.availableHomeTiles)||!this.nav?[]:this.registry.availableHomeTiles(null)},sections(){var l,c;const e=((l=this.nav)==null?void 0:l.workspaces)||[],t=this.pluginTiles.map(r=>({id:m+r.key,tile:r,label:this.text(r.label)})),s=(((c=this.serverHome)==null?void 0:c.sections)||[]).map(r=>({id:`srv:${r.key}`,name:this.text(r.label),icon:r.icon||"regular-chart-bar",overview:!0,mode:"edit",items:(r.tiles||[]).filter(d=>d&&d.key).map(d=>({id:m+d.key,server:d,label:this.text(d.label)}))})).filter(r=>r.items.length),i=r=>r.map(d=>({id:d.id,station:d,label:d.label}));if(this.workspaceId)return this.workspace?[{...this.workspace,items:i(this.workspace.stations)}]:[];const n=new Set,o=[...e.filter(r=>r.mode!=="view"),...e.filter(r=>r.mode==="view")].map(r=>({...r,items:i(r.stations.filter(d=>!n.has(d.id)&&n.add(d.id)))})).filter(r=>r.items.length);return t.length&&(o.length||e.length)&&o.unshift({id:"ldd-overview",name:this.$tc("ldd-design.home.overview"),icon:"regular-chart-bar",overview:!0,mode:"edit",items:t}),[...s,...o]},visibleSections(){return this.editing?this.sections:this.sections.filter(e=>e.items.some(t=>this.isShown(t)))},defaultShown(){const e=new Set;return this.sections.forEach(t=>{if(!this.workspaceId&&t.mode==="view")return;const s=Array.isArray(t.homeTiles)&&t.homeTiles.length?t.homeTiles:null;t.items.forEach(i=>{(i.tile||i.server||!s||s.includes(i.id))&&e.add(i.id)})}),e}},watch:{configKey(){this.editing=!1,this.tileData={},this.pluginTilesAt=0,this.serverHome=null,this.serverFor=null,this.loadConfig()}},created(){this.loadConfig()},methods:{onNav(e){this.nav=e,this.loaded=!0,this.loadExtraTiles(),this.loadServerHome(),this.$nextTick(()=>this.loadPluginTiles())},text(e){return e&&/^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(e)?this.$tc(e):e||""},isShown(e){if(this.workspaceId)return!0;const t=this.config;return t?Array.isArray(t.hidden)?!t.hidden.includes(e.id):t.tiles.includes(e.id)||!!e.tile||!!e.server:this.defaultShown.has(e.id)},itemsOf(e,t=this.editing){var a;const s=t?e.items:e.items.filter(o=>this.isShown(o)),i=((a=this.config)==null?void 0:a.tiles)||[],n=o=>{const l=i.indexOf(o.id);return l<0?i.length+e.items.indexOf(o):l};return[...s].sort((o,l)=>n(o)-n(l))},currentConfig(){const e=this.sections.flatMap(t=>this.itemsOf(t,!0));return{tiles:e.map(t=>t.id),hidden:e.filter(t=>!this.isShown(t)).map(t=>t.id)}},toggleShown(e){const t=this.currentConfig();t.hidden=t.hidden.includes(e.id)?t.hidden.filter(s=>s!==e.id):[...t.hidden,e.id],this.config=t},move(e,t,s){const i=this.itemsOf(e).map(o=>o.id),n=i.indexOf(t.id),a=n+s;n<0||a<0||a>=i.length||(i.splice(a,0,i.splice(n,1)[0]),this.applySectionOrder(e,i))},dragStart(e){this.dragId=e.id},dropOn(e,t){const s=this.itemsOf(e).map(a=>a.id),i=s.indexOf(this.dragId),n=s.indexOf(t.id);this.dragId=null,!(i<0||n<0||i===n)&&(s.splice(n,0,s.splice(i,1)[0]),this.applySectionOrder(e,s))},applySectionOrder(e,t){const s=this.currentConfig(),i=new Set(t),n=s.tiles.findIndex(o=>i.has(o)),a=s.tiles.filter(o=>!i.has(o));a.splice(n<0?a.length:n,0,...t),this.config={...s,tiles:a}},toggleEdit(){this.editing&&this.saveConfig(),this.editing=!this.editing,this.editing||(this.pluginTilesAt=0,this.loadPluginTiles())},loadConfig(){const e=this.configKey;this.configFor=e,this.config=null;const t=Shopware.Service("userConfigService");!t||this.workspaceId||Promise.resolve(t.search([e])).then(s=>{var n;const i=(n=s==null?void 0:s.data)==null?void 0:n[e];this.configFor===e&&i&&Array.isArray(i.tiles)&&(this.config={tiles:i.tiles,hidden:Array.isArray(i.hidden)?i.hidden:null})}).catch(()=>null)},saveConfig(e=this.config){if(e===void 0)return;const t=Shopware.Service("userConfigService");this.saving=!0,Promise.resolve(t==null?void 0:t.upsert({[this.configKey]:e})).catch(()=>{var s,i;(i=(s=Shopware.Store.get("notification"))==null?void 0:s.createNotification)==null||i.call(s,{variant:"error",message:this.$tc("ldd-design.home.saveError")})}).finally(()=>{this.saving=!1})},resetConfig(){this.config=null,this.saveConfig({})},loadExtraTiles(){var t;if(!((t=this.registry)!=null&&t.loadTiles)||Date.now()-this.tilesAt<h)return;this.tilesAt=Date.now();const e=this.sections.flatMap(s=>s.items).filter(s=>{var i,n;return((n=(i=s.station)==null?void 0:i.resolved)==null?void 0:n.source)==="type"&&this.isShown(s)}).map(s=>s.station);e.length&&this.registry.loadTiles(e).then(s=>{this.extraTiles=s})},loadPluginTiles(){var s;if(!((s=this.registry)!=null&&s.loadHomeTiles)||this.editing||Date.now()-this.pluginTilesAt<h)return;const e=this.sections.flatMap(i=>i.items).filter(i=>i.tile&&this.isShown(i)).map(i=>i.tile.key);if(!e.length)return;this.pluginTilesAt=Date.now();const t=this.configKey;this.registry.loadHomeTiles(e,{workspaceId:this.workspaceId}).then(i=>{this.configKey===t&&(this.tileData={...this.tileData,...i})})},loadServerHome(){var t,s;if(this.workspaceId||!((t=this.registry)!=null&&t.loadHome)||!((s=this.source)!=null&&s.homeEndpoint))return;const e=this.configKey;this.serverFor===e&&Date.now()-this.serverAt<h||(this.serverFor=e,this.serverAt=Date.now(),this.registry.loadHome(this.workspaceId).then(i=>{this.configKey===e&&(this.serverHome=i&&typeof i=="object"?i:null)}))},cardsOf(e){var t,s;if(e.station){const i=(this.extraTiles[e.station.id]||[]).map(a=>this.card(a,{fallbackTo:e.station.to})),n=(((s=(t=this.serverHome)==null?void 0:t.stationTiles)==null?void 0:s[e.station.id])||[]).map(a=>this.card(a,{fallbackTo:e.station.to}));return[...i,...n]}if(e.server)return[this.card(e.server,{size:e.server.size})];if(e.tile&&!e.tile.component){const i=this.tileData[e.tile.key];return i?i.error?[this.card({key:e.tile.key,label:e.tile.label,icon:e.tile.icon,value:"!",format:"text",state:"err",hint:this.$tc("ldd-design.home.tileError")},{size:e.tile.size})]:[this.card({key:e.tile.key,label:e.tile.label,icon:e.tile.icon,...i},{size:e.tile.size,fallbackTo:e.tile.to})]:[this.card({key:e.tile.key,label:e.tile.label,icon:e.tile.icon},{size:e.tile.size,loading:!0,fallbackTo:e.tile.to})]}return[]},card(e,{size:t=null,loading:s=!1,fallbackTo:i=null}={}){const n=Array.isArray(e.series)?e.series.slice(-14):[],a=Math.max(0,...n.map(r=>Number(r.value)||0)),o=(e.rows||e.items||[]).slice(0,5).map(r=>({label:this.text(r.label),value:r.value===void 0||r.value===null?"":this.formatValue(r.value,r.format||e.format),to:r.to||null})),l=e.compare&&e.compare.value!==void 0&&e.compare.value!==null?`${{up:"↑ ",down:"↓ ",flat:"→ "}[e.compare.trend]||""}${this.text(e.compare.label)||this.$tc("ldd-design.home.compare")}: ${this.formatValue(e.compare.value,e.format)}${e.unit?` ${e.unit}`:""}`:"",c=e.to||i||null;return{id:`${e.plugin||""}:${e.key}`,label:this.text(e.label),icon:e.icon||null,value:s?"…":this.formatValue(e.value,e.format),unit:s||e.format==="currency"||e.format==="percent"||e.format==="duration"?"":e.unit||"",hint:this.text(e.hint||e.text||""),compare:l,rows:o,series:n.map(r=>({height:a?Math.max(4,Math.round((Number(r.value)||0)/a*100)):4,title:`${this.text(r.label)}: ${this.formatValue(r.value,e.format)}`})),to:c,loading:s,classes:[`is--${t||e.size||"small"}`,e.state?`is--${e.state}`:null,c?null:"is--static"]}},formatValue(e,t="number"){var n;if(e==null||e==="")return"–";const s=((n=Shopware.Store.get("session"))==null?void 0:n.currentLocale)||"de-DE",i=Number(e);if(t==="text"||Number.isNaN(i))return String(e);try{if(t==="currency")return new Intl.NumberFormat(s,{style:"currency",currency:"EUR"}).format(i);if(t==="percent")return`${new Intl.NumberFormat(s,{maximumFractionDigits:1}).format(i)} %`;if(t==="duration"){if(i>0&&i<60)return"< 1 min";const a=Math.round(i/60),o=Math.floor(a/1440),l=Math.floor(a%1440/60),c=a%60;return o?l?`${o} T ${l} h`:`${o} T`:l?c?`${l} h ${c} min`:`${l} h`:`${c} min`}return new Intl.NumberFormat(s,{maximumFractionDigits:2}).format(i)}catch{return String(e)}},openCard(e,t,s){s.to&&(t.station&&this.rememberWorkspace(e.id),this.go(s.to))},go(e){this.$router.push(e)},openWorkspace(e){this.$router.push({name:this.homeRoute,params:{workspaceId:e.id}})},openStation(e,t){this.rememberWorkspace(e.id),this.$router.push(t.to)},rememberWorkspace(e){try{const t=Shopware.Store.get("session").currentUser;window.sessionStorage.setItem(`ld-admin-workspace.ws.${t?t.id:"x"}`,e)}catch{}}}};export{f as default};
