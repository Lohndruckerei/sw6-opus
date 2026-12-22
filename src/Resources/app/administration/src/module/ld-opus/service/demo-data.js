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
import metricsFixture from '../../../../../../../../docs/contract/fixtures/admin/v04/metrics-woche.json';
import reroutePreviewFixture from '../../../../../../../../docs/contract/fixtures/admin/v08/reroute-preview-reprint.json';
import rerouteTargetsFixture from '../../../../../../../../docs/contract/fixtures/admin/v081/stations-targets.json';
import shippingViewFixture from '../../../../../../../../docs/contract/fixtures/admin/v012/shipping-view-collecting.json';
import printQueueFixture from '../../../../../../../../docs/contract/fixtures/admin/v015/queue-item-repeat-print.json';
import collectQueueFixture from '../../../../../../../../docs/contract/fixtures/admin/v012/queue-item-collecting.json';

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

/** Fehler wie eine Server-Antwort (axios), damit apiError der Vorlage ihn liest. */
function opusError(status, code, detail, meta = {}) {
    return { status, code, detail, meta, response: { status, data: { errors: [{ status: String(status), code, detail, meta }] } } };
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
                Object.assign(step, {
                    waitingSince: item.finishedAt, status: 'blocked', blockReason: 'Klärung Datentausch', blockReasonCode: 'exchange',
                    blockedAt: minus(item.finishedAt, -0.5), blockedBy: { type: 'integration', name: 'Proba', userId: null },
                });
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

    // 0.12: Sammelversand – 10070-1 wartet am Versand auf die übrigen Teile der Sendung (Beispiel „2 von 3 da“)
    function collectingJob() {
        const item = shiftDates(clone(collectQueueFixture), offset);
        const route = ['DP', 'RIP', 'DR', 'LA', 'SH', 'VP', 'VS'];
        // Zeiten wie die übrigen Beispiele (heute, mit Zeitzone): Verpacken fertig 1 Std. vor dem ersten Eintrag an Laminieren
        const anchor = [...queueData.waiting, ...queueData.inProgress].map((entry) => entry.waitingSince).find(Boolean);
        const finishedVp = minus(anchor, 1);
        const steps = route.map((short, index) => {
            const position = index + 1;
            const finished = minus(finishedVp, (route.length - 2 - index) * 1.5);
            const last = short === 'VS';
            return {
                id: last ? item.stepId : `${ID_PREFIX}0000b7${String(position).padStart(2, '0')}`,
                position,
                station: brief(byShort[short]),
                status: last ? 'waiting' : 'done',
                ready: false,
                origin: { type: 'route', ruleId: null, ruleName: null },
                waitingSince: last ? finishedVp : minus(finished, 1.25),
                startedAt: last ? null : minus(finished, 0.75),
                startedBy: last ? null : (workers[short] || null),
                finishedAt: last ? null : finished,
                finishedBy: last ? null : (workers[short] || null),
                note: last ? item.note : null,
                blockReason: null,
                allowedActions: [],
                collect: last ? item.collect : null,
            };
        });
        return {
            ...item.job,
            // Nummer wie in der Versand-Ansicht des Beispiels (10070-1 bis 10070-4)
            baseNumber: '10070 - 1',
            currentStepId: null,
            createdAt: steps[0].waitingSince,
            finishedAt: null,
            steps,
            log: [{ action: 'job.created', stepId: null, stationName: null, actor: { type: 'integration', name: 'Ordo', userId: null }, oldValue: null, newValue: { status: 'waiting' }, reason: null, createdAt: steps[0].waitingSince }],
        };
    }

    const jobs = [job1, ...others, collectingJob()];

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
        job.steps.sort((a, b) => a.position - b.position);
        job.steps.forEach((step, index) => {
            step.position = index + 1;
            step.ready = previousDone;
            step.blockReasonCode = step.blockReasonCode ?? null;
            step.blockedAt = step.blockedAt ?? null;
            step.blockedBy = step.blockedBy ?? null;
            step.skipReason = step.skipReason ?? null;
            // Rechte werden im Controller gefiltert; hier alles, was der Status erlaubt (0.1 + 0.3)
            if (step.status === 'waiting') {
                step.allowedActions = [...(step.ready ? ['start', 'finish', 'block'] : []), 'skip', 'move'];
            } else if (step.status === 'in_progress') {
                step.allowedActions = ['finish', 'block'];
            } else if (step.status === 'blocked') {
                step.allowedActions = step.blockReasonCode === 'exchange' ? [] : ['unblock'];
            } else {
                step.allowedActions = [];
            }
            // 0.8: Umleiten vom Schritt, an dem der Job ist (ready; waiting, in_progress oder blocked außer Datentausch)
            if (step.ready && ['waiting', 'in_progress', 'blocked'].includes(step.status) && step.blockReasonCode !== 'exchange') {
                step.allowedActions.push('reroute');
            }
            // 0.12: Solange die Sendung sammelt, wird am Versand nicht gestartet oder fertig gemeldet (das geht über die Versand-Ansicht)
            step.collect = step.collect ?? null;
            if (step.collect?.status === 'collecting') {
                step.allowedActions = step.allowedActions.filter((action) => !['start', 'finish'].includes(action));
            }
            previousDone = previousDone && ['done', 'skipped'].includes(step.status);
        });
        job.revision = job.revision ?? 0;
        job.ticket = job.ticket ?? null;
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
        job.allowedActions = ['done', 'cancelled'].includes(job.status) ? ['ticket'] : ['addStep', 'ticket'];
        if (job.status !== 'cancelled') {
            job.allowedActions.push('replacement');
        }
        // 0.14: Nummernschema – Grundnummer „<Best.-Nr.> - <Pos.>“, Art, Zähler; alte Schreibweise „10061-1“ umstellen
        job.baseNumber = job.baseNumber || `${job.order.orderNumber} - ${job.lineItem.position}`;
        job.kind = job.kind ?? null;
        job.counter = job.counter ?? null;
        job.complaintId = job.complaintId ?? null;
        job.version = job.version ?? null;
        job.replacement = job.replacement ?? null;
        // 0.15: Druckangaben (Beispiel v015 an Job 10058-2: beidseitig, Weiß partiell unter den Farben), sonst ohne Angabe
        const printed = printQueueFixture.job.id === job.id ? printQueueFixture.job.lineItem : null;
        job.lineItem.print = job.lineItem.print ?? printed?.print ?? null;
        job.lineItem.printLabel = job.lineItem.printLabel ?? printed?.printLabel ?? null;
        if (!job.kind && /^\S+-\d+$/.test(job.jobNumber)) {
            job.jobNumber = job.baseNumber;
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
        baseNumber: job.baseNumber,
        kind: job.kind,
        counter: job.counter,
        complaintId: job.complaintId,
        // 0.14.1: Hinweiszeile und Warnung an der Station
        replacementSummary: job.replacement?.summary || null,
        cancelRequested: job.replacement?.cancelRequested?.result === 'warning',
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
            blockReasonCode: step.blockReasonCode || null,
            blockedAt: step.blockedAt || null,
            previousStation: previous ? clone(previous.station) : null,
            nextStation: next ? clone(next.station) : null,
            allowedActions: [...step.allowedActions],
            collect: step.collect ? clone(step.collect) : null,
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
            throw opusError(409, 'OPUS__JOB_CANCELLED', `Der Arbeitsauftrag ${job.jobNumber} wurde storniert.`, { stepId: step.id, job: jobFile(job) });
        }
        if (step.status !== expected || !allowed.includes(expected)) {
            const who = step.startedBy?.name;
            throw opusError(409, 'OPUS__STEP_STATUS_CHANGED', who && step.status === 'in_progress'
                ? `${who} hat „${step.station.name}“ für ${job.jobNumber} inzwischen gestartet. Die Liste wurde aktualisiert.`
                : `„${step.station.name}“ für ${job.jobNumber} wurde inzwischen geändert. Die Liste wurde aktualisiert.`,
            { stepId: step.id, expectedStatus: expected, currentStatus: step.status, job: jobFile(job) });
        }
        if (!step.ready) {
            throw opusError(409, 'OPUS__STEP_NOT_READY', `Ein früherer Schritt von ${job.jobNumber} ist noch nicht fertig.`, { stepId: step.id, job: jobFile(job) });
        }
    }

    const nowIso = () => {
        const date = new Date();
        const tz = -date.getTimezoneOffset();
        const sign = tz >= 0 ? '+' : '-';
        const pad = (n) => String(Math.floor(Math.abs(n))).padStart(2, '0');
        return `${localDay(date)}T${date.toTimeString().slice(0, 8)}${sign}${pad(tz / 60)}:${pad(tz % 60)}`;
    };

    // 0.16: Protokoll in Seiten. In den Testdaten 5 statt 50 Einträge je Seite, damit „Mehr laden“ zu sehen ist. Die Marke
    // zählt die älteren Einträge, die noch fehlen; neue Einträge kommen vorne dazu und verschieben sie nicht.
    const DEMO_LOG_LIMIT = 5;
    const logPage = (job, remaining, limit) => {
        const start = job.log.length - remaining;
        const items = job.log.slice(start, start + limit);
        const left = remaining - items.length;
        return { items: clone(items), nextCursor: left > 0 ? `r${left}` : null, total: job.log.length };
    };
    function jobFile(job) {
        const file = clone(job);
        const page = logPage(job, job.log.length, DEMO_LOG_LIMIT);
        return { ...file, log: page.items, logTotal: page.total, logCursor: page.nextCursor };
    }

    function logEntry(job, action, step, actor, oldValue, newValue, reason = null) {
        job.log.unshift({
            action, stepId: step?.id || null, stationName: step?.station.name || null, actor: clone(actor),
            oldValue, newValue, reason, createdAt: nowIso(),
        });
    }

    return {
        /** Beispielfälle, die opus-api.js unverändert ausgibt (Umleiten 0.8/0.8.1, Versand-Ansicht 0.12). */
        fixtures: { reroutePreview: reroutePreviewFixture, rerouteTargets: rerouteTargetsFixture, shippingView: shippingViewFixture },

        stations() {
            return { stations: stations.filter((station) => station.active).map(stationWithCounts) };
        },

        /** 0.4: immer die Beispielwoche des Vertrags (Zeitraum wird nicht nachgerechnet). */
        metrics() {
            return JSON.parse(JSON.stringify(metricsFixture));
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
                throw opusError(404, 'OPUS__JOB_NOT_FOUND', 'Dieser Arbeitsauftrag ist unbekannt.');
            }
            return jobFile(job);
        },

        /** 0.16: ältere Protokolleinträge („Mehr laden“); fremde Marke → 400 wie beim Kern. */
        jobLog(jobId, cursor = null, limit = DEMO_LOG_LIMIT) {
            const job = jobs.find((j) => j.id === jobId);
            if (!job) {
                throw opusError(404, 'OPUS__JOB_NOT_FOUND', 'Dieser Arbeitsauftrag ist unbekannt.');
            }
            const remaining = cursor === null ? job.log.length : Number(/^r(\d+)$/.exec(cursor)?.[1] ?? NaN);
            if (!Number.isInteger(remaining) || remaining < 1 || remaining > job.log.length) {
                throw opusError(400, 'FRAMEWORK__INVALID_REQUEST_PARAMETER', 'Die Marke für das Protokoll ist ungültig.');
            }
            return logPage(job, remaining, limit);
        },

        /** 0.14: Grundnummer mit und ohne Leerzeichen, Präfix (ND2_, REKLA_) und Suffix (-Version, _Datei) übergehen. */
        search(term) {
            const value = String(term || '').trim().toLowerCase();
            const base = baseOf(value);
            const items = jobs.filter((job) => job.id === value
                || job.jobNumber.toLowerCase() === value
                || job.order.orderNumber.toLowerCase() === value
                || (base && baseOf(job.baseNumber.toLowerCase()) === base)
                || (value.length >= 3 && job.jobNumber.toLowerCase().startsWith(value)));
            items.sort((a, b) => (b.jobNumber.toLowerCase() === value) - (a.jobNumber.toLowerCase() === value)
                || (a.status === 'done') - (b.status === 'done'));
            return { items: items.slice(0, 25).map(jobBrief) };
        },

        start(stepId, expectedStatus, actor) {
            const { job, step } = findStep(stepId);
            guard(job, step, expectedStatus, ['waiting']);
            step.status = 'in_progress';
            step.startedAt = nowIso();
            step.startedBy = clone(actor);
            logEntry(job, 'step.started', step, actor, { status: 'waiting' }, { status: 'in_progress' });
            job.revision += 1;
            recompute(job);
            return jobFile(job);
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
            job.revision += 1;
            recompute(job);
            if (job.status === 'done') {
                job.finishedAt = now;
                logEntry(job, 'job.finished', null, actor, { status: 'in_progress' }, { status: 'done' });
            }
            return jobFile(job);
        },

        // ---------------- 0.3: Problem melden, Schritte von Hand, Laufzettel ----------------

        block(stepId, expectedStatus, reasonCode, note, actor) {
            const { job, step } = findStep(stepId);
            guard(job, step, expectedStatus, ['waiting', 'in_progress']);
            const text = String(note || '').trim();
            if (reasonCode === 'other' && !text) {
                throw opusError(422, 'OPUS__VALIDATION_FAILED', 'Bitte beschreib das Problem.', { errors: [{ path: 'note', message: 'Bei „Sonstiges“ bitte kurz beschreiben, was los ist.' }] });
            }
            const label = BLOCK_LABELS[reasonCode] || reasonCode;
            step.statusBeforeBlock = step.status;
            Object.assign(step, {
                status: 'blocked', blockReasonCode: reasonCode, blockReason: text ? `${label}: ${text}` : label,
                blockedAt: nowIso(), blockedBy: clone(actor),
            });
            logEntry(job, 'step.blocked', step, actor, { status: step.statusBeforeBlock }, { status: 'blocked', blockReasonCode: reasonCode }, text || null);
            job.revision += 1;
            recompute(job);
            return jobFile(job);
        },

        unblock(stepId, expectedStatus, note, actor) {
            const { job, step } = findStep(stepId);
            if (step.status === 'blocked' && step.blockReasonCode === 'exchange') {
                throw opusError(409, 'OPUS__STEP_BLOCKED_BY_EXCHANGE',
                    `„${step.station.name}“ für ${job.jobNumber} ist wegen eines Datentauschs angehalten. Freigeben kann nur die Datenprüfung in Proba.`,
                    { stepId, currentStatus: 'blocked', job: jobFile(job) });
            }
            guard(job, step, expectedStatus, ['blocked']);
            const back = step.statusBeforeBlock || 'waiting';
            logEntry(job, 'step.unblocked', step, actor, { status: 'blocked', blockReason: step.blockReason }, { status: back }, String(note || '').trim() || null);
            Object.assign(step, { status: back, blockReasonCode: null, blockReason: null, blockedAt: null, blockedBy: null });
            delete step.statusBeforeBlock;
            job.revision += 1;
            recompute(job);
            return jobFile(job);
        },

        skip(stepId, expectedStatus, reason, actor) {
            const { job, step } = findStep(stepId);
            if (step.status !== expectedStatus || expectedStatus !== 'waiting') {
                guard(job, step, expectedStatus, ['waiting']);
            }
            const wasReady = step.ready;
            Object.assign(step, { status: 'skipped', skipReason: String(reason || '').trim() });
            logEntry(job, 'step.skipped', step, actor, { status: 'waiting' }, { status: 'skipped' }, step.skipReason);
            if (wasReady) {
                const next = job.steps.slice(job.steps.indexOf(step) + 1).find((s) => s.status === 'waiting');
                if (next) {
                    next.waitingSince = nowIso();
                }
            }
            job.revision += 1;
            recompute(job);
            if (job.status === 'done') {
                job.finishedAt = nowIso();
                logEntry(job, 'job.finished', null, actor, { status: 'in_progress' }, { status: 'done' });
            }
            return jobFile(job);
        },

        addStep(jobId, stationId, position, note, expectedRevision, actor) {
            const job = jobs.find((j) => j.id === jobId);
            if (!job) {
                throw opusError(404, 'OPUS__JOB_NOT_FOUND', 'Dieser Arbeitsauftrag ist unbekannt.');
            }
            checkRevision(job, expectedRevision);
            const station = stations.find((s) => s.id === stationId && s.active);
            const min = firstFreePosition(job);
            const errors = [];
            if (!station) errors.push({ path: 'stationId', message: 'Aktive Station wählen.' });
            if (!(position >= min && position <= job.steps.length + 1)) errors.push({ path: 'position', message: `Position ${min} bis ${job.steps.length + 1} – vor erledigte, laufende oder angehaltene Schritte geht nicht.` });
            if (errors.length) {
                throw opusError(422, 'OPUS__VALIDATION_FAILED', 'Bitte die markierten Felder prüfen.', { errors });
            }
            job.steps.filter((s) => s.position >= position).forEach((s) => { s.position += 1; });
            const step = {
                id: `${ID_PREFIX}${Math.random().toString(16).slice(2, 10).padEnd(8, '0')}`, position, station: brief(station),
                status: 'waiting', ready: false, origin: { type: 'manual', ruleId: null, ruleName: null }, waitingSince: null,
                startedAt: null, startedBy: null, finishedAt: null, finishedBy: null, note: String(note || '').trim() || null,
                blockReason: null, allowedActions: [],
            };
            job.steps.push(step);
            job.revision += 1;
            recompute(job);
            if (step.ready && !step.waitingSince) {
                step.waitingSince = nowIso();
            }
            logEntry(job, 'step.added', step, actor, null, { position: step.position, origin: 'manual' }, step.note);
            return jobFile(job);
        },

        /** 0.14: „Ersatz produzieren“ – neuer ND-Job (bzw. eigene Art) derselben Position, alle Schritte offen. */
        replacement(jobId, request, actor) {
            const original = jobs.find((j) => j.id === jobId);
            if (!original) {
                throw opusError(404, 'OPUS__JOB_NOT_FOUND', 'Dieser Arbeitsauftrag ist unbekannt.');
            }
            if (original.status === 'cancelled') {
                throw opusError(409, 'OPUS__REPLACEMENT_NOT_ALLOWED', `${original.jobNumber} ist abgebrochen. Ersatz geht nur von einem laufenden oder fertigen Arbeitsauftrag.`, { jobId });
            }
            checkRevision(original, request.expectedRevision);
            const errors = [];
            if (String(request.reason || '').trim().length < 3) errors.push({ path: 'reason', message: 'Bitte einen Grund mit mindestens 3 Zeichen angeben.' });
            if (!(request.quantity >= 1)) errors.push({ path: 'quantity', message: 'Menge mindestens 1 Stück.' });
            if (request.kind === 'REKLA') errors.push({ path: 'kind', message: 'Reklamationen kommen aus Ordo.' });
            if (errors.length) {
                throw opusError(422, 'OPUS__VALIDATION_FAILED', 'Bitte die markierten Felder prüfen.', { errors });
            }
            const kind = request.kind || 'ND';
            const same = jobs.filter((j) => j.baseNumber === original.baseNumber && j.kind === kind).length;
            const counter = same ? same + 1 : null;
            const now = nowIso();
            const job = clone(original);
            Object.assign(job, {
                id: `${ID_PREFIX}${Math.random().toString(16).slice(2, 10).padEnd(8, '0')}`,
                jobNumber: `${kind}${counter || ''}_${original.baseNumber}`,
                kind, counter, complaintId: null, revision: 0, ticket: null, createdAt: now, finishedAt: null,
                dueDate: request.dueDate || null,
                express: request.express ?? original.express,
                replacement: {
                    source: 'manual', reason: request.reason.trim(), quantity: request.quantity,
                    originalJob: { jobId: original.id, jobNumber: original.jobNumber, status: original.status },
                    complaint: null, requestedAt: now, requestedBy: clone(actor),
                    summary: `Ersatz für ${original.jobNumber}: ${request.reason.trim()}, ${request.quantity} Stück`,
                    cancelRequested: null,
                },
                log: [],
            });
            job.steps = job.steps.filter((step) => step.status !== 'skipped').map((step, index) => ({
                ...step,
                id: `${ID_PREFIX}${Math.random().toString(16).slice(2, 10).padEnd(8, '0')}`,
                status: index === 0 && !original.version ? 'blocked' : 'waiting',
                blockReason: index === 0 && !original.version ? 'Keine freigegebenen Druckdaten' : null,
                blockReasonCode: index === 0 && !original.version ? 'data_missing' : null,
                blockedAt: index === 0 && !original.version ? now : null,
                blockedBy: index === 0 && !original.version ? { type: 'system', name: 'Automatik', userId: null } : null,
                waitingSince: index === 0 ? now : null,
                startedAt: null, startedBy: null, finishedAt: null, finishedBy: null, note: null, checklist: step.checklist ? { ...step.checklist, items: [] } : null,
            }));
            recompute(job);
            jobs.push(job);
            logEntry(job, 'job.created', null, actor, null, { kind, counter, replacement: clone(job.replacement) }, job.replacement.reason);
            logEntry(original, 'job.replacement_created', null, actor, null,
                { jobId: job.id, jobNumber: job.jobNumber, kind, quantity: request.quantity, reason: job.replacement.reason }, job.replacement.reason);
            original.revision += 1;
            return jobFile(job);
        },

        move(stepId, position, expectedRevision, actor) {
            const { job, step } = findStep(stepId);
            checkRevision(job, expectedRevision);
            const min = firstFreePosition(job);
            if (step.status !== 'waiting' || !(position >= min && position <= job.steps.length)) {
                throw opusError(422, 'OPUS__VALIDATION_FAILED', 'Diese Position geht nicht.', { errors: [{ path: 'position', message: `Position ${min} bis ${job.steps.length} – vor erledigte, laufende oder angehaltene Schritte geht nicht.` }] });
            }
            const old = step.position;
            job.steps.splice(job.steps.indexOf(step), 1);
            job.steps.sort((a, b) => a.position - b.position).forEach((s, i) => { s.position = i + 1; });
            job.steps.splice(position - 1, 0, step);
            job.steps.forEach((s, i) => { s.position = i + 1; });
            job.revision += 1;
            recompute(job);
            job.steps.filter((s) => s.status === 'waiting' && s.ready && !s.waitingSince).forEach((s) => { s.waitingSince = nowIso(); });
            logEntry(job, 'step.moved', step, actor, { position: old }, { position: step.position });
            return jobFile(job);
        },

        ticket(jobId, actor) {
            const job = jobs.find((j) => j.id === jobId);
            if (!job) {
                throw opusError(404, 'OPUS__JOB_NOT_FOUND', 'Dieser Arbeitsauftrag ist unbekannt.');
            }
            ticketCounter += 1;
            job.ticket = {
                documentId: `${ID_PREFIX}0000d${String(ticketCounter).padStart(3, '0')}`, documentNumber: `LZ-T${ticketCounter}`,
                deepLinkCode: 'testdaten', createdAt: nowIso(), createdBy: clone(actor), qr: true, jobSheet: null,
            };
            logEntry(job, 'job.ticket', null, actor, null, { documentNumber: job.ticket.documentNumber });
            return clone(job.ticket);
        },

        stationOf,
    };
}

