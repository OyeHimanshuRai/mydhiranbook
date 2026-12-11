import Constants from 'expo-constants';
import { getNetworkStateAsync } from 'expo-network';
import { Platform } from 'react-native';
import { formatDateTime } from './dateFormat';
import { t } from './i18n';
import { isOnlineNow, offlineState } from './network';
import { getDeviceId, getDeviceToken, getToken } from './session';

// Local development server; override with EXPO_PUBLIC_API_URL (production: https://mydhiranbook.shop).
// Release builds must talk https only: an unset/empty/http URL stops the app at start rather than sending the token in clear text.
export const API = resolveApiUrl(process.env.EXPO_PUBLIC_API_URL, typeof __DEV__ === 'undefined' || __DEV__); // Metro always defines __DEV__; only plain-node self-checks lack it

export function resolveApiUrl(url: string | undefined, dev: boolean): string {
  const value = (url ?? '').trim();
  if (dev) return value || 'http://127.0.0.1:8787';
  if (!/^https:\/\/[^\s/]+/i.test(value)) throw new Error('EXPO_PUBLIC_API_URL must be an https:// URL in release builds.');
  return value;
}
export const APP_VERSION = Constants.expoConfig?.version ?? '0.1.0'; // app.json is the one source of the version
export const REQUEST_TIMEOUT_MS = 20_000;
export const UPLOAD_TIMEOUT_MS = 45_000;

export class ApiError extends Error {
  constructor(public code: string, message: string, public status: number, public field?: string | null, public retryAfter?: number) { super(message); }
}

type Envelope<T> = { data: T; errors: { code: string; field: string | null; message: string }[] };

const GATE_CODES = new Set(['shop_suspended', 'access_expired', 'account_inactive', 'shop_pending', 'shop_rejected', 'module_disabled']);
const gateListeners = new Set<() => void>();
const updateListeners = new Set<() => void>();

/** Subscribe to mid-session 403 shop/account gate denials so auth state can refresh immediately. */
export function onAccessDenied(fn: () => void) {
  gateListeners.add(fn);
  return () => { gateListeners.delete(fn); };
}

/** Subscribe to HTTP 426 app_update_required (this app version is too old) so the app can show an "update the app" screen. */
export function onUpdateRequired(fn: () => void) {
  updateListeners.add(fn);
  return () => { updateListeners.delete(fn); };
}

/**
 * A definite refusal: the server looked at the request and said no, so nothing was saved and a fresh idempotency key is safe.
 * A 4xx without the JSON envelope (code 'request_failed', e.g. a proxy page) is NOT definite, except 429: the throttle rejects before anything runs.
 * `unknown` = statuses that still leave the outcome open (default 401/408/409; old loans also 404).
 */
export const isDefiniteRefusal = (e: ApiError, unknown: number[] = [401, 408, 409]) =>
  e.code === 'no_network' || e.code === 'validation_failed' || e.code === 'business_rule' || e.status === 429
  || (e.code !== 'request_failed' && e.status >= 400 && e.status < 500 && !unknown.includes(e.status));

/** Network trouble (no request sent, or no answer): a screen with older data keeps showing it. */
export const isNetworkError = (e: unknown) => e instanceof ApiError && ['no_network', 'offline', 'timeout', 'unreachable'].includes(e.code);

/** Banner text for older data kept on screen after a failed refresh: the offline wording, or the message plus `showing`; ` Last updated {time}` when a time is known. */
export function cachedNote(err: ApiError | null, offlineText: string, showing: string, updatedAt: number): string {
  if (!err || !isNetworkError(err)) return err?.message ?? t('Something went wrong. Try again.');
  const text = err.code === 'no_network' || err.code === 'offline' ? offlineText : `${err.message} ${showing}`;
  return updatedAt > 0 ? `${text} ${t('Last updated {time}', { time: formatDateTime(updatedAt) })}` : text;
}

/** Seconds to wait before retrying a 429 upload: the server's Retry-After if it sent one, else 15, never more than 60. */
export const retryWaitMs = (seconds?: number) => Math.min(seconds && seconds > 0 ? seconds : 15, 60) * 1000;

function failApi(status: number, json: Envelope<unknown> | null, headers?: Headers): never {
  const e = json?.errors?.[0];
  if (status === 403 && e?.code && GATE_CODES.has(e.code)) {
    gateListeners.forEach((fn) => fn());
  }
  if (status === 426 && e?.code === 'app_update_required') updateListeners.forEach((fn) => fn());
  if (status === 403 && e?.code === 'module_disabled') throw new ApiError(e.code, t('Pledge Loans is not set up yet. Finish the setup on the website, then try again.'), status, e.field);
  throw new ApiError(e?.code ?? 'request_failed', e?.message ?? (status === 429 ? t('Too many requests. Wait a minute and try again.') : 'Something went wrong. Try again.'), status, e?.field, Number(headers?.get('Retry-After')) || undefined);
}

