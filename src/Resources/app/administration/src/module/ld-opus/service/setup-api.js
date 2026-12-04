/**
 * Admin-API 0.2 für die Einrichtung (docs/contract/admin-api.yaml): Stationen pflegen, Routing-Regeln,
 * Bedingungstypen, Simulator, Änderungsprotokoll; 0.5 Zuordnung; 0.7 Prozesse und Einstellungsarten.
 *
 * Testdaten: Solange die Routen fehlen (GET routing-rules antwortet 404 ohne OPUS-Code), arbeitet die Einrichtung
 * mit den Beispielfällen des Vertrags (setup-demo.js) – auch für die Stationen, damit Regeln und Stationen
 * zusammenpassen. Die Stationsansicht ist davon unabhängig (opus-api.js).
 */
import { apiError } from './opus-api';
import assignmentsFixture from '../../../../../../../../docs/contract/fixtures/admin/v05/station-assignments.json';
import processesFixture from '../../../../../../../../docs/contract/fixtures/admin/v07/processes.json';
import settingTypesFixture from '../../../../../../../../docs/contract/fixtures/admin/v07/setting-types.json';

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

/**
 * Testdaten des Stations-Editors (Beispielfälle v07), nur im Speicher. Prüft nur das Nötigste (Name, Schlüssel,
 * „wird benutzt“), damit die Oberfläche auch ohne Kern 0.7 bedienbar ist.
 */
