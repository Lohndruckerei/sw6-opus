/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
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
 *
 * Ab 4.2 (Stufe 5, DESIGN.md 7.22–7.24):
 * - `registerFramedPage()` zeigt eine Shopware-Seite (zuerst die Bestellansicht = Akte) im Arbeitsplatz-Rahmen: ohne Shopware-Menü,
 *   Suchleiste und fremde Reiter/Karten. Für Arbeitsplatz-Benutzer immer, für Chef/Admin, wenn aus einem Arbeitsplatz geöffnet.
 * - `openFileWindow()` öffnet eine Akte im schlanken Fenster ohne Leiste (zweiter Bildschirm, ein Fenster für alle Akten).
 * - `registerHomeTile()` meldet eine Kachel für die Startseiten an (Kennzahl, kurze Liste); der Benutzer wählt und ordnet sie.
 */

/** Diese Routen leitet der Guard nie um (Anmeldung, Sperrbildschirm). */
const OPEN_ROUTES = /^(sw\.login\.|sw\.inactivity\.login)/;
/** Nach Anmeldung und Seitenwechsel erneut prüfen: Rechte und Plugin-Bundles kommen nach der Anmeldung verzögert. */
const RECHECK_MS = [0, 300, 1000, 2500];
/** Stand der Register-Schnittstelle (2 = loadNav/loadNotices/refresh, ab Vorlage 3.0; 3 = Stationen, ab 4.0). */
const REGISTRY_VERSION = 6;
/** Liste der Ordo-Arbeitsplätze so lange im Browser behalten (Zähler laufen trotzdem im 60-s-Takt). */
const STATION_CACHE_MS = 300000;
/** Schlüssel der Stationstypen „Liste“ aus `entries`: list:<route>/<eintrag> */
const LIST_TYPE = /^list:([^/]+)\/(.+)$/;
const WINDOW_PREFIX = 'ld-workspace-';
const WINDOW_FEATURES = 'popup=yes,width=1440,height=900';
/** Ein Fenster für alle Akten (zweiter Bildschirm); beginnt mit WINDOW_PREFIX, gilt also auch als Arbeitsplatz-Fenster. */
const FILE_WINDOW = `${WINDOW_PREFIX}akte`;
/** Merker im Tab: gerahmte Shopware-Seite aus einem Arbeitsplatz geöffnet ({ on, station, ws, workspace }). */
const FRAME_KEY = 'ld-admin-frame';
/** Reihenfolge der Gruppe „Einrichtung“ in der Leiste (DESIGN.md 7.48), Schlüssel = technischer Plugin-Name. */
const SETUP_ORDER = ['LdMensura', 'LdLieferLotse', 'LdProba', 'LdOpus', 'LdVectura', 'LdPecunia', 'LdOrdo'];
/** Shopwares Seite „Keine Berechtigung“. */
const PRIVILEGE_ERROR = /^sw\.privilege\.error/;

/** Akten-Fenster über die Adresse: `?ldd=window` (Vorlage) oder `?ldWindow=1` (Ordo-Vorschlag, gleichwertig). */
export function isWindowQuery(query = {}) {
    return query.ldd === 'window' || query.ldWindow === '1' || query.ldWindow === 1 || query.ldWindow === true;
}

function readFrameState() {
    try {
        return JSON.parse(window.sessionStorage.getItem(FRAME_KEY) || 'null') || { on: false };
    } catch {
        return { on: false };
    }
}

