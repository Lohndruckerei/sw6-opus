import{s as i,f as l}from"./setup-api-ZjvlUlWl.js";import{apiError as n}from"./opus-api-B6bXFDUy.js";import{cleanChecklist as o}from"./index-YvDC9WhJ.js";import"./ld-opus-CpEc-WXs.js";import"./format-BJY5J10c.js";const{Mixin:d}=Shopware,v={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="isNew ? $tc('ld-opus.setup.processes.create') : process.label" variant="large" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.nameDe" :label="$tc('ld-opus.setup.processes.fieldName')" :help-text="$tc('ld-opus.setup.processes.helpName')"
            :error="err('name/de-DE') || err('name')" :disabled="!canAdmin" :maxlength="255" required />
        <mt-text-field v-model="form.nameEn" :label="$tc('ld-opus.setup.processes.fieldNameEn')" :help-text="$tc('ld-opus.setup.processes.helpNameEn')"
            :error="err('name/en-GB')" :disabled="!canAdmin" :maxlength="255" />
        <mt-select v-model="form.mode" :label="$tc('ld-opus.setup.processes.fieldMode')" :help-text="$tc('ld-opus.setup.processes.helpMode')"
            :options="modeOptions" :error="err('mode')" :disabled="!canAdmin" />
        <mt-select v-model="form.defaultStationId" :label="$tc('ld-opus.setup.processes.fieldDefault')" :help-text="$tc('ld-opus.setup.processes.helpDefault')"
            :options="stationOptions" :error="err('defaultStationId')" :disabled="!canAdmin || !stations.length" />
        <p v-if="!stations.length" class="ldd-muted lu-form__hint">{{ $tc('ld-opus.setup.processes.defaultLater') }}</p>
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.processes.fieldActive')" :help-text="$tc('ld-opus.setup.processes.helpActive')" :disabled="!canAdmin" />

        <section class="lu-process-modal__checklist" :aria-label="$tc('ld-opus.checklist.edit.title')">
            <h3 class="lu-process-modal__checklist-title">
                <mt-icon name="regular-check-square" size="16px" /> {{ $tc('ld-opus.checklist.edit.title') }}
                <sw-help-text :text="$tc('ld-opus.checklist.edit.titleHelp')" />
            </h3>
            <p class="ldd-muted">{{ $tc('ld-opus.checklist.edit.intro') }}</p>
            <mt-switch v-if="form.checklist.length" v-model="form.checklistRequired" :label="$tc('ld-opus.checklist.edit.required')"
                :help-text="$tc('ld-opus.checklist.edit.requiredHelp')" :disabled="!canAdmin" />
            <lu-checklist-editor :items="form.checklist" :setting-types="settingTypes" :option-groups="optionGroups" :processes="processes"
                :errors="errors" :disabled="!canAdmin" />
            <p v-if="err('checklist')" class="lu-form__error">{{ errors.checklist }}</p>
        </section>

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
        <mt-banner v-if="!isNew && changedBase" variant="info">{{ $tc('ld-opus.setup.processes.onlyNewJobs') }}</mt-banner>
        <mt-banner v-if="!isNew && changedChecklist" variant="info">{{ $tc('ld-opus.checklist.edit.openSteps') }}</mt-banner>
    </div>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.processes.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[d.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["close","saved"],props:{process:{type:Object,required:!0},stations:{type:Array,default:()=>[]},canAdmin:{type:Boolean,default:!1},processes:{type:Array,default:()=>[]}},data(){var t,s;const e=this.process;return{form:{nameDe:((t=e.name)==null?void 0:t["de-DE"])||"",nameEn:((s=e.name)==null?void 0:s["en-GB"])||"",mode:e.mode||"required",defaultStationId:e.defaultStationId||"",active:e.active??!0,checklist:JSON.parse(JSON.stringify(e.checklist||[])),checklistRequired:e.checklistRequired??!0},errors:{},isSaving:!1,settingTypes:[],optionGroups:[]}},computed:{isNew(){return!this.process.id},modeOptions(){return["required","rule"].map(e=>({value:e,label:this.$tc(`ld-opus.setup.processes.modes.${e}`)}))},stationOptions(){return[{value:"",label:this.$tc("ld-opus.setup.processes.defaultNone")},...this.stations.map(e=>({value:e.id,label:e.active===!1?this.$tc("ld-opus.setup.assign.inactiveStation",0,{name:e.name}):e.name}))]},payload(){const e=this.form,t={name:{"de-DE":e.nameDe.trim(),"en-GB":e.nameEn.trim()||null},mode:e.mode,active:e.active};return this.isNew||(t.defaultStationId=e.defaultStationId||null),t.checklist=o(e.checklist),t.checklistRequired=e.checklistRequired,t},changes(){var s,a;if(this.isNew)return this.payload;const e=this.process,t={name:{"de-DE":((s=e.name)==null?void 0:s["de-DE"])||"","en-GB":((a=e.name)==null?void 0:a["en-GB"])||null},mode:e.mode,active:e.active,defaultStationId:e.defaultStationId||null,checklist:o(e.checklist),checklistRequired:e.checklistRequired??!0};return Object.fromEntries(Object.entries(this.payload).filter(([r,c])=>JSON.stringify(c)!==JSON.stringify(t[r])))},changed(){return Object.keys(this.changes).length>0},changedChecklist(){return"checklist"in this.changes||"checklistRequired"in this.changes},changedBase(){return Object.keys(this.changes).some(e=>!["checklist","checklistRequired"].includes(e))},warnings(){const e=[],t=this.process;return!this.isNew&&t.active&&!this.form.active&&e.push(this.$tc("ld-opus.setup.processes.warnDeactivate")),!this.isNew&&t.mode==="rule"&&this.form.mode==="required"&&e.push(this.$tc("ld-opus.setup.processes.warnRequired")),!this.isNew&&t.mode==="required"&&this.form.mode==="rule"&&e.push(this.$tc("ld-opus.setup.processes.warnRule")),this.stations.length>1&&!this.form.defaultStationId&&e.push(this.$tc("ld-opus.setup.processes.warnNoDefault")),this.form.active&&this.stations.length&&!this.stations.some(s=>s.active!==!1)&&e.push(this.$tc("ld-opus.setup.processes.warnNoActive")),!this.isNew&&(t.checklistRequired??!0)&&!this.form.checklistRequired&&this.form.checklist.length&&e.push(this.$tc("ld-opus.checklist.edit.warnOptional")),!this.isNew&&(t.checklist||[]).length&&!this.form.checklist.length&&e.push(this.$tc("ld-opus.checklist.edit.warnRemoved")),e}},async created(){var s;const[e,t]=await Promise.all([i.settingTypes().catch(()=>({settingTypes:[]})),i.conditions().catch(()=>({vocabulary:{options:[]}}))]);this.settingTypes=e.settingTypes||[],this.optionGroups=((s=t.vocabulary)==null?void 0:s.options)||[]},methods:{err(e){return this.errors[e]?{detail:this.errors[e]}:null},async save(){this.isSaving=!0,this.errors={};try{const e=this.isNew?await i.createProcess(this.payload):await i.updateProcess(this.process.id,this.changes);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.processes.saved",0,{name:e.label})}),this.$emit("saved",e)}catch(e){const{status:t,detail:s}=n(e);t===422&&(this.errors=l(e)),this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}}}};export{v as default};
