/* GENERIERT aus ld-admin-design 4.0.0 (cd64e67) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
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
 *
 * Ab 4.0 (Stationen, DESIGN.md 7.20):
 * - `registerStationType()` meldet einen Stationstyp im Browser an (Liste, Zähler, Kacheln, Aktionen). Jeder `entries`-Eintrag aus
 *   `registerWorkspace` (ohne `setup`) gilt automatisch als Stationstyp „Liste“ mit dem Schlüssel `list:<route>/<eintrag>`.
 * - `registerStationNav()` meldet die Quelle der Ordo-Arbeitsplätze an (nur Ordo ruft das auf). Liefert sie für den Benutzer
 *   Arbeitsplätze, baut der Rahmen die Leiste daraus; sonst (Ordo nicht aktiv oder nichts eingerichtet) genau wie 3.0.
 * - `workspaceHomeRoutes()` liefert die Route der Startseiten (Gesamt und je Arbeitsplatz) für das Modul, das sie trägt (Ordo).
 */

/** Diese Routen leitet der Guard nie um (Anmeldung, Sperrbildschirm). */
const OPEN_ROUTES = /^(sw\.login\.|sw\.inactivity\.login)/;
/** Nach Anmeldung und Seitenwechsel erneut prüfen: Rechte und Plugin-Bundles kommen nach der Anmeldung verzögert. */
const RECHECK_MS = [0, 300, 1000, 2500];
/** Stand der Register-Schnittstelle (2 = loadNav/loadNotices/refresh, ab Vorlage 3.0; 3 = Stationen, ab 4.0). */
const REGISTRY_VERSION = 3;
/** Liste der Ordo-Arbeitsplätze so lange im Browser behalten (Zähler laufen trotzdem im 60-s-Takt). */
const STATION_CACHE_MS = 300000;
/** Schlüssel der Stationstypen „Liste“ aus `entries`: list:<route>/<eintrag> */
const LIST_TYPE = /^list:([^/]+)\/(.+)$/;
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
    const types = new Map();
    let router = null;
    let navSource = null;
    let stationCache = { at: 0, user: null, data: null, promise: null };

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
    )) || (!!navSource && [navSource.homeRoute, navSource.setupRoute].includes(name));
    const userId = () => Shopware.Store.get('session').currentUser?.id || null;
    const can = (privilege) => {
        const acl = Shopware.Service('acl');

        return !privilege || (!!acl && acl.can(privilege));
    };

    /** Ordo-Arbeitsplätze des Benutzers vom Server: { configured, workspaces: [...] } oder null (Fehler, Ordo fehlt). */
    function fetchStations() {
        if (typeof navSource.load === 'function') {
            return Promise.resolve(navSource.load());
        }
        const httpClient = Shopware.Application.getContainer('init').httpClient;
        const token = Shopware.Service('loginService')?.getToken?.();

        return httpClient.get(navSource.endpoint, { headers: { Authorization: `Bearer ${token}` } })
            .then((response) => response.data);
    }

    /** Station → Typ, Ziel (Route) und ob der Benutzer sie öffnen darf. Unbekannter Typ (Plugin nicht aktiv) → null. */
    function resolveStation(station, workspaceId) {
        const query = { station: station.id, ...(workspaceId ? { ws: workspaceId } : {}) };
        const list = LIST_TYPE.exec(String(station.typeKey || ''));
        if (list) {
            const workspace = workspaces.find((entry) => entry.route === list[1]);
            if (!workspace || !can(workspace.privilege)) {
                return null;
            }

            return {
                source: 'list',
                workspace,
                entryName: list[2],
                to: { name: workspace.route, params: { area: list[2] }, query },
                canEdit: registry.canEdit(workspace),
            };
        }
        const type = types.get(station.typeKey);
        if (!type || !can(type.privilege)) {
            return null;
        }
        const target = typeof type.list === 'function' ? type.list(station) : type.list;
        if (!target) {
            return null;
        }

        return {
            source: 'type',
            type,
            to: { ...target, query: { ...(target.query || {}), ...query } },
            canEdit: can(type.editPrivilege),
        };
    }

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
            if (registry.stationMode() && navSource.homeRoute) {
                return { route: navSource.homeRoute };
            }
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

        // ---- Stationen (4.0) -------------------------------------------------------------------------------------------

        /** Stationstyp anmelden (registerStationType). */
        registerType(type) {
            types.set(type.key, type);
        },

        /** Angemeldete Stationstypen (ohne die „Liste“-Typen aus `entries`). */
        types,

        /** Quelle der Ordo-Arbeitsplätze anmelden (registerStationNav). */
        setNavSource(source) {
            navSource = source;
            stationCache = { at: 0, user: null, data: null, promise: null };
            registry.loadStations().then(() => router && check());
        },

        navSource() {
            return navSource;
        },

        /**
         * Ordo-Arbeitsplätze des Benutzers (5 min im Browser gemerkt): { configured, workspaces: [{ id, name, icon, mode, homeTiles,
         * stations: [{ id, typeKey, plugin, name, shortName, icon, color, kind, config, hideWhenEmpty }] }] } oder null.
         */
        loadStations(force = false) {
            if (!navSource || !userId()) {
                return Promise.resolve(null);
            }
            const fresh = stationCache.user === userId() && Date.now() - stationCache.at < STATION_CACHE_MS;
            if (!force && fresh && stationCache.data) {
                return Promise.resolve(stationCache.data);
            }
            if (!force && stationCache.promise) {
                return stationCache.promise;
            }
            const user = userId();
            stationCache.promise = Promise.resolve()
                .then(fetchStations)
                .then((data) => (data && Array.isArray(data.workspaces) ? data : null))
                .catch(() => null)
                .then((data) => {
                    stationCache = { at: Date.now(), user, data, promise: null };

                    return data;
                });

            return stationCache.promise;
        },

        /** Nach dem Speichern in der Einrichtung (Ordo): Liste sofort neu holen und alle Rahmen neu laden. */
        reloadStations() {
            return registry.loadStations(true).then(() => registry.refresh());
        },

        /** true, wenn die Leiste aus den Ordo-Arbeitsplätzen gebaut wird (Stand der letzten Abfrage). */
        stationMode() {
            return !!(navSource && stationCache.user === userId() && stationCache.data?.workspaces?.length);
        },

        /**
         * Alle verfügbaren Stationstypen für die Einrichtung (Ordo): die angemeldeten und je `entries`-Eintrag (ohne setup) ein Typ
         * „Liste“. Nur Plugins, die gerade aktiv sind (ihr Code ist geladen); fehlt ein Typ, ist das Plugin nicht aktiv.
         * → [{ key, plugin, label, icon, kind, source: 'list'|'type', workspaceRoute?, entryName? }]
         */
        async stationTypes() {
            const list = [];
            for (const workspace of workspaces) {
                let entries = [];
                try {
                    entries = typeof workspace.entries === 'function' ? await workspace.entries() : (workspace.entries || []);
                } catch {
                    entries = [];
                }
                (entries || []).filter((entry) => !entry.setup).forEach((entry) => list.push({
                    key: `list:${workspace.route}/${entry.name}`,
                    plugin: workspace.plugin,
                    label: entry.label,
                    icon: entry.icon || workspace.icon,
                    kind: workspace.overview ? 'overview' : 'flow',
                    source: 'list',
                    workspaceRoute: workspace.route,
                    workspaceTitle: workspace.title,
                    entryName: entry.name,
                }));
            }
            types.forEach((type) => list.push({
                key: type.key,
                plugin: type.plugin,
                label: type.label,
                icon: type.icon || 'regular-circle',
                kind: type.kind || 'flow',
                source: 'type',
            }));

            return list;
        },

        resolveStation,

        /**
         * Leiste aus den Ordo-Arbeitsplätzen (4.0) oder null (dann gilt `loadNav`, 3.0). `nav` ist das Ergebnis von `loadNav()`:
         * daraus kommen die Zähler der Typen „Liste“ (ein Aufruf von `counts` je Plugin-Arbeitsplatz) und die Einrichtung. Angemeldete
         * Typen zählen mit `counts(stations)` einmal je Typ. Stationen ohne verfügbaren Typ oder ohne Recht fallen weg.
         * → { workspaces: [{ id, name, icon, mode, homeTiles, count, warn, stations: [{ …station, label, icon, to, count, warn,
         *     canEdit, resolved }] }], setup: [{ workspace, entries }] }
         */
        async loadStationNav(nav) {
            const data = await registry.loadStations();
            if (!data || !data.workspaces.length) {
                return null;
            }
            const byType = new Map();
            const built = data.workspaces.map((workspace) => ({
                ...workspace,
                mode: workspace.mode === 'view' ? 'view' : 'edit',
                stations: (workspace.stations || []).map((station) => {
                    const resolved = resolveStation(station, workspace.id);
                    if (!resolved) {
                        return null;
                    }
                    const item = { ...station, resolved, to: resolved.to, canEdit: resolved.canEdit, count: null, warn: false };
                    if (resolved.source === 'list') {
                        const navEntries = nav[resolved.workspace.route]?.entries;
                        const entry = navEntries?.find((candidate) => candidate.name === resolved.entryName);
                        // Fehlt der Eintrag in `entries` (z. B. im Ordo-Arbeitsplatz ausgeblendete Bereiche, 5.11.3), bleibt die Station:
                        // Ziel = Route mit params.area, ohne Zähler. Ob die Station gilt, entscheidet der Server (stations/mine).
                        item.label = station.name || entry?.label || resolved.entryName;
                        item.icon = station.icon || entry?.icon || resolved.workspace.icon;
                        item.count = entry?.count ?? null;
                        item.warn = !!entry?.warn;
                        if (entry?.to) {
                            item.to = { ...entry.to, query: { ...(entry.to.query || {}), ...resolved.to.query } };
                        }
                    } else {
                        item.label = station.name || resolved.type.label || station.typeKey;
                        item.icon = station.icon || resolved.type.icon || 'regular-circle';
                        if (!byType.has(station.typeKey)) {
                            byType.set(station.typeKey, []);
                        }
                        if (!byType.get(station.typeKey).some((other) => other.id === station.id)) {
                            byType.get(station.typeKey).push(station);
                        }
                    }

                    return item;
                }).filter(Boolean),
            }));

            // Eine Zählabfrage je angemeldetem Typ, für alle seine Stationen zugleich
            const counts = {};
            await Promise.all([...byType.entries()].map(([key, stations]) => Promise.resolve()
                .then(() => (typeof types.get(key).counts === 'function' ? types.get(key).counts(stations) : null))
                .then((result) => Object.assign(counts, result || {}))
                .catch(() => null)));
            built.forEach((workspace) => {
                workspace.stations.forEach((station) => {
                    if (station.resolved.source === 'type' && counts[station.id]) {
                        station.count = counts[station.id].count ?? null;
                        station.warn = !!counts[station.id].warn;
                    }
                });
                const withCount = workspace.stations.filter((station) => station.count !== null && station.count !== undefined);
                workspace.count = withCount.length ? withCount.reduce((acc, station) => acc + Number(station.count || 0), 0) : null;
                workspace.warn = workspace.stations.some((station) => station.warn);
            });

            const setup = registry.allowed()
                .map((workspace) => ({ workspace, entries: (nav[workspace.route]?.entries || []).filter((entry) => entry.setup) }))
                .filter((group) => group.entries.length);

            return { workspaces: built, setup };
        },

        /** Kacheln der angemeldeten Typen für die Startseite: { [stationId]: [{ key, label, value, state?, to? }] }. */
        async loadTiles(stations) {
            const result = {};
            await Promise.all(stations.map((station) => {
                const type = types.get(station.typeKey);
                if (!type || typeof type.tiles !== 'function') {
                    return null;
                }

                return Promise.resolve()
                    .then(() => type.tiles(station))
                    .then((tiles) => {
                        result[station.id] = tiles || [];
                    })
                    .catch(() => null);
            }));

            return result;
        },

        /** Aktionen eines Stationstyps für die Aktionsleiste (`ldd-station-actions`, Inhalt ab Stufe 2). */
        stationActions(station, context = {}) {
            const type = station ? types.get(station.typeKey) : null;
            if (!type || typeof type.actions !== 'function') {
                return Promise.resolve([]);
            }

            return Promise.resolve().then(() => type.actions(station, context)).then((list) => list || []).catch(() => []);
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
        Shopware.Store.get('session').$subscribe(() => {
            recheck();
            if (navSource && stationCache.user !== userId() && !stationCache.promise) {
                registry.loadStations().then(() => check());
            }
        });
        recheck();
    }

    install();

    return registry;
}

