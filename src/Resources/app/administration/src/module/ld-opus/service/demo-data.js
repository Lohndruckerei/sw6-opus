/**
 * Testdaten aus dem Vertrag (docs/contract/fixtures/admin/), solange die Admin-API der Produktion fehlt.
 * Wird nur nachgeladen, wenn der Server die Routen noch nicht kennt (opus-api.js).
 *
 * Aus den Beispielfällen entsteht ein kleines Modell mit vier Jobs; Zähler, Listen aller Stationen und Akten werden
 * daraus berechnet, Start/Fertig ändern es nach den Regeln des Vertrags (ready, Weiterschalten, Hinweis an den
 * nächsten Schritt, 409 bei verändertem Status). Alle Zeiten werden auf heute verschoben (Stand der Beispiele:
 * 30.11.2026), damit Ampel und „heute fertig“ stimmen. Nichts davon wird gespeichert.
 */
import stationsFixture from '../../../../../../../../docs/contract/fixtures/admin/stations.json';
import queueFixture from '../../../../../../../../docs/contract/fixtures/admin/queue-laminieren.json';
import jobFixture from '../../../../../../../../docs/contract/fixtures/admin/job-folie-laminat-freiform.json';

const FIXTURE_DAY = '2026-11-30';
const DAY_MS = 86400000;
const ID_PREFIX = '019600000000700080000000';

const clone = (value) => JSON.parse(JSON.stringify(value));

function localDay(date) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Alle Datumswerte um ganze Tage verschieben (Datum und Zeitpunkt mit Zeitzone). */
function shiftDates(value, days) {
    if (Array.isArray(value)) {
        return value.map((item) => shiftDates(item, days));
    }
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, shiftDates(item, days)]));
    }
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2})?$/.test(value)) {
        const [day, time] = value.split('T');
        const shifted = new Date(Date.parse(`${day}T00:00:00Z`) + days * DAY_MS).toISOString().slice(0, 10);
        return time ? `${shifted}T${time}` : shifted;
    }
    return value;
}

function opusError(status, code, detail, meta = {}) {
    return { status, code, detail, meta };
}

