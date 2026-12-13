import b,{apiError as f}from"./opus-api-C_ubobCY.js";import"./ld-opus-yla52T3j.js";const{Mixin:_}=Shopware,v=[7,30,90,365],w=864e5;function g(){return new Intl.DateTimeFormat("en-CA",{timeZone:"Europe/Berlin",year:"numeric",month:"2-digit",day:"2-digit"}).format(new Date)}function $(t,s){return new Date(Date.parse(`${t}T00:00:00Z`)-s*w).toISOString().slice(0,10)}const T={template:`
<div class="lu-metrics">
    <h1 class="lu-workspace__heading">
        <span class="ldd-sicon"><mt-icon name="regular-chart-line" size="18px" /></span>
        {{ $tc('ld-opus.metrics.title') }}
    </h1>
    <ldd-info-card name="metrics" :title="$tc('ld-opus.metrics.infoTitle')">
        {{ $tc('ld-opus.metrics.infoText') }}
    </ldd-info-card>

    <div class="lu-metrics__bar">
        <div class="ldd-filters lu-metrics__periods" role="group" :aria-label="$tc('ld-opus.metrics.period')">
            <button
                v-for="days in periods"
                :key="days"
                type="button"
                class="ldd-filter"
                :class="{ 'is--active': days === period }"
                :aria-pressed="days === period ? 'true' : 'false'"
                @click="setPeriod(days)"
            >{{ $tc('ld-opus.metrics.lastDays', days, { n: days }) }}</button>
        </div>
        <span class="lu-metrics__spacer"></span>
        <mt-button variant="secondary" size="small" :disabled="isLoading" @click="load">
            <mt-icon name="regular-sync" size="14px" /> {{ $tc('ld-opus.station.reload') }}
        </mt-button>
    </div>

    <mt-loader v-if="isLoading && !data" />

    <template v-if="data">
        <header class="ldd-header lu-metrics__header">
            <span class="ldd-header__icon"><mt-icon name="regular-calendar" size="24px" /></span>
            <div class="ldd-header__main">
                <h2 class="ldd-header__title">{{ $tc('ld-opus.metrics.lastDays', period, { n: period }) }}</h2>
                <p class="ldd-header__meta">
                    <span>{{ $tc('ld-opus.metrics.range', 0, { from: formatDay(data.period.from), to: formatDay(data.period.to) }) }}</span>
                </p>
            </div>
            <div class="ldd-header__stats lu-metrics__stats">
                <div class="ldd-header__stat">
                    <b>{{ data.jobs.finished }}</b>
                    <span>{{ $tc('ld-opus.metrics.kpi.finished') }}</span>
                </div>
                <div class="ldd-header__stat" :class="{ 'is--warn': rateWarn(data.jobs.onTimeRate) }">
                    <b>{{ percent(data.jobs.onTimeRate) }}</b>
                    <span>{{ $tc('ld-opus.metrics.kpi.onTime', 0, { onTime: data.jobs.onTime, late: data.jobs.late }) }}</span>
                </div>
                <div class="ldd-header__stat">
                    <b>{{ duration(data.jobs.leadTime.median) }}</b>
                    <span class="lu-metrics__stat-label">
                        {{ $tc('ld-opus.metrics.kpi.leadTime', 0, { p90: duration(data.jobs.leadTime.p90) }) }}
                        <sw-help-text :text="$tc('ld-opus.metrics.leadTimeHelp')" />
                    </span>
                </div>
                <div class="ldd-header__stat" :class="{ 'is--warn': blockedTotal > 0 }">
                    <b>{{ blockedTotal }}</b>
                    <span>{{ $tc('ld-opus.metrics.kpi.blocked', 0, { duration: duration(blockedDuration) }) }}</span>
                </div>
            </div>
        </header>
        <p class="ldd-muted lu-metrics__express">
            {{ $tc('ld-opus.metrics.express', 0, {
                finished: data.jobs.express.finished,
                rate: percent(data.jobs.express.onTimeRate),
                median: duration(data.jobs.express.leadTime.median),
            }) }}
            <template v-if="data.jobs.withoutDueDate"> · {{ $tc('ld-opus.metrics.withoutDueDate', data.jobs.withoutDueDate, { n: data.jobs.withoutDueDate }) }}</template>
        </p>

        <mt-card :title="$tc('ld-opus.metrics.daysTitle')" position-identifier="lu-metrics-days">
            <div class="lu-metrics__chart" role="img" :aria-label="$tc('ld-opus.metrics.daysAria')">
                <svg :viewBox="'0 0 ' + chart.width + ' ' + chart.height" preserveAspectRatio="none" class="lu-metrics__svg">
                    <g v-for="bar in chart.bars" :key="bar.date">
                        <title>{{ bar.title }}</title>
                        <rect v-if="bar.rest" class="is--off" :x="bar.x" :y="bar.yRest" :width="bar.w" :height="bar.rest" />
                        <rect v-if="bar.late" class="is--err" :x="bar.x" :y="bar.yLate" :width="bar.w" :height="bar.late" />
                        <rect v-if="bar.onTime" class="is--ok" :x="bar.x" :y="bar.yOnTime" :width="bar.w" :height="bar.onTime" />
                    </g>
                </svg>
                <div class="lu-metrics__axis">
                    <span v-for="label in chart.labels" :key="label.date" :style="{ left: label.left + '%' }">{{ label.text }}</span>
                </div>
            </div>
            <div class="lu-metrics__legend">
                <span><i class="is--ok"></i>{{ $tc('ld-opus.metrics.legend.onTime') }}</span>
                <span><i class="is--err"></i>{{ $tc('ld-opus.metrics.legend.late') }}</span>
                <span><i class="is--off"></i>{{ $tc('ld-opus.metrics.legend.noDue') }}</span>
                <span class="ldd-muted">{{ $tc('ld-opus.metrics.legend.max', 0, { n: chart.max }) }}</span>
            </div>
        </mt-card>

        <mt-card :title="$tc('ld-opus.metrics.stationsTitle')" position-identifier="lu-metrics-stations">
            <p class="ldd-muted lu-metrics__hint">{{ $tc('ld-opus.metrics.stationsHint') }}</p>
            <div class="lu-metrics__table-wrap">
                <table class="lu-metrics__table">
                    <thead>
                        <tr>
                            <th>{{ $tc('ld-opus.metrics.col.station') }}</th>
                            <th class="is--num">{{ $tc('ld-opus.metrics.col.finished') }}</th>
                            <th class="is--num">{{ $tc('ld-opus.metrics.col.through') }} <sw-help-text :text="$tc('ld-opus.metrics.leadTimeHelp')" /></th>
                            <th class="is--num">{{ $tc('ld-opus.metrics.col.throughP90') }}</th>
                            <th class="is--num">{{ $tc('ld-opus.metrics.col.wait') }}</th>
                            <th class="is--num">{{ $tc('ld-opus.metrics.col.work') }}</th>
                            <th class="is--num">{{ $tc('ld-opus.metrics.col.blocked') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in data.stations" :key="row.station.id" :class="{ 'is--inactive': !row.station.active }">
                            <td>
                                <span class="lu-metrics__name">
                                    <span class="ldd-sicon"><mt-icon :name="row.station.icon || 'regular-cog'" size="16px" /></span>
                                    <span>
                                        <b>{{ row.station.name }}</b>
                                        <small v-if="row.skipped || row.finishedWithoutStart">
                                            <template v-if="row.skipped">{{ $tc('ld-opus.metrics.skipped', row.skipped, { n: row.skipped }) }}</template>
                                            <template v-if="row.skipped && row.finishedWithoutStart"> · </template>
                                            <template v-if="row.finishedWithoutStart">{{ $tc('ld-opus.metrics.withoutStart', row.finishedWithoutStart, { n: row.finishedWithoutStart }) }}</template>
                                        </small>
                                    </span>
                                </span>
                            </td>
                            <td class="is--num">{{ row.finished }}</td>
                            <td class="is--num"><b>{{ duration(row.throughTime.median) }}</b></td>
                            <td class="is--num">{{ duration(row.throughTime.p90) }}</td>
                            <td class="is--num">{{ duration(row.waitTime.median) }}</td>
                            <td class="is--num">{{ duration(row.workTime.median) }}</td>
                            <td class="is--num">
                                <template v-if="row.blocked.count">
                                    <span class="lu-metrics__blocked">{{ row.blocked.count }}</span>
                                    <small>{{ duration(row.blocked.duration.median) }}</small>
                                </template>
                                <template v-else>–</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </mt-card>

        <mt-card :title="$tc('ld-opus.metrics.reasonsTitle')" position-identifier="lu-metrics-reasons">
            <ul v-if="data.blockReasons.length" class="lu-metrics__reasons">
                <li v-for="reason in data.blockReasons" :key="reason.code">
                    <span class="lu-metrics__reason-label">{{ reasonLabel(reason.code) }}</span>
                    <span class="lu-metrics__reason-bar"><i :style="{ width: reasonWidth(reason) + '%' }"></i></span>
                    <span class="lu-metrics__reason-value">
                        {{ $tc('ld-opus.metrics.reasonValue', reason.count, { n: reason.count, duration: duration(reason.durationTotal) }) }}
                    </span>
                </li>
            </ul>
            <p v-else class="ldd-muted">{{ $tc('ld-opus.metrics.noBlocks') }}</p>
        </mt-card>
    </template>

    <mt-empty-state
        v-else-if="!isLoading && failed"
        :headline="$tc('ld-opus.metrics.errorTitle')"
        :description="$tc('ld-opus.metrics.errorText')"
        icon="regular-chart-line"
        :button-text="$tc('ld-opus.station.reload')"
        @button-click="load"
    />
</div>`,mixins:[_.getByName("notification")],data(){return{period:30,data:null,isLoading:!1,failed:!1}},computed:{periods(){return v},blockedTotal(){return this.data?this.data.blockReasons.reduce((t,s)=>t+s.count,0):0},blockedDuration(){return this.data?this.data.blockReasons.reduce((t,s)=>t+s.durationTotal,0):0},chart(){const t=this.data?this.data.days:[],s=120,a=Math.max(t.length*10,10),o=Math.max(1,...t.map(e=>e.jobsFinished)),i=s/o,r=a/Math.max(t.length,1),c=t.length>60?0:Math.min(2,r*.2),u=t.map((e,l)=>{const d=e.onTime*i,n=e.late*i,m=Math.max(e.jobsFinished-e.onTime-e.late,0)*i;return{date:e.date,x:l*r+c/2,w:Math.max(r-c,.5),onTime:d,late:n,rest:m,yOnTime:s-d,yLate:s-d-n,yRest:s-d-n-m,title:this.$tc("ld-opus.metrics.dayTitle",0,{day:this.formatDay(e.date),jobs:e.jobsFinished,onTime:e.onTime,late:e.late,steps:e.stepsFinished,lead:this.duration(e.leadTimeAvg)})}}),p=Math.max(1,Math.ceil(t.length/8)),h=t.map((e,l)=>({date:e.date,index:l})).filter(({index:e})=>e%p===0).map(({date:e,index:l})=>({date:e,text:this.formatDay(e,!0),left:(l+.5)/Math.max(t.length,1)*100}));return{width:a,height:s,bars:u,labels:h,max:o}}},created(){this.load()},methods:{setPeriod(t){this.period!==t&&(this.period=t,this.load())},async load(){const t=g();this.isLoading=!0,this.failed=!1;try{this.data=await b.metrics($(t,this.period-1),t)}catch(s){this.failed=!0,this.data=null,this.createNotificationError({message:f(s).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},formatDay(t,s=!1){const a=new Date(`${t}T12:00:00Z`);return new Intl.DateTimeFormat(Shopware.Store.get("session").currentLocale||void 0,s?{day:"2-digit",month:"2-digit"}:{day:"2-digit",month:"2-digit",year:"numeric"}).format(a)},percent(t){return t==null?"–":`${Math.round(t*100)} %`},rateWarn(t){return t!=null&&t<.9},duration(t){if(t==null)return"–";const s=Math.round(t/60);if(s<1)return this.$tc("ld-opus.metrics.unit.lessMinute");if(s<60)return this.$tc("ld-opus.metrics.unit.minutes",0,{m:s});const a=Math.floor(s/60);if(a<24){const r=s%60;return r?this.$tc("ld-opus.metrics.unit.hoursMinutes",0,{h:a,m:r}):this.$tc("ld-opus.metrics.unit.hours",0,{h:a})}const o=Math.floor(a/24),i=a%24;return i?this.$tc("ld-opus.metrics.unit.daysHours",0,{d:o,h:i}):this.$tc("ld-opus.metrics.unit.days",0,{d:o})},reasonLabel(t){return t==="exchange"?this.$tc("ld-opus.metrics.exchange"):this.$tc(`ld-opus.problem.reasons.${t}`)},reasonWidth(t){const s=Math.max(1,...this.data.blockReasons.map(a=>a.count));return Math.round(t.count/s*100)}}};export{T as default};
