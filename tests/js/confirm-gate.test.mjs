import test from 'node:test';
import assert from 'node:assert/strict';
import { gateOpen } from '../../resources/js/confirm-gate.js';

test('gate opens only with the box ticked and the exact loan number (case and spaces forgiven)', () => {
    assert.equal(gateOpen(true, 'DH-000018', 'DH-000018'), true);
    assert.equal(gateOpen(true, ' dh-000018 ', 'DH-000018'), true);
    assert.equal(gateOpen(false, 'DH-000018', 'DH-000018'), false);
    assert.equal(gateOpen(true, 'DH-000019', 'DH-000018'), false);
    assert.equal(gateOpen(true, '', 'DH-000018'), false);
    assert.equal(gateOpen(true, '', ''), false);
});
