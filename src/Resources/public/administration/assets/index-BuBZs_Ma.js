const a={template:`
<div class="lu-action">
    <span class="lu-action__pos">{{ index + 1 }}</span>
    <div class="lu-action__fields">
        <mt-select v-model="action.type" :label="$tc('ld-opus.setup.act.type')" :help-text="$tc('ld-opus.setup.act.typeHelp')"
            :options="typeOptions" :error="err('/type')" :disabled="disabled" @update:model-value="cleanup" />
        <mt-select v-if="action.type !== 'setPriority'" v-model="action.stationId"
            :label="$tc(action.type === 'replaceStation' ? 'ld-opus.setup.act.replaceStation' : 'ld-opus.setup.act.station')"
            :help-text="$tc('ld-opus.setup.act.stationHelp')" :options="stationOptions" :error="err('/stationId')" :disabled="disabled" />
        <mt-select v-if="action.type === 'replaceStation'" v-model="action.withStationId" :label="$tc('ld-opus.setup.act.withStation')"
            :help-text="$tc('ld-opus.setup.act.withStationHelp')" :options="stationOptions" :error="err('/withStationId')" :disabled="disabled" />
        <mt-text-field v-if="['addStation', 'replaceStation', 'setNote'].includes(action.type)" v-model="action.note"
            :label="$tc(action.type === 'setNote' ? 'ld-opus.setup.act.noteRequired' : 'ld-opus.setup.act.note')"
            :help-text="$tc('ld-opus.setup.act.noteHelp')" :maxlength="500" :error="err('/note')" :disabled="disabled" />
        <mt-number-field v-if="action.type === 'setPriority'" v-model="action.value" number-type="int" :label="$tc('ld-opus.setup.act.priority')"
            :help-text="$tc('ld-opus.setup.act.priorityHelp')" :error="err('/value')" :disabled="disabled" />
    </div>
    <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.act.remove')" @click="$emit('remove')">
        <mt-icon name="regular-trash" size="14px" />
    </button>
</div>`,emits:["remove"],props:{action:{type:Object,required:!0},index:{type:Number,required:!0},stations:{type:Array,default:()=>[]},errors:{type:Object,default:()=>({})},path:{type:String,required:!0},disabled:{type:Boolean,default:!1}},computed:{typeOptions(){return["addStation","removeStation","replaceStation","setNote","setPriority"].map(t=>({value:t,label:this.$tc(`ld-opus.setup.act.types.${t}`)}))},stationOptions(){return this.stations.map(t=>({value:t.id,label:`${t.name} (${t.shortName})${t.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))}},methods:{err(t){const e=this.errors[this.path+t];return e?{detail:e}:null},cleanup(){const t={addStation:["stationId","note"],removeStation:["stationId"],replaceStation:["stationId","withStationId","note"],setNote:["stationId","note"],setPriority:["value"]}[this.action.type]||[];["stationId","withStationId","note","value"].forEach(e=>{t.includes(e)||delete this.action[e]}),this.action.type==="setPriority"&&this.action.value===void 0&&(this.action.value=20)}}};export{a as default};
