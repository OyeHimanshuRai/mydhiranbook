import test from 'node:test';
import assert from 'node:assert/strict';
import { holdFor, variantForPath } from '../../resources/js/ux/skeleton.js';

test('skeleton: once shown it stays at least 300 ms, then goes at once; a cover that never showed holds nothing', () => {
    assert.equal(holdFor(null, 1000), 0);
    assert.equal(holdFor(1000, 1010), 290);   // reply landed 10 ms after it appeared: keep it 290 ms more, no flash
    assert.equal(holdFor(1000, 1300), 0);
    assert.equal(holdFor(1000, 5000), 0);
    assert.equal(holdFor(1000, 1100, 500), 400);
});

test('skeleton: the placeholder matches the page being opened', () => {
    assert.equal(variantForPath('/dhiran/loans/create'), 'form');
    assert.equal(variantForPath('/dhiran/settings'), 'form');
    assert.equal(variantForPath('/dhiran/old-loans/upload'), 'form');
    assert.equal(variantForPath('/dhiran/loans/42'), 'detail');
    assert.equal(variantForPath('/dhiran/borrowers/7'), 'detail');
    assert.equal(variantForPath('/dhiran/loans'), 'table');
    assert.equal(variantForPath('/dhiran/borrowers'), 'table');
    assert.equal(variantForPath('/dhiran/reports/overdue'), 'table');
    assert.equal(variantForPath('/dhiran/activity', true), 'table');
    assert.equal(variantForPath('/dhiran/activity', false), 'detail');
});
