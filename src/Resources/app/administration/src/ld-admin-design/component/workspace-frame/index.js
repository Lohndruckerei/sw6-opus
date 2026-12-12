/* GENERIERT aus ld-admin-design 2.3.0 (09ec7a6) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { isWorkspaceWindow, openWorkspaceWindow, workspaces } from '../../workspace';

/**
 * Rahmen für Vollbild-Arbeitsplätze (DESIGN.md 7.12): eigene Route ohne Shopware-Menü.
 *
 * Linke Leiste „Arbeitsplätze“ (ab zwei erlaubten Arbeitsplätzen; DESIGN.md 7.12): alle Arbeitsplätze des Benutzers mit Icon,
 * Name und optionalem Zähler (`count` aus registerWorkspace); unter 1000 px nur Icons, unter 700 px als Menü.
 * Kopfleiste (sticky, Markenbalken) mit Titel, Reitern der Bereiche (ldd-tabs, mit Zähler und Warnung je
 * Bereich), Benutzer, „In eigenem Fenster öffnen“,
 * „Zurück zur Administration“ und „Abmelden“. Darunter ein eigener Scroll-Bereich mit Erklärkarte je Bereich
 * und dem Inhalt (Slot). Ist eine Akte offen (`fileTitle`), zeigt der Rahmen „Zurück“ und die Überschrift.
 *
 * Fachliches (Warteschlange, Filter, Aktionen, Akte) bleibt im Plugin.
 *
 *   <ldd-workspace-frame
 *       route="ld.proba.workspace"
 *       :title="$tc('ld-proba.workspace.title')"
 *       :areas="[{ name: 'eingang', label: …, icon: 'regular-inbox', count: 12, warn: true, warnText: … }]"
 *       :active="activeArea"
 *       :heading="…" :info="…"
 *       @select="name => $router.push({ name: 'ld.proba.workspace', params: { area: name } })"
 *   >…</ldd-workspace-frame>
 *
 * Nur ansehen: Hat der Benutzer nur das Ansehen-Recht (`editPrivilege` aus registerWorkspace fehlt), zeigt die Kopfleiste den
 * Chip „Nur ansehen“; Komponenten im Inhalt lesen `inject: ['lddWorkspace']` → `lddWorkspace.canEdit` und blenden Aktionen aus.
 *
 * Slots: default (Inhalt), brand (ersetzt Icon + Titel), tabs (ersetzt die Reiter), actions (plugin-eigene
 * Bedienelemente rechts in der Kopfleiste, z. B. Suche), heading-actions (neben der Überschrift),
 * side (Einschub eines anderen Plugins neben der Akte, z. B. die Seitenleiste „Auftrag“ von Ordo; DESIGN.md 7.17):
 * rechte Spalte, bei schmalem Fenster (unter 1100 px) eingeklappt unter dem Inhalt. `side-title` benennt sie.
 * Beim Wechsel von Bereich oder Akte springt der Scroll-Bereich nach oben.
 */
