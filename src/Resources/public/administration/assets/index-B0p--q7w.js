import{B as t}from"./constants-Bt6isPP2.js";const l={template:`
<sw-modal :title="$tc('ld-opus.problem.title', 0, { number: jobNumber, station: stationName })" variant="small" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.problem.text') }}</p>
    <mt-select
        v-model="reasonCode"
        :label="$tc('ld-opus.problem.reason')"
        :help-text="$tc('ld-opus.problem.reasonHelp')"
        :options="reasonOptions"
        required
    />
    <mt-textarea
        v-model="note"
        :label="$tc(reasonCode === 'other' ? 'ld-opus.problem.noteRequired' : 'ld-opus.problem.note')"
        :help-text="$tc('ld-opus.problem.noteHelp')"
        :placeholder="$tc('ld-opus.problem.notePlaceholder')"
        :error="error ? { detail: error } : null"
        :maxlength="1000"
        :required="reasonCode === 'other'"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="critical" size="small" :disabled="busy || !canSubmit" @click="$emit('confirm', { reasonCode, note: note.trim() || null })">
            {{ $tc('ld-opus.problem.button') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","confirm"],props:{jobNumber:{type:String,required:!0},stationName:{type:String,required:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null}},data(){return{reasonCode:null,note:""}},computed:{reasonOptions(){return t.map(e=>({value:e,label:this.$tc(`ld-opus.problem.reasons.${e}`)}))},canSubmit(){return!!this.reasonCode&&(this.reasonCode!=="other"||this.note.trim()!=="")}}};export{l as default};
