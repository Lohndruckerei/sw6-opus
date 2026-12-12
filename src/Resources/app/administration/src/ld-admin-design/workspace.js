/* GENERIERT aus ld-admin-design 3.0.2 (132eba2) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Vollbild-Arbeitsplätze (DESIGN.md 7.12), gemeinsam für alle Lohndruckerei-Plugins.
 *
 * - `workspaceRoutes()` liefert die beiden coreRoutes für `Module.register` (Arbeitsplatz und Akte).
 * - `registerWorkspace()` meldet den Arbeitsplatz im gemeinsamen Register `window.ldAdminWorkspaces` an.
 *   Der erste geladene Stand richtet Register und Workspace-Guard ein, alle weiteren melden sich nur an.
 * - Workspace-Guard: Wer nur Rechte für Arbeitsplätze hat (Rechte-Präfixe aller angemeldeten Arbeitsplätze
 *   und deren erlaubte fremde Rechte), wird von jeder anderen Admin-Seite auf seinen ersten erlaubten
 *   Arbeitsplatz geleitet (auch von Shopwares Seite „Keine Berechtigung“). Offen bleiben die eigenen Routen,
 *   Anmeldung und Sperrbildschirm. Das ist Bedienführung; die Daten schützt der Server.
 * - `openWorkspaceWindow()` öffnet den Arbeitsplatz in einem eigenen Fenster (fester Name, kein zweites Fenster).
 */

/** Diese Routen leitet der Guard nie um (Anmeldung, Sperrbildschirm). */
const OPEN_ROUTES = /^(sw\.login\.|sw\.inactivity\.login)/;
/** Nach Anmeldung und Seitenwechsel erneut prüfen: Rechte und Plugin-Bundles kommen nach der Anmeldung verzögert. */
const RECHECK_MS = [0, 300, 1000, 2500];
/** Stand der Register-Schnittstelle (2 = loadNav/loadNotices/refresh, ab Vorlage 3.0). */
const REGISTRY_VERSION = 2;
const WINDOW_PREFIX = 'ld-workspace-';
const WINDOW_FEATURES = 'popup=yes,width=1440,height=900';

function routerInstance() {
    const root = Shopware.Application.getApplicationRoot?.();

    return root ? (root.config?.globalProperties?.$router || null) : null;
}

const lastKey = () => {
    const user = Shopware.Store.get('session').currentUser;

    return user ? `ld-admin-workspace-last.${user.id}` : null;
};

