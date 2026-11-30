const t={template:`
<sw-modal :title="$tc('ld-opus.finish.title', 0, { number: jobNumber, station: stationName })" variant="small" @modal-close="$emit('close')">
    <p class="lu-finish__text">
        {{ nextStation
            ? $tc('ld-opus.finish.textNext', 0, { station: nextStation.name })
            : $tc('ld-opus.finish.textLast') }}
    </p>
    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.finish.noteLabel')"
        :help-text="$tc('ld-opus.finish.noteHelp')"
        :placeholder="$tc('ld-opus.finish.notePlaceholder')"
        :maxlength="1000"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy" @click="$emit('confirm', note.trim() || null)">
            {{ nextStation
                ? $tc('ld-opus.finish.buttonNext', 0, { station: nextStation.name })
                : $tc('ld-opus.finish.buttonLast') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","confirm"],props:{jobNumber:{type:String,required:!0},stationName:{type:String,required:!0},nextStation:{type:Object,default:null},busy:{type:Boolean,default:!1}},data(){return{note:""}}};export{t as default};
