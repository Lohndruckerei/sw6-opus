import{s as i}from"./setup-api-CBlRqnCc.js";import{a}from"./opus-api-BoT7EW1v.js";import{f as d}from"./format-BG42crvs.js";import"./ld-opus-GLcBD3bT.js";const g={template:`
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
</div>`,props:{kind:{type:String,required:!0,validator:t=>["station","rule","user","process","settingType"].includes(t)},itemId:{type:String,required:!0}},data(){return{entries:[],isLoading:!1,error:null}},created(){this.load()},methods:{formatTime:d,async load(){this.isLoading=!0;try{const t={station:i.stationLog,rule:i.ruleLog,user:i.userStationsLog,process:i.processLog,settingType:i.settingTypeLog}[this.kind],o=await t(this.itemId);this.entries=o.entries}catch(t){this.error=a(t).detail||this.$tc("ld-opus.errors.load")}finally{this.isLoading=!1}},fields(t){const o=Object.keys({...t.oldValue||{},...t.newValue||{}}).filter(e=>e!=="stationIds"),l=e=>Array.isArray(e)&&e.every(s=>typeof s=="string")?e.length?e.join(", "):"–":e&&typeof e=="object"&&typeof e["de-DE"]=="string"?e["de-DE"]:e&&typeof e=="object"&&typeof e.label=="string"?e.label:e==null?"–":typeof e=="object"?"…":String(e),n=e=>{const s=`ld-opus.setup.fields.${e}`,r=this.$tc(s);return r===s?e:r};return o.map(e=>{var s,r;return t.action==="updated"||t.action==="reordered"?`${n(e)}: ${l((s=t.oldValue)==null?void 0:s[e])} → ${l((r=t.newValue)==null?void 0:r[e])}`:n(e)}).join(" · ")}}};export{g as default};
