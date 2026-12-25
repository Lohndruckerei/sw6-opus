import { apiClient, apiError } from '../../ld-admin-design/api';
import { moveClient } from '../../ld-admin-design/move';
import opusApi from './service/opus-api';

/**
 * Props für `ldd-move` bzw. `ldd-station-actions :move` (DESIGN.md 7.51). null = kein Knopf.
 *
 * - Normaler Auftrag: über die Ordo-Position (Vertrag 0.31.1, `ordoPositionId`)
 * - Ersatz-Auftrag (ND, REKLA) ohne Ordo-Position: dasselbe Fenster, die Ziele kommen von Opus (Vertrag 0.31.2). Nur am Schritt, an dem
 *   der Auftrag liegt (`isCurrent`).
 */
export function moveProps(positionId, job, canWork, isCurrent = false) {
    if (!canWork) {
        return null;
    }
    if (positionId) {
        return { positionIds: [positionId], labels: { [positionId]: job.jobNumber } };
    }

    return job.kind && isCurrent
        ? { positionIds: [job.id], labels: { [job.id]: job.jobNumber }, client: replacementClient(job.id) }
        : null;
}

/** Warnung von Opus so weitergeben, wie die Vorlage sie von Ordo kennt: Sie fragt im selben Fenster nach. */
function warned(request) {
    return request.catch((error) => {
        if (apiError(error).code === 'OPUS__MOVE_WARNING') {
            error.response.data.errors[0].code = 'LD_ORDO__MOVE_WARNING';
        }
        throw error;
    });
}

const clients = new Map();

/** Quelle für `ldd-move`: spricht wie Ordos Verschiebe-API, fragt aber Opus. Je Auftrag dieselbe Instanz (stabile Prop). */
function replacementClient(jobId) {
    if (!clients.has(jobId)) {
        clients.set(jobId, createClient(jobId));
    }

    return clients.get(jobId);
}

function createClient(jobId) {
    const api = apiClient(`/_action/ld-opus/job/${jobId}`);
    let reasons = [];

    return {
        /** Ziele von Opus, Gründe von Ordo (dieselben wie sonst); ohne Gründe bleibt das Textfeld. */
        get: async (path, options = {}) => {
            const [targets, answer] = await Promise.all([
                api.get('/move-targets'),
                moveClient().get('/move/reasons', { params: options.params || {} }).catch(() => ({})),
            ]);
            reasons = answer.reasons || [];

            return { ...targets, reasons };
        },
        post: async (path, body) => {
            if (path.endsWith('/undo')) {
                return api.post(path, {}); // /move/{moveId}/undo
            }
            if (path.endsWith('/return')) {
                return warned(api.post('/return', { confirmWarnings: !!body?.confirm })
                    .then(({ moveId }) => ({ results: [{ positionId: jobId, ok: true, moveId }] })));
            }
            const reason = [reasons.find((item) => item.id === body.reasonId)?.label, body.text].filter(Boolean).join(': ');

            return warned(api.post('/move', { toStationId: body.toStationId, reason: reason || null, confirmWarnings: !!body.confirmWarnings })
                .then(({ moveId }) => ({ results: [{ positionId: jobId, ok: true, moveId }] })));
        },
    };
}

/** Kennung einer Karte im Werkzeugkasten: Ordo-Position, sonst der Auftrag selbst (Ersatz) */
export const moveId = (item) => item.ordoPositionId || item.job.id;

/** Kennung für „alle markierten“ bei „Zurückgeben“ */
export const ALL = 'all';
const AUTO = 'opus:auto';
/** Bewegungen dieser Sitzung für „Rückgängig“: Vorgang → [{ jobId, from, to }] (im Ganzen zurück) bzw. moveId → Quelle */
const relocated = new Map();

/**
 * Quelle für den Werkzeugkasten der Sammelleiste (mehrere markierte Karten). Verbindet zwei Wege in einem Fenster:
 * - Gleiche Arbeit, andere Maschine: Opus, auch für Ersatz-Aufträge; Sammelformen bleiben zusammen, „Automatisch“ wählt je Auftrag
 *   die nächste passende Maschine. Nur mit dem Recht am Produktionsweg (`canRelocate`).
 * - Alle übrigen Ziele: Ordo, wenn jede markierte Karte eine Ordo-Position hat.
 */
