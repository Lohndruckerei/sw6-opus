/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Gemeinsamer Hauptpunkt „Lohndruckerei“ im Shopware-Hauptmenü (4.14, DESIGN.md 7.44).
 *
 * Der Elternpunkt `ld-main` und der erste Unterpunkt „Arbeitsplatz“ (Route `ld.main.workspace`, leitet zum Startziel des Benutzers
 * weiter) werden von der Vorlage selbst genau einmal registriert, egal wie viele Plugins geladen sind (index.js). Jedes Plugin hängt
 * nur seinen Einrichtungs-Eintrag ein:
 *
 *   import { mainMenuEntry } from './ld-admin-design/mainmenu';
 *   navigation: [mainMenuEntry({ path: 'ld.ordo.station.setup', privilege: 'ld_ordo.setup', icon: 'regular-clipboard', color: COLOR })],
 *
 * Label vorgegeben: `ld-<plugin>.general.mainMenuItem` des Plugins (kann mit `label` überschrieben werden).
 */
import { registerSetupPage } from './workspace';

export const MAIN_MENU_ID = 'ld-main';

/** Reihenfolge der Unterpunkte nach Stationsreihenfolge (Schlüssel = Plugin-Schlüssel `ld-opus`). */
export const MAIN_MENU_ORDER = {
    'ld-ordo': 10,
    'ld-proba': 20,
    'ld-opus': 30,
    'ld-vectura': 40,
    'ld-lieferlotse': 50,
    'ld-mensura': 60,
    'ld-pecunia': 70,
};

/**
 * Navigationseintrag des Plugins unter „Lohndruckerei“.
 * @param {object} options
 * @param {string} options.path        Routenname der Einrichtung des Plugins
 * @param {string} [options.privilege] Recht je Eintrag, wie bisher
 * @param {string} [options.label]     Snippet-Schlüssel; Vorgabe `ld-opus.general.mainMenuItem`
 * @param {string} [options.icon]
 * @param {string} [options.color]
 * @param {string} [options.id]        Vorgabe `ld-opus-setup`
 * @param {number} [options.position]  Vorgabe nach Stationsreihenfolge (MAIN_MENU_ORDER), sonst 100
 */
export function mainMenuEntry(options) {
    const key = 'ld-opus';

    const entry = {
        id: `${key}-setup`,
        parent: MAIN_MENU_ID,
        label: `${key}.general.mainMenuItem`,
        position: MAIN_MENU_ORDER[key] ?? 100,
        ...options,
    };
    // 4.19 (7.48): dieselbe Seite ist die Einrichtung des Plugins in der Arbeitsplatz-Leiste und bleibt im Rahmen
    registerSetupPage({ plugin: 'LdOpus', route: entry.path, label: entry.label, icon: entry.icon, privilege: entry.privilege });

    return entry;
}
