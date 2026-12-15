const e={template:`
<ldd-reason-modal
    class="lu-modal"
    :title="title"
    :text="text"
    :label="label"
    :help-text="help"
    :placeholder="placeholder"
    :confirm-label="button"
    :variant="variant === 'critical' ? 'critical' : 'primary'"
    :required="required"
    :busy="busy"
    :error="error"
    @confirm="({ reason }) => $emit('confirm', reason || null)"
    @close="$emit('close')"
/>`,emits:["close","confirm"],props:{title:{type:String,required:!0},text:{type:String,required:!0},label:{type:String,required:!0},help:{type:String,required:!0},placeholder:{type:String,default:""},button:{type:String,required:!0},variant:{type:String,default:"primary"},required:{type:Boolean,default:!1},busy:{type:Boolean,default:!1},error:{type:String,default:null}}};export{e as default};