function createRegistry() {
    const workspaces = [];
    const listeners = new Set();
    let router = null;

    /** Rechte-Schlüssel (Bereich.Rolle) des Benutzers ohne Entity-Rechte (entity:read); null für Admins. */
    function privilegeKeys() {
        const acl = Shopware.Service('acl');
        if (!acl || acl.isAdmin()) {
            return null;
        }

        return (acl.privileges || []).filter((privilege) => !privilege.includes(':'));
    }

    const belongs = (key) => workspaces.some((workspace) => key.startsWith(workspace.privilegePrefix));
    // Erlaubte fremde Rechte: genauer Schlüssel ('ld_mensura.viewer') oder Präfix ('ld_mensura.*')
    const foreignAllowed = (key) => workspaces.some((workspace) => workspace.allowedForeign.some((entry) => (
        entry.endsWith('*') ? key.startsWith(entry.slice(0, -1)) : key === entry
    )));
    const isOwnRoute = (name) => workspaces.some((workspace) => (
        [workspace.route, workspace.fileRoute, ...workspace.routes].includes(name)
    ));

    const registry = {
        version: REGISTRY_VERSION,
        workspaces,

        register(workspace) {
            if (!workspaces.some((entry) => entry.route === workspace.route)) {
                workspaces.push(workspace);
                workspaces.sort((a, b) => a.order - b.order);
            }
            if (router) {
                check();
            }
        },

        /** Arbeitsplätze, die der aktuelle Benutzer öffnen darf (Recht `privilege`). */
        allowed() {
            const acl = Shopware.Service('acl');

            return acl ? workspaces.filter((workspace) => acl.can(workspace.privilege)) : [];
        },

        /**
         * Startziel: der erste erlaubte Arbeitsplatz nach `order`, aber Fach-Arbeitsplätze (Proba, Opus, Vectura-Versand)
         * vor Übersichts-Arbeitsplätzen (Ordo, `overview: true`): Ordo ist Start nur für Leitstand und Kundenservice.
         */
        home() {
            const all = registry.allowed();
            // Nie ein Arbeitsplatz, den der Benutzer nur ansehen darf, solange es einen zum Bearbeiten gibt.
            const editable = all.filter((workspace) => registry.canEdit(workspace));
            const list = editable.length ? editable : all;
            const last = registry.last();

            return list.find((workspace) => workspace.route === last)
                || list.find((workspace) => !workspace.overview)
                || list[0];
        },

        /**
         * Darf der Benutzer in diesem Arbeitsplatz bearbeiten? `workspace` ist der Eintrag oder seine Route. Ohne
         * `editPrivilege` gilt das Recht `privilege` als Bearbeiten (Arbeitsplatz ohne reinen Ansehen-Modus).
         */
        canEdit(workspace) {
            const entry = typeof workspace === 'string' ? workspaces.find((item) => item.route === workspace) : workspace;
            const acl = Shopware.Service('acl');
            if (!entry || !acl) {
                return false;
            }

            return !entry.editPrivilege || acl.can(entry.editPrivilege);
        },

        /** Zuletzt benutzter Arbeitsplatz dieses Benutzers (Route) oder null; Urlaubsvertretung landet dort wieder. */
        last() {
            try {
                return window.localStorage.getItem(lastKey());
            } catch {
                return null;
            }
        },

        remember(route) {
            try {
                if (route && lastKey()) {
                    window.localStorage.setItem(lastKey(), route);
                }
            } catch {
                // Ohne Speicher gilt das Startziel nach Regel
            }
        },

        /** Zähler aller erlaubten Arbeitsplätze mit `count`: { <route>: { count, warn } }; Fehler einzelner werden übergangen. */
        loadCounts() {
            const list = registry.allowed().filter((workspace) => typeof workspace.count === 'function');

            return Promise.all(list.map((workspace) => Promise.resolve()
                .then(() => workspace.count())
                .then((result) => [workspace.route, result])
                .catch(() => null)))
                .then((pairs) => Object.fromEntries(pairs.filter((pair) => pair && pair[1] && pair[1].count !== undefined && pair[1].count !== null)));
        },

        /**
         * Leisteneinträge und Zähler aller erlaubten Arbeitsplätze (3.0): { <route>: { entries: [{ name, label, icon, to?, setup?,
         * count?, warn? }], count, warn } }. `entries` darf ein Array oder eine Funktion (auch async) sein, `counts` liefert die Zähler
         * je Eintrag in einer Abfrage; fehlt `counts`, gilt `count` (Summe). Fehler einzelner Arbeitsplätze werden übergangen.
         */
        loadNav() {
            const list = registry.allowed();

            return Promise.all(list.map((workspace) => Promise.resolve()
                .then(async () => {
                    const entries = typeof workspace.entries === 'function' ? await workspace.entries() : (workspace.entries || []);
                    const perEntry = typeof workspace.counts === 'function' ? (await workspace.counts()) || {} : {};
                    const total = typeof workspace.count === 'function' ? await workspace.count() : null;
                    const merged = (entries || []).map((entry) => ({ ...entry, ...(perEntry[entry.name] || {}) }));
                    const withCount = merged.filter((entry) => entry.count !== undefined && entry.count !== null);
                    const sum = withCount.reduce((acc, entry) => acc + Number(entry.count || 0), 0);
                    const warn = !!(total && total.warn) || merged.some((entry) => entry.warn);

                    return [workspace.route, {
                        entries: merged,
                        count: total && total.count !== undefined && total.count !== null ? total.count : (withCount.length ? sum : null),
                        warn,
                    }];
                })
                .catch(() => null)))
                .then((pairs) => Object.fromEntries(pairs.filter(Boolean)));
        },

        /**
         * Hinweise aller erlaubten Arbeitsplätze (3.0): `notices` je Arbeitsplatz ist ein Array oder eine Funktion (auch async)
         * mit `{ key, level: 'info'|'warn'|'err', text, to? }`. Doppelte Schlüssel zählen einmal.
         */
        loadNotices() {
            const list = registry.allowed().filter((workspace) => workspace.notices);

            return Promise.all(list.map((workspace) => Promise.resolve()
                .then(() => (typeof workspace.notices === 'function' ? workspace.notices() : workspace.notices))
                .then((items) => (items || []).map((item) => ({ plugin: workspace.plugin, workspace: workspace.route, ...item })))
                .catch(() => [])))
                .then((lists) => {
                    const seen = new Set();

                    return lists.flat().filter((item) => item && item.key && item.text && !seen.has(item.key) && seen.add(item.key));
                });
        },

        /** Die offenen Rahmen laden Leiste und Hinweise sofort neu (z. B. nach einer Aktion, die Zähler ändert). */
        refresh() {
            listeners.forEach((listener) => listener());
        },

        onRefresh(listener) {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },

        /** true, wenn der Benutzer ausschließlich Arbeitsplatz-Rechte hat (dann ohne normale Administration). */
        isWorkspaceOnly() {
            const keys = privilegeKeys();
            if (!keys) {
                return false;
            }
            return keys.some(belongs) && keys.every((key) => belongs(key) || foreignAllowed(key));
        },

        /** Ziel des Guards für eine Route: true (bleiben) oder die Route des ersten erlaubten Arbeitsplatzes. */
        target(to) {
            const name = String(to?.name || '');
            if (!name || OPEN_ROUTES.test(name) || isOwnRoute(name) || !registry.isWorkspaceOnly()) {
                return true;
            }
            const home = registry.home();

            return home ? { name: home.route } : true;
        },
    };

    function check() {
        const redirect = registry.target(router.currentRoute.value);
        if (redirect !== true) {
            router.replace(redirect);
        }
    }

    let timers = [];
    function recheck() {
        timers.forEach((timer) => window.clearTimeout(timer));
        timers = RECHECK_MS.map((ms) => window.setTimeout(check, ms));
    }

    // Der Router ist beim Laden der Plugins noch nicht da: alle 50 ms erneut versuchen (höchstens 20 s).
    function install(attempt = 0) {
        router = routerInstance();
        if (!router) {
            if (attempt < 400) {
                window.setTimeout(() => install(attempt + 1), 50);
            }

            return;
        }
        router.beforeEach((to) => registry.target(to));
        // Nach der Anmeldung leitet Shopware aufs Dashboard, bevor Benutzer und Rechte geladen sind; deshalb nach
        // jedem Seitenwechsel und jeder Änderung der Sitzung (Benutzer, Rechte) noch einige Male nachprüfen.
        router.afterEach(() => recheck());
        Shopware.Store.get('session').$subscribe(() => recheck());
        recheck();
    }

    install();

    return registry;
}

