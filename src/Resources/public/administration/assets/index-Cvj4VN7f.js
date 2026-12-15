const d="Europe/Berlin";const c=/^\d{4}-\d{2}-\d{2}$/;function u(){var e;return((e=Shopware.Store.get("session"))==null?void 0:e.currentLocale)||"de-DE"}function l(){var n,t;const e=(t=(n=Shopware.Store.get("session"))==null?void 0:n.currentUser)==null?void 0:t.timeZone;if(!e||e==="UTC"||e==="Etc/UTC")return d;try{return new Intl.DateTimeFormat("de-DE",{timeZone:e}).format(0),e}catch{return d}}const f=e=>e==null||e==="";function s(e){if(f(e))return null;if(e instanceof Date)return Number.isNaN(e.getTime())?null:e;const n=String(e),t=c.test(n)?new Date(`${n}T12:00:00Z`):new Date(n);return Number.isNaN(t.getTime())?null:t}const o=e=>typeof e=="string"&&c.test(e),y=e=>o(e)?"UTC":l();function r(e,{weekday:n=!1,year:t=!0}={}){const i=s(e);return i?new Intl.DateTimeFormat(u(),{timeZone:y(e),...n?{weekday:"short"}:{},day:"2-digit",month:"2-digit",...t?{year:"numeric"}:{}}).format(i):"–"}function a(e){const n=s(e);return!n||o(e)?"–":new Intl.DateTimeFormat(u(),{timeZone:l(),hour:"2-digit",minute:"2-digit"}).format(n)}function p(e,{short:n=!1,weekday:t=!1}={}){const i=s(e);return i?o(e)?r(e,{weekday:t}):n?h(i)?a(i):`${r(i,{year:!1,weekday:t})} ${a(i)}`:`${r(i,{weekday:t})}, ${a(i)}`:"–"}function m(e=new Date){const n=s(e);if(!n)return null;if(o(e))return e;const t=Object.fromEntries(new Intl.DateTimeFormat("en-CA",{timeZone:l(),year:"numeric",month:"2-digit",day:"2-digit"}).formatToParts(n).map(i=>[i.type,i.value]));return`${t.year}-${t.month}-${t.day}`}function h(e){return m(e)===m(new Date)}const g={template:`
<div class="ldd-timeline" :class="lddDesignClass">
    <mt-loader v-if="loading" size="24px" class="ldd-timeline__loader" />
    <p v-else-if="error" class="ldd-timeline__error">
        <mt-icon name="regular-exclamation-triangle" size="14px" />
        {{ error }}
    </p>
    <p v-else-if="!sorted.length" class="ldd-muted ldd-timeline__empty">{{ emptyText || $tc('ldd-design.timeline.empty') }}</p>
    <ol v-else class="ldd-timeline__list">
        <template v-for="(entry, index) in shown" :key="entry.key || index">
            <li v-if="groupByDay && dayChanges(index)" class="ldd-timeline__day">{{ formatDate(entry.at, { weekday: true }) }}</li>
            <li class="ldd-timeline__entry" :class="'is--' + (entry.state || 'info')">
                <span class="ldd-timeline__dot"><mt-icon :name="entry.icon || iconFor(entry.state)" size="12px" /></span>
                <div class="ldd-timeline__body">
                    <div class="ldd-timeline__text">
                        <router-link v-if="entry.to" :to="entry.to">{{ entry.text }}</router-link>
                        <template v-else>{{ entry.text }}</template>
                    </div>
                    <blockquote v-if="entry.reason" class="ldd-timeline__reason">{{ entry.reason }}</blockquote>
                    <div v-if="entry.detail" class="ldd-timeline__detail">{{ entry.detail }}</div>
                    <div class="ldd-timeline__meta">
                        <span v-if="entry.who">{{ entry.who }}</span>
                        <span v-if="entry.who && entry.at"> · </span>
                        <time v-if="entry.at" :datetime="String(entry.at)">{{ formatDateTime(entry.at, { short: true }) }}</time>
                    </div>
                </div>
            </li>
        </template>
    </ol>
    <button
        v-if="!loading && !error && hidden > 0"
        type="button"
        class="ldd-timeline__more"
        @click="expanded = true"
    >{{ $tc('ldd-design.timeline.showAll', sorted.length, { count: sorted.length }) }}</button>
    <button
        v-else-if="expanded && limit && sorted.length > limit"
        type="button"
        class="ldd-timeline__more"
        @click="expanded = false"
    >{{ $tc('ldd-design.timeline.showLess') }}</button>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],props:{entries:{type:Array,default:()=>[]},loading:{type:Boolean,default:!1},error:{type:String,default:null},emptyText:{type:String,default:""},limit:{type:Number,default:0},order:{type:String,default:"desc",validator:e=>["desc","asc"].includes(e)},groupByDay:{type:Boolean,default:!1}},data(){return{expanded:!1}},computed:{sorted(){const e=t=>{const i=Date.parse(t.at);return Number.isNaN(i)?0:i},n=(this.entries||[]).filter(Boolean).slice();return n.sort((t,i)=>this.order==="desc"?e(i)-e(t):e(t)-e(i)),n},shown(){return this.limit&&!this.expanded?this.sorted.slice(0,this.limit):this.sorted},hidden(){return this.sorted.length-this.shown.length}},methods:{formatDate:r,formatDateTime:p,iconFor(e){return{ok:"regular-checkmark-xs",warn:"regular-exclamation-triangle",err:"regular-times-s"}[e]||"regular-circle-xs"},dayChanges(e){return e===0?!0:r(this.shown[e].at)!==r(this.shown[e-1].at)}}};export{g as default};
