const e={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="small" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ text }}</p>
    <mt-textarea
        v-model="value"
        :label="label"
        :help-text="help"
        :placeholder="placeholder"
        :error="error ? { detail: error } : null"
        :maxlength="1000"
        :required="required"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button :variant="variant" size="small" :disabled="busy || (required && !value.trim())" @click="$emit('confirm', value.trim() || null)">
            {{ button }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{title:{type:String,required:!0},text:{type:String,required:!0},label:{type:String,required:!0},help:{type:String,required:!0},placeholder:{type:String,default:""},button:{type:String,required:!0},variant:{type:String,default:"primary"},required:{type:Boolean,default:!1},busy:{type:Boolean,default:!1},error:{type:String,default:null}},data(){return{value:""}}};export{e as default};
