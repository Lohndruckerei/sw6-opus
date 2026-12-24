import{h as t,B as n,j as s}from"./ld-opus-BSD0rCmX.js";const a={template:`
<button
    v-if="allowed && orderId"
    type="button"
    class="ldd-shopware-order-button"
    v-tooltip="$tc('ldd-design.order.shopwareHelp')"
    @click="open"
>
    <mt-icon name="regular-external-link" size="14px" />
    <span>{{ $tc('ldd-design.order.shopware') }}</span>
</button>`,props:{orderId:{type:String,required:!1,default:null},privileges:{type:Array,required:!1,default:()=>t}},computed:{allowed(){return s(this.privileges)}},methods:{open(){var r;const o=this.$router.resolve({name:"sw.order.detail.general",params:{id:this.orderId}}),d=new URL(o.href,window.location.href).href,e=window.open(d,n);(r=e==null?void 0:e.focus)==null||r.call(e)}}};export{a as default};
