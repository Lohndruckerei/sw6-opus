import{w as d,A as p,d as m}from"./ld-opus-7PrVPL0E.js";const u={forward:{icon:"regular-long-arrow-right",variant:"primary",reason:!1},back:{icon:"regular-undo",variant:"secondary",reason:!0},move:{icon:"regular-arrows",variant:"secondary",reason:!0},skip:{icon:"regular-forward",variant:"secondary",reason:!0},reroute:{icon:"regular-exchange-s",variant:"secondary",reason:!0},hold:{icon:"regular-pause",variant:"secondary",reason:!1},resume:{icon:"regular-play",variant:"secondary",reason:!1},problem:{icon:"regular-exclamation-triangle",variant:"secondary",reason:!0},followup:{icon:"regular-calendar",variant:"secondary",reason:!1},contact:{icon:"regular-envelope",variant:"secondary",reason:!1},specific:{icon:"regular-checkmark",variant:"primary",reason:!1}},f=["back","move","reroute"],h=()=>{const t=new Date,n=i=>String(i).padStart(2,"0");return`${t.getFullYear()}-${n(t.getMonth()+1)}-${n(t.getDate())}`},b={template:`
<div v-if="ordered.length || showBox || hasSlot()" class="ldd-station-actions" :class="[lddDesignClass, { 'is--compact': compact }]" role="toolbar" :aria-label="$tc('ldd-design.stationActions.label')">
    <div class="ldd-station-actions__buttons">
        <ldd-position-tools
            v-if="showBox"
            :compact="compact"
            :move="move"
            :move-button="moveButton"
            :return-button="returnButton"
            :move-in="moveIn"
            :busy="isBusy"
            @moved="onMoved"
        >
            <template v-if="mainAction" #next>
                <ldd-next-step
                    v-if="mainAction.next"
                    ref="nextStep"
                    :next="mainAction.next"
                    :targets="mainAction.targets || []"
                    :checks="mainAction.checks || []"
                    :substeps="mainAction.substeps || []"
                    :requires-substeps="!!mainAction.requiresSubsteps"
                    :reason-required="!!mainAction.reasonRequired"
                    :text="mainAction.text || ''"
                    :compact="compact"
                    truncate
                    :busy="isBusy"
                    :disabled="!!mainAction.disabled"
                    :error="nextError"
                    @substep="onSubstep(mainAction, $event)"
                    @next="onNext(mainAction, $event)"
                />
                <mt-button
                    v-else
                    size="small"
                    variant="primary"
                    class="is--main"
                    :disabled="isBusy || !!mainAction.disabled"
                    v-tooltip="{ message: tooltipOf(mainAction), disabled: !tooltipOf(mainAction), showOnDisabledElements: true }"
                    @click="start(mainAction)"
                >
                    <mt-icon v-if="mainAction.icon" :name="mainAction.icon" size="12px" />
                    {{ mainAction.text }}
                </mt-button>
            </template>
        </ldd-position-tools>
        <template v-for="action in beside" :key="action.key">
            <ldd-contact
                v-if="action.key === 'contact'"
                class="ldd-station-actions__contact"
                v-bind="action.contact || {}"
                :compact="compact"
                @contact="onContact(action, $event)"
            />
            <ldd-next-step
                v-else-if="action.isMain && action.next"
                ref="nextStep"
                :next="action.next"
                :targets="action.targets || []"
                :checks="action.checks || []"
                :substeps="action.substeps || []"
                :requires-substeps="!!action.requiresSubsteps"
                :reason-required="!!action.reasonRequired"
                :text="action.text || ''"
                :compact="compact"
                :busy="isBusy"
                :disabled="!!action.disabled"
                :error="nextError"
                @substep="onSubstep(action, $event)"
                @next="onNext(action, $event)"
            />
            <mt-button
                v-else
                size="small"
                :variant="action.isMain ? 'primary' : action.variant"
                :class="{ 'is--main': action.isMain, 'is--icon': compact && !action.isMain }"
                :disabled="isBusy || !!action.disabled"
                :aria-label="compact && !action.isMain ? action.text : null"
                v-tooltip="{ message: tooltipOf(action), disabled: !tooltipOf(action), showOnDisabledElements: true }"
                @click="start(action)"
            >
                <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
                <template v-if="!compact || action.isMain">{{ action.text }}</template>
            </mt-button>
        </template>
        <slot name="contact" />
        <div v-if="rare.length" class="ldd-station-actions__more">
            <mt-button
                size="small"
                variant="secondary"
                class="is--icon"
                aria-haspopup="menu"
                :aria-expanded="moreOpen ? 'true' : 'false'"
                :aria-label="$tc('ldd-design.stationActions.more')"
                :disabled="isBusy"
                v-tooltip="$tc('ldd-design.stationActions.more')"
                @click="moreOpen = !moreOpen"
            >
                <mt-icon name="regular-ellipsis-h" size="12px" />
            </mt-button>
            <div v-if="moreOpen" class="ldd-station-actions__menu" role="menu">
                <template v-for="action in rare" :key="action.key">
                    <ldd-contact
                        v-if="action.key === 'contact'"
                        class="ldd-station-actions__contact"
                        v-bind="action.contact || {}"
                        @contact="onContact(action, $event)"
                    />
                    <button
                        v-else
                        type="button"
                        role="menuitem"
                        class="ldd-station-actions__menu-item"
                        :disabled="!!action.disabled"
                        :title="action.tooltip || null"
                        @click="moreOpen = false; start(action)"
                    >
                        <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
                        {{ action.text }}
                    </button>
                </template>
            </div>
        </div>
        <!-- ohne „…“ bleibt sein Platz frei, sonst verrutscht der Kasten gegenüber anderen Zeilen -->
        <div v-if="showBox && !rare.length" class="ldd-station-actions__more is--empty" aria-hidden="true">
            <mt-button size="small" variant="secondary" class="is--icon" disabled tabindex="-1"><mt-icon name="regular-ellipsis-h" size="12px" /></mt-button>
        </div>
        <slot />
    </div>
    <form v-if="pending && !useDialog" class="ldd-station-actions__reason" @submit.prevent="confirm">
        <label>
            <span>{{ $tc('ldd-design.stationActions.reasonLabel', 0, { action: pending.text }) }}</span>
            <textarea v-model="reason" rows="2" required></textarea>
        </label>
        <div class="ldd-station-actions__reason-buttons">
            <mt-button size="small" variant="primary" :disabled="isBusy || !reason.trim()" @click="confirm">{{ pending.text }}</mt-button>
            <mt-button size="small" variant="secondary" @click="cancel">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
        </div>
    </form>
    <ldd-reason-modal
        v-if="pending && useDialog"
        :title="pending.text"
        :confirm-label="pending.text"
        :variant="pending.key === 'problem' ? 'critical' : 'primary'"
        :busy="isBusy"
        @confirm="({ reason: text }) => { reason = text; confirm(); }"
        @close="cancel"
    />
    <sw-modal
        v-if="followup"
        class="ldd-station-actions__followup"
        :class="lddDesignClass"
        :title="followup.text"
        variant="small"
        @modal-close="followup = null"
    >
        <label class="ldd-station-actions__field">
            <span>{{ $tc('ldd-design.stationActions.followupDate') }}</span>
            <input v-model="followupDate" type="date" :min="minDate" required />
        </label>
        <mt-textarea
            v-model="followupNote"
            :label="$tc('ldd-design.stationActions.followupNote')"
            :help-text="$tc('ldd-design.stationActions.followupHelp')"
            :maxlength="1000"
            required
        />
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="followup = null">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="isBusy || !followupDate || !followupNote.trim()" @click="confirmFollowup">
                {{ followup.text }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,inject:{lddWorkspace:{default:null}},mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["action","moved"],props:{move:{type:Object,required:!1,default:null},moveButton:{type:Object,required:!1,default:null},returnButton:{type:Object,required:!1,default:null},moveIn:{type:Object,required:!1,default:null},actions:{type:Array,required:!1,default:null},station:{type:Object,required:!1,default:null},context:{type:Object,required:!1,default:()=>({})},busy:{type:Boolean,required:!1,default:!1},compact:{type:Boolean,required:!1,default:!1},reasonDialog:{type:Boolean,required:!1,default:!1}},data(){return{pending:null,reason:"",loadedActions:[],running:!1,moreOpen:!1,followup:null,followupDate:"",followupNote:"",nextError:null}},computed:{isBusy(){return this.busy||this.running},useDialog(){return this.compact||this.reasonDialog},minDate(){return h()},readOnly(){return!!this.lddWorkspace&&this.lddWorkspace.canEdit===!1},showMove(){const t=Shopware.Service("acl");return!!this.move&&!this.readOnly&&(!t||t.can("ld_ordo.move"))},showBox(){return!this.readOnly&&(this.showMove||!!(this.moveButton||this.returnButton||this.moveIn))},ordered(){const t=(this.actions||this.loadedActions).filter(e=>e&&e.key).filter(e=>!this.readOnly||e.key==="contact").filter(e=>!this.showBox||!f.includes(e.key)).filter(e=>!this.showBox||e.key!=="return"),n=t.find(e=>e.main)||t.find(e=>e.key==="forward")||t.find(e=>e.key==="specific"),i=e=>{if(e===n)return-1;const s=m.indexOf(e.key);return s===-1?m.indexOf("contact")+.5:s};return t.map((e,s)=>({action:e,position:s})).sort((e,s)=>i(e.action)-i(s.action)||e.position-s.position).map(({action:e})=>{const s=u[e.key]&&e.key!=="specific",o=u[e.key]||u.specific;return{...o,...e,isMain:e===n,variant:e===n?"primary":e.variant||(s?o.variant:"secondary"),text:e.label||(s?this.$tc(`ldd-design.stationActions.${e.key}`):e.key)}})},shown(){return this.ordered.filter(t=>!this.inMenu(t))},rare(){return this.ordered.filter(t=>this.inMenu(t))},mainAction(){return this.ordered.find(t=>t.isMain)||null},beside(){return this.showBox?this.shown.filter(t=>!t.isMain):this.shown},visible(){return this.ordered}},watch:{station(){this.load()},context(){this.load()}},created(){this.load(),document.addEventListener("click",this.onDocumentClick)},beforeUnmount(){document.removeEventListener("click",this.onDocumentClick)},methods:{hasSlot(){return!!this.$slots.contact||!!this.$slots.default&&!this.readOnly},inMenu(t){return this.showBox?!t.isMain&&!t.keep:this.compact&&p.includes(t.key)},onMoved(t){this.$emit("moved",t),this.load()},tooltipOf(t){return t.tooltip?t.tooltip:this.compact&&!t.isMain?t.text:""},load(){var t,n;if(this.actions||!this.station){this.loadedActions=[];return}(n=(t=d())==null?void 0:t.stationActions)==null||n.call(t,this.station,this.context).then(i=>{this.loadedActions=i||[]})},start(t){if(t.key==="followup"){this.followup=t,this.followupDate=t.date||"",this.followupNote="";return}if(t.reason){this.pending=t,this.reason="";return}this.run(t,null)},confirm(){if(!this.pending||!this.reason.trim())return;const t=this.pending,n=this.reason.trim();this.cancel(),this.run(t,n)},confirmFollowup(){if(!this.followup||!this.followupDate||!this.followupNote.trim())return;const t=this.followup,n=this.followupDate,i=this.followupNote.trim();this.followup=null,this.run(t,i,{date:n})},cancel(){this.pending=null,this.reason=""},onContact(t,n){this.$emit("action",{key:"contact",reason:null,contact:n}),typeof t.handler=="function"&&Promise.resolve().then(()=>t.handler({...this.context,contact:n})).catch(()=>null)},onNext(t,{target:n,reason:i,checks:e}){this.nextError=null;const s=()=>{var o,a,r,l,c;return((r=(a=(o=this.$refs.nextStep)==null?void 0:o[0])==null?void 0:a.closeDialog)==null?void 0:r.call(a))??((c=(l=this.$refs.nextStep)==null?void 0:l.closeDialog)==null?void 0:c.call(l))};if(this.$emit("action",{key:t.key,reason:i||null,target:n,checks:e}),typeof t.handler!="function"){s();return}this.running=!0,Promise.resolve().then(()=>t.handler({...this.context,reason:i||null,target:n,checks:e})).then(s).catch(o=>{var a,r,l,c;this.nextError=((c=(l=(r=(a=o==null?void 0:o.response)==null?void 0:a.data)==null?void 0:r.errors)==null?void 0:l[0])==null?void 0:c.detail)||(o==null?void 0:o.message)||this.$tc("ldd-design.nextStep.failed")}).finally(()=>{var o,a;this.running=!1,(a=(o=d())==null?void 0:o.refresh)==null||a.call(o),this.load()})},onSubstep(t,n){const i=(t.substeps||[]).find(e=>e.key===n);this.$emit("action",{key:`substep:${n}`,reason:null}),typeof(i==null?void 0:i.handler)=="function"&&Promise.resolve().then(()=>i.handler({...this.context})).catch(()=>null).finally(()=>this.load())},run(t,n,i={}){this.$emit("action",{key:t.key,reason:n,...i}),typeof t.handler=="function"&&(this.running=!0,Promise.resolve().then(()=>t.handler({...this.context,reason:n,...i})).catch(()=>null).finally(()=>{var e,s;this.running=!1,(s=(e=d())==null?void 0:e.refresh)==null||s.call(e),this.load()}))},onDocumentClick(t){var n,i;this.moreOpen&&((n=this.$el)!=null&&n.querySelector)&&!((i=this.$el.querySelector(".ldd-station-actions__more"))!=null&&i.contains(t.target))&&(this.moreOpen=!1)}}};export{b as default};
