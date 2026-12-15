/* GENERIERT aus ld-admin-design 4.5.0 (2ec5cc2) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
const { Criteria } = Shopware.Data;

/**
 * Listenseite einer Entität (ab 4.4, DESIGN.md 7.29, Korrektur AD2), aus Mensuras `lm-entity-list` und Vecturas `lv-entity-list`:
 * Erklärkarte, Filterchips mit Zahlen (7.7), `sw-entity-listing`, Aktionsmenü (Bearbeiten/Ansehen, Kopieren, Löschen mit Nachfrage, 7.10),
 * leere Zustände (Suche ohne Treffer, Filter leer, noch keine, 7.8). Steht in `ldd-page` (Reiter über `tabs`).
 *
 *   <ldd-entity-list
 *       entity="ld_vectura_package" area="packages" :title="$tc('ld-vectura.packages.title')" icon="regular-package"
 *       snippet="ld-vectura.packages" privilege-prefix="ld_vectura" :tabs="tabs"
 *       detail-route="ld.vectura.package.detail" create-route="ld.vectura.package.create"
 *       :columns="columns" :filters="[{ name: 'all', label: 'Alle' }, { name: 'active', label: 'Aktiv', filters: () => [Criteria.equals('active', true)] }]"
 *       name-column="name" :subline-of="(item) => item.technicalName" :status-of="(item) => ({ state: item.active ? 'ok' : 'off' })"
 *   >
 *       <template #column-carrier="{ item }">…</template>
 *       <template #empty-actions><lv-setup-steps current="packages" /></template>
 *   </ldd-entity-list>
 *
 * Texte des Plugins unter `<snippet>`: placeholderSearch, buttonAdd, emptyTitle, emptySubline, confirmDelete ({name}), deleteError
 * (oder deleteRestricted), info.title, info.text (anderer Ort: `info-snippet`). Allgemeine Texte (Ansehen, Kopieren, keine Treffer …)
 * kommen aus der Vorlage (`ldd-design.entityList.*`).
 * Rechte: `privilege-prefix` + `.creator` / `.editor` / `.deleter` (Shopware-Rollenschema) oder einzeln über `privileges`.
 */
