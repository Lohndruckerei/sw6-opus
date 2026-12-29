/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Admin-API-Helfer für alle Plugins (ab 4.4, DESIGN.md 7.26, Korrektur AD1): Header, Fehlertext, Meldungen.
 *
 *   import { apiClient, apiError, notifyApiError, notifySuccess } from '../../ld-admin-design/api';
 *   const api = apiClient('/_action/ld-proba');
 *   const data = await api.get('/artwork/123');          // Antwort-Daten (axios data)
 *   try { await api.post('/artwork/123/release', { reason }); notifySuccess(this.$tc('…released')); }
 *   catch (error) { notifyApiError(error, this.$tc('…releaseError')); }
 *
 * - `authHeaders()` ersetzt die Kopien in Opus, Ordo und Proba: Token und **Sprache der Oberfläche** (`sw-language-id` aus
 *   `session.languageId`), damit Texte vom Server (Fehler, Textbausteine) in der Sprache des Benutzers kommen.
 * - `apiError(error)` liefert immer `{ status, code, detail, meta, timeout }`, auch bei Netzfehlern (status 0).
 *   `timeout: true` (4.25.9): Zeitüberschreitung, der Server arbeitet vielleicht noch. Nicht einfach wiederholen.
 * - Meldungen nur über `notifySuccess`/`notifyError` bzw. die Shopware-Mixins; **eine** Erfolgsmeldung je Aktion (7.26).
 */

// Shopware.Snippet.t ab 6.7 (tc ist dort veraltet); ohne Snippet-Dienst bleibt der Schlüssel stehen
function snippet(key) {
    return (Shopware.Snippet?.t || Shopware.Snippet?.tc)?.(key) ?? key;
}

function httpClient() {
    return Shopware.Application.getContainer('init').httpClient;
}

/** Sprache der Oberfläche (nicht die Inhaltssprache des Kontexts). */
export function languageId() {
    return Shopware.Store.get('session')?.languageId || Shopware.Context.api.languageId;
}

/** Header für eigene Admin-API-Aufrufe: Bearer-Token, JSON und Sprache der Oberfläche. `extra` ergänzt bzw. überschreibt. */
export function authHeaders(extra = {}) {
    return {
        Accept: 'application/json',
        Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
        'Content-Type': 'application/json',
        'sw-language-id': languageId(),
        ...extra,
    };
}

/**
 * Kleiner Client für einen Pfad-Präfix, z. B. `apiClient('/_action/ld-ordo')`. Methoden get, post, patch, put, delete geben
 * `data` der Antwort zurück; `options` geht an axios (z. B. `{ params }`, `{ responseType: 'blob' }`, eigene `headers`).
 */
export function apiClient(prefix = '') {
    const call = (method, path, body, options = {}) => {
        const config = { ...options, headers: authHeaders(options.headers || {}) };
        const url = prefix + path;
        const request = ['get', 'delete'].includes(method)
            ? httpClient()[method](url, config)
            : httpClient()[method](url, body ?? {}, config);

        return request.then((response) => response.data);
    };

    return {
        get: (path, options) => call('get', path, null, options),
        post: (path, body, options) => call('post', path, body, options),
        patch: (path, body, options) => call('patch', path, body, options),
        put: (path, body, options) => call('put', path, body, options),
        delete: (path, options) => call('delete', path, null, options),
    };
}

/** Erster Fehler einer Antwort als `{ status, code, detail, meta, timeout }` (Shopware `{ errors: [...] }`, `{ message }` oder Netzfehler). */
export function apiError(error) {
    const response = error?.response;
    const data = response?.data || {};
    const first = (Array.isArray(data.errors) && data.errors[0]) || {};
    // Shopware bricht Admin-Anfragen nach 30 s ab; ohne Antwort heißt das nicht, dass nichts passiert ist
    const timeout = !response && ['ECONNABORTED', 'ETIMEDOUT'].includes(error?.code);
    // Statt des axios-Texts („Network Error“) der Satz der Vorlage; eigene Fehler ohne Antwort behalten ihren Text (4.25.10)
    let message = error?.message;
    if (timeout) {
        message = snippet('ldd-design.api.timeout');
    } else if (!response && error?.code === 'ERR_NETWORK') {
        message = snippet('ldd-design.api.offline');
    }

    return {
        status: response?.status ?? 0,
        code: first.code || data.code || null,
        detail: first.detail || first.title || data.message || message || '',
        meta: first.meta || {},
        timeout,
    };
}

