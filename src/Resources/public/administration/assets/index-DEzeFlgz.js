const a={addStation:["stationId","note"],removeStation:["stationId"],replaceStation:["stationId","withStationId","note"],setNote:["stationId","note"],setPriority:["value"],addProcess:["processId","note"],removeProcess:["processId"],setSetting:["processId","settingKey","value"],setSettingFromOrder:["processId","settingKey","source","map"],preferStation:["stationId"],excludeStation:["stationId"]},i=["addProcess","removeProcess","setSetting","setSettingFromOrder","preferStation","excludeStation"],n=["setSetting","setSettingFromOrder"],p=["addStation","removeStation","replaceStation","setNote","setPriority"],r={template:`
<div class="lu-action">
    <span class="lu-action__pos">{{ index + 1 }}</span>
    <div class="lu-action__fields">
        <mt-select v-model="action.type" :label="$tc('ld-opus.setup.act.type')" :help-text="$tc('ld-opus.setup.act.typeHelp')"
            :options="typeOptions" :error="err('/type')" :disabled="disabled" @update:model-value="cleanup" />
        <mt-select v-if="has('processId')" v-model="action.processId" :label="$tc('ld-opus.setup.act.process')"
            :help-text="$tc(isSettingAction ? 'ld-opus.setup.act.processSettingHelp' : 'ld-opus.setup.act.processHelp')"
            :options="processOptions" :error="err('/processId')" :disabled="disabled" />
        <mt-select v-if="has('stationId')" v-model="action.stationId"
            :label="$tc(action.type === 'replaceStation' ? 'ld-opus.setup.act.replaceStation' : 'ld-opus.setup.act.station')"
            :help-text="$tc(stationHelp)" :options="stationOptions" :error="err('/stationId')" :disabled="disabled" />
        <mt-select v-if="has('withStationId')" v-model="action.withStationId" :label="$tc('ld-opus.setup.act.withStation')"
            :help-text="$tc('ld-opus.setup.act.withStationHelp')" :options="stationOptions" :error="err('/withStationId')" :disabled="disabled" />
        <mt-select v-if="has('settingKey')" v-model="action.settingKey" :label="$tc('ld-opus.setup.act.setting')"
            :help-text="$tc('ld-opus.setup.act.settingHelp')" :options="settingOptions" :error="err('/settingKey')" :disabled="disabled"
            @update:model-value="onSettingKey" />
        <lu-setting-value v-if="action.type === 'setSetting' && settingType" v-model="action.value" :setting-type="settingType"
            :label="$tc('ld-opus.setup.act.settingValue')" :help-text="settingType.helpText || $tc('ld-opus.setup.act.settingValueHelp')"
            :error="err('/value')" :disabled="disabled" />
        <template v-if="action.type === 'setSettingFromOrder'">
            <mt-select :model-value="sourceType" :label="$tc('ld-opus.setup.act.sourceType')" :help-text="$tc('ld-opus.setup.act.sourceTypeHelp')"
                :options="sourceTypeOptions" :error="err('/source/type') || err('/source')" :disabled="disabled" @update:model-value="setSourceType" />
            <mt-select v-if="sourceType === 'option'" :model-value="action.source.group || ''" :label="$tc('ld-opus.setup.act.sourceGroup')"
                :help-text="$tc('ld-opus.setup.act.sourceGroupHelp')" :options="groupOptions" :error="err('/source/group')" :disabled="disabled"
                @update:model-value="setGroup" />
            <p v-if="settingType" class="ldd-muted lu-action__hint">{{ $tc('ld-opus.setup.act.fromOrderKinds.' + settingType.kind) }}</p>
            <p v-if="settingType && settingType.repeat" class="ldd-muted lu-action__hint">
                <mt-icon name="regular-repeat" size="12px" /> {{ $tc('ld-opus.setup.act.fromOrderRepeat') }}
            </p>
            <lu-order-map v-if="settingType && sourceReady" class="lu-action__map" :action="action" :setting-type="settingType"
                :vocabulary="vocabulary" :errors="errors" :path="path" :disabled="disabled" />
        </template>
        <mt-text-field v-if="has('note')" v-model="action.note"
            :label="$tc(action.type === 'setNote' ? 'ld-opus.setup.act.noteRequired' : 'ld-opus.setup.act.note')"
            :help-text="$tc(action.type === 'addProcess' ? 'ld-opus.setup.act.processNoteHelp' : 'ld-opus.setup.act.noteHelp')"
            :maxlength="500" :error="err('/note')" :disabled="disabled" />
        <mt-number-field v-if="action.type === 'setPriority'" v-model="action.value" number-type="int" :label="$tc('ld-opus.setup.act.priority')"
            :help-text="$tc('ld-opus.setup.act.priorityHelp')" :error="err('/value')" :disabled="disabled" />
        <p v-if="hint" class="ldd-muted lu-action__hint">{{ hint }}</p>
    </div>
    <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.act.remove')" @click="$emit('remove')">
        <mt-icon name="regular-trash" size="14px" />
    </button>
</div>`,emits:["remove"],props:{action:{type:Object,required:!0},index:{type:Number,required:!0},stations:{type:Array,default:()=>[]},processes:{type:Array,default:()=>[]},settingTypes:{type:Array,default:()=>[]},vocabulary:{type:Object,default:()=>({calculation:[],material:[],options:[]})},errors:{type:Object,default:()=>({})},path:{type:String,required:!0},disabled:{type:Boolean,default:!1}},computed:{typeOptions(){return(this.processes.length||i.includes(this.action.type)?[...i,...p]:p).map(e=>({value:e,label:this.$tc(`ld-opus.setup.act.types.${e}`)}))},stationOptions(){const t=e=>{var s;return(s=this.processes.find(o=>o.id===e.processId))==null?void 0:s.label};return this.stations.map(e=>({value:e.id,label:`${e.name} (${e.shortName})${t(e)?` · ${t(e)}`:""}${e.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))},processOptions(){return this.processes.map(t=>({value:t.id,label:`${t.label} · ${this.$tc(`ld-opus.setup.processes.modes.${t.mode}`)}${t.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))},settingOptions(){return this.settingTypes.filter(t=>t.active||t.key===this.action.settingKey).map(t=>({value:t.key,label:`${t.label}${t.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))},isSettingAction(){return n.includes(this.action.type)},sourceType(){var t;return((t=this.action.source)==null?void 0:t.type)||""},sourceTypeOptions(){return["option","material"].map(t=>({value:t,label:this.$tc(`ld-opus.setup.act.sourceTypes.${t}`)}))},groupOptions(){var s;const t=(this.vocabulary.options||[]).map(o=>({value:o.group,label:`${o.label} (${o.group})`})),e=(s=this.action.source)==null?void 0:s.group;return e&&!t.some(o=>o.value===e)?[{value:e,label:e},...t]:t},sourceReady(){return this.sourceType==="material"||this.sourceType==="option"&&!!this.action.source.group},settingType(){return this.settingTypes.find(t=>t.key===this.action.settingKey)||null},stationHelp(){return{preferStation:"ld-opus.setup.act.preferHelp",excludeStation:"ld-opus.setup.act.excludeHelp"}[this.action.type]||"ld-opus.setup.act.stationHelp"},hint(){return this.action.type==="addStation"&&this.processes.length?this.$tc("ld-opus.setup.act.addStationPinned"):i.includes(this.action.type)?this.$tc(`ld-opus.setup.act.hints.${this.action.type}`):null}},methods:{has(t){return(a[this.action.type]||[]).includes(t)},err(t){const e=this.errors[this.path+t];return e?{detail:e}:null},onSettingKey(){this.action.type==="setSetting"?this.action.value=null:delete this.action.map},setSourceType(t){var e;this.action.source=t==="option"?{type:t,group:((e=this.action.source)==null?void 0:e.group)||""}:{type:t},delete this.action.map},setGroup(t){t!==this.action.source.group&&delete this.action.map,this.action.source={type:"option",group:t||""}},cleanup(){const t=a[this.action.type]||[];if(["stationId","withStationId","note","value","processId","settingKey","source","map"].forEach(e=>{t.includes(e)||delete this.action[e]}),this.action.type==="setPriority"&&typeof this.action.value!="number"&&(this.action.value=20),this.action.type==="setSetting"&&this.action.value===void 0&&(this.action.value=null),this.action.type==="setSettingFromOrder"&&!this.action.source){const e=(this.vocabulary.options||[]).some(s=>s.group==="laminat");this.action.source=e?{type:"option",group:"laminat"}:{type:"option",group:""}}}}};export{r as default};
