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
assert(hooksTs.includes('e.status >= 400 && e.status < 500') && hooksTs.includes('![401, 408, 409, 429].includes(e.status)'), 'src/newloan/hooks.ts isDefinite must treat 403 gate errors as definite refusal');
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
writeFileSync(join(out, 'i18n.mjs'), `export const t = (s) => s;`);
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
  .replace(/from '\.\/i18n';/, "from './i18n.mjs';")
  .replace(/from '\.\/session';/, "from './session.mjs';");
writeFileSync(join(out, 'api.mjs'), apiJs);

const { store } = await import(pathToFileURL(join(out, 'store.mjs')).href);
const session = await import(pathToFileURL(join(out, 'session.mjs')).href);
const { api, apiForm, apiText, loginRequest, onAccessDenied, ApiError, APP_VERSION } = await import(pathToFileURL(join(out, 'api.mjs')).href);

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

// 4. Stalled socket aborts at timeout and throws ApiError('offline', ..., 0) rather than hanging
globalThis.fetch = (_url, init) => new Promise((_, reject) => {
  init.signal.addEventListener('abort', () => reject(Object.assign(new Error('Aborted'), { name: 'AbortError' })));
});
await assert.rejects(() => api('/loans', { timeoutMs: 25 }), (e) => e instanceof ApiError && e.code === 'offline' && e.status === 0);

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

// Verify all SecureStore keys strictly matched [A-Za-z0-9._-]+
for (const k of store.keys()) assert(/^[A-Za-z0-9._-]+$/.test(k), `Invalid key stored: ${k}`);

console.log('mobile runtime security self-check OK');
