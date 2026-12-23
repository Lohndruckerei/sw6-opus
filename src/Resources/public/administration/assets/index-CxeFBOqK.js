const e={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ text }}</p>
    <ul class="lu-bulk__list" :aria-label="$tc('ld-opus.bulk.included')">
        <li v-for="item in items" :key="item.stepId">
            <mt-icon :name="mode === 'start' ? 'regular-play' : 'regular-checkmark-s'" size="12px" />
            <strong>{{ item.job.jobNumber }}</strong>
            <span class="ldd-muted">{{ item.job.lineItem.label }}</span>
            <span v-if="mode === 'finish'" class="ldd-muted">
                → {{ item.nextStation ? item.nextStation.name : $tc('ld-opus.station.last') }}
            </span>
        </li>
    </ul>
    <template v-if="skipped.length">
        <p class="lu-finish__text lu-bulk__skipped-title">
            {{ $tc('ld-opus.bulk.skippedTitle', skipped.length, { n: skipped.length }) }}
        </p>
        <ul class="lu-bulk__list lu-bulk__list--skipped">
            <li v-for="entry in skipped" :key="entry.item.stepId">
                <mt-icon name="regular-minus-circle" size="12px" />
                <strong>{{ entry.item.job.jobNumber }}</strong>
                <span class="ldd-muted">{{ $tc('ld-opus.bulk.reason.' + entry.reason) }}</span>
            </li>
        </ul>
    </template>
    <mt-textarea
        v-if="hasNext"
        v-model="note"
        :label="$tc('ld-opus.finish.noteLabel')"
        :help-text="$tc('ld-opus.bulk.noteHelp')"
        :placeholder="$tc('ld-opus.finish.notePlaceholder')"
        :maxlength="1000"
    />
    <p v-if="progress" class="ldd-muted">{{ $tc('ld-opus.bulk.progress', 0, progress) }}</p>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="busy" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !items.length" @click="$emit('confirm', (hasNext && note.trim()) || null)">
            {{ $tc(mode === 'start' ? 'ld-opus.bulk.startButton' : 'ld-opus.bulk.finishButton', items.length, { n: items.length }) }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{mode:{type:String,required:!0},stationName:{type:String,required:!0},items:{type:Array,required:!0},skipped:{type:Array,default:()=>[]},busy:{type:Boolean,default:!1},progress:{type:Object,default:null}},data(){return{note:""}},computed:{hasNext(){return this.mode==="finish"&&this.items.some(t=>t.nextStation)},title(){return this.$tc(this.mode==="start"?"ld-opus.bulk.startTitle":"ld-opus.bulk.finishTitle",0,{station:this.stationName})},text(){const t=this.items.length;return this.$tc(this.mode==="start"?"ld-opus.bulk.startText":"ld-opus.bulk.finishText",t,{n:t,station:this.stationName})}}};export{e as default};