/**
 * Register holen oder anlegen. Ein Register aus einer älteren Vorlage (version < REGISTRY_VERSION) wird ersetzt; seine
 * Arbeitsplätze, Stationstypen und die Quelle der Ordo-Arbeitsplätze ziehen um (höchste Version gewinnt).
 */
function ensureRegistry() {
    const existing = window.ldAdminWorkspaces;
    if (!existing || (existing.version || 1) < REGISTRY_VERSION) {
        const registry = createRegistry();
        window.ldAdminWorkspaces = registry;
        (existing?.workspaces || []).forEach((workspace) => registry.register(workspace));
        if (existing?.types instanceof Map) {
            existing.types.forEach((type) => registry.registerType(type));
        }
        const source = typeof existing?.navSource === 'function' ? existing.navSource() : null;
        if (source) {
            registry.setNavSource(source);
        }
    }

    return window.ldAdminWorkspaces;
}

/**
 * Stationstyp anmelden (4.0, DESIGN.md 7.20), einmal je Typ im Plugin, das ihn liefert. Gleicher `key` wie am Server
 * (Ereignis `ordo.station_types.collect`).
 *
 *   registerStationType({
 *       key: 'opus.station', plugin: 'LdOpus', label: 'ld-opus.station.type', icon: 'regular-cog', kind: 'flow',
 *       privilege: 'ld_opus.viewer', editPrivilege: 'ld_opus.worker',
 *       list: (station) => ({ name: 'ld.opus.workspace', params: { area: station.config.code } }),   // Ziel der Station
 *       counts: (stations) => Promise<{ [stationId]: { count, warn? } }>,                               // EINE Abfrage für alle
 *       tiles: (station) => Promise<[{ key, label, value, state?: 'ok'|'warn'|'err', to? }]>,           // Startseite (optional)
 *       actions: (station, context) => Promise<[{ key, label, icon?, variant?, disabled?, handler }]>,   // Aktionsleiste (ab Stufe 2)
 *   });
 *
 * Jeder `entries`-Eintrag aus registerWorkspace (ohne `setup`) ist ohne Anmeldung ein Typ „Liste“: `list:<route>/<eintrag>`,
 * Ziel = Route des Arbeitsplatzes mit `params.area`, Zähler aus `counts` des Arbeitsplatzes.
 *
 * @param {object} type
 * @param {string} type.key                 eindeutiger Schlüssel, z. B. 'opus.station', 'ordo.supplier'
 * @param {Function|object} type.list       `(station) => Route` (Liste/Ansicht der Station) oder feste Route
 * @param {Function} [type.counts]          `(stations) => Promise<{ [stationId]: { count, warn? } }>`, läuft alle 60 s
 * @param {Function} [type.tiles]           `(station) => Promise<Array>` zusätzliche Kacheln der Startseite
 * @param {Function} [type.actions]         `(station, context) => Promise<Array>` Aktionen der Aktionsleiste
 * @param {string} [type.label]             Snippet-Schlüssel oder Text (Einrichtung)
 * @param {string} [type.icon]              Meteor-Icon
 * @param {string} [type.plugin]            technischer Plugin-Name
 * @param {string} [type.kind]              'flow' (Durchlauf) oder 'overview' (Übersicht)
 * @param {string} [type.privilege]         Recht zum Ansehen (ohne Recht keine Station in der Leiste)
 * @param {string} [type.editPrivilege]     Recht zum Bearbeiten (sonst „Nur ansehen“)
 */
