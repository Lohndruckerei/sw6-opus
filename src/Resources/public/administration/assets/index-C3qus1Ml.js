import{h as _}from"./help-CEap9YvL.js";import{o as x,b as S,w as g,i as v,c as O}from"./ld-opus-IgJBn8M_.js";const b=["light","dark","system"],N={template:`
<div class="ldd-workspace-frame" :class="[lddDesignClass, { 'is--collapsed': railCollapsed, 'ldd-help-mode': lddHelpMode, 'is--embedded': embedded, 'is--slim': slim || fileWindow }]">
    <nav
        v-if="!(slim || fileWindow)"
        class="ldd-workspace-frame__rail"
        :class="{ 'is--open': railOpen }"
        :aria-label="$tc('ldd-design.workspace.railLabel')"
    >
        <div class="ldd-workspace-frame__rail-scroll">
            <a
                v-if="rail.home"
                href="#"
                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-workspace ldd-workspace-frame__rail-home"
                :class="{ 'is--active is--current': rail.home.active }"
                :aria-current="rail.home.active ? 'page' : null"
                :title="rail.home.title"
                @click.prevent="openHome()"
            >
                <mt-icon name="regular-home" size="16px" />
                <span class="ldd-workspace-frame__rail-text">{{ rail.home.title }}</span>
            </a>

            <template v-for="group in rail.groups" :key="group.key">
                <button
                    v-if="group.title"
                    type="button"
                    class="ldd-workspace-frame__rail-group"
                    :aria-expanded="groupOpen(group) ? 'true' : 'false'"
                    @click="toggleGroup(group)"
                >
                    <mt-icon :name="groupOpen(group) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                    <span class="ldd-workspace-frame__rail-text">{{ group.title }}</span>
                    <mt-icon v-if="group.view" name="regular-eye" size="12px" />
                </button>

                <template v-if="groupOpen(group) || railCollapsed">
                    <div v-for="block in group.items" :key="block.key" class="ldd-workspace-frame__rail-block">
                        <div class="ldd-workspace-frame__rail-row">
                            <button
                                v-if="block.entries.length || block.setupEntries.length"
                                type="button"
                                class="ldd-workspace-frame__rail-arrow"
                                :aria-expanded="blockOpen(block) ? 'true' : 'false'"
                                :aria-label="$tc('ldd-design.workspace.toggleEntries', 0, { name: block.title })"
                                @click="toggleBlock(block)"
                            >
                                <mt-icon :name="blockOpen(block) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                            </button>
                            <span v-else class="ldd-workspace-frame__rail-arrow is--none"></span>
                            <a
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-workspace"
                                :class="{ 'is--active': block.active, 'is--current': block.current }"
                                :title="block.title"
                                @click.prevent="block.open()"
                            >
                                <mt-icon :name="block.icon" size="16px" />
                                <span class="ldd-workspace-frame__rail-text">{{ block.title }}</span>
                                <b
                                    v-if="block.count !== null && block.count !== undefined"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': block.warn }"
                                >{{ block.count }}</b>
                            </a>
                        </div>

                        <template v-if="blockOpen(block)">
                            <a
                                v-for="entry in visibleEntries(block)"
                                :key="entry.key"
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry"
                                :class="{ 'is--active': entry.active }"
                                :aria-current="entry.active ? 'page' : null"
                                :title="entry.label"
                                @click.prevent="entry.open()"
                            >
                                <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                <b
                                    v-if="entry.count !== undefined && entry.count !== null"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': entry.warn, 'is--info': entry.info }"
                                >{{ entry.count }}</b>
                                <b v-else-if="entry.unknown" class="ldd-workspace-frame__rail-count is--info">–</b>
                            </a>

                            <button
                                v-if="quietEntries(block).length"
                                type="button"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry ldd-workspace-frame__rail-quiet"
                                :aria-expanded="quietOpen(block) ? 'true' : 'false'"
                                @click="toggleQuiet(block)"
                            >
                                <mt-icon :name="quietOpen(block) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                                <span class="ldd-workspace-frame__rail-text">{{ quietOpen(block) ? $tc('ldd-design.workspace.quietLess') : $tc('ldd-design.workspace.quietMore', quietEntries(block).length, { count: quietEntries(block).length }) }}</span>
                            </button>

                            <template v-if="block.setupEntries.length">
                                <button
                                    type="button"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry ldd-workspace-frame__rail-setup"
                                    :aria-expanded="setupOpen(block) ? 'true' : 'false'"
                                    @click="toggleSetup(block)"
                                >
                                    <mt-icon name="regular-cog" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ $tc('ldd-design.workspace.setup') }}</span>
                                    <mt-icon :name="setupOpen(block) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                                </button>
                                <a
                                    v-for="entry in (setupOpen(block) ? block.setupEntries : [])"
                                    :key="entry.key"
                                    href="#"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry is--sub"
                                    :class="{ 'is--active': entry.active }"
                                    :aria-current="entry.active ? 'page' : null"
                                    :title="entry.label"
                                    @click.prevent="entry.open()"
                                >
                                    <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                    <b
                                        v-if="entry.count !== undefined && entry.count !== null"
                                        class="ldd-workspace-frame__rail-count"
                                        :class="{ 'is--warn': entry.warn, 'is--info': entry.info }"
                                    >{{ entry.count }}</b>
                                    <b v-else-if="entry.unknown" class="ldd-workspace-frame__rail-count is--info">–</b>
                                </a>
                            </template>
                        </template>
                    </div>
                </template>
            </template>
        </div>

        <div class="ldd-workspace-frame__rail-foot">
            <div v-if="userMenuOpen" class="ldd-workspace-frame__usermenu" role="menu">
                <div class="ldd-workspace-frame__usermenu-row">
                    <span class="ldd-workspace-frame__usermenu-label">{{ $tc('ldd-design.workspace.theme') }}</span>
                    <span class="ldd-workspace-frame__theme" role="group" :aria-label="$tc('ldd-design.workspace.theme')">
                        <button
                            v-for="item in themes"
                            :key="item"
                            type="button"
                            class="ldd-workspace-frame__theme-option"
                            :class="{ 'is--active': themePreference === item }"
                            :aria-pressed="themePreference === item ? 'true' : 'false'"
                            @click="setTheme(item)"
                        >{{ $tc('ldd-design.workspace.themes.' + item) }}</button>
                    </span>
                </div>
                <button
                    v-if="stationNav"
                    type="button"
                    role="menuitemcheckbox"
                    class="ldd-workspace-frame__usermenu-item"
                    :aria-checked="hideEmpty ? 'true' : 'false'"
                    @click="toggleHideEmpty"
                >
                    <mt-icon :name="hideEmpty ? 'regular-checkmark-xs' : 'regular-circle'" size="14px" />
                    {{ $tc('ldd-design.workspace.hideEmpty') }}
                </button>
                <button
                    type="button"
                    role="menuitemcheckbox"
                    class="ldd-workspace-frame__usermenu-item"
                    :aria-checked="lddHelpMode ? 'true' : 'false'"
                    @click="lddToggleHelp"
                >
                    <mt-icon :name="lddHelpMode ? 'regular-checkmark-xs' : 'regular-question-circle'" size="14px" />
                    {{ $tc('ldd-design.help.mode') }}
                </button>
                <button v-if="!inWindow" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="openWindow">
                    <mt-icon name="regular-external-link" size="14px" />
                    {{ $tc('ldd-design.workspace.openWindow') }}
                </button>
                <button v-if="showAdministration" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="toAdministration">
                    <mt-icon name="regular-long-arrow-left" size="14px" />
                    {{ $tc('ldd-design.workspace.toAdministration') }}
                </button>
                <ldd-design-switch v-if="designSwitch" class="ldd-workspace-frame__usermenu-marker" />
                <button type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="logout">
                    <mt-icon name="regular-sign-out" size="14px" />
                    {{ $tc('ldd-design.workspace.logout') }}
                </button>
            </div>
            <button
                type="button"
                class="ldd-workspace-frame__user"
                :aria-expanded="userMenuOpen ? 'true' : 'false'"
                :title="userName"
                @click="userMenuOpen = !userMenuOpen"
            >
                <span class="ldd-workspace-frame__avatar">{{ initials }}</span>
                <span class="ldd-workspace-frame__rail-text">{{ userName }}</span>
            </button>
            <button
                type="button"
                class="ldd-workspace-frame__rail-toggle"
                :aria-label="$tc('ldd-design.workspace.railToggle')"
                :aria-pressed="railCollapsed ? 'true' : 'false'"
                @click="toggleRail"
            >
                <mt-icon :name="railCollapsed ? 'regular-chevron-right-xs' : 'regular-chevron-left-xs'" size="12px" />
            </button>
        </div>
    </nav>

    <div class="ldd-workspace-frame__stage" ref="stage">
        <header class="ldd-workspace-frame__bar">
            <button
                v-if="!(slim || fileWindow)"
                type="button"
                class="ldd-workspace-frame__menu"
                :aria-expanded="railOpen ? 'true' : 'false'"
                :aria-label="$tc('ldd-design.workspace.menu')"
                @click="railOpen = !railOpen"
            >
                <mt-icon name="regular-bars-s" size="16px" />
            </button>

            <nav class="ldd-workspace-frame__path" :aria-label="$tc('ldd-design.workspace.pathLabel')">
                <mt-icon :name="icon" size="18px" />
                <template v-for="(part, index) in path" :key="index">
                    <mt-icon v-if="index > 0" name="regular-chevron-right-xs" size="10px" class="ldd-workspace-frame__path-sep" />
                    <a
                        v-if="part.back"
                        href="#"
                        class="ldd-workspace-frame__path-part"
                        @click.prevent="part.back()"
                    >{{ part.text }}</a>
                    <span v-else class="ldd-workspace-frame__path-part is--last">{{ part.text }}</span>
                </template>
            </nav>

            <div class="ldd-workspace-frame__search"><slot name="search" /></div>

            <slot name="actions" />

            <!-- 4.6 (§11.12): Datum, KW, Uhrzeit und Datenschluss, auf jeder Seite gleich; Klick aufs Datum öffnet den Kalender -->
            <ldd-workspace-clock />

            <span v-if="readOnly" class="ldd-workspace-frame__readonly" v-tooltip="$tc('ldd-design.workspace.readOnlyHelp')">
                <mt-icon name="regular-eye" size="14px" />
                {{ $tc('ldd-design.workspace.readOnly') }}
            </span>

            <div class="ldd-workspace-frame__bell-wrap">
                <button
                    type="button"
                    class="ldd-workspace-frame__bell"
                    :class="{ 'has--notices': notices.length, 'has--err': hasError }"
                    :aria-label="$tc('ldd-design.workspace.bell')"
                    :aria-expanded="bellOpen ? 'true' : 'false'"
                    @click="bellOpen = !bellOpen"
                >
                    <mt-icon name="regular-bell" size="18px" />
                    <b v-if="notices.length" class="ldd-workspace-frame__bell-count">{{ notices.length }}</b>
                </button>
                <div v-if="bellOpen" class="ldd-workspace-frame__bell-pop" role="dialog" :aria-label="$tc('ldd-design.workspace.bell')">
                    <p v-if="!notices.length" class="ldd-workspace-frame__bell-empty">{{ $tc('ldd-design.workspace.noNotices') }}</p>
                    <div v-for="group in noticeGroups" :key="group.route" class="ldd-workspace-frame__notice-group">
                        <button
                            type="button"
                            class="ldd-workspace-frame__notice-head"
                            :aria-expanded="noticeGroupOpen(group) ? 'true' : 'false'"
                            @click="toggleNoticeGroup(group)"
                        >
                            <mt-icon :name="noticeGroupOpen(group) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                            <span class="ldd-workspace-frame__rail-text">{{ group.title }}</span>
                            <b class="ldd-workspace-frame__rail-count" :class="{ 'is--warn': group.items.some((item) => item.level !== 'info') }">{{ group.items.length }}</b>
                        </button>
                        <template v-if="noticeGroupOpen(group)">
                            <a
                                v-for="notice in group.items"
                                :key="notice.key"
                                href="#"
                                class="ldd-workspace-frame__notice-item"
                                :class="'is--' + (notice.level || 'info')"
                                @click.prevent="openNotice(notice)"
                            >
                                <mt-icon :name="noticeIcon(notice)" size="14px" />
                                <span>{{ notice.text }}</span>
                            </a>
                        </template>
                    </div>
                </div>
            </div>
        </header>

        <div v-if="lddHelpMode" class="ldd-workspace-frame__help-strip" role="status">
            <mt-icon name="regular-lightbulb" size="14px" />
            <span>{{ $tc('ldd-design.help.on') }}</span>
            <button type="button" class="ldd-workspace-frame__help-off" @click="lddToggleHelp">{{ $tc('ldd-design.help.off') }}</button>
        </div>

        <div v-if="stripVisible" class="ldd-workspace-frame__notices" role="status">
            <ul>
                <li v-for="notice in ownNotices" :key="notice.key" :class="'is--' + (notice.level || 'info')">
                    <mt-icon :name="noticeIcon(notice)" size="14px" />
                    <a v-if="notice.to" href="#" @click.prevent="openNotice(notice)">{{ notice.text }}</a>
                    <span v-else>{{ notice.text }}</span>
                </li>
            </ul>
            <button type="button" class="ldd-workspace-frame__notices-close" :aria-label="$tc('ldd-design.workspace.hideNotices')" @click="dismissNotices">
                <mt-icon name="regular-times-s" size="14px" />
            </button>
        </div>

        <main class="ldd-workspace-frame__main" :class="{ 'has--side': hasSide() }">
            <div class="ldd-workspace-frame__content">
            <template v-if="embedded"></template>

            <template v-else-if="fileTitle !== null">
                <mt-button class="ldd-workspace-frame__back" variant="secondary" @click="$emit('close-file')">
                    <mt-icon name="regular-chevron-left-xs" size="12px" />
                    {{ backLabel || $tc('ldd-design.workspace.back') }}
                </mt-button>
                <div class="ldd-workspace-frame__head">
                    <h1 class="ldd-workspace-frame__heading">{{ fileTitle }}</h1>
                    <slot name="heading-actions" />
                </div>
                <slot name="station-actions" />
            </template>

            <template v-else-if="active">
                <div v-if="headingText" class="ldd-workspace-frame__head">
                    <h1 class="ldd-workspace-frame__heading">{{ headingText }}</h1>
                    <slot name="heading-actions" />
                </div>
                <!-- 4.4 (§11.10): Stationsleiste direkt unter dem Kopf, links Filter/Suche, rechts Sonderfunktionen (ldd-station-bar) -->
                <slot name="station-bar" />
                <!-- 4.4: Erklärung eingeklappt („Erklärung anzeigen“), auch beim ersten Besuch; im Hilfemodus offen -->
                <ldd-info-card
                    v-if="info"
                    :key="route + '.' + active"
                    :name="'workspace-' + active"
                    :title="headingText || title"
                    start-closed
                >
                    {{ info }}
                </ldd-info-card>
            </template>

            <mt-empty-state
                v-else-if="!home && !areas.length && !hasEntries"
                :headline="$tc('ldd-design.workspace.noAreaTitle')"
                :description="$tc('ldd-design.workspace.noAreaText')"
                icon="regular-lock"
            />

            <slot />
            </div>

            <aside v-if="hasSide()" class="ldd-workspace-frame__side" :class="{ 'is--open': sideOpen }" :aria-label="sideTitle || $tc('ldd-design.workspace.sideLabel')">
                <button type="button" class="ldd-workspace-frame__side-toggle" :aria-expanded="sideOpen ? 'true' : 'false'" @click="sideOpen = !sideOpen">
                    <mt-icon :name="sideOpen ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                    {{ sideTitle || $tc('ldd-design.workspace.sideLabel') }}
                </button>
                <div v-show="sideOpen" class="ldd-workspace-frame__side-body"><slot name="side" /></div>
            </aside>
        </main>
    </div>
</div>`,inject:["loginService"],provide(){const e=this;return{lddWorkspace:{get canEdit(){return e.canEdit},get station(){var t;return((t=e.activeStation)==null?void 0:t.station)||null},get stationWorkspace(){var t;return((t=e.activeStation)==null?void 0:t.workspace)||null}}}},mixins:[Shopware.Mixin.getByName("ldd-design"),Shopware.Mixin.getByName("ldd-page-title"),_],emits:["select","close-file","nav"],props:{route:{type:String,required:!0},sideTitle:{type:String,default:""},title:{type:String,required:!0},icon:{type:String,required:!1,default:"regular-clipboard"},active:{type:String,required:!1,default:null},areas:{type:Array,required:!1,default:()=>[]},heading:{type:String,required:!1,default:null},info:{type:String,required:!1,default:null},fileTitle:{type:String,required:!1,default:null},backLabel:{type:String,required:!1,default:null},adminRoute:{type:String,required:!1,default:null},designSwitch:{type:Boolean,required:!1,default:!0},home:{type:Boolean,required:!1,default:!1},homeWorkspace:{type:String,required:!1,default:null},embedded:{type:Boolean,required:!1,default:!1},slim:{type:Boolean,required:!1,default:!1},stationId:{type:String,required:!1,default:null},stationWs:{type:String,required:!1,default:null}},watch:{active(){this.scrollTop()},fileTitle(e,t){e===null!=(t===null)&&this.scrollTop()},route(){this.reload()}},metaInfo(){return{title:this.embedded&&this.fileTitle?this.fileTitle:this.title}},data(){var t,s;const e=i=>window.matchMedia?window.matchMedia(`(min-width: ${i}px)`).matches:!0;return{inWindow:O()||v(),fileWindow:v(),sideOpen:e(1100),railCollapsed:!e(1e3),railOpen:!1,userMenuOpen:!1,bellOpen:!1,noticeGroupsOpen:{},nav:((t=g())==null?void 0:t.lastNav)||{},stationNav:((s=g())==null?void 0:s.lastStationNav)||null,hideEmpty:this.readJson("hideEmpty",!1),notices:[],hidden:this.readHidden(),groupState:this.readJson("groups",{}),setupState:{},themes:b,themePreference:this.readTheme(),timer:null,off:null}},computed:{registry(){return g()},own(){var e;return((e=this.registry)==null?void 0:e.workspaces.find(t=>t.route===this.route))||null},groups(){var r;const e=((r=this.registry)==null?void 0:r.allowed())||[],t=e.filter(l=>this.registry.canEdit(l)),s=e.filter(l=>!this.registry.canEdit(l)),i=[];return t.length&&i.push({key:"mine",title:this.$tc("ldd-design.workspace.mine"),items:t,view:!1,open:!0}),s.length&&i.push({key:"others",title:this.$tc("ldd-design.workspace.others"),items:s,view:!0,open:!1}),i},hasEntries(){var e;return(((e=this.nav[this.route])==null?void 0:e.entries)||[]).length>0},canEdit(){var t,s,i;if(((t=this.activeStation)==null?void 0:t.workspace.mode)==="view")return!1;const e=(s=this.activeStation)==null?void 0:s.station;return((i=e==null?void 0:e.resolved)==null?void 0:i.source)==="type"?!!e.canEdit:this.own?this.registry.canEdit(this.own):!0},activeStation(){var l;if(!this.stationNav||this.home)return null;const e=[];if(this.stationNav.workspaces.forEach(o=>o.stations.forEach(n=>{this.stationMatches(n)&&e.push({workspace:o,station:n})})),!e.length&&this.stationId){this.stationNav.workspaces.forEach(n=>n.stations.forEach(d=>{d.id===this.stationId&&e.push({workspace:n,station:d})}));const o=this.stationWs;return e.find(n=>n.workspace.id===o)||e[0]||null}if(!e.length)return null;const t=((l=this.$route)==null?void 0:l.query)||{},s=e.filter(o=>o.station.id===t.station),i=s.length?s:e,r=t.ws||this.readSession("ws");return i.find(o=>o.workspace.id===r)||i[0]},rail(){return this.stationNav?this.stationRail():{home:null,groups:this.groups.map(e=>({...e,items:e.items.map(t=>this.workspaceBlock(t))}))}},readOnly(){return!this.canEdit},headingText(){var t;const e=(t=this.activeStation)==null?void 0:t.station;return e&&!this.embedded?e.label||e.name||this.heading:this.heading},administrationRoute(){var e;return this.adminRoute||((e=this.own)==null?void 0:e.adminRoute)||null},showAdministration(){var e;return!!this.administrationRoute&&!((e=this.registry)!=null&&e.isWorkspaceOnly())},userName(){const e=Shopware.Store.get("session").currentUser;return e?`${e.firstName||""} ${e.lastName||""}`.trim()||e.username:""},initials(){return this.userName.split(/\s+/).filter(Boolean).slice(0,2).map(e=>e[0].toUpperCase()).join("")||"?"},activeEntry(){return this.entriesOf(this.own||{route:this.route},null).find(t=>t.name===this.active)||null},path(){var r,l,o;const e=[];if(this.home){const n=this.homeWorkspace?(r=this.stationNav)==null?void 0:r.workspaces.find(d=>d.id===this.homeWorkspace):null;return e.push({text:this.$tc("ldd-design.workspace.home"),back:n?()=>this.openHome():null}),n&&e.push({text:n.name}),e}if(this.activeStation){const{workspace:n,station:d}=this.activeStation,p=this.fileTitle!==null;e.push({text:n.name,back:()=>this.openStationWorkspace(n)});const h=this.embedded?()=>this.openStation(n,d):()=>this.$emit("close-file");return e.push({text:d.label,back:p?h:null}),p&&e.push({text:this.fileTitle}),e}const t=((l=this.activeEntry)==null?void 0:l.label)||((o=this.areas.find(n=>n.name===this.active))==null?void 0:o.label)||null,s=this.fileTitle!==null,i=this.active&&t;return!i&&!s&&e.push({text:this.title,back:null}),i&&e.push({text:t,back:s?()=>this.$emit("close-file"):null}),s&&e.push({text:this.fileTitle}),e},hasError(){return this.notices.some(e=>e.level==="err")},ownNotices(){return this.notices.filter(e=>e.workspace===this.route)},noticeGroups(){const e=[];return this.notices.forEach(t=>{var i;let s=e.find(r=>r.route===t.workspace);if(!s){const r=(i=this.registry)==null?void 0:i.workspaces.find(l=>l.route===t.workspace);s={route:t.workspace,title:r?this.$tc(r.title):t.plugin||"",items:[]},e.push(s)}s.items.push(t)}),e.sort((t,s)=>(s.route===this.route)-(t.route===this.route))},noticeHash(){return this.ownNotices.map(e=>`${e.key}|${e.level||""}|${e.text}`).sort().join(`
`)},stripVisible(){return this.ownNotices.length>0&&this.hidden!==this.noticeHash}},created(){var e,t,s,i;((e=this.registry)==null?void 0:e.last())!==this.route&&this.setWorkspaceOpen(this.route,!0),(t=this.registry)==null||t.remember(this.route),this.reload(),this.timer=window.setInterval(()=>this.reload(),6e4),this.off=((i=(s=this.registry)==null?void 0:s.onRefresh)==null?void 0:i.call(s,()=>this.reload()))??null,this.applyStoredTheme(),document.addEventListener("keydown",this.onKeydown),document.addEventListener("click",this.onDocumentClick)},beforeUnmount(){var e;document.removeEventListener("keydown",this.onKeydown),document.removeEventListener("click",this.onDocumentClick),window.clearInterval(this.timer),(e=this.off)==null||e.call(this)},methods:{hasSide(){return!!this.$slots.side},reload(){var t;const e=this.registry;e==null||e.loadNav().then(s=>(this.nav=s,e.lastNav=s,typeof e.loadStationNav=="function"?e.loadStationNav(s):null)).catch(()=>null).then(s=>{this.stationNav=s||null,e.lastStationNav=this.stationNav,this.$emit("nav",this.stationNav)}),(t=this.registry)==null||t.loadNotices().then(s=>{this.notices=s})},entriesOf(e,t){var i;let s=((i=this.nav[e.route])==null?void 0:i.entries)||[];return!s.length&&e.route===this.route&&this.areas.length&&(s=this.areas.map(r=>({...r,fromAreas:!0}))),s=s.map(r=>({...r,label:r.label&&!r.fromAreas&&/^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(r.label)?this.$tc(r.label):r.label})),t===null?s:s.filter(r=>!!r.setup===t)},total(e){var s;const t=(s=this.nav[e.route])==null?void 0:s.count;return t??null},isActive(e,t){return e.route===this.route&&t.name===this.active},groupOpen(e){return this.groupState[e.key]??e.open},toggleGroup(e){this.groupState={...this.groupState,[e.key]:!this.groupOpen(e)},this.writeJson("groups",this.groupState)},blockOpen(e){return this.railCollapsed?e.active:this.groupState[e.stateKey]??e.active},toggleBlock(e){this.setBlockOpen(e.stateKey,!this.blockOpen(e))},quietEntries(e){if(!e.collapseQuiet||this.railCollapsed||e.entries.length<6)return[];const t=e.entries.filter(s=>!s.active&&(s.info||!Number(s.count||0)));return t.length>=2?t:[]},quietOpen(e){return!!this.groupState[`quiet.${e.stateKey}`]},toggleQuiet(e){this.setBlockOpen(`quiet.${e.stateKey}`,!this.quietOpen(e))},visibleEntries(e){const t=this.quietEntries(e);return!t.length||this.quietOpen(e)?e.entries:e.entries.filter(s=>!t.includes(s))},setBlockOpen(e,t){this.groupState={...this.groupState,[e]:t},this.writeJson("groups",this.groupState)},setWorkspaceOpen(e,t){this.setBlockOpen(`ws.${e}`,t)},setupOpen(e){return this.setupState[e.key]??e.setupEntries.some(t=>t.active)},toggleSetup(e){this.setupState={...this.setupState,[e.key]:!this.setupOpen(e)}},workspaceBlock(e){var i;const t=e.route===this.route,s=r=>({...r,key:r.name,active:this.isActive(e,r),open:()=>this.openEntry(e,r)});return{key:e.route,stateKey:`ws.${e.route}`,title:this.$tc(e.title),icon:e.icon,count:this.total(e),warn:!!((i=this.nav[e.route])!=null&&i.warn),active:t,current:t&&!this.active,entries:this.entriesOf(e,!1).map(s),setupEntries:this.entriesOf(e,!0).map(s),open:()=>this.openWorkspace(e)}},stationRail(){var n,d,p,h,k,w;const e=this.activeStation,t=a=>{const m=(e==null?void 0:e.workspace.id)===a.id||this.home&&this.homeWorkspace===a.id,f=a.stations.filter(c=>this.stationVisible(c,e));return{key:`ordo:${a.id}`,stateKey:`ws.ordo:${a.id}`,title:a.name,icon:a.icon||"regular-users",count:a.count,warn:a.warn,active:m,current:this.home&&this.homeWorkspace===a.id,entries:f.map(c=>({key:c.id,label:c.label,icon:c.icon,count:c.count,info:!!c.info,unknown:!!c.unknown,warn:c.warn,active:(e==null?void 0:e.workspace.id)===a.id&&e.station.id===c.id,open:()=>this.openStation(a,c)})),setupEntries:[],collapseQuiet:!0,open:()=>this.openStationWorkspace(a)}},s=this.stationNav.workspaces.filter(a=>a.mode!=="view"),i=this.stationNav.workspaces.filter(a=>a.mode==="view"),r=[];s.length&&r.push({key:"mine",title:this.$tc("ldd-design.workspace.mine"),items:s.map(t),view:!1,open:!0}),i.length&&r.push({key:"others",title:this.$tc("ldd-design.workspace.others"),items:i.map(t),view:!0,open:!1});const l=this.stationNav.setup.map(({workspace:a,entries:m})=>{const f=u=>{const y=u.label&&/^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(u.label)?this.$tc(u.label):u.label;return{...u,label:y,key:u.name,active:this.isActive(a,u),open:()=>this.openEntry(a,u)}},c=m.map(f);return{key:`setup:${a.route}`,stateKey:`setup.${a.route}`,title:this.$tc(a.setupTitle||a.title),icon:a.icon,count:null,warn:!1,active:c.some(u=>u.active),current:!1,entries:c,setupEntries:[],open:()=>this.openEntry(a,m[0])}}),o=(d=(n=this.registry)==null?void 0:n.navSource)==null?void 0:d.call(n);return o!=null&&o.setupRoute&&(((h=(p=this.registry)==null?void 0:p.stationSetupAllowed)==null?void 0:h.call(p))??!0)&&l.unshift({key:"setup:stations",stateKey:"setup.stations",title:this.$tc("ldd-design.workspace.stationSetup"),icon:"regular-cog",count:null,warn:!1,active:((k=this.$route)==null?void 0:k.name)===o.setupRoute,current:((w=this.$route)==null?void 0:w.name)===o.setupRoute,entries:[],setupEntries:[],open:()=>this.go({name:o.setupRoute})}),l.length&&r.push({key:"setup",title:this.$tc("ldd-design.workspace.setup"),items:l,view:!1,open:!1}),{home:o!=null&&o.homeRoute?{title:this.$tc("ldd-design.workspace.home"),active:this.home&&!this.homeWorkspace}:null,groups:r}},stationMatches(e){var l,o;const t=e.resolved;if(!t)return!1;if(t.source==="list")return t.workspace.route===this.route&&t.entryName===this.active;const s=e.to||{},i=(l=this.$route)==null?void 0:l.name;if(s.name!==i&&s.name!==this.route)return!1;const r=((o=this.$route)==null?void 0:o.params)||{};return Object.entries(s.params||{}).every(([n,d])=>String(r[n]??"")===String(d)||n==="area"&&d===this.active)},stationVisible(e,t){return Number(e.count)!==0||e.count===null||e.count===void 0||t&&t.station.id===e.id?!0:!(e.hideWhenEmpty||this.hideEmpty)},toggleHideEmpty(){this.hideEmpty=!this.hideEmpty,this.writeJson("hideEmpty",this.hideEmpty)},openHome(){var t,s;const e=(s=(t=this.registry)==null?void 0:t.navSource)==null?void 0:s.call(t);e!=null&&e.homeRoute&&this.go({name:e.homeRoute})},openStationWorkspace(e){var s,i;this.setBlockOpen(`ws.ordo:${e.id}`,!0),this.writeSession("ws",e.id);const t=(i=(s=this.registry)==null?void 0:s.navSource)==null?void 0:i.call(s);t!=null&&t.homeRoute?this.go({name:t.homeRoute,params:{workspaceId:e.id}}):e.stations[0]&&this.go(e.stations[0].to)},openStation(e,t){this.writeSession("ws",e.id),this.go(t.to)},go(e){this.railOpen=!1,this.$router.push(e)},readSession(e){try{return window.sessionStorage.getItem(this.storageKey(e))}catch{return null}},writeSession(e,t){try{window.sessionStorage.setItem(this.storageKey(e),t)}catch{}},openWorkspace(e){if(this.railOpen=!1,e.route===this.route){this.$router.push({name:this.route});return}this.setWorkspaceOpen(e.route,!0),this.$router.push({name:e.route})},openEntry(e,t){if(this.railOpen=!1,t.fromAreas){this.$emit("select",t.name);return}this.$router.push(t.to||{name:e.route,params:{area:t.name}})},noticeGroupOpen(e){return this.noticeGroupsOpen[e.route]??e.route===this.route},toggleNoticeGroup(e){this.noticeGroupsOpen={...this.noticeGroupsOpen,[e.route]:!this.noticeGroupOpen(e)}},onKeydown(e){e.key==="Escape"&&(this.userMenuOpen||this.bellOpen)&&(this.userMenuOpen=!1,this.bellOpen=!1)},onDocumentClick(e){const t=s=>{var i,r;return!!((r=(i=e.target)==null?void 0:i.closest)!=null&&r.call(i,s))};this.userMenuOpen&&!t(".ldd-workspace-frame__rail-foot")&&(this.userMenuOpen=!1),this.bellOpen&&!t(".ldd-workspace-frame__bell-wrap")&&(this.bellOpen=!1)},noticeIcon(e){return{err:"regular-exclamation-triangle",warn:"regular-exclamation-triangle",info:"regular-info-circle"}[e.level||"info"]||"regular-info-circle"},openNotice(e){this.bellOpen=!1,e.to&&this.$router.push(e.to)},dismissNotices(){this.hidden=this.noticeHash,this.writeJson("notices",this.hidden)},readHidden(){return this.readJson("notices","")},storageKey(e){const t=Shopware.Store.get("session").currentUser;return`ld-admin-workspace.${e}.${t?t.id:"x"}`},readJson(e,t){try{const s=window.localStorage.getItem(this.storageKey(e));return s===null?t:JSON.parse(s)}catch{return t}},writeJson(e,t){try{window.localStorage.setItem(this.storageKey(e),JSON.stringify(t))}catch{}},toggleRail(){this.railCollapsed=!this.railCollapsed},scrollTop(){var e,t;(t=(e=this.$refs.stage)==null?void 0:e.scrollTo)==null||t.call(e,{top:0})},readTheme(){try{const e=window.localStorage.getItem("mt-theme");return b.includes(e)?e:"light"}catch{return"light"}},applyStoredTheme(){this.themePreference=this.readTheme()},setTheme(e){var s;const t=e==="system"?window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light":e;try{window.localStorage.setItem("mt-theme",e),window.dispatchEvent(new StorageEvent("storage",{key:"mt-theme",newValue:e,storageArea:window.localStorage}))}catch{}document.documentElement.setAttribute("data-theme",t),this.themePreference=e,Promise.resolve((s=Shopware.Service("userConfigService"))==null?void 0:s.upsert({"core.userTheme":{theme:e}})).catch(()=>null)},openWindow(){if(this.userMenuOpen=!1,this.embedded||this.fileTitle!==null){x({name:this.$route.name,params:this.$route.params,query:this.$route.query});return}S(this.$route.name||this.route,this.$route.params)},toAdministration(){this.$router.push({name:this.administrationRoute})},logout(){this.loginService.logout(),this.$router.push({name:"sw.login.index"})}}};export{N as default};
