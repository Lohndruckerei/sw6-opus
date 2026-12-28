import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * Stationen pflegen (0.2): Liste aller Stationen (auch inaktive) in Routen-Reihenfolge, Reihenfolge mit
 * Hoch/Runter ändern und speichern, anlegen und bearbeiten im Dialog, löschen nur ohne Arbeitsschritte und Regeln.
 * 0.7: Prozess der Station (Standardstation mit Stern), Fähigkeiten, Vorgaben und Vorlagen im Dialog. Die Reihenfolge
 * hier entscheidet nur noch innerhalb eines Prozesses (Maschinenwahl „erste nach Reihenfolge“).
 */
export default {
    template: `
<section class="lu-station-admin">
    <ldd-info-card name="setup-stations" :title="$tc('ld-opus.setup.stations.infoTitle')">
        {{ $tc('ld-opus.setup.stations.infoText') }}
    </ldd-info-card>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="editing = {}"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.stations.create') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="primary" :disabled="!canAdmin || isSaving" @click="saveOrder">
            {{ $tc('ld-opus.setup.stations.saveOrder') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="secondary" @click="load">{{ $tc('global.default.cancel') }}</mt-button>
    </div>

    <div v-if="stations.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th class="lu-setup__order-col">{{ $tc('ld-opus.setup.stations.columnOrder') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnName') }}</th>
                    <th v-if="hasProcesses">{{ $tc('ld-opus.setup.stations.columnProcess') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnRoute') }}</th>
                    <th class="lu-num-inline">{{ $tc('ld-opus.setup.stations.columnCapacity') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(station, index) in stations" :key="station.id" :class="{ 'is--inactive': !station.active }">
                    <td class="lu-setup__order-col">
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === 0"
                            :aria-label="$tc('ld-opus.setup.stations.moveUp', 0, { name: station.name })" @click="move(index, -1)">
                            <mt-icon name="regular-chevron-up-s" size="14px" />
                        </button>
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === stations.length - 1"
                            :aria-label="$tc('ld-opus.setup.stations.moveDown', 0, { name: station.name })" @click="move(index, 1)">
                            <mt-icon name="regular-chevron-down-s" size="14px" />
                        </button>
                    </td>
                    <td>
                        <div class="ldd-namecell">
                            <span class="ldd-sicon" :class="{ 'is--off': !station.active }"><mt-icon :name="station.icon || 'regular-cog'" size="18px" /></span>
                            <div>
                                <a href="#" @click.prevent="editing = station">{{ station.name }}</a>
                                <small>{{ station.shortName }}</small>
                            </div>
                        </div>
                    </td>
                    <td v-if="hasProcesses">
                        <template v-if="processOf(station)">
                            <ldd-chip
                                :color="processOf(station).active ? 'c1' : 'c4'"
                                :icon="processOf(station).defaultStationId === station.id ? 'regular-star' : 'regular-list'"
                                :label="processOf(station).label"
                                :title="processOf(station).defaultStationId === station.id ? $tc('ld-opus.setup.processes.isDefault') : null"
                            />
                            <small v-if="settingSummary(station)" class="ldd-muted lu-station-admin__caps">{{ settingSummary(station) }}</small>
                        </template>
                        <span v-else class="ldd-muted">–</span>
                    </td>
                    <td>
                        <!-- ab 0.7 aus dem Prozess (mode, defaultStationId); inDefaultRoute ist dort abgeleitet und nur bei der
                             Standardstation eines Pflichtprozesses true, Vertrag README 0.7 -->
                        <template v-if="hasProcesses && processOf(station)">
                            <ldd-chip v-if="processOf(station).mode === 'required'" color="c1" icon="regular-list"
                                :label="$tc('ld-opus.setup.processes.modes.required')" :title="$tc('ld-opus.setup.stations.requiredTitle')" />
                            <ldd-chip v-else color="c3" icon="regular-sliders-v"
                                :label="$tc('ld-opus.setup.processes.modes.rule')" :title="$tc('ld-opus.setup.stations.ruleTitle')" />
                            <ldd-chip v-if="processOf(station).defaultStationId === station.id" color="c1" icon="regular-star"
                                :label="$tc('ld-opus.setup.stations.isDefault')" :title="$tc('ld-opus.setup.stations.isDefaultTitle')" />
                        </template>
                        <template v-else>
                            <ldd-chip v-if="station.inDefaultRoute !== false" color="c1" icon="regular-list" :label="$tc('ld-opus.setup.stations.defaultRoute')" />
                            <ldd-chip v-else color="c3" icon="regular-sliders-v" :label="$tc('ld-opus.setup.stations.byRule')" />
                        </template>
                        <ldd-chip v-if="station.dataCheck" color="c2" icon="regular-search" :label="$tc('ld-opus.setup.stations.dataCheck')" />
                        <ldd-chip v-if="station.shipping" color="c1" icon="regular-truck" :label="$tc('ld-opus.setup.stations.shipping')"
                            :title="$tc('ld-opus.setup.stations.shippingTitle')" />
                    </td>
                    <td class="lu-num-inline">{{ station.capacity || '–' }}</td>
                    <td>
                        <ldd-status :state="station.active ? 'ok' : 'off'" :label="$tc(station.active ? 'ld-opus.setup.active' : 'ld-opus.setup.inactive')" />
                    </td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="editing = station">
                                {{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item @click="logFor = station">{{ $tc('ld-opus.setup.history') }}</sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: deleteHint(station), disabled: canAdmin && !station.inUse }"
                                variant="danger"
                                :disabled="!canAdmin || station.inUse"
                                @click="deleting = station"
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
        :headline="$tc('ld-opus.workspace.noStationsTitle')"
        :description="$tc('ld-opus.setup.stations.emptyText')"
        icon="regular-layer-group"
        :button-text="canAdmin ? $tc('ld-opus.setup.stations.create') : null"
        @button-click="editing = {}"
    />

    <div v-if="editing">
        <lu-station-modal
            :station="editing"
            :can-admin="canAdmin"
            :processes="hasProcesses ? processes : []"
            :setting-types="settingTypes"
            @close="editing = null"
            @saved="onSaved"
        />
    </div>

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.stations.deleteTitle', 0, { name: deleting.name })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.stations.deleteText') }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.stations.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>

    <div v-if="logFor">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.name })" @modal-close="logFor = null">
            <lu-change-log kind="station" :item-id="logFor.id" />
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
            stations: [], processes: [], settingTypes: [], savedOrder: [],
            isLoading: false, isSaving: false, editing: null, deleting: null, logFor: null,
        };
    },

    computed: {
        /** 0.7: Stationen tragen ihren Prozess (Kern 0.7); die Testdaten vor 0.7 nicht. */
        hasProcesses() {
            return this.stations.some((s) => s.processId) && this.processes.length > 0;
        },
        orderChanged() {
            return this.stations.map((s) => s.id).join() !== this.savedOrder.join();
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                const [{ stations }, processes, settingTypes] = await Promise.all([
                    setupApi.stations(),
                    setupApi.processes().catch(() => ({ processes: [] })),
                    setupApi.settingTypes().catch(() => ({ settingTypes: [] })),
                ]);
                this.stations = stations;
                this.processes = processes.processes;
                this.settingTypes = settingTypes.settingTypes;
                this.savedOrder = stations.map((s) => s.id);
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        processOf(station) {
            return this.processes.find((p) => p.id === station.processId) || null;
        },

        /** Kurzfassung der Fähigkeiten, z. B. „Druckmodus: 4C, WS+4C · Max. Breite ≤ 1600 mm“. */
        settingSummary(station) {
            return Object.entries(station.capabilities || {}).map(([key, cap]) => {
                const type = this.settingTypes.find((t) => t.key === key);
                const name = type?.label || key;
                if (cap.values) {
                    return `${name}: ${cap.values.map((v) => type?.options.find((o) => o.key === v)?.label || v).join(', ')}`;
                }
                if ('supported' in cap) {
                    return `${name}: ${this.$tc(cap.supported ? 'ld-opus.setup.stations.boolYes' : 'ld-opus.setup.stations.boolNo')}`;
                }
                const unit = type?.unit ? ` ${type.unit}` : '';
                return `${name}: ${cap.min ?? '…'}–${cap.max ?? '…'}${unit}`;
            }).join(' · ');
        },

        move(index, delta) {
            const list = [...this.stations];
            const [item] = list.splice(index, 1);
            list.splice(index + delta, 0, item);
            this.stations = list;
        },

        async saveOrder() {
            this.isSaving = true;
            try {
                const { stations } = await setupApi.orderStations(this.stations.map((s) => s.id));
                this.stations = stations;
                this.savedOrder = stations.map((s) => s.id);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.stations.orderSaved') });
                this.$emit('changed');
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.isSaving = false;
            }
        },

        deleteHint(station) {
            if (!this.canAdmin) {
                return this.$tc('ld-opus.setup.noPermission');
            }
            return station.inUse ? this.$tc('ld-opus.setup.stations.inUseHint') : '';
        },

        async remove() {
            const station = this.deleting;
            this.isSaving = true;
            try {
                await setupApi.deleteStation(station.id);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.stations.deleted', 0, { name: station.name }) });
                this.deleting = null;
                this.$emit('changed');
                this.load();
            } catch (error) {
                this.deleting = null;
                const { status, detail } = apiError(error);
                (status === 409 ? this.createNotificationWarning : this.createNotificationError)({ message: detail || this.$tc('ld-opus.errors.action') });
                this.load();
            } finally {
                this.isSaving = false;
            }
        },

        onSaved() {
            this.editing = null;
            this.$emit('changed');
            this.load();
        },
    },
};
