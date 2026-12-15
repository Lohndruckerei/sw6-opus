const l={template:`
<sw-page class="ldd-page" :class="lddDesignClass" :show-smart-bar="true">
    <template v-if="$slots['search-bar']" #search-bar>
        <slot name="search-bar" />
    </template>

    <template v-if="$slots['smart-bar-back']" #smart-bar-back>
        <slot name="smart-bar-back" />
    </template>

    <template #smart-bar-header>
        <h2>
            {{ title }}
            <span v-if="amount !== null && amount !== undefined" class="sw-page__smart-bar-amount">({{ amount }})</span>
        </h2>
    </template>

    <template #smart-bar-actions>
        <ldd-design-switch v-if="designSwitch" />
        <slot name="actions" />
    </template>

    <template v-if="$slots.side" #sidebar>
        <slot name="side" />
    </template>

    <template #content>
        <div class="ldd-page__content" :class="lddDesignClass">
            <ldd-tabs
                v-if="tabs.length"
                :items="tabItems"
                :active="active"
                :aria-label="tabsLabel || title"
                @select="go"
            />

            <slot />
        </div>
    </template>
</sw-page>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["select"],props:{title:{type:String,required:!0},amount:{type:Number,default:null},tabs:{type:Array,default:()=>[]},active:{type:String,default:null},tabsLabel:{type:String,default:""},designSwitch:{type:Boolean,default:!0}},computed:{tabItems(){return this.tabs.map(({route:e,to:a,...t})=>t)}},methods:{go(e){const a=typeof e=="string"?e:e==null?void 0:e.name,t=this.tabs.find(s=>s.name===a);if(!(!t||a===this.active)){if(t.to||t.route){this.$router.push(t.to||{name:t.route});return}this.$emit("select",a)}}}};export{l as default};
