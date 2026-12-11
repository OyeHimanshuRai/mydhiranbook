// Real wizard handlers + preview hook, with controlled React hooks/transport; no API or database access.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import ts from 'typescript';

const root = new URL('../', import.meta.url);
function load(path, imports, extra = '') {
  const source = readFileSync(new URL(path, root), 'utf8');
  const js = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.ReactJSX, target: ts.ScriptTarget.ES2022 } }).outputText;
  const module = { exports: {} };
  vm.runInNewContext(js + extra, { module, exports: module.exports, require: name => {
    assert(name in imports, 'Unexpected dependency ' + name);
    return imports[name];
  }, setTimeout, clearTimeout });
  return module.exports;
}
const types = load('src/newloan/types.ts', {});
const terms = { ...types.emptyTerms, principal: '35062.51', rate: '2.35', penalty: '0.5', tenure: '12', interestType: 'flat', advance: '0' };
const item = { ...types.emptyItem(), description: 'Synthetic chain', gross: '10', stone: '1.5', rate: '6000' };
const borrower = { id: 51, name: 'Synthetic QA', mobile: null, code: null };
const valid = { data: { principalProblem: false, overLimit: false, itemsDone: true, termsDone: true }, loading: false, error: null, retry() {} };
const invalid = { data: { ...valid.data, principalProblem: true, overLimit: true }, loading: false, error: null };
let step, preview, phase, submitted, states, cursor;
const jsx = (type, props) => ({ type, props });
const react = { useEffect() {}, useMemo: fn => fn(), useState: () => {
  const n = cursor++;
  return [states[n], value => { states[n] = typeof value === 'function' ? value(states[n]) : value; }];
} };
const wizard = load('app/loan/new.tsx', {
  'react/jsx-runtime': { jsx, jsxs: jsx }, react,
  'expo-router/react-navigation': { usePreventRemove() {} },
  '@tanstack/react-query': { useQuery: () => ({}) },
  'expo-router': { useLocalSearchParams: () => ({}), useRouter: () => ({}), useNavigation: () => ({}) },
  'react-native': { Alert: {}, ScrollView: 'ScrollView', Text: 'Text', View: 'View', StyleSheet: { create: v => v } },
  'react-native-safe-area-context': { useSafeAreaInsets: () => ({ bottom: 0 }) },
  '../../src/KeyboardSpace': { KeyboardSpace: 'KeyboardSpace' }, '../../src/api': {},
  '../../src/actions/SheetShell': { useArmed: () => true }, '../../src/AppBar': {}, '../../src/auth': {},
  '../../src/i18n': { useT: () => v => v }, '../../src/loanDetail': { Card: 'Card' },
  '../../src/newloan/hooks': {
    useCreateLoan: () => ({ phase, pending: false, submit: async () => { submitted++; return null; } }),
    useLoanDraft: () => ({ found: null }), useLoanPreview: () => preview,
  },
  '../../src/network': { useOnline: () => true }, '../../src/ui': { OfflineHint: 'OfflineHint' },
  '../../src/newloan/photo': {},
  '../../src/newloan/Steps': Object.fromEntries(['Btn', 'Stepper', 'TermsStep', 'PreviewPanel', 'ReviewStep', 'KycStep', 'ItemsStep', 'BorrowerStep'].map(n => [n, n])),
  '../../src/newloan/types': types,
  '../../src/theme': { color: {}, font: {}, radius: {}, space: {} },
}, '\nmodule.exports.Wizard = Wizard;').Wizard;
function render(at, result, overrides = {}, createPhase = 'idle') {
  step = at; preview = result; phase = createPhase; submitted = 0; cursor = 0;
  states = [step, borrower, [item], { ...terms, ...overrides }, {}, null, null];
  return wizard();
}
function button(tree, label, kind = 'Btn') {
  if (!tree || typeof tree !== 'object') return;
  if (tree.type === kind && tree.props.label === label) return tree.props;
  return [tree.props?.children].flat(3).map(n => button(n, label, kind)).find(Boolean);
}
for (const [name, result] of [
  ['over limit', invalid],
  ['over-limit flag alone', { ...invalid, data: { ...invalid.data, principalProblem: false } }],
  ['below minimum', { ...invalid, data: { ...invalid.data, overLimit: false } }],
  ['zero permitted limit', { ...invalid, data: { ...invalid.data, overLimit: false } }],
  ['items not yet valued', { ...valid, data: { ...valid.data, itemsDone: false } }],
  ['updating after edit', { ...valid, loading: true }],
  ['preview failed with old valid amounts', { ...valid, error: 'Offline' }],
  ['no preview yet', { ...valid, data: null }],
]) {
  for (const at of [3, 4, 5]) {
    const action = button(render(at, result), at === 5 ? 'Create loan' : 'Next');
    assert.equal(action.disabled, true, name + ': block step ' + at);
    await action.onPress(); // A queued press must not bypass disabled styling.
    assert.equal(states[0], at, name + ': keep current step');
    assert.equal(submitted, 0, name + ': do not send Create');
    if (result.error) assert.equal(typeof button(render(at, result), undefined, 'PreviewPanel')?.onRetry, 'function', 'Expose lending retry on step ' + at);
  }
}
for (const principal of ['1000', '20000', '35062.50']) {
  for (const rate of ['0', '2.35']) {
    const result = { ...valid, data: { ...valid.data, termsDone: rate !== '0' } };
    const next = button(render(3, result, { principal, rate }), 'Next');
    assert.equal(next.disabled, false, 'Accept permitted amount including zero-rate loans');
    next.onPress(); assert.equal(states[0], 4);
    const create = button(render(5, result, { principal, rate }), 'Create loan');
    assert.equal(create.disabled, false);
    await create.onPress(); assert.equal(submitted, 1);
  }
}
// An uncertain save retries its original locked request, even if preview connectivity was lost.
const retry = button(render(5, { ...valid, error: 'Offline' }, {}, 'ambiguous'), 'Try again');
assert(!retry.disabled); await retry.onPress(); assert.equal(submitted, 1);

