import a from"./opus-api-CW3aG6KR.js";import{p as n}from"./format-CPP2iFCZ.js";import{k as o}from"./ld-opus-8BTdQ3zm.js";const{Mixin:h}=Shopware,d={template:`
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
</form>`,mixins:[h.getByName("notification")],props:{initialTerm:{type:String,default:null}},emits:["open-job","term-handled"],data(){return{term:"",hits:[],isLoading:!1}},watch:{initialTerm:{immediate:!0,handler(t){t&&t.trim().length>=2&&(this.term=t.trim(),this.search({fromAddress:!0}))}}},methods:{printChipOf(t){var e;return n((e=t.lineItem)==null?void 0:e.print,this.$tc.bind(this))},async search({fromAddress:t=!1}={}){const e=this.term.trim();if(e.length<2)return;this.isLoading=!0;let s=0;try{const{items:i}=await a.search(e);this.hits=i,s=i.length;const r=i.filter(l=>l.jobNumber===e||String(l.id).toLowerCase()===e.toLowerCase());i.length===1||r.length===1?(s=1,this.open(i.length===1?i[0]:r[0],t)):!i.length&&!t&&this.createNotificationInfo({message:this.$tc("ld-opus.search.none",0,{term:e})})}catch(i){this.createNotificationError({message:o(i).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1,t&&s!==1&&this.$emit("term-handled",s,e)}},open(t,e=!1){this.hits=[],this.term="",this.$emit("open-job",t,e)}}};export{d as default};
