const o={template:`
<section class="ldd-station-bar" :class="lddDesignClass" :aria-label="$tc('ldd-design.stationBar.label')">
    <div class="ldd-station-bar__row">
        <div class="ldd-station-bar__left">
            <button
                v-if="$slots.filters"
                type="button"
                class="ldd-station-bar__filter-toggle"
                :class="{ 'is--active': activeFilters > 0, 'is--open': open }"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-controls="panelId"
                @click="toggle"
            >
                <mt-icon name="regular-filter" size="14px" />
                <span>{{ $tc('ldd-design.stationBar.filters') }}</span>
                <b v-if="activeFilters > 0" class="ldd-station-bar__count">{{ $tc('ldd-design.stationBar.active', activeFilters, { count: activeFilters }) }}</b>
                <mt-icon :name="open ? 'regular-chevron-up-xs' : 'regular-chevron-down-xs'" size="10px" />
            </button>
            <span v-if="!open && activeFilters > 0 && filterSummary" class="ldd-station-bar__summary" :title="filterSummary">{{ filterSummary }}</span>
            <button
                v-if="activeFilters > 0"
                type="button"
                class="ldd-station-bar__reset"
                @click="$emit('reset-filters')"
            >{{ $tc('ldd-design.stationBar.reset') }}</button>
            <div v-if="$slots.search" class="ldd-station-bar__search"><slot name="search" /></div>
        </div>

        <div v-if="$slots.tools || visibleTools.length || menuTools.length" class="ldd-station-bar__right" role="toolbar" :aria-label="$tc('ldd-design.stationBar.tools')">
            <slot name="tools" />
            <template v-for="tool in visibleTools" :key="tool.key">
                <router-link
                    v-if="tool.to && !tool.disabled"
                    class="ldd-station-bar__tool"
                    :class="{ 'is--primary': tool.primary }"
                    :to="tool.to"
                    v-tooltip="{ message: tool.tooltip || '', disabled: !tool.tooltip }"
                >
                    <mt-icon v-if="tool.icon" :name="tool.icon" size="14px" />
                    {{ tool.label }}
                </router-link>
                <button
                    v-else
                    type="button"
                    class="ldd-station-bar__tool"
                    :class="{ 'is--primary': tool.primary }"
                    :disabled="!!tool.disabled"
                    v-tooltip="{ message: tool.tooltip || '', disabled: !tool.tooltip, showOnDisabledElements: true }"
                    @click="run(tool)"
                >
                    <mt-icon v-if="tool.icon" :name="tool.icon" size="14px" />
                    {{ tool.label }}
                </button>
            </template>
            <div v-if="menuTools.length" class="ldd-station-bar__menu-wrap">
                <button
                    type="button"
                    class="ldd-station-bar__tool"
                    aria-haspopup="menu"
                    :aria-expanded="menuOpen ? 'true' : 'false'"
                    @click="menuOpen = !menuOpen"
                >
                    <mt-icon name="regular-tools" size="14px" />
                    {{ $tc('ldd-design.stationBar.more') }}
                    <mt-icon name="regular-chevron-down-xs" size="10px" />
                </button>
                <div v-if="menuOpen" class="ldd-station-bar__menu" role="menu">
                    <button
                        v-for="tool in menuTools"
                        :key="tool.key"
                        type="button"
                        role="menuitem"
                        class="ldd-station-bar__menu-item"
                        :disabled="!!tool.disabled"
                        :title="tool.tooltip || null"
                        @click="run(tool)"
                    >
                        <mt-icon v-if="tool.icon" :name="tool.icon" size="14px" />
                        {{ tool.label }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div v-if="$slots.filters" v-show="open" :id="panelId" class="ldd-station-bar__panel">
        <slot name="filters" />
    </div>
</section>`,inject:{lddWorkspace:{default:null}},mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["tool","reset-filters","toggle-filters"],props:{name:{type:String,default:""},activeFilters:{type:Number,default:0},filterSummary:{type:String,default:""},tools:{type:Array,default:()=>[]},maxVisible:{type:Number,default:2},filtersOpen:{type:Boolean,default:!1}},data(){return{open:this.readOpen(),menuOpen:!1,panelId:`ldd-station-bar-${Math.random().toString(36).slice(2,8)}`}},computed:{allowedTools(){const t=this.lddWorkspace&&this.lddWorkspace.canEdit===!1;return this.tools.filter(e=>e&&e.key&&!(t&&e.edit))},visibleTools(){return this.allowedTools.slice(0,this.maxVisible)},menuTools(){return this.allowedTools.slice(this.maxVisible)},storageKey(){return this.name?`ldd.stationBar.${this.name}.filters`:null}},created(){document.addEventListener("click",this.onDocumentClick),document.addEventListener("keydown",this.onKeydown)},beforeUnmount(){document.removeEventListener("click",this.onDocumentClick),document.removeEventListener("keydown",this.onKeydown)},methods:{readOpen(){try{const t=this.name?`ldd.stationBar.${this.name}.filters`:null,e=t?window.localStorage.getItem(t):null;return e===null?this.filtersOpen:e==="open"}catch{return this.filtersOpen}},toggle(){if(this.open=!this.open,this.$emit("toggle-filters",this.open),!!this.storageKey)try{window.localStorage.setItem(this.storageKey,this.open?"open":"closed")}catch{}},run(t){if(this.menuOpen=!1,!t.disabled){if(t.to){this.$router.push(t.to);return}this.$emit("tool",t.key),typeof t.handler=="function"&&t.handler()}},onDocumentClick(t){var e;this.menuOpen&&this.$el&&!((e=this.$el.querySelector(".ldd-station-bar__menu-wrap"))!=null&&e.contains(t.target))&&(this.menuOpen=!1)},onKeydown(t){t.key==="Escape"&&(this.menuOpen=!1)}}};export{o as default};
