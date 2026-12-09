import test from 'node:test';
import assert from 'node:assert/strict';
import { resolveMode, parseCount, formatCount, easeOut, shouldClose, PULL_DISTANCE } from '../../resources/js/motion.js';

test('mode: saved choice wins, OS reduce caps Full at Reduced, nothing saved follows the OS', () => {
    assert.equal(resolveMode(null, false), 'full');
    assert.equal(resolveMode(null, true), 'reduced');
    assert.equal(resolveMode('full', true), 'reduced');
    assert.equal(resolveMode('reduced', false), 'reduced');
    assert.equal(resolveMode('off', false), 'off');
    assert.equal(resolveMode('off', true), 'off');
    assert.equal(resolveMode('nonsense', false), 'full');
});

test('counter: only plain positive figures of 10 or more count up; text with signs, symbols or words never does', () => {
    assert.deepEqual(parseCount('12,34,567.50'), { n: 1234567.5, dec: 2 });
    assert.deepEqual(parseCount('20,000.00'), { n: 20000, dec: 2 });
    assert.deepEqual(parseCount(' 42 '), { n: 42, dec: 0 });
    for (const bad of ['', '0', '3', '-500.00', '₹500', '1 loan', 'N/A', '1.2.3']) assert.equal(parseCount(bad), null, bad);
});

test('counter: frames use Indian grouping and the same decimals; the curve ends exactly on 1', () => {
    assert.equal(formatCount(1234567.5, 2), '12,34,567.50');
    assert.equal(formatCount(999.4, 0), '999');
    assert.equal(easeOut(0), 0);
    assert.equal(easeOut(1), 1);
    assert.ok(easeOut(0.5) > 0.5);
});

test('sheet swipe: far enough, or short and fast, closes; a slow short drag springs back', () => {
    assert.equal(shouldClose(130, 900), true);
    assert.equal(shouldClose(60, 60), true);
    assert.equal(shouldClose(60, 600), false);
    assert.equal(shouldClose(20, 10), false);
    assert.equal(shouldClose(0, 0), false);
    assert.ok(PULL_DISTANCE > 60);
});
