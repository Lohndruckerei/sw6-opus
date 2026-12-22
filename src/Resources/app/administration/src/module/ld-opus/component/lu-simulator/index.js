import setupApi, { fieldErrors } from '../../service/setup-api';
import opusApi, { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * Simulator (0.2, KONZEPT 2): „Diese Konfiguration durchläuft …“. 0.7: je Zeile Prozess, Maschine (auch „ohne
 * Maschine“), Einstellungen mit Herkunft und aufklappbar die Kandidaten der Maschinenwahl. Eingabe als Konfiguration (Kalkulation, Material,
 * Format, Optionen, Menge, Express) oder per Jobnummer (dann mit gespeicherter Route zum Vergleich). Im Regel-Editor
 * (draftRule) rechnet er automatisch mit dem ungespeicherten Stand nach. Ändert nichts.
 * 0.10: Aktion „Einstellung aus der Bestellung“ im Ablauf mit dem Wert aus der Bestellung (orderValue) und den Gründen
 * unmapped (Warnung), order_value_ignored und order_value_missing; die Einstellungen am Schritt zeigen „aus Bestellung“.
 */
export default {
    template: `
<section class="lu-simulator" :class="{ 'is--compact': compact }">
    <ldd-info-card v-if="!compact" name="setup-simulator" :title="$tc('ld-opus.setup.sim.infoTitle')">
        {{ $tc('ld-opus.setup.sim.infoText') }}
    </ldd-info-card>

    <mt-card :title="compact ? $tc('ld-opus.setup.sim.testTitle') : $tc('ld-opus.setup.sim.inputTitle')" position-identifier="lu-simulator-input">
        <div class="lu-form" :class="{ 'lu-form--grid': !compact }">
            <div class="lu-simulator__job">
                <mt-text-field v-if="canSearchJobs" v-model="jobTerm" :label="$tc('ld-opus.setup.sim.job')" :help-text="$tc('ld-opus.setup.sim.jobHelp')"
                    :placeholder="$tc('ld-opus.search.placeholder')" @keydown.enter.prevent="takeJob" />
                <mt-button v-if="canSearchJobs" variant="secondary" size="small" :disabled="jobTerm.trim().length < 2" @click="takeJob">{{ $tc('ld-opus.setup.sim.takeJob') }}</mt-button>
            </div>
            <p v-if="job" class="ldd-muted">
                {{ $tc('ld-opus.setup.sim.usingJob', 0, { number: job.jobNumber }) }}
                <a href="#" @click.prevent="clearJob">{{ $tc('ld-opus.setup.sim.clearJob') }}</a>
            </p>

            <template v-if="!job">
                <mt-select v-model="config.calculation" :label="$tc('ld-opus.job.calculation')" :help-text="$tc('ld-opus.setup.sim.calculationHelp')"
                    :options="keyOptions('calculation')" />
                <mt-select v-model="config.material" :label="$tc('ld-opus.job.material')" :help-text="$tc('ld-opus.setup.sim.materialHelp')"
                    :options="keyOptions('material')" />
                <mt-number-field v-model="config.widthMm" :min="0" :label="$tc('ld-opus.setup.sim.width')" :help-text="$tc('ld-opus.setup.sim.widthHelp')" />
                <mt-number-field v-model="config.heightMm" :min="0" :label="$tc('ld-opus.setup.sim.height')" :help-text="$tc('ld-opus.setup.sim.heightHelp')" />
                <mt-number-field v-model="config.quantity" number-type="int" :min="1" :label="$tc('ld-opus.job.quantity')" :help-text="$tc('ld-opus.setup.sim.quantityHelp')" />
                <mt-select v-for="group in vocabulary.options" :key="group.group" v-model="config.options[group.group]" :label="group.label"
                    :help-text="$tc('ld-opus.setup.sim.optionHelp', 0, { group: group.label })" :options="optionValues(group)" />
                <mt-select v-model="config.express" :label="$tc('ld-opus.job.express')" :help-text="$tc('ld-opus.setup.sim.expressHelp')" :options="expressOptions" />
                <p v-if="(vocabulary.print || []).length" class="lu-simulator__group">
                    {{ $tc('ld-opus.setup.sim.printGroup') }} <sw-help-text :text="$tc('ld-opus.setup.sim.printGroupHelp')" />
                </p>
                <mt-select v-for="field in vocabulary.print || []" :key="'print-' + field.field" v-model="config.print[field.field]" :label="field.label"
                    :help-text="$tc('ld-opus.setup.sim.printHelp', 0, { field: field.label })" :options="printValues(field)" />
            </template>
        </div>
        <mt-button v-if="!compact" variant="primary" :disabled="isRunning" @click="run">
            <mt-icon name="regular-play" size="14px" /> {{ $tc('ld-opus.setup.sim.run') }}
        </mt-button>
    </mt-card>

    <mt-card v-if="result" :title="$tc('ld-opus.setup.sim.resultTitle')" position-identifier="lu-simulator-result">
        <p v-if="draftRule" class="ldd-muted">{{ $tc('ld-opus.setup.sim.withDraft') }}</p>
        <ol class="lu-simulator__route">
            <li v-for="(step, index) in result.steps" :key="stepKey(step, index)" :class="{ 'is--warn': !step.station }">
                <span class="lu-job-file__pos">{{ index + 1 }}</span>
                <div>
                    <strong v-if="step.station">{{ step.station.name }}</strong>
                    <strong v-else class="lu-simulator__nomachine">{{ $tc('ld-opus.machine.none') }}</strong>
                    <span v-if="step.process" class="ldd-muted"> · {{ step.process.label }}</span>
                    <ldd-chip v-if="step.origin.type === 'rule'" :color="step.origin.draft ? 'c2' : 'c1'" icon="regular-sliders-v"
                        :label="step.origin.ruleName" :title="$tc(step.origin.draft ? 'ld-opus.setup.sim.fromDraft' : 'ld-opus.job.origin.rule')" />
                    <ldd-chip v-else color="c3" icon="regular-list" :label="$tc('ld-opus.setup.sim.fromRoute')" />
                    <div v-if="step.note" class="lu-job-file__note">{{ step.note }}</div>
                    <lu-machine-choice v-if="step.machine || (step.settings && step.settings.length)" :settings="step.settings || []" :machine="step.machine || null" />
                </div>
            </li>
        </ol>
        <p class="ldd-muted">
            {{ $tc('ld-opus.setup.sim.priority', 0, { n: result.priority }) }} ·
            {{ $tc(result.express ? 'ld-opus.setup.sim.expressYes' : 'ld-opus.setup.sim.expressNo') }}
        </p>
        <p v-if="actualText" class="ldd-muted">
            {{ $tc('ld-opus.setup.sim.actualRoute') }} {{ actualText }}
            <template v-if="routeDiffers"> · <strong>{{ $tc('ld-opus.setup.sim.routeDiffers') }}</strong></template>
        </p>

        <details class="lu-simulator__trace" :open="!compact">
            <summary>{{ $tc('ld-opus.setup.sim.traceTitle', result.trace.length, { n: result.trace.length }) }}</summary>
            <ul>
                <li v-for="(entry, index) in result.trace" :key="index" :class="{ 'is--off': !entry.matched }">
                    <ldd-status :state="entry.matched ? 'ok' : 'off'" :label="$tc(entry.matched ? 'ld-opus.setup.sim.matched' : 'ld-opus.setup.sim.notMatched')" />
                    <strong>{{ entry.name }}</strong>
                    <ldd-chip v-if="entry.draft" color="c2" :label="$tc('ld-opus.setup.sim.draft')" />
                    <span class="ldd-muted">· {{ $tc('ld-opus.setup.rules.columnPriority') }} {{ entry.priority }}</span>
                    <ul v-if="entry.actions.length">
                        <li v-for="(action, i) in entry.actions" :key="i">
                            <mt-icon :name="actionIcon(action)" size="12px" />
                            {{ actionText(action) }}
                            <ldd-status v-if="action.reason && orderReasons.includes(action.reason)" :state="action.reason === 'unmapped' ? 'warn' : 'off'"
                                :label="$tc('ld-opus.setup.sim.orderReasons.' + action.reason)" />
                            <span v-if="action.info" class="ldd-muted"> – {{ action.info }}</span>
                        </li>
                    </ul>
                </li>
            </ul>
        </details>
    </mt-card>

    <mt-banner v-if="draftErrors" variant="attention">{{ draftErrors }}</mt-banner>
</section>`,

    mixins: [Mixin.getByName('notification')],

    props: {
        draftRule: { type: Object, default: null },
        compact: { type: Boolean, default: false },
    },

    data() {
        return {
            vocabulary: { calculation: [], material: [], options: [], print: [] },
            config: { calculation: 'folie', material: '', widthMm: 500, heightMm: 300, quantity: 50, options: {}, print: { sides: '', white: '', whiteOrder: '' }, express: 'auto' },
            jobTerm: '',
            job: null,
            result: null,
            draftErrors: null,
            isRunning: false,
            timer: null,
            orderReasons: ['unmapped', 'order_value_ignored', 'order_value_missing'],
        };
    },

    computed: {
        /** Arbeitsaufträge suchen nur mit ld_opus.viewer; mit „Einrichtung ansehen“ allein bleibt die eigene Konfiguration. */
        canSearchJobs() {
            return Shopware.Service('acl').can('ld_opus.viewer');
        },
        expressOptions() {
            return [
                { value: 'auto', label: this.$tc('ld-opus.setup.sim.expressAuto') },
                { value: 'yes', label: this.$tc('ld-opus.setup.sim.expressYes') },
                { value: 'no', label: this.$tc('ld-opus.setup.sim.expressNo') },
            ];
        },
        request() {
            const request = {};
            if (this.job) {
                request.jobId = this.job.id;
            } else {
                const c = this.config;
                const configuration = {
                    calculation: c.calculation ? { key: c.calculation } : null,
                    material: c.material ? { key: c.material } : null,
                    format: c.widthMm > 0 && c.heightMm > 0 ? { widthMm: Number(c.widthMm), heightMm: Number(c.heightMm) } : null,
                    options: Object.entries(c.options).filter(([, v]) => v).map(([group, value]) => ({ group, value })),
                };
                // 0.15: Druckangaben nur mitschicken, wenn mindestens ein Feld gewählt ist (sonst wie eine Bestellung ohne Angabe)
                const print = Object.fromEntries(Object.entries(c.print).map(([field, v]) => [field, v === '' ? null : v]));
                if (Object.values(print).some((v) => v !== null)) {
                    configuration.print = print;
                }
                Object.assign(request, {
                    configuration,
                    quantity: Math.max(1, Number(c.quantity) || 1),
                    express: c.express === 'auto' ? null : c.express === 'yes',
                });
            }
            if (this.draftRule) {
                request.draftRule = this.draftRule;
            }
            return request;
        },
        /** 0.7: actualSteps (mit Prozess, auch ohne Maschine); vorher nur actualRoute (Stationen). */
        actualList() {
            if (Array.isArray(this.result?.actualSteps)) {
                return this.result.actualSteps.map((s) => ({ id: s.station?.id || `p:${s.process?.id}`, text: s.station?.shortName || `${s.process?.label || '?'} (${this.$tc('ld-opus.machine.noneShort')})` }));
            }
            return (this.result?.actualRoute || []).map((s) => ({ id: s.id, text: s.shortName }));
        },
        actualText() {
            return this.actualList.map((s) => s.text).join(' → ');
        },
        routeDiffers() {
            const actual = this.actualList.map((s) => s.id).join();
            return actual && actual !== this.result.steps.map((s) => s.station?.id || `p:${s.process?.id}`).join();
        },
    },

    watch: {
        request: {
            deep: true,
            handler() {
                if (this.compact) {
                    window.clearTimeout(this.timer);
                    this.timer = window.setTimeout(() => this.run(), 400);
                }
            },
        },
    },

    async created() {
        try {
            this.vocabulary = (await setupApi.conditions()).vocabulary;
            // Vorbelegung wie das Beispiel aus KONZEPT 2 (Folie glänzend laminiert, Freiformschnitt), soweit bekannt
            const pick = (group, value) => (this.vocabulary.options.find((g) => g.group === group)?.values.some((v) => v.key === value) ? value : '');
            this.config.options = Object.fromEntries(this.vocabulary.options.map((g) => [g.group, '']));
            Object.assign(this.config.options, { laminat: pick('laminat', 'glaenzend'), schnitt: pick('schnitt', 'freiform') });
            this.config.material = this.vocabulary.material[0]?.key || '';
        } catch {
            // ohne Auswahlhilfe bleiben die Felder frei
        }
        if (this.compact) {
            this.run();
        }
    },

    beforeUnmount() {
        window.clearTimeout(this.timer);
    },

    methods: {
        keyOptions(type) {
            return [{ value: '', label: this.$tc('ld-opus.setup.sim.none') }, ...(this.vocabulary[type] || []).map((v) => ({ value: v.key, label: v.label }))];
        },
        /** 0.15: Werte eines Felds der Druckangabe, „keine Angabe“ zuerst */
        printValues(field) {
            return [{ value: '', label: this.$tc('ld-opus.setup.sim.printNone') }, ...field.values.map((v) => ({ value: v.key, label: v.label }))];
        },
        optionValues(group) {
            return [{ value: '', label: this.$tc('ld-opus.setup.sim.none') }, ...group.values.map((v) => ({ value: v.key, label: v.label }))];
        },

        async takeJob() {
            try {
                const { items } = await opusApi.search(this.jobTerm.trim());
                if (!items.length) {
                    this.createNotificationInfo({ message: this.$tc('ld-opus.search.none', 0, { term: this.jobTerm.trim() }) });
                    return;
                }
                this.job = items[0];
                this.run();
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            }
        },

        clearJob() {
            this.job = null;
            this.jobTerm = '';
            this.run();
        },

        async run() {
            this.isRunning = true;
            try {
                this.result = this.withNames(await setupApi.simulate(this.request));
                this.draftErrors = null;
            } catch (error) {
                const { status, detail } = apiError(error);
                if (status === 422 && this.draftRule) {
                    // ungültiger Entwurf: Simulator zeigt den letzten gültigen Stand, der Editor markiert die Felder beim Speichern
                    this.draftErrors = Object.values(fieldErrors(error, 'draftRule/')).join(' · ') || detail;
                } else {
                    this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
                }
            } finally {
                this.isRunning = false;
            }
        },

        /**
         * Nachschliff N11: Im Simulator ohne echten Job kennt der Server zu Werten aus der Bestellung nur den Schlüssel
         * (orderValue.label, origin.orderSource.label null). Die Namen stehen im Vokabular (routing/conditions, seit Kern
         * 0.10.1 aus Mensura), z. B. „Laminat: 5J Anti-Graffiti“ statt „laminat: anti_graffiti“. Fehlende Namen hier ergänzen;
         * Namen vom Server haben Vorrang.
         */
        withNames(result) {
            const named = (value) => {
                if (!value || !value.key) {
                    return value;
                }
                if (value.type === 'material') {
                    const material = (this.vocabulary.material || []).find((m) => m.key === value.key);
                    return { ...value, label: value.label || material?.label || null };
                }
                const group = (this.vocabulary.options || []).find((g) => g.group === value.group);
                const option = group?.values.find((v) => v.key === value.key);
                return { ...value, groupLabel: value.groupLabel || group?.label || null, label: value.label || option?.label || null };
            };
            (result.trace || []).forEach((entry) => (entry.actions || []).forEach((action) => {
                if (action.orderValue) {
                    action.orderValue = named(action.orderValue);
                }
                if (action.setting?.origin?.orderSource) {
                    action.setting.origin.orderSource = named(action.setting.origin.orderSource);
                }
            }));
            (result.steps || []).forEach((step) => (step.settings || []).forEach((setting) => {
                if (setting.origin?.orderSource) {
                    setting.origin.orderSource = named(setting.origin.orderSource);
                }
            }));
            return result;
        },

        stepKey(step, index) {
            return `${index}-${step.station?.id || ''}-${step.process?.id || ''}`;
        },

        actionIcon(action) {
            if (action.reason === 'unmapped') {
                return 'regular-exclamation-triangle';
            }
            return action.applied ? 'regular-checkmark-s' : 'regular-times-circle';
        },

        /** 0.10: Wert aus der Bestellung (orderValue), z. B. „Laminat: 3J Laminat matt“ bzw. „Material: Orafol 3551“. */
        orderText(value) {
            if (!value) {
                return this.$tc('ld-opus.setup.sim.orderNone');
            }
            const group = value.type === 'material' ? this.$tc('ld-opus.machine.origin.orderMaterial') : (value.groupLabel || value.group);
            return `${group}: ${value.label || value.key}`;
        },

        actionText(action) {
            if (action.type === 'setSettingFromOrder') {
                const process = action.process?.label || '?';
                const order = this.orderText(action.orderValue);
                return action.setting
                    ? this.$tc('ld-opus.setup.sim.actions.setSettingFromOrder', 0, { process, setting: action.setting.label, value: action.setting.valueLabel, order })
                    : this.$tc('ld-opus.setup.sim.actions.setSettingFromOrderNone', 0, { process, order });
            }
            const key = `ld-opus.setup.sim.actions.${action.type}`;
            const text = this.$tc(key, 0, {
                station: action.station?.name || '?',
                with: action.withStation?.name || '?',
                process: action.process?.label || '?',
                setting: action.setting?.label || '?',
                value: action.setting?.valueLabel || '?',
            });
            return text === key ? action.type : text;
        },
    },
};
