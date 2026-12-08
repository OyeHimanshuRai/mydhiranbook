import test from 'node:test';
import assert from 'node:assert/strict';
import { createDraftClient } from '../../resources/js/ux/draft-client.js';
const ok = value => ({ ok: true, json: async () => value });

test('an edit waits for the server token before writing and preserves raw fields', async () => {
    const calls = [];
    let complete;
    const client = createDraftClient('/drafts/new-loan', 'csrf', async (url, options) => {
        calls.push({url, ...options});
        return options.method === 'GET' ? new Promise(resolve => { complete = resolve; }) : ok({});
    });
    const fields = [{ n: 'principal_amount', v: '1000.00' }];
    const saving = client.save(fields);
    assert.equal(calls.length, 1);
    complete(ok({generation: 'first', draft: null}));
    await saving;
    assert.equal(calls[1].method, 'PUT');
    assert.equal(calls[1].headers['X-CSRF-TOKEN'], 'csrf');
    assert.equal(calls[1].keepalive, true);
    assert.deepEqual(JSON.parse(calls[1].body), {generation:'first', fields});
});

test('discard uses the server replacement token for a later new draft', async () => {
    const calls = [];
    const client = createDraftClient('/draft', 'csrf', async (url, options) => {
        calls.push(options);
        return ok({generation: options.method === 'DELETE' ? 'second' : 'first', draft:null});
    });
    await client.read();
    await client.remove();
    await client.save([]);
    assert.equal(JSON.parse(calls[1].body).generation, 'first');
    assert.equal(JSON.parse(calls[2].body).generation, 'second');
});

test('an old page cannot silently acquire a fresh token and resurrect a submitted draft', async () => {
    const calls = [];
    const client = createDraftClient('/draft', 'csrf', async (url, options) => {
        calls.push(options);
        return options.method === 'GET' ? ok({generation:'old', draft:null}) : {ok:false,status:409};
    });
    await client.read();
    await assert.rejects(client.save([]), {status:409});
    await assert.rejects(client.remove(), {status:409});
    assert.equal(calls.filter(call => call.method === 'GET').length, 1);
});

test('missing server token never sends an unguarded write', async () => {
    const calls = [];
    const client = createDraftClient('/draft', '', async (url, options) => { calls.push(options); return ok({draft:null}); });
    await assert.rejects(client.save([]), /Missing draft token/);
    assert.equal(calls.length, 1);
});

test('temporary connection failure during load can recover on the next edit', async () => {
    let attempts = 0;
    const client = createDraftClient('/draft', '', async (url, options) => {
        if (++attempts === 1) throw new Error('Offline');
        return ok({generation:'recovered', draft:null});
    });
    await assert.rejects(client.read(), /Offline/);
    await client.save([]);
    assert.equal(attempts, 3);
});
