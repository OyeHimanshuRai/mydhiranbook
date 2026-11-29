import test from 'node:test';
import assert from 'node:assert/strict';
import { toastSettings, showFlashes } from '../../resources/js/toast.js';

test('successful actions hold for five seconds; explicit durations still win', () => {
    assert.deepEqual(toastSettings('success'), { tone: 'success', duration: 5000 });
    assert.deepEqual(toastSettings('success', 7000), { tone: 'success', duration: 7000 });
    assert.deepEqual(toastSettings(2500), { tone: null, duration: 2500 });
    assert.deepEqual(toastSettings('error'), { tone: 'error', duration: 4000 });
});

test('a confirmed server save is shown once and holds long enough to read', () => {
    let flash = { content: 'Receipt settings saved.', remove() { flash = null; } };
    const doc = { querySelector: selector => selector === 'meta[name="flash-success"]' ? flash : null };
    const shown = [];
    const show = (...args) => shown.push(args);
    showFlashes(doc, show);
    showFlashes(doc, show);
    assert.deepEqual(shown, [['Receipt settings saved.', 'success', 5000]]);
});

test('failures keep their error tone and longer reading time', () => {
    let flash = { content: 'Could not save.', remove() { flash = null; } };
    const shown = [];
    showFlashes({ querySelector: selector => selector === 'meta[name="flash-error"]' ? flash : null }, (...args) => shown.push(args));
    assert.deepEqual(shown, [['Could not save.', 'error', 8000]]);
});