export default {
    template: `
<ldd-page :title="title" :amount="isLoading ? null : total" :tabs="tabs" :active="tabActive || area">
    <template #search-bar>
        <sw-search-bar :initial-search-type="entity" :placeholder="text('placeholderSearch')" :initial-search="term" @search="onSearch" />
    </template>

    <template #actions>
        <slot name="actions" />
        <mt-button
            v-if="createRoute"
            v-tooltip.bottom="{ message: $tc('sw-privileges.tooltip.warning'), disabled: can('create'), showOnDisabledElements: true }"
            :disabled="!can('create') || undefined"
            variant="primary"
            size="default"
            @click="$router.push({ name: createRoute })"
        >
            {{ text('buttonAdd') }}
        </mt-button>
    </template>

    <div class="ldd-entity-list ldd-content">
        <ldd-info-card :name="infoName || area" :title="$tc(infoSnippetPrefix + '.title')">
            {{ $tc(infoSnippetPrefix + '.text') }}
        </ldd-info-card>

        <div v-if="filters.length > 1" class="ldd-filters" role="group" :aria-label="$tc('ldd-design.entityList.filters')">
            <button
                v-for="item in filterItems"
                :key="item.name"
                type="button"
                class="ldd-filter"
                :class="{ 'is--active': filter === item.name }"
                :aria-pressed="filter === item.name ? 'true' : 'false'"
                @click="setFilter(item.name)"
            >
                {{ item.label }}
                <b v-if="item.count !== null">{{ item.count }}</b>
            </button>
        </div>

        <slot name="before-list" />

        <sw-entity-listing
            v-if="isLoading || total"
            :detail-route="detailRoute"
            :identifier="'ldd-' + entity + '-' + area + '-list'"
            :is-loading="isLoading"
            :columns="columnList"
            :repository="repository"
            :items="items"
            :criteria-limit="limit"
            :sort-by="currentSortBy"
            :sort-direction="sortDirection"
            :disable-data-fetching="true"
            :allow-inline-edit="false"
            :allow-edit="can('edit') || undefined"
            :allow-delete="can('delete') || undefined"
            :show-selections="can('delete') || undefined"
            @update-records="updateTotal"
            @page-change="onPageChange"
            @column-sort="onSortColumn"
        >
            <template v-if="!$slots[nameSlot]" #[nameSlot]="{ item }">
                <div class="ldd-namecell">
                    <span class="ldd-sicon" :class="{ 'is--off': item.active === false }"><mt-icon :name="icon" size="16px" /></span>
                    <span>
                        <router-link :to="{ name: detailRoute, params: { id: item.id } }">{{ nameOf(item) }}</router-link>
                        <small v-if="sublineOf(item)">{{ sublineOf(item) }}</small>
                    </span>
                </div>
            </template>
            <template v-if="statusOf && !$slots[statusSlot]" #[statusSlot]="{ item }">
                <ldd-status v-bind="statusOf(item)" />
            </template>
            <template v-for="name in columnSlots" :key="name" #[name]="scope">
                <slot :name="name" v-bind="scope" />
            </template>
            <template #actions="{ item }">
                <!-- Nur-Ansehen-Rollen öffnen die Detailseite schreibgeschützt („Ansehen“ statt gesperrtem „Bearbeiten“) -->
                <sw-context-menu-item @click="$router.push({ name: detailRoute, params: { id: item.id } })">
                    {{ can('edit') ? $tc('global.default.edit') : $tc('ldd-design.entityList.view') }}
                </sw-context-menu-item>
                <slot name="item-actions" :item="item" />
                <sw-context-menu-item v-if="cloneable" :disabled="!can('create') || undefined" @click="onDuplicate(item)">
                    {{ $tc('ldd-design.entityList.duplicate') }}
                </sw-context-menu-item>
                <sw-context-menu-divider />
                <sw-context-menu-item variant="danger" :disabled="!can('delete') || undefined" @click="deleteItem = item">
                    {{ $tc('global.default.delete') }}
                </sw-context-menu-item>
            </template>
        </sw-entity-listing>

        <sw-empty-state v-else-if="term" :title="$tc('ldd-design.entityList.noResultsTitle')" :subline="$t('ldd-design.entityList.noResultsSubline', { term })" icon="regular-search" :absolute="false" />
        <sw-empty-state v-else-if="filter !== firstFilter" :title="$tc('ldd-design.entityList.emptyFilterTitle')" :subline="$tc('ldd-design.entityList.emptyFilterSubline')" icon="regular-filter" :absolute="false" />
        <sw-empty-state v-else :title="text('emptyTitle')" :subline="text('emptySubline')" :icon="icon" :absolute="false">
            <template #actions>
                <div class="ldd-entity-list__empty-actions">
                    <mt-button v-if="createRoute" variant="primary" :disabled="!can('create') || undefined" @click="$router.push({ name: createRoute })">
                        {{ text('buttonAdd') }}
                    </mt-button>
                    <slot name="empty-actions" />
                </div>
            </template>
        </sw-empty-state>

        <sw-modal v-if="deleteItem" :class="lddDesignClass" :title="$tc('global.default.warning')" variant="small" @modal-close="deleteItem = null">
            <p>{{ $t(snippet + '.confirmDelete', { name: nameOf(deleteItem) }) }}</p>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="deleteItem = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="critical" @click="confirmDelete">{{ $tc('global.default.delete') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</ldd-page>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Shopware.Mixin.getByName('listing'), Shopware.Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    emits: ['loaded'],

    props: {
        entity: { type: String, required: true },
        /** Bereich (aktiver Reiter, Name der Erklärkarte) */
        area: { type: String, required: true },
        title: { type: String, required: true },
        icon: { type: String, required: true },
        snippet: { type: String, required: true },
        /** Snippet-Präfix der Erklärkarte (title, text), Vorgabe `<snippet>.info` */
        infoSnippet: { type: String, default: null },
        /** Name der Erklärkarte (gemerkter Zustand), Vorgabe `area` */
        infoName: { type: String, default: null },
        detailRoute: { type: String, required: true },
        createRoute: { type: String, default: null },
        /** () => Spaltenliste für sw-entity-listing */
        columns: { type: Function, required: true },
        /** [{ name, label, filters?: () => [Criteria…] }]; der erste ist „Alle“ */
        filters: { type: Array, default: () => [] },
        associations: { type: Array, default: () => [] },
        /** Spalte mit Icon-Kachel und Link (7.6) */
        nameColumn: { type: String, default: 'name' },
        /** Spalte für `statusOf` (ldd-status) */
        statusColumn: { type: String, default: 'active' },
        defaultSort: { type: String, default: null },
        nameOf: { type: Function, default: (item) => item.translated?.name || item.name || item.technicalName || item.id },
        sublineOf: { type: Function, default: (item) => item.technicalName || '' },
        /** (item) => { state, label } */
        statusOf: { type: Function, default: null },
        cloneable: { type: Boolean, default: false },
        /** (item) => overwrites beim Kopieren; Vorgabe: technicalName mit „-kopie-xxxx“ */
        cloneOverwrites: { type: Function, default: null },
        /** z. B. 'ld_mensura' → ld_mensura.creator / .editor / .deleter */
        privilegePrefix: { type: String, default: null },
        /** einzeln: { create, edit, delete } (Rechte-Schlüssel); hat Vorrang vor privilege-prefix */
        privileges: { type: Object, default: () => ({}) },
        /** Reiter für ldd-page (7.29) */
        tabs: { type: Array, default: () => [] },
        tabActive: { type: String, default: null },
    },

    data() {
        return {
            items: null,
            isLoading: true,
            sortBy: this.defaultSort || this.nameColumn,
            sortDirection: 'ASC',
            total: 0,
            filter: this.filters[0]?.name || 'all',
            counts: {},
            deleteItem: null,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create(this.entity);
        },

        infoSnippetPrefix() {
            return this.infoSnippet || `${this.snippet}.info`;
        },

        columnList() {
            return this.columns();
        },

        nameSlot() {
            return `column-${this.nameColumn}`;
        },

        statusSlot() {
            return `column-${this.statusColumn}`;
        },

        columnSlots() {
            return Object.keys(this.$slots).filter((name) => name.startsWith('column-'));
        },

        firstFilter() {
            return this.filters[0]?.name || 'all';
        },

        criteria() {
            const criteria = new Criteria(this.page, this.limit);
            criteria.setTerm(this.term);
            criteria.addSorting(Criteria.sort(this.sortBy, this.sortDirection, this.naturalSorting));
            this.associations.forEach((association) => criteria.addAssociation(association));
            this.filtersFor(this.filter).forEach((filter) => criteria.addFilter(filter));

            return criteria;
        },

        filterItems() {
            return this.filters.map((item) => ({ name: item.name, label: item.label, count: this.counts[item.name] ?? null }));
        },
    },

    methods: {
        can(kind) {
            const own = this.privileges[kind];
            const role = { create: 'creator', edit: 'editor', delete: 'deleter' }[kind];
            const key = own || (this.privilegePrefix ? `${this.privilegePrefix}.${role}` : null);

            return !key || this.acl.can(key);
        },

        /** Text des Plugins (`<snippet>.<name>`); fehlt er, der allgemeine aus der Vorlage */
        text(name) {
            const own = `${this.snippet}.${name}`;
            if (this.$te(own)) {
                return this.$tc(own);
            }
            if (name === 'deleteError' && this.$te(`${this.snippet}.deleteRestricted`)) {
                return this.$tc(`${this.snippet}.deleteRestricted`);
            }

            return this.$tc(`ldd-design.entityList.${name}`);
        },

        async getList() {
            this.isLoading = true;
            try {
                const result = await this.repository.search(this.criteria);
                this.items = result;
                this.total = result.total;
                this.$emit('loaded', result);
            } catch {
                this.items = null;
                this.total = 0;
            } finally {
                this.isLoading = false;
            }
            this.loadCounts();
        },

        filtersFor(name) {
            return this.filters.find((item) => item.name === name)?.filters?.() ?? [];
        },

        /** Zahlen der Filterchips: eine leichte Abfrage je Filter (nur IDs, limit 1) */
        async loadCounts() {
            if (this.filters.length < 2) {
                return;
            }
            const entries = await Promise.all(this.filters.map(async (item) => {
                const criteria = new Criteria(1, 1);
                criteria.setTerm(this.term);
                criteria.setTotalCountMode(1);
                (item.filters?.() ?? []).forEach((filter) => criteria.addFilter(filter));
                try {
                    return [item.name, (await this.repository.searchIds(criteria)).total];
                } catch {
                    return [item.name, null];
                }
            }));
            this.counts = Object.fromEntries(entries);
        },

        setFilter(name) {
            this.filter = this.filter === name && name !== this.firstFilter ? this.firstFilter : name;
            this.page = 1;
            this.getList();
        },

        updateTotal({ total }) {
            this.total = total;
        },

        async onDuplicate(item) {
            try {
                const suffix = Date.now().toString(36).slice(-4);
                const base = item.technicalName ? { technicalName: `${item.technicalName}-kopie-${suffix}`.slice(0, 64) } : {};
                const overwrites = { ...base, ...(this.cloneOverwrites ? this.cloneOverwrites(item) : {}) };
                const result = await this.repository.clone(item.id, { overwrites }, Shopware.Context.api);
                this.createNotificationSuccess({ message: this.$tc('ldd-design.entityList.duplicated') });
                this.$router.push({ name: this.detailRoute, params: { id: result.id } });
            } catch {
                this.createNotificationError({ message: this.$tc('ldd-design.entityList.duplicateError') });
            }
        },

        async confirmDelete() {
            const item = this.deleteItem;
            this.deleteItem = null;
            try {
                await this.repository.delete(item.id, Shopware.Context.api);
                this.createNotificationSuccess({ message: this.$tc('ldd-design.entityList.deleted') });
                this.getList();
            } catch {
                this.createNotificationError({ message: this.text('deleteError') });
            }
        },
    },
};
