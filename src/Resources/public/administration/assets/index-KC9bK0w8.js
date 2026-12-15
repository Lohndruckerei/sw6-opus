const t={template:`
<sw-modal
    class="ldd-reason-modal"
    :class="lddDesignClass"
    :title="title"
    :variant="size"
    @modal-close="close"
>
    <p v-if="text" class="ldd-reason-modal__text">{{ text }}</p>
    <slot />
    <div v-if="presets.length" class="ldd-reason-modal__presets" role="group" :aria-label="$tc('ldd-design.reasonModal.presets')">
        <button
            v-for="item in presets"
            :key="item.value"
            type="button"
            class="ldd-filter"
            :class="{ 'is--active': preset === item.value }"
            :aria-pressed="preset === item.value ? 'true' : 'false'"
            @click="choose(item)"
        >{{ item.label }}</button>
    </div>
    <mt-textarea
        v-model="reason"
        class="ldd-reason-modal__field"
        :label="fieldLabel"
        :help-text="helpText || $tc('ldd-design.reasonModal.help')"
        :placeholder="placeholder || $tc('ldd-design.reasonModal.placeholder')"
        :required="required"
        :maxlength="maxlength"
        :error="error ? { detail: error } : null"
        @keydown.enter.ctrl.prevent="confirm"
        @keydown.enter.meta.prevent="confirm"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="busy" @click="close">{{ $tc('ldd-design.reasonModal.cancel') }}</mt-button>
        <mt-button :variant="variant" size="small" :disabled="!ready" :is-loading="busy" @click="confirm">
            {{ confirmLabel || $tc('ldd-design.reasonModal.confirm') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["confirm","close"],props:{title:{type:String,required:!0},text:{type:String,default:""},label:{type:String,default:""},helpText:{type:String,default:""},placeholder:{type:String,default:""},confirmLabel:{type:String,default:""},variant:{type:String,default:"primary",validator:e=>["primary","critical"].includes(e)},required:{type:Boolean,default:!0},minLength:{type:Number,default:0},maxlength:{type:Number,default:1e3},presets:{type:Array,default:()=>[]},initial:{type:String,default:""},busy:{type:Boolean,default:!1},error:{type:String,default:null},canConfirm:{type:Boolean,default:!0},size:{type:String,default:"small"}},data(){return{reason:this.initial,preset:null}},computed:{fieldLabel(){return this.label?this.label:this.$tc(this.required?"ldd-design.reasonModal.labelRequired":"ldd-design.reasonModal.label")},ready(){const e=this.reason.trim().length;return!this.busy&&this.canConfirm&&(!this.required||e>0)&&e>=this.minLength}},methods:{choose(e){this.preset=this.preset===e.value?null:e.value,this.preset&&(this.reason=e.text||e.label)},confirm(){this.ready&&this.$emit("confirm",{reason:this.reason.trim(),preset:this.preset})},close(){this.busy||this.$emit("close")}}};export{t as default};
