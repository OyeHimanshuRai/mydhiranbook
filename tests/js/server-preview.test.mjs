import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createServerPreview } from '../../resources/js/server-preview.js';

globalThis.document = { querySelector: () => ({ content: 'csrf' }) };
const tick = () => new Promise(resolve => setTimeout(resolve, 10));
test('a late server response cannot replace newer input', async () => {
    const pending = [], results = [], states = [];
    const preview = createServerPreview({ url: '/preview', payload: () => ({ principal_amount: 10 }),
        onResult: r => results.push(r), onState: s => states.push(s), delay: 0,
        fetcher: (url, options) => new Promise(resolve => pending.push({ resolve, options })) });
    preview.schedule(); await tick();
    preview.schedule(); await tick();
    pending[1].resolve({ ok: true, json: async () => ({ value: 'new' }) }); await tick();
    pending[0].resolve({ ok: true, json: async () => ({ value: 'old' }) }); await tick();
    assert.deepEqual(results, [{ value: 'new' }]);
    assert.deepEqual(states, ['loading', 'loading', 'ready']);
    assert.equal(pending[0].options.signal.aborted, true);
    preview.destroy();
});
test('network errors and teardown never apply stale amounts', async () => {
    const states = [];
    const preview = createServerPreview({ url: '/preview', payload: () => ({}), onResult: () => assert.fail(),
        onState: s => states.push(s), delay: 0, fetcher: async () => ({ ok: false }) });
    preview.schedule(); await tick();
    assert.deepEqual(states, ['loading', 'failed']);
    preview.schedule(); preview.destroy(); await tick();
    assert.deepEqual(states, ['loading', 'failed', 'loading']);
});
