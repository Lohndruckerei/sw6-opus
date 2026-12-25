import{s as o,f as d}from"./setup-api-C22ab6vx.js";import"./opus-api-xbI6gr2k.js";import{f as m}from"./format-CPP2iFCZ.js";import{l as u}from"./ld-opus-7PrVPL0E.js";const{Mixin:c}=Shopware;function r(e,t="option"){const s=m(e).replace(/[^a-z0-9]+/g,"_").replace(/^_+|_+$/g,"").slice(0,64);return t==="setting"?s.replace(/^[0-9_]+/,""):s}const v={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="isNew ? $tc('ld-opus.setup.settingTypes.create') : settingType.label" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.nameDe" :label="$tc('ld-opus.setup.settingTypes.fieldName')" :help-text="$tc('ld-opus.setup.settingTypes.helpName')"
            :error="err('name/de-DE') || err('name')" :disabled="!canAdmin" :maxlength="255" required @blur="suggestKey" />
        <mt-text-field v-model="form.nameEn" :label="$tc('ld-opus.setup.settingTypes.fieldNameEn')" :help-text="$tc('ld-opus.setup.settingTypes.helpNameEn')"
            :error="err('name/en-GB')" :disabled="!canAdmin" :maxlength="255" />
        <mt-text-field v-model="form.key" :label="$tc('ld-opus.setup.settingTypes.fieldKey')" :help-text="$tc('ld-opus.setup.settingTypes.helpKey')"
            :error="err('key')" :disabled="!canAdmin || !isNew" :maxlength="64" required />
        <mt-select v-model="form.kind" :label="$tc('ld-opus.setup.settingTypes.fieldKind')" :help-text="$tc('ld-opus.setup.settingTypes.helpKind')"
            :options="kindOptions" :error="err('kind')" :disabled="!canAdmin || !isNew" />
        <mt-text-field v-if="form.kind === 'number'" v-model="form.unit" :label="$tc('ld-opus.setup.settingTypes.fieldUnit')"
            :help-text="$tc('ld-opus.setup.settingTypes.helpUnit')" :error="err('unit')" :disabled="!canAdmin" :maxlength="16" />
    </div>

    <fieldset v-if="form.kind === 'select'" class="lu-setting-type-modal__options">
        <legend>
            {{ $tc('ld-opus.setup.settingTypes.optionsTitle') }}
            <sw-help-text :text="$tc('ld-opus.setup.settingTypes.helpOptions')" />
        </legend>
        <p v-if="err('options')" class="lu-form__error">{{ errors.options }}</p>
        <div v-for="(option, index) in form.options" :key="index" class="lu-setting-type-modal__option" :class="{ 'is--inactive': !option.active }">
            <mt-text-field v-model="option.nameDe" :label="$tc('ld-opus.setup.settingTypes.optionName')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionName')"
                :error="err('options/' + index + '/name/de-DE') || err('options/' + index + '/name')" :disabled="!canAdmin" :maxlength="255" @blur="suggestOptionKey(option)" />
            <mt-text-field v-model="option.nameEn" :label="$tc('ld-opus.setup.settingTypes.optionNameEn')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionNameEn')"
                :error="err('options/' + index + '/name/en-GB')" :disabled="!canAdmin" :maxlength="255" />
            <mt-text-field v-model="option.key" :label="$tc('ld-opus.setup.settingTypes.optionKey')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionKey')"
                :error="err('options/' + index + '/key')" :disabled="!canAdmin || option.saved" :maxlength="64" />
            <mt-switch v-model="option.active" :label="$tc('ld-opus.setup.settingTypes.optionActive')" :help-text="$tc('ld-opus.setup.settingTypes.helpOptionActive')" :disabled="!canAdmin" />
            <button v-if="canAdmin" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.settingTypes.optionRemove')" @click="form.options.splice(index, 1)">
                <mt-icon name="regular-trash" size="14px" />
            </button>
        </div>
        <mt-button v-if="canAdmin" variant="secondary" size="small" @click="addOption">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.settingTypes.optionAdd') }}
        </mt-button>
    </fieldset>

    <div class="lu-form">
        <mt-textarea v-model="form.helpDe" :label="$tc('ld-opus.setup.settingTypes.fieldHelp')" :help-text="$tc('ld-opus.setup.settingTypes.helpHelp')"
            :error="err('help/de-DE') || err('help')" :disabled="!canAdmin" :maxlength="1000" />
        <mt-textarea v-model="form.helpEn" :label="$tc('ld-opus.setup.settingTypes.fieldHelpEn')" :help-text="$tc('ld-opus.setup.settingTypes.helpHelpEn')"
            :error="err('help/en-GB')" :disabled="!canAdmin" :maxlength="1000" />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.settingTypes.fieldActive')" :help-text="$tc('ld-opus.setup.settingTypes.helpActive')" :disabled="!canAdmin" />
        <mt-switch v-model="form.reportDeviation" :label="$tc('ld-opus.setup.settingTypes.fieldReportDeviation')"
            :help-text="$tc('ld-opus.setup.settingTypes.helpReportDeviation')" :disabled="!canAdmin" />
        <mt-switch v-model="form.repeat" :label="$tc('ld-opus.setup.settingTypes.fieldRepeat')" :help-text="$tc('ld-opus.setup.settingTypes.helpRepeat')" :disabled="!canAdmin" />

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
    </div>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.settingTypes.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[c.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["close","saved"],props:{settingType:{type:Object,required:!0},canAdmin:{type:Boolean,default:!1}},data(){var t,s,i,n;const e=this.settingType;return{form:{key:e.key||"",kind:e.kind||"select",nameDe:((t=e.name)==null?void 0:t["de-DE"])||"",nameEn:((s=e.name)==null?void 0:s["en-GB"])||"",unit:e.unit||"",helpDe:((i=e.help)==null?void 0:i["de-DE"])||"",helpEn:((n=e.help)==null?void 0:n["en-GB"])||"",active:e.active??!0,repeat:e.repeat===!0,reportDeviation:e.reportDeviation===!0,options:(e.options||[]).map(l=>{var p,a;return{key:l.key,nameDe:((p=l.name)==null?void 0:p["de-DE"])||"",nameEn:((a=l.name)==null?void 0:a["en-GB"])||"",active:l.active!==!1,saved:!0}})},errors:{},isSaving:!1}},computed:{isNew(){return!this.settingType.id},kindOptions(){return["select","number","bool","text"].map(e=>({value:e,label:this.$tc(`ld-opus.setup.settingTypes.kinds.${e}`)}))},payload(){const e=this.form,t=(i,n)=>i.trim()?{"de-DE":i.trim(),"en-GB":n.trim()||null}:null,s={name:{"de-DE":e.nameDe.trim(),"en-GB":e.nameEn.trim()||null},options:e.kind==="select"?e.options.map(i=>({key:i.key.trim(),name:{"de-DE":i.nameDe.trim(),"en-GB":i.nameEn.trim()||null},active:i.active})):[],unit:e.kind==="number"&&e.unit.trim()||null,help:t(e.helpDe,e.helpEn),active:e.active,repeat:e.repeat,reportDeviation:e.reportDeviation};return this.isNew?{key:e.key.trim(),kind:e.kind,...s}:s},changes(){var s,i;if(this.isNew)return this.payload;const e=this.settingType,t={name:{"de-DE":((s=e.name)==null?void 0:s["de-DE"])||"","en-GB":((i=e.name)==null?void 0:i["en-GB"])||null},options:(e.options||[]).map(n=>{var l,p;return{key:n.key,name:{"de-DE":((l=n.name)==null?void 0:l["de-DE"])||"","en-GB":((p=n.name)==null?void 0:p["en-GB"])||null},active:n.active!==!1}}),unit:e.unit??null,help:e.help?{"de-DE":e.help["de-DE"],"en-GB":e.help["en-GB"]||null}:null,active:e.active,repeat:e.repeat===!0,reportDeviation:e.reportDeviation===!0};return Object.fromEntries(Object.entries(this.payload).filter(([n,l])=>JSON.stringify(l)!==JSON.stringify(t[n])))},changed(){return Object.keys(this.changes).length>0},removedOptions(){const e=this.form.options.map(t=>t.key);return(this.settingType.options||[]).filter(t=>!e.includes(t.key))},warnings(){const e=[];return this.form.helpDe.trim()||e.push(this.$tc("ld-opus.setup.settingTypes.warnNoHelp")),this.form.kind==="select"&&!this.form.options.length&&e.push(this.$tc("ld-opus.setup.settingTypes.warnNoOptions")),!this.isNew&&this.settingType.inUse&&this.removedOptions.length&&e.push(this.$tc("ld-opus.setup.settingTypes.warnRemoved",0,{values:this.removedOptions.map(t=>t.label).join(", ")})),!this.isNew&&this.settingType.active&&!this.form.active&&e.push(this.$tc("ld-opus.setup.settingTypes.warnDeactivate")),e}},methods:{err(e){return this.errors[e]?{detail:this.errors[e]}:null},suggestKey(){this.isNew&&!this.form.key.trim()&&(this.form.key=r(this.form.nameDe,"setting"))},suggestOptionKey(e){!e.saved&&!e.key.trim()&&(e.key=r(e.nameDe))},addOption(){this.form.options.push({key:"",nameDe:"",nameEn:"",active:!0,saved:!1})},async save(){this.isSaving=!0,this.errors={};try{const e=this.isNew?await o.createSettingType(this.payload):await o.updateSettingType(this.settingType.id,this.changes);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.settingTypes.saved",0,{name:e.label})}),this.$emit("saved",e)}catch(e){const{status:t,detail:s}=u(e);t===422&&(this.errors=d(e)),this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}}}};export{v as default,r as slug};
