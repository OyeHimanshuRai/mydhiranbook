import test from 'node:test';
import assert from 'node:assert/strict';
import { ToastQueue, legacyArgs, toneDuration, MAX_VISIBLE, UNDO_MS } from '../../resources/js/toast.js';

test('timings by tone; errors stay until dismissed', () => {
    assert.equal(toneDuration('success'), 4000);
    assert.equal(toneDuration('info'), 5000);
    assert.equal(toneDuration('warning'), 8000);
    assert.equal(toneDuration('error'), null);
});

test('the old showToast signatures still work', () => {
    assert.deepEqual(legacyArgs('Hi'), { message: 'Hi', tone: 'info', duration: 5000 });
    assert.deepEqual(legacyArgs('Hi', 2500), { message: 'Hi', tone: 'info', duration: 2500 });
    assert.deepEqual(legacyArgs('Bad', 'error', 8000), { message: 'Bad', tone: 'error', duration: 8000 });
    assert.deepEqual(legacyArgs('Ok', 'success'), { message: 'Ok', tone: 'success', duration: 4000 });
});

test('three show at once, the rest queue, and a dismissed toast promotes the next', () => {
    const q = new ToastQueue();
    const ids = ['a', 'b', 'c', 'd', 'e'].map((m) => q.add({ message: m, tone: 'info' }).id);
    assert.equal(q.visible().length, MAX_VISIBLE);
    assert.deepEqual(q.queued().map((t) => t.message), ['d', 'e']);
    q.remove(ids[0]);
    assert.deepEqual(q.visible().map((t) => t.message), ['b', 'c', 'd']);
});

test('an identical visible message merges instead of stacking', () => {
    const q = new ToastQueue();
    q.add({ message: 'Saved', tone: 'success' });
    const again = q.add({ message: 'Saved', tone: 'success' });
    assert.equal(q.items.length, 1);
    assert.equal(again.count, 2);
    q.add({ message: 'Saved', tone: 'error' });
    assert.equal(q.items.length, 2);
});

test('undo toasts last six seconds, never merge, and keep their callbacks', () => {
    const q = new ToastQueue();
    const undo = () => {}, commit = () => {};
    const a = q.add({ message: 'Archived', tone: 'success', undo, commit });
    const b = q.add({ message: 'Archived', tone: 'success', undo, commit });
    assert.equal(a.duration, UNDO_MS);
    assert.notEqual(a.id, b.id);
    assert.equal(a.commit, commit);
});

test('an empty message is ignored', () => {
    const q = new ToastQueue();
    assert.equal(q.add({ message: '   ' }), null);
    assert.equal(q.items.length, 0);
});
