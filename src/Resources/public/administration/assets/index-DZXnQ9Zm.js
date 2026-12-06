import{v as o,T as t,d as i,e as l}from"./constants-Dqx_W2tl.js";const p={template:`
<sw-modal :title="$tc(pickup ? 'ld-opus.shipping.finish.titlePickup' : 'ld-opus.shipping.finish.title', 0, { label: group.label })"
    variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">
        {{ $tc(pickup ? 'ld-opus.shipping.finish.textPickup' : 'ld-opus.shipping.finish.text', active.length, { n: active.length }) }}
    </p>
    <ul class="lu-shipment-modal__list">
        <li v-for="job in active" :key="job.jobId">{{ job.jobNumber }} · {{ job.lineItemLabel }}</li>
    </ul>

    <template v-if="!pickup">
        <mt-textarea
            v-model="codesText"
            :label="$tc('ld-opus.shipping.finish.codes')"
            :help-text="$tc('ld-opus.shipping.finish.codesHelp')"
            :placeholder="$tc('ld-opus.shipping.finish.codesPlaceholder')"
            :error="codesError ? { detail: codesError } : null"
            :disabled="busy"
        />
        <p class="lu-muted lu-shipment-modal__hint">
            <template v-if="codes.length">
                {{ $tc('ld-opus.shipping.finish.codesCount', codes.length, { n: codes.length }) }}
                <code v-for="code in codes" :key="code" class="lu-shipment__code">{{ code }}</code>
            </template>
            <template v-else>{{ $tc('ld-opus.shipping.finish.codesNone') }}</template>
        </p>

        <mt-checkbox
            v-if="vectura"
            :checked="notifyCustomer"
            @update:checked="notifyCustomer = $event"
            :label="$tc('ld-opus.shipping.finish.notify')"
            :help-text="$tc('ld-opus.shipping.finish.notifyHelp')"
            :disabled="busy"
        />
        <mt-banner v-else variant="info" :title="$tc('ld-opus.shipping.finish.noVecturaTitle')">
            {{ $tc('ld-opus.shipping.finish.noVecturaText') }}
        </mt-banner>
    </template>
    <p v-else class="lu-muted lu-shipment-modal__hint">
        <mt-icon name="regular-info-circle" size="12px" /> {{ $tc('ld-opus.shipping.finish.pickupHint') }}
    </p>

    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.shipping.finish.note')"
        :help-text="$tc('ld-opus.shipping.finish.noteHelp')"
        :placeholder="$tc('ld-opus.shipping.finish.notePlaceholder')"
        :maxlength="1000"
        :disabled="busy"
    />

    <mt-banner v-if="error" variant="critical" :title="$tc('ld-opus.shipping.finish.failedTitle')">
        {{ error }}
        <ul v-if="vecturaErrors.length" class="lu-shipment-modal__errors">
            <li v-for="(e, index) in vecturaErrors" :key="index">{{ errorText(e) }} <code v-if="errorText(e) !== e.code" class="lu-muted">{{ e.code }}</code></li>
        </ul>
    </mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !!codesError" @click="submit">
            <mt-icon :name="pickup ? 'regular-checkmark-s' : 'regular-truck'" size="14px" />
            {{ $tc(pickup ? 'ld-opus.shipping.pickupButton' : 'ld-opus.shipping.finishButton') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","confirm"],props:{group:{type:Object,required:!0},pickup:{type:Boolean,default:!1},vectura:{type:Boolean,default:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null},vecturaErrors:{type:Array,default:()=>[]}},data(){return{codesText:"",notifyCustomer:!0,note:""}},computed:{active(){return this.group.jobs.filter(e=>e.jobStatus!=="cancelled")},codes(){return l(this.codesText)},codesError(){if(this.codes.length>t)return this.$tc("ld-opus.shipping.finish.codesTooMany",0,{max:t});const e=this.codes.find(s=>s.length>i);return e?this.$tc("ld-opus.shipping.finish.codesTooLong",0,{code:e,max:i}):null}},methods:{errorText(e){return o(this.$tc.bind(this),e)},submit(){const e=this.note.trim()||null;if(this.pickup){this.$emit("confirm",{note:e});return}this.$emit("confirm",{trackingCodes:this.codes,notifyCustomer:this.vectura?this.notifyCustomer:!1,note:e})}}};export{p as default};
