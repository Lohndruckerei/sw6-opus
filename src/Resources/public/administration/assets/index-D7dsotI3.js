const e={template:`
<div class="ldd-empty-state" :class="[\`ldd-empty-state--\${variant}\`, { 'is--compact': compact, 'is--loading': loading }]" role="status">
    <template v-if="loading">
        <mt-loader size="24px" />
        <p class="ldd-empty-state__text">{{ $tc('ldd-design.emptyState.loading') }}</p>
    </template>
    <template v-else>
        <mt-icon v-if="!compact" :name="iconName" size="32px" class="ldd-empty-state__icon" />
        <h4 class="ldd-empty-state__title">{{ heading }}</h4>
        <p v-if="sentence" class="ldd-empty-state__text">{{ sentence }}</p>
        <div v-if="$slots.actions" class="ldd-empty-state__actions"><slot name="actions" /></div>
    </template>
</div>`,props:{variant:{type:String,default:"nothing-to-do",validator:t=>["nothing-to-do","none-yet","filter"].includes(t)},title:{type:String,default:""},text:{type:String,default:""},filter:{type:String,default:""},icon:{type:String,default:""},loading:{type:Boolean,default:!1},compact:{type:Boolean,default:!1}},computed:{iconName(){return this.icon?this.icon:this.variant==="filter"?"regular-search":this.variant==="none-yet"?"regular-inbox":"regular-check-circle"},heading(){return this.title?this.title:this.variant==="filter"?this.$tc("ldd-design.emptyState.filterTitle"):this.$tc("ldd-design.emptyState.title")},sentence(){return this.text?this.text:this.variant==="filter"&&this.filter?this.$tc("ldd-design.emptyState.filterText",0,{filter:this.filter}):""}}};export{e as default};