function demoEditor(d) {
    if (!d.editor) {
        const copy = (value) => JSON.parse(JSON.stringify(value));
        const processes = copy(processesFixture.processes);
        const types = copy(settingTypesFixture.settingTypes);
        const logs = {};
        const id = () => Shopware.Utils.createId();
        const lang = () => (Shopware.Store.get('session').currentLocale === 'en-GB' ? 'en-GB' : 'de-DE');
        const label = (name) => name?.[lang()] || name?.['de-DE'] || '';
        const log = (subject, action, oldValue, newValue) => {
            (logs[subject] = logs[subject] || []).unshift({ action, actor: currentActor(), oldValue, newValue, createdAt: new Date().toISOString() });
        };
        const invalid = (path, message) => ({ response: { status: 422, data: { errors: [{ status: '422', code: 'OPUS__VALIDATION_FAILED', detail: message, meta: { errors: [{ path, message }] } }] } } });
        const inUse = (code, detail) => ({ response: { status: 409, data: { errors: [{ status: '409', code, detail, meta: {} }] } } });
        const sorted = (list, all) => ({ list: (all ? list : list.filter((e) => e.active)).sort((a, b) => a.position - b.position || a.label.localeCompare(b.label)) });
        const option = (o) => ({ key: o.key, name: o.name, label: label(o.name), active: o.active !== false });
        d.editor = {
            processes: (all) => ({ processes: copy(sorted(processes, all).list) }),
            createProcess(data) {
                if (!data.name?.['de-DE']?.trim()) {
                    throw invalid('name/de-DE', 'Bitte einen Namen angeben, z. B. „Laminieren“.');
                }
                const p = { id: id(), name: data.name, label: label(data.name), position: data.position ?? Math.max(0, ...processes.map((e) => e.position)) + 10, mode: data.mode || 'required', defaultStationId: null, active: data.active !== false, stationIds: [], inUse: false, counts: { withoutStation: 0 } };
                processes.push(p);
                log(p.id, 'created', null, data);
                return copy(p);
            },
            updateProcess(pid, data) {
                const p = processes.find((e) => e.id === pid);
                log(pid, 'updated', Object.fromEntries(Object.keys(data).map((k) => [k, p[k]])), data);
                Object.assign(p, data, data.name ? { label: label(data.name) } : {});
                return copy(p);
            },
            deleteProcess(pid) {
                const p = processes.find((e) => e.id === pid);
                if (p.inUse) {
                    throw inUse('OPUS__PROCESS_IN_USE', `„${p.label}“ wird noch gebraucht. Statt zu löschen bitte deaktivieren.`);
                }
                processes.splice(processes.indexOf(p), 1);
                return null;
            },
            orderProcesses(ids) {
                ids.forEach((pid, index) => { processes.find((e) => e.id === pid).position = (index + 1) * 10; });
                log(ids[0], 'reordered', null, { processIds: ids });
                return this.processes(true);
            },
            settingTypes: (all) => ({ settingTypes: copy(sorted(types, all).list) }),
            createSettingType(data) {
                if (!/^[a-z][a-z0-9_]{0,63}$/.test(data.key || '')) {
                    throw invalid('key', 'Schlüssel: Kleinbuchstaben, Ziffern und _, z. B. „print_mode“.');
                }
                if (types.some((t) => t.key === data.key)) {
                    throw invalid('key', `Den Schlüssel „${data.key}“ gibt es schon.`);
                }
                const t = { id: id(), key: data.key, name: data.name, label: label(data.name), kind: data.kind, options: (data.options || []).map(option), unit: data.unit ?? null, help: data.help ?? null, helpText: label(data.help) || null, position: data.position ?? Math.max(0, ...types.map((e) => e.position)) + 10, active: data.active !== false, inUse: false };
                types.push(t);
                log(t.id, 'created', null, data);
                return copy(t);
            },
            updateSettingType(tid, data) {
                const t = types.find((e) => e.id === tid);
                log(tid, 'updated', Object.fromEntries(Object.keys(data).map((k) => [k, t[k]])), data);
                Object.assign(t, data, data.name ? { label: label(data.name) } : {}, data.options ? { options: data.options.map(option) } : {}, 'help' in data ? { helpText: label(data.help) || null } : {});
                return copy(t);
            },
            deleteSettingType(tid) {
                const t = types.find((e) => e.id === tid);
                if (t.inUse) {
                    throw inUse('OPUS__SETTING_TYPE_IN_USE', `„${t.label}“ wird noch gebraucht. Statt zu löschen bitte deaktivieren.`);
                }
                types.splice(types.indexOf(t), 1);
                return null;
            },
            log: (subject) => ({ entries: logs[subject] || [] }),
        };
    }
    return d.editor;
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

    // 0.7: Prozesse und Einstellungsarten (lesen viewer, pflegen admin)
    processes() {
        return call((d) => demoEditor(d).processes(true), (h, o) => h.get(`${BASE}/processes`, { ...o, params: { inactive: 1 } }));
    },
    createProcess(data) {
        return call((d) => demoEditor(d).createProcess(data), (h, o) => h.post(`${BASE}/process`, data, o));
    },
    updateProcess(id, data) {
        return call((d) => demoEditor(d).updateProcess(id, data), (h, o) => h.patch(`${BASE}/process/${id}`, data, o));
    },
    deleteProcess(id) {
        return call((d) => demoEditor(d).deleteProcess(id), (h, o) => h.delete(`${BASE}/process/${id}`, o));
    },
    orderProcesses(processIds) {
        return call((d) => demoEditor(d).orderProcesses(processIds), (h, o) => h.post(`${BASE}/processes/order`, { processIds }, o));
    },
    processLog(id) {
        return call((d) => demoEditor(d).log(id), (h, o) => h.get(`${BASE}/process/${id}/log`, o));
    },
    settingTypes() {
        return call((d) => demoEditor(d).settingTypes(true), (h, o) => h.get(`${BASE}/setting-types`, { ...o, params: { inactive: 1 } }));
    },
    createSettingType(data) {
        return call((d) => demoEditor(d).createSettingType(data), (h, o) => h.post(`${BASE}/setting-type`, data, o));
    },
    updateSettingType(id, data) {
        return call((d) => demoEditor(d).updateSettingType(id, data), (h, o) => h.patch(`${BASE}/setting-type/${id}`, data, o));
    },
    deleteSettingType(id) {
        return call((d) => demoEditor(d).deleteSettingType(id), (h, o) => h.delete(`${BASE}/setting-type/${id}`, o));
    },
    settingTypeLog(id) {
        return call((d) => demoEditor(d).log(id), (h, o) => h.get(`${BASE}/setting-type/${id}/log`, o));
    },

    conditions() {
        return call((d) => d.conditions(), (h, o) => h.get(`${BASE}/routing/conditions`, o));
    },
    simulate(request) {
        return call((d) => d.simulate(request), (h, o) => h.post(`${BASE}/routing/simulate`, request, o));
    },
};
