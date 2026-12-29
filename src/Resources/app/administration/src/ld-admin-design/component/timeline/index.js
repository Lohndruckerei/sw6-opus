/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { formatDateTime, formatDate } from '../../format';

/**
 * Protokoll / Zeitleiste (ab 4.4, DESIGN.md 7.28, Korrektur AD2). Ersetzt Ordos `lo-order-file/events.js` und Opus `lu-change-log`
 * in der Darstellung; Laden und Übersetzen der Einträge bleibt im Plugin.
 *
 *   <ldd-timeline :entries="log" :loading="loading" :error="error" :limit="5" />
 *
 * Eintrag: `{ key?, at, who?, text, reason?, detail?, icon?, state?: 'ok'|'warn'|'err'|'info', to? }`
 * - `at` Zeitpunkt vom Server (UTC) oder Kalendertag; angezeigt in der Zeitzone des Benutzers (format.js).
 * - `text` sagt, was geschah („Weitergeleitet an Druck“), `reason` steht als Zitat darunter, `detail` klein (z. B. „Priorität: 0 → 10“).
 * - `to` macht den Text zum Link (Router-Adresse).
 * Neueste zuerst (`order` 'desc', Vorgabe). `limit` zeigt die ersten n, darunter „Alle n Einträge anzeigen“. `group-by-day` setzt
 * Tagesüberschriften. Leer: `empty-text` oder „Noch keine Einträge“. Im Zusatzinfo-Abschnitt „Protokoll“ (`ldd-section kind="log"`) eingeklappt.
 */
export default {
    template: `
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
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    props: {
        entries: { type: Array, default: () => [] },
        loading: { type: Boolean, default: false },
        error: { type: String, default: null },
        emptyText: { type: String, default: '' },
        /** 0 = alle zeigen */
        limit: { type: Number, default: 0 },
        order: { type: String, default: 'desc', validator: (value) => ['desc', 'asc'].includes(value) },
        groupByDay: { type: Boolean, default: false },
    },

    data() {
        return { expanded: false };
    },

    computed: {
        sorted() {
            const time = (entry) => {
                const value = Date.parse(entry.at);

                return Number.isNaN(value) ? 0 : value;
            };
            const list = (this.entries || []).filter(Boolean).slice();
            list.sort((a, b) => (this.order === 'desc' ? time(b) - time(a) : time(a) - time(b)));

            return list;
        },

        shown() {
            return this.limit && !this.expanded ? this.sorted.slice(0, this.limit) : this.sorted;
        },

        hidden() {
            return this.sorted.length - this.shown.length;
        },
    },

    methods: {
        formatDate,
        formatDateTime,

        iconFor(state) {
            return {
                ok: 'regular-checkmark-xs',
                warn: 'regular-exclamation-triangle',
                err: 'regular-times-s',
            }[state] || 'regular-circle-xs';
        },

        dayChanges(index) {
            if (index === 0) {
                return true;
            }

            return formatDate(this.shown[index].at) !== formatDate(this.shown[index - 1].at);
        },
    },
};
