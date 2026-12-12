/* GENERIERT aus ld-admin-design 2.1.0 (988f0af) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { isWorkspaceWindow, openWorkspaceWindow, workspaces } from '../../workspace';

/**
 * Rahmen für Vollbild-Arbeitsplätze (DESIGN.md 7.12): eigene Route ohne Shopware-Menü.
 *
 * Kopfleiste (sticky, Markenbalken) mit Titel, Reitern der Bereiche (ldd-tabs, mit Zähler und Warnung je
 * Bereich), Umschalter zu den anderen erlaubten Arbeitsplätzen, Benutzer, „In eigenem Fenster öffnen“,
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

        <ldd-design-switch v-if="designSwitch" />

        <nav
            v-if="others.length"
            class="ldd-workspace-frame__switch"
            :aria-label="$tc('ldd-design.workspace.switchLabel')"
        >
            <mt-button
                v-for="workspace in others"
                :key="workspace.route"
                variant="secondary"
                size="small"
                @click="switchTo(workspace)"
            >
                <mt-icon :name="workspace.icon" size="14px" />
                {{ $tc(workspace.title) }}
            </mt-button>
        </nav>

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
</div>`,

    inject: ['loginService'],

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
        return { inWindow: isWorkspaceWindow(), sideOpen: window.matchMedia ? window.matchMedia('(min-width: 1100px)').matches : true };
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

        others() {
            return (this.registry?.allowed() || []).filter((workspace) => workspace.route !== this.route);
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

    methods: {
        scrollTop() {
            this.$el?.scrollTo?.({ top: 0 });
        },

        toHome() {
            this.$router.push({ name: this.route });
        },

        switchTo(workspace) {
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
