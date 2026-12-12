const a={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.addStep.title', 0, { number: job.jobNumber })" variant="small" @modal-close="$emit('close')">
    <mt-select
        v-model="stationId"
        :label="$tc('ld-opus.addStep.station')"
        :help-text="$tc('ld-opus.addStep.stationHelp')"
        :options="stationOptions"
        :error="errors.stationId ? { detail: errors.stationId } : null"
        required
    />
    <mt-select
        v-model="position"
        :label="$tc('ld-opus.addStep.position')"
        :help-text="$tc('ld-opus.addStep.positionHelp')"
        :options="positionOptions"
        :error="errors.position ? { detail: errors.position } : null"
        required
    />
    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.addStep.note')"
        :help-text="$tc('ld-opus.addStep.noteHelp')"
        :maxlength="1000"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !stationId || !position" @click="$emit('confirm', { stationId, position, note: note.trim() || null })">
            {{ $tc('ld-opus.addStep.button') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{job:{type:Object,required:!0},stations:{type:Array,default:()=>[]},busy:{type:Boolean,default:!1},errors:{type:Object,default:()=>({})}},data(){return{stationId:null,position:null,note:""}},computed:{firstFree(){const t=this.job.steps.filter(e=>e.status!=="waiting").map(e=>e.position);return(t.length?Math.max(...t):0)+1},stationOptions(){return this.stations.filter(t=>t.active).map(t=>({value:t.id,label:`${t.name} (${t.shortName})`}))},positionOptions(){var e,i;const t=[];for(let o=this.firstFree;o<=this.job.steps.length+1;o+=1){const s=this.job.steps.find(l=>l.position===o);t.push({value:o,label:s?this.$tc("ld-opus.addStep.before",0,{pos:o,station:((e=s.station)==null?void 0:e.name)||((i=s.process)==null?void 0:i.label)||"–"}):this.$tc("ld-opus.addStep.atEnd",0,{pos:o})})}return t}},created(){var t;this.position=((t=this.positionOptions[0])==null?void 0:t.value)??null}};export{a as default};
