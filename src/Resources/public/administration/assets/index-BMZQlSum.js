import{l as a,r as s}from"./job-kinds-Cmd1-9Go.js";import"./ld-opus-Cauu2gk9.js";import"./opus-api-BUSCD-Ik.js";const o={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.replacement.title', 0, { number: job.jobNumber })" variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.replacement.text') }}</p>

    <mt-textarea
        v-model="reason"
        :label="$tc('ld-opus.replacement.reason')"
        :help-text="$tc('ld-opus.replacement.reasonHelp')"
        :placeholder="$tc('ld-opus.replacement.reasonPlaceholder')"
        :maxlength="1000"
        :error="errors.reason ? { detail: errors.reason } : null"
        :disabled="busy"
        required
    />

    <div class="lu-replacement-modal__row">
        <mt-number-field
            v-model="quantity"
            number-type="int"
            :min="1"
            :max="1000000"
            :label="$tc('ld-opus.replacement.quantity')"
            :help-text="$tc('ld-opus.replacement.quantityHelp', 0, { n: defaultQuantity })"
            :error="errors.quantity ? { detail: errors.quantity } : null"
            :disabled="busy"
            required
        />
        <mt-select
            v-model="kind"
            :label="$tc('ld-opus.replacement.kind')"
            :help-text="$tc('ld-opus.replacement.kindHelp')"
            :options="kindOptions"
            :error="errors.kind ? { detail: errors.kind } : null"
            :disabled="busy"
            required
        />
    </div>

    <div class="lu-replacement-modal__row">
        <mt-datepicker
            v-model="dueDate"
            date-type="date"
            :label="$tc('ld-opus.replacement.dueDate')"
            :help-text="$tc('ld-opus.replacement.dueDateHelp')"
            :error="errors.dueDate ? { detail: errors.dueDate } : null"
            :disabled="busy"
        />
        <mt-checkbox
            :checked="express"
            @update:checked="express = $event"
            :label="$tc('ld-opus.replacement.express')"
            :help-text="$tc('ld-opus.replacement.expressHelp')"
            :disabled="busy"
        />
    </div>

    <p class="ldd-muted lu-replacement-modal__hint">
        <mt-icon name="regular-info-circle" size="12px" /> {{ $tc('ld-opus.replacement.dataHint', 0, { number: previewNumber }) }}
    </p>
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !valid" @click="submit">
            <mt-icon name="regular-repeat" size="14px" /> {{ $tc('ld-opus.replacement.button') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{job:{type:Object,required:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null},errors:{type:Object,default:()=>({})}},data(){return{reason:"",quantity:null,kind:"ND",dueDate:null,express:!1}},computed:{defaultQuantity(){var e,t;return((e=this.job.replacement)==null?void 0:e.quantity)||((t=this.job.lineItem)==null?void 0:t.quantity)||1},kindOptions(){return s().map(e=>({value:e.code,label:`${e.label} (${e.code})`}))},valid(){return this.reason.trim().length>=3&&Number(this.quantity)>=1&&!!this.kind},previewNumber(){return`${this.kind||"ND"}_${this.job.baseNumber||this.job.jobNumber}`}},created(){this.quantity=this.defaultQuantity,this.express=!!this.job.express,a()},methods:{day(e){if(!e)return null;if(/^\d{4}-\d{2}-\d{2}$/.test(e))return e;const t=new Date(e);if(Number.isNaN(t.getTime()))return null;const r=l=>String(l).padStart(2,"0");return`${t.getFullYear()}-${r(t.getMonth()+1)}-${r(t.getDate())}`},submit(){this.$emit("confirm",{reason:this.reason.trim(),quantity:Number(this.quantity),kind:this.kind==="ND"?null:this.kind,dueDate:this.day(this.dueDate),express:this.express===!!this.job.express?null:this.express})}}};export{o as default};
