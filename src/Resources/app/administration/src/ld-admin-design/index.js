/* GENERIERT aus ld-admin-design 1.2.3 (5fea9d2) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Lohndruckerei Admin-Design (A · Hafen, B · Druckbogen, C · Kompass) für LdOpus.
 *
 * - Standard für alle: Plugin-Konfiguration `LdOpus.config.adminDesign` (a|b|c)
 * - Eigene Wahl je Benutzer: user_config `ld-opus.admin-design` (Schalter „Design“)
 *
 * Komponenten nutzen das Mixin `lu-design` (`luDesign`, `luDesignClass`) und setzen
 * `luDesignClass` an ihr Wurzelelement. Bausteine: lu-design-switch, lu-status,
 * lu-chip, lu-transport-chip, lu-tabs, lu-info-card, lu-workspace-frame (mit workspace.js);
 * Klassen siehe design.scss und DESIGN.md.
 */
import './design.scss';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import { DESIGNS, DEFAULT_DESIGN } from './constants';
import registerMarker from './marker';

const STORE_ID = 'luDesign';
const USER_CONFIG_KEY = 'ld-opus.admin-design';
const SYSTEM_CONFIG_DOMAIN = 'LdOpus.config';
const SYSTEM_CONFIG_KEY = 'LdOpus.config.adminDesign';

const normalize = (value) => (DESIGNS.includes(value) ? value : null);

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

Shopware.Store.register({
    id: STORE_ID,

    state: () => ({
        design: DEFAULT_DESIGN,
        defaultDesign: DEFAULT_DESIGN,
        userDesign: null,
        userConfigId: null,
        loading: null,
    }),

    actions: {
        ensureLoaded() {
            if (!this.loading) {
                this.loading = this.load();
            }

            return this.loading;
        },

        async load() {
            // Ohne Leserecht auf die Systemkonfiguration gilt der eingebaute Standard. Vorher prüfen,
            // sonst meldet Shopware jede Abfrage als „Fehlende Berechtigungen“ (je Plugin einmal).
            if (Shopware.Service('acl')?.can('system_config:read')) {
                try {
                    const values = await Shopware.Service('systemConfigApiService').getValues(SYSTEM_CONFIG_DOMAIN);
                    this.defaultDesign = normalize(values?.[SYSTEM_CONFIG_KEY]) ?? DEFAULT_DESIGN;
                } catch {
                    this.defaultDesign = DEFAULT_DESIGN;
                }
            } else {
                this.defaultDesign = DEFAULT_DESIGN;
            }

            // Eigene Wahl nur mit Leserecht auf user_config (Arbeitsplatz-Rollen haben es oft nicht);
            // sonst meldet Shopware „Fehlende Berechtigungen: user_config:read“.
            if (Shopware.Service('acl')?.can('user_config:read')) {
                try {
                    const userConfig = await this.findUserConfig();
                    this.userConfigId = userConfig?.id ?? null;
                    this.userDesign = normalize(userConfig?.value?.design);
                } catch {
                    this.userDesign = null;
                }
            } else {
                this.userDesign = null;
            }

            this.design = this.userDesign ?? this.defaultDesign;
        },

        async findUserConfig() {
            const userId = Shopware.Store.get('session').currentUser?.id;
            if (!userId) {
                return null;
            }

            const { Criteria } = Shopware.Data;
            const criteria = new Criteria(1, 1);
            criteria.addFilter(Criteria.equals('key', USER_CONFIG_KEY));
            criteria.addFilter(Criteria.equals('userId', userId));

            const result = await this.repository().search(criteria, Shopware.Context.api);

            return result.first();
        },

        /**
         * Speichert die Wahl für den aktuellen Benutzer. `null` = zurück zum Standard.
         */
        async setDesign(design) {
            const value = normalize(design);
            this.userDesign = value;
            this.design = value ?? this.defaultDesign;

            const userId = Shopware.Store.get('session').currentUser?.id;
            const acl = Shopware.Service('acl');
            // Ohne Speicherrecht gilt die Wahl nur für die Sitzung (DESIGN.md 7.1).
            const mayStore = acl?.can('user_config:read')
                && acl.can(this.userConfigId ? 'user_config:update' : 'user_config:create');
            if (!userId || !mayStore) {
                return;
            }

            const repository = this.repository();
            let entity = this.userConfigId ? await repository.get(this.userConfigId, Shopware.Context.api) : null;
            if (!entity) {
                entity = repository.create(Shopware.Context.api);
                entity.key = USER_CONFIG_KEY;
                entity.userId = userId;
            }
            entity.value = { design: value };

            await repository.save(entity, Shopware.Context.api);
            this.userConfigId = entity.id;
        },

        repository() {
            return Shopware.Service('repositoryFactory').create('user_config');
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

    created() {
        Shopware.Store.get(STORE_ID).ensureLoaded();
    },
});

Shopware.Component.register('lu-design-switch', () => import('./component/design-switch'));
Shopware.Component.register('lu-status', () => import('./component/status'));
Shopware.Component.register('lu-chip', () => import('./component/chip'));
Shopware.Component.register('lu-transport-chip', () => import('./component/transport-chip'));
Shopware.Component.register('lu-tabs', () => import('./component/tabs'));
Shopware.Component.register('lu-info-card', () => import('./component/info-card'));
// Vollbild-Arbeitsplatz (DESIGN.md 7.12); Routen und Guard: import { registerWorkspace, workspaceRoutes } from './ld-admin-design/workspace'
Shopware.Component.register('lu-workspace-frame', () => import('./component/workspace-frame'));
