// Runtime & static TDD security self-check for src/session.ts, src/api.ts, src/auth.tsx, src/customers/photo.ts, src/newloan/AuthImage.tsx.
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import ts from 'typescript';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const read = (rel) => readFileSync(join(root, rel), 'utf8');

const authTsx = read('src/auth.tsx');
const sessionSrc = read('src/session.ts');
const customerPhotoTs = read('src/customers/photo.ts');
const authImageTsx = read('src/newloan/AuthImage.tsx');
const hooksTs = read('src/newloan/hooks.ts');
const uiTsx = read('src/ui.tsx');

assert(authTsx.includes('saveDeviceToken'), 'src/auth.tsx must save r.device_token on signIn');
assert(authTsx.includes('onAccessDenied'), 'src/auth.tsx must refresh /me when mid-session 403 shop gate fires');
assert(!sessionSrc.includes('Math.random'), 'src/session.ts must not use Math.random for device_id');
assert(customerPhotoTs.includes("Platform.OS === 'web'"), 'src/customers/photo.ts must convert local URI to Blob on web');
assert(authImageTsx.includes("'X-App-Version': APP_VERSION") && authImageTsx.includes('AbortController'), 'src/newloan/AuthImage.tsx must send X-App-Version and enforce timeout');
assert(hooksTs.includes('isDefiniteRefusal(e)'), 'src/newloan/hooks.ts isDefinite must use the shared isDefiniteRefusal (403 gate errors and 429 are definite refusals)');
assert(uiTsx.includes('access_detail') && uiTsx.includes('ended_on') && uiTsx.includes('account_inactive'), 'src/ui.tsx GateCard must display access_detail reason, expiry date, and account_inactive copy');

// Build runnable ES modules with lightweight native/Expo shims under node_modules/.cache/api-security-selfcheck
const out = join(root, 'node_modules', '.cache', 'api-security-selfcheck');
mkdirSync(out, { recursive: true });

writeFileSync(join(out, 'store.mjs'), `
export const store = new Map();
export const SecureStore = {
  async getItemAsync(k) { return store.get(k) ?? null; },
  async setItemAsync(k, v) {
    if (!/^[A-Za-z0-9._-]+$/.test(k)) throw new Error('Invalid SecureStore key: ' + k);
    store.set(k, v);
  },
  async deleteItemAsync(k) { store.delete(k); },
};
`);
writeFileSync(join(out, 'rn.mjs'), `export const Platform = { OS: 'android' };`);
writeFileSync(join(out, 'expo-network.mjs'), `
export const net = { state: { isConnected: true, isInternetReachable: true }, listeners: new Set() };
export const setNet = (state) => { net.state = state; net.listeners.forEach((f) => f(state)); };
export const getNetworkStateAsync = async () => ({ ...net.state });
export const addNetworkStateListener = (f) => { net.listeners.add(f); return { remove: () => net.listeners.delete(f) }; };
`);
writeFileSync(join(out, 'query.mjs'), `export const onlineManager = { setEventListener() {} };`);
writeFileSync(join(out, 'react.mjs'), `export const useSyncExternalStore = () => true;`);
writeFileSync(join(out, 'i18n.mjs'), `export const t = (s, v) => (v ? s.replace(/\\{(\\w+)\\}/g, (_, k) => v[k]) : s);`);
writeFileSync(join(out, 'constants.mjs'), `export default { expoConfig: { version: '9.9.9' } };`);
writeFileSync(join(out, 'crypto.mjs'), `
import { createHash, randomBytes } from 'node:crypto';
export const CryptoDigestAlgorithm = { SHA256: 'SHA-256' };
export const getRandomBytes = (n) => new Uint8Array(randomBytes(n));
export async function digestStringAsync(_alg, text) {
  return createHash('sha256').update(text).digest('hex');
}
`);

const compile = (code) => ts.transpileModule(code, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } }).outputText;

const sessionJs = compile(sessionSrc)
  .replace(/from 'expo-crypto';/, "from './crypto.mjs';")
  .replace(/from 'react-native';/, "from './rn.mjs';")
  .replace(/import \* as SecureStore from 'expo-secure-store';/, "import { SecureStore } from './store.mjs';");
writeFileSync(join(out, 'session.mjs'), sessionJs);

