// Unit-Tests der reinen Hilfsfunktionen der Administration (Bedienung Runde 2: B4 „Heute fällig“, Zähler der Leiste).
// Aufruf (Node 20): node --experimental-detect-module --test tests/Administration/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { DUE_SOON, isDueSoon, workspaceCount } from '../../src/Resources/app/administration/src/module/ld-opus/constants.js';

const item = (urgency) => ({ job: { urgency } });

test('Heute fällig: überfällig, heute und ohne Termin sichtbar, später nicht', () => {
    assert.deepEqual(DUE_SOON, ['overdue', 'today', 'none']);
    assert.equal(isDueSoon(item('overdue')), true);
    assert.equal(isDueSoon(item('today')), true);
    assert.equal(isDueSoon(item('none')), true);
    assert.equal(isDueSoon(item('normal')), false);
});

test('Heute fällig: fehlende Dringlichkeit zählt wie ohne Termin', () => {
    assert.equal(isDueSoon({ job: {} }), true);
    assert.equal(isDueSoon(null), true);
});

test('Zähler: offene Schritte aller Stationen, ohne fertig heute', () => {
    const stations = [
        { counts: { waiting: 3, inProgress: 1, blocked: 0, overdue: 0, doneToday: 7 } },
        { counts: { waiting: 2, inProgress: 0, blocked: 0, overdue: 0, doneToday: 1 } },
    ];
    assert.deepEqual(workspaceCount(stations), { count: 6, warn: false });
});

test('Zähler: Warnung bei Überfälligem oder Angehaltenem', () => {
    assert.deepEqual(workspaceCount([{ counts: { waiting: 1, overdue: 1 } }]), { count: 1, warn: true });
    assert.deepEqual(workspaceCount([{ counts: { blocked: 2 } }]), { count: 2, warn: true });
});

test('Zähler: ohne Stationen 0, fehlende Zahlen zählen als 0', () => {
    assert.deepEqual(workspaceCount([]), { count: 0, warn: false });
    assert.deepEqual(workspaceCount(undefined), { count: 0, warn: false });
    assert.deepEqual(workspaceCount([{}]), { count: 0, warn: false });
});
