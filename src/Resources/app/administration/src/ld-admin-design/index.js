/* GENERIERT aus ld-admin-design 1.4.0 (bc12432) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Lohndruckerei Admin-Design (Richtung B · Druckbogen) für LdOpus.
 *
 * Komponenten nutzen das Mixin `lu-design` (`luDesign`, `luDesignClass`) und setzen
 * `luDesignClass` an ihr Wurzelelement. `luDesign` ist immer 'b'; die Wahl A/B/C über
 * `LdOpus.config.adminDesign` und user_config `ld-opus.admin-design` gibt es nicht mehr.
 * Bausteine: lu-design-switch (nur noch „Markieren“), lu-status, lu-chip, lu-transport-chip,
 * lu-tabs, lu-info-card, lu-tile-board, lu-picker, lu-workspace-frame (mit workspace.js); Klassen siehe design.scss und DESIGN.md.
 */
import './design.scss';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import { DEFAULT_DESIGN } from './constants';
import registerMarker from './marker';

const STORE_ID = 'luDesign';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);

// Plugin-Markierung (Testmodus, Alt+Umschalt+M) – gemeinsam für alle Lohndruckerei-Plugins.
registerMarker();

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

// Feste Richtung B. Der Store bleibt mit gleicher Form, damit Plugins, die ihn lesen oder
// ensureLoaded()/setDesign() aufrufen, unverändert laufen; es wird nichts mehr geladen oder gespeichert.
Shopware.Store.register({
    id: STORE_ID,

    state: () => ({
        design: DEFAULT_DESIGN,
        defaultDesign: DEFAULT_DESIGN,
        userDesign: null,
    }),

    actions: {
        ensureLoaded() {
            return Promise.resolve();
        },

        /** Veraltet: Es gibt nur noch Richtung B. */
        setDesign() {
            return Promise.resolve();
        },
    },
});

Shopware.Mixin.register('lu-design', {
    computed: {
        luDesign() {
            return Shopware.Store.get(STORE_ID).design;
        },

        luDesignClass() {
            return ['lu-design', `lu-design--${this.luDesign}`];
        },
    },
});

Shopware.Component.register('lu-design-switch', () => import('./component/design-switch'));
Shopware.Component.register('lu-status', () => import('./component/status'));
Shopware.Component.register('lu-chip', () => import('./component/chip'));
Shopware.Component.register('lu-transport-chip', () => import('./component/transport-chip'));
Shopware.Component.register('lu-tabs', () => import('./component/tabs'));
Shopware.Component.register('lu-info-card', () => import('./component/info-card'));
Shopware.Component.register('lu-tile-board', () => import('./component/tile-board'));
Shopware.Component.register('lu-picker', () => import('./component/picker'));
// Vollbild-Arbeitsplatz (DESIGN.md 7.12); Routen und Guard: import { registerWorkspace, workspaceRoutes } from './ld-admin-design/workspace'
Shopware.Component.register('lu-workspace-frame', () => import('./component/workspace-frame'));
