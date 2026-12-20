const i=e=>String(e).padStart(2,"0"),r=e=>`${e.getFullYear()}-${i(e.getMonth()+1)}-${i(e.getDate())}`,a=e=>`${r(e)}T${i(e.getHours())}:${i(e.getMinutes())}`,d={template:`
<div class="ldd-date-field" :class="[lddDesignClass, { 'has--error': !!errorText, 'is--disabled': disabled }]">
    <label v-if="label" class="ldd-date-field__label" :for="fieldId">
        {{ label }}<span v-if="required" class="ldd-date-field__required" aria-hidden="true"> *</span>
    </label>
    <div class="ldd-date-field__control">
        <input
            :id="fieldId"
            class="ldd-date-field__input"
            :type="inputType"
            :lang="lang"
            :value="inputValue"
            :min="inputMin"
            :max="inputMax"
            :required="required"
            :disabled="disabled"
            :title="placeholder || null"
            :aria-invalid="errorText ? 'true' : null"
            :aria-describedby="errorText || helpText ? fieldId + '-hint' : null"
            @change="onChange"
        />
        <button
            v-if="inputValue && !required && !disabled"
            type="button"
            class="ldd-date-field__clear"
            :aria-label="$tc('ldd-design.dateField.clear')"
            @click="clear"
        >
            <mt-icon name="regular-times-s" size="12px" />
        </button>
    </div>
    <p v-if="errorText || helpText" :id="fieldId + '-hint'" class="ldd-date-field__hint" :class="{ 'is--error': !!errorText }">{{ errorText || helpText }}</p>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["update:value","update:modelValue"],props:{value:{type:String,default:null},modelValue:{type:String,default:null},label:{type:String,default:""},helpText:{type:String,default:""},error:{type:[String,Object],default:null},required:{type:Boolean,default:!1},disabled:{type:Boolean,default:!1},minDate:{type:[String,Date],default:null},maxDate:{type:[String,Date],default:null},placeholder:{type:String,default:""},dateType:{type:String,default:"date",validator:e=>["date","datetime","time"].includes(e)}},computed:{fieldId(){return`ldd-date-field-${this._.uid}`},current(){return this.value??this.modelValue},lang(){var e;return((e=Shopware.State.get("session"))==null?void 0:e.currentLocale)||"de-DE"},inputType(){return{date:"date",datetime:"datetime-local",time:"time"}[this.dateType]},inputValue(){if(!this.current)return"";if(this.dateType==="datetime"){const e=new Date(this.current);return Number.isNaN(e.getTime())?"":a(e)}return this.dateType==="time"?String(this.current).slice(0,5):String(this.current).slice(0,10)},inputMin(){return this.limit(this.minDate)},inputMax(){return this.limit(this.maxDate)},errorText(){var e;return typeof this.error=="string"?this.error:((e=this.error)==null?void 0:e.detail)||""}},methods:{limit(e){if(!e||this.dateType==="time")return null;const t=e instanceof Date?this.dateType==="datetime"?a(e):r(e):String(e);return this.dateType==="datetime"?t.slice(0,16):t.slice(0,10)},emitValue(e){this.$emit("update:value",e),this.$emit("update:modelValue",e)},onChange(e){const t=e.target.value;if(!t){this.emitValue(null);return}if(this.dateType==="datetime"){const l=new Date(t);this.emitValue(Number.isNaN(l.getTime())?null:l.toISOString());return}this.emitValue(t)},clear(){this.emitValue(null)}}};export{d as default};
