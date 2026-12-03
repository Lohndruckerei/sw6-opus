const o={addStation:["stationId","note"],removeStation:["stationId"],replaceStation:["stationId","withStationId","note"],setNote:["stationId","note"],setPriority:["value"],addProcess:["processId","note"],removeProcess:["processId"],setSetting:["processId","settingKey","value"],preferStation:["stationId"],excludeStation:["stationId"]},s=["addProcess","removeProcess","setSetting","preferStation","excludeStation"],a=["addStation","removeStation","replaceStation","setNote","setPriority"],l={template:`
<div class="lu-action">
    <span class="lu-action__pos">{{ index + 1 }}</span>
    <div class="lu-action__fields">
        <mt-select v-model="action.type" :label="$tc('ld-opus.setup.act.type')" :help-text="$tc('ld-opus.setup.act.typeHelp')"
            :options="typeOptions" :error="err('/type')" :disabled="disabled" @update:model-value="cleanup" />
        <mt-select v-if="has('processId')" v-model="action.processId" :label="$tc('ld-opus.setup.act.process')"
            :help-text="$tc(action.type === 'setSetting' ? 'ld-opus.setup.act.processSettingHelp' : 'ld-opus.setup.act.processHelp')"
            :options="processOptions" :error="err('/processId')" :disabled="disabled" />
        <mt-select v-if="has('stationId')" v-model="action.stationId"
            :label="$tc(action.type === 'replaceStation' ? 'ld-opus.setup.act.replaceStation' : 'ld-opus.setup.act.station')"
            :help-text="$tc(stationHelp)" :options="stationOptions" :error="err('/stationId')" :disabled="disabled" />
        <mt-select v-if="has('withStationId')" v-model="action.withStationId" :label="$tc('ld-opus.setup.act.withStation')"
            :help-text="$tc('ld-opus.setup.act.withStationHelp')" :options="stationOptions" :error="err('/withStationId')" :disabled="disabled" />
        <mt-select v-if="has('settingKey')" v-model="action.settingKey" :label="$tc('ld-opus.setup.act.setting')"
            :help-text="$tc('ld-opus.setup.act.settingHelp')" :options="settingOptions" :error="err('/settingKey')" :disabled="disabled"
            @update:model-value="action.value = null" />
        <lu-setting-value v-if="action.type === 'setSetting' && settingType" v-model="action.value" :setting-type="settingType"
            :label="$tc('ld-opus.setup.act.settingValue')" :help-text="settingType.helpText || $tc('ld-opus.setup.act.settingValueHelp')"
            :error="err('/value')" :disabled="disabled" />
        <mt-text-field v-if="has('note')" v-model="action.note"
            :label="$tc(action.type === 'setNote' ? 'ld-opus.setup.act.noteRequired' : 'ld-opus.setup.act.note')"
            :help-text="$tc(action.type === 'addProcess' ? 'ld-opus.setup.act.processNoteHelp' : 'ld-opus.setup.act.noteHelp')"
            :maxlength="500" :error="err('/note')" :disabled="disabled" />
        <mt-number-field v-if="action.type === 'setPriority'" v-model="action.value" number-type="int" :label="$tc('ld-opus.setup.act.priority')"
            :help-text="$tc('ld-opus.setup.act.priorityHelp')" :error="err('/value')" :disabled="disabled" />
        <p v-if="hint" class="lu-muted lu-action__hint">{{ hint }}</p>
    </div>
    <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.act.remove')" @click="$emit('remove')">
        <mt-icon name="regular-trash" size="14px" />
    </button>
</div>`,emits:["remove"],props:{action:{type:Object,required:!0},index:{type:Number,required:!0},stations:{type:Array,default:()=>[]},processes:{type:Array,default:()=>[]},settingTypes:{type:Array,default:()=>[]},errors:{type:Object,default:()=>({})},path:{type:String,required:!0},disabled:{type:Boolean,default:!1}},computed:{typeOptions(){return(this.processes.length||s.includes(this.action.type)?[...s,...a]:a).map(e=>({value:e,label:this.$tc(`ld-opus.setup.act.types.${e}`)}))},stationOptions(){const t=e=>{var i;return(i=this.processes.find(n=>n.id===e.processId))==null?void 0:i.label};return this.stations.map(e=>({value:e.id,label:`${e.name} (${e.shortName})${t(e)?` · ${t(e)}`:""}${e.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))},processOptions(){return this.processes.map(t=>({value:t.id,label:`${t.label} · ${this.$tc(`ld-opus.setup.processes.modes.${t.mode}`)}${t.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))},settingOptions(){return this.settingTypes.filter(t=>t.active||t.key===this.action.settingKey).map(t=>({value:t.key,label:`${t.label}${t.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))},settingType(){return this.settingTypes.find(t=>t.key===this.action.settingKey)||null},stationHelp(){return{preferStation:"ld-opus.setup.act.preferHelp",excludeStation:"ld-opus.setup.act.excludeHelp"}[this.action.type]||"ld-opus.setup.act.stationHelp"},hint(){return this.action.type==="addStation"&&this.processes.length?this.$tc("ld-opus.setup.act.addStationPinned"):s.includes(this.action.type)?this.$tc(`ld-opus.setup.act.hints.${this.action.type}`):null}},methods:{has(t){return(o[this.action.type]||[]).includes(t)},err(t){const e=this.errors[this.path+t];return e?{detail:e}:null},cleanup(){const t=o[this.action.type]||[];["stationId","withStationId","note","value","processId","settingKey"].forEach(e=>{t.includes(e)||delete this.action[e]}),this.action.type==="setPriority"&&typeof this.action.value!="number"&&(this.action.value=20),this.action.type==="setSetting"&&this.action.value===void 0&&(this.action.value=null)}}};export{l as default};