// Exercise the actual debounced hook: an input edit invalidates its previous approval in that render, before effects run.
const slots = [], effects = [];
let index = 0, request;
class ApiError extends Error {}
const hookReact = {
  useCallback: (fn, deps) => {
    const n = index++, previous = slots[n];
    if (!previous || deps.some((d, i) => d !== previous.deps[i])) slots[n] = { deps, fn };
    return slots[n].fn;
  },
  useRef: value => { const n = index++; return slots[n] ??= { current: value }; },
  useState: value => { const n = index++; if (!(n in slots)) slots[n] = value; return [slots[n], v => { slots[n] = typeof v === 'function' ? v(slots[n]) : v; }]; },
  useEffect: (fn, deps) => {
    const n = index++, previous = slots[n];
    if (!previous || deps.some((d, i) => d !== previous.deps[i])) {
      effects.push(() => { previous?.cleanup?.(); slots[n] = { deps, cleanup: fn() }; });
    }
  },
};
const auth = { signOut() {} };
const hook = load('src/newloan/hooks.ts', {
  react: hookReact, '@tanstack/react-query': {},
  '../api': { ApiError, api: () => new Promise((resolve, reject) => { request = { resolve, reject }; }) },
  '../auth': { useAuth: () => auth }, '../i18n': { t: v => v }, '../payments/idempotency': {},
}).useLoanPreview;
const run = body => { index = 0; return hook(body); };
const flush = () => { while (effects.length) effects.shift()(); };
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
const a = { principal_amount: '20000' }, b = { principal_amount: '35062.51' };
run(a); flush(); await wait(450); request.resolve(valid.data); await wait(0);
assert.equal(run(a).data.principalProblem, false); flush();
assert.equal(run(a).data.principalProblem, false, 'Unchanged input keeps its current approval'); flush();
const changed = run(b);
assert.equal(changed.data, null, 'Changed input must synchronously discard old approval');
assert.equal(changed.loading, true); flush(); await wait(450);
request.resolve(invalid.data); await wait(0);
assert.equal(run(b).data.principalProblem, true); flush();
run(a); flush(); await wait(450); request.reject(new ApiError('Offline')); await wait(0);
assert.equal(run(a).data, null, 'Failed refresh must not retain approved totals'); flush();
assert.equal(typeof run(a).retry, 'function', 'A blocked lending check must be retryable without editing values');
run(a).retry(); run(a); flush(); await wait(450);
request.resolve(valid.data); await wait(0);
assert.equal(run(a).data.principalProblem, false, 'Retry can restore valid current approval'); flush();
run(b); flush(); await wait(450); const older = request;
run(a); flush(); await wait(450); request.resolve(valid.data); await wait(0);
older.resolve(invalid.data); await wait(0);
assert.equal(run(a).data.principalProblem, false, 'Late response cannot replace current approval'); flush();
assert.equal(run(null).data, null, 'Invalid rates immediately clear lending approval'); flush();
for (const slot of slots) slot?.cleanup?.();
console.log('Mobile New Loan limit guards and preview freshness OK');