/**
 * Arbeitsplatz anmelden (einmal je Plugin, z. B. in der index.js des Moduls).
 *
 * @param {object} options
 * @param {string} options.route            Routenname des Arbeitsplatzes, z. B. 'ld.proba.workspace'
 * @param {string} [options.fileRoute]      Routenname der Akte, z. B. 'ld.proba.workspaceFile'
 * @param {string} options.privilege        Recht zum Öffnen, z. B. 'ld_proba.viewer'
 * @param {string} options.privilegePrefix  Rechte-Präfix des Plugins, z. B. 'ld_proba.'
 * @param {string[]} [options.routes]       weitere eigene Vollbild-Routen, die der Guard offen lässt
 *                                          (z. B. 'ld.opus.setup')
 * @param {string[]} [options.allowedForeign] fremde Rechte, die ein Arbeitsplatz-Benutzer zusätzlich haben darf:
 *                                          Schlüssel ('ld_mensura.viewer') oder Präfix ('ld_mensura.*')
 * @param {string} options.title            Snippet-Schlüssel des Titels (Umschalter, Fenstertitel)
 * @param {string} [options.icon]           Icon (Meteor), Standard 'regular-clipboard'
 * @param {string} [options.adminRoute]     Route „Zurück zur Administration“, z. B. 'ld.proba.index'
 * @param {number} [options.order]          Reihenfolge im Umschalter und als Ziel des Guards (klein = zuerst)
 * @param {string} [options.editPrivilege] Recht zum Bearbeiten (z. B. 'ld_opus.editor'). Hat der Benutzer nur `privilege`
 *                                          (Ansehen), zeigt der Rahmen „Nur ansehen“, die Leiste ein Auge, und das Plugin blendet
 *                                          alle Aktionen aus (`lddWorkspace.canEdit`, DESIGN.md 7.12). Ohne Angabe immer bearbeiten.
 * @param {Function} [options.count]       `() => Promise<{ count, warn? }>`: Zähler und Warnung in der linken Leiste; ohne count kein Zähler.
 *                                          Leichte Abfrage (z. B. nur Gesamtzahl, limit 1), sie läuft alle 60 s und beim Öffnen.
 * @param {Array|Function} [options.entries] Einträge der linken Leiste (3.0): `[{ name, label, icon, to?, setup? }]` oder eine Funktion
 *                                          (auch async, z. B. die Opus-Stationen). `label` ist ein Snippet-Schlüssel. Ohne `to` öffnet der
 *                                          Eintrag die Route des Arbeitsplatzes mit `params.area = name`; `setup: true` stellt ihn unter
 *                                          „Einrichtung“ (eingeklappt). Der Arbeitsplatz selbst steht in der Leiste, seine Reiter entfallen.
 * @param {Function} [options.counts]       `() => Promise<{ [entryName]: { count, warn? } }>`: Zähler und Warnton je Eintrag in einer Abfrage
 * @param {Array|Function} [options.notices] Hinweise (3.0): `[{ key, level: 'info'|'warn'|'err', text, to? }]` oder Funktion (auch async).
 *                                          Der Rahmen zeigt sie im Streifen unter der Kopfleiste und in der Glocke; `key` und `text`
 *                                          bestimmen, wann ein ausgeblendeter Streifen wieder erscheint (ändert sich ein Hinweis).
 * @param {boolean} [options.overview]      Übersichts-Arbeitsplatz (Ordo): Start nur, wenn der Benutzer keinen Fach-Arbeitsplatz
 *                                          hat; Vorgabe true für das Rechte-Präfix 'ld_ordo.', sonst false
 */
