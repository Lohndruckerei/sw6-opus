/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { helpMixin } from '../../help';
import { isFileWindow, isWorkspaceWindow, openFileWindow, openWorkspaceWindow, workspaces } from '../../workspace';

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
 *
 * Ab 4.6 (DESIGN.md 7.33): fester Kopf `ldd-workspace-clock` in der Kopfleiste (Datum, KW, Uhrzeit, Datenschluss, Kalender).
 * Im Stationen-Modus ist die Überschrift der Name der Station (`headingText`), `heading` gilt sonst.
 *
 * Stationen (4.0, DESIGN.md 7.20): Hat Ordo Arbeitsplätze für den Benutzer eingerichtet (registerStationNav), baut die Leiste sich
 * daraus: oben „Startseite“, dann „Mein Arbeitsplatz“ (Bearbeiten) und „Andere ansehen“ (Ansehen) mit den Ordo-Arbeitsplätzen und
 * ihren Stationen, zuletzt „Einrichtung“ (Einrichtungs-Einträge der Plugins). Leere Stationen sind ausblendbar (je Station in Ordo,
 * für sich selbst im Benutzermenü). Sonst genau wie 3.0. Slot `station-actions` (in der Akte unter der Überschrift) trägt die
 * Aktionsleiste `ldd-station-actions`; `lddWorkspace.station` ist die aktive Station (oder null).
 * Startseiten: Props `home` (true) und `home-workspace` (Ordo-Arbeitsplatz oder null = Gesamt), Ereignis `nav` mit der Stationen-Leiste.
 *
 * Ab 4.2 (DESIGN.md 7.22): `embedded` = eine Shopware-Seite (z. B. Bestellansicht) steht als Inhalt im Rahmen (ldd-page-frame): keine
 * Überschrift, kein Zurück-Knopf, der Inhalt füllt die Bühne und scrollt selbst; die Akte steht nur im Pfad. `slim` = Akten-Fenster
 * (zweiter Bildschirm): ohne Leiste und Benutzermenü. `station-id`/`station-ws` = Station und Arbeitsplatz, aus denen die Seite geöffnet
 * wurde (Hervorhebung in der Leiste, Pfad), wenn die Route selbst keine Station ist.
 */
const THEMES = ['light', 'dark', 'system'];

