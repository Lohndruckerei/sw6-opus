// Unit-Tests der reinen Hilfsfunktionen der Administration (Bedienung Runde 2: B4 „Heute fällig“).
// Aufruf (Node 20): node --experimental-detect-module --test tests/Administration/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { DUE_SOON, isDueSoon } from '../../src/Resources/app/administration/src/module/ld-opus/constants.js';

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

test('Datenfarben: sehr dunkel, sehr hell oder mittel', async () => {
    const { colorTone } = await import('../../src/Resources/app/administration/src/module/ld-opus/constants.js');
    assert.equal(colorTone('#2b2b33'), 'dark');
    assert.equal(colorTone('#000'), 'dark');
    assert.equal(colorTone('#e0a800'), 'light');
    assert.equal(colorTone('#ffffff'), 'light');
    assert.equal(colorTone('#dc2626'), null);
    assert.equal(colorTone('#009fe3'), null);
    assert.equal(colorTone('c1'), null);
    assert.equal(colorTone(null), null);
});
