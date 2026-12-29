/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { berlinParts, calendarRegion, isoDay, isoWeek, loadCalendar, loadCutoff, serverNow } from '../../clock';
import { locale } from '../../format';
import { loadUrgency, onUrgencySources, openUrgency } from '../../urgency';

/**
 * Kopf des Arbeitsplatzes (ab 4.6, DESIGN.md 7.33, KONZEPT-STATIONEN §11.12): steht fest in der Kopfleiste von ldd-workspace-frame,
 * auf jeder Seite gleich. Plugins binden ihn nicht selbst ein.
 *
 *   Di. 15.12. · KW 51   10:12   ⏱ Datenschluss in 1 h 18 min
 *
 * - Uhrzeit Europe/Berlin, minütlich (genau zur vollen Minute), abgeglichen mit der Serverzeit aus Mensura.
 * - Datenschluss (Mensura data-cutoff): vor dem Schluss „Datenschluss in 2 h 05 min“, in der letzten Stunde in Hinweisfarbe;
 *   danach bzw. an freien Tagen „Datenschluss morgen 11:30“ oder „Datenschluss Mo 11:30“. Ohne Mensura oder bei Fehler entfällt er.
 * - Klick aufs Datum öffnet den Monatskalender (Ordo calendar/days): Feiertage, arbeitsfreie Tage und Betriebsurlaub, KW, heute
 *   markiert, Blättern, Schließen mit Esc oder Klick daneben. Ohne Ordo nur Wochenenden.
 * - Ampel (ab 4.7, 7.35): „● 2 ● 5“ = dringende (rot) und bald fällige (gelb) Positionen des eigenen Arbeitsplatzes, Zahlen aus den
 *   Quellen, die Plugins mit registerUrgencySource anmelden (urgency.js); Klick öffnet die gefilterte Liste. Ohne Treffer oder
 *   Quelle nicht sichtbar.
 * - Schmal (unter 700 px): nur Uhrzeit und Datenschluss.
 */
const WARN_MS = 60 * 60 * 1000;

