import{B as c}from"./constants-_LMzsqjQ.js";const i={template:`
<ldd-reason-modal
    class="lu-modal"
    :title="$tc('ld-opus.problem.title', 0, { number: jobNumber, station: stationName })"
    :text="$tc('ld-opus.problem.text')"
    :label="$tc(reasonCode === 'other' ? 'ld-opus.problem.noteRequired' : 'ld-opus.problem.note')"
    :help-text="$tc(reasonCode === 'check_failed' ? 'ld-opus.checklist.noteHelp' : 'ld-opus.problem.noteHelp')"
    :placeholder="$tc(reasonCode === 'check_failed' ? 'ld-opus.checklist.notePlaceholder' : 'ld-opus.problem.notePlaceholder')"
    :confirm-label="$tc(holdJob ? 'ld-opus.problem.button' : 'ld-opus.problem.buttonReport')"
    variant="critical"
    :size="checklist ? 'default' : 'small'"
    :required="reasonCode === 'other'"
    :can-confirm="canSubmit"
    :busy="busy"
    :error="error"
    @confirm="submit"
    @close="$emit('close')"
>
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
</ldd-reason-modal>`,emits:["close","confirm"],props:{jobNumber:{type:String,required:!0},stationName:{type:String,required:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null},checklist:{type:Object,default:null},presetKeys:{type:Array,default:null},alreadyBlocked:{type:Boolean,default:!1},workspaces:{type:Array,default:null}},data(){return{reasonCode:this.presetKeys&&this.checklist?"check_failed":null,checkKeys:[...this.presetKeys||[]],holdJob:!this.alreadyBlocked,workspaceId:null}},computed:{holdLocked(){return this.alreadyBlocked},workspaceOptions(){return(this.workspaces||[]).map(e=>({value:e.id,label:e.name}))},reasonOptions(){return(this.checklist?["check_failed",...c]:c).map(t=>({value:t,label:this.$tc(`ld-opus.problem.reasons.${t}`)}))},hints(){var t;const e=new Map;return(((t=this.checklist)==null?void 0:t.items)||[]).filter(l=>this.checkKeys.includes(l.key)&&l.rerouteHint).forEach(l=>{var s;const o=l.rerouteHint;e.set(((s=o.station)==null?void 0:s.id)||o.processId,o.station?`${o.processLabel} (${o.station.name})`:o.processLabel)}),[...e.values()]},canSubmit(){return this.reasonCode?this.reasonCode!=="check_failed"||this.checkKeys.length>0:!1}},methods:{toggleKey(e,t){this.checkKeys=t?[...new Set([...this.checkKeys,e])]:this.checkKeys.filter(l=>l!==e)},submit({reason:e}){var l;const t=this.reasonCode==="check_failed";this.$emit("confirm",{reasonCode:this.reasonCode,note:e||null,checkKeys:t?this.checkKeys:null,holdJob:this.holdJob&&!this.alreadyBlocked,workspaceId:this.workspaceId||null,rerouteHint:t&&this.holdJob&&((l=this.checklist.items.find(o=>{var s;return this.checkKeys.includes(o.key)&&((s=o.rerouteHint)==null?void 0:s.station)}))==null?void 0:l.rerouteHint)||null})}}};export{i as default};
