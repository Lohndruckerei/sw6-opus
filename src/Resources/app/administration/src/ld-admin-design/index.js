/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Lohndruckerei Admin-Design 4.22.1 (Richtung B · Druckbogen) für LdOpus.
 *
 * Gemeinsames Präfix `ldd-` für alle Plugins: Der erste geladene Stand richtet Stile, Snippets, Mixins und Bausteine
 * einmal für alle ein (window.ldAdminDesign, Versionsprüfung); jedes Plugin bringt trotzdem seine Kopie mit und
 * läuft allein. Eigene Klassen des Plugins behalten ihr Präfix `lu-`.
 * Seiten mit metaInfo nutzen das Mixin `ldd-page-title`, Komponenten das Mixin `ldd-design` und setzen
 * `lddDesignClass` an ihr Wurzelelement (mit einer eigenen Klasse `lu-…` daneben, dadurch erkennt der Marker das Plugin).
 * Bausteine: ldd-design-switch (nur „Markieren“), ldd-status, ldd-chip, ldd-transport-chip, ldd-tabs, ldd-info-card,
 * ldd-tile-board, ldd-picker, ldd-workplace-jump, ldd-workspace-frame (mit workspace.js), ab 4.0 ldd-workspace-home und
 * ldd-station-actions, ldd-order-path (Stationen: registerStationType, registerStationNav, workspaceHomeRoutes); ab 4.2 ldd-page-frame
 * (Shopware-Seite im Rahmen, registerFramedPage), ldd-contact (Mail/Anrufen) und Kacheln (registerHomeTile); ab 4.3 ldd-token-editor; ab 4.4
 * ldd-reason-modal, ldd-timeline, ldd-page, ldd-detail-page, ldd-entity-list, ldd-station-bar, ldd-section(s) und die Helfer format.js und api.js; ab 4.5 sandbox-band.js (registerSandboxBand: ein gelbes Band je Seite);
 * ab 4.20 ldd-move, ldd-move-note (move.js: onMoved), ldd-route, ldd-choice-list (DESIGN.md 7.51/7.52);
 * ab 4.15 ldd-empty-state, ldd-view-note, Hinweis „Neue Version“ nach Neubau (DESIGN.md 7.45–7.49); ab 4.14 mainmenu.js (mainMenuEntry: ein Hauptpunkt „Lohndruckerei“, einmal von der Vorlage registriert); ab 4.12 ldd-work-card/ldd-work-list (Karten je Eintrag, Kartenliste); ab 4.11 ldd-date-field (Datumsfeld mit deutschem Kalender); ab 4.10 ldd-next-step (ein Weiter-Knopf je Station); ab 4.9 ldd-station-head und die Leiste ohne Rauschen (info-Zahlen, ruhige Stationen eingeklappt); ab 4.8 orders.js (registerOrderOpener, orderTarget) und ldd-shopware-order-button; ab 4.7 ldd-urgency-chip und urgency.js (Dringlichkeit, Ampel im Kopf); ab 4.6 ldd-workspace-clock (Kopf: Datum, KW, Uhrzeit, Datenschluss, Kalender; clock.js) und die Widget-Bausteine ldd-widget,
 * ldd-widget-grid, ldd-widget-catalog, ldd-widget-settings (widget.js);
 * Klassen siehe design.scss und DESIGN.md.
 */
import designCss from './design.scss?inline';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import registerMarker from './marker';
import { installNotifyOnce } from './api';

const VERSION = '4.25.10';

// Plugin-Markierung (Testmodus, Alt+Umschalt+M) – gemeinsam für alle Lohndruckerei-Plugins, jedes Plugin meldet sich an.
registerMarker();

// 4.4 (Korrektur AD3): dieselbe Meldung (Art, Titel, Text) innerhalb von 4 s nur einmal einblenden, einmal für alle Plugins (api.js).
installNotifyOnce();

