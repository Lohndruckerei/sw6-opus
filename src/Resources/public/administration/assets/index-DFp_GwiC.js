import{s as l}from"./setup-api-FSDNVkKF.js";import{a as d}from"./opus-api-CozQZu49.js";import{f as n}from"./format-BYUQwuya.js";import"./ld-opus-BGUobYN-.js";const m={template:`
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
</div>`,props:{kind:{type:String,required:!0,validator:e=>["station","rule"].includes(e)},itemId:{type:String,required:!0}},data(){return{entries:[],isLoading:!1,error:null}},created(){this.load()},methods:{formatTime:n,async load(){this.isLoading=!0;try{const e=this.kind==="station"?await l.stationLog(this.itemId):await l.ruleLog(this.itemId);this.entries=e.entries}catch(e){this.error=d(e).detail||this.$tc("ld-opus.errors.load")}finally{this.isLoading=!1}},fields(e){const a=Object.keys({...e.oldValue||{},...e.newValue||{}}),r=t=>t==null?"–":typeof t=="object"?"…":String(t),o=t=>{const i=`ld-opus.setup.fields.${t}`,s=this.$tc(i);return s===i?t:s};return a.map(t=>{var i,s;return e.action==="updated"||e.action==="reordered"?`${o(t)}: ${r((i=e.oldValue)==null?void 0:i[t])} → ${r((s=e.newValue)==null?void 0:s[t])}`:o(t)}).join(" · ")}}};export{m as default};
