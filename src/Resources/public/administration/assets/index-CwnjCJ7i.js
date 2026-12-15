const{Criteria:a}=Shopware.Data,n={template:`
<ldd-page :title="title" :amount="isLoading ? null : total" :tabs="tabs" :active="tabActive || area">
    <template #search-bar>
        <sw-search-bar :initial-search-type="entity" :placeholder="text('placeholderSearch')" :initial-search="term" @search="onSearch" />
    </template>

    <template #actions>
        <slot name="actions" />
        <mt-button
            v-if="createRoute"
            v-tooltip.bottom="{ message: $tc('sw-privileges.tooltip.warning'), disabled: can('create'), showOnDisabledElements: true }"
            :disabled="!can('create') || undefined"
            variant="primary"
            size="default"
            @click="$router.push({ name: createRoute })"
        >
            {{ text('buttonAdd') }}
        </mt-button>
    </template>

    <div class="ldd-entity-list ldd-content">
        <ldd-info-card :name="infoName || area" :title="$tc(infoSnippetPrefix + '.title')">
            {{ $tc(infoSnippetPrefix + '.text') }}
        </ldd-info-card>

        <div v-if="filters.length > 1" class="ldd-filters" role="group" :aria-label="$tc('ldd-design.entityList.filters')">
            <button
                v-for="item in filterItems"
                :key="item.name"
                type="button"
                class="ldd-filter"
                :class="{ 'is--active': filter === item.name }"
                :aria-pressed="filter === item.name ? 'true' : 'false'"
                @click="setFilter(item.name)"
            >
                {{ item.label }}
                <b v-if="item.count !== null">{{ item.count }}</b>
            </button>
        </div>

        <slot name="before-list" />

        <sw-entity-listing
            v-if="isLoading || total"
            :detail-route="detailRoute"
            :identifier="'ldd-' + entity + '-' + area + '-list'"
            :is-loading="isLoading"
            :columns="columnList"
            :repository="repository"
            :items="items"
            :criteria-limit="limit"
            :sort-by="currentSortBy"
            :sort-direction="sortDirection"
            :disable-data-fetching="true"
            :allow-inline-edit="false"
            :allow-edit="can('edit') || undefined"
            :allow-delete="can('delete') || undefined"
            :show-selections="can('delete') || undefined"
            @update-records="updateTotal"
            @page-change="onPageChange"
            @column-sort="onSortColumn"
        >
            <template v-if="!$slots[nameSlot]" #[nameSlot]="{ item }">
                <div class="ldd-namecell">
                    <span class="ldd-sicon" :class="{ 'is--off': item.active === false }"><mt-icon :name="icon" size="16px" /></span>
                    <span>
                        <router-link :to="{ name: detailRoute, params: { id: item.id } }">{{ nameOf(item) }}</router-link>
                        <small v-if="sublineOf(item)">{{ sublineOf(item) }}</small>
                    </span>
                </div>
            </template>
            <template v-if="statusOf && !$slots[statusSlot]" #[statusSlot]="{ item }">
                <ldd-status v-bind="statusOf(item)" />
            </template>
            <template v-for="name in columnSlots" :key="name" #[name]="scope">
                <slot :name="name" v-bind="scope" />
            </template>
            <template #actions="{ item }">
                <!-- Nur-Ansehen-Rollen öffnen die Detailseite schreibgeschützt („Ansehen“ statt gesperrtem „Bearbeiten“) -->
                <sw-context-menu-item @click="$router.push({ name: detailRoute, params: { id: item.id } })">
                    {{ can('edit') ? $tc('global.default.edit') : $tc('ldd-design.entityList.view') }}
                </sw-context-menu-item>
                <slot name="item-actions" :item="item" />
                <sw-context-menu-item v-if="cloneable" :disabled="!can('create') || undefined" @click="onDuplicate(item)">
                    {{ $tc('ldd-design.entityList.duplicate') }}
                </sw-context-menu-item>
                <sw-context-menu-divider />
                <sw-context-menu-item variant="danger" :disabled="!can('delete') || undefined" @click="deleteItem = item">
                    {{ $tc('global.default.delete') }}
                </sw-context-menu-item>
            </template>
        </sw-entity-listing>

        <sw-empty-state v-else-if="term" :title="$tc('ldd-design.entityList.noResultsTitle')" :subline="$t('ldd-design.entityList.noResultsSubline', { term })" icon="regular-search" :absolute="false" />
        <sw-empty-state v-else-if="filter !== firstFilter" :title="$tc('ldd-design.entityList.emptyFilterTitle')" :subline="$tc('ldd-design.entityList.emptyFilterSubline')" icon="regular-filter" :absolute="false" />
        <sw-empty-state v-else :title="text('emptyTitle')" :subline="text('emptySubline')" :icon="icon" :absolute="false">
            <template #actions>
                <div class="ldd-entity-list__empty-actions">
                    <mt-button v-if="createRoute" variant="primary" :disabled="!can('create') || undefined" @click="$router.push({ name: createRoute })">
                        {{ text('buttonAdd') }}
                    </mt-button>
                    <slot name="empty-actions" />
                </div>
            </template>
        </sw-empty-state>

        <sw-modal v-if="deleteItem" :class="lddDesignClass" :title="$tc('global.default.warning')" variant="small" @modal-close="deleteItem = null">
            <p>{{ $t(snippet + '.confirmDelete', { name: nameOf(deleteItem) }) }}</p>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="deleteItem = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="critical" @click="confirmDelete">{{ $tc('global.default.delete') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</ldd-page>`,inject:["repositoryFactory","acl"],mixins:[Shopware.Mixin.getByName("listing"),Shopware.Mixin.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["loaded"],props:{entity:{type:String,required:!0},area:{type:String,required:!0},title:{type:String,required:!0},icon:{type:String,required:!0},snippet:{type:String,required:!0},infoSnippet:{type:String,default:null},infoName:{type:String,default:null},detailRoute:{type:String,required:!0},createRoute:{type:String,default:null},columns:{type:Function,required:!0},filters:{type:Array,default:()=>[]},associations:{type:Array,default:()=>[]},nameColumn:{type:String,default:"name"},statusColumn:{type:String,default:"active"},defaultSort:{type:String,default:null},nameOf:{type:Function,default:t=>{var e;return((e=t.translated)==null?void 0:e.name)||t.name||t.technicalName||t.id}},sublineOf:{type:Function,default:t=>t.technicalName||""},statusOf:{type:Function,default:null},cloneable:{type:Boolean,default:!1},cloneOverwrites:{type:Function,default:null},privilegePrefix:{type:String,default:null},privileges:{type:Object,default:()=>({})},tabs:{type:Array,default:()=>[]},tabActive:{type:String,default:null}},data(){var t;return{items:null,isLoading:!0,sortBy:this.defaultSort||this.nameColumn,sortDirection:"ASC",total:0,filter:((t=this.filters[0])==null?void 0:t.name)||"all",counts:{},deleteItem:null}},computed:{repository(){return this.repositoryFactory.create(this.entity)},infoSnippetPrefix(){return this.infoSnippet||`${this.snippet}.info`},columnList(){return this.columns()},nameSlot(){return`column-${this.nameColumn}`},statusSlot(){return`column-${this.statusColumn}`},columnSlots(){return Object.keys(this.$slots).filter(t=>t.startsWith("column-"))},firstFilter(){var t;return((t=this.filters[0])==null?void 0:t.name)||"all"},criteria(){const t=new a(this.page,this.limit);return t.setTerm(this.term),t.addSorting(a.sort(this.sortBy,this.sortDirection,this.naturalSorting)),this.associations.forEach(e=>t.addAssociation(e)),this.filtersFor(this.filter).forEach(e=>t.addFilter(e)),t},filterItems(){return this.filters.map(t=>({name:t.name,label:t.label,count:this.counts[t.name]??null}))}},methods:{can(t){const e=this.privileges[t],i={create:"creator",edit:"editor",delete:"deleter"}[t],s=e||(this.privilegePrefix?`${this.privilegePrefix}.${i}`:null);return!s||this.acl.can(s)},text(t){const e=`${this.snippet}.${t}`;return this.$te(e)?this.$tc(e):t==="deleteError"&&this.$te(`${this.snippet}.deleteRestricted`)?this.$tc(`${this.snippet}.deleteRestricted`):this.$tc(`ldd-design.entityList.${t}`)},async getList(){this.isLoading=!0;try{const t=await this.repository.search(this.criteria);this.items=t,this.total=t.total,this.$emit("loaded",t)}catch{this.items=null,this.total=0}finally{this.isLoading=!1}this.loadCounts()},filtersFor(t){var e,i;return((i=(e=this.filters.find(s=>s.name===t))==null?void 0:e.filters)==null?void 0:i.call(e))??[]},async loadCounts(){if(this.filters.length<2)return;const t=await Promise.all(this.filters.map(async e=>{var s;const i=new a(1,1);i.setTerm(this.term),i.setTotalCountMode(1),(((s=e.filters)==null?void 0:s.call(e))??[]).forEach(l=>i.addFilter(l));try{return[e.name,(await this.repository.searchIds(i)).total]}catch{return[e.name,null]}}));this.counts=Object.fromEntries(t)},setFilter(t){this.filter=this.filter===t&&t!==this.firstFilter?this.firstFilter:t,this.page=1,this.getList()},updateTotal({total:t}){this.total=t},async onDuplicate(t){try{const e=Date.now().toString(36).slice(-4),s={...t.technicalName?{technicalName:`${t.technicalName}-kopie-${e}`.slice(0,64)}:{},...this.cloneOverwrites?this.cloneOverwrites(t):{}},l=await this.repository.clone(t.id,{overwrites:s},Shopware.Context.api);this.createNotificationSuccess({message:this.$tc("ldd-design.entityList.duplicated")}),this.$router.push({name:this.detailRoute,params:{id:l.id}})}catch{this.createNotificationError({message:this.$tc("ldd-design.entityList.duplicateError")})}},async confirmDelete(){const t=this.deleteItem;this.deleteItem=null;try{await this.repository.delete(t.id,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ldd-design.entityList.deleted")}),this.getList()}catch{this.createNotificationError({message:this.text("deleteError")})}}}};export{n as default};
