import{s as i}from"./setup-api-BcIN6xON.js";import{apiError as d}from"./opus-api-DLrnYiYS.js";import{f as a}from"./format-BG42crvs.js";import"./ld-opus-Dnaf00Jf.js";const g={template:`
<div class="lu-change-log">
    <mt-loader v-if="isLoading" />
    <p v-else-if="error" class="ldd-muted">{{ error }}</p>
    <p v-else-if="!entries.length" class="ldd-muted">{{ $tc('ld-opus.setup.historyEmpty') }}</p>
    <ul v-else class="lu-job-file__log">
        <li v-for="(entry, index) in entries" :key="index">
            <div><strong>{{ $tc('ld-opus.setup.logActions.' + entry.action) }}</strong></div>
            <div class="ldd-muted">{{ entry.actor.name }} · {{ formatTime(entry.createdAt) }}</div>
            <div v-if="fields(entry)" class="lu-job-file__reason">{{ fields(entry) }}</div>
        </li>
    </ul>
</div>`,props:{kind:{type:String,required:!0,validator:t=>["station","rule","user","process","settingType"].includes(t)},itemId:{type:String,required:!0}},data(){return{entries:[],isLoading:!1,error:null}},created(){this.load()},methods:{formatTime:a,async load(){this.isLoading=!0;try{const t={station:i.stationLog,rule:i.ruleLog,user:i.userStationsLog,process:i.processLog,settingType:i.settingTypeLog}[this.kind],o=await t(this.itemId);this.entries=o.entries}catch(t){this.error=d(t).detail||this.$tc("ld-opus.errors.load")}finally{this.isLoading=!1}},fields(t){const o=Object.keys({...t.oldValue||{},...t.newValue||{}}).filter(e=>e!=="stationIds"),l=e=>Array.isArray(e)&&e.every(r=>typeof r=="string")?e.length?e.join(", "):"–":e&&typeof e=="object"&&typeof e["de-DE"]=="string"?e["de-DE"]:e&&typeof e=="object"&&typeof e.label=="string"?e.label:e==null?"–":typeof e=="object"?"…":String(e),n=e=>{const r=`ld-opus.setup.fields.${e}`,s=this.$tc(r);return s===r?e:s};return o.map(e=>{var r,s;return t.action==="updated"||t.action==="reordered"?`${n(e)}: ${l((r=t.oldValue)==null?void 0:r[e])} → ${l((s=t.newValue)==null?void 0:s[e])}`:n(e)}).join(" · ")}}};export{g as default};