export default {
    template: `
<div class="ldd-workspace-frame" :class="[lddDesignClass, { 'is--collapsed': railCollapsed, 'ldd-help-mode': lddHelpMode, 'is--embedded': embedded, 'is--slim': slim || fileWindow }]">
    <nav
        v-if="!(slim || fileWindow)"
        class="ldd-workspace-frame__rail"
        :class="{ 'is--open': railOpen }"
        :aria-label="$tc('ldd-design.workspace.railLabel')"
    >
        <div class="ldd-workspace-frame__rail-scroll">
            <a
                v-if="rail.home"
                href="#"
                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-workspace ldd-workspace-frame__rail-home"
                :class="{ 'is--active is--current': rail.home.active }"
                :aria-current="rail.home.active ? 'page' : null"
                :title="rail.home.title"
                @click.prevent="openHome()"
            >
                <mt-icon name="regular-home" size="16px" />
                <span class="ldd-workspace-frame__rail-text">{{ rail.home.title }}</span>
            </a>

            <div v-if="rail.loading" class="ldd-workspace-frame__rail-loading" role="status" :aria-label="$tc('ldd-design.emptyState.loading')">
                <span v-for="line in 5" :key="line"></span>
            </div>

            <template v-for="group in rail.groups" :key="group.key">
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
                    <div v-for="block in group.items" :key="block.key" class="ldd-workspace-frame__rail-block">
                        <div class="ldd-workspace-frame__rail-row">
                            <button
                                v-if="block.entries.length || block.setupEntries.length"
                                type="button"
                                class="ldd-workspace-frame__rail-arrow"
                                :aria-expanded="blockOpen(block) ? 'true' : 'false'"
                                :aria-label="$tc('ldd-design.workspace.toggleEntries', 0, { name: block.title })"
                                @click="toggleBlock(block)"
                            >
                                <mt-icon :name="blockOpen(block) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                            </button>
                            <span v-else class="ldd-workspace-frame__rail-arrow is--none"></span>
                            <a
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-workspace"
                                :class="{ 'is--active': block.active, 'is--current': block.current }"
                                :title="block.title"
                                @click.prevent="block.open()"
                            >
                                <mt-icon :name="block.icon" size="16px" />
                                <span class="ldd-workspace-frame__rail-text">{{ block.title }}</span>
                                <b
                                    v-if="block.count !== null && block.count !== undefined"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': block.warn }"
                                >{{ block.count }}</b>
                            </a>
                        </div>

                        <template v-if="blockOpen(block)">
                            <a
                                v-for="entry in visibleEntries(block)"
                                :key="entry.key"
                                href="#"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry"
                                :class="{ 'is--active': entry.active }"
                                :aria-current="entry.active ? 'page' : null"
                                :title="entry.label"
                                @click.prevent="entry.open()"
                            >
                                <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                <b
                                    v-if="entry.count !== undefined && entry.count !== null"
                                    class="ldd-workspace-frame__rail-count"
                                    :class="{ 'is--warn': entry.warn, 'is--info': entry.info }"
                                >{{ entry.count }}</b>
                                <b v-else-if="entry.unknown" class="ldd-workspace-frame__rail-count is--info">–</b>
                            </a>

                            <button
                                v-if="quietEntries(block).length"
                                type="button"
                                class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry ldd-workspace-frame__rail-quiet"
                                :aria-expanded="quietOpen(block) ? 'true' : 'false'"
                                @click="toggleQuiet(block)"
                            >
                                <mt-icon :name="quietOpen(block) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                                <span class="ldd-workspace-frame__rail-text">{{ quietOpen(block) ? $tc('ldd-design.workspace.quietLess') : $tc('ldd-design.workspace.quietMore', quietEntries(block).length, { count: quietEntries(block).length }) }}</span>
                            </button>

                            <template v-if="block.setupEntries.length">
                                <button
                                    type="button"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry ldd-workspace-frame__rail-setup"
                                    :aria-expanded="setupOpen(block) ? 'true' : 'false'"
                                    @click="toggleSetup(block)"
                                >
                                    <mt-icon name="regular-cog" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ $tc('ldd-design.workspace.setup') }}</span>
                                    <mt-icon :name="setupOpen(block) ? 'regular-chevron-down-xs' : 'regular-chevron-right-xs'" size="12px" />
                                </button>
                                <a
                                    v-for="entry in (setupOpen(block) ? block.setupEntries : [])"
                                    :key="entry.key"
                                    href="#"
                                    class="ldd-workspace-frame__rail-item ldd-workspace-frame__rail-entry is--sub"
                                    :class="{ 'is--active': entry.active }"
                                    :aria-current="entry.active ? 'page' : null"
                                    :title="entry.label"
                                    @click.prevent="entry.open()"
                                >
                                    <mt-icon :name="entry.icon || 'regular-circle'" size="14px" />
                                    <span class="ldd-workspace-frame__rail-text">{{ entry.label }}</span>
                                    <b
                                        v-if="entry.count !== undefined && entry.count !== null"
                                        class="ldd-workspace-frame__rail-count"
                                        :class="{ 'is--warn': entry.warn, 'is--info': entry.info }"
                                    >{{ entry.count }}</b>
                                    <b v-else-if="entry.unknown" class="ldd-workspace-frame__rail-count is--info">–</b>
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
                <button
                    v-if="stationNav"
                    type="button"
                    role="menuitemcheckbox"
                    class="ldd-workspace-frame__usermenu-item"
                    :aria-checked="hideEmpty ? 'true' : 'false'"
                    @click="toggleHideEmpty"
                >
                    <mt-icon :name="hideEmpty ? 'regular-checkmark-xs' : 'regular-circle'" size="14px" />
                    {{ $tc('ldd-design.workspace.hideEmpty') }}
                </button>
                <button
                    type="button"
                    role="menuitemcheckbox"
                    class="ldd-workspace-frame__usermenu-item"
                    :aria-checked="lddHelpMode ? 'true' : 'false'"
                    @click="lddToggleHelp"
                >
                    <mt-icon :name="lddHelpMode ? 'regular-checkmark-xs' : 'regular-question-circle'" size="14px" />
                    {{ $tc('ldd-design.help.mode') }}
                </button>
                <button v-if="!inWindow" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="openWindow">
                    <mt-icon name="regular-external-link" size="14px" />
                    {{ $tc('ldd-design.workspace.openWindow') }}
                </button>
                <button v-if="showAdministration" type="button" role="menuitem" class="ldd-workspace-frame__usermenu-item" @click="toAdministration">
                    <mt-icon name="regular-long-arrow-left" size="14px" />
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
                v-if="!(slim || fileWindow)"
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

            <!-- 4.6 (§11.12): Datum, KW, Uhrzeit und Datenschluss, auf jeder Seite gleich; Klick aufs Datum öffnet den Kalender -->
            <ldd-workspace-clock />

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

        <div v-if="lddHelpMode" class="ldd-workspace-frame__help-strip" role="status">
            <mt-icon name="regular-lightbulb" size="14px" />
            <span>{{ $tc('ldd-design.help.on') }}</span>
            <button type="button" class="ldd-workspace-frame__help-off" @click="lddToggleHelp">{{ $tc('ldd-design.help.off') }}</button>
        </div>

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
            <template v-if="embedded"></template>

            <template v-else-if="fileTitle !== null">
                <mt-button class="ldd-workspace-frame__back" variant="secondary" @click="$emit('close-file')">
                    <mt-icon name="regular-chevron-left-xs" size="12px" />
                    {{ backLabel || $tc('ldd-design.workspace.back') }}
                </mt-button>
                <div class="ldd-workspace-frame__head is--file">
                    <!-- Nummer steht im Pfad und in der Kopfkarte; die Überschrift bleibt nur für Vorlesegeräte -->
                    <h1 class="ldd-workspace-frame__heading is--hidden">{{ fileTitle }}</h1>
                    <slot name="heading-actions" />
                </div>
                <slot name="station-actions" />
            </template>

            <template v-else-if="active">
                <div v-if="headingText" class="ldd-workspace-frame__head">
                    <h1 class="ldd-workspace-frame__heading">{{ headingText }}</h1>
                    <slot name="heading-actions" />
                </div>
                <!-- 4.4 (§11.10): Stationsleiste direkt unter dem Kopf, links Filter/Suche, rechts Sonderfunktionen (ldd-station-bar) -->
                <slot name="station-bar" />
                <!-- 4.4: Erklärung eingeklappt („Erklärung anzeigen“), auch beim ersten Besuch; im Hilfemodus offen -->
                <ldd-info-card
                    v-if="info"
                    :key="route + '.' + active"
                    :name="'workspace-' + active"
                    :title="headingText || title"
                    start-closed
                >
                    {{ info }}
                </ldd-info-card>
            </template>

            <mt-empty-state
                v-else-if="!home && !areas.length && !hasEntries"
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
                // Aktive Station (4.0): { id, typeKey, name, config, … } oder null; Arbeitsplatz: { id, name, mode }
                get station() {
                    return frame.activeStation?.station || null;
                },
                get stationWorkspace() {
                    return frame.activeStation?.workspace || null;
                },
            },
        };
    },

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('ldd-page-title'), helpMixin],

    emits: ['select', 'close-file', 'nav'],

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
        /** Startseite (4.0, ldd-workspace-home): kein Eintrag aktiv, „Startseite“ bzw. der Arbeitsplatz ist hervorgehoben. */
        home: { type: Boolean, required: false, default: false },
        /** Ordo-Arbeitsplatz der Startseite; null = Gesamt-Startseite der Person */
        homeWorkspace: { type: String, required: false, default: null },
        /** 4.2: Shopware-Seite als Inhalt (ldd-page-frame): Inhalt füllt die Bühne, Akte nur im Pfad */
        embedded: { type: Boolean, required: false, default: false },
        /** 4.2: schlankes Akten-Fenster ohne Leiste */
        slim: { type: Boolean, required: false, default: false },
        /** 4.2: Station und Ordo-Arbeitsplatz, aus denen die Seite geöffnet wurde (wenn die Route selbst keine Station ist) */
        stationId: { type: String, required: false, default: null },
        stationWs: { type: String, required: false, default: null },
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
        return { title: this.embedded && this.fileTitle ? this.fileTitle : this.title };
    },

    data() {
        const wide = (px) => (window.matchMedia ? window.matchMedia(`(min-width: ${px}px)`).matches : true);

        return {
            inWindow: isWorkspaceWindow() || isFileWindow(),
            fileWindow: isFileWindow(),
            sideOpen: wide(1100),
            railCollapsed: !wide(1000),
            railOpen: false,
            userMenuOpen: false,
            bellOpen: false,
            noticeGroupsOpen: {},
            // Letzter Stand der Leiste (Register), damit sie beim Seitenwechsel nicht leer aufblitzt
            nav: workspaces()?.lastNav || {},
            stationNav: workspaces()?.lastStationNav || null,
            // Erst nach der ersten Antwort steht fest, ob die Leiste aus Stationen oder Arbeitsplätzen gebaut wird (7.49)
            navReady: !!workspaces()?.navReady,
            hideEmpty: this.readJson('hideEmpty', false),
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
            if (this.activeStation?.workspace.mode === 'view') {
                return false;
            }

            // 4.14.2 (Volltest 2 A-16): Kommt die Station aus einem angemeldeten Typ (registerStationType), entscheidet dessen `editPrivilege`
            // (`station.canEdit` aus resolveStation), nicht das Recht des Arbeitsplatzes, in dem die Liste hängt. Listen-Stationen bleiben wie bisher.
            const station = this.activeStation?.station;
            if (station?.resolved?.source === 'type') {
                return !!station.canEdit;
            }

            return this.own ? this.registry.canEdit(this.own) : true;
        },

        /** Aktive Station im Stationen-Modus: { workspace, station } oder null. Erst `?station=`, dann Route und Eintrag. */
        activeStation() {
            if (!this.stationNav || this.home) {
                return null;
            }
            const candidates = [];
            this.stationNav.workspaces.forEach((workspace) => workspace.stations.forEach((station) => {
                if (this.stationMatches(station)) {
                    candidates.push({ workspace, station });
                }
            }));
            if (!candidates.length && this.stationId) {
                // Gerahmte Shopware-Seite (4.2): Station aus dem Merker, bevorzugt im gemerkten Arbeitsplatz
                this.stationNav.workspaces.forEach((workspace) => workspace.stations.forEach((station) => {
                    if (station.id === this.stationId) {
                        candidates.push({ workspace, station });
                    }
                }));
                const wsId = this.stationWs;

                return candidates.find((candidate) => candidate.workspace.id === wsId) || candidates[0] || null;
            }
            if (!candidates.length) {
                return null;
            }
            const query = this.$route?.query || {};
            const byId = candidates.filter((candidate) => candidate.station.id === query.station);
            const list = byId.length ? byId : candidates;
            const wsId = query.ws || this.readSession('ws');

            return list.find((candidate) => candidate.workspace.id === wsId) || list[0];
        },

        /** Leiste als Gruppen von Blöcken (3.0: Plugin-Arbeitsplätze mit Einträgen; 4.0: Ordo-Arbeitsplätze mit Stationen). */
        rail() {
            if (this.stationNav) {
                return this.stationRail();
            }
            // Quelle für Stationen angemeldet, Antwort noch nicht da: Platzhalter, nie erst die alte Gliederung
            if (!this.navReady && this.registry?.navSource?.()) {
                return { home: null, groups: [], loading: true };
            }

            return {
                home: null,
                groups: this.groups.map((group) => ({ ...group, items: group.items.map((workspace) => this.workspaceBlock(workspace)) })),
            };
        },

        readOnly() {
            return !this.canEdit;
        },

        /**
         * Überschrift (4.6, Befund Welle 5 b): Kommt man über eine Ordo-Station herein, steht dort der Name der Station aus der Leiste,
         * nicht der Name des Plugin-Bereichs (`heading`), damit Leiste, Pfad und Überschrift dasselbe Wort zeigen.
         */
        headingText() {
            const station = this.activeStation?.station;
            if (station && !this.embedded) {
                return station.label || station.name || this.heading;
            }

            return this.heading;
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
            if (this.home) {
                const workspace = this.homeWorkspace ? this.stationNav?.workspaces.find((item) => item.id === this.homeWorkspace) : null;
                parts.push({ text: this.$tc('ldd-design.workspace.home'), back: workspace ? () => this.openHome() : null });
                if (workspace) {
                    parts.push({ text: workspace.name });
                }

                return parts;
            }
            if (this.activeStation) {
                const { workspace, station } = this.activeStation;
                const hasFile = this.fileTitle !== null;
                parts.push({ text: workspace.name, back: () => this.openStationWorkspace(workspace) });
                const backToStation = this.embedded ? () => this.openStation(workspace, station) : () => this.$emit('close-file');
                parts.push({ text: station.label, back: hasFile ? backToStation : null });
                if (hasFile) {
                    parts.push({ text: this.fileTitle });
                }

                return parts;
            }
            const entryText = this.activeEntry?.label || this.areas.find((area) => area.name === this.active)?.label || null;
            const hasFile = this.fileTitle !== null;
            // 4.5: der Rahmentitel (z. B. „Versand-Arbeitsplatz“) steht nicht mehr vor dem Eintrag; er bleibt nur,
            // wenn sonst nichts zu zeigen ist (Startseite des Arbeitsplatzes ohne Eintrag und ohne Akte).
            const showEntry = this.active && entryText;
            if (!showEntry && !hasFile) {
                parts.push({ text: this.title, back: null });
            }
            if (showEntry) {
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
        if (this.own) {
            this.registry.remember(this.route);
        }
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
            const registry = this.registry;
            // Stationen gleich mitholen (zwischengespeichert, loadStationNav nutzt dieselbe Abfrage)
            registry?.loadStations?.();
            let nav = null;
            registry?.loadNav()
                .then((result) => {
                    nav = result;

                    return typeof registry.loadStationNav === 'function' ? registry.loadStationNav(result) : null;
                })
                .catch(() => null)
                .then((stationNav) => {
                    // Zusammen setzen, damit die Leiste nicht zwischen zwei Gliederungen springt
                    if (nav) {
                        this.nav = nav;
                        registry.lastNav = nav;
                    }
                    this.stationNav = stationNav || null;
                    registry.lastStationNav = this.stationNav;
                    this.navReady = true;
                    registry.navReady = true;
                    this.$emit('nav', this.stationNav);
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

        // Block (Arbeitsplatz) auf-/zugeklappt: eigene Wahl des Benutzers (je Benutzer im Browser gemerkt), sonst nur der aktive offen.
        // Schmale Symbolleiste: nur der aktive zeigt seine Einträge.
        blockOpen(block) {
            if (this.railCollapsed) {
                return block.active;
            }

            return this.groupState[block.stateKey] ?? block.active;
        },

        toggleBlock(block) {
            this.setBlockOpen(block.stateKey, !this.blockOpen(block));
        },

        /**
         * Lange Gruppen einklappen (4.9, AD-4): hat ein Arbeitsplatz ab 6 Stationen (`collapseQuiet`), stehen die ohne Arbeit
         * (Zahl 0, keine Zahl oder graue Info-Zahl) unter „+N ohne Arbeit“; die aktive Station bleibt immer sichtbar.
         * Zustand je Benutzer gemerkt (wie die Gruppen).
         */
        quietEntries(block) {
            if (!block.collapseQuiet || this.railCollapsed || block.entries.length < 6) {
                return [];
            }
            const quiet = block.entries.filter((entry) => !entry.active && (entry.info || !Number(entry.count || 0)));

            return quiet.length >= 2 ? quiet : [];
        },

        quietOpen(block) {
            return !!this.groupState[`quiet.${block.stateKey}`];
        },

        toggleQuiet(block) {
            this.setBlockOpen(`quiet.${block.stateKey}`, !this.quietOpen(block));
        },

        visibleEntries(block) {
            const quiet = this.quietEntries(block);
            if (!quiet.length || this.quietOpen(block)) {
                return block.entries;
            }

            return block.entries.filter((entry) => !quiet.includes(entry));
        },

        setBlockOpen(stateKey, open) {
            this.groupState = { ...this.groupState, [stateKey]: open };
            this.writeJson('groups', this.groupState);
        },

        setWorkspaceOpen(route, open) {
            this.setBlockOpen(`ws.${route}`, open);
        },

        setupOpen(block) {
            return this.setupState[block.key] ?? block.setupEntries.some((entry) => entry.active);
        },

        toggleSetup(block) {
            this.setupState = { ...this.setupState, [block.key]: !this.setupOpen(block) };
        },

        /** Block eines Plugin-Arbeitsplatzes (3.0). */
        workspaceBlock(workspace) {
            const self = workspace.route === this.route;
            const entry = (item) => ({
                ...item,
                key: item.name,
                active: this.isActive(workspace, item),
                open: () => this.openEntry(workspace, item),
            });

            return {
                key: workspace.route,
                stateKey: `ws.${workspace.route}`,
                title: this.$tc(workspace.title),
                icon: workspace.icon,
                count: this.total(workspace),
                warn: !!this.nav[workspace.route]?.warn,
                active: self,
                current: self && !this.active,
                entries: this.entriesOf(workspace, false).map(entry),
                setupEntries: this.entriesOf(workspace, true).map(entry),
                open: () => this.openWorkspace(workspace),
            };
        },

        /** Leiste im Stationen-Modus (4.0). */
        stationRail() {
            const active = this.activeStation;
            const block = (workspace) => {
                const isActive = active?.workspace.id === workspace.id || (this.home && this.homeWorkspace === workspace.id);
                const stations = workspace.stations.filter((station) => this.stationVisible(station, active));

                return {
                    key: `ordo:${workspace.id}`,
                    stateKey: `ws.ordo:${workspace.id}`,
                    title: workspace.name,
                    icon: workspace.icon || 'regular-users',
                    count: workspace.count,
                    warn: workspace.warn,
                    active: isActive,
                    current: this.home && this.homeWorkspace === workspace.id,
                    entries: stations.map((station) => ({
                        key: station.id,
                        label: station.label,
                        icon: station.icon,
                        count: station.count,
                        info: !!station.info,
                        unknown: !!station.unknown,
                        warn: station.warn,
                        active: active?.workspace.id === workspace.id && active.station.id === station.id,
                        open: () => this.openStation(workspace, station),
                    })),
                    setupEntries: [],
                    collapseQuiet: true,
                    open: () => this.openStationWorkspace(workspace),
                };
            };
            const mine = this.stationNav.workspaces.filter((workspace) => workspace.mode !== 'view');
            const others = this.stationNav.workspaces.filter((workspace) => workspace.mode === 'view');
            const groups = [];
            if (mine.length) {
                groups.push({ key: 'mine', title: this.$tc('ldd-design.workspace.mine'), items: mine.map(block), view: false, open: true });
            }
            if (others.length) {
                groups.push({ key: 'others', title: this.$tc('ldd-design.workspace.others'), items: others.map(block), view: true, open: false });
            }
            // Einrichtung (4.19, 7.48): eine Gruppe mit allen Plugins, je Plugin ein Eintrag; Unter-Einträge (`setup: true`) nur, wenn sie
            // woanders hinführen als der Eintrag selbst (nichts steht zweimal)
            const item = (workspace, entry) => ({
                ...entry,
                label: entry.label && /^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(entry.label) ? this.$tc(entry.label) : entry.label,
                key: entry.name,
                active: this.isActive(workspace, entry),
                open: () => this.openEntry(workspace, entry),
            });
            const setupItems = (this.registry?.setupPages?.() || []).map((page) => {
                const list = this.stationNav.setup
                    .filter((group) => group.workspace.plugin === page.plugin)
                    .flatMap((group) => group.entries.filter((entry) => entry.to?.name !== page.route).map((entry) => item(group.workspace, entry)));
                const self = this.registry.inSetup(page.plugin, this.$route?.name);

                return {
                    key: `setup:${page.plugin}`,
                    stateKey: `setup.${page.plugin}`,
                    title: this.$tc(page.label),
                    icon: page.icon || 'regular-cog',
                    count: null,
                    warn: false,
                    active: self || list.some((entry) => entry.active),
                    current: self && !list.some((entry) => entry.active),
                    entries: list,
                    setupEntries: [],
                    open: () => this.go({ name: page.route }),
                };
            });
            if (setupItems.length) {
                groups.push({ key: 'setup', title: this.$tc('ldd-design.workspace.setup'), items: setupItems, view: false, open: setupItems.some((entry) => entry.active) });
            }

            const source = this.registry?.navSource?.();

            // 4.16: „Mein Tag“ steht immer oben, auch bei nur einem Arbeitsplatz (dessen Kopf führt zur Stationen-Übersicht)
            return { home: source?.homeRoute ? { title: this.$tc('ldd-design.workspace.home'), active: this.home && !this.homeWorkspace } : null, groups };
        },

        /** Passt die Station zur offenen Seite? Liste: Arbeitsplatz und Eintrag; eigener Typ: Routenname (und area, falls gesetzt). */
        stationMatches(station) {
            const resolved = station.resolved;
            if (!resolved) {
                return false;
            }
            if (resolved.source === 'list') {
                return resolved.workspace.route === this.route && resolved.entryName === this.active;
            }
            const to = station.to || {};
            const routeName = this.$route?.name;
            if (to.name !== routeName && to.name !== this.route) {
                return false;
            }
            // Alle Parameter des Ziels müssen passen (z. B. Opus params.stationId, auch in der Akte); area auch über `active`
            const params = this.$route?.params || {};

            return Object.entries(to.params || {}).every(([key, value]) => (
                String(params[key] ?? '') === String(value) || (key === 'area' && value === this.active)
            ));
        },

        /** Leere Station ausblenden (Zähler 0): in Ordo festgelegt (hideWhenEmpty) oder eigene Wahl; die aktive bleibt sichtbar. */
        stationVisible(station, active) {
            if (Number(station.count) !== 0 || station.count === null || station.count === undefined) {
                return true;
            }
            if (active && active.station.id === station.id) {
                return true;
            }

            return !(station.hideWhenEmpty || this.hideEmpty);
        },

        toggleHideEmpty() {
            this.hideEmpty = !this.hideEmpty;
            this.writeJson('hideEmpty', this.hideEmpty);
        },

        openHome() {
            const source = this.registry?.navSource?.();
            if (source?.homeRoute) {
                this.go({ name: source.homeRoute });
            }
        },

        openStationWorkspace(workspace) {
            this.setBlockOpen(`ws.ordo:${workspace.id}`, true);
            this.writeSession('ws', workspace.id);
            const source = this.registry?.navSource?.();
            if (source?.homeRoute) {
                this.go({ name: source.homeRoute, params: { workspaceId: workspace.id } });
            } else if (workspace.stations[0]) {
                this.go(workspace.stations[0].to);
            }
        },

        openStation(workspace, station) {
            this.writeSession('ws', workspace.id);
            this.go(station.to);
        },

        go(to) {
            this.railOpen = false;
            this.$router.push(to);
        },

        readSession(name) {
            try {
                return window.sessionStorage.getItem(this.storageKey(name));
            } catch {
                return null;
            }
        },

        writeSession(name, value) {
            try {
                window.sessionStorage.setItem(this.storageKey(name), value);
            } catch {
                // ohne Speicher gilt die Wahl der Adresse (?ws=)
            }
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
            if (this.embedded || this.fileTitle !== null) {
                // Akte (gerahmte Seite oder eigene Akte des Plugins): schlankes Akten-Fenster, ein Fenster für alle Akten
                openFileWindow({ name: this.$route.name, params: this.$route.params, query: this.$route.query });

                return;
            }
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
