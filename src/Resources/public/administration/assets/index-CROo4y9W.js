const t={template:`
<mt-select
    v-if="settingType.kind === 'select' || settingType.kind === 'bool'"
    :model-value="selectValue"
    :label="label"
    :help-text="helpText"
    :options="selectOptions"
    :error="error"
    :disabled="disabled"
    @update:model-value="onSelect"
/>
<mt-number-field
    v-else-if="settingType.kind === 'number'"
    :model-value="modelValue"
    number-type="float"
    :label="settingType.unit ? label + ' (' + settingType.unit + ')' : label"
    :help-text="helpText"
    :error="error"
    :disabled="disabled"
    @update:model-value="$emit('update:modelValue', $event === null || $event === '' ? null : Number($event))"
/>
<mt-text-field
    v-else
    :model-value="modelValue || ''"
    :label="label"
    :help-text="helpText"
    :error="error"
    :disabled="disabled"
    :maxlength="255"
    @update:model-value="$emit('update:modelValue', $event.trim() === '' ? null : $event)"
/>`,emits:["update:modelValue"],props:{settingType:{type:Object,required:!0},modelValue:{type:[String,Number,Boolean],default:null},label:{type:String,default:""},helpText:{type:String,default:""},error:{type:Object,default:null},disabled:{type:Boolean,default:!1}},computed:{selectValue(){return this.settingType.kind==="bool"?this.modelValue===!0?"yes":this.modelValue===!1?"no":"":this.modelValue??""},selectOptions(){const e={value:"",label:this.$tc("ld-opus.setup.settingValue.none")};return this.settingType.kind==="bool"?[e,{value:"yes",label:this.$tc("ld-opus.setup.settingValue.yes")},{value:"no",label:this.$tc("ld-opus.setup.settingValue.no")}]:[e,...(this.settingType.options||[]).filter(l=>l.active!==!1||l.key===this.modelValue).map(l=>({value:l.key,label:l.label}))]}},methods:{onSelect(e){if(this.settingType.kind==="bool"){this.$emit("update:modelValue",e==="yes"?!0:e==="no"?!1:null);return}this.$emit("update:modelValue",e||null)}}};export{t as default};