export function registerStationType(type) {
    if (!type || !type.key) {
        return;
    }
    ensureRegistry().registerType({ plugin: 'LdOpus', kind: 'flow', ...type });
}

/**
 * Quelle der Ordo-Arbeitsplätze anmelden (4.0, nur Ordo). Liefert sie für den Benutzer Arbeitsplätze, baut der Rahmen die Leiste
 * daraus; sonst bleibt alles wie 3.0. Die Antwort wird 5 min gemerkt (`window.ldAdminWorkspaces.reloadStations()` nach dem Speichern).
 *
 *   registerStationNav({ endpoint: '/_action/ld-ordo/stations/mine', homeRoute: 'ld.ordo.home', setupRoute: 'ld.ordo.station.setup' });
 *
 * @param {object} source
 * @param {string} [source.endpoint]  Admin-API-Pfad (GET) mit { configured, workspaces: [{ id, name, icon, mode: 'edit'|'view',
 *                                    homeTiles, stations: [{ id, typeKey, plugin, name, shortName, icon, color, kind, config,
 *                                    hideWhenEmpty }] }] }
 * @param {Function} [source.load]    statt `endpoint`: `() => Promise<dieselbe Antwort>`
 * @param {string} [source.homeRoute] Route der Startseiten (workspaceHomeRoutes); Startziel des Guards im Stationen-Modus
 * @param {string} [source.setupRoute] Route der Einrichtung (Stationen, Arbeitsplätze); steht unter „Einrichtung“
 */
export function registerStationNav(source) {
    if (!source || (!source.endpoint && typeof source.load !== 'function')) {
        return;
    }
    ensureRegistry().setNavSource({ homeRoute: null, setupRoute: null, ...source });
}

/**
 * Route der Startseiten für `Module.register({ routes })` (4.0, A1 c): `<path>/:workspaceId?` ohne Shopware-Menü.
 * Ohne `workspaceId` die Gesamt-Startseite der Person, sonst die des Ordo-Arbeitsplatzes. Komponente `ldd-workspace-home`.
 *
 *   routes: { ...workspaceHomeRoutes({ path: '/ordo/start' }) }  → Routenname 'ld.ordo.home'
 *
 * Ohne `privilege`: jeder angemeldete Benutzer (die Arbeitsplätze filtert der Server).
 */
export function workspaceHomeRoutes({ path, name = 'home', privilege = null, component = 'ldd-workspace-home' }) {
    return {
        [name]: {
            component,
            path: `${path}/:workspaceId?`,
            coreRoute: true,
            props: { default: (route) => ({ workspaceId: route.params.workspaceId || null }) },
            meta: privilege ? { privilege } : {},
        },
    };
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
    ensureRegistry().register({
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
