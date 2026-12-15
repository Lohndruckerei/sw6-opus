// Unit-Tests der linken Leiste (Admin-Design 3.0, DESIGN.md 7.18): Einträge, Zähler, Hinweise und gemeinsame Abfrage.
// Aufruf (Node 20): node --experimental-detect-module --test tests/Administration/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    buildCounts, buildEntries, buildNotices, sharedLoader, stationTypeCounts, METRICS_ENTRY, SETUP_ENTRY, WORKSPACE_ROUTE,
} from '../../src/Resources/app/administration/src/module/ld-opus/workspace-nav.js';

const stations = [
    { id: 'b', name: 'Laminieren', position: 20, icon: 'regular-layer-group', counts: { waiting: 2, inProgress: 1, blocked: 1, overdue: 0, doneToday: 5 } },
    { id: 'a', name: 'Mimaki A', position: 10, icon: null, counts: { waiting: 3, inProgress: 0, blocked: 0, overdue: 2, doneToday: 1 } },
];
const tc = (key, n, values) => `${key}|${n}|${values.station}`;

test('Einträge: Stationen nach Position, Ziel ist die Station, Einrichtung zuletzt', () => {
    const entries = buildEntries(stations, { canSetup: true });
    assert.deepEqual(entries.map((e) => e.name), ['a', 'b', SETUP_ENTRY]);
    assert.deepEqual(entries[0], { name: 'a', label: 'Mimaki A', icon: 'regular-cog', to: { name: WORKSPACE_ROUTE, params: { stationId: 'a' } } });
    assert.equal(entries[2].setup, true);
    assert.deepEqual(entries[2].to, { name: 'ld.opus.setup', params: { tab: 'stationen' } });
});

test('Einträge: Kennzahlen nur mit Recht, unter Einrichtung', () => {
    const entries = buildEntries(stations, { canMetrics: true, canSetup: true });
    assert.deepEqual(entries.map((e) => e.name), ['a', 'b', METRICS_ENTRY, SETUP_ENTRY]);
    assert.equal(entries[2].setup, true);
    assert.deepEqual(buildEntries([], { canSetup: true }).map((e) => e.name), [SETUP_ENTRY]);
});

test('Einträge: ohne Pflege-Recht keine Einrichtung in der Leiste (U1)', () => {
    assert.deepEqual(buildEntries(stations).map((e) => e.name), ['a', 'b']);
    assert.deepEqual(buildEntries(stations, { canMetrics: true }).map((e) => e.name), ['a', 'b', METRICS_ENTRY]);
    assert.deepEqual(buildEntries([]), []);
});

test('Zähler: offene Schritte je Station, Warnung bei überfällig oder angehalten', () => {
    assert.deepEqual(buildCounts(stations), { b: { count: 4, warn: true }, a: { count: 3, warn: true } });
    assert.deepEqual(buildCounts([{ id: 'c', counts: { waiting: 1 } }]), { c: { count: 1, warn: false } });
    assert.deepEqual(buildCounts(undefined), {});
});

test('Hinweise: überfällig (err) und angehalten (warn) je Station mit Ziel', () => {
    const notices = buildNotices(stations, tc);
    assert.deepEqual(notices, [
        { key: 'opus.overdue.a', level: 'err', text: 'ld-opus.notices.overdue|2|Mimaki A', to: { name: WORKSPACE_ROUTE, params: { stationId: 'a' } } },
        { key: 'opus.blocked.b', level: 'warn', text: 'ld-opus.notices.blocked|1|Laminieren', to: { name: WORKSPACE_ROUTE, params: { stationId: 'b' } } },
    ]);
    assert.deepEqual(buildNotices([{ id: 'c', name: 'C', counts: { waiting: 4 } }], tc), []);
});

test('Gemeinsame Abfrage: einmal je Frist, reset lädt frisch, Fehler wird nicht gemerkt', async () => {
    let calls = 0;
    let clock = 0;
    let fail = false;
    const load = sharedLoader(() => {
        calls += 1;
        if (fail) {
            throw new Error('weg');
        }
        return calls;
    }, 1000, () => clock);
    assert.equal(await load(), 1);
    assert.equal(await load(), 1);
    clock = 1500;
    assert.equal(await load(), 2);
    load.reset();
    assert.equal(await load(), 3);
    load.reset();
    fail = true;
    await assert.rejects(load());
    fail = false;
    assert.equal(await load(), 5);
});

test('Ordo-Stationstyp opus.station: Zähler je Ordo-Station aus den zugeordneten Opus-Maschinen', () => {
    const counts = { a: { count: 3, warn: false }, b: { count: 2, warn: true }, c: { count: null } };
    const result = stationTypeCounts([
        { id: 'o1', config: { opusStationIds: ['a', 'b'] } },
        { id: 'o2', config: { opusStationIds: ['a'] } },
        { id: 'o3', config: { opusStationIds: ['c', 'x'] } },
        { id: 'o4', config: {} },
    ], counts);
    assert.deepEqual(result, {
        o1: { count: 5, warn: true },
        o2: { count: 3, warn: false },
        o3: { count: null },
        o4: { count: null },
    });
    assert.deepEqual(stationTypeCounts(null, counts), {});
});