function writeFrameState(state) {
    try {
        window.sessionStorage.setItem(FRAME_KEY, JSON.stringify(state));
    } catch {
        // ohne Speicher gilt die Seite nur bis zum nächsten Wechsel als gerahmt
    }
}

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
    const frames = [];
    const setups = new Map();
    // „Keine Berechtigung“, erreicht von einer Arbeitsplatz- oder Einrichtungsseite: Hinweiszeile im Rahmen statt Umleitung (7.46)
    let privilegeNotice = false;
    const homeTiles = new Map();
    const frameListeners = new Set();
    let frameState = readFrameState();

    /** Rechte-Schlüssel (Bereich.Rolle) des Benutzers ohne Entity-Rechte (entity:read); null für Admins. */
    function privilegeKeys() {
        const acl = Shopware.Service('acl');
        if (!acl || acl.isAdmin()) {
            return null;
        }

        return (acl.privileges || []).filter((privilege) => !privilege.includes(':'));
    }

    const belongs = (key) => workspaces.some((workspace) => key.startsWith(workspace.privilegePrefix));

    /** Arbeitsplatz-Rolle (auch Chef), für die Shopwares Einstellungsübersicht keinen einzigen Eintrag hätte (4.19.3). */
    function emptySettings() {
        const keys = privilegeKeys();
        if (!keys?.some(belongs)) {
            return false;
        }
        const items = Object.values(Shopware.Store.get('settingsItems')?.settingsGroups || {}).flat();
        const acl = Shopware.Service('acl');

        return items.length > 0 && !items.some((item) => !item.privilege || acl.can(item.privilege));
    }
    // Erlaubte fremde Rechte: genauer Schlüssel ('ld_mensura.viewer') oder Präfix ('ld_mensura.*')
    // Auch „Einrichtung ansehen“ (`<key>.setup_view`, 7.46) macht niemanden zum Shop-Benutzer
    const foreignAllowed = (key) => [...setups.values()].some((setup) => setup.privilege === key && key.endsWith('.setup_view'))
        || [...workspaces, ...frames].some((workspace) => (workspace.allowedForeign || []).some((entry) => (
            entry.endsWith('*') ? key.startsWith(entry.slice(0, -1)) : key === entry
        )));
    // Gerahmte Shopware-Seite (4.2): die Route selbst und alle Kind-Routen (sw.order.detail → sw.order.detail.general …)
    const registeredFrame = (name) => frames.find((page) => name === page.route || String(name || '').startsWith(`${page.route}.`)) || null;
    // Einrichtung (7.48): die Route aus dem Hauptmenü und alle Routen desselben Moduls; eigene Vollbild-Seiten nie (kein zweiter Rahmen)
    const setupOf = (name) => (isWorkspaceRoute(name)
        ? null
        : [...setups.values()].find((setup) => name === setup.route || String(name || '').startsWith(setup.prefix)) || null);
    function frameOf(name) {
        const registered = registeredFrame(name);
        if (registered) {
            return registered;
        }
        const setup = setupOf(name);
        if (setup) {
            return setup.frame;
        }

        return privilegeNotice && PRIVILEGE_ERROR.test(String(name || '')) ? { route: String(name), notice: true, newWindow: false, hide: [] } : null;
    }
    const isWorkspaceRoute = (name) => workspaces.some((workspace) => (
        [workspace.route, workspace.fileRoute, ...workspace.routes].includes(name)
    )) || (!!navSource && [navSource.homeRoute, navSource.setupRoute].includes(name));
    const isOwnRoute = (name) => isWorkspaceRoute(name) || !!frameOf(name);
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
                    // 4.4 (AD3): Einrichtung nur mit Einrichtungsrecht, Einträge mit eigenem `privilege` nur mit diesem Recht
                    const merged = (entries || [])
                        .filter((entry) => entry && registry.entryAllowed(workspace, entry))
                        .map((entry) => ({ ...entry, ...(perEntry[entry.name] || {}) }));
                    // 4.9 (AD-2): Einträge mit `info: true` zeigen eine graue Zahl und zählen nicht als Arbeit (nicht in der Summe, kein Warnton)
                    const withCount = merged.filter((entry) => entry.count !== undefined && entry.count !== null && !entry.info);
                    const sum = withCount.reduce((acc, entry) => acc + Number(entry.count || 0), 0);
                    const warn = !!(total && total.warn) || merged.some((entry) => entry.warn && !entry.info);

                    return [workspace.route, {
                        entries: merged,
                        // 4.9 (AD-1): die rohen Zähler je Eintrag, auch für Einträge, die der Arbeitsplatz selbst nicht in `entries` zeigt
                        counts: perEntry,
                        count: total && total.count !== undefined && total.count !== null ? total.count : (withCount.length ? sum : null),
                        warn,
                    }];
                })
                .catch(() => null)))
                .then((pairs) => Object.fromEntries(pairs.filter(Boolean)));
        },

        /**
         * Darf der Benutzer den Leisteneintrag sehen (4.4, Korrektur AD3)? Eintrag mit `privilege`: nur mit diesem Recht.
         * Einrichtung (`setup: true`): nur mit `setupPrivilege` des Arbeitsplatzes, sonst mit `editPrivilege` (Nur-Ansehen-Benutzer sehen
         * keine Einrichtung mehr), sonst wie bisher. Administratoren sehen alles.
         */
        entryAllowed(workspace, entry) {
            if (entry.privilege && !can(entry.privilege)) {
                return false;
            }
            if (!entry.setup) {
                return true;
            }

            return can(entry.setupPrivilege || workspace.setupPrivilege || workspace.editPrivilege || null);
        },

        /** Einrichtung der Stationen (Ordo, registerStationNav) sichtbar? Nur mit `setupPrivilege` der Quelle (4.4). */
        stationSetupAllowed() {
            return !!navSource?.setupRoute && can(navSource.setupPrivilege || null);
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
                    // fullBackend (4.2) kann den Rahmen ändern: gerahmte Seiten neu bewerten
                    frameListeners.forEach((listener) => listener());

                    return data;
                });

            return stationCache.promise;
        },

        /** Nach dem Speichern in der Einrichtung (Ordo): Liste sofort neu holen und alle Rahmen neu laden. */
        reloadStations() {
            return registry.loadStations(true).then(() => registry.refresh());
        },

        // ---- Einrichtung im Rahmen (4.19, 7.48) ------------------------------------------------------------------------

        setups,

        /** Einrichtung eines Plugins anmelden (mainMenuEntry ruft das auf; nichts für Plugins zu tun). */
        registerSetup({ plugin, route, label, icon, privilege }) {
            setups.set(plugin, {
                plugin,
                route,
                label,
                icon,
                privilege: privilege || null,
                prefix: `${route.split('.').slice(0, -1).join('.')}.`,
                frame: { route, setup: true, label, icon, newWindow: false, hide: [] },
            });
            frameListeners.forEach((listener) => listener());
        },

        /** Einträge der Gruppe „Einrichtung“: je Plugin einer, in der Reihenfolge aus 7.48, nur mit dem Recht des Eintrags. */
        setupPages() {
            const order = (setup) => (SETUP_ORDER.indexOf(setup.plugin) + 1) || SETUP_ORDER.length + 1;

            return [...setups.values()].filter((setup) => can(setup.privilege)).sort((a, b) => order(a) - order(b));
        },

        /** Gehört die Route zur Einrichtung dieses Plugins (auch eigene Vollbild-Einrichtung)? */
        inSetup(plugin, name) {
            const setup = setups.get(plugin);

            return !!setup && (name === setup.route || setupOf(name) === setup);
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
                        // 4.9 (AD-1): fehlt der Eintrag in `entries`, gilt der rohe Zähler des Arbeitsplatzes (`counts`)
                        const raw = nav[resolved.workspace.route]?.counts?.[resolved.entryName];
                        item.count = entry?.count ?? raw?.count ?? null;
                        item.info = !!(entry?.info ?? raw?.info);
                        item.warn = !item.info && !!(entry?.warn ?? raw?.warn);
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

            // Zahlen vom Server (7.45): eine Anfrage für alle Stationen. Nur wo kein Plugin antwortet (`source: none`),
            // gelten die Zähler aus dem Browser.
            const ids = [...new Set(built.flatMap((workspace) => workspace.stations.map((station) => station.id)))];
            const server = await registry.loadServerCounts(ids);
            const answered = (id) => !!server[id] && server[id].source !== 'none';

            // Eine Zählabfrage je angemeldetem Typ, für alle noch offenen Stationen zugleich
            const counts = {};
            await Promise.all([...byType.entries()].map(([key, stations]) => {
                const open = stations.filter((station) => !answered(station.id));
                if (!open.length || typeof types.get(key).counts !== 'function') {
                    return null;
                }

                return Promise.resolve()
                    .then(() => types.get(key).counts(open))
                    .then((result) => Object.assign(counts, result || {}))
                    .catch(() => null);
            }));
            built.forEach((workspace) => {
                workspace.stations.forEach((station) => {
                    // Ansehen (7.46): alles ist Info, nichts warnt
                    const viewOnly = workspace.mode === 'view' || station.canEdit === false;
                    if (answered(station.id)) {
                        applyServerCount(station, server[station.id], viewOnly);

                        return;
                    }
                    if (station.resolved.source === 'type' && counts[station.id]) {
                        station.count = counts[station.id].count ?? null;
                        station.info = !!counts[station.id].info;
                        station.warn = !station.info && !!counts[station.id].warn;
                    }
                    if (viewOnly) {
                        station.info = true;
                        station.warn = false;
                    }
                });
                // 4.9 (AD-2): Stationen mit `info: true` (Erledigtes, Übergabe, Archiv) zählen nicht in die Summe des Arbeitsplatzes
                const withCount = workspace.stations.filter((station) => station.count !== null && station.count !== undefined && !station.info);
                const sum = withCount.reduce((acc, station) => acc + Number(station.count || 0), 0);
                // Unbekannt ist nie 0 (7.47): Fehlt eine Zahl und ist sonst nichts zu tun, gibt es keine Summe
                const unknown = workspace.stations.some((station) => station.unknown);
                workspace.count = withCount.length && !(unknown && sum === 0) ? sum : null;
                workspace.warn = workspace.stations.some((station) => station.warn && !station.info);
            });

            const setup = registry.allowed()
                .map((workspace) => ({ workspace, entries: (nav[workspace.route]?.entries || []).filter((entry) => entry.setup) }))
                .filter((group) => group.entries.length);

            return { workspaces: built, setup };
        },

        /**
         * Zählvertrag (4.18, DESIGN.md 7.45, Ordo admin-api.md 5.27): eine Anfrage für alle Stationen an `countsEndpoint`.
         * → { [stationId]: { todo, info, warn, count, source: 'server'|'none' } }; ohne Endpunkt oder bei Fehler {}.
         */
        loadServerCounts(stationIds) {
            if (!navSource?.countsEndpoint || !stationIds.length) {
                return Promise.resolve({});
            }
            const httpClient = Shopware.Application.getContainer('init').httpClient;
            const token = Shopware.Service('loginService')?.getToken?.();

            return httpClient.post(navSource.countsEndpoint, { stationIds }, { headers: { Authorization: `Bearer ${token}` } })
                .then((response) => (response.data && typeof response.data === 'object' ? response.data : {}))
                .catch(() => ({}));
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

        // ---- Shopware-Seiten im Rahmen (4.2) -----------------------------------------------------------------------------

        frames,

        /** Gerahmte Seite anmelden (registerFramedPage); gleiche Route ersetzt die frühere. */
        registerFrame(page) {
            const index = frames.findIndex((entry) => entry.route === page.route);
            if (index >= 0) {
                frames.splice(index, 1, page);
            } else {
                frames.push(page);
            }
            frameListeners.forEach((listener) => listener());
        },

        /** Anmeldung der gerahmten Seite zu einem Routennamen (auch Kind-Route) oder null. */
        framedPage: frameOf,

        /**
         * Erscheint diese Route im Rahmen? → Anmeldung (registerFramedPage) oder null. Immer für Arbeitsplatz-Benutzer und im
         * Akten-Fenster; sonst (Chef, Admin), wenn sie aus einem Arbeitsplatz geöffnet wurde (Merker im Tab) oder `?ldd=frame`.
         */
        frameFor(route) {
            const page = frameOf(route?.name);
            if (!page) {
                return null;
            }
            const query = route.query || {};
            if (query.ldd === 'full' && registry.canFullView()) {
                return null;
            }
            if (registry.isWorkspaceOnly() || isFileWindow() || query.ldd === 'frame' || isWindowQuery(query)) {
                return page;
            }

            return frameState.on ? page : null;
        },

        /** Merker im Tab: { on, station, ws, workspace } (Station und Arbeitsplatz, aus denen die Akte geöffnet wurde). */
        frameState() {
            return frameState;
        },

        setFrameState(state) {
            frameState = { ...frameState, ...state };
            writeFrameState(frameState);
            frameListeners.forEach((listener) => listener());
        },

        onFrameChange(listener) {
            frameListeners.add(listener);

            return () => frameListeners.delete(listener);
        },

        /** Darf der Benutzer die volle Shopware-Ansicht? Admins, Nicht-Arbeitsplatz-Benutzer und wer ein `backendPrivilege` hat. */
        canFullView() {
            return !registry.isWorkspaceOnly();
        },

        // ---- Startseiten-Kacheln (4.2) -----------------------------------------------------------------------------------

        homeTiles,

        registerHomeTile(tile) {
            homeTiles.set(tile.key, tile);
        },

        /** Kacheln, die der Benutzer sehen darf; `stationTypes` = Typen der Stationen des Arbeitsplatzes (null = Gesamt-Startseite). */
        availableHomeTiles(stationTypes = null) {
            return [...homeTiles.values()]
                .filter((tile) => can(tile.privilege))
                .filter((tile) => {
                    if (stationTypes === null) {
                        return tile.overall !== false;
                    }

                    return (tile.stationTypes || []).some((key) => stationTypes.includes(key));
                })
                .sort((a, b) => (a.order ?? 100) - (b.order ?? 100));
        },

        /** Inhalte der Kacheln: { [key]: { value, unit?, state?, text?, to?, items? } | { error: true } }; Fehler einzelner bleiben einzeln. */
        async loadHomeTiles(keys, context = {}) {
            const result = {};
            await Promise.all(keys.map((key) => {
                const tile = homeTiles.get(key);
                if (!tile || typeof tile.load !== 'function') {
                    return null;
                }

                return Promise.resolve()
                    .then(() => tile.load(context))
                    .then((data) => {
                        result[key] = data || {};
                    })
                    .catch(() => {
                        result[key] = { error: true };
                    });
            }));

            return result;
        },

        /**
         * Startseiten-Kennzahlen vom Server (4.2, `homeEndpoint` aus registerStationNav): { sections, stationTiles } oder null.
         * Kachel = { key, plugin, label, value, format?, unit?, state?, hint?, compare?, rows?, series?, to? } (DESIGN.md 7.23).
         */
        loadHome(workspaceId = null) {
            if (!navSource?.homeEndpoint) {
                return Promise.resolve(null);
            }
            const httpClient = Shopware.Application.getContainer('init').httpClient;
            const token = Shopware.Service('loginService')?.getToken?.();

            return httpClient.get(navSource.homeEndpoint, {
                params: workspaceId ? { workspaceId } : {},
                headers: { Authorization: `Bearer ${token}` },
            })
                .then((response) => response.data || null)
                .catch(() => null);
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
            // Ordo entscheidet (4.2, Vertrag 1.25): stations/mine liefert fullBackend (Shop-Admin, Chef = true). Eingerichtet und false:
            // nur Arbeitsplätze, auch wenn der Benutzer weitere Shopware-Rechte hat; true: volle Administration.
            const data = stationCache.user === userId() ? stationCache.data : null;
            if (data && typeof data.fullBackend === 'boolean') {
                if (data.fullBackend) {
                    return false;
                }
                if (data.configured) {
                    return true;
                }
            }
            // Chef-Recht (4.2): wer es hat, sieht die volle Shopware-Administration
            const backend = [...workspaces, ...frames].map((entry) => entry.backendPrivilege).filter(Boolean);
            if (backend.some((privilege) => keys.includes(privilege))) {
                return false;
            }
            return keys.some(belongs) && keys.every((key) => belongs(key) || foreignAllowed(key));
        },

        /** Ziel des Guards für eine Route: true (bleiben) oder die Route des ersten erlaubten Arbeitsplatzes. */
        target(to) {
            const name = String(to?.name || '');
            // Leere Einstellungsübersicht („Keine Ergebnisse gefunden“): dieselbe Rechte-Seite wie bei anderen Seiten ohne Recht
            if ((name === 'sw.settings.index' || name.startsWith('sw.settings.index.')) && !registry.isWorkspaceOnly() && emptySettings()) {
                return { name: 'sw.privilege.error.index' };
            }
            // „Keine Berechtigung“ entscheidet frameOf (privilegeNotice): von einer eigenen Seite bleibt sie mit Hinweiszeile stehen
            if (!name || OPEN_ROUTES.test(name) || isOwnRoute(name) || !registry.isWorkspaceOnly()) {
                return true;
            }
            const home = registry.home();

            return home ? { name: home.route } : true;
        },
    };

    /**
     * Gerahmte Seiten (4.2): Merker setzen und löschen, nicht freigegebene Reiter umleiten. → undefined (weiter) oder ein Ziel.
     * Merker an: Wechsel aus einem Arbeitsplatz (oder `?ldd=frame`, `?station=`) in eine gerahmte Seite; Station und Arbeitsplatz aus
     * `?station=&ws=` (bleiben beim Reiterwechsel). Merker aus: Wechsel in eine andere Shopware-Seite oder `?ldd=full`.
     */
    function frameStep(to, from) {
        if (PRIVILEGE_ERROR.test(String(to?.name || ''))) {
            privilegeNotice = !!from?.name && !OPEN_ROUTES.test(String(from.name)) && isOwnRoute(from.name);

            return undefined;
        }
        const page = frameOf(to?.name);
        const query = to?.query || {};
        if (page) {
            const fromWorkspace = isWorkspaceRoute(from?.name);
            if (query.ldd === 'full') {
                if (frameState.on) {
                    registry.setFrameState({ on: false });
                }
            } else if (fromWorkspace || query.ldd === 'frame' || isWindowQuery(query) || query.station) {
                const source = query.station ? query : (fromWorkspace ? (from.query || {}) : {});
                const next = { on: true, workspace: page.workspace };
                if (source.station || fromWorkspace) {
                    next.station = source.station ? String(source.station) : null;
                    next.ws = source.ws ? String(source.ws) : null;
                }
                const changed = !frameState.on || next.station !== undefined && (next.station !== frameState.station || next.ws !== frameState.ws);
                if (changed) {
                    registry.setFrameState(next);
                }
            }
            const framed = registry.frameFor(to);
            const tabs = framed?.tabs;
            if (framed && Array.isArray(tabs) && tabs.length && to.name !== page.route && !tabs.includes(to.name)) {
                return { name: tabs[0], params: to.params, query: to.query };
            }

            return undefined;
        }
        if (frameState.on && to?.name && !isWorkspaceRoute(to.name) && !OPEN_ROUTES.test(String(to.name))) {
            registry.setFrameState({ on: false, station: null, ws: null });
        }

        return undefined;
    }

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
        router.beforeEach((to, from) => frameStep(to, from) ?? registry.target(to));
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
        (existing?.frames || []).forEach((page) => registry.registerFrame(page));
        if (existing?.setups instanceof Map) {
            existing.setups.forEach((setup) => registry.registerSetup(setup));
        }
        if (existing?.homeTiles instanceof Map) {
            existing.homeTiles.forEach((tile) => registry.registerHomeTile(tile));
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
 *       counts: (stations) => Promise<{ [stationId]: { count, warn?, info? } }>,                               // EINE Abfrage für alle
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
 * @param {Function} [type.counts]          `(stations) => Promise<{ [stationId]: { count, warn?, info? } }>`, läuft alle 60 s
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
 * Server-Antwort (5.27) auf die Anzeige abbilden: „zu tun“ hervorgehoben; ist nichts zu tun, steht die Info-Zahl grau;
 * `todo: null` = unbekannt (Strich, nie 0).
 */
function applyServerCount(station, answer, viewOnly) {
    const known = answer.todo !== null && answer.todo !== undefined;
    const todo = Number(answer.todo || 0);
    const info = Number(answer.info || 0);
    station.unknown = !known && !(viewOnly && info > 0);
    if (viewOnly) {
        station.count = station.unknown ? null : todo + info;
        station.info = true;
        station.warn = false;

        return;
    }
    station.info = todo === 0 && info > 0;
    station.count = known ? (station.info ? info : todo) : null;
    station.warn = known && todo > 0 && Number(answer.warn || 0) > 0;
}

/**
 * Einrichtung eines Plugins anmelden (4.19, DESIGN.md 7.48). `mainMenuEntry` ruft das auf; Plugins brauchen es nicht selbst.
 * @param {{ plugin: string, route: string, label: string, icon?: string, privilege?: string }} setup
 */
export function registerSetupPage(setup) {
    if (setup?.plugin && setup.route) {
        ensureRegistry().registerSetup(setup);
    }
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
 * @param {string} [source.setupPrivilege] 4.4: Recht dafür (z. B. 'ld_ordo.station_setup'); ohne Recht kein Eintrag in der Leiste
 * @param {string} [source.countsEndpoint] 4.18: Admin-API-Pfad (POST `{ stationIds }`) des Zählvertrags (7.45, Ordo 5.27): eine Anfrage
 *                                    für alle Stationen; `counts(stations)` eines Typs nur noch für Stationen mit `source: 'none'`
 * @param {string} [source.homeEndpoint] 4.2: Admin-API-Pfad (GET, `?workspaceId=`) der Startseiten-Kennzahlen (Ordo-Vertrag 1.25):
 *                                    { sections: [{ key, label, tiles: [Kachel] }], stationTiles: { [stationId]: [Kachel] } }
 */
export function registerStationNav(source) {
    if (!source || (!source.endpoint && typeof source.load !== 'function')) {
        return;
    }
    ensureRegistry().setNavSource({ homeRoute: null, setupRoute: null, setupPrivilege: null, ...source });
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
 * @param {string} [options.setupPrivilege] 4.4: Recht für die Einrichtungseinträge (`setup: true`) in der Leiste, z. B. 'ld_opus.admin'.
 *                                          Ohne Angabe gilt `editPrivilege`; wer nur ansehen darf, sieht keine Einrichtung. Ein Eintrag kann
 *                                          mit `privilege` bzw. `setupPrivilege` ein eigenes Recht verlangen.
 * @param {string} [options.setupTitle]     4.4: Name des Arbeitsplatzes unter „Einrichtung“ (z. B. 'ld-opus.setup.title' = „Opus“), damit dort
 *                                          kein Arbeitsplatzname wie „Opus · Produktion“ steht
 * @param {Function} [options.counts]       `() => Promise<{ [entryName]: { count, warn?, info? } }>`: Zähler und Warnton je Eintrag in einer Abfrage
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
        setupPrivilege: null,
        setupTitle: null,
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

/**
 * Shopware-Seite im Arbeitsplatz-Rahmen (4.2, DESIGN.md 7.22), zuerst die Bestellansicht als Akte (Ordo). Shopware-Hauptmenü, Suchleiste,
 * Zurück-Knopf und nicht freigegebene Reiter und Karten sind ausgeblendet; links die Leiste, oben der Pfad. Die Seite selbst bleibt
 * Shopware-Kern (Speichern, Belege, Adressen, Modale).
 *
 *   registerFramedPage({
 *       route: 'sw.order.detail',                 // samt Kind-Routen
 *       workspace: 'ld.ordo.workspace',           // in dessen Rahmen (Leiste, Pfad, Nur ansehen)
 *       tabs: ['sw.order.detail.general', 'sw.order.detail.details', 'sw.order.detail.documents'],
 *       cards: null,                              // erlaubte Karten als CSS-Selektoren; null = alle
 *       hide: [],                                 // weitere Teile zum Ausblenden (CSS-Selektoren)
 *       allowedForeign: ['order.viewer', 'order.editor'],
 *       backendPrivilege: null,                   // Chef-Recht: wer es hat, sieht die volle Administration
 *       title: (route) => Promise<string>,       // Aktentitel im Pfad, z. B. „Bestellung 10023“
 *       icon: 'regular-shopping-bag',
 *   });
 *
 * @param {object} options
 * @param {string} options.route
 * @param {string} [options.workspace]
 * @param {string[]} [options.tabs]          erlaubte Kind-Routen (Reiter); andere sind ausgeblendet, ein Aufruf leitet auf die erste
 * @param {string[]|null} [options.cards]    nur diese Karten (Selektor passt auf die Karte oder ein Element darin); null = alle
 * @param {string[]} [options.hide]          zusätzlich ausblenden
 * @param {string[]} [options.allowedForeign] Rechte, die Arbeitsplatz-Benutzer dafür haben dürfen (Guard, 7.12)
 * @param {string} [options.backendPrivilege] Chef-Recht für die volle Shopware-Ansicht
 * @param {Function} [options.title]         `(route) => string | Promise<string>`
 * @param {string} [options.label]           Snippet-Schlüssel oder Text, solange der Titel lädt
 * @param {string} [options.icon]
 * @param {boolean} [options.newWindow]       Knopf „Neues Fenster“ (Vorgabe true)
 * @param {string[]} [options.keepTabs]       wie `tabs`
 */
export function registerFramedPage(options) {
    if (!options || !options.route) {
        return;
    }
    const { keepTabs, ...rest } = options;
    ensureRegistry().registerFrame({
        plugin: 'LdOpus',
        workspace: null,
        tabs: keepTabs || null,
        newWindow: true,
        cards: null,
        hide: [],
        allowedForeign: [],
        backendPrivilege: null,
        title: null,
        label: null,
        icon: 'regular-file-text',
        ...rest,
    });
}

/** Gleichbedeutend mit registerFramedPage (Name aus dem Ordo-Vorschlag; `keepTabs` = `tabs`). */
export const registerFramedRoute = registerFramedPage;

/**
 * Kachel für die Startseiten anmelden (4.2, DESIGN.md 7.23). Kacheln stehen neben den Zählerkacheln der Stationen; der Benutzer wählt
 * und ordnet sie in „Kacheln anpassen“ (user_config, Kachel-ID `tile:<key>`).
 *
 *   registerHomeTile({
 *       key: 'ordo.late', label: 'ld-ordo.tile.late', icon: 'regular-clock', privilege: 'ld_ordo.viewer',
 *       stationTypes: ['list:ld.ordo.workspace/chef'],   // auch auf der Startseite jedes Arbeitsplatzes mit so einer Station
 *       overall: true,                                    // auf der Gesamt-Startseite (Vorgabe true)
 *       size: 'small',                                    // 'small' | 'wide' (doppelt breit, für Listen)
 *       load: (context) => Promise<{ value, unit?, state?: 'ok'|'warn'|'err', text?, to?, items?: [{ label, value?, to? }] }>,
 *   });
 *
 * `context` = { workspaceId } (null = Gesamt-Startseite). Eine Kachel lädt beim Öffnen und höchstens einmal je Minute.
 */
export function registerHomeTile(tile) {
    if (!tile || !tile.key) {
        return;
    }
    ensureRegistry().registerHomeTile({ plugin: 'LdOpus', size: 'small', overall: true, stationTypes: [], order: 100, ...tile });
}

/** Läuft diese Seite im Akten-Fenster (schlank, ohne Leiste)? */
export function isFileWindow() {
    return typeof window.name === 'string' && window.name === FILE_WINDOW;
}

/** Akte (Route) im schlanken Fenster öffnen; ein offenes Akten-Fenster wird wiederverwendet (zweiter Bildschirm). */
export function openFileWindow(to) {
    const router = routerInstance();
    if (!router || !to) {
        return null;
    }
    const location = typeof to === 'string' ? to : { ...to, query: { ...(to.query || {}), ldd: 'window' } };
    const { href } = router.resolve(location);
    const target = window.open(href, FILE_WINDOW, WINDOW_FEATURES);
    target?.focus();

    return target;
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