const apiJs = compile(read('src/api.ts'))
  .replace(/from 'react-native';/, "from './rn.mjs';")
  .replace(/from 'expo-constants';/, "from './constants.mjs';")
  .replace(/from '\.\/i18n';/, "from './i18n.mjs';")
  .replace(/from '\.\/session';/, "from './session.mjs';")
  .replace(/from 'expo-network';/, "from './expo-network.mjs';")
  .replace(/from '\.\/dateFormat';/, "from './dateFormat.mjs';")
  .replace(/from '\.\/network';/, "from './network.mjs';");
writeFileSync(join(out, 'api.mjs'), apiJs);
writeFileSync(join(out, 'dateFormat.mjs'), compile(read('src/dateFormat.ts')));
writeFileSync(join(out, 'network.mjs'), compile(read('src/network.ts'))
  .replace(/from 'expo-network';/, "from './expo-network.mjs';")
  .replace(/from '@tanstack\/react-query';/, "from './query.mjs';")
  .replace(/from 'react';/, "from './react.mjs';"));

const { store } = await import(pathToFileURL(join(out, 'store.mjs')).href);
const { setNet } = await import(pathToFileURL(join(out, 'expo-network.mjs')).href);
const { isOnlineNow, offlineState, noNetwork } = await import(pathToFileURL(join(out, 'network.mjs')).href);
const session = await import(pathToFileURL(join(out, 'session.mjs')).href);
const { api, apiForm, apiText, loginRequest, isNetworkError, cachedNote, onAccessDenied, onUpdateRequired, isDefiniteRefusal, retryWaitMs, ApiError, APP_VERSION } = await import(pathToFileURL(join(out, 'api.mjs')).href);

// 1. CSPRNG device_id length/format
const devId = await session.getDeviceId();
assert(/^[0-9a-f]{32}$/.test(devId), 'device_id must be 32-char hex');

// 2. SecureStore keys must stay strictly valid even for emails with @/+ and spaces, and normalize phone identity variants
await session.saveDeviceToken('+91 98765 43210', 'tok-owner-phone');
assert.equal(await session.getDeviceToken('9876543210'), 'tok-owner-phone', 'phone +91 normalization mismatch');
assert.equal(await session.getDeviceToken('09876543210'), 'tok-owner-phone', 'phone trunk-0 normalization mismatch');
assert.equal(await session.getDeviceToken('00919876543210'), 'tok-owner-phone', 'phone 0091 normalization mismatch');
await session.saveDeviceToken('Owner@Shop.COM ', 'tok-owner-email');
assert.equal(await session.getDeviceToken('owner@shop.com'), 'tok-owner-email', 'email normalization mismatch');
assert.equal(await session.getDeviceToken('other@shop.com'), null, 'another account must never receive owner device_token');

// Clearing session token on logout must preserve device_token for next sign-in under brute-force flood
await session.saveToken('mdb_secret_123');
await session.clearToken();
assert.equal(await session.getToken(), null);
assert.equal(await session.getDeviceToken('owner@shop.com'), 'tok-owner-email');

// 3. loginRequest sends device_token + X-App-Version header when present, omits when absent
const sentBodies = [];
const sentHeaders = [];
globalThis.fetch = async (_url, init) => {
  sentHeaders.push(init.headers);
  sentBodies.push(JSON.parse(init.body));
  return new Response(JSON.stringify({ data: { token: 'mdb_x', device_token: 'new_dt', user: {}, shop: null, access: 'ok', permissions: [] }, errors: [] }), { status: 200 });
};
await loginRequest('owner@shop.com', 'pw');
assert.equal(sentBodies[0].device_token, 'tok-owner-email');
assert.equal(sentHeaders[0]['X-App-Version'], APP_VERSION);
await loginRequest('stranger@shop.com', 'pw');
assert.equal('device_token' in sentBodies[1], false);

// 4. Stalled socket aborts at timeout and throws ApiError('timeout', ..., 0) rather than hanging
globalThis.fetch = (_url, init) => new Promise((_, reject) => {
  init.signal.addEventListener('abort', () => reject(Object.assign(new Error('Aborted'), { name: 'AbortError' })));
});
await assert.rejects(() => api('/loans', { timeoutMs: 25 }), (e) => e instanceof ApiError && e.code === 'timeout' && e.status === 0);

