import{W as i}from"./ld-opus-CQ5Ya16Q.js";const d={template:`
<nav v-if="targets.length" class="ldd-workplace-jump" :class="{ 'is--inline': inline || targets.length === 1 }" :aria-label="$tc('ldd-design.workplaceJump.label')">
    <template v-if="inline || targets.length === 1">
        <a
            v-for="target in targets"
            :key="target.key"
            class="ldd-workplace-jump__link"
            :href="target.href"
        >
            <mt-icon :name="target.icon" size="14px" />
            <span>{{ $t('ldd-design.workplaceJump.open', { name: target.name }) }}</span>
        </a>
    </template>
    <template v-else>
        <button
            type="button"
            class="ldd-workplace-jump__link ldd-workplace-jump__toggle"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            @click="open = !open"
        >
            <mt-icon name="regular-external-link" size="14px" />
            <span>{{ $tc('ldd-design.workplaceJump.menu') }}</span>
            <mt-icon :name="open ? 'regular-chevron-up-xs' : 'regular-chevron-down-xs'" size="10px" />
        </button>
        <div v-if="open" class="ldd-workplace-jump__menu" role="menu">
            <a
                v-for="target in targets"
                :key="target.key"
                role="menuitem"
                class="ldd-workplace-jump__item"
                :href="target.href"
                @click="open = false"
            >
                <mt-icon :name="target.icon" size="14px" />
                <span>{{ target.name }}</span>
            </a>
        </div>
    </template>
</nav>`,props:{orderId:{type:String,default:null},lineItemId:{type:String,default:null},orderNumber:{type:String,default:null},positionNumber:{type:[String,Number],default:null},exclude:{type:[String,Array],default:null},inline:{type:Boolean,default:!1}},data(){return{open:!1}},computed:{ownModule(){var n,e,r,l;const t=((n=this.$route)==null?void 0:n.matched)||[];for(let o=t.length-1;o>=0;o-=1){const a=(l=(r=(e=t[o])==null?void 0:e.meta)==null?void 0:r.$module)==null?void 0:l.name;if(a)return a}return null},excluded(){const t=Array.isArray(this.exclude)?this.exclude:this.exclude?[this.exclude]:[];return new Set(t)},targets(){const t=Shopware.Module.getModuleRegistry(),n={orderId:this.orderId,lineItemId:this.lineItemId,orderNumber:this.orderNumber,positionNumber:this.positionNumber};return i.filter(e=>t.has(e.module)&&e.module!==this.ownModule&&!this.excluded.has(e.key)).map(e=>({place:e,location:e.target(n)})).filter(({location:e})=>e).map(({place:e,location:r})=>({key:e.key,icon:e.icon,name:this.$tc(`ldd-design.workplaceJump.names.${e.key}`),href:this.$router.resolve(r).href}))}},created(){document.addEventListener("click",this.onDocumentClick),document.addEventListener("keydown",this.onKeydown)},beforeUnmount(){document.removeEventListener("click",this.onDocumentClick),document.removeEventListener("keydown",this.onKeydown)},methods:{onDocumentClick(t){var n;this.open&&((n=this.$el)!=null&&n.contains)&&!this.$el.contains(t.target)&&(this.open=!1)},onKeydown(t){t.key==="Escape"&&(this.open=!1)}}};export{d as default};
