/**
 * Admin-API 0.2 für die Einrichtung (docs/contract/admin-api.yaml): Stationen pflegen, Routing-Regeln,
 * Bedingungstypen, Simulator, Änderungsprotokoll.
 *
 * Testdaten: Solange die Routen fehlen (GET routing-rules antwortet 404 ohne OPUS-Code), arbeitet die Einrichtung
 * mit den Beispielfällen des Vertrags (setup-demo.js) – auch für die Stationen, damit Regeln und Stationen
 * zusammenpassen. Die Stationsansicht ist davon unabhängig (opus-api.js).
 */
import { apiError } from './opus-api';
import assignmentsFixture from '../../../../../../../../docs/contract/fixtures/admin/v05/station-assignments.json';

const BASE = '/_action/ld-opus';

let mode = null; // 'api' | 'demo'
let demo = null;

const http = () => Shopware.Application.getContainer('init').httpClient;
const headers = () => ({ Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` });

function currentActor() {
    const user = Shopware.Store.get('session').currentUser;
    const name = user ? (`${user.firstName || ''} ${user.lastName || ''}`.trim() || user.username) : 'Test';
    return { type: 'user', name, userId: user?.id || null };
}

async function demoData() {
    if (!demo) {
        const { createSetupDemo } = await import('./setup-demo');
        demo = createSetupDemo(currentActor());
    }
    return demo;
}

/** Testdaten der Zuordnung (Beispielfall v05), nur im Speicher; Änderungen kommen ins Protokoll dieser Sitzung. */
function demoAssignments(d) {
    if (!d.assignments) {
        const users = JSON.parse(JSON.stringify(assignmentsFixture.users));
        const logs = {};
        d.assignments = {
            list: () => ({ users: JSON.parse(JSON.stringify(users)) }),
            set(userId, stationIds) {
                const user = users.find((u) => u.userId === userId);
                const names = (ids) => ids.map((id) => d.stations(true).stations.find((st) => st.id === id)?.name || id);
                (logs[userId] = logs[userId] || []).unshift({
                    action: 'updated',
                    actor: currentActor(),
                    oldValue: { stationIds: user.stationIds, stations: names(user.stationIds) },
                    newValue: { stationIds: [...stationIds], stations: names(stationIds) },
                    createdAt: new Date().toISOString(),
                });
                user.stationIds = [...stationIds];
                return JSON.parse(JSON.stringify(user));
            },
            log: (userId) => ({ entries: logs[userId] || [] }),
        };
    }
    return d.assignments;
}

async function detectMode() {
    if (mode) {
        return mode;
    }
    try {
        await http().get(`${BASE}/routing-rules`, { headers: headers() });
        mode = 'api';
    } catch (error) {
        const { status, code } = apiError(error);
        mode = status === 404 && !String(code || '').startsWith('OPUS__') ? 'demo' : 'api';
    }
    return mode;
}

async function call(demoFn, apiFn) {
    if ((await detectMode()) === 'demo') {
        return demoFn(await demoData());
    }
    const { data } = await apiFn(http(), { headers: headers() });
    return data;
}

/** Felder aus meta.errors nach Pfad, z. B. { shortName: 'Das Kürzel …', 'actions/0/stationId': '…' }. */
export function fieldErrors(error, prefix = '') {
    const list = apiError(error).meta?.errors || [];
    return Object.fromEntries(list
        .filter((e) => !prefix || e.path.startsWith(prefix))
        .map((e) => [prefix ? e.path.slice(prefix.length) : e.path, e.message]));
}

export default {
    async isDemo() {
        return (await detectMode()) === 'demo';
    },

    stations() {
        return call((d) => d.stations(true), (h, o) => h.get(`${BASE}/stations`, { ...o, params: { inactive: 1 } }));
    },
    createStation(data) {
        return call((d) => d.createStation(data), (h, o) => h.post(`${BASE}/station`, data, o));
    },
    updateStation(id, data) {
        return call((d) => d.updateStation(id, data), (h, o) => h.patch(`${BASE}/station/${id}`, data, o));
    },
    deleteStation(id) {
        return call((d) => d.deleteStation(id), (h, o) => h.delete(`${BASE}/station/${id}`, o));
    },
    orderStations(stationIds) {
        return call((d) => d.orderStations(stationIds), (h, o) => h.post(`${BASE}/stations/order`, { stationIds }, o));
    },
    stationLog(id) {
        return call((d) => d.stationLog(id), (h, o) => h.get(`${BASE}/station/${id}/log`, o));
    },

    rules() {
        return call((d) => d.rules(), (h, o) => h.get(`${BASE}/routing-rules`, o));
    },
    rule(id) {
        return call((d) => d.rule(id), (h, o) => h.get(`${BASE}/routing-rule/${id}`, o));
    },
    createRule(data) {
        return call((d) => d.createRule(data), (h, o) => h.post(`${BASE}/routing-rule`, data, o));
    },
    updateRule(id, data) {
        return call((d) => d.updateRule(id, data), (h, o) => h.patch(`${BASE}/routing-rule/${id}`, data, o));
    },
    deleteRule(id) {
        return call((d) => d.deleteRule(id), (h, o) => h.delete(`${BASE}/routing-rule/${id}`, o));
    },
    ruleLog(id) {
        return call((d) => d.ruleLog(id), (h, o) => h.get(`${BASE}/routing-rule/${id}/log`, o));
    },

    // 0.5: Zuordnung Mitarbeiter ↔ Station (ld_opus.planner)
    assignments() {
        return call((d) => demoAssignments(d).list(), (h, o) => h.get(`${BASE}/station-assignments`, o));
    },
    setUserStations(userId, stationIds, expectedStationIds) {
        return call(
            (d) => demoAssignments(d).set(userId, stationIds),
            (h, o) => h.put(`${BASE}/user/${userId}/stations`, { stationIds, expectedStationIds }, o),
        );
    },
    userStationsLog(userId) {
        return call((d) => demoAssignments(d).log(userId), (h, o) => h.get(`${BASE}/user/${userId}/stations/log`, o));
    },

    conditions() {
        return call((d) => d.conditions(), (h, o) => h.get(`${BASE}/routing/conditions`, o));
    },
    simulate(request) {
        return call((d) => d.simulate(request), (h, o) => h.post(`${BASE}/routing/simulate`, request, o));
    },
};