// Shopwares Hauptmenü fragt den Shop-Namen (core.basicInformation) ab; ohne system_config:read antwortet die API
// mit 403, und Shopware zeigt „Fehlende Berechtigungen“ – z. B. für Arbeitsplatz-Benutzer nach dem Login.
// Ohne das Recht gleich Shopwares eigenen Rückfallwert nehmen (DESIGN.md 7.12). Nur einmal für alle Plugins.
if (!window.ldAdminShopNameFix) {
    window.ldAdminShopNameFix = true;
    Shopware.Component.override('sw-admin-menu', {
        methods: {
            loadShopName() {
                if (!Shopware.Service('acl')?.can('system_config:read')) {
                    this.shopName = 'Shopware';

                    return;
                }

                this.$super('loadShopName');
            },
        },
    });
}

// Shopware-Seiten im Arbeitsplatz-Rahmen (4.2, DESIGN.md 7.22): Ist die Route mit registerFramedPage angemeldet und gilt für den
// Benutzer der Rahmen (window.ldAdminWorkspaces.frameFor), entfällt das Shopware-Hauptmenü und die Seite steht in ldd-page-frame
// (Leiste, Pfad, Glocke). Nur einmal für alle Plugins; ohne Anmeldung ändert sich nichts.
if (!window.ldAdminFrameShell) {
    window.ldAdminFrameShell = true;
    Shopware.Component.override('sw-desktop', {
        template: `
{% block sw_desktop_sidebar %}
<sw-admin-menu v-if="!noNavigation && !lddFrame" />
{% endblock %}

{% block sw_desktop_content_view %}
<ldd-page-frame v-if="lddFrame" :key="lddFrame.route" :page="lddFrame">
    <sw-error-boundary>
        <router-view />
    </sw-error-boundary>
</ldd-page-frame>
<template v-else>
    {% parent %}
</template>
{% endblock %}`,

        data() {
            return { lddFrame: null, lddFrameOff: [] };
        },

        computed: {
            desktopClasses() {
                return {
                    ...this.$super('desktopClasses'),
                    'sw-desktop--no-nav': this.noNavigation || !!this.lddFrame,
                    'ldd-desktop--framed': !!this.lddFrame,
                };
            },
        },

        watch: {
            $route() {
                this.lddUpdateFrame();
            },
        },

        created() {
            this.lddUpdateFrame();
            const registry = window.ldAdminWorkspaces;
            if (registry?.onFrameChange) {
                this.lddFrameOff.push(registry.onFrameChange(() => this.lddUpdateFrame()));
            }
            // Rechte kommen nach der Anmeldung: Arbeitsplatz-Benutzer erst dann erkennbar
            this.lddFrameOff.push(Shopware.Store.get('session').$subscribe(() => this.lddUpdateFrame()));
        },

        beforeUnmount() {
            this.lddFrameOff.forEach((off) => typeof off === 'function' && off());
        },

        methods: {
            lddUpdateFrame() {
                const page = window.ldAdminWorkspaces?.frameFor?.(this.$route) || null;
                if (page !== this.lddFrame) {
                    this.lddFrame = page;
                }
            },
        },
    });
}

// Alles Gemeinsame nur einmal, und zwar von der **höchsten** Version (seit 3.0.1): Wer zuerst lädt, richtet es ein; bringt ein später
// geladenes Plugin eine höhere Version mit, ersetzt es Stile, Snippets und Bausteine. Eine niedrigere oder gleiche Version meldet nur
// eine Warnung (Plugin nicht neu gebaut: alle Plugins gemeinsam synchronisieren und bauen).
const versionParts = (version) => String(version).split('.').map((part) => parseInt(part, 10) || 0);
const isNewer = (a, b) => {
    const x = versionParts(a);
    const y = versionParts(b);
    for (let i = 0; i < Math.max(x.length, y.length); i += 1) {
        if ((x[i] || 0) !== (y[i] || 0)) {
            return (x[i] || 0) > (y[i] || 0);
        }
    }

    return false;
};
const loaded = window.ldAdminDesign;
const replace = !!loaded && isNewer(VERSION, loaded.version);

