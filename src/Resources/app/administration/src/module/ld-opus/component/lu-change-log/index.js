import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';
import { formatTime } from '../../format';

/** Änderungsprotokoll einer Station oder Regel (0.2: station/{id}/log, routing-rule/{id}/log). */
export default {
    template: `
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
</div>`,

    props: {
        kind: { type: String, required: true, validator: (v) => ['station', 'rule'].includes(v) },
        itemId: { type: String, required: true },
    },

    data() {
        return { entries: [], isLoading: false, error: null };
    },

    created() {
        this.load();
    },

    methods: {
        formatTime,

        async load() {
            this.isLoading = true;
            try {
                const result = this.kind === 'station' ? await setupApi.stationLog(this.itemId) : await setupApi.ruleLog(this.itemId);
                this.entries = result.entries;
            } catch (error) {
                this.error = apiError(error).detail || this.$tc('ld-opus.errors.load');
            } finally {
                this.isLoading = false;
            }
        },

        /** Kurzfassung der geänderten Felder, z. B. „priority: 0 → 10“ (Bedingungen/Aktionen nur als „geändert“). */
        fields(entry) {
            const keys = Object.keys({ ...(entry.oldValue || {}), ...(entry.newValue || {}) });
            const show = (v) => (v === null || v === undefined ? '–' : typeof v === 'object' ? '…' : String(v));
            const label = (k) => {
                const key = `ld-opus.setup.fields.${k}`;
                const text = this.$tc(key);
                return text === key ? k : text;
            };
            return keys.map((k) => (entry.action === 'updated' || entry.action === 'reordered'
                ? `${label(k)}: ${show(entry.oldValue?.[k])} → ${show(entry.newValue?.[k])}`
                : label(k))).join(' · ');
        },
    },
};
