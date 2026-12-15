import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

/**
 * Zuordnung Mitarbeiter ↔ Station (Admin-API 0.5): Der Planer ordnet jeden Mitarbeiter fest einer oder mehreren
 * Stationen zu. Liste mit Filterchips (DESIGN.md 7.7), Stationen als Chips, Dialog zum Zuordnen, Protokoll.
 * Nur mit ld_opus.planner (Reiter wird sonst nicht gezeigt; der Server prüft selbst).
 * 0.23 (S-OP-2 a): Ist Ordo eingerichtet (`source: ordo`), kommt die Zuordnung aus den Ordo-Arbeitsplätzen; dann nur lesend mit Hinweis.
 */
export default {
    template: `
<section class="lu-assignment-list">
    <ldd-info-card v-if="!fromOrdo && !isLoading" name="setup-assignments" :title="$tc('ld-opus.setup.assign.infoTitle')">
        {{ $tc('ld-opus.setup.assign.infoText') }}
    </ldd-info-card>

    <mt-banner v-if="fromOrdo" variant="info" icon="regular-info-circle" :title="$tc('ld-opus.setup.assign.ordoTitle')">
        {{ $tc('ld-opus.setup.assign.ordoText') }}
    </mt-banner>

    <div v-if="users.length" class="ldd-filters" role="group" :aria-label="$tc('ld-opus.setup.assign.filterLabel')">
        <button
            v-for="item in filterItems"
            :key="item.name"
            type="button"
            class="ldd-filter"
            :class="{ 'is--active': filter === item.name }"
            :aria-pressed="filter === item.name ? 'true' : 'false'"
            @click="filter = item.name"
        >{{ item.label }} <b>{{ item.count }}</b></button>
    </div>

    <table v-if="visibleUsers.length" class="lu-setup__table">
        <thead>
            <tr>
                <th>{{ $tc('ld-opus.setup.assign.columnUser') }}</th>
                <th>{{ $tc('ld-opus.setup.assign.columnStations') }}</th>
                <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="user in visibleUsers" :key="user.userId" :class="{ 'is--inactive': !user.active }">
                <td>
                    <div class="ldd-namecell">
                        <span class="ldd-sicon" :class="{ 'is--off': !user.active }"><mt-icon name="regular-user" size="18px" /></span>
                        <div>
                            <span v-if="fromOrdo">{{ user.name }}</span>
                            <a v-else href="#" @click.prevent="editing = user">{{ user.name }}</a>
                            <small>{{ user.username }}</small>
                        </div>
                    </div>
                </td>
                <td>
                    <ldd-chip
                        v-for="station in stationsOf(user)"
                        :key="station.id"
                        color="c1"
                        :icon="station.icon || 'regular-cog'"
                        :label="station.active === false ? $tc('ld-opus.setup.assign.inactiveStation', 0, { name: station.name }) : station.name"
                    />
                    <span v-if="!user.stationIds.length" class="ldd-muted">{{ $tc('ld-opus.setup.assign.none') }}</span>
                </td>
                <td>
                    <ldd-status v-if="!user.active" state="off" :label="$tc('ld-opus.setup.inactive')" />
                    <ldd-status v-else-if="user.seesAll" state="ok" :label="$tc('ld-opus.setup.assign.seesAll')" />
                    <ldd-status v-else-if="!user.stationIds.length" state="warn" :label="$tc('ld-opus.setup.assign.noStation')" />
                    <ldd-status v-else state="ok" :label="$tc('ld-opus.setup.assign.assigned')" />
                </td>
                <td class="lu-setup__actions-col">
                    <sw-context-button>
                        <sw-context-menu-item v-if="!fromOrdo" @click="editing = user">{{ $tc('ld-opus.setup.assign.edit') }}</sw-context-menu-item>
                        <sw-context-menu-item @click="logFor = user">{{ $tc('ld-opus.setup.history') }}</sw-context-menu-item>
                    </sw-context-button>
                </td>
            </tr>
        </tbody>
    </table>

    <p v-else-if="users.length" class="ldd-muted">{{ $tc('ld-opus.setup.assign.filterEmpty') }}</p>

    <mt-empty-state
        v-else-if="!isLoading"
        :headline="$tc('ld-opus.setup.assign.emptyTitle')"
        :description="$tc('ld-opus.setup.assign.emptyText')"
        icon="regular-user"
    />

    <div v-if="editing">
        <lu-assignment-modal
            :user="editing"
            :stations="stations"
            @close="editing = null"
            @saved="onSaved"
            @reload="load"
        />
    </div>

    <div v-if="logFor">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.name })" @modal-close="logFor = null">
            <lu-change-log kind="user" :item-id="logFor.userId" />
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="logFor = null">{{ $tc('ld-opus.setup.close') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    data() {
        // 0.23: source ordo = Zuordnung kommt aus den Ordo-Arbeitsplätzen, hier nur lesend
        return { users: [], stations: [], source: 'opus', isLoading: false, filter: 'all', editing: null, logFor: null };
    },

    computed: {
        fromOrdo() {
            return this.source === 'ordo';
        },
        filters() {
            return {
                all: () => true,
                none: (u) => u.active && !u.seesAll && !u.stationIds.length,
                seesAll: (u) => u.active && u.seesAll,
                inactive: (u) => !u.active,
            };
        },
        filterItems() {
            return [
                { name: 'all', label: this.$tc('ld-opus.setup.assign.filterAll') },
                { name: 'none', label: this.$tc('ld-opus.setup.assign.noStation') },
                { name: 'seesAll', label: this.$tc('ld-opus.setup.assign.seesAll') },
                { name: 'inactive', label: this.$tc('ld-opus.setup.inactive') },
            ]
                .map((item) => ({ ...item, count: this.users.filter(this.filters[item.name]).length }))
                .filter((item) => item.name === 'all' || item.count > 0);
        },
        visibleUsers() {
            return this.users.filter(this.filters[this.filter] || this.filters.all);
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                const [{ users, source }, { stations }] = await Promise.all([setupApi.assignments(), setupApi.stations()]);
                this.users = users;
                this.source = source || 'opus';
                this.stations = stations;
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        /** Stationen in Routen-Reihenfolge; eine inzwischen gelöschte Station kann es nicht geben (Kaskade). */
        stationsOf(user) {
            return this.stations.filter((station) => user.stationIds.includes(station.id));
        },

        onSaved(user) {
            const index = this.users.findIndex((entry) => entry.userId === user.userId);
            if (index >= 0) {
                this.users.splice(index, 1, user);
            }
            this.editing = null;
        },
    },
};
