import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * Prozesse pflegen (Admin-API 0.7, KONZEPT-STATIONEN 4.1): Ein Prozess sagt, *was* mit dem Job passiert (Druck,
 * Laminieren …), seine Stationen, *wo*. Reihenfolge = Reihenfolge der Schritte neuer Jobs; ziehen oder Hoch/Runter,
 * dann speichern. „Pflicht“ steht in jeder Route, „nur per Regel“ kommt nur über eine Regel dazu.
 * Lesen mit ld_opus.viewer, Pflege mit ld_opus.admin.
 */
export default {
    template: `
<section class="lu-process-list">
    <ldd-info-card name="setup-processes" :title="$tc('ld-opus.setup.processes.infoTitle')">
        {{ $tc('ld-opus.setup.processes.infoText') }}
    </ldd-info-card>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="editing = {}"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.processes.create') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="primary" :disabled="!canAdmin || isSaving" @click="saveOrder">
            {{ $tc('ld-opus.setup.processes.saveOrder') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="secondary" @click="load">{{ $tc('global.default.cancel') }}</mt-button>
        <span v-if="orderChanged" class="ldd-muted">{{ $tc('ld-opus.setup.processes.orderHint') }}</span>
    </div>

    <div v-if="processes.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th class="lu-setup__order-col">{{ $tc('ld-opus.setup.stations.columnOrder') }}</th>
                    <th>{{ $tc('ld-opus.setup.processes.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.processes.columnMode') }}</th>
                    <th>{{ $tc('ld-opus.setup.processes.columnStations') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(process, index) in processes"
                    :key="process.id"
                    :class="{ 'is--inactive': !process.active, 'is--dragging': dragIndex === index }"
                    :draggable="canAdmin"
                    @dragstart="dragIndex = index"
                    @dragover.prevent="dragOver(index)"
                    @dragend="dragIndex = null"
                >
                    <td class="lu-setup__order-col">
                        <span v-if="canAdmin" class="lu-process-list__grip" :title="$tc('ld-opus.setup.processes.dragHint')">
                            <mt-icon name="regular-grip-vertical" size="14px" />
                        </span>
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === 0"
                            :aria-label="$tc('ld-opus.setup.stations.moveUp', 0, { name: process.label })" @click="move(index, -1)">
                            <mt-icon name="regular-chevron-up-s" size="14px" />
                        </button>
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === processes.length - 1"
                            :aria-label="$tc('ld-opus.setup.stations.moveDown', 0, { name: process.label })" @click="move(index, 1)">
                            <mt-icon name="regular-chevron-down-s" size="14px" />
                        </button>
                    </td>
                    <td>
                        <div class="ldd-namecell">
                            <span class="ldd-sicon" :class="{ 'is--off': !process.active }"><mt-icon name="regular-list" size="18px" /></span>
                            <div>
                                <a href="#" @click.prevent="editing = process">{{ process.label }}</a>
                                <small>{{ defaultText(process) }}</small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <ldd-chip v-if="process.mode === 'required'" color="c1" icon="regular-list" :label="$tc('ld-opus.setup.processes.modes.required')" />
                        <ldd-chip v-else color="c3" icon="regular-sliders-v" :label="$tc('ld-opus.setup.processes.modes.rule')" />
                        <ldd-chip v-if="process.checklist && process.checklist.length" :color="process.checklistRequired === false ? 'c4' : 'c1'" icon="regular-check-square"
                            :label="$tc('ld-opus.checklist.chipProcess', process.checklist.length, { n: process.checklist.length })"
                            :title="$tc(process.checklistRequired === false ? 'ld-opus.checklist.chipHelpOptional' : 'ld-opus.checklist.chipHelpRequired')" />
                    </td>
                    <td>
                        <ldd-chip
                            v-for="station in stationsOf(process)"
                            :key="station.id"
                            :color="station.color || 'c1'"
                            :icon="station.id === process.defaultStationId ? 'regular-star' : (station.icon || 'regular-cog')"
                            :label="station.active === false ? $tc('ld-opus.setup.stations.inactiveStation', 0, { name: station.name }) : station.name"
                            :title="station.id === process.defaultStationId ? $tc('ld-opus.setup.processes.isDefault') : null"
                        />
                        <span v-if="!process.stationIds.length" class="ldd-muted">{{ $tc('ld-opus.setup.processes.noStations') }}</span>
                    </td>
                    <td>
                        <ldd-status v-if="!process.active" state="off" :label="$tc('ld-opus.setup.inactive')" />
                        <ldd-status v-else-if="process.counts && process.counts.withoutStation"
                            state="warn" :label="$tc('ld-opus.setup.processes.withoutStation', process.counts.withoutStation, { n: process.counts.withoutStation })" />
                        <ldd-status v-else-if="!activeStations(process).length" state="warn" :label="$tc('ld-opus.setup.processes.noActiveStation')" />
                        <ldd-status v-else state="ok" :label="$tc('ld-opus.setup.active')" />
                    </td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="editing = process">
                                {{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item @click="logFor = process">{{ $tc('ld-opus.setup.history') }}</sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: deleteHint(process), disabled: canAdmin && !process.inUse }"
                                variant="danger"
                                :disabled="!canAdmin || process.inUse"
                                @click="deleting = process"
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
        :headline="$tc('ld-opus.setup.processes.emptyTitle')"
        :description="$tc('ld-opus.setup.processes.emptyText')"
        icon="regular-list"
        :button-text="canAdmin ? $tc('ld-opus.setup.processes.create') : null"
        @button-click="editing = {}"
    />

    <div v-if="editing">
        <lu-process-modal
            :process="editing"
            :stations="stationsOf(editing)"
            :processes="processes"
            :can-admin="canAdmin"
            @close="editing = null"
            @saved="onSaved"
        />
    </div>

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.processes.deleteTitle', 0, { name: deleting.label })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.processes.deleteText') }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.processes.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>

    <div v-if="logFor">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.label })" @modal-close="logFor = null">
            <lu-change-log kind="process" :item-id="logFor.id" />
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="logFor = null">{{ $tc('ld-opus.setup.close') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    emits: ['changed'],

    props: {
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        return {
            processes: [], stations: [], savedOrder: [], isLoading: false, isSaving: false,
            editing: null, deleting: null, logFor: null, dragIndex: null,
        };
    },

    computed: {
        orderChanged() {
            return this.processes.map((p) => p.id).join() !== this.savedOrder.join();
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                const [{ processes }, { stations }] = await Promise.all([setupApi.processes(), setupApi.stations()]);
                this.processes = processes;
                this.stations = stations;
                this.savedOrder = processes.map((p) => p.id);
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        stationsOf(process) {
            const ids = process.stationIds || [];
            return this.stations.filter((s) => ids.includes(s.id));
        },

        activeStations(process) {
            return this.stationsOf(process).filter((s) => s.active !== false);
        },

        defaultText(process) {
            const station = this.stations.find((s) => s.id === process.defaultStationId);
            if (station) {
                return this.$tc('ld-opus.setup.processes.defaultStation', 0, { name: station.name });
            }
            return this.$tc(process.stationIds.length > 1 ? 'ld-opus.setup.processes.noDefaultMany' : 'ld-opus.setup.processes.noDefault');
        },

        move(index, delta) {
            const list = [...this.processes];
            const [item] = list.splice(index, 1);
            list.splice(index + delta, 0, item);
            this.processes = list;
        },

        dragOver(index) {
            if (this.dragIndex === null || this.dragIndex === index) {
                return;
            }
            this.move(this.dragIndex, index - this.dragIndex);
            this.dragIndex = index;
        },

        async saveOrder() {
            this.isSaving = true;
            try {
                const { processes } = await setupApi.orderProcesses(this.processes.map((p) => p.id));
                this.processes = processes;
                this.savedOrder = processes.map((p) => p.id);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.processes.orderSaved') });
                this.$emit('changed');
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.isSaving = false;
            }
        },

        deleteHint(process) {
            if (!this.canAdmin) {
                return this.$tc('ld-opus.setup.noPermission');
            }
            return process.inUse ? this.$tc('ld-opus.setup.processes.inUseHint') : '';
        },

        async remove() {
            const process = this.deleting;
            this.isSaving = true;
            try {
                await setupApi.deleteProcess(process.id);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.processes.deleted', 0, { name: process.label }) });
                this.$emit('changed');
            } catch (error) {
                const { status, detail } = apiError(error);
                (status === 409 ? this.createNotificationWarning : this.createNotificationError)({ message: detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.deleting = null;
                this.isSaving = false;
                this.load();
            }
        },

        onSaved() {
            this.editing = null;
            this.$emit('changed');
            this.load();
        },
    },
};
