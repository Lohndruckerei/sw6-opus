import opusApi, { apiError } from '../../service/opus-api';
import { formatNumber } from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;

/**
 * 0.21 (E7): „Sammelform bilden“ an einer Maschine. Opus schlägt Gruppen vor (gleiche Bestellung, gleiches Material,
 * gleiches Laminat, GET station/{id}/gang-candidates), der Mitarbeiter wählt die Jobs. Passende Jobs lassen sich auch
 * einer offenen Sammelform hinzufügen. Das Anordnen auf dem Bogen macht die RIP-Software.
 * Testtag 15.12. (A6): Opus gruppiert zusätzlich nach gleicher Weiterverarbeitung (Prozesse hinter dieser Maschine). Jobs, die hier
 * warten, aber zu keinem anderen passen (candidates.single), stehen mit Grund darunter, statt stillschweigend zu fehlen.
 */
export default {
    template: `
<sw-modal class="lu-modal lu-gang-modal" :class="lddDesignClass" :title="$tc('ld-opus.gang.create.title', 0, { station: stationName })" variant="large" @modal-close="$emit('close')">
    <mt-banner variant="info" icon="regular-lightbulb">{{ $tc('ld-opus.gang.create.info') }}</mt-banner>
    <sw-loader v-if="loading" size="32px" />
    <p v-if="error" class="lu-gang-modal__error" role="alert">{{ error }}</p>

    <template v-if="!loading && candidates">
        <mt-empty-state
            v-if="!candidates.suggestions.length && !addable.length"
            :headline="$tc('ld-opus.gang.create.emptyTitle')"
            :description="$tc('ld-opus.gang.create.emptyText')"
            icon="regular-layer-group"
        />

        <section v-for="group in candidates.suggestions" :key="group.key" class="lu-gang-modal__group">
            <h3 class="lu-gang-modal__head">
                <mt-icon name="regular-layer-group" size="16px" />
                <template v-if="group.orders && group.orders.length > 1">
                    {{ $tc('ld-opus.gang.create.groupTitleOrders', 0, { orders: orderList(group.orders) }) }}
                </template>
                <template v-else>
                    {{ $tc('ld-opus.gang.create.groupTitle', 0, { order: group.order.orderNumber || '–' }) }}
                </template>
            </h3>
            <mt-banner v-if="dueSpread(group.jobs)" variant="attention" class="lu-gang-modal__due">
                {{ $tc('ld-opus.gang.create.dueSpread', 0, { from: formatDay(dueSpread(group.jobs).from), to: formatDay(dueSpread(group.jobs).to) }) }}
            </mt-banner>
            <p class="ldd-muted">
                {{ $tc('ld-opus.gang.material') }}: {{ group.material ? group.material.label : $tc('ld-opus.gang.unknown') }} ·
                {{ $tc('ld-opus.gang.laminate') }}: {{ group.laminate ? group.laminate.label : $tc('ld-opus.gang.unknown') }}
                <template v-if="group.areaSqm !== null"> · {{ area(group.areaSqm) }}</template>
            </p>
            <ul class="lu-gang-modal__jobs">
                <li v-for="job in group.jobs" :key="job.jobId">
                    <mt-checkbox
                        :checked="isChecked(group.key, job.jobId)"
                        :label="job.jobNumber + ' – ' + job.lineItem.label"
                        :help-text="$tc('ld-opus.gang.create.jobHelp')"
                        @update:checked="toggle(group.key, job.jobId, $event)"
                    />
                    <span class="ldd-muted">{{ job.lineItem.quantity }} {{ $tc('ld-opus.gang.pieces') }}<template v-if="job.areaSqm !== null"> · {{ area(job.areaSqm) }}</template><template v-if="job.dueDate"> · {{ $tc('ld-opus.gang.create.due', 0, { date: formatDay(job.dueDate) }) }}</template></span>
                </li>
            </ul>
            <mt-button
                variant="primary"
                size="small"
                :disabled="busy || selectedCount(group.key) < 2"
                @click="create(group)"
            >
                <mt-icon name="regular-layer-group" size="14px" />
                {{ $tc('ld-opus.gang.create.button', selectedCount(group.key), { n: selectedCount(group.key) }) }}
            </mt-button>
        </section>

        <section v-for="entry in addable" :key="entry.gang.id" class="lu-gang-modal__group">
            <h3 class="lu-gang-modal__head">
                <mt-icon name="regular-plus-circle" size="16px" />
                {{ $tc('ld-opus.gang.create.addTitle', 0, { number: entry.gang.number }) }}
            </h3>
            <ul class="lu-gang-modal__jobs">
                <li v-for="job in entry.jobs" :key="job.jobId">
                    <mt-checkbox
                        :checked="isChecked(entry.gang.id, job.jobId)"
                        :label="job.jobNumber + ' – ' + job.lineItem.label"
                        :help-text="$tc('ld-opus.gang.create.addHelp')"
                        @update:checked="toggle(entry.gang.id, job.jobId, $event)"
                    />
                </li>
            </ul>
            <mt-button variant="secondary" size="small" :disabled="busy || selectedCount(entry.gang.id) < 1" @click="add(entry)">
                {{ $tc('ld-opus.gang.create.addButton', selectedCount(entry.gang.id), { n: selectedCount(entry.gang.id), number: entry.gang.number }) }}
            </mt-button>
        </section>

        <section v-if="candidates.single.length" class="lu-gang-modal__group lu-gang-modal__single">
            <h3 class="lu-gang-modal__head">
                <mt-icon name="regular-ban" size="16px" />
                {{ $tc('ld-opus.gang.create.singleTitle', candidates.single.length, { n: candidates.single.length }) }}
            </h3>
            <p class="ldd-muted">{{ $tc('ld-opus.gang.create.singleHelp') }}</p>
            <ul class="lu-gang-modal__jobs">
                <li v-for="job in candidates.single" :key="job.jobId">
                    <span>
                        <strong>{{ job.jobNumber }}</strong> – {{ job.lineItem.label }}
                        <span class="ldd-muted">
                            · {{ $tc('ld-opus.gang.material') }}: {{ job.material ? job.material.label : $tc('ld-opus.gang.unknown') }}
                            · {{ $tc('ld-opus.gang.laminate') }}: {{ job.laminate ? job.laminate.label : $tc('ld-opus.gang.unknown') }}
                        </span>
                    </span>
                    <span class="ldd-muted">{{ singleReason(job) }}</span>
                </li>
            </ul>
        </section>

        <mt-textarea
            v-if="candidates.suggestions.length"
            v-model="note"
            :label="$tc('ld-opus.gang.create.noteLabel')"
            :help-text="$tc('ld-opus.gang.create.noteHelp')"
            :placeholder="$tc('ld-opus.gang.create.notePlaceholder')"
            :maxlength="1000"
        />
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.close') }}</mt-button>
    </template>
</sw-modal>`,

    // sw-modal hängt am body, außerhalb von lu-workspace: Design-Tokens über lddDesignClass am Dialog
    mixins: [Shopware.Mixin.getByName('ldd-design'), Mixin.getByName('notification')],

    emits: ['close', 'changed'],

    props: {
        stationId: { type: String, required: true },
        stationName: { type: String, required: true },
    },

    data() {
        return { loading: true, busy: false, error: null, candidates: null, selected: {}, note: '' };
    },

    computed: {
        /** offene Sammelformen mit passenden Kandidaten (Jobs aus Vorschlägen und Einzelnen) */
        addable() {
            if (!this.candidates) {
                return [];
            }
            const all = new Map();
            [...this.candidates.suggestions.flatMap((g) => g.jobs), ...this.candidates.single].forEach((j) => all.set(j.jobId, j));
            return this.candidates.openGangs
                .map((entry) => ({ ...entry, jobs: entry.addableJobIds.map((id) => all.get(id)).filter(Boolean) }))
                .filter((entry) => entry.jobs.length);
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.candidates = await opusApi.gangCandidates(this.stationId);
                const selected = {};
                this.candidates.suggestions.forEach((g) => { selected[g.key] = g.jobs.map((j) => j.jobId); });
                this.selected = selected;
            } catch (e) {
                this.error = apiError(e).detail || this.$tc('ld-opus.gang.error');
            } finally {
                this.loading = false;
            }
        },

        isChecked(key, jobId) {
            return (this.selected[key] || []).includes(jobId);
        },

        toggle(key, jobId, on) {
            const list = (this.selected[key] || []).filter((id) => id !== jobId);
            this.selected = { ...this.selected, [key]: on ? [...list, jobId] : list };
        },

        selectedCount(key) {
            return (this.selected[key] || []).length;
        },

        /**
         * Grund, warum ein wartender Job allein bleibt. Gibt es einen anderen Einzelnen mit gleichem Material und Laminat, trennt
         * ihn die Bestellung oder die Weiterverarbeitung (beides sagt der Vorschlag nicht einzeln); sonst fehlt ein Partner.
         */
        singleReason(job) {
            const same = (a, b) => (a?.key ?? null) === (b?.key ?? null);
            const twins = this.candidates.single.filter((other) => other.jobId !== job.jobId && same(other.material, job.material) && same(other.laminate, job.laminate));
            return twins.length
                ? this.$tc('ld-opus.gang.create.singleReason.otherOrder', 0, { jobs: twins.map((t) => t.jobNumber).join(', ') })
                : this.$tc('ld-opus.gang.create.singleReason.noPartner');
        },

        orderList(orders) {
            return orders.map((o) => o.orderNumber || '–').join(', ');
        },

        formatDay(day) {
            const [y, m, d] = String(day).slice(0, 10).split('-');
            return d && m ? `${d}.${m}.${y}` : day;
        },

        /** 0.25: Termine einer Gruppe mehr als einen Arbeitstag auseinander → Hinweis (Kern warnt beim Anlegen genauso). */
        dueSpread(jobs) {
            const days = (jobs || []).map((j) => j.dueDate).filter(Boolean).map((d) => String(d).slice(0, 10)).sort();
            if (days.length < 2 || days[0] === days[days.length - 1]) {
                return null;
            }
            let workdays = 0;
            const cursor = new Date(`${days[0]}T12:00:00`);
            const end = new Date(`${days[days.length - 1]}T12:00:00`);
            while (cursor < end) {
                cursor.setDate(cursor.getDate() + 1);
                if (cursor.getDay() !== 0 && cursor.getDay() !== 6) {
                    workdays += 1;
                }
            }
            return workdays > 1 ? { from: days[0], to: days[days.length - 1] } : null;
        },

        area(value) {
            return formatNumber(value, { unit: 'm²' });
        },

        async create(group) {
            await this.run(() => opusApi.gangCreate({ stationId: this.stationId, jobIds: this.selected[group.key], note: this.note.trim() || null }));
        },

        async add(entry) {
            await this.run(() => opusApi.gangAction(entry.gang.id, 'jobs', { jobIds: this.selected[entry.gang.id] }, entry.gang.revision));
        },

        async run(action) {
            this.busy = true;
            this.error = null;
            try {
                const { gang, warnings } = await action();
                this.createNotificationSuccess({ message: this.$tc('ld-opus.gang.create.done', 0, { number: gang.number, n: gang.members.filter((m) => !m.leftAt).length }) });
                (warnings || []).forEach((message) => this.createNotificationWarning({ message }));
                this.$emit('changed', gang);
            } catch (e) {
                const error = apiError(e);
                const fields = error.meta?.errors?.map((x) => x.message) || [];
                this.error = fields.length ? fields.join(' ') : (error.detail || this.$tc('ld-opus.gang.error'));
                await this.load();
            } finally {
                this.busy = false;
            }
        },
    },
};