export default {
    template: `
<div class="ldd-workspace-frame" :class="lddDesignClass">
    <header class="ldd-workspace-frame__bar">
        <button
            v-if="showRail"
            type="button"
            class="ldd-workspace-frame__menu"
            :aria-expanded="railOpen ? 'true' : 'false'"
            :aria-label="$tc('ldd-design.workspace.menu')"
            @click="railOpen = !railOpen"
        >
            <mt-icon name="regular-bars-s" size="16px" />
        </button>
        <slot name="brand">
            <a href="#" class="ldd-workspace-frame__brand" @click.prevent="toHome">
                <mt-icon :name="icon" size="20px" />
                {{ title }}
            </a>
        </slot>

        <slot name="tabs">
            <ldd-tabs
                v-if="areas.length > 1"
                class="ldd-workspace-frame__tabs"
                :items="areas"
                :active="active || ''"
                :aria-label="$tc('ldd-design.workspace.areasLabel')"
                @select="$emit('select', $event)"
            />
        </slot>

        <span class="ldd-workspace-frame__spacer"></span>

        <slot name="actions" />

        <span v-if="readOnly" class="ldd-workspace-frame__readonly" v-tooltip="$tc('ldd-design.workspace.readOnlyHelp')">
            <mt-icon name="regular-eye" size="14px" />
            {{ $tc('ldd-design.workspace.readOnly') }}
        </span>

        <ldd-design-switch v-if="designSwitch" />


        <span v-if="userName" class="ldd-workspace-frame__user">{{ userName }}</span>

        <mt-button
            v-if="!inWindow"
            v-tooltip="$tc('ldd-design.workspace.openWindowHelp')"
            class="ldd-workspace-frame__window"
            variant="secondary"
            size="small"
            @click="openWindow"
        >
            <mt-icon name="regular-external-link" size="14px" />
            {{ $tc('ldd-design.workspace.openWindow') }}
        </mt-button>
        <mt-button v-if="showAdministration" variant="secondary" size="small" @click="toAdministration">
            {{ $tc('ldd-design.workspace.toAdministration') }}
        </mt-button>
        <mt-button variant="secondary" size="small" @click="logout">
            {{ $tc('ldd-design.workspace.logout') }}
        </mt-button>
    </header>

    <div class="ldd-workspace-frame__layout" :class="{ 'has--rail': showRail, 'is--collapsed': railCollapsed }">
    <nav
        v-if="showRail"
        class="ldd-workspace-frame__rail"
        :class="{ 'is--open': railOpen }"
        :aria-label="$tc('ldd-design.workspace.railLabel')"
    >
        <a
            v-for="workspace in railItems"
            :key="workspace.route"
            href="#"
            class="ldd-workspace-frame__rail-item"
            :class="{ 'is--active': workspace.route === route }"
            :aria-current="workspace.route === route ? 'page' : null"
            :title="$tc(workspace.title)"
            @click.prevent="switchTo(workspace)"
        >
            <mt-icon :name="workspace.icon" size="16px" />
            <span class="ldd-workspace-frame__rail-text">{{ $tc(workspace.title) }}</span>
            <mt-icon
                v-if="!registry.canEdit(workspace)"
                class="ldd-workspace-frame__rail-eye"
                name="regular-eye"
                size="12px"
                :title="$tc('ldd-design.workspace.readOnly')"
            />
            <b
                v-if="counts[workspace.route]"
                class="ldd-workspace-frame__rail-count"
                :class="{ 'is--warn': counts[workspace.route].warn }"
            >{{ counts[workspace.route].count }}</b>
        </a>
        <button
            type="button"
            class="ldd-workspace-frame__rail-toggle"
            :aria-label="$tc('ldd-design.workspace.railToggle')"
            :aria-pressed="railCollapsed ? 'true' : 'false'"
            @click="toggleRail"
        >
            <mt-icon :name="railCollapsed ? 'regular-chevron-right-xs' : 'regular-chevron-left-xs'" size="12px" />
        </button>
    </nav>

    <main class="ldd-workspace-frame__main" :class="{ 'has--side': hasSide }">
        <div class="ldd-workspace-frame__content">
        <template v-if="fileTitle !== null">
            <mt-button class="ldd-workspace-frame__back" variant="secondary" @click="$emit('close-file')">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ backLabel || $tc('ldd-design.workspace.back') }}
            </mt-button>
            <div class="ldd-workspace-frame__head">
                <h1 class="ldd-workspace-frame__heading">{{ fileTitle }}</h1>
                <slot name="heading-actions" />
            </div>
        </template>

        <template v-else-if="active">
            <div v-if="heading" class="ldd-workspace-frame__head">
                <h1 class="ldd-workspace-frame__heading">{{ heading }}</h1>
                <slot name="heading-actions" />
            </div>
            <ldd-info-card
                v-if="info"
                :key="route + '.' + active"
                :name="'workspace-' + active"
                :title="heading || title"
            >
                {{ info }}
            </ldd-info-card>
        </template>

        <mt-empty-state
            v-else-if="!areas.length"
            :headline="$tc('ldd-design.workspace.noAreaTitle')"
            :description="$tc('ldd-design.workspace.noAreaText')"
            icon="regular-lock"
        />

        <slot />
        </div>

        <aside v-if="hasSide" class="ldd-workspace-frame__side" :class="{ 'is--open': sideOpen }" :aria-label="sideTitle || $tc('ldd-design.workspace.sideLabel')">
            <button type="button" class="ldd-workspace-frame__side-toggle" :aria-expanded="sideOpen ? 'true' : 'false'" @click="sideOpen = !sideOpen">
                <mt-icon :name="sideOpen ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                {{ sideTitle || $tc('ldd-design.workspace.sideLabel') }}
            </button>
            <div v-show="sideOpen" class="ldd-workspace-frame__side-body"><slot name="side" /></div>
        </aside>
    </main>
    </div>
</div>`,

    inject: ['loginService'],

    provide() {
        // Für Komponenten im Inhalt (Slots): inject: ['lddWorkspace'] → lddWorkspace.canEdit (false = nur ansehen, Aktionen ausblenden)
        const frame = this;

        return {
            lddWorkspace: {
                get canEdit() {
                    return frame.canEdit;
                },
            },
        };
    },

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('ldd-page-title')],

    emits: ['select', 'close-file'],

    props: {
        /** Routenname dieses Arbeitsplatzes (wie bei registerWorkspace). */
        route: { type: String, required: true },
        /** Überschrift des Einschubs (Slot side); Vorgabe „Weitere Angaben“. */
        sideTitle: { type: String, default: '' },
        title: { type: String, required: true },
        icon: { type: String, required: false, default: 'regular-clipboard' },
        /** Bereiche als Reiter: [{ name, label, icon, count?, warn?, warnText? }] */
        areas: { type: Array, required: false, default: () => [] },
        active: { type: String, required: false, default: null },
        /** Überschrift des aktiven Bereichs */
        heading: { type: String, required: false, default: null },
        /** Erklärtext des aktiven Bereichs (Erklärkarte, schließbar) */
        info: { type: String, required: false, default: null },
        /** Überschrift der offenen Akte; null = keine Akte offen */
        fileTitle: { type: String, required: false, default: null },
        backLabel: { type: String, required: false, default: null },
        /** Route „Zurück zur Administration“; Standard aus registerWorkspace */
        adminRoute: { type: String, required: false, default: null },
        /** Schalter „Design A | B | C“ in der Kopfleiste (entfällt nach der Designentscheidung) */
        designSwitch: { type: Boolean, required: false, default: true },
    },

    watch: {
        // Beim Wechsel von Bereich oder Akte oben beginnen, sonst bleibt die alte Scroll-Position stehen.
        active() {
            this.scrollTop();
        },
        fileTitle(value, old) {
            if ((value === null) !== (old === null)) {
                this.scrollTop();
            }
        },
    },

    metaInfo() {
        return { title: this.title };
    },

    data() {
        const wide = (px) => (window.matchMedia ? window.matchMedia(`(min-width: ${px}px)`).matches : true);

        return {
            inWindow: isWorkspaceWindow(),
            sideOpen: wide(1100),
            railCollapsed: !wide(1000),
            railOpen: false,
            counts: {},
            countTimer: null,
        };
    },

    computed: {
        hasSide() {
            return !!this.$slots.side;
        },

        registry() {
            return workspaces();
        },

        own() {
            return this.registry?.workspaces.find((workspace) => workspace.route === this.route) || null;
        },

        /** Alle Arbeitsplätze, die der Benutzer darf (Reihenfolge `order`), für die linke Leiste. */
        railItems() {
            return this.registry?.allowed() || [];
        },

        /** true, wenn der Benutzer in diesem Arbeitsplatz bearbeiten darf. */
        canEdit() {
            return this.own ? this.registry.canEdit(this.own) : true;
        },

        readOnly() {
            return !this.canEdit;
        },

        showRail() {
            return this.railItems.length > 1;
        },

        administrationRoute() {
            return this.adminRoute || this.own?.adminRoute || null;
        },

        showAdministration() {
            return !!this.administrationRoute && !this.registry?.isWorkspaceOnly();
        },

        userName() {
            const user = Shopware.Store.get('session').currentUser;

            return user ? (`${user.firstName || ''} ${user.lastName || ''}`.trim() || user.username) : '';
        },
    },

    created() {
        // Zuletzt benutzten Arbeitsplatz merken (Startziel, Urlaubsvertretung) und Zähler der Leiste laden.
        this.registry?.remember(this.route);
        this.loadCounts();
        this.countTimer = window.setInterval(() => this.loadCounts(), 60000);
    },

    beforeUnmount() {
        window.clearInterval(this.countTimer);
    },

    methods: {
        loadCounts() {
            this.registry?.loadCounts().then((counts) => {
                this.counts = counts;
            });
        },

        toggleRail() {
            this.railCollapsed = !this.railCollapsed;
        },

        scrollTop() {
            this.$el?.scrollTo?.({ top: 0 });
        },

        toHome() {
            this.$router.push({ name: this.route });
        },

        switchTo(workspace) {
            this.railOpen = false;
            this.$router.push({ name: workspace.route });
        },

        openWindow() {
            openWorkspaceWindow(this.$route.name || this.route, this.$route.params);
        },

        toAdministration() {
            this.$router.push({ name: this.administrationRoute });
        },

        logout() {
            this.loginService.logout();
            this.$router.push({ name: 'sw.login.index' });
        },
    },
};
