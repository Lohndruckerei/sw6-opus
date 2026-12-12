/* GENERIERT aus ld-admin-design 3.0.2 (132eba2) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { isWorkspaceWindow, openWorkspaceWindow, workspaces } from '../../workspace';

/**
 * Rahmen für Vollbild-Arbeitsplätze (DESIGN.md 7.12, ab 3.0): eigene Route ohne Shopware-Menü.
 *
 * Linke Leiste = einzige Navigation: „Mein Arbeitsplatz“ (aufgeklappt) und „Andere ansehen“ (eingeklappt, Auge). Jeder Arbeitsplatz
 * zeigt seine Einträge (`entries` aus registerWorkspace) mit Zähler und Warnton, „Einrichtung“ als eingeklappter letzter Punkt.
 * Unten das Benutzermenü (Darstellung hell/dunkel, eigenes Fenster, Administration, Abmelden, für Admins Markieren).
 * Kopfleiste schlank: Ort als Pfad („Opus › Mimaki A“), Slot `search`, Glocke mit der Zahl der Hinweise. Darunter der
 * Hinweis-Streifen (`notices`, ausblendbar; die Glocke bleibt, bis sich ein Hinweis ändert).
 *
 * Fachliches (Warteschlange, Filter, Aktionen, Akte) bleibt im Plugin.
 *
 *   <ldd-workspace-frame
 *       route="ld.proba.workspace"
 *       :title="$tc('ld-proba.workspace.title')"
 *       :active="activeArea"              // Name des aktiven Eintrags (wie `entries[].name`)
 *       :heading="…" :info="…"
 *       :file-title="…"                   // offene Akte, sonst weglassen
 *   >
 *       <template #search><mt-text-field …/></template>
 *       …Inhalt
 *   </ldd-workspace-frame>
 *
 * Übergang aus 2.x: Reicht ein Plugin noch `areas` (mit `@select`) ein und hat für diesen Arbeitsplatz keine `entries`
 * angemeldet, zeigt die Leiste die `areas` unter dem aktiven Arbeitsplatz. Neu schreiben: `entries` + `counts` in registerWorkspace.
 *
 * Nur ansehen: Hat der Benutzer nur das Ansehen-Recht (`editPrivilege` aus registerWorkspace fehlt), zeigt die Kopfleiste den
 * Chip „Nur ansehen“; Komponenten im Inhalt lesen `inject: ['lddWorkspace']` → `lddWorkspace.canEdit` und blenden Aktionen aus.
 *
 * Slots: default (Inhalt), search (Suchfeld in der Kopfleiste), actions (weitere plugin-eigene Bedienelemente der Kopfleiste),
 * heading-actions (neben der Überschrift), side (Einschub eines anderen Plugins neben der Akte; DESIGN.md 7.17).
 * Beim Wechsel von Eintrag oder Akte springt der Scroll-Bereich nach oben.
 */
const THEMES = ['light', 'dark', 'system'];

