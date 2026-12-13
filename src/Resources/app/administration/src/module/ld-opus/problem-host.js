/**
 * 0.18 (Ordo-Vertrag 1.22, 5.13.3): „Problem melden“ gibt es nur einmal, als Opus-Dialog. Ordos Seitenleiste ruft ihn über den
 * Handler `opus.problem` des Stationstyps `opus.station` auf (registerStationType … actions), auch aus der Shopware-
 * Bestellansicht. Der Dialog hängt einmal an der Administration (lu-problem-host, Override von sw-admin) und meldet sich hier an.
 * Reine Funktionen ohne Shopware, damit sie sich testen lassen.
 */

let host = null;

/** lu-problem-host meldet sich beim Erzeugen an und beim Entfernen ab. */
export function setProblemHost(component) {
    host = component;
}

export function clearProblemHost(component) {
    if (host === component) {
        host = null;
    }
}

/** `opus:step:<id>` → Schritt-ID (32 Hex), sonst null. */
export function stepIdOf(stepKey) {
    const match = /^opus:step:([0-9a-f]{32})$/.exec(String(stepKey || ''));
    return match ? match[1] : null;
}

/**
 * Dialog öffnen; Promise löst nach dem Schließen auf: true = gemeldet, false = abgebrochen oder nicht möglich (Hinweis
 * kam schon); danach lädt Ordo die Leiste neu. Ohne Host (z. B. alte Administration) null: der Aufrufer öffnet dann die
 * Akte in Opus.
 *
 * @param {{stepKey: string, positionId?: string, ordoOrderId?: string}} context
 */
export function openProblem(context) {
    if (!host || !stepIdOf(context?.stepKey)) {
        return Promise.resolve(null);
    }
    return host.open(context);
}

/** Arbeitsplätze aus Ordos Knöpfen (GET order/{id}/actions → positions[positionId].actions[key problem].options.workspaces). */
export function workspacesFromActions(data, positionId) {
    const actions = data?.positions?.[positionId]?.actions || [];
    const problem = actions.find((action) => action.key === 'problem');
    return Array.isArray(problem?.options?.workspaces) ? problem.options.workspaces.filter((w) => w && w.id && w.name) : [];
}
