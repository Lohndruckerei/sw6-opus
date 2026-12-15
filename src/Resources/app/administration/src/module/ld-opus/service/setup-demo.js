/**
 * Testdaten für die Einrichtung (Admin-API 0.2: Stationen pflegen, Routing-Regeln, Bedingungstypen, Simulator),
 * solange die Routen der Produktion fehlen. Nur im Browser, nichts wird gespeichert.
 *
 * Quelle: docs/contract/fixtures/admin/stations.json, routing/rules.json, routing/conditions.json. Der Simulator
 * rechnet wie die RoutingEngine der Produktion (Standard-Route = aktive Stationen mit inDefaultRoute nach position;
 * Regeln nach Priorität absteigend, dann Name; Aktionen mit reason-Codes aus dem Vertrag).
 */
import stationsFixture from '../../../../../../../../docs/contract/fixtures/admin/stations.json';
import rulesFixture from '../../../../../../../../docs/contract/fixtures/admin/routing/rules.json';
import conditionsFixture from '../../../../../../../../docs/contract/fixtures/admin/routing/conditions.json';
import assignmentsFixture from '../../../../../../../../docs/contract/fixtures/admin/v05/station-assignments.json';
import processesFixture from '../../../../../../../../docs/contract/fixtures/admin/v07/processes.json';
import settingTypesFixture from '../../../../../../../../docs/contract/fixtures/admin/v07/setting-types.json';
import printConditionsFixture from '../../../../../../../../docs/contract/fixtures/admin/v015/conditions-print.json';

const clone = (value) => JSON.parse(JSON.stringify(value));
const ID_CHARS = '0123456789abcdef';
const newId = () => Array.from({ length: 32 }, () => ID_CHARS[Math.floor(Math.random() * 16)]).join('');

/** Fehler wie eine Server-Antwort (axios), damit apiError der Vorlage ihn liest. */
function opusError(status, code, detail, meta = {}) {
    return { status, code, detail, meta, response: { status, data: { errors: [{ status: String(status), code, detail, meta }] } } };
}

const now = () => new Date().toISOString().replace(/\.\d{3}Z$/, '+00:00');