// 4b. Network classification: unknown state = online; offline = isConnected false OR isInternetReachable false
assert.equal(offlineState({}), false); assert.equal(offlineState({ isConnected: true }), false); assert.equal(offlineState(null), false);
assert.equal(offlineState({ isConnected: false }), true); assert.equal(offlineState({ isConnected: true, isInternetReachable: false }), true);
// a failed connectivity probe alone never blocks sends or shows the offline banner
assert.equal(noNetwork({ isConnected: true, isInternetReachable: false }), false); assert.equal(noNetwork({ isConnected: false }), true); assert.equal(noNetwork(undefined), false);
let calls = 0;
globalThis.fetch = async () => { calls++; throw new TypeError('Network request failed'); };
await assert.rejects(() => api('/loans'), (e) => e.code === 'unreachable' && e.status === 0); // fetch throws while online
setNet({ isConnected: false, isInternetReachable: false }); assert.equal(isOnlineNow(), false);
calls = 0;
for (const call of [() => api('/loans'), () => apiForm('/x', new FormData()), () => apiText('/x')]) {
  await assert.rejects(call, (e) => e.code === 'no_network' && e.status === 0 && isDefiniteRefusal(e));
}
assert.equal(calls, 0, 'no_network must be thrown without calling fetch');
setNet({ isConnected: true, isInternetReachable: true }); assert.equal(isOnlineNow(), true);
globalThis.fetch = async () => { setNet({ isConnected: true, isInternetReachable: false }); throw new TypeError('Network request failed'); };
await assert.rejects(() => api('/loans'), (e) => e.code === 'offline' && e.status === 0); // connection dropped mid-request
setNet({ isConnected: true, isInternetReachable: true });
for (const code of ['no_network', 'offline', 'timeout', 'unreachable']) assert.equal(isNetworkError(new ApiError(code, 'x', 0)), true);
assert.equal(isNetworkError(new ApiError('server_error', 'x', 500)), false); assert.equal(isNetworkError(null), false);
for (const code of ['offline', 'timeout', 'unreachable']) assert.equal(isDefiniteRefusal(new ApiError(code, 'x', 0)), false, code + ' must stay ambiguous');
assert.match(cachedNote(new ApiError('offline', 'm', 0), 'OFF', 'SHOW', 1700000000000), /^OFF Last updated \d/);
assert.equal(cachedNote(new ApiError('timeout', 'm', 0), 'OFF', 'SHOW', 0), 'm SHOW');
assert.equal(cachedNote(new ApiError('server_error', 'boom', 500), 'OFF', 'SHOW', 5), 'boom');

// 5. Non-JSON 502 HTML gateway response becomes ApiError('request_failed', ..., 502) without throwing SyntaxError
globalThis.fetch = async () => new Response('<html>502 Bad Gateway</html>', { status: 502 });
await assert.rejects(() => api('/loans'), (e) => e instanceof ApiError && e.code === 'request_failed' && e.status === 502);

// 6. Mid-session 403 shop_suspended / access_expired / account_inactive triggers onAccessDenied across api, apiForm, apiText; normal 403 permission forbidden does not
let gateHits = 0;
const unsub = onAccessDenied(() => { gateHits++; });
globalThis.fetch = async () => new Response(JSON.stringify({ data: null, errors: [{ code: 'shop_suspended', field: null, message: 'Suspended' }] }), { status: 403 });
await assert.rejects(() => api('/loans'), (e) => e instanceof ApiError && e.code === 'shop_suspended');
globalThis.fetch = async () => new Response(JSON.stringify({ data: null, errors: [{ code: 'access_expired', field: null, message: 'Expired' }] }), { status: 403 });
await assert.rejects(() => apiForm('/customers/1/photo', new FormData()), (e) => e instanceof ApiError && e.code === 'access_expired');
globalThis.fetch = async () => new Response(JSON.stringify({ data: null, errors: [{ code: 'account_inactive', field: null, message: 'Inactive' }] }), { status: 403 });
await assert.rejects(() => apiText('/loans/1/receipt'), (e) => e instanceof ApiError && e.code === 'account_inactive');
globalThis.fetch = async () => new Response(JSON.stringify({ data: null, errors: [{ code: 'forbidden', field: null, message: 'No access' }] }), { status: 403 });
await assert.rejects(() => api('/loans'), (e) => e instanceof ApiError && e.code === 'forbidden');
unsub();
assert.equal(gateHits, 3, 'onAccessDenied must trigger only for shop/account access gates');

