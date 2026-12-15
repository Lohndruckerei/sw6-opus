import{f as n}from"./ld-opus-BXQH1T_5.js";import{h as s}from"./help-CEap9YvL.js";const d={template:`
<section class="ldd-section" :class="[lddDesignClass, 'is--' + (state || 'default'), { 'is--open': isOpen }]">
    <div class="ldd-section__head-row">
    <button
        type="button"
        class="ldd-section__head"
        :aria-expanded="isOpen ? 'true' : 'false'"
        :aria-controls="bodyId"
        @click="toggle"
    >
        <mt-icon :name="isOpen ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" class="ldd-section__arrow" />
        <mt-icon :name="iconName" size="14px" class="ldd-section__icon" />
        <span class="ldd-section__title">{{ titleText }}</span>
        <b v-if="count !== null && count !== undefined" class="ldd-section__count">{{ count }}</b>
        <span v-if="summary && !isOpen" class="ldd-section__summary">{{ summary }}</span>
    </button>
    <span v-if="$slots.actions" class="ldd-section__actions"><slot name="actions" /></span>
    </div>
    <div v-if="rendered" v-show="isOpen" :id="bodyId" class="ldd-section__body">
        <slot />
    </div>
</section>`,mixins:[Shopware.Mixin.getByName("ldd-design"),s],emits:["toggle"],props:{kind:{type:String,default:null},title:{type:String,default:""},icon:{type:String,default:""},name:{type:String,default:""},count:{type:[Number,String],default:null},summary:{type:String,default:""},state:{type:String,default:null},defaultOpen:{type:Boolean,default:!1},lazy:{type:Boolean,default:!0}},data(){const t=this.readStored();return{open:t===null?this.defaultOpen:t,rendered:!this.lazy||(t===null?this.defaultOpen:t),bodyId:`ldd-section-${Math.random().toString(36).slice(2,8)}`}},computed:{meta(){return n.find(t=>t.kind===this.kind)||null},titleText(){return this.title||(this.meta?this.$tc(`ldd-design.section.kinds.${this.meta.kind}`):"")},iconName(){var t;return this.icon||((t=this.meta)==null?void 0:t.icon)||"regular-info-circle"},isOpen(){return this.open||this.kind==="help"&&this.lddHelpMode},storageKey(){const t=this.kind||this.title;return this.name&&t?`ldd.section.${this.name}.${t}`:null}},watch:{isOpen(t){t&&(this.rendered=!0)}},methods:{readStored(){try{const t=this.kind||this.title,e=this.name&&t?window.localStorage.getItem(`ldd.section.${this.name}.${t}`):null;return e===null?null:e==="open"}catch{return null}},toggle(){if(this.open=!this.isOpen,this.rendered=!0,this.$emit("toggle",this.open),!!this.storageKey)try{window.localStorage.setItem(this.storageKey,this.open?"open":"closed")}catch{}}}};export{d as default};