export default {
    template: `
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
</div>`,

    data() {
        return {
            now: serverNow(),
            cutoff: null,
            open: false,
            month: null,
            days: null,
            loading: false,
            hasOrdo: false,
            tick: null,
            alignTimer: null,
            urgency: { red: 0, yellow: 0, source: null, sourceLevel: null },
            urgencyTimer: null,
            offUrgency: null,
        };
    },

    computed: {
        parts() {
            return berlinParts(this.now);
        },

        todayIso() {
            return isoDay(this.parts.year, this.parts.month, this.parts.day);
        },

        todayWeek() {
            return isoWeek(this.todayIso);
        },

        nowIso() {
            return this.now.toISOString();
        },

        dateText() {
            return new Intl.DateTimeFormat(locale(), {
                timeZone: 'UTC', weekday: 'short', day: '2-digit', month: '2-digit',
            }).format(new Date(`${this.todayIso}T12:00:00Z`));
        },

        timeText() {
            return `${String(this.parts.hour).padStart(2, '0')}:${String(this.parts.minute).padStart(2, '0')}`;
        },

        deadlineMs() {
            const deadline = this.cutoff?.deadline ? new Date(this.cutoff.deadline).getTime() : null;

            return deadline && !Number.isNaN(deadline) ? deadline - this.now.getTime() : null;
        },

        /** heute und noch nicht vorbei: Countdown; sonst Tag und Uhrzeit des nächsten Schlusses. */
        cutoffText() {
            if (!this.cutoff || this.deadlineMs === null || this.deadlineMs < 0) {
                return '';
            }
            if (this.cutoff.day === 'today') {
                return this.$t('ldd-design.clock.cutoffIn', { time: this.remaining });
            }
            if (this.cutoff.day === 'tomorrow') {
                return this.$t('ldd-design.clock.cutoffTomorrow', { time: this.cutoff.cutoff });
            }
            const weekday = new Intl.DateTimeFormat(locale(), { timeZone: 'Europe/Berlin', weekday: 'short' })
                .format(new Date(this.cutoff.deadline)).replace(/\.$/, '');

            return this.$t('ldd-design.clock.cutoffOn', { day: weekday, time: this.cutoff.cutoff });
        },

        remaining() {
            const minutes = Math.max(0, Math.ceil(this.deadlineMs / 60000));
            if (minutes < 60) {
                return `${minutes} min`;
            }
            const hours = Math.floor(minutes / 60);

            return `${hours} h ${String(minutes % 60).padStart(2, '0')} min`;
        },

        cutoffWarn() {
            return this.cutoff?.day === 'today' && this.deadlineMs !== null && this.deadlineMs <= WARN_MS;
        },

        cutoffLater() {
            return !!this.cutoff && this.cutoff.day !== 'today';
        },

        cutoffHelp() {
            return this.cutoff ? this.$t('ldd-design.clock.cutoffHelp', { time: this.cutoff.cutoff }) : '';
        },

        urgencyLabel() {
            return [
                this.urgency.red ? this.$t('ldd-design.urgency.lightRed', { count: this.urgency.red }) : null,
                this.urgency.yellow ? this.$t('ldd-design.urgency.lightYellow', { count: this.urgency.yellow }) : null,
            ].filter(Boolean).join(', ');
        },

        /** Angezeigter Monat { year, month } */
        shown() {
            return this.month || { year: this.parts.year, month: this.parts.month };
        },

        isCurrentMonth() {
            return this.shown.year === this.parts.year && this.shown.month === this.parts.month;
        },

        monthTitle() {
            return new Intl.DateTimeFormat(locale(), { timeZone: 'UTC', month: 'long', year: 'numeric' })
                .format(new Date(Date.UTC(this.shown.year, this.shown.month - 1, 15)));
        },

        weekdayNames() {
            const format = new Intl.DateTimeFormat(locale(), { timeZone: 'UTC', weekday: 'short' });

            // 2024-01-01 war ein Montag
            return [1, 2, 3, 4, 5, 6, 7].map((day) => format.format(new Date(Date.UTC(2024, 0, day))).replace(/\.$/, ''));
        },

        /** Erster und letzter Tag des Rasters (volle Wochen Mo–So). */
        range() {
            const first = new Date(Date.UTC(this.shown.year, this.shown.month - 1, 1));
            const start = new Date(first);
            start.setUTCDate(1 - ((first.getUTCDay() || 7) - 1));
            const last = new Date(Date.UTC(this.shown.year, this.shown.month, 0));
            const end = new Date(last);
            end.setUTCDate(last.getUTCDate() + (7 - (last.getUTCDay() || 7)));

            return { from: start.toISOString().slice(0, 10), to: end.toISOString().slice(0, 10), start, end };
        },

        grid() {
            const rows = [];
            const cursor = new Date(this.range.start);
            while (cursor <= this.range.end) {
                const days = [];
                for (let i = 0; i < 7; i += 1) {
                    const date = cursor.toISOString().slice(0, 10);
                    days.push(this.dayCell(date, cursor.getUTCMonth() + 1 === this.shown.month, i + 1));
                    cursor.setUTCDate(cursor.getUTCDate() + 1);
                }
                rows.push({ week: isoWeek(days[0].date), days });
            }

            return rows;
        },

        /** Besondere Tage des Monats als Liste unter dem Raster (immer mit Wort, nicht nur Farbe). */
        monthLabels() {
            const prefix = `${this.shown.year}-${String(this.shown.month).padStart(2, '0')}-`;

            return Object.values(this.days || {})
                .filter((day) => day.date.startsWith(prefix) && day.label)
                .sort((a, b) => a.date.localeCompare(b.date))
                .map((day) => ({ date: day.date, day: `${+day.date.slice(8)}.`, label: day.label, kind: this.kindOf(day) }));
        },

        sourceText() {
            if (this.hasOrdo) {
                const region = calendarRegion();

                return region ? this.$t('ldd-design.clock.sourceOrdo', { region }) : this.$tc('ldd-design.clock.sourceOrdoPlain');
            }

            return this.$tc('ldd-design.clock.sourceNone');
        },
    },

    created() {
        this.refreshCutoff();
        this.alignTick();
        this.refreshUrgency();
        this.urgencyTimer = window.setInterval(this.refreshUrgency, 120000);
        window.addEventListener('hashchange', this.refreshUrgency);
        this.offUrgency = onUrgencySources(this.refreshUrgency);
        document.addEventListener('keydown', this.onKeydown);
        document.addEventListener('click', this.onDocumentClick);
        document.addEventListener('visibilitychange', this.onVisible);
    },

    beforeUnmount() {
        window.clearTimeout(this.alignTimer);
        window.clearInterval(this.tick);
        window.clearInterval(this.urgencyTimer);
        window.removeEventListener('hashchange', this.refreshUrgency);
        this.offUrgency?.();
        document.removeEventListener('keydown', this.onKeydown);
        document.removeEventListener('click', this.onDocumentClick);
        document.removeEventListener('visibilitychange', this.onVisible);
    },

    methods: {
        /** Uhr genau zur vollen Minute weiterstellen, danach minütlich. */
        alignTick() {
            window.clearTimeout(this.alignTimer);
            window.clearInterval(this.tick);
            const now = serverNow();
            const wait = 60000 - (now.getSeconds() * 1000 + now.getMilliseconds()) + 50;
            this.alignTimer = window.setTimeout(() => {
                this.onTick();
                this.tick = window.setInterval(() => this.onTick(), 60000);
            }, wait);
        },

        onTick() {
            this.now = serverNow();
            // Schluss vorbei: neuen Datenschluss holen (Mensura rechnet den nächsten Annahmetag)
            if (this.cutoff && this.deadlineMs !== null && this.deadlineMs < 0) {
                this.refreshCutoff(true);
            }
        },

        onVisible() {
            if (document.visibilityState === 'visible') {
                this.now = serverNow();
                this.alignTick();
                this.refreshCutoff();
            }
        },

        refreshUrgency() {
            loadUrgency().then((urgency) => {
                this.urgency = urgency;
            });
        },

        /** Klick auf die Ampel: gefilterte Liste der Quelle mit der dringendsten Stufe. */
        openUrgencyList() {
            this.open = false;
            if (this.urgency.source) {
                openUrgency(this.urgency.source, this.urgency.sourceLevel || 'red');
            }
        },

        refreshCutoff(force = false) {
            loadCutoff({ force }).then((cutoff) => {
                this.cutoff = cutoff;
                this.now = serverNow();
            });
        },

        toggle() {
            this.open = !this.open;
            if (this.open) {
                this.month = null;
                this.loadMonth();
            }
        },

        shift(step) {
            const index = this.shown.year * 12 + (this.shown.month - 1) + step;
            this.month = { year: Math.floor(index / 12), month: (index % 12) + 1 };
            this.loadMonth();
        },

        showToday() {
            this.month = null;
            this.loadMonth();
        },

        loadMonth() {
            const key = `${this.shown.year}-${String(this.shown.month).padStart(2, '0')}`;
            const { from, to } = this.range;
            this.loading = true;
            loadCalendar(key, from, to).then((days) => {
                if (key !== `${this.shown.year}-${String(this.shown.month).padStart(2, '0')}`) {
                    return;
                }
                this.days = days;
                this.hasOrdo = this.hasOrdo || days !== null;
            }).finally(() => {
                this.loading = false;
            });
        },

        /** Art eines Ordo-Tags: holiday (Feiertag, arbeitsfrei), partial (teilweise frei), weekend oder ''. */
        kindOf(day) {
            if (!day) {
                return '';
            }
            if (day.holiday || (day.off?.work && !day.weekend)) {
                return 'is--holiday';
            }
            if (day.weekend) {
                return 'is--weekend';
            }
            if (day.off && Object.values(day.off).some(Boolean)) {
                return 'is--partial';
            }

            return '';
        },

        dayCell(date, inMonth, weekday) {
            const info = this.days?.[date] || null;
            const kind = info ? this.kindOf(info) : (weekday >= 6 ? 'is--weekend' : '');
            const today = date === this.todayIso;
            const title = [info?.label, today ? this.$tc('ldd-design.clock.today') : null].filter(Boolean).join(' · ');

            return {
                date,
                number: +date.slice(8),
                today,
                title,
                classes: [kind, { 'is--other': !inMonth, 'is--today': today }],
            };
        },

        onKeydown(event) {
            if (event.key === 'Escape' && this.open) {
                this.open = false;
            }
        },

        onDocumentClick(event) {
            if (this.open && !this.$el.contains(event.target)) {
                this.open = false;
            }
        },
    },
};
