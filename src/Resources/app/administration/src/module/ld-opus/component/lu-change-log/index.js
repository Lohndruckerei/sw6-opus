import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

/**
 * Änderungsprotokoll einer Station, Regel oder Zuordnung (station/{id}/log, routing-rule/{id}/log, 0.5 user/{id}/stations/log),
 * 0.7 eines Prozesses oder einer Einstellungsart (process/{id}/log, setting-type/{id}/log).
 * Welle 5 (DESIGN.md 7.28): Darstellung über ldd-timeline der Vorlage; Laden und Übersetzen bleiben hier.
 */
export default {
    template: `
<ldd-timeline
    class="lu-change-log"
    :entries="timeline"
    :loading="isLoading"
    :error="error"
    :empty-text="$tc('ld-opus.setup.historyEmpty')"
    group-by-day
/>`,

    props: {
        kind: { type: String, required: true, validator: (v) => ['station', 'rule', 'user', 'process', 'settingType'].includes(v) },
        itemId: { type: String, required: true },
    },

    data() {
        return { entries: [], isLoading: false, error: null };
    },

    computed: {
        timeline() {
            return this.entries.map((entry, index) => ({
                key: index,
                at: entry.createdAt,
                who: entry.actor?.name || '',
                text: this.$tc(`ld-opus.setup.logActions.${entry.action}`),
                detail: this.fields(entry) || null,
                state: entry.action === 'deleted' ? 'warn' : (entry.action === 'created' ? 'ok' : 'info'),
            }));
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                const load = {
                    station: setupApi.stationLog,
                    rule: setupApi.ruleLog,
                    user: setupApi.userStationsLog,
                    process: setupApi.processLog,
                    settingType: setupApi.settingTypeLog,
                }[this.kind];
                const result = await load(this.itemId);
                this.entries = result.entries;
            } catch (error) {
                this.error = apiError(error).detail || this.$tc('ld-opus.errors.load');
            } finally {
                this.isLoading = false;
            }
        },

        /** Kurzfassung der geänderten Felder, z. B. „priority: 0 → 10“ (Bedingungen/Aktionen nur als „geändert“). */
        fields(entry) {
            // IDs neben den Namen (Zuordnung: stationIds + stations) nicht doppelt zeigen
            const locale = Shopware.Store.get('session')?.currentLocale || 'de-DE';
            const keys = Object.keys({ ...(entry.oldValue || {}), ...(entry.newValue || {}) }).filter((k) => k !== 'stationIds');
            const show = (v) => {
                if (Array.isArray(v) && v.every((x) => typeof x === 'string')) {
                    return v.length ? v.join(', ') : '–';
                }
                if (v && typeof v === 'object' && typeof v['de-DE'] === 'string') {
                    return v[locale] || v['de-DE']; // 0.7: Name bzw. Hilfetext je Sprache
                }
                if (v && typeof v === 'object' && typeof v.label === 'string') {
                    return v.label; // 0.6: Stand an der Station {key, label}
                }
                return v === null || v === undefined ? '–' : typeof v === 'object' ? '…' : String(v);
            };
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