async function timedFetch(url: string, init: RequestInit, timeoutMs: number): Promise<Response> {
  if (!isOnlineNow()) throw new ApiError('no_network', t('No internet. Check mobile data or Wi-Fi.'), 0); // nothing was sent
  const controller = new AbortController();
  let timedOut = false;
  const timer = setTimeout(() => { timedOut = true; controller.abort(); }, timeoutMs);
  try {
    return await fetch(url, { ...init, signal: controller.signal });
  } catch {
    if (timedOut) throw new ApiError('timeout', t('The server is taking too long to answer. Try again.'), 0);
    const down = await getNetworkStateAsync().then((n) => offlineState(n), () => false);
    throw down ? new ApiError('offline', t('No internet. Check mobile data or Wi-Fi.'), 0)
      : new ApiError('unreachable', t('Could not reach MyDhiranBook. Try again. If it keeps happening, contact support.'), 0);
  } finally {
    clearTimeout(timer);
  }
}

/** One call into /api/mobile/v1. Throws ApiError with the server's stable code; the app switches on `code`, never on the text. */
export async function api<T>(path: string, init: { method?: string; body?: unknown; timeoutMs?: number } = {}): Promise<T> {
  const token = await getToken();
  const res = await timedFetch(`${API}/api/mobile/v1${path}`, {
    method: init.method ?? 'GET',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-App-Version': APP_VERSION, ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: init.body === undefined ? undefined : JSON.stringify(init.body),
  }, init.timeoutMs ?? REQUEST_TIMEOUT_MS);
  const json = (await res.json().catch(() => null)) as Envelope<T> | null;
  if (!res.ok || !json) {
    failApi(res.status, json, res.headers);
  }
  return json.data;
}

/** Multipart upload (photos, files). Same envelope and errors as api(); never set Content-Type yourself (fetch adds the multipart boundary). */
export async function apiForm<T>(path: string, form: FormData, init: { method?: string; timeoutMs?: number } = {}): Promise<T> {
  const token = await getToken();
  const res = await timedFetch(`${API}/api/mobile/v1${path}`, {
    method: init.method ?? 'POST',
    headers: { Accept: 'application/json', 'X-App-Version': APP_VERSION, ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: form,
  }, init.timeoutMs ?? UPLOAD_TIMEOUT_MS);
  const json = (await res.json().catch(() => null)) as Envelope<T> | null;
  if (!res.ok || !json) {
    failApi(res.status, json, res.headers);
  }
  return json.data;
}

/** A text body (printable HTML documents) with the same auth. Failures still arrive as the JSON error envelope. */
export async function apiText(path: string, timeoutMs = REQUEST_TIMEOUT_MS): Promise<string> {
  const token = await getToken();
  const res = await timedFetch(`${API}/api/mobile/v1${path}`, {
    headers: { Accept: 'text/html', 'X-App-Version': APP_VERSION, ...(token ? { Authorization: `Bearer ${token}` } : {}) },
  }, timeoutMs);
  if (!res.ok) {
    const json = (await res.json().catch(() => null)) as Envelope<unknown> | null;
    failApi(res.status, json, res.headers);
  }
  return res.text();
}

export async function loginRequest(identity: string, password: string) {
  const [device_id, device_token] = await Promise.all([getDeviceId(), getDeviceToken(identity)]);
  return api<LoginResult>('/auth/login', {
    method: 'POST',
    body: {
      identity,
      password,
      device_id,
      device_name: `${Platform.OS} app`,
      platform: Platform.OS === 'ios' ? 'ios' : 'android',
      app_version: APP_VERSION,
      ...(device_token ? { device_token } : {}),
    },
  });
}

export type AccessDetail = {
  kind: 'shop_pending' | 'shop_rejected' | 'shop_suspended' | 'account_inactive' | 'access_expired';
  reason: string | null;
  ended_on: string | null;
  contact_email: string | null;
  contact_phone: string | null;
};

export type Profile = {
  user: { id: number; name: string; email: string | null; mobile: string | null };
  shop: { id: number; name: string; status: string } | null;
  access: 'ok' | 'pending' | 'rejected' | 'blocked' | 'expired';
  access_detail?: AccessDetail | null;
  permissions: string[];
};
export type LoginResult = Profile & { token: string; expires_at: string | null; device_token: string };
