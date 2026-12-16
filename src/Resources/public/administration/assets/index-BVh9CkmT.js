import{l as h,a as u,s as i,o as f,b as g,c as m,d as y,i as c,e as w,f as k}from"./urgency-CCrRM1cL.js";import{l as o}from"./format-CI0EC6MI.js";import"./ld-opus-Drbtqb-7.js";const p=3600*1e3,_={template:`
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
    <button
        v-if="urgency.red || urgency.yellow"
        type="button"
        class="ldd-clock__urgency"
        :aria-label="urgencyLabel"
        :title="urgencyLabel + ' – ' + $tc('ldd-design.urgency.lightHelp')"
        @click="openUrgencyList"
    >
        <span v-if="urgency.red" class="ldd-clock__light is--red" :class="{ 'is--pulse': true }">{{ urgency.red }}</span>
        <span v-if="urgency.yellow" class="ldd-clock__light is--yellow">{{ urgency.yellow }}</span>
    </button>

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
</div>`,data(){return{now:i(),cutoff:null,open:!1,month:null,days:null,loading:!1,hasOrdo:!1,tick:null,alignTimer:null,urgency:{red:0,yellow:0,source:null,sourceLevel:null},urgencyTimer:null,offUrgency:null}},computed:{parts(){return k(this.now)},todayIso(){return w(this.parts.year,this.parts.month,this.parts.day)},todayWeek(){return c(this.todayIso)},nowIso(){return this.now.toISOString()},dateText(){return new Intl.DateTimeFormat(o(),{timeZone:"UTC",weekday:"short",day:"2-digit",month:"2-digit"}).format(new Date(`${this.todayIso}T12:00:00Z`))},timeText(){return`${String(this.parts.hour).padStart(2,"0")}:${String(this.parts.minute).padStart(2,"0")}`},deadlineMs(){var e;const t=(e=this.cutoff)!=null&&e.deadline?new Date(this.cutoff.deadline).getTime():null;return t&&!Number.isNaN(t)?t-this.now.getTime():null},cutoffText(){if(!this.cutoff||this.deadlineMs===null||this.deadlineMs<0)return"";if(this.cutoff.day==="today")return this.$t("ldd-design.clock.cutoffIn",{time:this.remaining});if(this.cutoff.day==="tomorrow")return this.$t("ldd-design.clock.cutoffTomorrow",{time:this.cutoff.cutoff});const t=new Intl.DateTimeFormat(o(),{timeZone:"Europe/Berlin",weekday:"short"}).format(new Date(this.cutoff.deadline)).replace(/\.$/,"");return this.$t("ldd-design.clock.cutoffOn",{day:t,time:this.cutoff.cutoff})},remaining(){const t=Math.max(0,Math.ceil(this.deadlineMs/6e4));return t<60?`${t} min`:`${Math.floor(t/60)} h ${String(t%60).padStart(2,"0")} min`},cutoffWarn(){var t;return((t=this.cutoff)==null?void 0:t.day)==="today"&&this.deadlineMs!==null&&this.deadlineMs<=p},cutoffLater(){return!!this.cutoff&&this.cutoff.day!=="today"},cutoffHelp(){return this.cutoff?this.$t("ldd-design.clock.cutoffHelp",{time:this.cutoff.cutoff}):""},urgencyLabel(){return[this.urgency.red?this.$t("ldd-design.urgency.lightRed",{count:this.urgency.red}):null,this.urgency.yellow?this.$t("ldd-design.urgency.lightYellow",{count:this.urgency.yellow}):null].filter(Boolean).join(", ")},shown(){return this.month||{year:this.parts.year,month:this.parts.month}},isCurrentMonth(){return this.shown.year===this.parts.year&&this.shown.month===this.parts.month},monthTitle(){return new Intl.DateTimeFormat(o(),{timeZone:"UTC",month:"long",year:"numeric"}).format(new Date(Date.UTC(this.shown.year,this.shown.month-1,15)))},weekdayNames(){const t=new Intl.DateTimeFormat(o(),{timeZone:"UTC",weekday:"short"});return[1,2,3,4,5,6,7].map(e=>t.format(new Date(Date.UTC(2024,0,e))).replace(/\.$/,""))},range(){const t=new Date(Date.UTC(this.shown.year,this.shown.month-1,1)),e=new Date(t);e.setUTCDate(1-((t.getUTCDay()||7)-1));const s=new Date(Date.UTC(this.shown.year,this.shown.month,0)),n=new Date(s);return n.setUTCDate(s.getUTCDate()+(7-(s.getUTCDay()||7))),{from:e.toISOString().slice(0,10),to:n.toISOString().slice(0,10),start:e,end:n}},grid(){const t=[],e=new Date(this.range.start);for(;e<=this.range.end;){const s=[];for(let n=0;n<7;n+=1){const l=e.toISOString().slice(0,10);s.push(this.dayCell(l,e.getUTCMonth()+1===this.shown.month,n+1)),e.setUTCDate(e.getUTCDate()+1)}t.push({week:c(s[0].date),days:s})}return t},monthLabels(){const t=`${this.shown.year}-${String(this.shown.month).padStart(2,"0")}-`;return Object.values(this.days||{}).filter(e=>e.date.startsWith(t)&&e.label).sort((e,s)=>e.date.localeCompare(s.date)).map(e=>({date:e.date,day:`${+e.date.slice(8)}.`,label:e.label,kind:this.kindOf(e)}))},sourceText(){if(this.hasOrdo){const t=y();return t?this.$t("ldd-design.clock.sourceOrdo",{region:t}):this.$tc("ldd-design.clock.sourceOrdoPlain")}return this.$tc("ldd-design.clock.sourceNone")}},created(){this.refreshCutoff(),this.alignTick(),this.refreshUrgency(),this.urgencyTimer=window.setInterval(this.refreshUrgency,12e4),window.addEventListener("hashchange",this.refreshUrgency),this.offUrgency=m(this.refreshUrgency),document.addEventListener("keydown",this.onKeydown),document.addEventListener("click",this.onDocumentClick),document.addEventListener("visibilitychange",this.onVisible)},beforeUnmount(){var t;window.clearTimeout(this.alignTimer),window.clearInterval(this.tick),window.clearInterval(this.urgencyTimer),window.removeEventListener("hashchange",this.refreshUrgency),(t=this.offUrgency)==null||t.call(this),document.removeEventListener("keydown",this.onKeydown),document.removeEventListener("click",this.onDocumentClick),document.removeEventListener("visibilitychange",this.onVisible)},methods:{alignTick(){window.clearTimeout(this.alignTimer),window.clearInterval(this.tick);const t=i(),e=6e4-(t.getSeconds()*1e3+t.getMilliseconds())+50;this.alignTimer=window.setTimeout(()=>{this.onTick(),this.tick=window.setInterval(()=>this.onTick(),6e4)},e)},onTick(){this.now=i(),this.cutoff&&this.deadlineMs!==null&&this.deadlineMs<0&&this.refreshCutoff(!0)},onVisible(){document.visibilityState==="visible"&&(this.now=i(),this.alignTick(),this.refreshCutoff())},refreshUrgency(){g().then(t=>{this.urgency=t})},openUrgencyList(){this.open=!1,this.urgency.source&&f(this.urgency.source,this.urgency.sourceLevel||"red")},refreshCutoff(t=!1){u({force:t}).then(e=>{this.cutoff=e,this.now=i()})},toggle(){this.open=!this.open,this.open&&(this.month=null,this.loadMonth())},shift(t){const e=this.shown.year*12+(this.shown.month-1)+t;this.month={year:Math.floor(e/12),month:e%12+1},this.loadMonth()},showToday(){this.month=null,this.loadMonth()},loadMonth(){const t=`${this.shown.year}-${String(this.shown.month).padStart(2,"0")}`,{from:e,to:s}=this.range;this.loading=!0,h(t,e,s).then(n=>{t===`${this.shown.year}-${String(this.shown.month).padStart(2,"0")}`&&(this.days=n,this.hasOrdo=this.hasOrdo||n!==null)}).finally(()=>{this.loading=!1})},kindOf(t){var e;return t?t.holiday||(e=t.off)!=null&&e.work&&!t.weekend?"is--holiday":t.weekend?"is--weekend":t.off&&Object.values(t.off).some(Boolean)?"is--partial":"":""},dayCell(t,e,s){var r;const n=((r=this.days)==null?void 0:r[t])||null,l=n?this.kindOf(n):s>=6?"is--weekend":"",a=t===this.todayIso,d=[n==null?void 0:n.label,a?this.$tc("ldd-design.clock.today"):null].filter(Boolean).join(" · ");return{date:t,number:+t.slice(8),today:a,title:d,classes:[l,{"is--other":!e,"is--today":a}]}},onKeydown(t){t.key==="Escape"&&this.open&&(this.open=!1)},onDocumentClick(t){this.open&&!this.$el.contains(t.target)&&(this.open=!1)}}};export{_ as default};
