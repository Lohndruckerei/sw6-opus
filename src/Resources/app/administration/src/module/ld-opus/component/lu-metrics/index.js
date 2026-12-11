import opusApi, { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

const PERIODS = [7, 30, 90, 365];
const DAY_MS = 86400000;

/** Heute als YYYY-MM-DD in Europe/Berlin (Zeitraum des Vertrags 0.4). */
function berlinToday() {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Berlin', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
}

function minusDays(day, n) {
    return new Date(Date.parse(`${day}T00:00:00Z`) - n * DAY_MS).toISOString().slice(0, 10);
}

/**
 * Kennzahlen (Admin-API 0.4, Fahrplan 5): Termintreue und Durchlaufzeit der Jobs, Durchlaufzeit je Station mit
 * Aufteilung Warten/Bearbeiten, Halte nach Grund, Tageswerte. Nur lesend; Zeitraum in ganzen Tagen (Europe/Berlin).
 */
export default {
    template: `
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
</div>`,

    mixins: [Mixin.getByName('notification')],

    data() {
        return { period: 30, data: null, isLoading: false, failed: false };
    },

    computed: {
        periods() {
            return PERIODS;
        },
        blockedTotal() {
            return this.data ? this.data.blockReasons.reduce((sum, reason) => sum + reason.count, 0) : 0;
        },
        blockedDuration() {
            return this.data ? this.data.blockReasons.reduce((sum, reason) => sum + reason.durationTotal, 0) : 0;
        },
        /** Gestapelte Balken je Tag: pünktlich, verspätet, ohne Termin (Höhe in Jobs). */
        chart() {
            const days = this.data ? this.data.days : [];
            const height = 120;
            const width = Math.max(days.length * 10, 10);
            const max = Math.max(1, ...days.map((day) => day.jobsFinished));
            const scale = height / max;
            const slot = width / Math.max(days.length, 1);
            const gap = days.length > 60 ? 0 : Math.min(2, slot * 0.2);
            const bars = days.map((day, index) => {
                const onTime = day.onTime * scale;
                const late = day.late * scale;
                const rest = Math.max(day.jobsFinished - day.onTime - day.late, 0) * scale;
                return {
                    date: day.date,
                    x: index * slot + gap / 2,
                    w: Math.max(slot - gap, 0.5),
                    onTime,
                    late,
                    rest,
                    yOnTime: height - onTime,
                    yLate: height - onTime - late,
                    yRest: height - onTime - late - rest,
                    title: this.$tc('ld-opus.metrics.dayTitle', 0, {
                        day: this.formatDay(day.date),
                        jobs: day.jobsFinished,
                        onTime: day.onTime,
                        late: day.late,
                        steps: day.stepsFinished,
                        lead: this.duration(day.leadTimeAvg),
                    }),
                };
            });
            const every = Math.max(1, Math.ceil(days.length / 8));
            const labels = days
                .map((day, index) => ({ date: day.date, index }))
                .filter(({ index }) => index % every === 0)
                .map(({ date, index }) => ({ date, text: this.formatDay(date, true), left: ((index + 0.5) / Math.max(days.length, 1)) * 100 }));
            return { width, height, bars, labels, max };
        },
    },

    created() {
        this.load();
    },

    methods: {
        setPeriod(days) {
            if (this.period !== days) {
                this.period = days;
                this.load();
            }
        },

        async load() {
            const to = berlinToday();
            this.isLoading = true;
            this.failed = false;
            try {
                this.data = await opusApi.metrics(minusDays(to, this.period - 1), to);
            } catch (error) {
                this.failed = true;
                this.data = null;
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        formatDay(day, short = false) {
            const date = new Date(`${day}T12:00:00Z`);
            return new Intl.DateTimeFormat(Shopware.Store.get('session').currentLocale || undefined, short
                ? { day: '2-digit', month: '2-digit' }
                : { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
        },

        percent(rate) {
            return rate === null || rate === undefined ? '–' : `${Math.round(rate * 100)} %`;
        },

        /** Termintreue unter 90 % als Warnwert (Kopfkarte, DESIGN.md 7.5); ohne Wert keine Warnung. */
        rateWarn(rate) {
            return rate !== null && rate !== undefined && rate < 0.9;
        },

        /** Sekunden → „45 min“, „2 h 30 min“, „3 T 4 h“; null → „–“. */
        duration(seconds) {
            if (seconds === null || seconds === undefined) {
                return '–';
            }
            const minutes = Math.round(seconds / 60);
            if (minutes < 1) {
                return this.$tc('ld-opus.metrics.unit.lessMinute');
            }
            if (minutes < 60) {
                return this.$tc('ld-opus.metrics.unit.minutes', 0, { m: minutes });
            }
            const hours = Math.floor(minutes / 60);
            if (hours < 24) {
                const rest = minutes % 60;
                return rest
                    ? this.$tc('ld-opus.metrics.unit.hoursMinutes', 0, { h: hours, m: rest })
                    : this.$tc('ld-opus.metrics.unit.hours', 0, { h: hours });
            }
            const days = Math.floor(hours / 24);
            const restHours = hours % 24;
            return restHours
                ? this.$tc('ld-opus.metrics.unit.daysHours', 0, { d: days, h: restHours })
                : this.$tc('ld-opus.metrics.unit.days', 0, { d: days });
        },

        reasonLabel(code) {
            return code === 'exchange' ? this.$tc('ld-opus.metrics.exchange') : this.$tc(`ld-opus.problem.reasons.${code}`);
        },

        reasonWidth(reason) {
            const max = Math.max(1, ...this.data.blockReasons.map((entry) => entry.count));
            return Math.round((reason.count / max) * 100);
        },
    },
};
