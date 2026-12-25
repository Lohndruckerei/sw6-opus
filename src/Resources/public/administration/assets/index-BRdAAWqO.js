import{s as i,f as c}from"./setup-api-C22ab6vx.js";import"./opus-api-xbI6gr2k.js";import{cleanChecklist as o}from"./index-CM4CSi0H.js";import{a as d}from"./constants-B7HO9a6W.js";import{l as n}from"./ld-opus-7PrVPL0E.js";import"./format-CPP2iFCZ.js";const{Mixin:p}=Shopware,g={template:`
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

        <mt-select v-model="form.routeLevel" :label="$tc('ld-opus.setup.routeLevel.label')" :help-text="$tc('ld-opus.setup.routeLevel.helpProcess')"
            :options="routeLevelOptions" :error="err('routeLevel')" :disabled="!canAdmin" />
        <section class="lu-process-modal__fields" :aria-label="$tc('ld-opus.setup.processes.fieldFields')">
            <h3 class="lu-process-modal__checklist-title">
                <mt-icon name="regular-sliders-v" size="16px" /> {{ $tc('ld-opus.setup.processes.fieldFields') }}
                <sw-help-text :text="$tc('ld-opus.setup.processes.helpFields')" />
            </h3>
            <ol v-if="form.fields.length" class="lu-process-modal__field-list">
                <li v-for="(key, index) in form.fields" :key="key">
                    <span>{{ fieldLabel(key) }}</span>
                    <template v-if="canAdmin">
                        <button type="button" class="lu-setup__move" :disabled="index === 0" :aria-label="$tc('ld-opus.actions.moveUp', 0, { station: fieldLabel(key) })" @click="moveField(index, -1)">
                            <mt-icon name="regular-chevron-up-s" size="14px" />
                        </button>
                        <button type="button" class="lu-setup__move" :disabled="index === form.fields.length - 1" :aria-label="$tc('ld-opus.actions.moveDown', 0, { station: fieldLabel(key) })" @click="moveField(index, 1)">
                            <mt-icon name="regular-chevron-down-s" size="14px" />
                        </button>
                        <button type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.processes.fieldRemove', 0, { name: fieldLabel(key) })" @click="form.fields.splice(index, 1)">
                            <mt-icon name="regular-trash" size="14px" />
                        </button>
                    </template>
                </li>
            </ol>
            <p v-else class="ldd-muted">{{ $tc('ld-opus.setup.processes.fieldsNone') }}</p>
            <mt-select v-if="canAdmin && fieldOptions.length" :key="'add-' + form.fields.length" :model-value="null" :label="$tc('ld-opus.setup.processes.fieldAdd')"
                :help-text="$tc('ld-opus.setup.processes.fieldAddHelp')" :options="fieldOptions" @update:model-value="addField" />
            <p v-if="fieldsError" class="lu-form__error">{{ fieldsError }}</p>
        </section>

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
</sw-modal>`,mixins:[p.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["close","saved"],props:{process:{type:Object,required:!0},stations:{type:Array,default:()=>[]},canAdmin:{type:Boolean,default:!1},processes:{type:Array,default:()=>[]}},data(){var s,t;const e=this.process;return{form:{nameDe:((s=e.name)==null?void 0:s["de-DE"])||"",nameEn:((t=e.name)==null?void 0:t["en-GB"])||"",mode:e.mode||"required",defaultStationId:e.defaultStationId||"",active:e.active??!0,checklist:JSON.parse(JSON.stringify(e.checklist||[])),checklistRequired:e.checklistRequired??!0,routeLevel:e.routeLevel||"view",fields:[...e.fields||[]]},errors:{},isSaving:!1,settingTypes:[],optionGroups:[]}},computed:{isNew(){return!this.process.id},modeOptions(){return["required","rule"].map(e=>({value:e,label:this.$tc(`ld-opus.setup.processes.modes.${e}`)}))},routeLevelOptions(){return d.map(e=>({value:e,label:this.$tc(`ld-opus.setup.routeLevel.levels.${e}`)}))},fieldOptions(){return this.settingTypes.filter(e=>e.active!==!1&&!this.form.fields.includes(e.key)).map(e=>({value:e.key,label:e.label}))},fieldsError(){const e=Object.keys(this.errors).find(s=>s==="fields"||s.startsWith("fields/"));return e?this.errors[e]:null},stationOptions(){return[{value:"",label:this.$tc("ld-opus.setup.processes.defaultNone")},...this.stations.map(e=>({value:e.id,label:e.active===!1?this.$tc("ld-opus.setup.stations.inactiveStation",0,{name:e.name}):e.name}))]},payload(){const e=this.form,s={name:{"de-DE":e.nameDe.trim(),"en-GB":e.nameEn.trim()||null},mode:e.mode,active:e.active};return this.isNew||(s.defaultStationId=e.defaultStationId||null),s.checklist=o(e.checklist),s.checklistRequired=e.checklistRequired,s.routeLevel=e.routeLevel,s.fields=[...e.fields],s},changes(){var t,l;if(this.isNew)return this.payload;const e=this.process,s={name:{"de-DE":((t=e.name)==null?void 0:t["de-DE"])||"","en-GB":((l=e.name)==null?void 0:l["en-GB"])||null},mode:e.mode,active:e.active,defaultStationId:e.defaultStationId||null,checklist:o(e.checklist),checklistRequired:e.checklistRequired??!0,routeLevel:e.routeLevel||"view",fields:e.fields||[]};return Object.fromEntries(Object.entries(this.payload).filter(([r,a])=>JSON.stringify(a)!==JSON.stringify(s[r])))},changed(){return Object.keys(this.changes).length>0},changedChecklist(){return"checklist"in this.changes||"checklistRequired"in this.changes},changedBase(){return Object.keys(this.changes).some(e=>!["checklist","checklistRequired","routeLevel","fields"].includes(e))},warnings(){const e=[],s=this.process;return!this.isNew&&s.active&&!this.form.active&&e.push(this.$tc("ld-opus.setup.processes.warnDeactivate")),!this.isNew&&s.mode==="rule"&&this.form.mode==="required"&&e.push(this.$tc("ld-opus.setup.processes.warnRequired")),!this.isNew&&s.mode==="required"&&this.form.mode==="rule"&&e.push(this.$tc("ld-opus.setup.processes.warnRule")),this.stations.length>1&&!this.form.defaultStationId&&e.push(this.$tc("ld-opus.setup.processes.warnNoDefault")),this.form.active&&this.stations.length&&!this.stations.some(t=>t.active!==!1)&&e.push(this.$tc("ld-opus.setup.processes.warnNoActive")),!this.isNew&&(s.checklistRequired??!0)&&!this.form.checklistRequired&&this.form.checklist.length&&e.push(this.$tc("ld-opus.checklist.edit.warnOptional")),!this.isNew&&(s.checklist||[]).length&&!this.form.checklist.length&&e.push(this.$tc("ld-opus.checklist.edit.warnRemoved")),e}},async created(){var t;const[e,s]=await Promise.all([i.settingTypes().catch(()=>({settingTypes:[]})),i.conditions().catch(()=>({vocabulary:{options:[]}}))]);this.settingTypes=e.settingTypes||[],this.optionGroups=((t=s.vocabulary)==null?void 0:t.options)||[]},methods:{err(e){return this.errors[e]?{detail:this.errors[e]}:null},fieldLabel(e){var s;return((s=this.settingTypes.find(t=>t.key===e))==null?void 0:s.label)||e},addField(e){e&&!this.form.fields.includes(e)&&this.form.fields.push(e)},moveField(e,s){const[t]=this.form.fields.splice(e,1);this.form.fields.splice(e+s,0,t)},async save(){this.isSaving=!0,this.errors={};try{const e=this.isNew?await i.createProcess(this.payload):await i.updateProcess(this.process.id,this.changes);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.processes.saved",0,{name:e.label})}),this.$emit("saved",e)}catch(e){const{status:s,detail:t}=n(e);s===422&&(this.errors=c(e)),this.createNotificationError({message:t||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}}}};export{g as default};
