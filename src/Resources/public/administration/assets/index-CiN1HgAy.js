import{b as l,W as d,c as r,w as n}from"./widget-4zIb5M_j.js";import"./format-CI0EC6MI.js";const g={template:`
<sw-modal
    v-if="open"
    class="ldd-widget-catalog"
    :class="lddDesignClass"
    :title="$tc('ldd-design.widget.catalogTitle')"
    variant="large"
    @modal-close="close"
>
        <div class="ldd-widget-catalog__bar">
            <mt-text-field
                v-model="term"
                class="ldd-widget-catalog__search"
                :placeholder="$tc('ldd-design.widget.catalogSearch')"
                :aria-label="$tc('ldd-design.widget.catalogSearch')"
            />
        </div>
        <div class="ldd-widget-catalog__areas" role="group" :aria-label="$tc('ldd-design.widget.areaLabel')">
            <button
                v-for="area in areaChips"
                :key="area.key"
                type="button"
                class="ldd-widget-catalog__area"
                :class="{ 'is--active': area.key === activeArea }"
                :aria-pressed="area.key === activeArea ? 'true' : 'false'"
                @click="activeArea = area.key"
            >{{ area.label }} <b>{{ area.count }}</b></button>
        </div>

        <p v-if="!filtered.length" class="ldd-widget-catalog__empty">{{ $tc('ldd-design.widget.catalogEmpty') }}</p>

        <section v-for="group in groups" :key="group.key" class="ldd-widget-catalog__group">
            <h3 class="ldd-widget-catalog__group-title">{{ group.label }}</h3>
            <ul class="ldd-widget-catalog__list">
                <li v-for="widget in group.items" :key="widget.key" class="ldd-widget-catalog__item" :class="{ 'is--added': isAdded(widget) }">
                    <span class="ldd-widget-catalog__icon"><mt-icon :name="widget.icon || 'regular-dashboard'" size="16px" /></span>
                    <span class="ldd-widget-catalog__text">
                        <strong>{{ text(widget.label) }}</strong>
                        <small v-if="widget.description">{{ text(widget.description) }}</small>
                    </span>
                    <span v-if="sizesOf(widget).length > 1" class="ldd-widget__sizes" role="group" :aria-label="$tc('ldd-design.widget.size')">
                        <button
                            v-for="option in sizesOf(widget)"
                            :key="option"
                            type="button"
                            :class="{ 'is--active': option === chosenSize(widget) }"
                            :aria-pressed="option === chosenSize(widget) ? 'true' : 'false'"
                            v-tooltip="$tc('ldd-design.widget.sizes.' + option)"
                            @click="sizes[widget.key] = option"
                        >{{ option.toUpperCase() }}</button>
                    </span>
                    <span v-if="isAdded(widget)" class="ldd-widget-catalog__added">
                        <mt-icon name="regular-checkmark-xs" size="12px" /> {{ $tc('ldd-design.widget.added') }}
                    </span>
                    <mt-button v-else variant="secondary" size="small" @click="add(widget)">
                        <mt-icon name="regular-plus-xs" size="12px" /> {{ $tc('ldd-design.widget.add') }}
                    </mt-button>
                </li>
            </ul>
        </section>
    <template #modal-footer>
        <mt-button variant="primary" @click="close">{{ $tc('ldd-design.widget.done') }}</mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["update:open","add","close"],props:{open:{type:Boolean,required:!1,default:!1},widgets:{type:Array,required:!0},added:{type:Array,required:!1,default:()=>[]},active:{type:Array,required:!1,default:null},areas:{type:Array,required:!1,default:null}},data(){return{term:"",activeArea:"any",sizes:{}}},computed:{available(){return this.widgets.filter(e=>!e.required)},searched(){const e=this.term.trim().toLowerCase().split(/\s+/).filter(Boolean);return e.length?this.available.filter(a=>{const t=[a.label,a.description,this.areaLabel(a)].map(i=>this.text(i).toLowerCase()).join(" ");return e.every(i=>t.includes(i))}):this.available},filtered(){return this.activeArea==="any"?this.searched:this.searched.filter(e=>this.areaKey(e)===this.activeArea)},areaKeys(){return[...new Set(this.available.map(a=>this.areaKey(a)))].sort((a,t)=>this.areaRank(a)-this.areaRank(t))},areaChips(){const e=a=>this.searched.filter(t=>this.areaKey(t)===a).length;return[{key:"any",label:this.$tc("ldd-design.widget.areaAny"),count:this.searched.length},...this.areaKeys.map(a=>({key:a,label:this.areaLabel(this.available.find(t=>this.areaKey(t)===a)),count:e(a)}))]},groups(){return this.areaKeys.map(e=>({key:e,label:this.areaLabel(this.available.find(a=>this.areaKey(a)===e)),items:this.filtered.filter(a=>this.areaKey(a)===e)})).filter(e=>e.items.length)}},watch:{open(e){e&&(this.term="",this.activeArea="any")}},methods:{text(e){return n(this,e)||""},areaKey(e){return e.area||"general"},areaRank(e){var t;if((t=this.areas)!=null&&t.length){const i=this.areas.findIndex(s=>s.key===e);if(i!==-1)return i}const a=r.indexOf(e);return a===-1?r.length:a},areaLabel(e){var i;if(!e)return"";if(e.areaLabel)return this.text(e.areaLabel);const a=this.areaKey(e),t=(i=this.areas)==null?void 0:i.find(s=>s.key===a);return t!=null&&t.label?this.text(t.label):r.includes(a)?this.$tc(`ldd-design.widget.area.${a}`):a},sizesOf(e){const a=Array.isArray(e.sizes)&&e.sizes.length?e.sizes.map(l):[l(e.size)];return d.filter(t=>a.includes(t))},chosenSize(e){return this.sizes[e.key]||l(e.size||this.sizesOf(e)[0])},isAdded(e){return!e.multiple&&(this.active||this.added).includes(e.key)},add(e){this.$emit("add",e.key,this.chosenSize(e))},close(){this.$emit("update:open",!1),this.$emit("close")}}};export{g as default};
