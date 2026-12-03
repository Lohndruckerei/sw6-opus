import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * Stationen pflegen (0.2): Liste aller Stationen (auch inaktive) in Routen-Reihenfolge, Reihenfolge mit
 * Hoch/Runter ändern und speichern, anlegen und bearbeiten im Dialog, löschen nur ohne Arbeitsschritte und Regeln.
 */
export default {
    template: `
<section class="lu-station-admin">
    <lu-info-card name="setup-stations" :title="$tc('ld-opus.setup.stations.infoTitle')">
        {{ $tc('ld-opus.setup.stations.infoText') }}
    </lu-info-card>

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

    <table v-if="stations.length" class="lu-setup__table">
        <thead>
            <tr>
                <th class="lu-setup__order-col">{{ $tc('ld-opus.setup.stations.columnOrder') }}</th>
                <th>{{ $tc('ld-opus.setup.stations.columnName') }}</th>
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
                    <div class="lu-namecell">
                        <span class="lu-sicon" :class="{ 'is--off': !station.active }"><mt-icon :name="station.icon || 'regular-cog'" size="18px" /></span>
                        <div>
                            <a href="#" @click.prevent="editing = station">{{ station.name }}</a>
                            <small>{{ station.shortName }}</small>
                        </div>
                    </div>
                </td>
                <td>
                    <lu-chip v-if="station.inDefaultRoute !== false" color="c1" icon="regular-list" :label="$tc('ld-opus.setup.stations.defaultRoute')" />
                    <lu-chip v-else color="c3" icon="regular-sliders-v" :label="$tc('ld-opus.setup.stations.byRule')" />
                    <lu-chip v-if="station.dataCheck" color="c2" icon="regular-search" :label="$tc('ld-opus.setup.stations.dataCheck')" />
                </td>
                <td class="lu-num-inline">{{ station.capacity || '–' }}</td>
                <td>
                    <lu-status :state="station.active ? 'ok' : 'off'" :label="$tc(station.active ? 'ld-opus.setup.active' : 'ld-opus.setup.inactive')" />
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

    <mt-empty-state
        v-else-if="!isLoading"
        :headline="$tc('ld-opus.workspace.noStationsTitle')"
        :description="$tc('ld-opus.setup.stations.emptyText')"
        icon="regular-layer-group"
        :button-text="canAdmin ? $tc('ld-opus.setup.stations.create') : null"
        @button-click="editing = {}"
    />

    <lu-station-modal v-if="editing" :station="editing" :can-admin="canAdmin" @close="editing = null" @saved="onSaved" />

    <sw-modal v-if="deleting" :title="$tc('ld-opus.setup.stations.deleteTitle', 0, { name: deleting.name })" variant="small" @modal-close="deleting = null">
        <p>{{ $tc('ld-opus.setup.stations.deleteText') }}</p>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.stations.deleteButton') }}</mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="logFor" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.name })" @modal-close="logFor = null">
        <lu-change-log kind="station" :item-id="logFor.id" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="logFor = null">{{ $tc('ld-opus.setup.close') }}</mt-button>
        </template>
    </sw-modal>
</section>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['changed'],

    props: {
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        return { stations: [], savedOrder: [], isLoading: false, isSaving: false, editing: null, deleting: null, logFor: null };
    },

    computed: {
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
                const { stations } = await setupApi.stations();
                this.stations = stations;
                this.savedOrder = stations.map((s) => s.id);
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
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
