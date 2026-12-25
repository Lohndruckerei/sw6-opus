/**
 * Rechte von Opus (docs/contract/admin-api.yaml). Rollen (z. B. „Produktion Laminieren“, „Produktionsleitung“) werden in
 * Einstellungen → Benutzer & Rechte → Rollen aus diesen Rechten zusammengestellt. Die Admin-API prüft die Schlüssel
 * ld_opus.* selbst; Entity-Rechte kommen dazu, sobald das Datenmodell der Produktion in main ist.
 *
 * viewer  Stationen, Listen, Akten lesen
 * worker  Schritte starten und fertig melden, Problem melden/freigeben, Laufzettel (0.3)
 * planner Schritte hinzufügen, überspringen, umordnen (0.3)
 * route   Produktionsweg anpassen, mit der Stufe der eigenen Stationen (0.31)
 * route_all Produktionsweg jedes Auftrags anpassen, ohne eigene Station (0.31)
 * setup_view Einrichtung ansehen, ohne Arbeitsaufträge (0.30)
 * metrics Kennzahlen sehen (0.5), alle Stationen
 * admin   Stationen und Routing-Regeln pflegen (0.2)
 */
const DESIGN_CHOICE = ['user_config:read', 'user_config:create', 'user_config:update'];

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: null,
    key: 'ld_opus',
    roles: {
        viewer: { privileges: DESIGN_CHOICE, dependencies: [] },
    },
});

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'additional_permissions',
    parent: null,
    key: 'ld_opus',
    roles: {
        // document:read: Laufzettel und Auftragsblatt über Shopwares Dokument-Route herunterladen (Vertrag 0.3)
        worker: { privileges: ['document:read'], dependencies: ['ld_opus.viewer'] },
        planner: { privileges: [], dependencies: ['ld_opus.viewer', 'ld_opus.worker'] },
        // 0.31: Produktionsweg; was genau geht, sagt die Stufe der Station (README 0.31 §3)
        route: { privileges: [], dependencies: ['ld_opus.viewer'] },
        route_all: { privileges: [], dependencies: ['ld_opus.viewer'] },
        // Einrichtung ansehen (F3, Ordo-Vertrag 1.46, 5.29.2): nur lesen; Ordo vergibt es an jede Rolle mit Arbeitsplatz
        setup_view: { privileges: DESIGN_CHOICE, dependencies: [] },
        admin: { privileges: [], dependencies: ['ld_opus.viewer', 'ld_opus.setup_view'] },
        metrics: { privileges: [], dependencies: ['ld_opus.viewer'] },
    },
});
