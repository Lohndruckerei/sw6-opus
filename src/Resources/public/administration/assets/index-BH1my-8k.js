const t={template:`
<header class="ldd-station-head" :class="lddDesignClass">
    <div class="ldd-station-head__title-row">
        <h1 class="ldd-station-head__title">{{ title }}</h1>
        <span
            v-if="count !== null && count !== undefined"
            class="ldd-station-head__count"
            :class="{ 'is--info': countInfo }"
        >{{ count }}</span>
        <slot name="title-extra" />
        <span v-if="$slots.chips" class="ldd-station-head__chips"><slot name="chips" /></span>
    </div>
    <p v-if="subtitle" class="ldd-station-head__sub">{{ subtitle }}</p>
    <p v-if="$slots.meta" class="ldd-station-head__meta"><slot name="meta" /></p>
    <div v-if="$slots.notice" class="ldd-station-head__notice" role="status"><slot name="notice" /></div>

    <ldd-station-bar
        v-if="$slots.filters || $slots.search || tools.length"
        :name="name"
        :active-filters="activeFilters"
        :filter-summary="filterSummary"
        :tools="tools"
        @tool="(key) => $emit('tool', key)"
        @reset-filters="$emit('reset-filters')"
    >
        <template v-if="$slots.search" #search><slot name="search" /></template>
        <template v-if="$slots.filters" #filters><slot name="filters" /></template>
        <template v-if="$slots.tools" #tools><slot name="tools" /></template>
    </ldd-station-bar>

    <ldd-info-card v-if="info" :name="'station-head-' + name" :title="title" start-closed>
        {{ info }}
    </ldd-info-card>
</header>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["tool","reset-filters"],props:{name:{type:String,required:!0},title:{type:String,required:!0},count:{type:[Number,String],required:!1,default:null},countInfo:{type:Boolean,required:!1,default:!1},subtitle:{type:String,required:!1,default:""},info:{type:String,required:!1,default:""},activeFilters:{type:Number,required:!1,default:0},filterSummary:{type:String,required:!1,default:""},tools:{type:Array,required:!1,default:()=>[]}}};export{t as default};
