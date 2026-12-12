import{o,w as l,i as c}from"./ld-opus-BzCBBs1x.js";const n=["light","dark","system"],p={template:`
<div class="ldd-workspace-frame" :class="[lddDesignClass, { 'is--collapsed': railCollapsed }]">
    <nav
        class="ldd-workspace-frame__rail"
        :class="{ 'is--open': railOpen }"
        :aria-label="$tc('ldd-design.workspace.railLabel')"
    >
        <div class="ldd-workspace-frame__rail-scroll">
            <template v-for="group in groups" :key="group.key">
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
                    <div v-for="workspace in group.items" :key="workspace.route" class="ldd-workspace-frame__rail-block">
                        <div class="ldd-workspace-frame__rail-row">
                            <button
                                v-if="entriesOf(workspace, null).length"
                                type="button"
                                class="ldd-workspace-frame__rail-arrow"
                                :aria-expanded="workspaceOpen(workspace) ? 'true' : 'false'"
                                :aria-label="$tc('ldd-design.workspace.toggleEntries', 0, { name: $tc(workspace.title) })"
                                @click="toggleWorkspace(workspace)"
                            >
                                <mt-icon :name="workspaceOpen(workspace) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                            </button>
                            <span v-else class="ldd-workspace-frame__rail-arrow is--none"></span>
                            <a
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-workspace"
                                :class="{ 'is--active': workspace.route === route, 'is--current': workspace.route === route && !active }"
                                :title="$tc(workspace.title)"
                                @click.prevent="openWorkspace(workspace)"
                            >
                                <mt-icon :name="workspace.icon" size="16px" />
                                <span class="ldd-workspace-frame__rail-text">{{ $tc(workspace.title) }}</span>
                                <b
                                    v-if="total(workspace) !== null"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': nav[workspace.route] && nav[workspace.route].warn }"
                                >{{ total(workspace) }}</b>
                            </a>
                        </div>

                        <template v-if="workspaceOpen(workspace)">
                            <a
                                v-for="entry in entriesOf(workspace, false)"
                                :key="entry.name"
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry"
                                :class="{ 'is--active': isActive(workspace, entry) }"
                                :aria-current="isActive(workspace, entry) ? 'page' : null"
                                :title="entry.label"
                                @click.prevent="openEntry(workspace, entry)"
                            >
                                <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                <b
                                    v-if="entry.count !== undefined && entry.count !== null"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': entry.warn }"
                                >{{ entry.count }}</b>
                            </a>

                            <template v-if="entriesOf(workspace, true).length">
                                <button
                                    type="button"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry ldd-workspace-frame__rail-setup"
                                    :aria-expanded="setupOpen(workspace) ? 'true' : 'false'"
                                    @click="toggleSetup(workspace)"
                                >
                                    <mt-icon name="regular-cog" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ $tc('ldd-design.workspace.setup') }}</span>
                                    <mt-icon :name="setupOpen(workspace) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                                </button>
                                <a
                                    v-for="entry in (setupOpen(workspace) ? entriesOf(workspace, true) : [])"
                                    :key="entry.name"
                                    href="#"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry is--sub"
                                    :class="{ 'is--active': isActive(workspace, entry) }"
                                    :aria-current="isActive(workspace, entry) ? 'page' : null"
                                    :title="entry.label"
                                    @click.prevent="openEntry(workspace, entry)"
                                >
                                    <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                    <b
                                        v-if="entry.count !== undefined && entry.count !== null"
                                        class="ldd-workspace-frame__rail-count"
                                        :class="{ 'is--warn': entry.warn }"
                                    >{{ entry.count }}</b>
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
                <button v-if="!inWindow" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="openWindow">
                    <mt-icon name="regular-external-link" size="14px" />
                    {{ $tc('ldd-design.workspace.openWindow') }}
                </button>
                <button v-if="showAdministration" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="toAdministration">
                    <mt-icon name="regular-arrow-left" size="14px" />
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
            <template v-if="fileTitle !== null">
                <mt-button class="ldd-workspace-frame__back" variant="secondary" @click="$emit('close-file')">
                    <mt-icon name="regular-chevron-left-xs" size="12px" />
                    {{ backLabel || $tc('ldd-design.workspace.back') }}
                </mt-button>
                <div class="ldd-workspace-frame__head">
                    <h1 class="ldd-workspace-frame__heading">{{ fileTitle }}</h1>
                    <slot name="heading-actions" />
                </div>
            </template>

            <template v-else-if="active">
                <div v-if="heading" class="ldd-workspace-frame__head">
                    <h1 class="ldd-workspace-frame__heading">{{ heading }}</h1>
                    <slot name="heading-actions" />
                </div>
                <ldd-info-card
                    v-if="info"
                    :key="route + '.' + active"
                    :name="'workspace-' + active"
                    :title="heading || title"
                >
                    {{ info }}
                </ldd-info-card>
            </template>

            <mt-empty-state
                v-else-if="!areas.length && !hasEntries"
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
</div>`,inject:["loginService"],provide(){const e=this;return{lddWorkspace:{get canEdit(){return e.canEdit}}}},mixins:[Shopware.Mixin.getByName("ldd-design"),Shopware.Mixin.getByName("ldd-page-title")],emits:["select","close-file"],props:{route:{type:String,required:!0},sideTitle:{type:String,default:""},title:{type:String,required:!0},icon:{type:String,required:!1,default:"regular-clipboard"},active:{type:String,required:!1,default:null},areas:{type:Array,required:!1,default:()=>[]},heading:{type:String,required:!1,default:null},info:{type:String,required:!1,default:null},fileTitle:{type:String,required:!1,default:null},backLabel:{type:String,required:!1,default:null},adminRoute:{type:String,required:!1,default:null},designSwitch:{type:Boolean,required:!1,default:!0}},watch:{active(){this.scrollTop()},fileTitle(e,t){e===null!=(t===null)&&this.scrollTop()},route(){this.reload()}},metaInfo(){return{title:this.title}},data(){const e=t=>window.matchMedia?window.matchMedia(`(min-width: ${t}px)`).matches:!0;return{inWindow:c(),sideOpen:e(1100),railCollapsed:!e(1e3),railOpen:!1,userMenuOpen:!1,bellOpen:!1,noticeGroupsOpen:{},nav:{},notices:[],hidden:this.readHidden(),groupState:this.readJson("groups",{}),setupState:{},themes:n,themePreference:this.readTheme(),timer:null,off:null}},computed:{registry(){return l()},own(){var e;return((e=this.registry)==null?void 0:e.workspaces.find(t=>t.route===this.route))||null},groups(){var r;const e=((r=this.registry)==null?void 0:r.allowed())||[],t=e.filter(i=>this.registry.canEdit(i)),s=e.filter(i=>!this.registry.canEdit(i)),a=[];return t.length&&a.push({key:"mine",title:this.$tc("ldd-design.workspace.mine"),items:t,view:!1,open:!0}),s.length&&a.push({key:"others",title:this.$tc("ldd-design.workspace.others"),items:s,view:!0,open:!1}),a},hasEntries(){var e;return(((e=this.nav[this.route])==null?void 0:e.entries)||[]).length>0},canEdit(){return this.own?this.registry.canEdit(this.own):!0},readOnly(){return!this.canEdit},administrationRoute(){var e;return this.adminRoute||((e=this.own)==null?void 0:e.adminRoute)||null},showAdministration(){var e;return!!this.administrationRoute&&!((e=this.registry)!=null&&e.isWorkspaceOnly())},userName(){const e=Shopware.Store.get("session").currentUser;return e?`${e.firstName||""} ${e.lastName||""}`.trim()||e.username:""},initials(){return this.userName.split(/\s+/).filter(Boolean).slice(0,2).map(e=>e[0].toUpperCase()).join("")||"?"},activeEntry(){return this.entriesOf(this.own||{route:this.route},null).find(t=>t.name===this.active)||null},path(){var a,r;const e=[],t=((a=this.activeEntry)==null?void 0:a.label)||((r=this.areas.find(i=>i.name===this.active))==null?void 0:r.label)||null,s=this.fileTitle!==null;return e.push({text:this.title,back:this.active||s?()=>this.$router.push({name:this.route}):null}),this.active&&t&&e.push({text:t,back:s?()=>this.$emit("close-file"):null}),s&&e.push({text:this.fileTitle}),e},hasError(){return this.notices.some(e=>e.level==="err")},ownNotices(){return this.notices.filter(e=>e.workspace===this.route)},noticeGroups(){const e=[];return this.notices.forEach(t=>{var a;let s=e.find(r=>r.route===t.workspace);if(!s){const r=(a=this.registry)==null?void 0:a.workspaces.find(i=>i.route===t.workspace);s={route:t.workspace,title:r?this.$tc(r.title):t.plugin||"",items:[]},e.push(s)}s.items.push(t)}),e.sort((t,s)=>(s.route===this.route)-(t.route===this.route))},noticeHash(){return this.ownNotices.map(e=>`${e.key}|${e.level||""}|${e.text}`).sort().join(`
`)},stripVisible(){return this.ownNotices.length>0&&this.hidden!==this.noticeHash}},created(){var e,t,s,a;((e=this.registry)==null?void 0:e.last())!==this.route&&this.setWorkspaceOpen(this.route,!0),(t=this.registry)==null||t.remember(this.route),this.reload(),this.timer=window.setInterval(()=>this.reload(),6e4),this.off=((a=(s=this.registry)==null?void 0:s.onRefresh)==null?void 0:a.call(s,()=>this.reload()))??null,this.applyStoredTheme(),document.addEventListener("keydown",this.onKeydown),document.addEventListener("click",this.onDocumentClick)},beforeUnmount(){var e;document.removeEventListener("keydown",this.onKeydown),document.removeEventListener("click",this.onDocumentClick),window.clearInterval(this.timer),(e=this.off)==null||e.call(this)},methods:{hasSide(){return!!this.$slots.side},reload(){var e,t;(e=this.registry)==null||e.loadNav().then(s=>{this.nav=s}),(t=this.registry)==null||t.loadNotices().then(s=>{this.notices=s})},entriesOf(e,t){var a;let s=((a=this.nav[e.route])==null?void 0:a.entries)||[];return!s.length&&e.route===this.route&&this.areas.length&&(s=this.areas.map(r=>({...r,fromAreas:!0}))),s=s.map(r=>({...r,label:r.label&&!r.fromAreas&&/^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(r.label)?this.$tc(r.label):r.label})),t===null?s:s.filter(r=>!!r.setup===t)},total(e){var s;const t=(s=this.nav[e.route])==null?void 0:s.count;return t??null},isActive(e,t){return e.route===this.route&&t.name===this.active},groupOpen(e){return this.groupState[e.key]??e.open},toggleGroup(e){this.groupState={...this.groupState,[e.key]:!this.groupOpen(e)},this.writeJson("groups",this.groupState)},workspaceOpen(e){return this.railCollapsed?e.route===this.route:this.groupState[`ws.${e.route}`]??e.route===this.route},toggleWorkspace(e){this.setWorkspaceOpen(e.route,!this.workspaceOpen(e))},setWorkspaceOpen(e,t){this.groupState={...this.groupState,[`ws.${e}`]:t},this.writeJson("groups",this.groupState)},setupOpen(e){const t=this.entriesOf(e,!0);return this.setupState[e.route]??t.some(s=>this.isActive(e,s))},toggleSetup(e){this.setupState={...this.setupState,[e.route]:!this.setupOpen(e)}},openWorkspace(e){if(this.railOpen=!1,e.route===this.route){this.$router.push({name:this.route});return}this.setWorkspaceOpen(e.route,!0),this.$router.push({name:e.route})},openEntry(e,t){if(this.railOpen=!1,t.fromAreas){this.$emit("select",t.name);return}this.$router.push(t.to||{name:e.route,params:{area:t.name}})},noticeGroupOpen(e){return this.noticeGroupsOpen[e.route]??e.route===this.route},toggleNoticeGroup(e){this.noticeGroupsOpen={...this.noticeGroupsOpen,[e.route]:!this.noticeGroupOpen(e)}},onKeydown(e){e.key==="Escape"&&(this.userMenuOpen||this.bellOpen)&&(this.userMenuOpen=!1,this.bellOpen=!1)},onDocumentClick(e){const t=s=>{var a,r;return!!((r=(a=e.target)==null?void 0:a.closest)!=null&&r.call(a,s))};this.userMenuOpen&&!t(".ldd-workspace-frame__rail-foot")&&(this.userMenuOpen=!1),this.bellOpen&&!t(".ldd-workspace-frame__bell-wrap")&&(this.bellOpen=!1)},noticeIcon(e){return{err:"regular-exclamation-triangle",warn:"regular-exclamation-triangle",info:"regular-info-circle"}[e.level||"info"]||"regular-info-circle"},openNotice(e){this.bellOpen=!1,e.to&&this.$router.push(e.to)},dismissNotices(){this.hidden=this.noticeHash,this.writeJson("notices",this.hidden)},readHidden(){return this.readJson("notices","")},storageKey(e){const t=Shopware.Store.get("session").currentUser;return`ld-admin-workspace.${e}.${t?t.id:"x"}`},readJson(e,t){try{const s=window.localStorage.getItem(this.storageKey(e));return s===null?t:JSON.parse(s)}catch{return t}},writeJson(e,t){try{window.localStorage.setItem(this.storageKey(e),JSON.stringify(t))}catch{}},toggleRail(){this.railCollapsed=!this.railCollapsed},scrollTop(){var e,t;(t=(e=this.$refs.stage)==null?void 0:e.scrollTo)==null||t.call(e,{top:0})},readTheme(){try{const e=window.localStorage.getItem("mt-theme");return n.includes(e)?e:"light"}catch{return"light"}},applyStoredTheme(){this.themePreference=this.readTheme()},setTheme(e){var s;const t=e==="system"?window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light":e;try{window.localStorage.setItem("mt-theme",e),window.dispatchEvent(new StorageEvent("storage",{key:"mt-theme",newValue:e,storageArea:window.localStorage}))}catch{}document.documentElement.setAttribute("data-theme",t),this.themePreference=e,Promise.resolve((s=Shopware.Service("userConfigService"))==null?void 0:s.upsert({"core.userTheme":{theme:e}})).catch(()=>null)},openWindow(){this.userMenuOpen=!1,o(this.$route.name||this.route,this.$route.params)},toAdministration(){this.$router.push({name:this.administrationRoute})},logout(){this.loginService.logout(),this.$router.push({name:"sw.login.index"})}}};export{p as default};
