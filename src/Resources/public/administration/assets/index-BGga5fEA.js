import{a as n,w as d,d as o,e as m}from"./widget-4zIb5M_j.js";import{w as r}from"./ld-opus-BX_oq3y_.js";import"./format-CI0EC6MI.js";const g={template:`
<sw-modal
    class="ldd-widget-settings"
    :class="lddDesignClass"
    :title="$t('ldd-design.widget.settingsOf', { name: title })"
    variant="small"
    @modal-close="$emit('close')"
>
    <template v-for="field in fields" :key="field.name">
        <mt-switch
            v-if="field.type === 'bool' || field.type === 'mine'"
            v-model="values[field.name]"
            :label="field.label"
        />
        <mt-textarea
            v-else-if="field.type === 'text'"
            v-model="values[field.name]"
            :label="field.label"
        />
        <mt-select
            v-else
            v-model="values[field.name]"
            :label="field.label"
            :options="field.options"
        />
    </template>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('ldd-design.reasonModal.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" @click="save">{{ $tc('ldd-design.widget.save') }}</mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["save","close"],props:{widget:{type:Object,required:!0},item:{type:Object,required:!1,default:null},stations:{type:Array,required:!1,default:null}},data(){const t={},l=m(this.widget,this.item);return n(this.widget).forEach(e=>{const s=l[e.name],a=["bool","mine"].includes(e.type)?!1:["station","text"].includes(e.type)?"":null,i=s!==void 0?s:e.default??a;t[e.name]=e.type==="station"&&i===null?"":i}),{values:t}},computed:{title(){return d(this,this.widget.label)||this.widget.key},stationOptions(){var e,s;if(this.stations)return this.stations;const t=new Set,l=[];return(((s=(e=r())==null?void 0:e.lastStationNav)==null?void 0:s.workspaces)||[]).forEach(a=>(a.stations||[]).forEach(i=>{t.has(i.id)||(t.add(i.id),l.push({value:i.id,label:i.label||i.name}))})),l},fields(){return n(this.widget).map(t=>{const l=d(this,t.label)||this.$tc(`ldd-design.widget.setting.${t.type}`);let e=(t.options||[]).map(s=>({value:s.value,label:d(this,s.label)}));return t.type==="period"&&!e.length&&(e=o.map(s=>({value:s,label:this.$tc(`ldd-design.widget.period.${s}`)}))),t.type==="station"&&!e.length&&(e=[{value:"",label:this.$tc("ldd-design.widget.allStations")},...this.stationOptions]),{...t,label:l,options:e}})}},methods:{save(){const t={};Object.entries(this.values).forEach(([l,e])=>{t[l]=e===""?null:e}),this.$emit("save",{id:(this.item||this.widget).id,settings:t})}}};export{g as default};
