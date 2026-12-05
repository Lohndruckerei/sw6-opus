/**
 * Mitarbeiter mit ausschließlich Opus-Rechten sehen keine anderen Shopware-Bereiche (KONZEPT 3): Jede Admin-Route
 * außer der Arbeitsoberfläche und der Anmeldung führt sie dorthin. Das ist Bedienführung; die Daten schützt der
 * Server über die Rechte. Gleiches Muster wie Ordo (workspace-guard.js); beide Plugins bleiben unabhängig.
 */
const OPEN_ROUTES = /^(ld\.opus\.(workspace|job|shipping|setup|setupRule|metrics)|sw\.login\.|sw\.inactivity\.login|sw\.privilege\.error)/;

export function isOpusOnly() {
    const acl = Shopware.Service('acl');
    if (!acl || acl.isAdmin()) {
        return false;
    }
    // Rechte-Schlüssel (Bereich.Rolle), keine Entity-Rechte (entity:read)
    const keys = (acl.privileges || []).filter((privilege) => !privilege.includes(':'));
    return keys.some((key) => key.startsWith('ld_opus.')) && keys.every((key) => key.startsWith('ld_opus.'));
}

function target(to) {
    if (!to?.name || OPEN_ROUTES.test(String(to.name)) || !isOpusOnly()) {
        return true;
    }
    return { name: 'ld.opus.workspace' };
}

function routerInstance() {
    const root = Shopware.Application.getApplicationRoot?.();
    return root ? (root.config?.globalProperties?.$router || null) : null;
}

function check(router) {
    const redirect = target(router.currentRoute.value);
    if (redirect !== true) {
        router.replace(redirect);
    }
}

export function installWorkspaceGuard(attempt = 0) {
    const router = routerInstance();
    if (!router) {
        if (attempt < 400) {
            window.setTimeout(() => installWorkspaceGuard(attempt + 1), 50);
        }
        return;
    }
    router.beforeEach((to) => target(to));
    check(router);
    // Nach der Anmeldung kommen die Rechte erst mit dem Benutzer – dann die aktuelle Seite erneut prüfen
    Shopware.Store.get('session').$subscribe(() => check(router));
}
