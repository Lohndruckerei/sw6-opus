import r,{apiError as l}from"./opus-api-DHS-tsPd.js";import{p as a}from"./format-BJY5J10c.js";import"./ld-opus-DgQ8hA9Y.js";const{Mixin:n}=Shopware,p={template:`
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
                <ldd-status v-if="hit.status === 'cancelled'" state="off" :label="$tc('ld-opus.jobStatus.cancelled')" />
                <ldd-chip v-if="printChipOf(hit)" color="c4" icon="regular-printer" :label="printChipOf(hit)" :title="hit.lineItem.printLabel || printChipOf(hit)" />
                <span class="ldd-muted">{{ hit.lineItem.label }}</span>
                <span class="ldd-muted">{{ hit.currentStation ? hit.currentStation.name : $tc('ld-opus.jobStatus.' + hit.status) }}</span>
            </button>
        </li>
    </ul>
</form>`,mixins:[n.getByName("notification")],props:{initialTerm:{type:String,default:null}},emits:["open-job","term-handled"],data(){return{term:"",hits:[],isLoading:!1}},watch:{initialTerm:{immediate:!0,handler(t){t&&t.trim().length>=2&&(this.term=t.trim(),this.search({fromAddress:!0}))}}},methods:{printChipOf(t){var i;return a((i=t.lineItem)==null?void 0:i.print,this.$tc.bind(this))},async search({fromAddress:t=!1}={}){const i=this.term.trim();if(i.length<2)return;this.isLoading=!0;let s=0;try{const{items:e}=await r.search(i);this.hits=e,s=e.length,e.length===1?this.open(e[0],t):!e.length&&!t&&this.createNotificationInfo({message:this.$tc("ld-opus.search.none",0,{term:i})})}catch(e){this.createNotificationError({message:l(e).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1,t&&s!==1&&this.$emit("term-handled",s,i)}},open(t,i=!1){this.hits=[],this.term="",this.$emit("open-job",t,i)}}};export{p as default};
