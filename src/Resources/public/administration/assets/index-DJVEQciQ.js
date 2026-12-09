import{W as o}from"./ld-opus-CJNKfhEF.js";const d={template:`
<a
    v-if="href"
    class="lu-order-link"
    :href="href"
    :title="title"
    @click.stop
>{{ label }}</a>
<span v-else class="lu-order-link">{{ label }}</span>`,props:{order:{type:Object,required:!0},lineItemId:{type:String,default:null}},computed:{label(){return this.$tc("ld-opus.job.order",0,{number:this.order.orderNumber})},ordoLocation(){const r=o.find(e=>e.key==="ordo");return!r||!this.order.id||!Shopware.Module.getModuleRegistry().has(r.module)?null:r.target({orderId:this.order.id,lineItemId:this.lineItemId})},ordo(){return!!this.ordoLocation},href(){return this.ordoLocation?this.$router.resolve(this.ordoLocation).href:this.order.adminUrl||null},title(){return this.$tc(this.ordo?"ld-opus.job.orderInOrdo":"ld-opus.job.orderInShopware")}}};export{d as default};