/** Text des Grundes wie bei der Produktion: „<Grund>“ bzw. „<Grund>: <Hinweis>“ (Testdaten nur Deutsch). */
const BLOCK_LABELS = {
    data_error: 'Datenfehler', material_missing: 'Material fehlt', misprint: 'Fehldruck', machine_defect: 'Maschine defekt', other: 'Sonstiges',
};
let ticketCounter = 0;

/** 0.14: Grundnummer aus einer Eingabe – Präfix bis „_“, „-Version“ und „_Datei“ ohne Leerzeichen davor weg, Leerzeichen um „-“ egal. */
function baseOf(value) {
    const m = String(value || '').trim().replace(/^[a-z]{2,6}([2-9]|[1-9][0-9]+)?_/i, '')
        .match(/^(\S+?)\s*-\s*(\d+)/);
    return m ? `${m[1]}-${m[2]}` : null;
}

function firstFreePosition(job) {
    const fixed = job.steps.filter((s) => s.status !== 'waiting').map((s) => s.position);
    return (fixed.length ? Math.max(...fixed) : 0) + 1;
}

function checkRevision(job, expected) {
    if (expected !== job.revision) {
        throw opusError(
            409, 'OPUS__JOB_CHANGED',
            `An ${job.jobNumber} hat inzwischen jemand anderes Schritte geändert. Die Akte ist jetzt aktuell – bitte noch einmal ausführen.`,
            { expectedRevision: expected, currentRevision: job.revision, job: JSON.parse(JSON.stringify(job)) },
        );
    }
}
