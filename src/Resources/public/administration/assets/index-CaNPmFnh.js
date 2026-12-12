import{B as i}from"./constants-_LMzsqjQ.js";const r={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.problem.title', 0, { number: jobNumber, station: stationName })" :variant="checklist ? 'default' : 'small'" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.problem.text') }}</p>
    <mt-select
        v-model="reasonCode"
        :label="$tc('ld-opus.problem.reason')"
        :help-text="$tc('ld-opus.problem.reasonHelp')"
        :options="reasonOptions"
        required
    />

    <fieldset v-if="reasonCode === 'check_failed' && checklist" class="lu-problem__checks">
        <legend>{{ $tc('ld-opus.checklist.deviateWhich') }} <sw-help-text :text="$tc('ld-opus.checklist.deviateWhichHelp')" /></legend>
        <mt-checkbox
            v-for="item in checklist.items"
            :key="item.key"
            :checked="checkKeys.includes(item.key)"
            :label="item.type === 'text' ? item.label : item.label + ': ' + (item.expectedLabel || '–')"
            :help-text="$tc('ld-opus.checklist.deviateItemHelp')"
            @update:checked="toggleKey(item.key, $event)"
        />
        <p v-if="hints.length" class="lu-problem__hint">
            <mt-icon name="regular-shuffle" size="12px" />
            {{ $tc('ld-opus.checklist.hintAfterBlock', 0, { target: hints.join(', ') }) }}
        </p>
    </fieldset>

    <mt-textarea
        v-model="note"
        :label="$tc(reasonCode === 'other' ? 'ld-opus.problem.noteRequired' : 'ld-opus.problem.note')"
        :help-text="$tc(reasonCode === 'check_failed' ? 'ld-opus.checklist.noteHelp' : 'ld-opus.problem.noteHelp')"
        :placeholder="$tc(reasonCode === 'check_failed' ? 'ld-opus.checklist.notePlaceholder' : 'ld-opus.problem.notePlaceholder')"
        :error="error ? { detail: error } : null"
        :maxlength="1000"
        :required="reasonCode === 'other'"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="critical" size="small" :disabled="busy || !canSubmit" @click="submit">
            {{ $tc('ld-opus.problem.button') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{jobNumber:{type:String,required:!0},stationName:{type:String,required:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null},checklist:{type:Object,default:null},presetKeys:{type:Array,default:null}},data(){return{reasonCode:this.presetKeys&&this.checklist?"check_failed":null,note:"",checkKeys:[...this.presetKeys||[]]}},computed:{reasonOptions(){return(this.checklist?["check_failed",...i]:i).map(e=>({value:e,label:this.$tc(`ld-opus.problem.reasons.${e}`)}))},hints(){var e;const t=new Map;return(((e=this.checklist)==null?void 0:e.items)||[]).filter(s=>this.checkKeys.includes(s.key)&&s.rerouteHint).forEach(s=>{var o;const l=s.rerouteHint;t.set(((o=l.station)==null?void 0:o.id)||l.processId,l.station?`${l.processLabel} (${l.station.name})`:l.processLabel)}),[...t.values()]},canSubmit(){return this.reasonCode?this.reasonCode==="check_failed"?this.checkKeys.length>0:this.reasonCode!=="other"||this.note.trim()!=="":!1}},methods:{toggleKey(t,e){this.checkKeys=e?[...new Set([...this.checkKeys,t])]:this.checkKeys.filter(s=>s!==t)},submit(){var e;const t=this.reasonCode==="check_failed";this.$emit("confirm",{reasonCode:this.reasonCode,note:this.note.trim()||null,checkKeys:t?this.checkKeys:null,rerouteHint:t&&((e=this.checklist.items.find(s=>{var l;return this.checkKeys.includes(s.key)&&((l=s.rerouteHint)==null?void 0:l.station)}))==null?void 0:e.rerouteHint)||null})}}};export{r as default};
