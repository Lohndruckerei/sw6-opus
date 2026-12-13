import{B as c}from"./constants-_LMzsqjQ.js";const i={template:`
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
    <mt-checkbox
        v-model:checked="holdJob"
        class="lu-problem__hold"
        :label="$tc('ld-opus.problem.holdJob')"
        :help-text="$tc(holdLocked ? 'ld-opus.problem.holdJobLocked' : 'ld-opus.problem.holdJobHelp')"
        :disabled="holdLocked"
    />
    <mt-select
        v-if="workspaces && workspaces.length"
        v-model="workspaceId"
        :label="$tc('ld-opus.problem.workspace')"
        :help-text="$tc('ld-opus.problem.workspaceHelp')"
        :placeholder="$tc('ld-opus.problem.workspaceDefault')"
        :options="workspaceOptions"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="critical" size="small" :disabled="busy || !canSubmit" @click="submit">
            {{ $tc(holdJob ? 'ld-opus.problem.button' : 'ld-opus.problem.buttonReport') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{jobNumber:{type:String,required:!0},stationName:{type:String,required:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null},checklist:{type:Object,default:null},presetKeys:{type:Array,default:null},alreadyBlocked:{type:Boolean,default:!1},workspaces:{type:Array,default:null}},data(){return{reasonCode:this.presetKeys&&this.checklist?"check_failed":null,note:"",checkKeys:[...this.presetKeys||[]],holdJob:!this.alreadyBlocked,workspaceId:null}},computed:{holdLocked(){return this.alreadyBlocked},workspaceOptions(){return(this.workspaces||[]).map(e=>({value:e.id,label:e.name}))},reasonOptions(){return(this.checklist?["check_failed",...c]:c).map(t=>({value:t,label:this.$tc(`ld-opus.problem.reasons.${t}`)}))},hints(){var t;const e=new Map;return(((t=this.checklist)==null?void 0:t.items)||[]).filter(l=>this.checkKeys.includes(l.key)&&l.rerouteHint).forEach(l=>{var s;const o=l.rerouteHint;e.set(((s=o.station)==null?void 0:s.id)||o.processId,o.station?`${o.processLabel} (${o.station.name})`:o.processLabel)}),[...e.values()]},canSubmit(){return this.reasonCode?this.reasonCode==="check_failed"?this.checkKeys.length>0:this.reasonCode!=="other"||this.note.trim()!=="":!1}},methods:{toggleKey(e,t){this.checkKeys=t?[...new Set([...this.checkKeys,e])]:this.checkKeys.filter(l=>l!==e)},submit(){var t;const e=this.reasonCode==="check_failed";this.$emit("confirm",{reasonCode:this.reasonCode,note:this.note.trim()||null,checkKeys:e?this.checkKeys:null,holdJob:this.holdJob&&!this.alreadyBlocked,workspaceId:this.workspaceId||null,rerouteHint:e&&this.holdJob&&((t=this.checklist.items.find(l=>{var o;return this.checkKeys.includes(l.key)&&((o=l.rerouteHint)==null?void 0:o.station)}))==null?void 0:t.rerouteHint)||null})}}};export{i as default};
