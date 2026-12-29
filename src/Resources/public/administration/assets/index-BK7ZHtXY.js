import{l as v,k as a}from"./ld-opus-IpYba-sc.js";import{s as p,a as c,m as g}from"./move-YpXk7-Yj.js";const x={template:`
<div class="ldd-tools" :class="[lddDesignClass, { 'is--compact': compact }]" role="group" :aria-label="$tc('ldd-design.tools.label')" @click.stop @keydown.stop>
    <span class="ldd-tools__slot is--next">
        <slot name="next">
            <button type="button" class="ldd-tools__off" aria-disabled="true" :title="noNext" :aria-label="nextLabel + ': ' + noNext" @click="explain('next')" @blur="why = null">
                <mt-icon name="regular-long-arrow-right" size="12px" /><span class="ldd-tools__text">{{ nextLabel }}</span>
                <span v-if="why === 'next'" class="ldd-tools__why" role="status">{{ noNext }}</span>
            </button>
        </slot>
    </span>

    <span class="ldd-tools__slot is--move">
        <ldd-move
            v-if="moveState === 'open'"
            v-bind="move"
            :label="moveText"
            :icon="moveIcon"
            :fetch="moveButton?.mode === 'fetch'"
            :disabled="busy || running || !!move.disabled"
            @moved="$emit('moved', $event)"
        />
        <button v-else type="button" class="ldd-tools__off" aria-disabled="true" :title="moveReason" :aria-label="moveText + ': ' + moveReason" @click="explain('move')" @blur="why = null">
            <mt-icon name="regular-arrows" size="12px" /><span class="ldd-tools__text">{{ moveText }}</span>
            <span v-if="why === 'move'" class="ldd-tools__why" role="status">{{ moveReason }}</span>
        </button>
    </span>

    <span class="ldd-tools__slot is--return">
        <mt-button
            v-if="returnState === 'direct'"
            size="small"
            variant="secondary"
            class="ldd-tools__return"
            :disabled="busy || running"
            :aria-label="returnText"
            v-tooltip="{ message: returnTarget || returnText }"
            @click="giveBack(false)"
        >
            <mt-icon name="regular-undo" size="12px" /><span class="ldd-tools__text">{{ returnText }}</span>
        </mt-button>
        <ldd-move
            v-else-if="returnState === 'pick'"
            v-bind="move"
            only="back"
            :label="returnText"
            icon="regular-undo"
            :disabled="busy || running || !!move.disabled"
            @moved="$emit('moved', $event)"
        />
        <button v-else type="button" class="ldd-tools__off" aria-disabled="true" :title="returnReason" :aria-label="returnText + ': ' + returnReason" @click="explain('return')" @blur="why = null">
            <mt-icon name="regular-undo" size="12px" /><span class="ldd-tools__text">{{ returnText }}</span>
            <span v-if="why === 'return'" class="ldd-tools__why" role="status">{{ returnReason }}</span>
        </button>
    </span>

    <span v-if="warning" class="ldd-tools__confirm" role="alertdialog" :aria-label="warning">
        <span>{{ warning }}</span>
        <mt-button size="small" variant="primary" :disabled="running" @click="giveBack(true)">{{ $tc('ldd-design.tools.returnAnyway') }}</mt-button>
        <mt-button size="small" variant="secondary" :disabled="running" @click="warning = null">{{ $tc('ldd-design.move.cancel') }}</mt-button>
    </span>
    <span v-if="error" class="ldd-tools__error" role="alert">{{ error }}</span>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["moved"],props:{move:{type:Object,default:null},moveButton:{type:Object,default:null},returnButton:{type:Object,default:null},moveIn:{type:Object,default:null},compact:{type:Boolean,default:!1},busy:{type:Boolean,default:!1}},data(){return{running:!1,warning:null,error:null,why:null}},computed:{allowed(){const t=Shopware.Service("acl");return!t||t.can("ld_ordo.move")},canOpen(){var t,e;return!!this.move&&this.allowed&&(this.level==="order"?!!((t=this.move.orderIds)!=null&&t.length):!!((e=this.move.positionIds)!=null&&e.length))},level(){var t;return((t=this.move)==null?void 0:t.level)||"position"},nextLabel(){return this.$tc("ldd-design.tools.next")},noNext(){return this.$tc("ldd-design.tools.noNext")},moveState(){var e;const t=(e=this.moveButton)==null?void 0:e.mode;return this.canOpen&&t!=="none"?"open":"off"},moveText(){var t,e;return((t=this.moveButton)==null?void 0:t.text)||this.$tc(`ldd-design.move.${((e=this.moveButton)==null?void 0:e.mode)==="fetch"?"fetch":"button"}`)},moveIcon(){var t;return((t=this.moveButton)==null?void 0:t.mode)==="fetch"?"regular-long-arrow-left":""},moveReason(){var t;return((t=this.moveButton)==null?void 0:t.reason)||this.$tc(`ldd-design.tools.${this.allowed?"noMove":"noRight"}`)},positionId(){var t,e,s;return((t=this.returnButton)==null?void 0:t.positionId)||(((s=(e=this.move)==null?void 0:e.positionIds)==null?void 0:s.length)===1?this.move.positionIds[0]:null)},returnState(){var t,e;return this.returnButton?this.returnButton.enabled&&this.positionId?"direct":"off":(t=this.moveIn)!=null&&t.canReturn?"direct":this.canOpen&&!["fetch","none"].includes((e=this.moveButton)==null?void 0:e.mode)?"pick":"off"},returnText(){var t;return((t=this.returnButton)==null?void 0:t.text)||this.$tc("ldd-design.tools.return")},returnTarget(){var e,s;const t=this.returnButton?this.returnButton.target:{stationName:(e=this.moveIn)==null?void 0:e.fromStationName,workspaceName:(s=this.moveIn)==null?void 0:s.fromWorkspaceName};return[t==null?void 0:t.stationName,t==null?void 0:t.workspaceName].filter((n,l,i)=>n&&i.indexOf(n)===l).join(" · ")},returnReason(){var t;return((t=this.returnButton)==null?void 0:t.reason)||this.$tc(`ldd-design.tools.${this.allowed?"noReturn":"noRight"}`)}},watch:{returnButton(){this.warning=null,this.error=null}},methods:{explain(t){this.why=this.why===t?null:t},api(){var t;return((t=this.move)==null?void 0:t.client)||g()},giveBack(t){if(this.running)return;this.running=!0,this.error=null;const e=this.positionId,s=this.returnButton?`/position/${e}/return`:`/move/${this.moveIn.moveId}/return`;this.api().post(s,t?{confirm:!0}:{}).then(n=>this.onReturned(n,e)).catch(n=>{if(!t&&v(n).code==="LD_ORDO__MOVE_WARNING"){this.warning=a(n);return}this.warning=null,this.error=a(n,this.$tc("ldd-design.move.failed"))}).finally(()=>{this.running=!1})},onReturned(t,e){var d,u;this.warning=null;const s=((u=(d=this.returnButton)==null?void 0:d.target)==null?void 0:u.stationId)||null,n=((t==null?void 0:t.results)||[]).map(o=>{var r,m;return{...o,id:o.positionId||e,label:((m=(r=this.move)==null?void 0:r.labels)==null?void 0:m[o.positionId||e])||""}}),l=n.filter(o=>o.ok);if(n.length&&!l.length){this.error=n[0].error||this.$tc("ldd-design.move.failed");return}const i=this.api(),h=this.$tc("ldd-design.move.undoFailed");l.length&&p({text:this.$tc("ldd-design.tools.returned",0,{target:this.returnTarget}),undoLabel:this.$tc("ldd-design.move.undo"),undoneText:this.$tc("ldd-design.move.undone"),closeLabel:this.$tc("ldd-design.move.close"),errorText:o=>a(o,h),onUndo:()=>l.reduce((o,r)=>o.then(()=>i.post(`/move/${r.moveId}/undo`,{})),Promise.resolve()).finally(()=>c({type:"undo",results:l})),moveIds:l.map(o=>o.moveId)}),c({type:"return",results:n,toStationId:s}),this.$emit("moved",{results:n,toStationId:s})}}};export{x as default};
