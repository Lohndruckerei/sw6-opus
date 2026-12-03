import{s as o}from"./setup-api-BZ-63rGd.js";import{a as n}from"./opus-api-DybBaEya.js";import{f as d}from"./format-BYUQwuya.js";import"./ld-opus-DnLkXQ2p.js";const m={template:`
<div class="lu-change-log">
    <mt-loader v-if="isLoading" />
    <p v-else-if="error" class="lu-muted">{{ error }}</p>
    <p v-else-if="!entries.length" class="lu-muted">{{ $tc('ld-opus.setup.historyEmpty') }}</p>
    <ul v-else class="lu-job-file__log">
        <li v-for="(entry, index) in entries" :key="index">
            <div><strong>{{ $tc('ld-opus.setup.logActions.' + entry.action) }}</strong></div>
            <div class="lu-muted">{{ entry.actor.name }} · {{ formatTime(entry.createdAt) }}</div>
            <div v-if="fields(entry)" class="lu-job-file__reason">{{ fields(entry) }}</div>
        </li>
    </ul>
</div>`,props:{kind:{type:String,required:!0,validator:t=>["station","rule","user"].includes(t)},itemId:{type:String,required:!0}},data(){return{entries:[],isLoading:!1,error:null}},created(){this.load()},methods:{formatTime:d,async load(){this.isLoading=!0;try{const t={station:o.stationLog,rule:o.ruleLog,user:o.userStationsLog}[this.kind],s=await t(this.itemId);this.entries=s.entries}catch(t){this.error=n(t).detail||this.$tc("ld-opus.errors.load")}finally{this.isLoading=!1}},fields(t){const s=Object.keys({...t.oldValue||{},...t.newValue||{}}).filter(e=>e!=="stationIds"),l=e=>Array.isArray(e)&&e.every(r=>typeof r=="string")?e.length?e.join(", "):"–":e==null?"–":typeof e=="object"?"…":String(e),a=e=>{const r=`ld-opus.setup.fields.${e}`,i=this.$tc(r);return i===r?e:i};return s.map(e=>{var r,i;return t.action==="updated"||t.action==="reordered"?`${a(e)}: ${l((r=t.oldValue)==null?void 0:r[e])} → ${l((i=t.newValue)==null?void 0:i[e])}`:a(e)}).join(" · ")}}};export{m as default};