// 7. App version comes from app.json via expo-constants; 429 is a definite refusal (nothing saved); 426 raises the update screen; module_disabled is a gate code
assert.equal(APP_VERSION, '9.9.9');
const err = (status, code) => new ApiError(code, 'x', status);
assert.equal(isDefiniteRefusal(err(429, 'rate_limited')), true);
assert.equal(isDefiniteRefusal(err(429, 'request_failed')), true, 'a bare 429 (no envelope) was still rejected by the throttle');
assert.equal(isDefiniteRefusal(err(422, 'validation_failed')), true);
assert.equal(isDefiniteRefusal(err(403, 'forbidden')), true);
for (const [status, code] of [[401, 'unauthenticated'], [408, 'timeout'], [409, 'idempotency_conflict'], [500, 'server_error'], [0, 'offline'], [404, 'request_failed'], [502, 'request_failed']]) {
  assert.equal(isDefiniteRefusal(err(status, code)), false, `${status} ${code} must stay unknown`);
}
assert.equal(isDefiniteRefusal(err(404, 'not_found')), true);
assert.equal(isDefiniteRefusal(err(404, 'not_found'), [401, 404, 408, 409]), false, 'old loans: a 404 on retry means the server has the key');
assert.equal(isDefiniteRefusal(err(429, 'rate_limited'), [401, 404, 408, 409]), true);
assert.equal(retryWaitMs(undefined), 15000);
assert.equal(retryWaitMs(7), 7000);
assert.equal(retryWaitMs(500), 60000);
assert.equal(retryWaitMs(0), 15000);
globalThis.fetch = async () => new Response('<html>429</html>', { status: 429, headers: { 'Retry-After': '9' } });
await assert.rejects(() => api('/loans'), (e) => e.status === 429 && e.retryAfter === 9 && /Too many requests/.test(e.message));
let updateHits = 0;
const unsubUpdate = onUpdateRequired(() => { updateHits++; });
globalThis.fetch = async () => new Response(JSON.stringify({ data: null, errors: [{ code: 'app_update_required', field: null, message: 'Update' }] }), { status: 426 });
await assert.rejects(() => api('/me'), (e) => e.status === 426 && e.code === 'app_update_required');
unsubUpdate();
assert.equal(updateHits, 1);
let moduleHits = 0;
const unsubModule = onAccessDenied(() => { moduleHits++; });
globalThis.fetch = async () => new Response(JSON.stringify({ data: null, errors: [{ code: 'module_disabled', field: null, message: 'Off' }] }), { status: 403 });
await assert.rejects(() => api('/loans'), (e) => e.code === 'module_disabled' && /website/.test(e.message));
unsubModule();
assert.equal(moduleHits, 1);

// Pure helpers and wiring in files that need the phone runtime: checked by source.
const customerForm = read('src/customers/CustomerForm.tsx');
const tenDigits = new Function(`${ts.transpileModule(customerForm.match(/export function tenDigits[\s\S]*?\n}\n/)[0], { compilerOptions: { target: ts.ScriptTarget.ES2022 } }).outputText.replace('export ', '')}; return tenDigits;`)();
assert.equal(tenDigits('+91 98765 43210'), '9876543210');
assert.equal(tenDigits('098765 43210'), '0987654321');
assert.equal(tenDigits(null), '');
const loansTsx = read('app/(tabs)/loans.tsx');
assert(/forfeit: \{[^}]*waiting:/.test(loansTsx) && /interest: \{ unpaid:/.test(loansTsx), 'loans notice filters must accept forfeit=waiting and interest=unpaid');
assert(!read('src/reports/shareReport.ts').includes('toISOString'), 'report file name must use the local date');
assert(read('src/more/OldLoanForm.tsx').includes("'/old-loans/options'") && read('src/more/OldLoanForm.tsx').includes('/old-loans/borrowers') && read('src/more/OldLoanForm.tsx').includes('tenDigits'), 'old loan form must use the old-loans routes and tenDigits');

// Verify all SecureStore keys strictly matched [A-Za-z0-9._-]+
for (const k of store.keys()) assert(/^[A-Za-z0-9._-]+$/.test(k), `Invalid key stored: ${k}`);

// SDK 58: the global fetch is expo/fetch, which cannot send React Native { uri, name, type } upload parts (every photo upload
// then fails as "No connection"). Every build must keep React Native's fetch.
{
  const eas = JSON.parse(readFileSync(new URL('../eas.json', import.meta.url), 'utf8'));
  for (const [name, profile] of Object.entries(eas.build)) {
    assert(profile.env?.EXPO_PUBLIC_USE_RN_FETCH === '1', `eas.json build profile "${name}" must set EXPO_PUBLIC_USE_RN_FETCH=1`);
  }
}

console.log('mobile runtime security self-check OK');