export function registerWorkspace(options) {
    // Ein Register aus einer älteren Vorlage (version < REGISTRY_VERSION) wird ersetzt; seine Arbeitsplätze ziehen um.
    const existing = window.ldAdminWorkspaces;
    if (!existing || (existing.version || 1) < REGISTRY_VERSION) {
        window.ldAdminWorkspaces = createRegistry();
        (existing?.workspaces || []).forEach((workspace) => window.ldAdminWorkspaces.register(workspace));
    }
    window.ldAdminWorkspaces.register({
        plugin: 'LdOpus',
        prefix: 'lu',
        fileRoute: null,
        editPrivilege: null,
        routes: [],
        allowedForeign: [],
        icon: 'regular-clipboard',
        adminRoute: null,
        order: 100,
        entries: [],
        overview: options.privilegePrefix === 'ld_ordo.',
        ...options,
    });
}

/**
 * Die beiden coreRoutes (ohne Shopware-Menü) für `Module.register({ routes })`:
 * `<path>/:area?` und `<path>/:area/akte/:id`. Die Komponente bekommt `area` und `fileProp` als Props.
 *
 *   routes: { ...workspaceRoutes({ component: 'lp-workspace-page', path: '/proba', privilege: 'ld_proba.viewer' }) }
 *   → Routennamen 'ld.proba.workspace' und 'ld.proba.workspaceFile'
 */
export function workspaceRoutes({
    component,
    path,
    privilege,
    name = 'workspace',
    fileName = `${name}File`,
    fileProp = 'fileId',
}) {
    return {
        [name]: {
            component,
            path: `${path}/:area?`,
            coreRoute: true,
            props: { default: (route) => ({ area: route.params.area || null }) },
            meta: { privilege },
        },
        [fileName]: {
            component,
            path: `${path}/:area/akte/:id`,
            coreRoute: true,
            props: { default: (route) => ({ area: route.params.area || null, [fileProp]: route.params.id }) },
            meta: { privilege },
        },
    };
}

/** Name des eigenen Fensters je Arbeitsplatz. */
export function workspaceWindowName(route) {
    return WINDOW_PREFIX + String(route).replace(/[^a-z0-9]+/gi, '-');
}

/** Läuft diese Seite bereits im eigenen Fenster eines Arbeitsplatzes? */
export function isWorkspaceWindow() {
    return typeof window.name === 'string' && window.name.startsWith(WINDOW_PREFIX);
}

/** Arbeitsplatz im eigenen Fenster öffnen; ein schon offenes Fenster wird wiederverwendet. */
export function openWorkspaceWindow(route, params = {}) {
    const router = routerInstance();
    if (!router) {
        return null;
    }
    const { href } = router.resolve({ name: route, params });
    const target = window.open(href, workspaceWindowName(route), WINDOW_FEATURES);
    target?.focus();

    return target;
}

/** Register aller Arbeitsplätze (nach `registerWorkspace`). */
export function workspaces() {
    return window.ldAdminWorkspaces ?? null;
}
