import { Platform } from 'react-native';
import { t } from './i18n';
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
export const APP_VERSION = '0.1.0';
export const REQUEST_TIMEOUT_MS = 20_000;
export const UPLOAD_TIMEOUT_MS = 45_000;

export class ApiError extends Error {
  constructor(public code: string, message: string, public status: number, public field?: string | null) { super(message); }
}

type Envelope<T> = { data: T; errors: { code: string; field: string | null; message: string }[] };

const GATE_CODES = new Set(['shop_suspended', 'access_expired', 'account_inactive', 'shop_pending', 'shop_rejected']);
const gateListeners = new Set<() => void>();

/** Subscribe to mid-session 403 shop/account gate denials so auth state can refresh immediately. */
export function onAccessDenied(fn: () => void) {
  gateListeners.add(fn);
  return () => { gateListeners.delete(fn); };
}

function failApi(status: number, json: Envelope<unknown> | null): never {
  const e = json?.errors?.[0];
  if (status === 403 && e?.code && GATE_CODES.has(e.code)) {
    gateListeners.forEach((fn) => fn());
  }
  throw new ApiError(e?.code ?? 'request_failed', e?.message ?? 'Something went wrong. Try again.', status, e?.field);
}

async function timedFetch(url: string, init: RequestInit, timeoutMs: number): Promise<Response> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeoutMs);
  try {
    return await fetch(url, { ...init, signal: controller.signal });
  } catch {
    throw new ApiError('offline', t('No connection. Check your internet and try again.'), 0);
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
    failApi(res.status, json);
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
    failApi(res.status, json);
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
    failApi(res.status, json);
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
