import{w as i}from"./ld-opus-yla52T3j.js";const s={forward:{icon:"regular-long-arrow-right",variant:"primary",reason:!1},back:{icon:"regular-undo",variant:"secondary",reason:!0},move:{icon:"regular-arrows",variant:"secondary",reason:!0},skip:{icon:"regular-forward",variant:"secondary",reason:!0},reroute:{icon:"regular-exchange-s",variant:"secondary",reason:!0},hold:{icon:"regular-pause",variant:"secondary",reason:!1},resume:{icon:"regular-play",variant:"secondary",reason:!1},problem:{icon:"regular-exclamation-triangle",variant:"secondary",reason:!0},specific:{icon:"regular-checkmark",variant:"primary",reason:!1}},o={template:`
<div v-if="visible.length || hasSlot()" class="ldd-station-actions" :class="lddDesignClass" role="toolbar" :aria-label="$tc('ldd-design.stationActions.label')">
    <div class="ldd-station-actions__buttons">
        <mt-button
            v-for="action in visible"
            :key="action.key"
            size="small"
            :variant="action.variant"
            :disabled="isBusy || !!action.disabled"
            v-tooltip="{ message: action.tooltip || '', disabled: !action.tooltip }"
            @click="start(action)"
        >
            <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
            {{ action.text }}
        </mt-button>
        <slot />
    </div>
    <form v-if="pending" class="ldd-station-actions__reason" @submit.prevent="confirm">
        <label>
            <span>{{ $tc('ldd-design.stationActions.reasonLabel', 0, { action: pending.text }) }}</span>
            <textarea v-model="reason" rows="2" required></textarea>
        </label>
        <div class="ldd-station-actions__reason-buttons">
            <mt-button size="small" variant="primary" :disabled="isBusy || !reason.trim()" @click="confirm">{{ pending.text }}</mt-button>
            <mt-button size="small" variant="secondary" @click="cancel">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
        </div>
    </form>
</div>`,inject:{lddWorkspace:{default:null}},mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["action"],props:{actions:{type:Array,required:!1,default:null},station:{type:Object,required:!1,default:null},context:{type:Object,required:!1,default:()=>({})},busy:{type:Boolean,required:!1,default:!1}},data(){return{pending:null,reason:"",loadedActions:[],running:!1}},computed:{isBusy(){return this.busy||this.running},visible(){return this.lddWorkspace&&this.lddWorkspace.canEdit===!1?[]:(this.actions||this.loadedActions).filter(t=>t&&t.key).map(t=>{const e=s[t.key]&&t.key!=="specific";return{...s[t.key]||s.specific,...t,text:t.label||(e?this.$tc(`ldd-design.stationActions.${t.key}`):t.key)}})}},watch:{station(){this.load()},context(){this.load()}},created(){this.load()},methods:{hasSlot(){return!!this.$slots.default&&!(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)},load(){var t,e;if(this.actions||!this.station){this.loadedActions=[];return}(e=(t=i())==null?void 0:t.stationActions)==null||e.call(t,this.station,this.context).then(a=>{this.loadedActions=a})},start(t){if(t.reason){this.pending=t,this.reason="";return}this.run(t,null)},confirm(){if(!this.pending||!this.reason.trim())return;const t=this.pending,e=this.reason.trim();this.cancel(),this.run(t,e)},cancel(){this.pending=null,this.reason=""},run(t,e){this.$emit("action",{key:t.key,reason:e}),typeof t.handler=="function"&&(this.running=!0,Promise.resolve().then(()=>t.handler({...this.context,reason:e})).catch(()=>null).finally(()=>{var a,n;this.running=!1,(n=(a=i())==null?void 0:a.refresh)==null||n.call(a),this.load()}))}}};export{o as default};
