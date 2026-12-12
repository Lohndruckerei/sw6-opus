const e={template:`
<nav
    class="ldd-tabs"
    :aria-label="ariaLabel"
>
    <button
        v-for="item in items"
        :key="item.name"
        type="button"
        class="ldd-tabs__item"
        :class="{ 'is--active': item.name === active, 'is--warn': item.warn }"
        :aria-current="item.name === active ? 'page' : undefined"
        @click="$emit('select', item.name)"
    >
        <mt-icon
            class="ldd-tabs__icon"
            :name="item.icon"
            size="16px"
        />
        <span class="ldd-tabs__label">{{ item.label }}</span>
        <span
            v-if="item.count !== undefined && item.count !== null"
            class="ldd-tabs__count"
        >
            {{ item.count }}
        </span>
        <span
            v-if="item.urgent"
            class="ldd-tabs__urgent"
        >
            · {{ item.urgent }} {{ item.urgentLabel || $tc('ldd-design.tabs.urgent') }}
        </span>
        <mt-icon
            v-if="item.warn"
            v-tooltip="item.warnText || ''"
            class="ldd-tabs__warn"
            name="regular-exclamation-triangle"
            size="12px"
        />
    </button>
</nav>`,emits:["select"],props:{items:{type:Array,required:!0},active:{type:String,required:!0},ariaLabel:{type:String,required:!1,default:null}}};export{e as default};
