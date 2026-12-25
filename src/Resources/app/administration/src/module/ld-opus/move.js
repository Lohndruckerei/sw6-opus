import { apiClient, apiError } from '../../ld-admin-design/api';
import { moveClient } from '../../ld-admin-design/move';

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
            if (path !== '/move') {
                return api.post(path, {}); // /move/{moveId}/undo
            }
            const reason = [reasons.find((item) => item.id === body.reasonId)?.label, body.text].filter(Boolean).join(': ');
            try {
                const { moveId } = await api.post('/move', {
                    toStationId: body.toStationId, reason: reason || null, confirmWarnings: !!body.confirmWarnings,
                });

                return { results: [{ positionId: jobId, ok: true, moveId }] };
            } catch (error) {
                // Warnung, die beim Öffnen noch nicht da war: ldd-move fragt im selben Fenster nach
                if (apiError(error).code === 'OPUS__MOVE_WARNING') {
                    error.response.data.errors[0].code = 'LD_ORDO__MOVE_WARNING';
                }
                throw error;
            }
        },
    };
}