export function createDemo() {
    const today = localDay(new Date());
    const offset = Math.round((Date.parse(`${today}T00:00:00Z`) - Date.parse(`${FIXTURE_DAY}T00:00:00Z`)) / DAY_MS);

    const stationsData = shiftDates(clone(stationsFixture), offset);
    const queueData = shiftDates(clone(queueFixture), offset);
    const job1 = shiftDates(clone(jobFixture), offset);

    const stations = stationsData.stations;
    const byShort = Object.fromEntries(stations.map((station) => [station.shortName, station]));
    const brief = (station) => ({
        id: station.id, name: station.name, shortName: station.shortName, color: station.color, icon: station.icon,
    });
    const stationOf = (step) => stations.find((station) => station.id === step.station.id);

    const ruleLam = job1.steps[3].origin;
    const rulePlot = job1.steps[4].origin;
    const route = { type: 'route', ruleId: null, ruleName: null };

    // ---------- übrige Jobs aus den Listeneinträgen „Laminieren“ aufbauen ----------
    const workers = {
        DP: { type: 'user', name: 'Mia Prüfer', userId: `${ID_PREFIX}0000f001` },
        RIP: { type: 'user', name: 'Tom Rip', userId: `${ID_PREFIX}0000f002` },
        DR: { type: 'user', name: 'Lea Druck', userId: `${ID_PREFIX}0000f003` },
    };
    const minus = (iso, hours) => {
        const date = new Date(Date.parse(iso) - hours * 3600000);
        return iso.replace(/^.{19}/, `${localDay(date)}T${date.toTimeString().slice(0, 8)}`);
    };

    function synthesize(item) {
        const n = item.job.id.slice(-1);
        const plotter = item.nextStation?.shortName === 'SP';
        const route7 = ['DP', 'RIP', 'DR', 'LA', plotter ? 'SP' : 'SH', 'VP', 'VS'];
        const laWaiting = item.waitingSince;
        const steps = route7.map((short, index) => {
            const position = index + 1;
            const step = {
                id: `${ID_PREFIX}0000b${n}${String(position).padStart(2, '0')}`,
                position,
                station: brief(byShort[short]),
                status: 'waiting',
                ready: false,
                origin: short === 'LA' ? ruleLam : (short === 'SP' ? rulePlot : route),
                waitingSince: null,
                startedAt: null,
                startedBy: null,
                finishedAt: null,
                finishedBy: null,
                note: null,
                blockReason: null,
                allowedActions: [],
            };
            if (index < 3) {
                // frühere Schritte im Abstand von 1,5 Std. vor „Laminieren“, je 45 Min. Arbeit
                const finished = minus(laWaiting, (2 - index) * 1.5);
                Object.assign(step, {
                    status: 'done',
                    waitingSince: minus(finished, 1.25),
                    startedAt: minus(finished, 0.75),
                    startedBy: workers[short],
                    finishedAt: finished,
                    finishedBy: workers[short],
                });
            }
            if (short === 'LA') {
                Object.assign(step, {
                    status: item.status,
                    waitingSince: item.waitingSince,
                    startedAt: item.startedAt,
                    startedBy: item.startedBy,
                    finishedAt: item.finishedAt,
                    finishedBy: item.finishedBy,
                    note: item.note,
                });
            }
            if (index === 4 && item.status === 'done') {
                // 10049-1: nach Laminieren angehalten, weil der Kunde neue Daten schicken will (Datentausch mit Proba)
                Object.assign(step, { waitingSince: item.finishedAt, status: 'blocked', blockReason: 'Klärung Datentausch' });
            }
            return step;
        });
        const job = {
            ...clone(item.job),
            currentStepId: null,
            createdAt: steps[0].waitingSince,
            finishedAt: null,
            steps,
            log: [],
        };
        steps.filter((step) => step.startedAt).forEach((step) => {
            const name = step.station.name;
            job.log.push({ action: 'step.started', stepId: step.id, stationName: name, actor: step.startedBy, oldValue: { status: 'waiting' }, newValue: { status: 'in_progress' }, reason: null, createdAt: step.startedAt });
            if (step.finishedAt) {
                job.log.push({ action: 'step.finished', stepId: step.id, stationName: name, actor: step.finishedBy, oldValue: { status: 'in_progress' }, newValue: { status: 'done' }, reason: null, createdAt: step.finishedAt });
            }
        });
        steps.filter((step) => step.status === 'blocked').forEach((step) => {
            const proba = { type: 'integration', name: 'Proba', userId: null };
            const at = minus(step.waitingSince, -0.5);
            job.log.push({ action: 'exchange.requested', stepId: null, stationName: null, actor: proba, oldValue: null, newValue: null, reason: 'Kunde möchte neue Druckdaten schicken', createdAt: at });
            job.log.push({ action: 'step.blocked', stepId: step.id, stationName: step.station.name, actor: proba, oldValue: { status: 'waiting' }, newValue: { status: 'blocked' }, reason: step.blockReason, createdAt: at });
        });
        job.log.push({ action: 'job.created', stepId: null, stationName: null, actor: { type: 'integration', name: 'Ordo', userId: null }, oldValue: null, newValue: { status: 'waiting', route: route7 }, reason: null, createdAt: job.createdAt });
        job.log.sort((a, b) => b.createdAt.localeCompare(a.createdAt));
        return job;
    }

    const others = [...queueData.waiting, ...queueData.inProgress, ...queueData.done]
        .filter((item) => item.job.id !== job1.id)
        .map(synthesize);
    const jobs = [job1, ...others];

    // ---------- Regeln des Vertrags ----------
    const urgencyOf = (dueDate) => {
        if (!dueDate) {
            return 'none';
        }
        if (dueDate < today) {
            return 'overdue';
        }
        return dueDate === today ? 'today' : 'normal';
    };

    function recompute(job) {
        let previousDone = true;
        job.steps.forEach((step) => {
            step.ready = previousDone;
            if (step.status === 'waiting' && step.ready) {
                step.allowedActions = ['start', 'finish'];
            } else {
                step.allowedActions = step.status === 'in_progress' ? ['finish'] : [];
            }
            previousDone = previousDone && ['done', 'skipped'].includes(step.status);
        });
        const current = job.steps.find((step) => step.status === 'in_progress')
            || job.steps.find((step) => step.status === 'blocked')
            || job.steps.find((step) => step.status === 'waiting' && step.ready)
            || null;
        job.currentStepId = current?.id || null;
        job.currentStation = current ? clone(current.station) : null;
        job.urgency = urgencyOf(job.dueDate);
        const open = job.steps.filter((step) => !['done', 'skipped'].includes(step.status));
        if (!open.length) {
            job.status = 'done';
        } else if (job.steps.some((step) => step.status === 'blocked')) {
            job.status = 'blocked';
        } else {
            job.status = job.steps.some((step) => step.startedAt) ? 'in_progress' : 'waiting';
        }
    }
    jobs.forEach(recompute);

    const jobBrief = (job) => ({
        id: job.id,
        jobNumber: job.jobNumber,
        status: job.status,
        order: clone(job.order),
        customer: clone(job.customer),
        lineItem: clone(job.lineItem),
        dueDate: job.dueDate,
        urgency: job.urgency,
        express: job.express,
        priority: job.priority,
        currentStation: job.currentStation ? clone(job.currentStation) : null,
    });

    const stepsAt = (stationId) => jobs.flatMap((job) => job.steps
        .filter((step) => step.station.id === stationId)
        .map((step) => ({ job, step })));

    const startOfToday = () => {
        const date = new Date();
        date.setHours(0, 0, 0, 0);
        return date.getTime();
    };

    function counts(stationId) {
        const entries = stepsAt(stationId);
        const open = entries.filter(({ step }) => ['waiting', 'in_progress'].includes(step.status) && step.ready);
        return {
            waiting: entries.filter(({ step }) => step.status === 'waiting' && step.ready).length,
            inProgress: entries.filter(({ step }) => step.status === 'in_progress').length,
            blocked: entries.filter(({ step }) => step.status === 'blocked').length,
            doneToday: entries.filter(({ step }) => step.status === 'done' && Date.parse(step.finishedAt) >= startOfToday()).length,
            upcoming: entries.filter(({ step }) => step.status === 'waiting' && !step.ready).length,
            overdue: open.filter(({ job }) => job.urgency === 'overdue').length,
        };
    }

    const stationWithCounts = (station) => ({ ...clone(station), counts: counts(station.id) });

    function queueItem({ job, step }) {
        const index = job.steps.indexOf(step);
        const previous = [...job.steps.slice(0, index)].reverse().find((s) => s.status === 'done') || null;
        const next = job.steps.slice(index + 1).find((s) => s.status !== 'skipped') || null;
        return {
            stepId: step.id,
            status: step.status,
            ready: step.ready,
            job: jobBrief(job),
            waitingSince: step.waitingSince,
            startedAt: step.startedAt,
            startedBy: clone(step.startedBy),
            finishedAt: step.finishedAt,
            finishedBy: clone(step.finishedBy),
            note: step.note,
            blockReason: step.blockReason || null,
            previousStation: previous ? clone(previous.station) : null,
            nextStation: next ? clone(next.station) : null,
            allowedActions: [...step.allowedActions],
        };
    }

    const urgencyRank = { overdue: 0, today: 1, normal: 2, none: 3 };

    function matches(job, request) {
        const term = String(request.term || '').trim().toLowerCase();
        if (term) {
            const haystack = [job.jobNumber, job.order.orderNumber, job.customer.name, job.customer.company, job.lineItem.material?.label, job.lineItem.label]
                .filter(Boolean).join(' ').toLowerCase();
            if (!haystack.includes(term)) {
                return false;
            }
        }
        if (Array.isArray(request.materials) && request.materials.length) {
            return request.materials.includes(job.lineItem.material?.key);
        }
        return true;
    }

    function findStep(stepId) {
        for (const job of jobs) {
            const step = job.steps.find((s) => s.id === stepId);
            if (step) {
                return { job, step };
            }
        }
        throw opusError(404, 'OPUS__STEP_NOT_FOUND', 'Dieser Arbeitsschritt ist unbekannt.');
    }

    function guard(job, step, expected, allowed) {
        if (job.status === 'cancelled') {
            throw opusError(409, 'OPUS__JOB_CANCELLED', `Der Job ${job.jobNumber} wurde storniert.`, { stepId: step.id, job: clone(job) });
        }
        if (step.status !== expected || !allowed.includes(expected)) {
            const who = step.startedBy?.name;
            throw opusError(409, 'OPUS__STEP_STATUS_CHANGED', who && step.status === 'in_progress'
                ? `${who} hat „${step.station.name}“ für ${job.jobNumber} inzwischen gestartet. Die Liste wurde aktualisiert.`
                : `„${step.station.name}“ für ${job.jobNumber} wurde inzwischen geändert. Die Liste wurde aktualisiert.`,
            { stepId: step.id, expectedStatus: expected, currentStatus: step.status, job: clone(job) });
        }
        if (!step.ready) {
            throw opusError(409, 'OPUS__STEP_NOT_READY', `Ein früherer Schritt von ${job.jobNumber} ist noch nicht fertig.`, { stepId: step.id, job: clone(job) });
        }
    }

    const nowIso = () => {
        const date = new Date();
        const tz = -date.getTimezoneOffset();
        const sign = tz >= 0 ? '+' : '-';
        const pad = (n) => String(Math.floor(Math.abs(n))).padStart(2, '0');
        return `${localDay(date)}T${date.toTimeString().slice(0, 8)}${sign}${pad(tz / 60)}:${pad(tz % 60)}`;
    };

    function logEntry(job, action, step, actor, oldValue, newValue, reason = null) {
        job.log.unshift({
            action, stepId: step?.id || null, stationName: step?.station.name || null, actor: clone(actor),
            oldValue, newValue, reason, createdAt: nowIso(),
        });
    }

    return {
        stations() {
            return { stations: stations.filter((station) => station.active).map(stationWithCounts) };
        },

        queue(stationId, request = {}) {
            const station = stations.find((s) => s.id === stationId);
            if (!station) {
                throw opusError(404, 'OPUS__STATION_NOT_FOUND', 'Diese Station ist unbekannt.');
            }
            const limit = request.limit || 100;
            const doneSince = request.doneSince ? Date.parse(request.doneSince) : startOfToday();
            const entries = stepsAt(stationId).filter(({ job }) => matches(job, request));
            const waiting = entries.filter(({ step }) => step.status === 'waiting' && step.ready)
                .sort((a, b) => (urgencyRank[a.job.urgency] - urgencyRank[b.job.urgency])
                    || (b.job.priority - a.job.priority)
                    || String(a.job.dueDate || '9999').localeCompare(String(b.job.dueDate || '9999'))
                    || String(a.step.waitingSince).localeCompare(String(b.step.waitingSince)));
            const inProgress = entries.filter(({ step }) => step.status === 'in_progress')
                .sort((a, b) => String(a.step.startedAt).localeCompare(String(b.step.startedAt)));
            const blocked = entries.filter(({ step }) => step.status === 'blocked');
            const done = entries.filter(({ step }) => step.status === 'done' && Date.parse(step.finishedAt) >= doneSince)
                .sort((a, b) => String(b.step.finishedAt).localeCompare(String(a.step.finishedAt)));
            return {
                station: stationWithCounts(station),
                generatedAt: nowIso(),
                waiting: waiting.slice(0, limit).map(queueItem),
                inProgress: inProgress.slice(0, limit).map(queueItem),
                blocked: blocked.slice(0, limit).map(queueItem),
                done: done.slice(0, limit).map(queueItem),
                upcoming: entries.filter(({ step }) => step.status === 'waiting' && !step.ready).length,
            };
        },

        job(jobId) {
            const job = jobs.find((j) => j.id === jobId);
            if (!job) {
                throw opusError(404, 'OPUS__JOB_NOT_FOUND', 'Dieser Job ist unbekannt.');
            }
            return clone(job);
        },

        search(term) {
            const value = String(term || '').trim().toLowerCase();
            const items = jobs.filter((job) => job.id === value
                || job.jobNumber.toLowerCase() === value
                || job.order.orderNumber.toLowerCase() === value
                || (value.length >= 3 && job.jobNumber.toLowerCase().startsWith(value)));
            items.sort((a, b) => (a.status === 'done') - (b.status === 'done'));
            return { items: items.slice(0, 25).map(jobBrief) };
        },

        start(stepId, expectedStatus, actor) {
            const { job, step } = findStep(stepId);
            guard(job, step, expectedStatus, ['waiting']);
            step.status = 'in_progress';
            step.startedAt = nowIso();
            step.startedBy = clone(actor);
            logEntry(job, 'step.started', step, actor, { status: 'waiting' }, { status: 'in_progress' });
            recompute(job);
            return clone(job);
        },

        finish(stepId, expectedStatus, note, actor) {
            const { job, step } = findStep(stepId);
            guard(job, step, expectedStatus, ['waiting', 'in_progress']);
            const now = nowIso();
            if (step.status === 'waiting') {
                step.startedAt = now;
                step.startedBy = clone(actor);
                logEntry(job, 'step.started', step, actor, { status: 'waiting' }, { status: 'in_progress' });
            }
            step.status = 'done';
            step.finishedAt = now;
            step.finishedBy = clone(actor);
            const index = job.steps.indexOf(step);
            const next = job.steps.slice(index + 1).find((s) => s.status !== 'skipped') || null;
            const text = String(note || '').trim();
            if (next) {
                next.waitingSince = now;
                if (text) {
                    const line = `Von ${step.station.name}: ${text}`;
                    next.note = next.note ? `${next.note}\n${line}` : line;
                }
            }
            logEntry(job, 'step.finished', step, actor, { status: 'in_progress' }, { status: 'done', next: next?.station.name || null }, text || null);
            recompute(job);
            if (job.status === 'done') {
                job.finishedAt = now;
                logEntry(job, 'job.finished', null, actor, { status: 'in_progress' }, { status: 'done' });
            }
            return clone(job);
        },

        stationOf,
    };
}
