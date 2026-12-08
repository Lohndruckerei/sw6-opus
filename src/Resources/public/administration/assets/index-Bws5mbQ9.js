import{o as e,a as s}from"./opus-api-B1TE1khh.js";import{p as a}from"./format-BG42crvs.js";import"./ld-opus-mhEJClsD.js";const{Mixin:r}=Shopware,h={template:`
<form class="lu-job-search" role="search" @submit.prevent="search">
    <mt-text-field
        v-model="term"
        class="lu-job-search__field"
        :label="$tc('ld-opus.search.label')"
        :help-text="$tc('ld-opus.search.help')"
        :placeholder="$tc('ld-opus.search.placeholder')"
        size="small"
    />
    <mt-button variant="secondary" size="small" type="submit" :disabled="term.trim().length < 2 || isLoading">
        <mt-icon name="regular-search" size="14px" />
        {{ $tc('ld-opus.search.button') }}
    </mt-button>
    <ul v-if="hits.length > 1" class="lu-job-search__hits" :aria-label="$tc('ld-opus.search.hits')">
        <li v-for="hit in hits" :key="hit.id">
            <button type="button" @click="open(hit)">
                <strong>{{ hit.jobNumber }}</strong>
                <lu-job-kind-chip :kind="hit.kind || null" :counter="hit.counter || null" :job-number="hit.jobNumber" />
                <lu-status v-if="hit.status === 'cancelled'" state="off" :label="$tc('ld-opus.jobStatus.cancelled')" />
                <lu-chip v-if="printChipOf(hit)" color="c4" icon="regular-printer" :label="printChipOf(hit)" :title="hit.lineItem.printLabel || printChipOf(hit)" />
                <span class="lu-muted">{{ hit.lineItem.label }}</span>
                <span class="lu-muted">{{ hit.currentStation ? hit.currentStation.name : $tc('ld-opus.jobStatus.' + hit.status) }}</span>
            </button>
        </li>
    </ul>
</form>`,mixins:[r.getByName("notification")],emits:["open-job"],data(){return{term:"",hits:[],isLoading:!1}},methods:{printChipOf(i){var t;return a((t=i.lineItem)==null?void 0:t.print,this.$tc.bind(this))},async search(){const i=this.term.trim();if(!(i.length<2)){this.isLoading=!0;try{const{items:t}=await e.search(i);this.hits=t,t.length===1?this.open(t[0]):t.length||this.createNotificationInfo({message:this.$tc("ld-opus.search.none",0,{term:i})})}catch(t){this.createNotificationError({message:s(t).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}}},open(i){this.hits=[],this.term="",this.$emit("open-job",i)}}};export{h as default};