export default {
    template: `
<div class="ldd-workspace-frame" :class="[lddDesignClass, { 'is--collapsed': railCollapsed }]">
    <nav
        class="ldd-workspace-frame__rail"
        :class="{ 'is--open': railOpen }"
        :aria-label="$tc('ldd-design.workspace.railLabel')"
    >
        <div class="ldd-workspace-frame__rail-scroll">
            <template v-for="group in groups" :key="group.key">
                <button
                    v-if="group.title"
                    type="button"
                    class="ldd-workspace-frame__rail-group"
                    :aria-expanded="groupOpen(group) ? 'true' : 'false'"
                    @click="toggleGroup(group)"
                >
                    <mt-icon :name="groupOpen(group) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                    <span class="ldd-workspace-frame__rail-text">{{ group.title }}</span>
                    <mt-icon v-if="group.view" name="regular-eye" size="12px" />
                </button>

                <template v-if="groupOpen(group) || railCollapsed">
                    <div v-for="workspace in group.items" :key="workspace.route" class="ldd-workspace-frame__rail-block">
                        <div class="ldd-workspace-frame__rail-row">
                            <button
                                v-if="entriesOf(workspace, null).length"
                                type="button"
                                class="ldd-workspace-frame__rail-arrow"
                                :aria-expanded="workspaceOpen(workspace) ? 'true' : 'false'"
                                :aria-label="$tc('ldd-design.workspace.toggleEntries', 0, { name: $tc(workspace.title) })"
                                @click="toggleWorkspace(workspace)"
                            >
                                <mt-icon :name="workspaceOpen(workspace) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                            </button>
                            <span v-else class="ldd-workspace-frame__rail-arrow is--none"></span>
                            <a
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-workspace"
                                :class="{ 'is--active': workspace.route === route, 'is--current': workspace.route === route && !active }"
                                :title="$tc(workspace.title)"
                                @click.prevent="openWorkspace(workspace)"
                            >
                                <mt-icon :name="workspace.icon" size="16px" />
                                <span class="ldd-workspace-frame__rail-text">{{ $tc(workspace.title) }}</span>
                                <b
                                    v-if="total(workspace) !== null"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': nav[workspace.route] && nav[workspace.route].warn }"
                                >{{ total(workspace) }}</b>
                            </a>
                        </div>

                        <template v-if="workspaceOpen(workspace)">
                            <a
                                v-for="entry in entriesOf(workspace, false)"
                                :key="entry.name"
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry"
                                :class="{ 'is--active': isActive(workspace, entry) }"
                                :aria-current="isActive(workspace, entry) ? 'page' : null"
                                :title="entry.label"
                                @click.prevent="openEntry(workspace, entry)"
                            >
                                <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                <b
                                    v-if="entry.count !== undefined && entry.count !== null"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': entry.warn }"
                                >{{ entry.count }}</b>
                            </a>

                            <template v-if="entriesOf(workspace, true).length">
                                <button
                                    type="button"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry ldd-workspace-frame__rail-setup"
                                    :aria-expanded="setupOpen(workspace) ? 'true' : 'false'"
                                    @click="toggleSetup(workspace)"
                                >
                                    <mt-icon name="regular-cog" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ $tc('ldd-design.workspace.setup') }}</span>
                                    <mt-icon :name="setupOpen(workspace) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                                </button>
                                <a
                                    v-for="entry in (setupOpen(workspace) ? entriesOf(workspace, true) : [])"
                                    :key="entry.name"
                                    href="#"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry is--sub"
                                    :class="{ 'is--active': isActive(workspace, entry) }"
                                    :aria-current="isActive(workspace, entry) ? 'page' : null"
                                    :title="entry.label"
                                    @click.prevent="openEntry(workspace, entry)"
                                >
                                    <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                    <b
                                        v-if="entry.count !== undefined && entry.count !== null"
                                        class="ldd-workspace-frame__rail-count"
                                        :class="{ 'is--warn': entry.warn }"
                                    >{{ entry.count }}</b>
                                </a>
                            </template>
                        </template>
                    </div>
                </template>
            </template>
        </div>

        <div class="ldd-workspace-frame__rail-foot">
            <div v-if="userMenuOpen" class="ldd-workspace-frame__usermenu" role="menu">
                <div class="ldd-workspace-frame__usermenu-row">
                    <span class="ldd-workspace-frame__usermenu-label">{{ $tc('ldd-design.workspace.theme') }}</span>
                    <span class="ldd-workspace-frame__theme" role="group" :aria-label="$tc('ldd-design.workspace.theme')">
                        <button
                            v-for="item in themes"
                            :key="item"
                            type="button"
                            class="ldd-workspace-frame__theme-option"
                            :class="{ 'is--active': themePreference === item }"
                            :aria-pressed="themePreference === item ? 'true' : 'false'"
                            @click="setTheme(item)"
                        >{{ $tc('ldd-design.workspace.themes.' + item) }}</button>
                    </span>
                </div>
                <button v-if="!inWindow" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="openWindow">
                    <mt-icon name="regular-external-link" size="14px" />
                    {{ $tc('ldd-design.workspace.openWindow') }}
                </button>
                <button v-if="showAdministration" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="toAdministration">
                    <mt-icon name="regular-arrow-left" size="14px" />
                    {{ $tc('ldd-design.workspace.toAdministration') }}
                </button>
                <ldd-design-switch v-if="designSwitch" class="ldd-workspace-frame__usermenu-marker" />
                <button type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="logout">
                    <mt-icon name="regular-sign-out" size="14px" />
                    {{ $tc('ldd-design.workspace.logout') }}
                </button>
            </div>
            <button
                type="button"
                class="ldd-workspace-frame__user"
                :aria-expanded="userMenuOpen ? 'true' : 'false'"
                :title="userName"
                @click="userMenuOpen = !userMenuOpen"
            >
                <span class="ldd-workspace-frame__avatar">{{ initials }}</span>
                <span class="ldd-workspace-frame__rail-text">{{ userName }}</span>
            </button>
            <button
                type="button"
                class="ldd-workspace-frame__rail-toggle"
                :aria-label="$tc('ldd-design.workspace.railToggle')"
                :aria-pressed="railCollapsed ? 'true' : 'false'"
                @click="toggleRail"
            >
                <mt-icon :name="railCollapsed ? 'regular-chevron-right-xs' : 'regular-chevron-left-xs'" size="12px" />
            </button>
        </div>
    </nav>

    <div class="ldd-workspace-frame__stage" ref="stage">
        <header class="ldd-workspace-frame__bar">
            <button
                type="button"
                class="ldd-workspace-frame__menu"
                :aria-expanded="railOpen ? 'true' : 'false'"
                :aria-label="$tc('ldd-design.workspace.menu')"
                @click="railOpen = !railOpen"
            >
                <mt-icon name="regular-bars-s" size="16px" />
            </button>

            <nav class="ldd-workspace-frame__path" :aria-label="$tc('ldd-design.workspace.pathLabel')">
                <mt-icon :name="icon" size="18px" />
                <template v-for="(part, index) in path" :key="index">
                    <mt-icon v-if="index > 0" name="regular-chevron-right-xs" size="10px" class="ldd-workspace-frame__path-sep" />
                    <a
                        v-if="part.back"
                        href="#"
                        class="ldd-workspace-frame__path-part"
                        @click.prevent="part.back()"
                    >{{ part.text }}</a>
                    <span v-else class="ldd-workspace-frame__path-part is--last">{{ part.text }}</span>
                </template>
            </nav>

            <div class="ldd-workspace-frame__search"><slot name="search" /></div>

            <slot name="actions" />

            <span v-if="readOnly" class="ldd-workspace-frame__readonly" v-tooltip="$tc('ldd-design.workspace.readOnlyHelp')">
                <mt-icon name="regular-eye" size="14px" />
                {{ $tc('ldd-design.workspace.readOnly') }}
            </span>

            <div class="ldd-workspace-frame__bell-wrap">
                <button
                    type="button"
                    class="ldd-workspace-frame__bell"
                    :class="{ 'has--notices': notices.length, 'has--err': hasError }"
                    :aria-label="$tc('ldd-design.workspace.bell')"
                    :aria-expanded="bellOpen ? 'true' : 'false'"
                    @click="bellOpen = !bellOpen"
                >
                    <mt-icon name="regular-bell" size="18px" />
                    <b v-if="notices.length" class="ldd-workspace-frame__bell-count">{{ notices.length }}</b>
                </button>
                <div v-if="bellOpen" class="ldd-workspace-frame__bell-pop" role="dialog" :aria-label="$tc('ldd-design.workspace.bell')">
                    <p v-if="!notices.length" class="ldd-workspace-frame__bell-empty">{{ $tc('ldd-design.workspace.noNotices') }}</p>
                    <div v-for="group in noticeGroups" :key="group.route" class="ldd-workspace-frame__notice-group">
                        <button
                            type="button"
                            class="ldd-workspace-frame__notice-head"
                            :aria-expanded="noticeGroupOpen(group) ? 'true' : 'false'"
                            @click="toggleNoticeGroup(group)"
                        >
                            <mt-icon :name="noticeGroupOpen(group) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                            <span class="ldd-workspace-frame__rail-text">{{ group.title }}</span>
                            <b class="ldd-workspace-frame__rail-count" :class="{ 'is--warn': group.items.some((item) => item.level !== 'info') }">{{ group.items.length }}</b>
                        </button>
                        <template v-if="noticeGroupOpen(group)">
                            <a
                                v-for="notice in group.items"
                                :key="notice.key"
                                href="#"
                                class="ldd-workspace-frame__notice-item"
                                :class="'is--' + (notice.level || 'info')"
                                @click.prevent="openNotice(notice)"
                            >
                                <mt-icon :name="noticeIcon(notice)" size="14px" />
                                <span>{{ notice.text }}</span>
                            </a>
                        </template>
                    </div>
                </div>
            </div>
        </header>

        <div v-if="stripVisible" class="ldd-workspace-frame__notices" role="status">
            <ul>
                <li v-for="notice in ownNotices" :key="notice.key" :class="'is--' + (notice.level || 'info')">
                    <mt-icon :name="noticeIcon(notice)" size="14px" />
                    <a v-if="notice.to" href="#" @click.prevent="openNotice(notice)">{{ notice.text }}</a>
                    <span v-else>{{ notice.text }}</span>
                </li>
            </ul>
            <button type="button" class="ldd-workspace-frame__notices-close" :aria-label="$tc('ldd-design.workspace.hideNotices')" @click="dismissNotices">
                <mt-icon name="regular-times-s" size="14px" />
            </button>
        </div>

        <main class="ldd-workspace-frame__main" :class="{ 'has--side': hasSide() }">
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
                v-else-if="!areas.length && !hasEntries"
                :headline="$tc('ldd-design.workspace.noAreaTitle')"
                :description="$tc('ldd-design.workspace.noAreaText')"
                icon="regular-lock"
            />

            <slot />
            </div>

            <aside v-if="hasSide()" class="ldd-workspace-frame__side" :class="{ 'is--open': sideOpen }" :aria-label="sideTitle || $tc('ldd-design.workspace.sideLabel')">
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
        /** Name des aktiven Leisteneintrags (`entries[].name`). */
        active: { type: String, required: false, default: null },
        /** Übergang aus 2.x: Bereiche als Einträge, wenn für den Arbeitsplatz keine `entries` angemeldet sind: [{ name, label, icon, count?, warn? }] */
        areas: { type: Array, required: false, default: () => [] },
        /** Überschrift des aktiven Eintrags */
        heading: { type: String, required: false, default: null },
        /** Erklärtext des aktiven Eintrags (Erklärkarte: erster Besuch offen, danach eingeklappt) */
        info: { type: String, required: false, default: null },
        /** Überschrift der offenen Akte; null = keine Akte offen */
        fileTitle: { type: String, required: false, default: null },
        backLabel: { type: String, required: false, default: null },
        /** Route „Zurück zur Administration“; Standard aus registerWorkspace */
        adminRoute: { type: String, required: false, default: null },
        /** Schalter „Markieren“ im Benutzermenü (nur für Administratoren sichtbar) */
        designSwitch: { type: Boolean, required: false, default: true },
    },

    watch: {
        // Beim Wechsel von Eintrag oder Akte oben beginnen, sonst bleibt die alte Scroll-Position stehen.
        active() {
            this.scrollTop();
        },
        fileTitle(value, old) {
            if ((value === null) !== (old === null)) {
                this.scrollTop();
            }
        },
        // Eigene Leiste neu laden, wenn Eintrag oder Akte wechseln: Zähler sind danach meist anders.
        route() {
            this.reload();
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
            userMenuOpen: false,
            bellOpen: false,
            noticeGroupsOpen: {},
            nav: {},
            notices: [],
            hidden: this.readHidden(),
            groupState: this.readJson('groups', {}),
            setupState: {},
            themes: THEMES,
            themePreference: this.readTheme(),
            timer: null,
            off: null,
        };
    },

    computed: {
        registry() {
            return workspaces();
        },

        own() {
            return this.registry?.workspaces.find((workspace) => workspace.route === this.route) || null;
        },

        /** Alle Arbeitsplätze, die der Benutzer darf, in Gruppen: bearbeiten („Mein Arbeitsplatz“) und nur ansehen („Andere ansehen“). */
        groups() {
            const all = this.registry?.allowed() || [];
            const mine = all.filter((workspace) => this.registry.canEdit(workspace));
            const others = all.filter((workspace) => !this.registry.canEdit(workspace));
            const list = [];
            if (mine.length) {
                list.push({ key: 'mine', title: this.$tc('ldd-design.workspace.mine'), items: mine, view: false, open: true });
            }
            if (others.length) {
                list.push({ key: 'others', title: this.$tc('ldd-design.workspace.others'), items: others, view: true, open: false });
            }

            return list;
        },

        hasEntries() {
            return (this.nav[this.route]?.entries || []).length > 0;
        },

        /** true, wenn der Benutzer in diesem Arbeitsplatz bearbeiten darf. */
        canEdit() {
            return this.own ? this.registry.canEdit(this.own) : true;
        },

        readOnly() {
            return !this.canEdit;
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

        initials() {
            return this.userName.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join('') || '?';
        },

        /** Eintrag, der gerade aktiv ist (Name, Beschriftung) oder null. */
        activeEntry() {
            const entries = this.entriesOf(this.own || { route: this.route }, null);

            return entries.find((entry) => entry.name === this.active) || null;
        },

        /** Ort für die Kopfleiste: Arbeitsplatz › Eintrag › Akte (die vorderen Teile führen zurück). */
        path() {
            const parts = [];
            const entryText = this.activeEntry?.label || this.areas.find((area) => area.name === this.active)?.label || null;
            const hasFile = this.fileTitle !== null;
            parts.push({ text: this.title, back: this.active || hasFile ? () => this.$router.push({ name: this.route }) : null });
            if (this.active && entryText) {
                parts.push({ text: entryText, back: hasFile ? () => this.$emit('close-file') : null });
            }
            if (hasFile) {
                parts.push({ text: this.fileTitle });
            }

            return parts;
        },

        hasError() {
            return this.notices.some((notice) => notice.level === 'err');
        },

        /** Hinweise des aktiven Arbeitsplatzes: nur sie stehen im Streifen (alle stehen in der Glocke). */
        ownNotices() {
            return this.notices.filter((notice) => notice.workspace === this.route);
        },

        /** Hinweise der Glocke nach Arbeitsplatz gruppiert, der aktive zuerst. */
        noticeGroups() {
            const groups = [];
            this.notices.forEach((notice) => {
                let group = groups.find((entry) => entry.route === notice.workspace);
                if (!group) {
                    const workspace = this.registry?.workspaces.find((entry) => entry.route === notice.workspace);
                    group = { route: notice.workspace, title: workspace ? this.$tc(workspace.title) : (notice.plugin || ''), items: [] };
                    groups.push(group);
                }
                group.items.push(notice);
            });

            return groups.sort((a, b) => (b.route === this.route) - (a.route === this.route));
        },

        /** Aktueller Stand der Hinweise des Streifens (ändert sich einer, erscheint der Streifen wieder). */
        noticeHash() {
            return this.ownNotices.map((notice) => `${notice.key}|${notice.level || ''}|${notice.text}`).sort().join('\n');
        },

        stripVisible() {
            return this.ownNotices.length > 0 && this.hidden !== this.noticeHash;
        },
    },

    created() {
        // Zuletzt benutzten Arbeitsplatz merken (Startziel, Urlaubsvertretung), Leiste und Hinweise laden.
        // Wechsel in einen anderen Arbeitsplatz: der neue klappt auf, der alte bleibt, wie der Benutzer ihn hinterlassen hat (Vorgabe: zu).
        if (this.registry?.last() !== this.route) {
            this.setWorkspaceOpen(this.route, true);
        }
        this.registry?.remember(this.route);
        this.reload();
        this.timer = window.setInterval(() => this.reload(), 60000);
        this.off = this.registry?.onRefresh?.(() => this.reload()) ?? null;
        this.applyStoredTheme();
        document.addEventListener('keydown', this.onKeydown);
        document.addEventListener('click', this.onDocumentClick);
    },

    beforeUnmount() {
        document.removeEventListener('keydown', this.onKeydown);
        document.removeEventListener('click', this.onDocumentClick);
        window.clearInterval(this.timer);
        this.off?.();
    },

    methods: {
        // Methode statt computed: $slots ist in Vue 3 nicht reaktiv, ein computed bliebe auf dem Wert beim Mount stehen
        hasSide() {
            return !!this.$slots.side;
        },

        reload() {
            this.registry?.loadNav().then((nav) => {
                this.nav = nav;
            });
            this.registry?.loadNotices().then((notices) => {
                this.notices = notices;
            });
        },

        /** Einträge eines Arbeitsplatzes: angemeldete `entries` mit Zählern, sonst beim aktiven Arbeitsplatz die `areas` (Übergang aus 2.x). */
        entriesOf(workspace, setup) {
            let entries = this.nav[workspace.route]?.entries || [];
            if (!entries.length && workspace.route === this.route && this.areas.length) {
                entries = this.areas.map((area) => ({ ...area, fromAreas: true }));
            }
            entries = entries.map((entry) => ({ ...entry, label: entry.label && !entry.fromAreas && /^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(entry.label) ? this.$tc(entry.label) : entry.label }));

            return setup === null ? entries : entries.filter((entry) => !!entry.setup === setup);
        },

        total(workspace) {
            const count = this.nav[workspace.route]?.count;

            return count === undefined || count === null ? null : count;
        },

        isActive(workspace, entry) {
            return workspace.route === this.route && entry.name === this.active;
        },

        // Gruppen und Arbeitsplätze: Vorgabe aufgeklappt bei „Mein Arbeitsplatz“, eingeklappt bei „Andere ansehen“; der aktive bleibt offen.
        groupOpen(group) {
            return this.groupState[group.key] ?? group.open;
        },

        toggleGroup(group) {
            this.groupState = { ...this.groupState, [group.key]: !this.groupOpen(group) };
            this.writeJson('groups', this.groupState);
        },

        // Arbeitsplatz auf-/zugeklappt: eigene Wahl des Benutzers (je Benutzer im Browser gemerkt), sonst nur der aktive offen.
        // Schmale Symbolleiste: nur der aktive zeigt seine Einträge.
        workspaceOpen(workspace) {
            if (this.railCollapsed) {
                return workspace.route === this.route;
            }

            return this.groupState[`ws.${workspace.route}`] ?? workspace.route === this.route;
        },

        toggleWorkspace(workspace) {
            this.setWorkspaceOpen(workspace.route, !this.workspaceOpen(workspace));
        },

        setWorkspaceOpen(route, open) {
            this.groupState = { ...this.groupState, [`ws.${route}`]: open };
            this.writeJson('groups', this.groupState);
        },

        setupOpen(workspace) {
            const entries = this.entriesOf(workspace, true);

            return this.setupState[workspace.route] ?? entries.some((entry) => this.isActive(workspace, entry));
        },

        toggleSetup(workspace) {
            this.setupState = { ...this.setupState, [workspace.route]: !this.setupOpen(workspace) };
        },

        openWorkspace(workspace) {
            this.railOpen = false;
            if (workspace.route === this.route) {
                this.$router.push({ name: this.route });

                return;
            }
            this.setWorkspaceOpen(workspace.route, true);
            this.$router.push({ name: workspace.route });
        },

        openEntry(workspace, entry) {
            this.railOpen = false;
            if (entry.fromAreas) {
                this.$emit('select', entry.name);

                return;
            }
            this.$router.push(entry.to || { name: workspace.route, params: { area: entry.name } });
        },

        // Glocke: der aktive Arbeitsplatz ist aufgeklappt, die anderen eingeklappt
        noticeGroupOpen(group) {
            return this.noticeGroupsOpen[group.route] ?? group.route === this.route;
        },

        toggleNoticeGroup(group) {
            this.noticeGroupsOpen = { ...this.noticeGroupsOpen, [group.route]: !this.noticeGroupOpen(group) };
        },

        // Menüs schließen: Escape und Klick daneben
        onKeydown(event) {
            if (event.key === 'Escape' && (this.userMenuOpen || this.bellOpen)) {
                this.userMenuOpen = false;
                this.bellOpen = false;
            }
        },

        onDocumentClick(event) {
            const inside = (selector) => !!event.target?.closest?.(selector);
            if (this.userMenuOpen && !inside('.ldd-workspace-frame__rail-foot')) {
                this.userMenuOpen = false;
            }
            if (this.bellOpen && !inside('.ldd-workspace-frame__bell-wrap')) {
                this.bellOpen = false;
            }
        },

        noticeIcon(notice) {
            return { err: 'regular-exclamation-triangle', warn: 'regular-exclamation-triangle', info: 'regular-info-circle' }[notice.level || 'info'] || 'regular-info-circle';
        },

        openNotice(notice) {
            this.bellOpen = false;
            if (notice.to) {
                this.$router.push(notice.to);
            }
        },

        // Streifen ausblenden: Der Stand der Hinweise wird gemerkt; ändert sich ein Hinweis, erscheint der Streifen wieder.
        dismissNotices() {
            this.hidden = this.noticeHash;
            this.writeJson('notices', this.hidden);
        },

        readHidden() {
            return this.readJson('notices', '');
        },

        storageKey(name) {
            const user = Shopware.Store.get('session').currentUser;

            return `ld-admin-workspace.${name}.${user ? user.id : 'x'}`;
        },

        readJson(name, fallback) {
            try {
                const raw = window.localStorage.getItem(this.storageKey(name));

                return raw === null ? fallback : JSON.parse(raw);
            } catch {
                return fallback;
            }
        },

        writeJson(name, value) {
            try {
                window.localStorage.setItem(this.storageKey(name), JSON.stringify(value));
            } catch {
                // ohne Speicher bleibt die Wahl bis zum Neuladen
            }
        },

        toggleRail() {
            this.railCollapsed = !this.railCollapsed;
        },

        scrollTop() {
            this.$refs.stage?.scrollTo?.({ top: 0 });
        },

        // Darstellung: Shopware 6.7 trägt das Theme als data-theme an <html> und speichert es je Benutzer in user_config `core.userTheme`.
        // Der Rahmen setzt dasselbe Attribut und schreibt dieselbe Einstellung, es gibt keinen eigenen Schalter.
        readTheme() {
            try {
                const stored = window.localStorage.getItem('mt-theme');

                return THEMES.includes(stored) ? stored : 'light';
            } catch {
                return 'light';
            }
        },

        applyStoredTheme() {
            this.themePreference = this.readTheme();
        },

        setTheme(theme) {
            const resolved = theme === 'system'
                ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                : theme;
            // Shopwares Theme (Meteor useTheme) liegt in useLocalStorage('mt-theme'): Schreiben allein aktualisiert den Zustand im
            // selben Fenster nicht, erst das Ereignis „storage“ tut es. Dann schaltet Shopware selbst live um (data-theme, alle
            // Meteor-Komponenten, Erweiterungs-API); das Attribut zusätzlich zu setzen sichert die Anzeige, falls das Ereignis nicht ankommt.
            try {
                window.localStorage.setItem('mt-theme', theme);
                window.dispatchEvent(new StorageEvent('storage', {
                    key: 'mt-theme',
                    newValue: theme,
                    storageArea: window.localStorage,
                }));
            } catch {
                // ohne Speicher gilt die Wahl bis zum Neuladen
            }
            document.documentElement.setAttribute('data-theme', resolved);
            this.themePreference = theme;
            Promise.resolve(Shopware.Service('userConfigService')?.upsert({ 'core.userTheme': { theme } })).catch(() => null);
        },

        openWindow() {
            this.userMenuOpen = false;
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
