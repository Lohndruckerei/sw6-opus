import r from"./opus-api-Cfru061g.js";import{p as n}from"./format-Co_0RvD_.js";import{l as o}from"./ld-opus-IpYba-sc.js";const{Mixin:h}=Shopware,m={template:`
<form class="lu-job-search" role="search" :aria-label="$tc('ld-opus.search.label')" :title="$tc('ld-opus.search.help')" @submit.prevent="search">
    <mt-text-field
        v-model="term"
        class="lu-job-search__field"
        :label="$tc('ld-opus.search.label')"
        :placeholder="$tc('ld-opus.search.placeholder')"
        size="small"
    />
    <mt-button variant="secondary" size="small" type="submit" :aria-label="$tc('ld-opus.search.button')" :disabled="term.trim().length < 2 || isLoading">
        <mt-icon name="regular-search" size="14px" />
        <span class="lu-job-search__button-text">{{ $tc('ld-opus.search.button') }}</span>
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
</form>`,mixins:[h.getByName("notification")],props:{initialTerm:{type:String,default:null}},emits:["open-job","term-handled"],data(){return{term:"",hits:[],isLoading:!1}},watch:{initialTerm:{immediate:!0,handler(t){t&&t.trim().length>=2&&(this.term=t.trim(),this.search({fromAddress:!0}))}}},methods:{printChipOf(t){var e;return n((e=t.lineItem)==null?void 0:e.print,this.$tc.bind(this))},async search({fromAddress:t=!1}={}){const e=this.term.trim();if(e.length<2)return;this.isLoading=!0;let s=0;try{const{items:i}=await r.search(e);this.hits=i,s=i.length;const a=i.filter(l=>l.jobNumber===e||String(l.id).toLowerCase()===e.toLowerCase());i.length===1||a.length===1?(s=1,this.open(i.length===1?i[0]:a[0],t)):!i.length&&!t&&this.createNotificationInfo({message:this.$tc("ld-opus.search.none",0,{term:e})})}catch(i){this.createNotificationError({message:o(i).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1,t&&s!==1&&this.$emit("term-handled",s,e)}},open(t,e=!1){this.hits=[],this.term="",this.$emit("open-job",t,e)}}};export{m as default};
