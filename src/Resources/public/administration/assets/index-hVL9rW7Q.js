import{W as o}from"./ld-opus-CJNKfhEF.js";const l={template:`
<nav v-if="targets.length" class="lu-workplace-jump" :aria-label="$tc('lu-design.workplaceJump.label')">
    <a
        v-for="target in targets"
        :key="target.key"
        class="lu-workplace-jump__link"
        :href="target.href"
    >
        <mt-icon :name="target.icon" size="14px" />
        <span>{{ $t('lu-design.workplaceJump.open', { name: target.name }) }}</span>
    </a>
</nav>`,props:{orderId:{type:String,default:null},lineItemId:{type:String,default:null},orderNumber:{type:String,default:null},positionNumber:{type:[String,Number],default:null}},computed:{targets(){const t=Shopware.Module.getModuleRegistry(),r={orderId:this.orderId,lineItemId:this.lineItemId,orderNumber:this.orderNumber,positionNumber:this.positionNumber};return o.filter(e=>e.prefix!=="lu"&&t.has(e.module)).map(e=>({place:e,location:e.target(r)})).filter(({location:e})=>e).map(({place:e,location:n})=>({key:e.key,icon:e.icon,name:this.$tc(`lu-design.workplaceJump.names.${e.key}`),href:this.$router.resolve(n).href}))}}};export{l as default};
