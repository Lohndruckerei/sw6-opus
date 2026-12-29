import opusApi, { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

const PREVIEW_MS = 250;

const keyOf = (step) => step.id || step.ref;
const same = (a, b) => (a ?? null) === (b ?? null);

/**
 * 0.31: Karte „Produktionsweg“ (Vertrag 0.31 §4–§8, DESIGN.md 7.52). Zeigt je Schritt eine Zeile; „Bearbeiten“ klappt Maschine,
 * Einstellungen und Anweisung auf. Was geändert werden darf, sagt der Server je Schritt (`allowedChanges`); hier steht kein Prozess-
 * oder Stationsname. Passt alles, genügt „Weg bestätigen und weiter an …“.
 *
 * Änderungen sammelt `edits` (nur Abweichungen vom geladenen Stand) und `order`; nach jeder Eingabe rechnet der Server eine Vorschau
 * (passende Maschinen, Warnungen). Gespeichert wird alles in einem Vorgang mit `expectedRevision`. Ändert jemand anderes den Auftrag,
 * bleiben die eigenen Eingaben stehen, solange es dieselben offenen Schritte sind.
 */
export default {
    template: `
<div class="lu-route">
    <mt-loader v-if="!view && isLoading" />
    <p v-if="loadError" class="lu-route__failed">
        {{ loadError }}
        <a href="#" @click.prevent="load()">{{ $tc('ld-opus.station.reload') }}</a>
    </p>
    <template v-if="view">
        <!-- erst auf Klick offen, damit der Weg ohne Scrollen zu sehen ist (Gesamttest G5) -->
        <div v-if="editable && !writingAll" class="lu-route__all-closed">
            <p v-if="jobInstruction" class="lu-route__all-text">
                <mt-icon name="regular-exclamation-circle" size="16px" />
                <span><strong>{{ $tc('ld-opus.route.instructionAll') }}:</strong> {{ jobInstruction }}</span>
            </p>
            <mt-button size="small" variant="secondary" :disabled="saving" @click="writeAll">
                <mt-icon name="regular-pencil-s" size="12px" /> {{ $tc(jobInstruction ? 'ld-opus.route.instructionAllEdit' : 'ld-opus.route.instructionAllAdd') }}
            </mt-button>
        </div>
        <mt-textarea
            v-if="editable && writingAll"
            class="lu-route__all"
            :model-value="jobInstruction"
            :label="$tc('ld-opus.route.instructionAll')"
            :help-text="$tc('ld-opus.route.instructionAllHelp')"
            :placeholder="$tc('ld-opus.route.instructionAllPlaceholder')"
            :maxlength="1000"
            @update:model-value="setJobInstruction"
        />

        <ldd-route
            v-model:open="open"
            :steps="rows"
            :editable="editable"
            :access-reason="accessReason"
            :instruction="editable ? '' : jobInstruction"
            :warnings="hints"
            :next-label="nextLabel"
            :confirmable="false"
            :dirty="dirty"
            :busy="busy || saving"
            :error="error"
            @confirm="confirm"
            @save="save()"
            @discard="discard"
            @move="reorder"
            @drop="drop"
        >
            <template #edit="{ step }">
                <div class="lu-route__edit">
                    <ldd-choice-list
                        v-if="may(step.key, 'station') && stepOf(step.key).machines.length"
                        :model-value="stationId(step.key)"
                        :label="$tc('ld-opus.route.machine')"
                        :options="machineOptions(step.key)"
                        @update:model-value="setStation(step.key, $event)"
                    />
                    <div v-if="may(step.key, 'settings') && stepOf(step.key).fields.length" class="lu-route__fields">
                        <div v-for="field in stepOf(step.key).fields" :key="field.key">
                            <lu-setting-value
                                :setting-type="field"
                                :model-value="fieldValue(step.key, field)"
                                :label="field.label"
                                :help-text="field.helpText || $tc('ld-opus.route.fieldHelp', 0, { name: field.label })"
                                @update:model-value="setField(step.key, field, $event)"
                            />
                            <p v-if="field.deviation" class="lu-route__ordered">
                                {{ $tc('ld-opus.route.ordered', 0, { value: field.deviation.orderedLabel }) }}
                            </p>
                        </div>
                    </div>
                    <mt-textarea
                        v-if="may(step.key, 'instruction')"
                        :model-value="instructionOf(step.key)"
                        :label="$tc('ld-opus.route.instructionStep')"
                        :help-text="$tc('ld-opus.route.instructionStepHelp')"
                        :placeholder="$tc('ld-opus.route.instructionStepPlaceholder')"
                        :maxlength="1000"
                        @update:model-value="setInstruction(step.key, $event)"
                    />
                    <p v-if="stepOf(step.key).note" class="ldd-muted">{{ $tc('ld-opus.route.note', 0, { note: stepOf(step.key).note }) }}</p>
                </div>
            </template>
            <template v-if="isFull && view.addable.length" #add>
                <mt-button v-if="!adding" size="small" variant="secondary" :disabled="saving" @click="adding = true">
                    <mt-icon name="regular-plus-circle" size="12px" /> {{ $tc('ld-opus.route.add') }}
                </mt-button>
                <div v-else class="lu-route__add" role="group" :aria-label="$tc('ld-opus.route.addWhich')">
                    <span>{{ $tc('ld-opus.route.addWhich') }}</span>
                    <mt-button v-for="entry in view.addable" :key="entry.process.id" size="small" variant="secondary" @click="addStep(entry)">
                        {{ entry.process.label }}
                    </mt-button>
                    <mt-button size="small" variant="secondary" @click="adding = false">{{ $tc('global.default.cancel') }}</mt-button>
                </div>
            </template>
            <template v-if="canSuggest || (dirty && canForward)" #footer>
                <!-- der Hauptknopf steht oben im Werkzeugkasten; nach einer Änderung geht es auch von hier weiter -->
                <mt-button v-if="dirty && canForward" size="small" variant="secondary" :disabled="busy || saving" @click="confirm">
                    <mt-icon name="regular-long-arrow-right" size="12px" />
                    {{ nextLabel ? $tc('ld-opus.route.saveForward', 0, { station: nextLabel }) : $tc('ld-opus.route.saveFinish') }}
                </mt-button>
                <mt-button v-if="canSuggest" size="small" variant="secondary" :disabled="saving" :title="$tc('ld-opus.route.suggestHelp')" @click="useSuggestion">
                    <mt-icon name="regular-undo" size="12px" /> {{ $tc('ld-opus.route.suggest') }}
                </mt-button>
            </template>
        </ldd-route>
    </template>

    <!-- v-if je Dialog auf einem eigenen div (sw-modal hängt sich an body, siehe lu-station-view) -->
    <div class="lu-route__modals">
        <div v-if="asking">
            <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.route.confirmTitle')" variant="small" @modal-close="asking = null">
                <ul class="lu-route__asking">
                    <li v-for="warning in distinct(asking.warnings)" :key="warning.key">
                        <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ warning.message }}
                    </li>
                </ul>
                <template #modal-footer>
                    <mt-button variant="secondary" size="small" @click="asking = null">{{ $tc('ld-opus.route.confirmBack') }}</mt-button>
                    <mt-button variant="primary" size="small" @click="answerWarnings">{{ $tc('ld-opus.route.confirmSave') }}</mt-button>
                </template>
            </sw-modal>
        </div>
        <div v-if="gangAsking">
            <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.route.gangTitle', 0, { number: gangAsking.number })" variant="small" @modal-close="gangAsking = null">
                <p>{{ gangAsking.text }}</p>
                <template #modal-footer>
                    <mt-button variant="secondary" size="small" @click="gangAsking = null">{{ $tc('global.default.cancel') }}</mt-button>
                    <mt-button variant="secondary" size="small" @click="answerGang('leave')">{{ $tc('ld-opus.route.gangLeave') }}</mt-button>
                    <mt-button variant="primary" size="small" @click="answerGang('gang')">{{ $tc('ld-opus.route.gangAll') }}</mt-button>
                </template>
            </sw-modal>
        </div>
    </div>
</div>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    emits: ['saved', 'forward', 'dirty', 'loaded', 'next'],

    props: {
        jobId: { type: String, required: true },
        /** Stand der Akte: ändert er sich (Start, Fertig, Verschieben), lädt der Weg neu */
        revision: { type: Number, default: 0 },
        /** false = „Nur ansehen“ im Arbeitsplatz-Rahmen */
        canEdit: { type: Boolean, default: true },
        /** true = von hier geht es mit „Weg bestätigen und weiter an …“ weiter (Knopf oben in der Akte, ruft confirm()) */
        canForward: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
    },

    data() {
        return {
            base: null, // gespeicherter Stand
            view: null, // gezeigter Stand (gespeichert oder Vorschau)
            order: [], // Schlüssel der noch nicht begonnenen Schritte in neuer Reihenfolge
            edits: {}, // Schlüssel → { stationId?, settings?, instruction?, drop?, processId? }
            allInstruction: undefined, // undefined = unverändert
            open: [],
            adding: false,
            writingAll: false,
            isLoading: false,
            saving: false,
            loadError: null,
            error: null,
            asking: null,
            gangAsking: null,
        };
    },

    computed: {
        isFull() {
            return this.editable && this.view.access.level === 'full';
        },
        editable() {
            return this.canEdit && !!this.view && this.view.access.level !== 'view';
        },
        accessReason() {
            return this.view.access.reason || '';
        },
        jobInstruction() {
            return this.allInstruction !== undefined ? (this.allInstruction || '') : (this.view.instruction?.text || '');
        },
        baseOrder() {
            return this.base ? this.writable(this.base.steps).map(keyOf) : [];
        },
        dirty() {
            return this.allInstruction !== undefined || Object.keys(this.edits).length > 0
                || this.order.join() !== this.baseOrder.join();
        },
        canSuggest() {
            return this.isFull && !this.base.suggestion.matches && this.base.suggestion.steps.length > 0;
        },
        /** Nächste Station nach dem Schritt, an dem der Auftrag liegt. */
        nextLabel() {
            const steps = this.view?.steps || [];
            const index = steps.findIndex((s) => s.state === 'current');
            const next = index < 0 ? null : steps.slice(index + 1).find((s) => s.state === 'planned');
            return next ? (next.station?.name || next.process?.label || '') : '';
        },
        hints() {
            // gespeicherte Abweichungen stehen schon am Schritt; hier nur, was dort nicht zu sehen ist
            const known = this.base.warnings.map((w) => w.key);
            return this.editable ? this.distinct(this.view.warnings.filter((w) => w.code !== 'order_deviation' || !known.includes(w.key))) : [];
        },
        rows() {
            const shown = {};
            return this.view.steps.map((step) => {
                const key = keyOf(step);
                const allowed = step.allowedChanges;
                const editable = this.editable && allowed.length > 0;
                return {
                    key,
                    title: step.process?.label || step.station?.name || '–',
                    // übersprungen ist nicht erledigt
                    state: step.status === 'skipped' ? 'dropped' : step.state,
                    station: step.station,
                    values: step.fields.filter((f) => f.value !== null && f.value !== '').filter((f) => {
                        // gleicher Wert wie im Schritt davor (z. B. Material): nur einmal nennen
                        const repeated = shown[f.key] === f.value && !f.deviation && f.origin?.type !== 'manual';
                        shown[f.key] = f.value;
                        return !repeated;
                    }).map((f) => ({
                        label: f.label, value: f.valueLabel ?? String(f.value), manual: f.origin?.type === 'manual', deviation: !!f.deviation,
                    })),
                    instruction: this.instructionOf(key),
                    manual: step.origin === 'manual',
                    deviation: step.fields.filter((f) => f.deviation).map((f) => this.$tc('ld-opus.route.orderedField', 0, {
                        name: f.label, value: f.deviation.orderedLabel,
                    })).join(' · '),
                    canEdit: editable,
                    canDrop: editable && (allowed.includes('drop') || allowed.includes('restore')),
                    canMoveUp: editable && this.canMove(key, -1),
                    canMoveDown: editable && this.canMove(key, 1),
                    lockedReason: step.lockedReason,
                };
            });
        },
    },

    watch: {
        jobId() {
            this.reset();
            this.load();
        },
        revision(value) {
            if (this.base && value !== this.base.job.revision && !this.saving) {
                this.load(true);
            }
        },
        dirty(value) {
            this.$emit('dirty', value);
        },
        nextLabel(value) {
            this.$emit('next', value);
        },
    },

    created() {
        this.request = 0;
        this.timer = null;
        this.newSteps = 0;
        this.load();
    },

    beforeUnmount() {
        window.clearTimeout(this.timer);
    },

    methods: {
        /** Schritte, die beim Speichern in `steps` stehen müssen: noch nicht begonnen und nicht weggelassen. */
        writable(steps) {
            return steps.filter((s) => ['current', 'planned'].includes(s.state) && s.status === 'waiting');
        },

        stepOf(key) {
            return this.view.steps.find((s) => keyOf(s) === key);
        },

        may(key, change) {
            return !!this.stepOf(key)?.allowedChanges.includes(change);
        },

        reset() {
            window.clearTimeout(this.timer);
            this.request += 1;
            this.order = this.baseOrder.slice();
            this.edits = {};
            this.allInstruction = undefined;
            this.adding = false;
            this.writingAll = false;
            this.error = null;
            this.view = this.base;
        },

        /** keep: eigene Eingaben behalten, wenn noch dieselben Schritte offen sind. */
        async load(keep = false) {
            const wasDirty = keep && this.dirty;
            const before = this.baseOrder.slice().sort().join();
            this.isLoading = true;
            this.loadError = null;
            try {
                this.base = await opusApi.route(this.jobId);
                this.$emit('loaded', this.canEdit ? this.base.access.level : 'view');
                if (wasDirty && before === this.baseOrder.slice().sort().join()) {
                    await this.preview();
                    return;
                }
                this.reset();
                if (wasDirty) {
                    this.createNotificationWarning({ message: this.$tc('ld-opus.route.changedElsewhere') });
                }
            } catch (error) {
                this.base = null;
                this.view = null;
                this.$emit('loaded', 'view');
                this.loadError = apiError(error).detail || this.$tc('ld-opus.route.loadFailed');
            } finally {
                this.isLoading = false;
            }
        },

        // ---------------- Eingaben ----------------

        edit(key, values) {
            const next = { ...this.edits[key], ...values };
            const base = this.base.steps.find((s) => keyOf(s) === key);
            if (base) {
                // zurück auf den gespeicherten Wert = keine Änderung
                if ('stationId' in next && same(next.stationId, base.station?.id)) {
                    delete next.stationId;
                }
                if (next.settings) {
                    next.settings = Object.fromEntries(Object.entries(next.settings)
                        .filter(([name, value]) => !same(value, base.fields.find((f) => f.key === name)?.value)));
                    if (!Object.keys(next.settings).length) {
                        delete next.settings;
                    }
                }
                if ('instruction' in next && same(next.instruction || null, base.instruction?.text)) {
                    delete next.instruction;
                }
                if ('drop' in next && next.drop === (base.state === 'dropped')) {
                    delete next.drop;
                }
            }
            const edits = { ...this.edits };
            if (Object.keys(next).length) {
                edits[key] = next;
            } else {
                delete edits[key];
            }
            this.edits = edits;
            this.schedule();
        },

        stationId(key) {
            const edit = this.edits[key];
            return edit && 'stationId' in edit ? edit.stationId : (this.stepOf(key).station?.id ?? null);
        },

        fieldValue(key, field) {
            const settings = this.edits[key]?.settings;
            return settings && field.key in settings ? settings[field.key] : field.value;
        },

        instructionOf(key) {
            const edit = this.edits[key];
            return edit && 'instruction' in edit ? (edit.instruction || '') : (this.stepOf(key)?.instruction?.text || '');
        },

        setStation(key, stationId) {
            this.edit(key, { stationId });
        },

        setField(key, field, value) {
            this.edit(key, { settings: { ...this.edits[key]?.settings, [field.key]: value } });
        },

        setInstruction(key, text) {
            this.edit(key, { instruction: text || null });
        },

        async writeAll() {
            this.writingAll = true;
            await this.$nextTick();
            this.$el.querySelector('.lu-route__all textarea')?.focus();
        },

        setJobInstruction(text) {
            this.allInstruction = same(text || null, this.base.instruction?.text) ? undefined : (text || null);
            this.schedule();
        },

        /** Platz des nächsten verschiebbaren Schritts in dieser Richtung; Weggelassene dazwischen zählen nicht. -1 = keiner. */
        neighbour(key, delta) {
            let index = this.order.indexOf(key);
            if (index < 0 || !this.may(key, 'move')) {
                return -1;
            }
            do {
                index += delta;
            } while (this.stepOf(this.order[index])?.state === 'dropped');
            return this.order[index] && this.may(this.order[index], 'move') ? index : -1;
        },

        canMove(key, delta) {
            return this.neighbour(key, delta) >= 0;
        },

        reorder({ key, delta }) {
            if (!this.canMove(key, delta)) {
                return;
            }
            const order = this.order.slice();
            const target = this.neighbour(key, delta);
            order.splice(target, 0, order.splice(order.indexOf(key), 1)[0]);
            this.order = order;
            this.schedule(0);
        },

        drop({ key, drop }) {
            if (this.edits[key]?.processId) {
                // neuer, noch nicht gespeicherter Schritt: wieder wegnehmen
                this.order = this.order.filter((k) => k !== key);
                const edits = { ...this.edits };
                delete edits[key];
                this.edits = edits;
                this.schedule(0);
                return;
            }
            if (!drop && !this.order.includes(key)) {
                // Weggelassenes kommt an seine alte Stelle zurück: vor den nächsten offenen Schritt der gezeigten Reihenfolge
                const keys = this.view.steps.map(keyOf);
                const next = keys.slice(keys.indexOf(key) + 1).find((k) => this.order.includes(k));
                const order = this.order.slice();
                order.splice(next ? order.indexOf(next) : order.length, 0, key);
                this.order = order;
            } else if (drop && !this.baseOrder.includes(key)) {
                this.order = this.order.filter((k) => k !== key);
            }
            this.edit(key, { drop });
            this.schedule(0);
        },

        /** Neuer Schritt vor den letzten gesperrten (Verpackung); Reihenfolge danach frei. */
        addStep(entry) {
            this.newSteps += 1;
            const ref = `neu-${this.newSteps}`;
            const order = this.order.slice();
            let index = order.length;
            while (index > 0 && !this.may(order[index - 1], 'move') && this.stepOf(order[index - 1])?.state !== 'current') {
                index -= 1;
            }
            order.splice(index, 0, ref);
            this.order = order;
            this.edits = { ...this.edits, [ref]: { processId: entry.process.id } };
            this.adding = false;
            this.open = [...this.open, ref];
            this.schedule(0);
        },

        useSuggestion() {
            const edits = {};
            // Anweisungen gehören nicht zum Vorschlag und bleiben
            Object.entries(this.edits).forEach(([key, edit]) => {
                if ('instruction' in edit && !edit.processId) {
                    edits[key] = { instruction: edit.instruction };
                }
            });
            this.base.suggestion.steps.forEach(({ id, ref, ...rest }) => {
                if (Object.keys(rest).length) {
                    edits[id || ref] = { ...edits[id || ref], ...rest };
                }
            });
            this.edits = edits;
            this.order = this.base.suggestion.steps.map((s) => s.id || s.ref);
            this.schedule(0);
        },

        discard() {
            this.reset();
        },

        // ---------------- Vorschau und Speichern ----------------

        body() {
            const steps = this.order.map((key) => {
                const { processId, ...edit } = this.edits[key] || {};
                return processId ? { ref: key, processId, ...edit } : { id: key, ...edit };
            });
            // Anweisung an einem laufenden oder angehaltenen Schritt; er steht nicht in der Reihenfolge der offenen
            const extra = Object.entries(this.edits)
                .filter(([key, edit]) => !this.order.includes(key) && 'instruction' in edit)
                .map(([key, edit]) => ({ id: key, instruction: edit.instruction }));
            const all = [...extra, ...steps];
            return {
                expectedRevision: this.base.job.revision,
                ...(this.allInstruction !== undefined ? { instruction: this.allInstruction } : {}),
                ...(all.length ? { steps: all } : {}),
            };
        },

        schedule(delay = PREVIEW_MS) {
            window.clearTimeout(this.timer);
            this.error = null;
            this.timer = window.setTimeout(() => this.preview(), delay);
        },

        async preview() {
            window.clearTimeout(this.timer);
            this.request += 1;
            const request = this.request;
            if (!this.dirty) {
                this.view = this.base;
                return;
            }
            try {
                const view = await opusApi.routePreview(this.jobId, this.body());
                if (request === this.request) {
                    this.view = view;
                }
            } catch (error) {
                if (request === this.request) {
                    this.fail(error);
                }
            }
        },

        /** Derselbe Satz an mehreren Schritten (z. B. Material an RIP und Druck) steht nur einmal da; bestätigt werden alle. */
        distinct(warnings) {
            return warnings.filter((w, i) => warnings.findIndex((other) => other.message === w.message) === i);
        },

        /** Warnungen, die erst durch diese Änderung entstehen und eine Bestätigung brauchen. */
        openWarnings() {
            const known = this.base.warnings.map((w) => w.key);
            return this.view.warnings.filter((w) => w.confirm && !known.includes(w.key));
        },

        /** Hauptknopf der Akte: ohne Änderung nur weiter, sonst erst speichern. */
        async confirm() {
            if (!this.view || this.saving) {
                return;
            }
            if (!this.dirty) {
                this.$emit('forward');
                return;
            }
            await this.save({ forward: true });
        },

        async save({ forward = false, confirmed = null, gang = null } = {}) {
            if (this.saving) {
                return;
            }
            this.error = null;
            this.saving = true;
            try {
                // letzter Stand der Eingaben, bevor nach Bestätigungen gefragt wird
                await this.preview();
                if (this.error) {
                    this.$nextTick(() => this.$el.querySelector?.('.ldd-route__error')?.scrollIntoView({ block: 'center' }));
                    return;
                }
                const warnings = this.openWarnings();
                if (confirmed === null && warnings.length) {
                    this.asking = { warnings, forward, gang };
                    return;
                }
                const saved = await opusApi.routeSave(this.jobId, {
                    ...this.body(),
                    confirmedWarnings: confirmed || [],
                    ...(gang ? { gang } : {}),
                });
                this.base = saved;
                this.reset();
                this.open = [];
                this.createNotificationSuccess({ message: this.$tc('ld-opus.route.saved', 0, { number: saved.job.jobNumber }) });
                this.$emit('saved', { forward, revision: saved.job.revision });
            } catch (error) {
                this.fail(error, { forward, confirmed, gang });
            } finally {
                this.saving = false;
            }
        },

        async answerWarnings() {
            const { warnings, forward, gang } = this.asking;
            this.asking = null;
            await this.$nextTick();
            this.save({ forward, gang, confirmed: warnings.map((w) => w.key) });
        },

        async answerGang(scope) {
            const { revision, forward, confirmed } = this.gangAsking;
            this.gangAsking = null;
            await this.$nextTick();
            this.save({ forward, confirmed, gang: { scope, expectedRevision: revision } });
        },

        fail(error, { forward = false, confirmed = null, gang = null } = {}) {
            const { code, detail, meta } = apiError(error);
            if (code === 'OPUS__ROUTE_CONFIRMATION_REQUIRED') {
                this.asking = { warnings: meta.warnings.filter((w) => w.confirm), forward, gang };
            } else if (code === 'OPUS__GANG_DECISION_REQUIRED') {
                this.gangAsking = { text: detail, number: meta.gang.number, revision: meta.gang.revision, forward, confirmed };
            } else if (code === 'OPUS__JOB_CHANGED') {
                this.createNotificationWarning({ message: detail || this.$tc('ld-opus.errors.conflict') });
                this.load(true);
            } else {
                this.error = (meta?.errors || []).map((e) => e.message).join(' ') || detail || this.$tc('ld-opus.errors.action');
                if (forward) {
                    // der Knopf steht oben, die Meldung am Weg
                    this.$nextTick(() => this.$el.querySelector?.('.ldd-route__error')?.scrollIntoView({ block: 'center' }));
                }
            }
        },

        machineOptions(key) {
            return this.stepOf(key).machines.map((m) => ({
                value: m.station.id,
                title: m.station.name,
                meta: this.$tc('ld-opus.route.waiting', m.waiting, { n: m.waiting }),
                tags: m.suggested ? [this.$tc('ld-opus.route.suggested')] : [],
                warnings: m.issues.map((i) => i.message),
            }));
        },
    },
};
