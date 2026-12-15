import setupApi, { fieldErrors } from '../../service/setup-api';
import { apiError } from '../../service/opus-api';
import { formatDateTime } from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;

const clone = (value) => JSON.parse(JSON.stringify(value));

/**
 * Regel anlegen oder bearbeiten (0.2; 0.7 mit Prozess-, Einstellungs- und Maschinenaktionen). Links Name, Priorität, Bedingungen (Gruppen UND/ODER) und Aktionen, rechts
 * der Simulator mit dem ungespeicherten Stand (draftRule) – so sieht man vor dem Speichern, was die Regel bewirkt.
 * Speichern schickt beim Ändern nur geänderte Felder und expectedUpdatedAt (409 bei gleichzeitiger Änderung).
 */
export default {
    template: `
<section class="lu-rule-editor">
    <mt-button class="lu-workspace__back" variant="secondary" @click="back">
        <mt-icon name="regular-chevron-left-xs" size="12px" /> {{ $tc('ld-opus.setup.rules.back') }}
    </mt-button>

    <mt-loader v-if="isLoading" />

    <template v-else-if="form">
        <div class="lu-rule-editor__grid">
            <div class="lu-rule-editor__main">
                <mt-card :title="isNew ? $tc('ld-opus.setup.rules.create') : form.name" position-identifier="lu-rule-editor-base">
                    <div class="lu-form">
                        <mt-text-field v-model="form.name" :label="$tc('ld-opus.setup.rules.fieldName')" :help-text="$tc('ld-opus.setup.rules.helpName')"
                            :error="err('name')" :disabled="!canAdmin" required />
                        <mt-textarea v-model="form.description" :label="$tc('ld-opus.setup.rules.fieldDescription')"
                            :help-text="$tc('ld-opus.setup.rules.helpDescription')" :maxlength="1000" :disabled="!canAdmin" />
                        <mt-number-field v-model="form.priority" number-type="int" :label="$tc('ld-opus.setup.rules.fieldPriority')"
                            :help-text="$tc('ld-opus.setup.rules.helpPriority')" :error="err('priority')" :disabled="!canAdmin" />
                        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.rules.fieldActive')" :help-text="$tc('ld-opus.setup.rules.helpActive')" :disabled="!canAdmin" />
                    </div>
                    <p v-if="!isNew && rule.updatedAt" class="ldd-muted">{{ $tc('ld-opus.setup.rules.updatedAt', 0, { time: formatDateTime(rule.updatedAt, { short: true }) }) }}</p>
                </mt-card>

                <mt-card :title="$tc('ld-opus.setup.rules.conditionsTitle')" position-identifier="lu-rule-editor-conditions">
                    <p class="ldd-muted lu-rule-editor__intro">{{ $tc('ld-opus.setup.rules.conditionsIntro') }}</p>
                    <lu-condition-node
                        :node="form.conditions"
                        :types="types"
                        :vocabulary="vocabulary"
                        :errors="errors"
                        path="conditions"
                        :depth="0"
                        :disabled="!canAdmin"
                    />
                </mt-card>

                <mt-card :title="$tc('ld-opus.setup.rules.actionsTitle')" position-identifier="lu-rule-editor-actions">
                    <p class="ldd-muted lu-rule-editor__intro">{{ $tc('ld-opus.setup.rules.actionsIntro') }}</p>
                    <lu-action-row
                        v-for="(action, index) in form.actions"
                        :key="index"
                        :action="action"
                        :index="index"
                        :stations="stations"
                        :processes="processes"
                        :setting-types="settingTypes"
                        :vocabulary="vocabulary"
                        :errors="errors"
                        :path="'actions/' + index"
                        :disabled="!canAdmin"
                        @remove="form.actions.splice(index, 1)"
                    />
                    <p v-if="err('actions')" class="lu-form__error">{{ errors.actions }}</p>
                    <mt-button v-if="canAdmin" variant="secondary" size="small" @click="addAction">
                        <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.act.add') }}
                    </mt-button>
                </mt-card>

                <div class="lu-setup__actions">
                    <mt-button
                        v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
                        variant="primary"
                        :disabled="!canAdmin || isSaving || !changed"
                        @click="save"
                    >
                        {{ $tc(isNew ? 'ld-opus.setup.rules.createButton' : 'ld-opus.setup.save') }}
                    </mt-button>
                    <span v-if="changed" class="ldd-muted">{{ $tc('ld-opus.setup.rules.unsaved') }}</span>
                </div>

                <mt-card v-if="!isNew" :title="$tc('ld-opus.setup.history')" position-identifier="lu-rule-editor-history">
                    <lu-change-log :key="logKey" kind="rule" :item-id="rule.id" />
                </mt-card>
            </div>

            <aside class="lu-rule-editor__side">
                <lu-simulator :draft-rule="draft" compact />
            </aside>
        </div>
    </template>
</section>`,

    mixins: [Mixin.getByName('notification')],

    props: {
        ruleId: { type: String, required: true },
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        return {
            rule: null,
            form: null,
            original: null,
            stations: [],
            processes: [],
            settingTypes: [],
            types: [],
            vocabulary: { calculation: [], material: [], options: [], print: [] },
            errors: {},
            isLoading: false,
            isSaving: false,
            logKey: 0,
        };
    },

    computed: {
        isNew() {
            return this.ruleId === 'neu';
        },
        payload() {
            const f = this.form;
            return {
                name: (f.name || '').trim(),
                description: (f.description || '').trim() || null,
                priority: Number.isInteger(f.priority) ? f.priority : Number(f.priority) || 0,
                active: f.active,
                conditions: f.conditions.conditions.length ? clone(f.conditions) : null,
                actions: clone(f.actions),
            };
        },
        draft() {
            if (!this.form || !this.payload.actions.length) {
                return null;
            }
            return { id: this.isNew ? null : this.rule.id, name: this.payload.name || this.$tc('ld-opus.setup.rules.draftName'), ...this.payload };
        },
        changes() {
            if (!this.original) {
                return this.payload;
            }
            return Object.fromEntries(Object.entries(this.payload).filter(([k, v]) => JSON.stringify(v) !== JSON.stringify(this.original[k])));
        },
        changed() {
            return Object.keys(this.changes).length > 0;
        },
        /** 0.7: neue Regeln wählen Prozesse, nicht Stationen (KONZEPT-STATIONEN 5). */
        defaultAction() {
            return this.processes.length ? 'addProcess' : 'addStation';
        },
    },

    watch: {
        ruleId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        formatDateTime,

        err(field) {
            return this.errors[field] ? { detail: this.errors[field] } : null;
        },

        toForm(rule) {
            return {
                name: rule.name || '',
                description: rule.description || '',
                priority: rule.priority ?? 0,
                active: rule.active ?? true,
                conditions: rule.conditions ? clone(rule.conditions) : { type: 'all', conditions: [] },
                actions: clone(rule.actions || []),
            };
        },

        setRule(rule) {
            this.rule = rule;
            this.form = this.toForm(rule);
            this.original = rule.id ? clone(this.payload) : null;
        },

        async load() {
            this.isLoading = true;
            this.errors = {};
            try {
                const [stations, conditions, rule, processes, settingTypes] = await Promise.all([
                    setupApi.stations(),
                    setupApi.conditions(),
                    this.isNew ? Promise.resolve(null) : setupApi.rule(this.ruleId),
                    setupApi.processes().catch(() => ({ processes: [] })),
                    setupApi.settingTypes().catch(() => ({ settingTypes: [] })),
                ]);
                this.stations = stations.stations;
                // 0.7: Prozessaktionen nur, wenn die Stationen Prozesse tragen (Kern 0.7, nicht die Testdaten vor 0.7)
                this.processes = this.stations.some((s) => s.processId) ? processes.processes : [];
                this.settingTypes = this.processes.length ? settingTypes.settingTypes : [];
                this.types = conditions.types;
                this.vocabulary = conditions.vocabulary;
                this.setRule(rule || { name: '', description: '', priority: 0, active: true, conditions: null, actions: [{ type: this.defaultAction }] });
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
                this.form = null;
            } finally {
                this.isLoading = false;
            }
        },

        addAction() {
            this.form.actions.push({ type: this.defaultAction });
        },

        async save() {
            this.isSaving = true;
            this.errors = {};
            try {
                const saved = this.isNew
                    ? await setupApi.createRule(this.payload)
                    : await setupApi.updateRule(this.rule.id, { ...this.changes, expectedUpdatedAt: this.rule.updatedAt });
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.rules.saved', 0, { name: saved.name }) });
                if (this.isNew) {
                    this.$router.replace({ name: 'ld.opus.setupRule', params: { ruleId: saved.id } });
                    return;
                }
                this.setRule(saved);
                this.logKey += 1;
            } catch (error) {
                const { status, detail, meta } = apiError(error);
                if (status === 422) {
                    this.errors = fieldErrors(error);
                    this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
                } else if (status === 409 && meta?.rule) {
                    this.setRule(meta.rule);
                    this.createNotificationWarning({ message: detail || this.$tc('ld-opus.errors.conflict') });
                } else {
                    this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
                }
            } finally {
                this.isSaving = false;
            }
        },

        back() {
            this.$router.push({ name: 'ld.opus.setup', params: { tab: 'regeln' } });
        },
    },
};
