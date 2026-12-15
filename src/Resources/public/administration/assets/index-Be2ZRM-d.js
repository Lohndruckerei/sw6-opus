const e={template:`
<div class="ldd-sections" :class="lddDesignClass" role="group" :aria-label="title || $tc('ldd-design.section.heading')">
    <h3 v-if="!plain" class="ldd-sections__heading">{{ title || $tc('ldd-design.section.heading') }}</h3>
    <slot />
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],props:{title:{type:String,default:""},plain:{type:Boolean,default:!1}}};export{e as default};
