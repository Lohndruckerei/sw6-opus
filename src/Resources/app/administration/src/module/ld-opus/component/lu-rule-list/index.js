import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/** Routing-Regeln (0.2): Liste in Anwendungsreihenfolge mit lesbarer Kurzform; Klick öffnet den Editor. */
export default {
    template: `
<section class="lu-rule-list">
    <ldd-info-card name="setup-rules" :title="$tc('ld-opus.setup.rules.infoTitle')">
        {{ $tc('ld-opus.setup.rules.infoText') }}
    </ldd-info-card>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="open('neu')"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.rules.create') }}
        </mt-button>
    </div>

    <div v-if="rules.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th class="lu-num-inline">{{ $tc('ld-opus.setup.rules.columnPriority') }}</th>
                    <th>{{ $tc('ld-opus.setup.rules.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.rules.columnConditions') }}</th>
                    <th>{{ $tc('ld-opus.setup.rules.columnActions') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="rule in rules" :key="rule.id" :class="{ 'is--inactive': !rule.active }">
                    <td class="lu-num-inline">{{ rule.priority }}</td>
                    <td>
                        <a href="#" class="lu-setup__strong" @click.prevent="open(rule.id)">{{ rule.name }}</a>
                        <div v-if="rule.description" class="ldd-muted">{{ rule.description }}</div>
                    </td>
                    <td>{{ rule.summary.conditions }}</td>
                    <td>{{ rule.summary.actions }}</td>
                    <td><ldd-status :state="rule.active ? 'ok' : 'off'" :label="$tc(rule.active ? 'ld-opus.setup.active' : 'ld-opus.setup.inactive')" /></td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="open(rule.id)">{{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}</sw-context-menu-item>
                            <sw-context-menu-item :disabled="!canAdmin" @click="toggle(rule)">
                                {{ $tc(rule.active ? 'ld-opus.setup.rules.deactivate' : 'ld-opus.setup.rules.activate') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
                                variant="danger"
                                :disabled="!canAdmin"
                                @click="deleting = rule"
                            >
                                {{ $tc('ld-opus.setup.delete') }}
                            </sw-context-menu-item>
                        </sw-context-button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <mt-empty-state
        v-else-if="!isLoading"
        :headline="$tc('ld-opus.setup.rules.emptyTitle')"
        :description="$tc('ld-opus.setup.rules.emptyText')"
        icon="regular-sliders-v"
        :button-text="canAdmin ? $tc('ld-opus.setup.rules.create') : null"
        @button-click="open('neu')"
    />

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.rules.deleteTitle', 0, { name: deleting.name })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.rules.deleteText') }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.rules.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    props: {
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        return { rules: [], isLoading: false, isSaving: false, deleting: null };
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                this.rules = (await setupApi.rules()).rules;
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        open(id) {
            this.$router.push({ name: 'ld.opus.setupRule', params: { ruleId: id } });
        },

        async toggle(rule) {
            try {
                await setupApi.updateRule(rule.id, { active: !rule.active, expectedUpdatedAt: rule.updatedAt });
                this.createNotificationSuccess({ message: this.$tc(rule.active ? 'ld-opus.setup.rules.deactivated' : 'ld-opus.setup.rules.activated', 0, { name: rule.name }) });
            } catch (error) {
                const { status, detail } = apiError(error);
                (status === 409 ? this.createNotificationWarning : this.createNotificationError)({ message: detail || this.$tc('ld-opus.errors.action') });
            }
            this.load();
        },

        async remove() {
            const rule = this.deleting;
            this.isSaving = true;
            try {
                await setupApi.deleteRule(rule.id);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.rules.deleted', 0, { name: rule.name }) });
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.isSaving = false;
                this.deleting = null;
                this.load();
            }
        },
    },
};
