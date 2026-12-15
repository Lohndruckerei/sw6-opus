import{g as w}from"./ld-opus-E3nUVoQy.js";import{l as c}from"./format-CDK1nuCj.js";const k="Europe/Berlin",p=600*1e3,y=60*1e3;function d(){return window.ldAdminClock||(window.ldAdminClock={offset:0,cutoff:null,cutoffAt:0,cutoffPromise:null,months:{},region:null}),window.ldAdminClock}function g(e){var o,n,s;const t=(s=(n=(o=Shopware.Context)==null?void 0:o.app)==null?void 0:n.config)==null?void 0:s.bundles;return!t||typeof t!="object"||!Object.keys(t).length?!0:Object.prototype.hasOwnProperty.call(t,e)}function r(){return new Date(Date.now()+d().offset)}function T(e=r()){const t=Object.fromEntries(new Intl.DateTimeFormat("en-GB",{timeZone:k,year:"numeric",month:"2-digit",day:"2-digit",hour:"2-digit",minute:"2-digit",weekday:"short",hourCycle:"h23"}).formatToParts(e).map(n=>[n.type,n.value])),o={Mon:1,Tue:2,Wed:3,Thu:4,Fri:5,Sat:6,Sun:7};return{year:+t.year,month:+t.month,day:+t.day,hour:+t.hour,minute:+t.minute,weekday:o[t.weekday]||1}}function b(e,t,o){return new Date(Date.UTC(e,t-1,o)).toISOString().slice(0,10)}function m(e){const t=new Date(`${e}T00:00:00Z`),o=t.getUTCDay()||7;t.setUTCDate(t.getUTCDate()+4-o);const n=new Date(Date.UTC(t.getUTCFullYear(),0,1));return Math.ceil(((t-n)/864e5+1)/7)}function v({force:e=!1}={}){var l;const t=d();if(!g("LdMensura"))return Promise.resolve(null);if(t.cutoffPromise)return t.cutoffPromise;const o=Date.now()-t.cutoffAt,n=(l=t.cutoff)!=null&&l.deadline?new Date(t.cutoff.deadline).getTime():null,s=!!n&&r().getTime()>n;if(t.cutoffAt&&o<y||t.cutoffAt&&!e&&!s&&o<(n?1/0:p))return Promise.resolve(t.cutoff);const i=Date.now();return t.cutoffPromise=w("/_action/ld-mensura").get("/data-cutoff").then(a=>{const h=a&&typeof a.cutoff=="string";if(h&&a.now){const u=new Date(a.now).getTime();if(!Number.isNaN(u)){const f=u-(i+(Date.now()-i)/2);t.offset=Math.abs(f)<2e3?0:f}}return t.cutoff=h?a:null,t.cutoff}).catch(()=>(t.cutoff=null,null)).finally(()=>{t.cutoffAt=Date.now(),t.cutoffPromise=null}),t.cutoffPromise}function C(e,t,o){const n=d();return g("LdOrdo")?(n.months[e]||(n.months[e]=w("/_action/ld-ordo").get("/calendar/days",{params:{from:t,to:o}}).then(s=>{n.region=(s==null?void 0:s.regionName)||(s==null?void 0:s.region)||n.region;const i={};return((s==null?void 0:s.days)||[]).forEach(l=>{i[l.date]=l}),i}).catch(()=>(delete n.months[e],null))),n.months[e]):Promise.resolve(null)}function D(){return d().region}const _=3600*1e3,M={template:`
<div class="ldd-clock" :class="{ 'is--open': open }">
    <button
        type="button"
        class="ldd-clock__date"
        :aria-expanded="open ? 'true' : 'false'"
        :aria-label="$tc('ldd-design.clock.openCalendar')"
        v-tooltip="$tc('ldd-design.clock.openCalendar')"
        @click="toggle"
    >
        <mt-icon name="regular-calendar" size="14px" />
        <span>{{ dateText }}</span>
        <span class="ldd-clock__week">{{ $t('ldd-design.clock.week', { week: todayWeek }) }}</span>
    </button>
    <time class="ldd-clock__time" :datetime="nowIso">{{ timeText }}</time>
    <span
        v-if="cutoffText"
        class="ldd-clock__cutoff"
        :class="{ 'is--warn': cutoffWarn, 'is--later': cutoffLater }"
        role="timer"
        v-tooltip="cutoffHelp"
    >
        <mt-icon name="regular-hourglass" size="14px" />
        <span>{{ cutoffText }}</span>
    </span>

    <div v-if="open" class="ldd-clock__pop" role="dialog" :aria-label="$tc('ldd-design.clock.calendar')">
        <div class="ldd-clock__pop-head">
            <button type="button" class="ldd-clock__nav" :aria-label="$tc('ldd-design.clock.previous')" @click="shift(-1)">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
            </button>
            <strong class="ldd-clock__month">{{ monthTitle }}</strong>
            <button type="button" class="ldd-clock__nav" :aria-label="$tc('ldd-design.clock.next')" @click="shift(1)">
                <mt-icon name="regular-chevron-right-xs" size="12px" />
            </button>
            <button v-if="!isCurrentMonth" type="button" class="ldd-clock__today-link" @click="showToday">{{ $tc('ldd-design.clock.today') }}</button>
            <button type="button" class="ldd-clock__nav is--close" :aria-label="$tc('ldd-design.clock.close')" @click="open = false">
                <mt-icon name="regular-times-s" size="12px" />
            </button>
        </div>
        <table class="ldd-clock__grid" :aria-busy="loading ? 'true' : 'false'">
            <thead>
                <tr>
                    <th class="ldd-clock__kw" scope="col">{{ $tc('ldd-design.clock.weekShort') }}</th>
                    <th v-for="name in weekdayNames" :key="name" scope="col">{{ name }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in grid" :key="row.week + row.days[0].date">
                    <th class="ldd-clock__kw" scope="row">{{ row.week }}</th>
                    <td
                        v-for="day in row.days"
                        :key="day.date"
                        class="ldd-clock__day"
                        :class="day.classes"
                        :title="day.title || null"
                        :aria-current="day.today ? 'date' : null"
                    >
                        <span>{{ day.number }}</span>
                    </td>
                </tr>
            </tbody>
        </table>
        <ul class="ldd-clock__list" v-if="monthLabels.length">
            <li v-for="item in monthLabels" :key="item.date" :class="item.kind">
                <b>{{ item.day }}</b> {{ item.label }}
            </li>
        </ul>
        <div class="ldd-clock__legend">
            <span class="is--holiday">{{ $tc('ldd-design.clock.legendHoliday') }}</span>
            <span class="is--partial">{{ $tc('ldd-design.clock.legendPartial') }}</span>
            <span class="is--weekend">{{ $tc('ldd-design.clock.legendWeekend') }}</span>
            <span class="is--today">{{ $tc('ldd-design.clock.today') }}</span>
        </div>
        <p class="ldd-clock__source">{{ sourceText }}</p>
    </div>
</div>`,data(){return{now:r(),cutoff:null,open:!1,month:null,days:null,loading:!1,hasOrdo:!1,tick:null,alignTimer:null}},computed:{parts(){return T(this.now)},todayIso(){return b(this.parts.year,this.parts.month,this.parts.day)},todayWeek(){return m(this.todayIso)},nowIso(){return this.now.toISOString()},dateText(){return new Intl.DateTimeFormat(c(),{timeZone:"UTC",weekday:"short",day:"2-digit",month:"2-digit"}).format(new Date(`${this.todayIso}T12:00:00Z`))},timeText(){return`${String(this.parts.hour).padStart(2,"0")}:${String(this.parts.minute).padStart(2,"0")}`},deadlineMs(){var t;const e=(t=this.cutoff)!=null&&t.deadline?new Date(this.cutoff.deadline).getTime():null;return e&&!Number.isNaN(e)?e-this.now.getTime():null},cutoffText(){if(!this.cutoff||this.deadlineMs===null||this.deadlineMs<0)return"";if(this.cutoff.day==="today")return this.$t("ldd-design.clock.cutoffIn",{time:this.remaining});if(this.cutoff.day==="tomorrow")return this.$t("ldd-design.clock.cutoffTomorrow",{time:this.cutoff.cutoff});const e=new Intl.DateTimeFormat(c(),{timeZone:"Europe/Berlin",weekday:"short"}).format(new Date(this.cutoff.deadline)).replace(/\.$/,"");return this.$t("ldd-design.clock.cutoffOn",{day:e,time:this.cutoff.cutoff})},remaining(){const e=Math.max(0,Math.ceil(this.deadlineMs/6e4));return e<60?`${e} min`:`${Math.floor(e/60)} h ${String(e%60).padStart(2,"0")} min`},cutoffWarn(){var e;return((e=this.cutoff)==null?void 0:e.day)==="today"&&this.deadlineMs!==null&&this.deadlineMs<=_},cutoffLater(){return!!this.cutoff&&this.cutoff.day!=="today"},cutoffHelp(){return this.cutoff?this.$t("ldd-design.clock.cutoffHelp",{time:this.cutoff.cutoff}):""},shown(){return this.month||{year:this.parts.year,month:this.parts.month}},isCurrentMonth(){return this.shown.year===this.parts.year&&this.shown.month===this.parts.month},monthTitle(){return new Intl.DateTimeFormat(c(),{timeZone:"UTC",month:"long",year:"numeric"}).format(new Date(Date.UTC(this.shown.year,this.shown.month-1,15)))},weekdayNames(){const e=new Intl.DateTimeFormat(c(),{timeZone:"UTC",weekday:"short"});return[1,2,3,4,5,6,7].map(t=>e.format(new Date(Date.UTC(2024,0,t))).replace(/\.$/,""))},range(){const e=new Date(Date.UTC(this.shown.year,this.shown.month-1,1)),t=new Date(e);t.setUTCDate(1-((e.getUTCDay()||7)-1));const o=new Date(Date.UTC(this.shown.year,this.shown.month,0)),n=new Date(o);return n.setUTCDate(o.getUTCDate()+(7-(o.getUTCDay()||7))),{from:t.toISOString().slice(0,10),to:n.toISOString().slice(0,10),start:t,end:n}},grid(){const e=[],t=new Date(this.range.start);for(;t<=this.range.end;){const o=[];for(let n=0;n<7;n+=1){const s=t.toISOString().slice(0,10);o.push(this.dayCell(s,t.getUTCMonth()+1===this.shown.month,n+1)),t.setUTCDate(t.getUTCDate()+1)}e.push({week:m(o[0].date),days:o})}return e},monthLabels(){const e=`${this.shown.year}-${String(this.shown.month).padStart(2,"0")}-`;return Object.values(this.days||{}).filter(t=>t.date.startsWith(e)&&t.label).sort((t,o)=>t.date.localeCompare(o.date)).map(t=>({date:t.date,day:`${+t.date.slice(8)}.`,label:t.label,kind:this.kindOf(t)}))},sourceText(){if(this.hasOrdo){const e=D();return e?this.$t("ldd-design.clock.sourceOrdo",{region:e}):this.$tc("ldd-design.clock.sourceOrdoPlain")}return this.$tc("ldd-design.clock.sourceNone")}},created(){this.refreshCutoff(),this.alignTick(),document.addEventListener("keydown",this.onKeydown),document.addEventListener("click",this.onDocumentClick),document.addEventListener("visibilitychange",this.onVisible)},beforeUnmount(){window.clearTimeout(this.alignTimer),window.clearInterval(this.tick),document.removeEventListener("keydown",this.onKeydown),document.removeEventListener("click",this.onDocumentClick),document.removeEventListener("visibilitychange",this.onVisible)},methods:{alignTick(){window.clearTimeout(this.alignTimer),window.clearInterval(this.tick);const e=r(),t=6e4-(e.getSeconds()*1e3+e.getMilliseconds())+50;this.alignTimer=window.setTimeout(()=>{this.onTick(),this.tick=window.setInterval(()=>this.onTick(),6e4)},t)},onTick(){this.now=r(),this.cutoff&&this.deadlineMs!==null&&this.deadlineMs<0&&this.refreshCutoff(!0)},onVisible(){document.visibilityState==="visible"&&(this.now=r(),this.alignTick(),this.refreshCutoff())},refreshCutoff(e=!1){v({force:e}).then(t=>{this.cutoff=t,this.now=r()})},toggle(){this.open=!this.open,this.open&&(this.month=null,this.loadMonth())},shift(e){const t=this.shown.year*12+(this.shown.month-1)+e;this.month={year:Math.floor(t/12),month:t%12+1},this.loadMonth()},showToday(){this.month=null,this.loadMonth()},loadMonth(){const e=`${this.shown.year}-${String(this.shown.month).padStart(2,"0")}`,{from:t,to:o}=this.range;this.loading=!0,C(e,t,o).then(n=>{e===`${this.shown.year}-${String(this.shown.month).padStart(2,"0")}`&&(this.days=n,this.hasOrdo=this.hasOrdo||n!==null)}).finally(()=>{this.loading=!1})},kindOf(e){var t;return e?e.holiday||(t=e.off)!=null&&t.work&&!e.weekend?"is--holiday":e.weekend?"is--weekend":e.off&&Object.values(e.off).some(Boolean)?"is--partial":"":""},dayCell(e,t,o){var a;const n=((a=this.days)==null?void 0:a[e])||null,s=n?this.kindOf(n):o>=6?"is--weekend":"",i=e===this.todayIso,l=[n==null?void 0:n.label,i?this.$tc("ldd-design.clock.today"):null].filter(Boolean).join(" · ");return{date:e,number:+e.slice(8),today:i,title:l,classes:[s,{"is--other":!t,"is--today":i}]}},onKeydown(e){e.key==="Escape"&&this.open&&(this.open=!1)},onDocumentClick(e){this.open&&!this.$el.contains(e.target)&&(this.open=!1)}}};export{M as default};
