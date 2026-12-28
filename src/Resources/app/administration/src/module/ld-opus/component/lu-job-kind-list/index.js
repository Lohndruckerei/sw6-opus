import { jobKindsApi, loadJobKinds } from '../../service/job-kinds';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * 0.14: Einstellung „Job-Arten“ (GET job-kinds, ld_opus.viewer; Pflege ld_opus.admin). Die Art steht als Präfix vor
 * der Jobnummer, z. B. „ND_270001 - 1“, und als farbiger Chip an Stationen, in der Akte und auf dem Laufzettel.
 * ND „Nachdruck“ und REKLA „Reklamation“ sind vorbelegt (Kürzel fest, nicht löschbar). Eigene Arten (z. B. MUSTER)
 * sind bei „Ersatz produzieren“ wählbar. Löschen geht nur ohne Jobs (sonst 409 JOB_KIND_IN_USE) – dann deaktivieren.
 */
export default {
    template: `
<section class="lu-job-kind-list">
    <ldd-info-card name="setup-job-kinds" :title="$tc('ld-opus.setup.jobKinds.infoTitle')">
        {{ $tc('ld-opus.setup.jobKinds.infoText') }}
    </ldd-info-card>

    <mt-banner v-if="isDemo" class="lu-workspace__demo" variant="attention" :title="$tc('ld-opus.workspace.demoTitle')">
        {{ $tc('ld-opus.setup.jobKinds.demoText') }}
    </mt-banner>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="editing = {}"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.jobKinds.create') }}
        </mt-button>
    </div>

    <div v-if="kinds.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-opus.setup.jobKinds.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.jobKinds.columnExample') }}</th>
                    <th>{{ $tc('ld-opus.setup.jobKinds.columnJobs') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="kind in kinds" :key="kind.code" :class="{ 'is--inactive': !kind.active }">
                    <td>
                        <div class="ldd-namecell">
                            <lu-job-kind-chip :kind="kind.code" />
                            <div>
                                <a href="#" @click.prevent="editing = kind">{{ kind.label }}</a>
                                <small><code>{{ kind.code }}</code>
                                    <template v-if="kind.system"> · {{ $tc('ld-opus.setup.jobKinds.system') }}</template></small>
                            </div>
                        </div>
                    </td>
                    <td><code>{{ kind.code }}_270001 - 1</code> · <code>{{ kind.code }}2_270001 - 1</code></td>
                    <td class="lu-num-inline">{{ kind.jobCount }}</td>
                    <td>
                        <ldd-status v-if="!kind.active" state="off" :label="$tc('ld-opus.setup.inactive')" />
                        <ldd-status v-else state="ok" :label="$tc('ld-opus.setup.active')" />
                    </td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="editing = kind">
                                {{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: deleteHint(kind), disabled: canDelete(kind) }"
                                variant="danger"
                                :disabled="!canDelete(kind)"
                                @click="deleting = kind"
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
        :headline="$tc('ld-opus.setup.jobKinds.emptyTitle')"
        :description="$tc('ld-opus.setup.jobKinds.emptyText')"
        icon="regular-repeat"
    />

    <div v-if="editing">
        <lu-job-kind-modal :job-kind="editing" :can-admin="canAdmin" :count="kinds.length" @close="editing = null" @saved="onSaved" />
    </div>

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.jobKinds.deleteTitle', 0, { name: deleting.label })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.jobKinds.deleteText', 0, { code: deleting.code }) }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.jobKinds.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    props: {
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        return { kinds: [], isLoading: false, isSaving: false, editing: null, deleting: null, isDemo: false };
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                this.kinds = (await jobKindsApi.list()).items || [];
                this.isDemo = jobKindsApi.isDemo();
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        canDelete(kind) {
            return this.canAdmin && !kind.system && !kind.jobCount;
        },

        deleteHint(kind) {
            if (!this.canAdmin) {
                return this.$tc('ld-opus.setup.noPermission');
            }
            if (kind.system) {
                return this.$tc('ld-opus.setup.jobKinds.systemHint');
            }
            return kind.jobCount ? this.$tc('ld-opus.setup.jobKinds.inUseHint', kind.jobCount, { n: kind.jobCount }) : '';
        },

        async remove() {
            const kind = this.deleting;
            this.isSaving = true;
            try {
                await jobKindsApi.remove(kind.code);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.jobKinds.deleted', 0, { name: kind.label }) });
            } catch (error) {
                const { status, detail } = apiError(error);
                (status === 409 ? this.createNotificationWarning : this.createNotificationError)({ message: detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.deleting = null;
                this.isSaving = false;
                this.refresh();
            }
        },

        onSaved() {
            this.editing = null;
            this.refresh();
        },

        /** Liste und gemeinsame Chips (Name, Farbe) neu laden */
        refresh() {
            this.load();
            loadJobKinds(true);
        },
    },
};