export function bulkClient({ stationId, items, canRelocate, tc }) {
    const ids = items.map(moveId);
    const byOrdo = items.every((item) => item.ordoPositionId);
    let steps = [];
    let machines = new Map();
    let reasons = [];

    const loadSteps = async () => {
        const all = (await opusApi.relocatePreview(stationId)).steps;
        const marked = new Set(items.map((item) => item.stepId));
        const gangs = new Set(all.filter((s) => s.gangId && marked.has(s.stepId)).map((s) => s.gangId));
        steps = all.filter((s) => marked.has(s.stepId) || gangs.has(s.gangId));
        machines = new Map();
        steps.forEach((step) => step.machines.forEach((m) => {
            const entry = machines.get(m.station.id) || { machine: m, count: 0, issues: new Map() };
            entry.count += 1;
            m.issues.forEach((issue) => entry.issues.set(issue.message, (entry.issues.get(issue.message) || 0) + 1));
            machines.set(m.station.id, entry);
        }));
    };

    const machineGroup = () => {
        const extra = steps.length - items.filter((item) => steps.some((s) => s.stepId === item.stepId)).length;
        const hint = extra > 0 ? tc('ld-opus.relocate.gangAdded', extra, { n: extra }) : null;
        const target = (id, name, waiting, warnings) => ({
            stationId: id, name, workspaceName: null, waiting, enabled: true, blocked: null, hint,
            warning: warnings.length ? { code: 'unsuitable', text: warnings.join(' ') } : null,
        });
        const targets = [];
        if (steps.some((s) => s.suggestedStationId)) {
            const left = steps.filter((s) => !s.suggestedStationId).length + items.filter((item) => !steps.some((s) => s.stepId === item.stepId)).length;
            targets.push(target(AUTO, tc('ld-opus.relocate.auto'), null, left ? [tc('ld-opus.relocate.noMachine', left, { n: left })] : []));
        }
        machines.forEach(({ machine, count, issues }, id) => {
            const warnings = [...issues].map(([message, n]) => tc('ld-opus.relocate.issue', n, { n, message }));
            const all = Math.max(steps.length, items.length);
            if (count < all) {
                warnings.push(tc('ld-opus.relocate.notForAll', count, { n: count, all }));
            }
            targets.push(target(`opus:${id}`, machine.station.name, machine.waiting, warnings));
        });

        return targets.length ? { key: 'same', label: tc('ld-opus.relocate.group'), targets } : null;
    };

    const relocate = async (toStationId, reason, confirmed) => {
        if (!steps.length) {
            await loadSteps(); // Liste wurde bei offenem Fenster neu geladen
        }
        const targetOf = (step) => (toStationId === AUTO ? step.suggestedStationId : toStationId.slice(5));
        const moves = steps.filter((s) => s.machines.some((m) => m.station.id === targetOf(s))).map((s) => ({
            stepId: s.stepId, toStationId: targetOf(s), expectedRevision: s.revision,
            // nur, was im Fenster als Warnung stand und bestätigt ist
            ...(confirmed && !s.machines.find((m) => m.station.id === targetOf(s)).suitable ? { confirmUnsuitable: true } : {}),
        }));
        const { results } = moves.length ? await opusApi.relocate(stationId, moves, reason) : { results: [] };
        const id = `opus-${Date.now()}`;
        const done = results.filter((r) => r.result === 'moved').map((r) => r.stepId);
        relocated.set(id, moves.filter((m) => done.includes(m.stepId)).map((m) => {
            const step = steps.find((s) => s.stepId === m.stepId);

            return { stepId: m.stepId, jobId: step.job.id, from: stationId, to: m.toStationId };
        }));

        return {
            results: items.map((item) => {
                const result = results.find((r) => r.stepId === item.stepId);

                return result?.result === 'moved'
                    ? { positionId: moveId(item), ok: true, moveId: id }
                    : { positionId: moveId(item), ok: false, error: result?.message || tc('ld-opus.relocate.stays') };
            }),
        };
    };

    /** Zurück an diese Station: je Zielmaschine ein Aufruf, Mitglieder einer Sammelform zusammen */
    const undoRelocate = async (id) => {
        const moves = relocated.get(id) || [];
        relocated.delete(id);
        const home = moves[0]?.from;
        const failed = [];
        for (const from of new Set(moves.map((m) => m.to))) {
            const mine = moves.filter((m) => m.to === from);
            const there = (await opusApi.relocatePreview(from)).steps.filter((s) => s.machines.some((m) => m.station.id === home));
            // ein begonnener Schritt bekam am Ziel einen neuen: dann der erste dieses Auftrags
            const back = mine.map((m) => there.find((s) => s.stepId === m.stepId) || there.find((s) => s.job.id === m.jobId)).filter(Boolean);
            const { results } = back.length ? await opusApi.relocate(from, back.map((s) => ({
                stepId: s.stepId, toStationId: home, expectedRevision: s.revision, confirmUnsuitable: true,
            }))) : { results: [] };
            failed.push(...results.filter((r) => r.result !== 'moved').map((r) => r.message));
            if (back.length < mine.length) {
                failed.push(tc('ld-opus.relocate.undoGone'));
            }
        }
        if (failed.length) {
            throw { response: { status: 409, data: { errors: [{ code: 'OPUS__MOVE_NOT_POSSIBLE', detail: failed.join(' ') }] } } };
        }
    };

    const clientOf = (item) => (item.ordoPositionId ? moveClient() : replacementClient(item.job.id));

    const targets = async (body) => {
        const [plan, ordo, answer] = await Promise.all([
            canRelocate ? loadSteps().then(() => true) : false,
            byOrdo ? moveClient().post('/move-targets', { ...body, positionIds: ids }) : null,
            byOrdo ? {} : moveClient().get('/move/reasons', {}).catch(() => ({})),
        ]);
        reasons = ordo?.reasons || answer.reasons || [];
        const own = plan ? machineGroup() : null;
        const others = ordo?.movable ? ordo.groups.filter((group) => !own || group.key !== 'same') : [];
        const groups = [...others.filter((g) => g.key === 'back'), ...(own ? [own] : []), ...others.filter((g) => g.key !== 'back')];

        return {
            movable: groups.length > 0,
            reason: groups.length ? null : (ordo?.reason || { code: 'replacement', text: tc('ld-opus.mark.single') }),
            source: ordo?.source || null, groups, reasons, moveIn: null,
        };
    };

    return {
        // eine einzelne Karte fragt mit GET, mehrere mit POST
        get: () => targets({}),
        post: async (path, body = {}) => {
            if (path === '/move-targets') {
                return targets(body);
            }
            if (path === '/move') {
                if (!String(body.toStationId).startsWith('opus:')) {
                    return moveClient().post(path, body);
                }

                return relocate(body.toStationId, [reasons.find((r) => r.id === body.reasonId)?.label, body.text].filter(Boolean).join(': ') || null, !!body.confirmWarnings);
            }
            if (path === `/position/${ALL}/return`) {
                const results = [];
                for (const item of items) {
                    const id = moveId(item);
                    try {
                        const answer = await clientOf(item).post(`/position/${id}/return`, body);
                        (answer.results || []).forEach((r) => {
                            results.push(r);
                            if (r.moveId) {
                                relocated.set(r.moveId, clientOf(item));
                            }
                        });
                    } catch (error) {
                        const { code, detail } = apiError(error);
                        // Rückfrage nur, solange noch nichts bewegt ist; danach steht der Satz am Auftrag
                        if (code === 'LD_ORDO__MOVE_WARNING' && !results.some((r) => r.ok)) {
                            throw error;
                        }
                        results.push({ positionId: id, ok: false, error: detail || tc('ld-opus.errors.action') });
                    }
                }

                return { results };
            }
            const undo = path.match(/^\/move\/(.+)\/undo$/)?.[1];
            if (undo?.startsWith('opus-')) {
                return undoRelocate(undo);
            }

            return (relocated.get(undo) || moveClient()).post(path, body);
        },
    };
}
