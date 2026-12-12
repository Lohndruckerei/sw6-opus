const s={template:`
<div class="ldd-picker" :class="{ 'is--open': open }" @keydown.esc="close">
    <button
        ref="trigger"
        type="button"
        class="ldd-picker__trigger"
        aria-haspopup="listbox"
        :aria-expanded="open ? 'true' : 'false'"
        @click="toggle"
    >
        <mt-icon :name="current ? (current.icon || 'regular-cog') : (overviewLabel ? 'regular-view-grid' : 'regular-search')" size="14px" />
        <span :class="{ 'is--placeholder': !current && !overviewLabel }">{{ current ? current.label : (overviewLabel || placeholder) }}</span>
        <b v-if="current && hasCount(current)" :class="{ 'is--warn': current.warn }">{{ current.count }}</b>
        <mt-icon name="regular-chevron-down-xs" size="12px" />
    </button>

    <template v-if="recentItems.length">
        <span class="ldd-picker__recent-label">{{ $tc('ldd-design.picker.recent') }}</span>
        <button
            v-for="item in recentItems"
            :key="item.name"
            type="button"
            class="ldd-filter ldd-picker__recent"
            @click="$emit('select', item.name)"
        >
            {{ item.label }} <b v-if="hasCount(item)">{{ item.count }}</b>
        </button>
    </template>

    <div v-if="open" class="ldd-picker__popover" role="dialog" :aria-label="$tc('ldd-design.picker.label')">
        <input
            ref="search"
            v-model="term"
            type="search"
            class="ldd-picker__search"
            :placeholder="$tc('ldd-design.picker.search')"
            :aria-label="$tc('ldd-design.picker.search')"
            @keydown.enter.prevent="pickFirst"
        >
        <ul class="ldd-picker__list" role="listbox">
            <li v-if="overviewLabel && !term">
                <button type="button" class="ldd-picker__option" :class="{ 'is--active': !active }" role="option" :aria-selected="!active ? 'true' : 'false'" @click="pick(null)">
                    <mt-icon name="regular-view-grid" size="14px" />
                    <span class="ldd-picker__text">{{ overviewLabel }}</span>
                </button>
            </li>
            <template v-for="group in grouped" :key="group.key">
                <li v-if="group.label" class="ldd-picker__group">{{ group.label }}</li>
                <li v-for="item in group.items" :key="item.name">
                    <button
                        type="button"
                        class="ldd-picker__option"
                        :class="{ 'is--active': item.name === active, 'is--idle': item.count === 0 && !item.warn }"
                        role="option"
                        :aria-selected="item.name === active ? 'true' : 'false'"
                        :title="item.warn ? item.warnText : null"
                        @click="pick(item.name)"
                    >
                        <mt-icon :name="item.icon || 'regular-cog'" size="14px" />
                        <span class="ldd-picker__text">{{ item.label }}</span>
                        <mt-icon v-if="item.warn" class="ldd-picker__warn" name="regular-exclamation-triangle" size="12px" />
                        <b v-if="hasCount(item)">{{ item.count }}</b>
                    </button>
                </li>
            </template>
            <li v-if="!grouped.length" class="ldd-picker__none">{{ $tc('ldd-design.picker.none') }}</li>
        </ul>
    </div>
</div>`,emits:["select"],props:{items:{type:Array,required:!0},active:{type:String,default:null},recent:{type:Array,default:()=>[]},overviewLabel:{type:String,default:""},placeholder:{type:String,default:""}},data(){return{open:!1,term:""}},computed:{current(){return this.items.find(e=>e.name===this.active)||null},recentItems(){return this.recent.filter(e=>e!==this.active).map(e=>this.items.find(t=>t.name===e)).filter(Boolean).slice(0,3)},grouped(){const e=this.term.trim().toLowerCase(),t=new Map;return this.items.filter(i=>!e||i.label.toLowerCase().includes(e)).forEach(i=>{const r=i.group||"";t.has(r)||t.set(r,{key:r,label:i.groupLabel||"",items:[]}),t.get(r).items.push(i)}),[...t.values()]}},beforeUnmount(){document.removeEventListener("mousedown",this.onOutside)},methods:{hasCount(e){return e.count!==void 0&&e.count!==null},toggle(){if(this.open){this.close();return}this.open=!0,this.term="",document.addEventListener("mousedown",this.onOutside),this.$nextTick(()=>{var e;return(e=this.$refs.search)==null?void 0:e.focus()})},close(){this.open=!1,document.removeEventListener("mousedown",this.onOutside)},onOutside(e){this.$el.contains(e.target)||this.close()},pick(e){var t;this.close(),(t=this.$refs.trigger)==null||t.focus(),this.$emit("select",e)},pickFirst(){var t;const e=(t=this.grouped[0])==null?void 0:t.items[0];e&&this.pick(e.name)}}};export{s as default};