export function createSetupDemo(actor) {
    const stations = clone(stationsFixture.stations).map((station) => ({
        ...station,
        counts: { waiting: 0, inProgress: 0, blocked: 0, doneToday: 0, upcoming: 0, overdue: 0 },
    }));
    const rules = clone(rulesFixture.rules);
    const logs = {};
    // 0.15: Bedingungstyp „Druck“ und vocabulary.print aus dem Beispiel v015 dazu
    const vocabulary = { ...clone(conditionsFixture.vocabulary), print: clone(printConditionsFixture.vocabulary.print) };
    const conditionTypes = [...clone(conditionsFixture.types), ...clone(printConditionsFixture.types.filter((t) => t.kind === 'printKeys'))];
    const PRINT_FIELDS = Object.fromEntries(vocabulary.print.map((f) => [f.field, f]));

    const brief = (s) => ({ id: s.id, name: s.name, shortName: s.shortName, color: s.color, icon: s.icon });
    const stationById = (id) => stations.find((s) => s.id === id) || null;
    const sortedStations = () => [...stations].sort((a, b) => (a.position - b.position) || a.name.localeCompare(b.name));
    const sortedRules = () => [...rules].sort((a, b) => (b.priority - a.priority) || a.name.localeCompare(b.name));

    function addLog(kind, id, action, oldValue, newValue) {
        const key = `${kind}:${id}`;
        logs[key] = logs[key] || [];
        logs[key].unshift({ action, actor: clone(actor), oldValue, newValue, createdAt: now() });
    }

    function rulesUsing(stationId) {
        return rules.filter((rule) => (rule.actions || []).some((a) => a.stationId === stationId || a.withStationId === stationId))
            .map((rule) => ({ id: rule.id, name: rule.name }));
    }

    function refreshInUse() {
        stations.forEach((s) => {
            // Testdaten: die Stationen der Beispiel-Jobs haben Arbeitsschritte; neue Stationen nicht
            s.inUse = Boolean(s.hasSteps) || rulesUsing(s.id).length > 0;
        });
    }
    stations.forEach((s) => { s.hasSteps = true; });

    const publicStation = (s) => {
        const { hasSteps, ...rest } = s;
        return clone(rest);
    };

    // ---------------- Prüfung (wie RoutingRuleValidator / Stationsprüfung der Produktion) ----------------
    function validateStation(data, currentId) {
        const errors = [];
        if (data.name !== undefined && !String(data.name || '').trim()) {
            errors.push({ path: 'name', message: 'Name angeben, z. B. „Laminieren“.' });
        }
        if (data.shortName !== undefined) {
            const short = String(data.shortName || '').trim();
            if (!short) {
                errors.push({ path: 'shortName', message: 'Kürzel angeben, z. B. „LA“.' });
            } else if (short.length > 8) {
                errors.push({ path: 'shortName', message: 'Kürzel höchstens 8 Zeichen.' });
            } else if (stations.some((s) => s.id !== currentId && s.shortName.toLowerCase() === short.toLowerCase())) {
                errors.push({ path: 'shortName', message: `Das Kürzel „${short}“ hat schon eine andere Station.` });
            }
        }
        if (data.dataCheck === true && stations.some((s) => s.id !== currentId && s.dataCheck)) {
            const other = stations.find((s) => s.id !== currentId && s.dataCheck);
            errors.push({ path: 'dataCheck', message: `„${other.name}“ ist schon die Station der Datenprüfung.` });
        }
        if (data.capacity !== undefined && data.capacity !== null && !(Number.isInteger(data.capacity) && data.capacity >= 1)) {
            errors.push({ path: 'capacity', message: 'Kapazität als ganze Zahl ab 1 oder leer lassen.' });
        }
        return errors;
    }

    const LIST_TYPES = ['calculation', 'material'];
    const NUMBER_OPS = ['gt', 'gte', 'lt', 'lte', 'eq'];
    function validateNode(node, path, depth, errors) {
        if (!node || typeof node !== 'object') {
            errors.push({ path, message: 'Bedingung fehlt.' });
            return;
        }
        if (node.type === 'all' || node.type === 'any') {
            if (depth >= 5) {
                errors.push({ path, message: 'Höchstens 5 Ebenen verschachteln.' });
                return;
            }
            (node.conditions || []).forEach((child, i) => validateNode(child, `${path}/conditions/${i}`, depth + 1, errors));
            return;
        }
        if (LIST_TYPES.includes(node.type) || node.type === 'option') {
            if (node.type === 'option' && !node.group) {
                errors.push({ path: `${path}/group`, message: 'Optionsgruppe wählen, z. B. „laminat“.' });
            }
            if (!Array.isArray(node.values) || !node.values.length) {
                errors.push({ path: `${path}/values`, message: 'Mindestens einen Wert wählen.' });
            }
            return;
        }
        if (node.type === 'format' || node.type === 'quantity') {
            if (!NUMBER_OPS.includes(node.operator)) {
                errors.push({ path: `${path}/operator`, message: 'Vergleich wählen.' });
            }
            if (typeof node.value !== 'number' || Number.isNaN(node.value)) {
                errors.push({ path: `${path}/value`, message: 'Zahl angeben.' });
            }
            return;
        }
        if (node.type === 'express') {
            return;
        }
        if (node.type === 'print') {
            const field = PRINT_FIELDS[node.field];
            if (!field) {
                errors.push({ path: `${path}/field`, message: 'Angabe wählen: Bedruckte Seiten, Weißdruck oder Lage des Weiß.' });
                return;
            }
            const allowed = field.values.map((v) => v.key);
            if (!Array.isArray(node.values) || !node.values.length) {
                errors.push({ path: `${path}/values`, message: 'Mindestens einen Wert wählen.' });
            } else if (node.values.some((v) => !allowed.includes(v))) {
                errors.push({ path: `${path}/values`, message: `Erlaubt für ${field.label}: ${field.values.map((v) => v.label).join(', ')}.` });
            }
            return;
        }
        errors.push({ path: `${path}/type`, message: 'Unbekannter Bedingungstyp.' });
    }

    function validateRule(data) {
        const errors = [];
        if (!String(data.name || '').trim()) {
            errors.push({ path: 'name', message: 'Name angeben, z. B. „Laminat ≠ ohne → Laminieren“.' });
        }
        if (data.conditions) {
            validateNode(data.conditions, 'conditions', 0, errors);
        }
        if (!Array.isArray(data.actions) || !data.actions.length) {
            errors.push({ path: 'actions', message: 'Mindestens eine Aktion angeben.' });
        } else {
            data.actions.forEach((action, i) => {
                const path = `actions/${i}`;
                if (action.type !== 'setPriority' && !stationById(action.stationId)) {
                    errors.push({ path: `${path}/stationId`, message: 'Station wählen.' });
                }
                if (action.type === 'replaceStation' && !stationById(action.withStationId)) {
                    errors.push({ path: `${path}/withStationId`, message: 'Ersatzstation wählen.' });
                }
                if (action.type === 'setNote' && !String(action.note || '').trim()) {
                    errors.push({ path: `${path}/note`, message: 'Hinweis eintragen.' });
                }
                if (action.type === 'setPriority' && !Number.isInteger(action.value)) {
                    errors.push({ path: `${path}/value`, message: 'Priorität als ganze Zahl.' });
                }
            });
        }
        return errors;
    }

    function invalid(errors) {
        return opusError(422, 'OPUS__VALIDATION_FAILED',
            `Bitte die markierten Felder prüfen: ${errors.length === 1 ? '1 Angabe fehlt oder passt nicht' : `${errors.length} Angaben fehlen oder passen nicht`}.`,
            { errors });
    }

    // ---------------- Kurzform (summary) ----------------
    const OPS = { in: 'ist', notIn: 'ist nicht', gt: '>', gte: '≥', lt: '<', lte: '≤', eq: '=' };
    const DIMS = { width: 'Breite', height: 'Höhe', longSide: 'lange Seite', shortSide: 'kurze Seite', area: 'Fläche' };
    const labelOf = (type, key, group) => {
        if (type === 'option') {
            const g = vocabulary.options.find((o) => o.group === group);
            return g?.values.find((v) => v.key === key)?.label || key;
        }
        return (vocabulary[type] || []).find((v) => v.key === key)?.label || key;
    };
    function nodeText(node) {
        if (!node) {
            return 'immer';
        }
        if (node.type === 'all' || node.type === 'any') {
            const parts = (node.conditions || []).map(nodeText);
            if (!parts.length) {
                return 'immer';
            }
            return parts.join(node.type === 'all' ? ' und ' : ' oder ');
        }
        const values = (node.values || []).map((v) => `„${labelOf(node.type, v, node.group)}“`).join(', ');
        switch (node.type) {
            case 'calculation': return `Kalkulation ${OPS[node.operator]} ${values}`;
            case 'material': return `Material ${OPS[node.operator]} ${values}`;
            case 'option': {
                const g = vocabulary.options.find((o) => o.group === node.group)?.label || node.group;
                return `${g} ${OPS[node.operator]} ${values}`;
            }
            case 'format': return `${DIMS[node.dimension] || node.dimension} ${OPS[node.operator]} ${node.value} ${node.dimension === 'area' ? 'm²' : 'mm'}`;
            case 'quantity': return `Menge ${OPS[node.operator]} ${node.value}`;
            case 'express': return node.value ? 'Express ja' : 'Express nein';
            case 'print': {
                const field = PRINT_FIELDS[node.field];
                const names = (node.values || []).map((v) => field?.values.find((x) => x.key === v)?.label || v).join(' oder ');
                return `Druck: ${field?.label || node.field} ${node.operator === 'notIn' ? 'nicht ' : ''}${names}`;
            }
            default: return node.type;
        }
    }
    function actionsText(actions) {
        return (actions || []).map((a) => {
            const s = stationById(a.stationId)?.name || '?';
            switch (a.type) {
                case 'addStation': return `+ ${s}${a.note ? ', mit Hinweis' : ''}`;
                case 'removeStation': return `− ${s}`;
                case 'replaceStation': return `${s} → ${stationById(a.withStationId)?.name || '?'}${a.note ? ', mit Hinweis' : ''}`;
                case 'setNote': return `Hinweis an ${s}`;
                case 'setPriority': return `Priorität ${a.value}`;
                default: return a.type;
            }
        }).join(' · ');
    }
    const withSummary = (rule) => ({ ...rule, summary: { conditions: nodeText(rule.conditions), actions: actionsText(rule.actions) } });

    // ---------------- Simulator ----------------
    function input(configuration, quantity, express) {
        const options = {};
        (configuration?.options || []).forEach((o) => { options[o.group] = o.value; });
        const f = configuration?.format || null;
        return {
            calculation: configuration?.calculation?.key || null,
            material: configuration?.material?.key || null,
            options,
            print: configuration?.print || null,
            width: f?.widthMm ?? null,
            height: f?.heightMm ?? null,
            quantity: Math.max(1, quantity || 1),
            express: express ?? (options.express ? options.express !== 'nein' : false),
        };
    }
    function dimension(inp, d) {
        if (inp.width === null || inp.height === null) {
            return null;
        }
        return { width: inp.width, height: inp.height, longSide: Math.max(inp.width, inp.height), shortSide: Math.min(inp.width, inp.height), area: inp.width * inp.height / 1e6 }[d] ?? null;
    }
    const compare = (v, op, limit) => (v === null ? false : { gt: v > limit, gte: v >= limit, lt: v < limit, lte: v <= limit, eq: Math.abs(v - limit) < 1e-4 }[op] ?? false);
    const inList = (v, node) => (v === null || v === undefined ? false : (node.operator === 'notIn' ? !node.values.includes(v) : node.values.includes(v)));
    function matches(node, inp) {
        if (!node) {
            return true;
        }
        if (node.type === 'all' || node.type === 'any') {
            const children = node.conditions || [];
            if (!children.length) {
                return true;
            }
            return node.type === 'all' ? children.every((c) => matches(c, inp)) : children.some((c) => matches(c, inp));
        }
        switch (node.type) {
            case 'calculation': return inList(inp.calculation, node);
            case 'material': return inList(inp.material, node);
            case 'option': return inList(inp.options[node.group], node);
            case 'format': return compare(dimension(inp, node.dimension), node.operator, node.value);
            case 'quantity': return compare(inp.quantity, node.operator, node.value);
            case 'express': return inp.express === Boolean(node.value);
            // 0.15: fehlt die Angabe (oder das Feld), trifft die Bedingung nie zu – auch nicht bei notIn
            case 'print': return inList(inp.print?.[node.field] ?? null, node);
            default: return false;
        }
    }

    const INFO = {
        unknown_station: 'Station unbekannt oder inaktiv – Aktion übersprungen.',
        not_in_route: 'Station ist nicht in der Route – nichts zu tun.',
        already_in_route: 'Station ist schon in der Route.',
        note_added: 'Station ist schon in der Route – nur der Hinweis wurde ergänzt.',
        replacement_unknown: 'Ersatzstation unbekannt oder inaktiv – Aktion übersprungen.',
        empty_note: 'Hinweis ist leer – Aktion übersprungen.',
        missing_value: 'Wert fehlt – Aktion übersprungen.',
        unknown_action: 'Unbekannte Aktion – übersprungen.',
    };

    function simulate(request) {
        const active = sortedStations().filter((s) => s.active);
        const activeIds = new Set(active.map((s) => s.id));
        const order = new Map(active.map((s, i) => [s.id, i]));
        const route = new Map();
        active.filter((s) => s.inDefaultRoute).forEach((s) => route.set(s.id, { origin: { type: 'route', ruleId: null, ruleName: null }, note: null }));
        const inp = input(request.configuration, request.quantity, request.express);
        let priority = inp.express ? 10 : 0;

        let list = rules.filter((r) => r.active).map((r) => ({ ...r }));
        const draft = request.draftRule;
        if (draft) {
            list = list.filter((r) => r.id !== draft.id);
            if (draft.active !== false) {
                list.push({ ...draft, priority: draft.priority ?? 0, isDraft: true });
            }
        }
        list.sort((a, b) => (b.priority - a.priority) || a.name.localeCompare(b.name));

        const applied = [];
        const trace = list.map((rule) => {
            const matched = matches(rule.conditions, inp);
            const origin = { type: 'rule', ruleId: rule.isDraft ? (rule.id || null) : rule.id, ruleName: rule.name, ...(rule.isDraft ? { draft: true } : {}) };
            const actions = !matched ? [] : (rule.actions || []).map((a) => {
                const station = stationById(a.stationId);
                const with_ = stationById(a.withStationId);
                const res = (ok, reason) => ({ type: a.type || 'unknown', applied: ok, station: station ? brief(station) : null, withStation: with_ ? brief(with_) : null, reason, info: reason ? INFO[reason] : null });
                const note = String(a.note || '').trim() || null;
                const addNote = (id) => {
                    if (note) {
                        const e = route.get(id);
                        e.note = e.note ? `${e.note}\n${note}` : note;
                    }
                };
                switch (a.type) {
                    case 'addStation':
                        if (!station || !activeIds.has(station.id)) return res(false, 'unknown_station');
                        if (route.has(station.id)) {
                            if (note) { addNote(station.id); return res(true, 'note_added'); }
                            return res(false, 'already_in_route');
                        }
                        route.set(station.id, { origin, note: null });
                        addNote(station.id);
                        return res(true, null);
                    case 'removeStation':
                        if (!station || !route.has(station.id)) return res(false, 'not_in_route');
                        route.delete(station.id);
                        return res(true, null);
                    case 'replaceStation':
                        if (!station || !route.has(station.id)) return res(false, 'not_in_route');
                        if (!with_ || !activeIds.has(with_.id)) return res(false, 'replacement_unknown');
                        route.delete(station.id);
                        if (!route.has(with_.id)) route.set(with_.id, { origin, note: null });
                        addNote(with_.id);
                        return res(true, null);
                    case 'setNote':
                        if (!station || !route.has(station.id)) return res(false, 'not_in_route');
                        if (!note) return res(false, 'empty_note');
                        addNote(station.id);
                        return res(true, null);
                    case 'setPriority':
                        if (!Number.isInteger(a.value)) return res(false, 'missing_value');
                        priority = a.value;
                        return res(true, null);
                    default:
                        return res(false, 'unknown_action');
                }
            });
            if (actions.some((x) => x.applied)) {
                applied.push({ id: origin.ruleId, name: rule.name, ...(rule.isDraft ? { draft: true } : {}) });
            }
            return { ruleId: origin.ruleId, name: rule.name, priority: rule.priority, ...(rule.isDraft ? { draft: true } : {}), matched, actions };
        });

        const steps = [...route.entries()]
            .sort((a, b) => order.get(a[0]) - order.get(b[0]))
            .map(([id, e]) => ({ station: brief(stationById(id)), origin: e.origin, note: e.note }));
        return { steps, priority, express: inp.express, rules: applied, trace, job: null, actualRoute: null };
    }

    refreshInUse();

    return {
        /** Beispielfälle für Zuordnung (v05) und Stations-Editor (v07), ausgewertet in setup-api.js. */
        fixtures: { assignments: assignmentsFixture, processes: processesFixture, settingTypes: settingTypesFixture },

        stations(includeInactive = true) {
            refreshInUse();
            return { stations: sortedStations().filter((s) => includeInactive || s.active).map(publicStation) };
        },
        createStation(data) {
            const errors = validateStation({ name: '', shortName: '', ...data }, null);
            if (errors.length) throw invalid(errors);
            const maxPos = Math.max(0, ...stations.map((s) => s.position));
            const station = {
                id: newId(), name: data.name.trim(), shortName: data.shortName.trim(), position: data.position ?? maxPos + 10,
                color: data.color ?? null, icon: data.icon ?? null, active: data.active ?? true, capacity: data.capacity ?? null,
                inDefaultRoute: data.inDefaultRoute ?? true, dataCheck: data.dataCheck ?? false, inUse: false, hasSteps: false,
                counts: { waiting: 0, inProgress: 0, blocked: 0, doneToday: 0, upcoming: 0, overdue: 0 },
            };
            stations.push(station);
            addLog('station', station.id, 'created', null, clone(data));
            return publicStation(station);
        },
        updateStation(id, data) {
            const station = stationById(id);
            if (!station) throw opusError(404, 'OPUS__STATION_NOT_FOUND', 'Diese Station gibt es nicht (mehr).');
            const errors = validateStation(data, id);
            if (errors.length) throw invalid(errors);
            const old = {};
            Object.keys(data).forEach((k) => { old[k] = station[k]; station[k] = typeof data[k] === 'string' ? data[k].trim() : data[k]; });
            addLog('station', id, 'updated', old, clone(data));
            refreshInUse();
            return publicStation(station);
        },
        deleteStation(id) {
            const station = stationById(id);
            if (!station) throw opusError(404, 'OPUS__STATION_NOT_FOUND', 'Diese Station gibt es nicht (mehr).');
            refreshInUse();
            if (station.inUse) {
                const used = rulesUsing(id);
                throw opusError(409, 'OPUS__STATION_IN_USE',
                    `„${station.name}“ wird noch gebraucht${station.hasSteps ? ' (Arbeitsschritte vorhanden)' : ''}${used.length ? `, Regeln: ${used.map((r) => `„${r.name}“`).join(', ')}` : ''}. Bitte deaktivieren statt löschen.`,
                    { stationId: id, stepCount: station.hasSteps ? 12 : 0, rules: used });
            }
            stations.splice(stations.indexOf(station), 1);
            addLog('station', id, 'deleted', { name: station.name }, null);
            return null;
        },
        orderStations(ids) {
            if (ids.length !== stations.length || ids.some((id) => !stationById(id))) {
                throw invalid([{ path: 'stationIds', message: 'Alle Stationen genau einmal angeben.' }]);
            }
            ids.forEach((id, index) => {
                const s = stationById(id);
                const old = s.position;
                s.position = (index + 1) * 10;
                if (old !== s.position) addLog('station', id, 'reordered', { position: old }, { position: s.position });
            });
            return this.stations(true);
        },
        stationLog(id) {
            return { entries: clone(logs[`station:${id}`] || []) };
        },

        rules() {
            return { rules: sortedRules().map(withSummary) };
        },
        rule(id) {
            const rule = rules.find((r) => r.id === id);
            if (!rule) throw opusError(404, 'OPUS__RULE_NOT_FOUND', 'Diese Regel gibt es nicht (mehr).');
            return withSummary(clone(rule));
        },
        createRule(data) {
            const errors = validateRule(data);
            if (errors.length) throw invalid(errors);
            const rule = {
                id: newId(), name: data.name.trim(), description: data.description ?? null, priority: data.priority ?? 0,
                active: data.active ?? true, conditions: data.conditions ?? null, actions: clone(data.actions), updatedAt: now(),
            };
            rules.push(rule);
            addLog('rule', rule.id, 'created', null, clone(data));
            refreshInUse();
            return withSummary(clone(rule));
        },
        updateRule(id, data) {
            const rule = rules.find((r) => r.id === id);
            if (!rule) throw opusError(404, 'OPUS__RULE_NOT_FOUND', 'Diese Regel gibt es nicht (mehr).');
            const { expectedUpdatedAt, ...changes } = data;
            if (expectedUpdatedAt && expectedUpdatedAt !== rule.updatedAt) {
                throw opusError(409, 'OPUS__RULE_CHANGED', 'Die Regel wurde inzwischen von jemand anderem geändert. Der aktuelle Stand ist geladen – bitte die Änderung erneut vornehmen.', { ruleId: id, rule: withSummary(clone(rule)) });
            }
            const merged = { ...rule, ...changes };
            const errors = validateRule(merged);
            if (errors.length) throw invalid(errors);
            const old = {};
            Object.keys(changes).forEach((k) => { old[k] = clone(rule[k]); });
            Object.assign(rule, clone(changes), { updatedAt: now() });
            addLog('rule', id, 'updated', old, clone(changes));
            refreshInUse();
            return withSummary(clone(rule));
        },
        deleteRule(id) {
            const index = rules.findIndex((r) => r.id === id);
            if (index < 0) throw opusError(404, 'OPUS__RULE_NOT_FOUND', 'Diese Regel gibt es nicht (mehr).');
            addLog('rule', id, 'deleted', { name: rules[index].name }, null);
            rules.splice(index, 1);
            refreshInUse();
            return null;
        },
        ruleLog(id) {
            return { entries: clone(logs[`rule:${id}`] || []) };
        },

        conditions() {
            return { ...clone(conditionsFixture), types: clone(conditionTypes), vocabulary: clone(vocabulary) };
        },
        simulate(request) {
            if (request.draftRule) {
                const errors = validateRule(request.draftRule).map((e) => ({ ...e, path: `draftRule/${e.path}` }));
                if (errors.length) throw invalid(errors);
            }
            return simulate(request);
        },
    };
}
