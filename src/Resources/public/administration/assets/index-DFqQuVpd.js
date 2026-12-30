import{k as n}from"./ld-opus-DU73LtXn.js";import{h as s,m as r,a as i}from"./move-DNmJ58JJ.js";const d={template:`
<div v-if="moveIn && !done" class="ldd-move-note" :class="lddDesignClass" role="note" @click.stop @keydown.stop>
    <mt-icon name="regular-long-arrow-right" size="14px" class="ldd-move-note__icon" />
    <span class="ldd-move-note__text">
        <strong>{{ sender }}</strong><template v-if="why">: {{ why }}</template>
    </span>
    <span class="ldd-move-note__actions">
        <button v-if="moveIn.canUndo" type="button" class="ldd-move-note__action" :disabled="busy" @click="act('undo')">
            {{ $tc('ldd-design.move.undo') }}
        </button>
    </span>
    <span v-if="error" class="ldd-move-note__error" role="alert">{{ error }}</span>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["changed"],props:{moveIn:{type:Object,default:null},client:{type:Object,default:null}},data(){return{busy:!1,error:null,done:!1}},computed:{sender(){const e=[this.moveIn.fromWorkspaceName||this.moveIn.fromStationName,this.moveIn.userName].filter(Boolean).join(", ");return this.moveIn.kind==="fetch"&&this.moveIn.userName?this.$tc("ldd-design.move.fromFetched",0,{from:this.moveIn.fromWorkspaceName||this.moveIn.fromStationName,user:this.moveIn.userName}):this.$tc("ldd-design.move.from",0,{from:e})},why(){return[this.moveIn.reason||this.moveIn.reasonLabel,this.moveIn.text].filter(Boolean).join(" – ")}},watch:{"moveIn.moveId"(){this.done=!1,this.error=null}},methods:{act(e){this.busy=!0,this.error=null;const t=s(this.moveIn.moveId);(this.client||r()).post(`/move/${this.moveIn.moveId}/${e}`,{}).then(o=>{this.done=!0,i({type:e,moveId:this.moveIn.moveId,result:o}),this.$emit("changed",{type:e,moveId:this.moveIn.moveId})}).catch(o=>{t(),this.error=n(o,this.$tc("ldd-design.move.failed"))}).finally(()=>{this.busy=!1})}}};export{d as default};
