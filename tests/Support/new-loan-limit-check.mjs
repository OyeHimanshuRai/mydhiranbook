// Execute the actual rendered Alpine form and both submit-button bindings, without browser/network access.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const html = readFileSync(0, 'utf8');
const script = [...html.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/g)].map(m => m[1]).find(s => s.includes("Alpine.data('dhiranCreateForm'"));
let factory;
const notices = [];
let focused = false;
const sandbox = {
    Alpine: { data: (name, create) => { factory = create; } },
    window: { Alpine: true, showToast: message => notices.push(message) },
    document: { getElementById: id => id === 'principal_amount' ? { focus: () => { focused = true; }, scrollIntoView() {} } : null },
};
vm.runInNewContext(script, sandbox);
const loanForm = html.match(/<form\b[^>]*id="fm-form"[\s\S]*?<\/form>/)[0];
const buttons = [...loanForm.matchAll(/<button\b(?=[^>]*type="submit")([^>]*)>/g)];
assert.equal(buttons.length, 2, 'Check desktop and mobile Create actions');
const disabled = buttons.map(b => b[1].match(/:disabled="([^"]+)"/)[1]);

for (const [name, state, preview] of [
    ['one paisa over the limit', 'ready', { principalProblem: true, overLimit: true, principalHint: 'Too high: these items allow up to ₹35,062.50.' }],
    ['over-limit flag alone', 'ready', { principalProblem: false, overLimit: true, principalHint: 'Over the permitted limit.' }],
    ['below minimum', 'ready', { principalProblem: true, overLimit: false, principalHint: 'The smallest loan is ₹1,000.00.' }],
    ['zero permitted amount', 'ready', { principalProblem: true, overLimit: false, principalHint: 'Too high: these items allow up to ₹0.00.' }],
    ['items not yet valued', 'ready', { principalProblem: false, overLimit: false, itemsDone: false, principalHint: 'Add the pledged items to see how much can be lent.' }],
    ['failed preview with older valid amounts', 'failed', { principalProblem: false, overLimit: false }],
]) {
    const form = factory();
    form.previewState = state; form.preview = { itemsDone: true, ...preview };
    let prevented = false;
    focused = false;
    const event = { preventDefault() { prevented = true; }, target: { querySelectorAll: () => [] } };
    form.prepareSubmit(event);
    assert.equal(prevented, true, name + ': submitting must be prevented');
    assert.equal(form.submitting, false, name + ': must remain editable');
    assert(notices.at(-1), name + ': explain why submission is blocked');
    if (state === 'ready') assert(focused, name + ': direct attention to the principal');
    for (const expression of disabled) assert.equal(vm.runInNewContext('with (form) { ' + expression + ' }', { form }), true, name + ': disable Create');
}

// Corrected values and the exact permitted boundary must remain saveable; also retain double-submit protection.
for (const principal of [1000, 20000, 35062.50]) {
    const form = factory();
    form.principal_amount = principal;
    form.previewState = 'ready'; form.preview = { principalProblem: false, overLimit: false, itemsDone: true };
    for (const expression of disabled) assert.equal(vm.runInNewContext('with (form) { ' + expression + ' }', { form }), false);
    const event = { preventDefault() { assert.fail('Valid loan blocked'); }, target: { querySelectorAll: () => [] } };
    form.prepareSubmit(event);
    assert.equal(form.submitting, true);
    let prevented = false;
    form.prepareSubmit({ preventDefault() { prevented = true; } });
    assert(prevented, 'Double submit remains blocked');
}
// Leaving a field fires `change` between the mouse going down on Create and the click. Unchanged amounts must not
// restart the lending check, or Create is disabled under the pointer and the first click is lost.
{
    let hooks;
    sandbox.window.createServerPreview = options => {
        hooks = options;
        return { schedule: () => options.onState('loading'), destroy() {} };
    };
    const form = factory();
    form.init();
    const answer = () => {
        hooks.onResult({ items: [{ rate_per_gram_at_pledge: 7000 }], goldRateApplied: true, goldRate: 7000 });
        hooks.onState('ready');
    };
    answer(); // the server fills the item rate, which is part of what was sent
    form.schedulePreview();
    assert.equal(form.previewState, 'ready', 'unchanged amounts: no new check');
    form.principal_amount = 5000;
    form.schedulePreview();
    assert.equal(form.previewState, 'loading', 'changed principal: check again');
    hooks.onState('failed');
    form.schedulePreview();
    assert.equal(form.previewState, 'loading', 'Retry after a failure');

    // A click while the check is running is remembered, not lost, and nothing is sent until the answer arrives.
    let sent = 0;
    let prevented = 0;
    const target = { requestSubmit: () => sent++ };
    const click = () => form.prepareSubmit({ preventDefault: () => prevented++, target });
    form.$nextTick = run => run();
    for (const expression of disabled) assert.equal(vm.runInNewContext('with (form) { ' + expression + ' }', { form }), false, 'Create stays clickable while checking');
    click();
    assert.deepEqual([prevented, sent, form.submitting], [1, 0, false]);
    answer();
    assert.equal(sent, 1, 'the remembered click is sent once the answer arrives');
    form.principal_amount = 6000;
    form.schedulePreview();
    click();
    form.principal_amount = 7000;
    form.schedulePreview();
    answer();
    assert.equal(sent, 1, 'an edit after the click cancels it');
}
console.log('Web New Loan limit guards OK');
