const t={template:`
<div class="ldd-next-step" :class="[lddDesignClass, { 'is--compact': compact, 'is--truncate': truncate }]">
    <mt-button
        v-for="step in openSubsteps"
        :key="step.key"
        size="small"
        variant="secondary"
        class="ldd-next-step__sub"
        :disabled="busy || !!step.disabled"
        @click="$emit('substep', step.key)"
    >
        <mt-icon v-if="step.icon" :name="step.icon" size="12px" />
        {{ step.label }}
    </mt-button>
    <mt-button
        size="small"
        variant="primary"
        class="ldd-next-step__main is--main"
        :disabled="busy || blocked || !!disabled"
        :is-loading="busy"
        v-tooltip="{ message: tooltipText, disabled: !tooltipText, showOnDisabledElements: true }"
        @click="start"
    >
        <mt-icon :name="final ? 'regular-checkmark' : 'regular-long-arrow-right'" size="12px" />
        <span class="ldd-next-step__label">{{ buttonText }}</span>
    </mt-button>

    <ldd-reason-modal
        v-if="open"
        :title="dialogTitle"
        :text="dialogText"
        :confirm-label="confirmText"
        :required="noteRequired"
        :label="$tc('ldd-design.nextStep.note')"
        :can-confirm="checksOk && canConfirm"
        :busy="busy"
        :error="error"
        @confirm="confirm"
        @close="open = false"
    >
        <p v-if="outbound" class="ldd-next-step__outbound" role="alert">
            <mt-icon name="regular-envelope" size="14px" />
            <span>{{ $tc('ldd-design.nextStep.outbound', 0, { recipient: outbound }) }}</span>
        </p>
        <fieldset v-if="checks.length" class="ldd-next-step__checks">
            <legend>{{ $tc('ldd-design.nextStep.checks') }}</legend>
            <label v-for="check in checks" :key="check.key" class="ldd-next-step__check">
                <input v-model="checked[check.key]" type="checkbox" />
                <span>{{ check.label }}<em v-if="check.required !== false"> *</em></span>
            </label>
        </fieldset>
        <slot name="checks" />
        <fieldset v-if="choices.length > 1" class="ldd-next-step__targets">
            <legend>{{ $tc('ldd-design.nextStep.target') }}</legend>
            <label v-for="choice in choices" :key="choice.id" class="ldd-next-step__target">
                <input v-model="chosen" type="radio" :value="choice.id" />
                <span>{{ choice.label }}<em v-if="choice.id === 'default'"> {{ $tc('ldd-design.nextStep.default') }}</em></span>
            </label>
        </fieldset>
    </ldd-reason-modal>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["next","substep"],props:{next:{type:Object,required:!0},targets:{type:Array,default:()=>[]},checks:{type:Array,default:()=>[]},substeps:{type:Array,default:()=>[]},requiresSubsteps:{type:Boolean,default:!1},text:{type:String,default:""},reasonRequired:{type:Boolean,default:!1},compact:{type:Boolean,default:!1},truncate:{type:Boolean,default:!1},busy:{type:Boolean,default:!1},disabled:{type:Boolean,default:!1},error:{type:String,default:null},canConfirm:{type:Boolean,default:!0},outbound:{type:String,default:""},consequence:{type:String,default:""},dialog:{type:Boolean,default:!1}},data(){return{open:!1,checked:{},chosen:"default"}},computed:{final(){var e;return!!((e=this.next)!=null&&e.final)},label(){var e;return((e=this.next)==null?void 0:e.label)||""},dialogText(){const e=this.consequence||(this.final||!this.label?"":this.$tc("ldd-design.nextStep.after",0,{station:this.label}));return[this.text,e].filter(Boolean).join(" ")},buttonText(){return this.final?this.$tc("ldd-design.nextStep.finish"):this.compact?this.$tc("ldd-design.nextStep.short"):this.$tc("ldd-design.nextStep.to",0,{station:this.label})},dialogTitle(){return this.final?this.$tc("ldd-design.nextStep.finish"):this.$tc("ldd-design.nextStep.to",0,{station:this.label})},confirmText(){const e=this.choice;return e&&e.id!=="default"?this.$tc("ldd-design.nextStep.to",0,{station:e.label}):this.dialogTitle},openSubsteps(){return this.substeps.filter(e=>!e.done)},blocked(){return this.requiresSubsteps&&this.openSubsteps.length>0},tooltipText(){return this.blocked?this.$tc("ldd-design.nextStep.firstDo",0,{step:this.openSubsteps[0].label}):(this.compact||this.truncate)&&!this.final?this.$tc("ldd-design.nextStep.to",0,{station:this.label}):""},choices(){return[{id:"default",label:this.label||this.$tc("ldd-design.nextStep.finish")},...this.targets.map(e=>({id:e.key,label:e.label||e.key,target:e}))]},choice(){return this.choices.find(e=>e.id===this.chosen)||this.choices[0]},deviates(){return this.choice.id!=="default"},noteRequired(){var e;return this.reasonRequired||this.deviates&&((e=this.choice.target)==null?void 0:e.reasonRequired)!==!1},checksOk(){return this.checks.every(e=>e.required===!1||this.checked[e.key])},needsDialog(){return this.dialog||!!this.outbound||this.checks.length>0||!!this.$slots.checks||this.targets.length>0||this.reasonRequired}},methods:{closeDialog(){this.open=!1},start(){if(!this.needsDialog){this.$emit("next",{target:null,reason:"",checks:{}});return}this.chosen="default",this.checked={},this.open=!0},confirm({reason:e}){this.$emit("next",{target:this.deviates?this.choice.target:null,reason:e,checks:{...this.checked}})}}};export{t as default};
