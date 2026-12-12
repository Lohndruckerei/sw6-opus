import{v as p,a as u,T as a,d as c,e as d}from"./constants-_LMzsqjQ.js";const m={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc(pickup ? 'ld-opus.shipping.finish.titlePickup' : 'ld-opus.shipping.finish.title', 0, { label: group.label })"
    :variant="hasChecklist ? 'large' : 'default'" @modal-close="$emit('close')">
    <p class="lu-finish__text">
        {{ $tc(pickup ? 'ld-opus.shipping.finish.textPickup' : 'ld-opus.shipping.finish.text', active.length, { n: active.length }) }}
    </p>

    <section
        v-for="job in active"
        :key="job.jobId"
        class="lu-shipment-modal__line"
        :class="{ 'is--missing': missingFor(job).length }"
        :aria-label="job.jobNumber"
    >
        <h3 class="lu-shipment-modal__line-title">
            <span>{{ job.jobNumber }} · {{ job.lineItemLabel }}</span>
            <span class="ldd-muted">{{ inGroupText(job) }}</span>
        </h3>

        <template v-if="groupQuantity(job) > 1">
            <mt-number-field
                :model-value="quantities[job.jobId]"
                number-type="int"
                :min="1"
                :max="groupQuantity(job)"
                :label="$tc('ld-opus.shipping.finish.quantity')"
                :help-text="$tc('ld-opus.shipping.finish.quantityHelp', 0, { max: groupQuantity(job) })"
                :error="quantityError(job) ? { detail: quantityError(job) } : null"
                :disabled="busy"
                @update:model-value="setQuantity(job, $event)"
            />
            <p v-if="isPartial(job)" class="ldd-muted lu-shipment-modal__hint lu-shipment-modal__partial">
                <mt-icon name="regular-boxes" size="12px" />
                {{ $tc(pickup ? 'ld-opus.shipping.finish.partialPickup' : 'ld-opus.shipping.finish.partial', 0, { n: quantities[job.jobId], rest: groupQuantity(job) - quantities[job.jobId] }) }}
            </p>
        </template>

        <template v-if="job.checklist">
            <h4 class="lu-finish__checklist-title">
                <mt-icon name="regular-check-square" size="16px" /> {{ $tc('ld-opus.checklist.title') }}
                <ldd-chip v-if="job.checklist.required" color="c1" :label="$tc('ld-opus.checklist.requiredChip')" :title="$tc('ld-opus.checklist.requiredHelp')" />
            </h4>
            <lu-checklist
                :model-value="checked[job.stepId] || []"
                :checklist="checklistFor(job)"
                :step-id="draftKey(job)"
                :disabled="busy"
                @update:model-value="setChecked(job, $event)"
                @deviate="$emit('deviate', { job, keys: $event })"
            />
            <p v-if="missingFor(job).length" class="lu-shipment-modal__missing">
                <mt-icon name="regular-times-circle" size="12px" />
                {{ $tc('ld-opus.shipping.finish.missing', 0, { items: missingFor(job).join(', ') }) }}
            </p>
        </template>
    </section>

    <template v-if="!pickup">
        <mt-textarea
            v-model="codesText"
            :label="$tc('ld-opus.shipping.finish.codes')"
            :help-text="$tc('ld-opus.shipping.finish.codesHelp')"
            :placeholder="$tc('ld-opus.shipping.finish.codesPlaceholder')"
            :error="codesError ? { detail: codesError } : null"
            :disabled="busy"
        />
        <p class="ldd-muted lu-shipment-modal__hint">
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
    <p v-else class="ldd-muted lu-shipment-modal__hint">
        <mt-icon name="regular-info-circle" size="12px" /> {{ $tc(vectura ? 'ld-opus.shipping.finish.pickupHint' : 'ld-opus.shipping.finish.pickupHintNoVectura') }}
    </p>

    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.shipping.finish.note')"
        :help-text="$tc('ld-opus.shipping.finish.noteHelp')"
        :placeholder="$tc('ld-opus.shipping.finish.notePlaceholder')"
        :maxlength="1000"
        :disabled="busy"
    />

    <mt-banner v-if="error" variant="critical" :title="$tc(missingSteps.length ? 'ld-opus.shipping.finish.checklistTitle' : 'ld-opus.shipping.finish.failedTitle')">
        {{ error }}
        <ul v-if="vecturaErrors.length" class="lu-shipment-modal__errors">
            <li v-for="(e, index) in vecturaErrors" :key="index">
                {{ errorText(e) }} <code v-if="errorText(e) !== e.code" class="ldd-muted">{{ e.code }}</code>
                <small v-if="errorDetail(e)" class="lu-vectura-detail">{{ errorDetail(e) }}</small>
            </li>
        </ul>
    </mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button
            v-tooltip="{ message: blockedText, disabled: !blockedText }"
            variant="primary"
            size="small"
            :disabled="busy || !!codesError || !!blockedText"
            @click="submit"
        >
            <mt-icon :name="pickup ? 'regular-checkmark-s' : 'regular-truck'" size="14px" />
            {{ $tc(pickup ? 'ld-opus.shipping.pickupButton' : 'ld-opus.shipping.finishButton') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm","deviate"],props:{group:{type:Object,required:!0},pickup:{type:Boolean,default:!1},vectura:{type:Boolean,default:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null},vecturaErrors:{type:Array,default:()=>[]},missingSteps:{type:Array,default:()=>[]}},data(){const t={};return this.group.jobs.forEach(e=>{t[e.jobId]=e.groupQuantity??e.quantity}),{codesText:"",notifyCustomer:!0,note:"",quantities:t,checked:{}}},computed:{active(){return this.group.jobs.filter(t=>t.jobStatus!=="cancelled")},hasChecklist(){return this.active.some(t=>t.checklist)},codes(){return d(this.codesText)},codesError(){if(this.codes.length>a)return this.$tc("ld-opus.shipping.finish.codesTooMany",0,{max:a});const t=this.codes.find(e=>e.length>c);return t?this.$tc("ld-opus.shipping.finish.codesTooLong",0,{code:t,max:c}):null},blockedText(){return this.active.some(e=>this.quantityError(e))?this.$tc("ld-opus.shipping.finish.quantityBlocked"):this.active.some(e=>{var i;return((i=e.checklist)==null?void 0:i.required)&&e.checklist.items.some(l=>!(this.checked[e.stepId]||[]).includes(l.key))})?this.$tc("ld-opus.checklist.finishBlocked"):null}},methods:{errorText(t){return u(this.$tc.bind(this),t,{withDetail:!1})},errorDetail(t){return p(this.$tc.bind(this),t,[this.error])},groupQuantity(t){return t.groupQuantity??t.quantity},inGroupText(t){const e=this.groupQuantity(t);return e===t.quantity?this.$tc("ld-opus.shipping.job.quantity",e,{n:e}):this.$tc("ld-opus.shipping.job.quantityOf",e,{n:e,total:t.quantity})},setQuantity(t,e){this.quantities={...this.quantities,[t.jobId]:e}},quantityError(t){const e=this.quantities[t.jobId],i=this.groupQuantity(t);return!Number.isInteger(e)||e<1||e>i?this.$tc("ld-opus.shipping.finish.quantityInvalid",0,{max:i}):null},isPartial(t){return!this.quantityError(t)&&this.quantities[t.jobId]<this.groupQuantity(t)},draftKey(t){return`${this.group.id}:${t.stepId}`},setChecked(t,e){this.checked={...this.checked,[t.stepId]:e}},checklistFor(t){if(!this.isPartial(t))return t.checklist;const e=this.quantities[t.jobId];return{...t.checklist,items:t.checklist.items.map(i=>i.type!=="quantity"?i:i.motif?{...i,expected:null,expectedLabel:this.$tc("ld-opus.shipping.finish.partialLabel")}:{...i,expected:e,expectedLabel:this.$tc("ld-opus.shipping.finish.expectedPieces",e,{n:e})})}},missingFor(t){var s;const e=this.missingSteps.find(n=>n.stepId===t.stepId);if(!e)return[];const i=this.checked[t.stepId]||[],l=((s=t.checklist)==null?void 0:s.items)||[];return e.missing.filter(n=>!i.includes(n)).map(n=>{var o;return((o=l.find(r=>r.key===n))==null?void 0:o.label)||n})},submit(){const t=this.note.trim()||null,e=this.active.filter(s=>this.isPartial(s)).map(s=>({jobId:s.jobId,quantity:this.quantities[s.jobId]})),i=this.active.filter(s=>s.checklist).map(s=>({stepId:s.stepId,checklist:[...this.checked[s.stepId]||[]]})),l={...e.length?{quantities:e}:{},...i.length?{checklists:i}:{}};if(this.pickup){this.$emit("confirm",{note:t,...l});return}this.$emit("confirm",{trackingCodes:this.codes,notifyCustomer:this.vectura?this.notifyCustomer:!1,note:t,...l})}}};export{m as default};