if (loaded && !replace) {
    if (loaded.version !== VERSION) {
        console.warn(`ld-admin-design: Stand ${loaded.version} (${loaded.plugin}) ist geladen, `
            + `LdOpus bringt ${VERSION} mit. Alle Plugins gemeinsam neu bauen.`);
    }
} else {
    if (replace) {
        // Höhere Version später geladen: alte Stile und Bausteine entfernen (Shopware ignoriert sonst doppelte Namen).
        const registry = Shopware.Component.getComponentRegistry?.();
        ['ldd-design-switch', 'ldd-status', 'ldd-chip', 'ldd-transport-chip', 'ldd-tabs', 'ldd-info-card', 'ldd-tile-board',
            'ldd-picker', 'ldd-workplace-jump', 'ldd-workspace-frame', 'ldd-workspace-home', 'ldd-station-actions', 'ldd-order-path', 'ldd-help-hint',
            'ldd-page-frame', 'ldd-contact', 'ldd-token-editor', 'ldd-reason-modal', 'ldd-timeline', 'ldd-page', 'ldd-detail-page',
            'ldd-entity-list', 'ldd-station-bar', 'ldd-section', 'ldd-sections', 'ldd-workspace-clock', 'ldd-urgency-chip', 'ldd-shopware-order-button', 'ldd-station-head', 'ldd-next-step', 'ldd-work-card', 'ldd-work-card-actions', 'ldd-work-list', 'ldd-date-field', 'ldd-empty-state', 'ldd-view-note', 'ldd-widget', 'ldd-widget-grid',
            'ldd-widget-catalog', 'ldd-widget-settings', 'ldd-move', 'ldd-position-tools', 'ldd-move-note', 'ldd-route', 'ldd-choice-list'].forEach((name) => registry?.delete(name));
        document.getElementById('ld-admin-design-styles')?.remove();
        console.info(`ld-admin-design: ${loaded.version} (${loaded.plugin}) ersetzt durch ${VERSION} (LdOpus).`);
    }
    window.ldAdminDesign = { version: VERSION, plugin: 'LdOpus' };

    const style = document.createElement('style');
    style.id = 'ld-admin-design-styles';
    style.dataset.version = VERSION;
    style.textContent = designCss;
    document.head.appendChild(style);

    Shopware.Locale.extend('de-DE', deDE);
    Shopware.Locale.extend('en-GB', enGB);

    // Hinweis nach einem Neubau (4.15, DESIGN.md 7.49, Volltest 2 A-26): Lädt ein Modul nicht mehr (404 auf eine alte Datei), steht oben ein Balken
    // „Neue Version – bitte Seite neu laden“, statt dass die Seite still leer bleibt. Nur einmal für alle Plugins.
    if (!window.ldAdminReloadHint) {
        window.ldAdminReloadHint = true;
        const showReloadHint = () => {
            if (document.getElementById('ldd-reload-hint')) {
                return;
            }
            const bar = document.createElement('div');
            bar.id = 'ldd-reload-hint';
            // Hängt an <body>: `ldd-design` bringt die Farb-Tokens mit (4.25.6, sonst durchsichtig)
            bar.className = 'ldd-design ldd-reload-hint';
            bar.setAttribute('role', 'alert');
            const text = document.createElement('span');
            bar.append(text);
            const button = document.createElement('button');
            button.type = 'button';
            button.addEventListener('click', () => window.location.reload());
            bar.append(button);
            document.body.prepend(bar);
            const $tc = (key) => Shopware.Application.view?.i18n?.global?.tc?.(key) || '';
            text.textContent = $tc('ldd-design.reload.text') || 'Es gibt eine neue Version. Bitte lade die Seite neu.';
            button.textContent = $tc('ldd-design.reload.button') || 'Seite neu laden';
        };
        const isModuleError = (reason) => /dynamically imported module|Importing a module script failed|Unable to preload/i.test(String(reason?.message || reason || ''));
        // Ein nicht auflösbarer Modulname („Failed to resolve module specifier 'date-fns/locale/de'“ aus Shopwares Datumsfeld) ist kein
        // veralteter Stand: Neuladen hilft nicht, also kein Hinweis (4.25.6). Fehlende Dateien melden wir weiter.
        window.addEventListener('vite:preloadError', (event) => {
            if (!/module specifier/i.test(String(event.payload?.message || event.payload || ''))) {
                showReloadHint();
            }
        });
        window.addEventListener('unhandledrejection', (event) => {
            if (isModuleError(event.reason)) {
                showReloadHint();
            }
        });
    }

    // Hauptpunkt „Lohndruckerei“ (4.14, DESIGN.md 7.44): Elternpunkt `ld-main` und „Arbeitsplatz“ genau einmal für alle Plugins;
    // Plugins hängen sich mit mainMenuEntry() ein. Bleibt ein Plugin allein, erscheint der Punkt trotzdem.
    if (!window.ldAdminMainMenu) {
        window.ldAdminMainMenu = true;
        Shopware.Component.register('ldd-main-redirect', {
            template: '<div class="ldd-main-redirect"></div>',
            created() {
                const home = window.ldAdminWorkspaces?.home?.();
                this.$router.replace(home?.route ? { name: home.route } : { name: 'sw.dashboard.index' });
            },
        });
        // type 'core': Shopware verwirft bei 'plugin' Navigationseinträge der ersten Ebene (module.factory) und addiert 1000 auf die Position
        Shopware.Module.register('ld-main', {
            type: 'core',
            name: 'ld-main',
            title: 'ldd-design.mainMenu.title',
            color: '#1f3a5f',
            icon: 'regular-briefcase',
            routes: {
                workspace: {
                    component: 'ldd-main-redirect',
                    path: '/ld/arbeitsplatz',
                    coreRoute: true,
                },
            },
            navigation: [
                { id: 'ld-main', label: 'ldd-design.mainMenu.title', color: '#1f3a5f', icon: 'regular-briefcase', position: 15 },
                {
                    id: 'ld-main-workspace',
                    parent: 'ld-main',
                    label: 'ldd-design.mainMenu.workspace',
                    path: 'ld.main.workspace',
                    color: '#1f3a5f',
                    position: 1,
                },
            ],
        });
    }

    if (!replace) {
    Shopware.Mixin.register('ldd-design', {
        computed: {
            lddDesignClass() {
                return ['ldd-design'];
            },
        },
    });

    // Tab-Titel zurücksetzen (DESIGN.md 7.12): Shopwares metaInfo() setzt nur document.title und stellt beim Verlassen
    // nichts zurück; Seiten ohne eigenes metaInfo behielten sonst den alten Titel (z. B. „Datenprüfung“). Das Mixin merkt
    // sich den Titel vor der Seite und setzt ihn beim Verlassen zurück, sofern er noch der eigene ist. Für jede Seite mit
    // metaInfo: mixins: [Shopware.Mixin.getByName('ldd-page-title')]. ldd-workspace-frame nutzt es schon.
    const previousTitles = new WeakMap();
    Shopware.Mixin.register('ldd-page-title', {
        beforeCreate() {
            previousTitles.set(this, document.title);
        },

        beforeUnmount() {
            const own = typeof this.$options.metaInfo === 'function' ? this.$options.metaInfo.call(this)?.title : null;
            if (own && document.title === own && previousTitles.has(this)) {
                document.title = previousTitles.get(this);
            }
            previousTitles.delete(this);
        },
    });
    }

    Shopware.Component.register('ldd-design-switch', () => import('./component/design-switch'));
    Shopware.Component.register('ldd-status', () => import('./component/status'));
    Shopware.Component.register('ldd-chip', () => import('./component/chip'));
    Shopware.Component.register('ldd-transport-chip', () => import('./component/transport-chip'));
    Shopware.Component.register('ldd-tabs', () => import('./component/tabs'));
    Shopware.Component.register('ldd-info-card', () => import('./component/info-card'));
    // 4.15 (Volltest 2): leerer Zustand und Hinweiszeile „Ansehen ohne Recht“ (DESIGN.md 7.46/7.47)
    Shopware.Component.register('ldd-empty-state', () => import('./component/empty-state'));
    Shopware.Component.register('ldd-view-note', () => import('./component/view-note'));
    Shopware.Component.register('ldd-tile-board', () => import('./component/tile-board'));
    Shopware.Component.register('ldd-picker', () => import('./component/picker'));
    Shopware.Component.register('ldd-workplace-jump', () => import('./component/workplace-jump'));
    // Vollbild-Arbeitsplatz (DESIGN.md 7.12); Routen und Guard: import { registerWorkspace, workspaceRoutes } from './ld-admin-design/workspace'
    Shopware.Component.register('ldd-workspace-frame', () => import('./component/workspace-frame'));
    // Stationen (4.0, DESIGN.md 7.20): Startseiten (Route über workspaceHomeRoutes, Ordo) und Aktionsleiste (Inhalt ab Stufe 2)
    Shopware.Component.register('ldd-token-editor', () => import('./component/token-editor'));
    Shopware.Component.register('ldd-help-hint', () => import('./component/help-hint'));
    Shopware.Component.register('ldd-workspace-home', () => import('./component/workspace-home'));
    Shopware.Component.register('ldd-station-actions', () => import('./component/station-actions'));
    Shopware.Component.register('ldd-order-path', () => import('./component/order-path'));
    // 4.2: Shopware-Seite im Rahmen (über sw-desktop, DESIGN.md 7.22) und Mail/Anrufen (7.24)
    Shopware.Component.register('ldd-page-frame', () => import('./component/page-frame'));
    Shopware.Component.register('ldd-contact', () => import('./component/contact'));
    // 4.4 (Korrekturen AD2/AD3, DESIGN.md 7.26–7.31): Grund-Dialog, Zeitleiste, Seiten- und Listenrahmen, Stationsleiste, Zusatzinfos
    Shopware.Component.register('ldd-reason-modal', () => import('./component/reason-modal'));
    Shopware.Component.register('ldd-timeline', () => import('./component/timeline'));
    Shopware.Component.register('ldd-page', () => import('./component/page'));
    Shopware.Component.register('ldd-detail-page', () => import('./component/detail-page'));
    Shopware.Component.register('ldd-entity-list', () => import('./component/entity-list'));
    Shopware.Component.register('ldd-station-bar', () => import('./component/station-bar'));
    Shopware.Component.register('ldd-section', () => import('./component/section'));
    Shopware.Component.register('ldd-sections', () => import('./component/sections'));
    // 4.6 (DESIGN.md 7.33, 7.34): Kopf mit Uhrzeit, Datenschluss und Kalender; Widget-Bausteine der Startseite
    Shopware.Component.register('ldd-workspace-clock', () => import('./component/workspace-clock'));
    Shopware.Component.register('ldd-urgency-chip', () => import('./component/urgency-chip'));
    Shopware.Component.register('ldd-shopware-order-button', () => import('./component/shopware-order-button'));
    Shopware.Component.register('ldd-station-head', () => import('./component/station-head'));
    Shopware.Component.register('ldd-next-step', () => import('./component/next-step'));
    Shopware.Component.register('ldd-work-card', () => import('./component/work-card'));
    Shopware.Component.register('ldd-work-card-actions', () => import('./component/work-card-actions'));
    Shopware.Component.register('ldd-work-list', () => import('./component/work-list'));
    Shopware.Component.register('ldd-date-field', () => import('./component/date-field'));
    // 4.20 (Benutzer 25.12., DESIGN.md 7.51/7.52): „Verschieben“, Kennzeichen beim Empfänger, Weg in Schritten
    Shopware.Component.register('ldd-move', () => import('./component/move'));
    Shopware.Component.register('ldd-position-tools', () => import('./component/position-tools'));
    Shopware.Component.register('ldd-move-note', () => import('./component/move-note'));
    Shopware.Component.register('ldd-route', () => import('./component/route'));
    Shopware.Component.register('ldd-choice-list', () => import('./component/choice-list'));
    Shopware.Component.register('ldd-widget', () => import('./component/widget'));
    Shopware.Component.register('ldd-widget-grid', () => import('./component/widget-grid'));
    Shopware.Component.register('ldd-widget-catalog', () => import('./component/widget-catalog'));
    Shopware.Component.register('ldd-widget-settings', () => import('./component/widget-settings'));
}
