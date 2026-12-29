/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Plugin-Markierung (Testmodus) – gemeinsam für alle Lohndruckerei-Plugins.
 *
 * Eingeschaltet (Alt+Umschalt+M oder Schalter „Markieren“ neben „Design“) bekommt jeder Bereich eines
 * Plugins einen Rahmen mit Namensschild in der Plugin-Farbe: eigene Seiten, Karten und Erweiterungen in
 * Shopware-Seiten (Wurzelelement mit Präfix-Klasse), Menüpunkte und Reiter (Link enthält den Modulnamen).
 * Felder mit Beschriftung, aber ohne Hilfetext, werden rot gestrichelt; die Legende zählt sie und springt
 * zum nächsten. Gespeichert je Browser (localStorage), Standard aus.
 *
 * Jedes Plugin bringt diese Datei mit; der erste geladene Stand richtet die Markierung ein
 * (window.ldAdminMarker), alle weiteren melden sich nur an. Hier steht nur das Nötigste (Anmeldung, Tastenkürzel,
 * gespeicherte Wahl); Scan, Legende und Stile (marker-ui.js, marker.scss) lädt erst das Einschalten nach.
 * Die Schnittstelle (register, toggle, onChange, active, plugins) bleibt gleich, damit Plugins mit älteren Ständen
 * der Vorlage weiter mitmachen.
 */
import { MARKER_COLORS, MARKER_FALLBACK_COLOR, MARKER_ROUTES } from './constants';

const STORAGE_KEY = 'ld-admin-marker';

function createManager() {
    const plugins = [];
    const listeners = new Set();
    let ui = null;
    let loading = null;

    const read = () => {
        try {
            return window.localStorage.getItem(STORAGE_KEY) === '1';
        } catch {
            return false;
        }
    };

    const write = (value) => {
        try {
            if (value) {
                window.localStorage.setItem(STORAGE_KEY, '1');
            } else {
                window.localStorage.removeItem(STORAGE_KEY);
            }
        } catch {
            // Ohne Speicher gilt die Wahl nur bis zum Neuladen.
        }
    };

    const loadUi = () => {
        loading ??= import('./marker-ui').then((module) => {
            ui = module.default(manager);

            return ui;
        });

        return loading;
    };

    // Nur Administratoren sehen und nutzen die Markierung (Arbeitsplatz-Benutzer nicht). Rechte kommen erst mit dem Benutzer.
    const userReady = () => !!Shopware.Store.get('session')?.currentUser && !!Shopware.Service('acl');
    const isAdmin = () => userReady() && Shopware.Service('acl').isAdmin() === true;

    const manager = {
        version: 3,
        active: false,
        plugins,

        /** true, wenn der angemeldete Benutzer Administrator ist (nur dann gibt es die Markierung). */
        allowed: isAdmin,

        register(plugin) {
            if (!plugins.some((entry) => entry.prefix === plugin.prefix)) {
                plugins.push(plugin);
            }
            if (manager.active && document.body) {
                ui?.scan();
            }
        },

        toggle(force) {
            const value = typeof force === 'boolean' ? force : !manager.active;
            if (value && !isAdmin()) {
                return;
            }
            if (value === manager.active) {
                return;
            }
            manager.active = value;
            write(value);
            listeners.forEach((listener) => listener(value));
            if (value || ui) {
                loadUi().then((loaded) => loaded.apply());
            }
        },

        onChange(listener) {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
    };

    document.addEventListener('keydown', (event) => {
        if (event.altKey && event.shiftKey && !event.ctrlKey && !event.metaKey && event.code === 'KeyM') {
            event.preventDefault();
            manager.toggle();
        }
    });

    // Gespeicherte Wahl erst anwenden, wenn der Benutzer geladen ist; Nicht-Admins bekommen sie nie (bis ca. 15 s warten).
    if (read()) {
        let tries = 0;
        const start = () => {
            if (!userReady()) {
                if (tries++ < 60) {
                    window.setTimeout(start, 250);
                }

                return;
            }
            if (!isAdmin()) {
                return;
            }
            manager.active = true;
            listeners.forEach((listener) => listener(true));
            loadUi().then((loaded) => loaded.apply());
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', start, { once: true });
        } else {
            window.setTimeout(start, 0);
        }
    }

    return manager;
}

export default function registerMarker() {
    window.ldAdminMarker ??= createManager();
    window.ldAdminMarker.register({
        prefix: 'lu',
        label: 'LdOpus'.replace(/^Ld/, ''),
        routes: MARKER_ROUTES.lu ?? ['ld-opus'.replace('-', '/'), 'ld-opus'],
        color: MARKER_COLORS.lu ?? MARKER_FALLBACK_COLOR,
    });
}
