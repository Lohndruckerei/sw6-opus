const n={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.machine.assignTitle', 0, { number: jobNumber, process: processLabel })" @modal-close="$emit('close')">
    <p class="ldd-muted">{{ $tc('ld-opus.machine.assignText') }}</p>
    <p v-if="!options.length" class="ldd-muted">{{ $tc('ld-opus.machine.noStations') }}</p>
    <div v-else class="lu-assign-station" role="radiogroup" :aria-label="$tc('ld-opus.machine.station')">
        <label v-for="station in options" :key="station.id" class="lu-assign-station__option" :class="{ 'is--active': selected === station.id }">
            <input v-model="selected" type="radio" name="lu-assign-station" :value="station.id">
            <span class="ldd-sicon"><mt-icon :name="station.icon || 'regular-cog'" size="16px" /></span>
            <span class="lu-assign-station__name">
                <strong>{{ station.name }}</strong>
                <small v-if="station.id === step.station?.id" class="ldd-muted">{{ $tc('ld-opus.machine.current') }}</small>
            </span>
            <ldd-status v-if="candidate(station)" :state="candidateState(candidate(station))" :label="$tc('ld-opus.machine.results.' + candidate(station).result)" />
        </label>
    </div>
    <mt-banner v-if="warning" variant="attention">{{ warning }}</mt-banner>
    <mt-textarea v-model="reason" :label="$tc('ld-opus.machine.reason')" :help-text="$tc('ld-opus.machine.reasonHelp')"
        :placeholder="$tc('ld-opus.machine.reasonPlaceholder')" :maxlength="1000" />
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !selected || selected === step.station?.id" @click="$emit('confirm', { stationId: selected, reason: reason.trim() || null })">
            {{ $tc('ld-opus.machine.assignButton') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{jobNumber:{type:String,required:!0},step:{type:Object,required:!0},stations:{type:Array,default:()=>[]},busy:{type:Boolean,default:!1},error:{type:String,default:null}},data(){var t;return{selected:((t=this.step.station)==null?void 0:t.id)||null,reason:""}},computed:{processLabel(){var t;return((t=this.step.process)==null?void 0:t.label)||"–"},options(){var s,i;const t=(s=this.step.process)==null?void 0:s.id,e=this.stations.filter(a=>a.active!==!1&&t&&a.processId===t);return e.length?e:(((i=this.step.machine)==null?void 0:i.candidates)||[]).map(a=>a.station)},warning(){const t=this.selected?this.candidate({id:this.selected}):null;if(!t||!["capability","excluded"].includes(t.result))return null;const e=(this.step.settings||[]).find(s=>s.key===t.settingKey);return t.result==="capability"?this.$tc("ld-opus.machine.warnCapability",0,{name:e?`${e.label} ${e.valueLabel}`:t.settingKey||"–"}):this.$tc("ld-opus.machine.warnExcluded",0,{rule:t.ruleName||"–"})}},methods:{candidate(t){var e;return(((e=this.step.machine)==null?void 0:e.candidates)||[]).find(s=>s.station.id===t.id)||null},candidateState(t){return{chosen:"ok",capability:"warn",excluded:"err"}[t.result]||"off"}}};export{n as default};