/**
 * Fehlertext für den Benutzer: Text vom Server, sonst `fallback`. Bei Rechten (403) und Netzfehlern (0) feste Sätze aus der
 * Vorlage, damit der Benutzer weiß, was zu tun ist (7.9): „Keine Berechtigung …“, „Keine Verbindung …“, bei
 * Zeitüberschreitung „Der Server braucht länger …“.
 */
export function apiErrorText(error, fallback = '') {
    const failure = apiError(error);
    if (failure.status === 403) {
        return failure.detail && failure.code && !/^FRAMEWORK__/.test(failure.code) ? failure.detail : snippet('ldd-design.api.forbidden');
    }
    if (failure.status === 0) {
        return snippet(failure.timeout ? 'ldd-design.api.timeout' : 'ldd-design.api.offline');
    }

    return failure.detail || fallback || snippet('ldd-design.api.failed');
}

function notificationStore() {
    try {
        return Shopware.Store.get('notification');
    } catch {
        return null;
    }
}

/** Erfolgsmeldung (grün, schließt selbst). Pro Aktion genau eine, gesendet von der Komponente, die die Aktion ausgelöst hat. */
export function notifySuccess(message, title = null) {
    return notificationStore()?.createNotification?.({ variant: 'success', message, ...(title ? { title } : {}) });
}

/** Fehlermeldung (rot). */
export function notifyError(message, title = null) {
    return notificationStore()?.createNotification?.({ variant: 'error', message, ...(title ? { title } : {}) });
}

/** Fehler einer API-Antwort melden: Text nach `apiErrorText`, gibt `apiError(error)` zurück (für 409 usw.). */
export function notifyApiError(error, fallback = '') {
    notifyError(apiErrorText(error, fallback));

    return apiError(error);
}

/**
 * Gleiche Meldung nur einmal (7.26, Korrektur AD3): Shopware zeigt jede `createNotification` als eigene Einblendung. Lösen
 * mehrere Stellen für dieselbe Aktion dieselbe Meldung aus (Komponente, Dialog, Liste nach dem Neuladen), erschien sie bis zu
 * dreimal. Der Wächter verwirft eine Einblendung, wenn dieselbe Art, derselbe Titel und derselbe Text in den letzten
 * `windowMs` Millisekunden schon gezeigt wurden. Die Mitteilungszentrale (Glocke von Shopware) bleibt unberührt.
 * Einmal für alle Plugins (window.ldAdminNotifyOnce); index.js ruft das auf.
 */
export function installNotifyOnce(windowMs = 4000, attempt = 0) {
    if (window.ldAdminNotifyOnce) {
        return;
    }
    const store = notificationStore();
    if (!store || typeof store.createGrowlNotification !== 'function') {
        if (attempt < 20) {
            window.setTimeout(() => installNotifyOnce(windowMs, attempt + 1), 500);
        }

        return;
    }
    window.ldAdminNotifyOnce = true;
    const original = store.createGrowlNotification.bind(store);
    const recent = new Map();
    store.createGrowlNotification = (notification) => {
        const key = [notification?.variant, notification?.title, notification?.message].join('|');
        const now = Date.now();
        recent.forEach((at, seen) => (now - at > windowMs) && recent.delete(seen));
        if (recent.has(key)) {
            return undefined;
        }
        recent.set(key, now);

        return original(notification);
    };
}
