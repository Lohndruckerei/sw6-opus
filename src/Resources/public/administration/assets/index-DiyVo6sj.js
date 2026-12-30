import{k as n,l as m}from"./ld-opus-DU73LtXn.js";import{s as u,a as r,m as h}from"./move-DNmJ58JJ.js";const g=8,f={template:`
<div v-if="allowed" class="ldd-move" :class="lddDesignClass" @click.stop @keydown.stop>
    <mt-button
        size="small"
        variant="secondary"
        class="ldd-move__button"
        aria-haspopup="dialog"
        :disabled="disabled || !ids.length"
        :aria-label="label || $tc('ldd-design.move.button')"
        v-tooltip="{ message: tooltip, disabled: !tooltip, showOnDisabledElements: true }"
        @click="openDialog"
    >
        <mt-icon :name="icon || 'regular-arrows'" size="12px" />
        <span class="ldd-move__caption">{{ label || $tc('ldd-design.move.button') }}</span>
    </mt-button>

    <dialog
        v-if="open"
        ref="dialog"
        class="ldd-move__dialog"
        :aria-labelledby="titleId"
        @cancel.prevent="close"
        @click="onBackdrop"
    >
        <div class="ldd-move__panel" tabindex="-1" autofocus>
            <header class="ldd-move__head">
                <div class="ldd-move__heading">
                    <h2 :id="titleId">{{ label || $tc('ldd-design.move.title') }}</h2>
                    <p class="ldd-move__what">
                        {{ what }}<template v-if="sourceName"><template v-if="what"> · </template>{{ $tc('ldd-design.move.now', 0, { station: sourceName }) }}</template>
                    </p>
                </div>
                <button type="button" class="ldd-move__close" :aria-label="$tc('ldd-design.move.close')" :disabled="busy" @click="close">×</button>
            </header>

            <div v-if="showReason" class="ldd-move__reason" role="group" :aria-label="$tc('ldd-design.move.reason')">
                <span class="ldd-move__label">{{ $tc('ldd-design.move.reason') }}</span>
                <div class="ldd-move__reasons">
                    <button
                        v-for="item in reasons"
                        :key="item.id"
                        type="button"
                        class="ldd-move__chip"
                        :class="{ 'is--active': reasonId === item.id }"
                        :aria-pressed="reasonId === item.id ? 'true' : 'false'"
                        @click="reasonId = reasonId === item.id ? null : item.id"
                    >{{ item.label }}</button>
                </div>
                <input
                    v-model="text"
                    type="text"
                    maxlength="1000"
                    class="ldd-move__text"
                    :placeholder="$tc('ldd-design.move.reasonPlaceholder')"
                    :aria-label="$tc('ldd-design.move.reasonPlaceholder')"
                />
            </div>

            <div class="ldd-move__body" :aria-busy="loading || busy ? 'true' : 'false'">
                <ldd-move-note v-if="data && data.moveIn && !results" :move-in="data.moveIn" :client="client" @changed="onNoteChanged" />
                <p v-if="error" class="ldd-move__error" role="alert">{{ error }}</p>

                <div v-if="loading" class="ldd-move__loading" role="status" :aria-label="$tc('ldd-design.emptyState.loading')">
                    <span v-for="line in 4" :key="line"></span>
                </div>

                <template v-else-if="results">
                    <p class="ldd-move__summary" role="status">{{ summary }}</p>
                    <ul class="ldd-move__results">
                        <li v-for="result in results" :key="result.id" :class="result.ok ? 'is--ok' : 'is--err'">
                            <mt-icon :name="result.ok ? 'regular-checkmark' : 'regular-exclamation-triangle'" size="14px" />
                            <span class="ldd-move__result-label">{{ result.label }}</span>
                            <span class="ldd-move__result-text">{{ result.ok ? $tc('ldd-design.move.done') : result.error }}</span>
                        </li>
                    </ul>
                    <div class="ldd-move__results-actions">
                        <mt-button v-if="results.some((result) => result.ok)" size="small" variant="secondary" :disabled="busy" @click="undoFromDialog">
                            {{ $tc('ldd-design.move.undo') }}
                        </mt-button>
                        <mt-button size="small" variant="primary" :disabled="busy" @click="close">{{ $tc('ldd-design.move.close') }}</mt-button>
                    </div>
                </template>

                <p v-else-if="data && !data.movable" class="ldd-move__empty">{{ data.reason?.text || $tc('ldd-design.move.notMovable') }}</p>
                <p v-else-if="data && !targetCount" class="ldd-move__empty">{{ $tc('ldd-design.move.noTargets') }}</p>

                <template v-else-if="data">
                    <h3 class="ldd-move__label ldd-move__where">{{ $tc('ldd-design.move.where') }}</h3>
                    <input
                        v-if="targetCount > searchFrom"
                        v-model="query"
                        type="search"
                        class="ldd-move__search"
                        ref="search"
                        :placeholder="$tc('ldd-design.move.search')"
                        :aria-label="$tc('ldd-design.move.search')"
                        @keydown.enter.prevent="pickOnlyMatch"
                        @keydown.down.prevent="focusTarget(1)"
                    />
                    <p v-if="!rows.length" class="ldd-move__empty">{{ $tc('ldd-design.move.noMatch') }}</p>
                    <template v-for="group in rows" :key="group.key">
                    <button
                        v-if="group.toggle"
                        type="button"
                        class="ldd-move__more"
                        :aria-expanded="expanded ? 'true' : 'false'"
                        @click="expanded = !expanded"
                        @keydown.down.prevent="focusTarget(1, $event)"
                        @keydown.up.prevent="focusTarget(-1, $event)"
                    >
                        <mt-icon :name="expanded ? 'regular-chevron-up' : 'regular-chevron-down'" size="12px" />
                        {{ $tc('ldd-design.move.more', 0, { count: group.toggle }) }}
                    </button>
                    <section v-else class="ldd-move__group">
                        <h3>{{ group.label }}</h3>
                        <ul>
                            <li v-for="target in group.targets" :key="target.stationId">
                                <button
                                    type="button"
                                    class="ldd-move__target"
                                    :class="{ 'is--blocked': !target.enabled, 'is--confirm': confirming === target.stationId }"
                                    :aria-disabled="!target.enabled || busy ? 'true' : null"
                                    @click="pick(target)"
                                    @keydown.down.prevent="focusTarget(1, $event)"
                                    @keydown.up.prevent="focusTarget(-1, $event)"
                                >
                                    <span class="ldd-move__target-main">
                                        <span class="ldd-move__target-name">{{ target.name }}</span>
                                        <span v-if="target.workspaceName && target.workspaceName !== target.name" class="ldd-move__target-ws">{{ target.workspaceName }}</span>
                                    </span>
                                    <span v-if="target.waiting !== null && target.waiting !== undefined" class="ldd-move__waiting">
                                        {{ $tc('ldd-design.move.waiting', target.waiting, { count: target.waiting }) }}
                                    </span>
                                    <span v-if="!target.enabled" class="ldd-move__target-note is--blocked">
                                        <mt-icon name="regular-lock" size="12px" />
                                        {{ target.blocked?.text || $tc('ldd-design.move.blocked') }}
                                    </span>
                                    <span v-else-if="target.warning" class="ldd-move__target-note is--warn">
                                        <mt-icon name="regular-exclamation-triangle" size="12px" />
                                        {{ target.warning.text }}
                                    </span>
                                    <span v-else-if="target.hint" class="ldd-move__target-note">{{ target.hint }}</span>
                                </button>
                                <div v-if="confirming === target.stationId" class="ldd-move__confirm" role="alertdialog" :aria-label="target.warning?.text">
                                                    <mt-button ref="confirmButton" size="small" variant="primary" :disabled="busy" @click="send(target, true)">
                                        {{ $tc(fetch ? 'ldd-design.move.confirmFetch' : 'ldd-design.move.confirm') }}
                                    </mt-button>
                                    <mt-button size="small" variant="secondary" :disabled="busy" @click="confirming = null">{{ $tc('ldd-design.move.cancel') }}</mt-button>
                                </div>
                            </li>
                        </ul>
                    </section>
                    </template>
                </template>
            </div>

        </div>
    </dialog>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["moved","open","close"],props:{positionIds:{type:Array,default:()=>[]},orderIds:{type:Array,default:()=>[]},orderIdType:{type:String,default:"ordo",validator:e=>["ordo","shop"].includes(e)},fromStationId:{type:String,default:null},level:{type:String,default:"position"},workspaceId:{type:String,default:null},labels:{type:Object,default:()=>({})},disabled:{type:Boolean,default:!1},tooltip:{type:String,default:""},label:{type:String,default:""},icon:{type:String,default:""},fetch:{type:Boolean,default:!1},only:{type:String,default:""},client:{type:Object,default:null}},data(){return{open:!1,loading:!1,busy:!1,data:null,error:null,query:"",expanded:!1,reasonId:null,text:"",confirming:null,results:null,targetName:"",toStationId:null,searchFrom:g,titleId:`ldd-move-${Math.random().toString(36).slice(2,8)}`}},computed:{ids(){return this.level==="order"?this.orderIds:this.positionIds},orderBody(){return{[this.orderIdType==="shop"?"orderIds":"ordoOrderIds"]:this.ids,level:"order",...this.fromStationId?{fromStationId:this.fromStationId}:{}}},allowed(){const e=Shopware.Service("acl");return!e||e.can("ld_ordo.move")},what(){if(this.ids.length===1)return this.labels[this.ids[0]]||"";const e=this.level==="order"?"ldd-design.move.orders":"ldd-design.move.positions";return this.$tc(e,this.ids.length,{count:this.ids.length})},sourceName(){var e,t;return((t=(e=this.data)==null?void 0:e.source)==null?void 0:t.stationName)||""},reasons(){var e;return((e=this.data)==null?void 0:e.reasons)||[]},targetCount(){var e;return(((e=this.data)==null?void 0:e.groups)||[]).reduce((t,s)=>t+s.targets.length,0)},groups(){var t;const e=this.query.trim().toLowerCase();return(((t=this.data)==null?void 0:t.groups)||[]).map(s=>({...s,targets:s.targets.filter(a=>!e||`${a.name} ${a.workspaceName||""}`.toLowerCase().includes(e))})).filter(s=>s.targets.length)},rows(){const e=this.groups,t=i=>e.map(d=>({...d,targets:d.targets.filter(c=>!!c.more===i)})).filter(d=>d.targets.length),s=t(!1),a=t(!0);if(this.query.trim()||!s.length||!a.length)return e;const o=(i,d)=>String(i.workspaceName||"").localeCompare(String(d.workspaceName||""),"de"),l=[...s,{key:"ldd-toggle",toggle:a.reduce((i,d)=>i+d.targets.length,0)}];return this.expanded?l.concat(a.map(i=>({...i,key:`more-${i.key}`,targets:[...i.targets].sort(o)}))):l},showReason(){var e;return!this.results&&!this.loading&&!!((e=this.data)!=null&&e.movable)&&this.targetCount>0},summary(){const e=this.results.filter(s=>s.ok).length,t=this.results.length-e;return t?this.$tc("ldd-design.move.partial",0,{ok:e,total:this.results.length,failed:t}):this.$tc("ldd-design.move.movedCount",0,{count:e,target:this.targetName})}},methods:{api(){return this.client||h()},openDialog(){this.open=!0,this.query="",this.expanded=!1,this.reasonId=null,this.text="",this.confirming=null,this.results=null,this.error=null,this.data=null,this.$emit("open"),this.$nextTick(()=>{var e,t;(t=(e=this.$refs.dialog)==null?void 0:e.showModal)==null||t.call(e)}),this.load()},load(){this.loading=!0;const e=this.workspaceId?{workspaceId:this.workspaceId}:{};let t;return this.level==="order"?t=this.api().post("/move-targets",{...this.orderBody,...e}):this.ids.length===1?t=this.api().get(`/position/${this.ids[0]}/move-targets`,{params:e}):t=this.api().post("/move-targets",{positionIds:this.ids,...e}),t.then(s=>{this.data=s}).catch(s=>{this.error=n(s,this.$tc("ldd-design.move.loadFailed"))}).finally(()=>{this.loading=!1,this.$nextTick(()=>{var s,a;(s=window.matchMedia)!=null&&s.call(window,"(pointer: fine)").matches&&((a=this.$refs.search)==null||a.focus())})})},close(){var e,t;this.busy||((t=(e=this.$refs.dialog)==null?void 0:e.close)==null||t.call(e),this.open=!1,this.$emit("close"))},onBackdrop(e){e.target===this.$refs.dialog&&this.close()},pick(e){if(!(!e.enabled||this.busy)){if(e.warning){this.confirming=e.stationId;return}this.send(e,!1)}},pickOnlyMatch(){const e=this.groups.flatMap(t=>t.targets).filter(t=>t.enabled);e.length===1&&this.pick(e[0])},focusTarget(e,t){var o,l;const s=[...((o=this.$refs.dialog)==null?void 0:o.querySelectorAll(".ldd-move__target, .ldd-move__more"))||[]],a=t?s.indexOf(t.currentTarget):-1;(l=s[Math.max(0,Math.min(s.length-1,a+e))])==null||l.focus()},send(e,t){this.busy=!0,this.error=null,this.targetName=e.name,this.toStationId=e.stationId;const s={toStationId:e.stationId,...this.level==="order"?this.orderBody:{positionIds:this.ids},...this.reasonId?{reasonId:this.reasonId}:{},...this.text.trim()?{text:this.text.trim()}:{},...this.workspaceId?{workspaceId:this.workspaceId}:{},...t?{confirmWarnings:!0}:{}};this.api().post("/move",s).then(a=>this.onMoveResult(a)).catch(a=>{if(m(a).code==="LD_ORDO__MOVE_WARNING"){e.warning={code:"warning",text:n(a)},this.confirming=e.stationId;return}this.error=n(a,this.$tc("ldd-design.move.failed"))}).finally(()=>{this.busy=!1})},onMoveResult(e){const t=((e==null?void 0:e.results)||[]).map(o=>{const l=o.positionId||this.orderIdType==="shop"&&o.orderId||o.ordoOrderId;return{...o,id:l,label:this.labels[l]||(this.ids.length===1?this.what:l)}}),s=t.filter(o=>o.ok),a=t.length-s.length;if(s.length&&(r({type:"move",results:t,toStationId:this.toStationId}),this.$emit("moved",{results:t,toStationId:this.toStationId})),a||!t.length){this.results=t,t.length||(this.results=null,this.error=this.$tc("ldd-design.move.failed"));return}this.busy=!1,this.close(),this.showBar(s)},undo(e){const t=this.api();return e.reduce((s,a)=>s.then(()=>t.post(`/move/${a.moveId}/undo`,{})),Promise.resolve()).finally(()=>r({type:"undo",results:e}))},showBar(e){const t=this.$tc("ldd-design.move.undoFailed");u({text:e.length===1?this.$tc("ldd-design.move.movedOne",0,{target:this.targetName}):this.$tc("ldd-design.move.movedCount",0,{count:e.length,target:this.targetName}),undoLabel:this.$tc("ldd-design.move.undo"),undoneText:this.$tc("ldd-design.move.undone"),closeLabel:this.$tc("ldd-design.move.close"),errorText:s=>n(s,t),onUndo:()=>this.undo(e),moveIds:e.map(s=>s.moveId)})},undoFromDialog(){this.busy=!0,this.undo(this.results.filter(e=>e.ok)).then(()=>{this.busy=!1,this.close()}).catch(e=>{this.busy=!1,this.error=n(e,this.$tc("ldd-design.move.undoFailed"))})},onNoteChanged(){this.$emit("moved",{results:[],toStationId:null}),this.close()}}};export{f as default};
