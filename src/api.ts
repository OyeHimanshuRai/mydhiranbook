import { Platform } from 'react-native';
import { t } from './i18n';
import { getDeviceId, getToken } from './session';

// Local development server; override with EXPO_PUBLIC_API_URL (production: https://mydhiranbook.shop).
export const API = process.env.EXPO_PUBLIC_API_URL ?? 'http://127.0.0.1:8787';
export const APP_VERSION = '0.1.0';

export class ApiError extends Error {
  constructor(public code: string, message: string, public status: number, public field?: string | null) { super(message); }
}

type Envelope<T> = { data: T; errors: { code: string; field: string | null; message: string }[] };

/** One call into /api/mobile/v1. Throws ApiError with the server's stable code; the app switches on `code`, never on the text. */
export async function api<T>(path: string, init: { method?: string; body?: unknown } = {}): Promise<T> {
  const token = await getToken();
  let res: Response;
  try {
    res = await fetch(`${API}/api/mobile/v1${path}`, {
      method: init.method ?? 'GET',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-App-Version': APP_VERSION, ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: init.body === undefined ? undefined : JSON.stringify(init.body),
    });
  } catch {
    throw new ApiError('offline', t('No connection. Check your internet and try again.'), 0);
  }
  const json = (await res.json().catch(() => null)) as Envelope<T> | null;
  if (!res.ok || !json) {
    const e = json?.errors?.[0];
    throw new ApiError(e?.code ?? 'request_failed', e?.message ?? 'Something went wrong. Try again.', res.status, e?.field);
  }
  return json.data;
}

/** Multipart upload (photos, files). Same envelope and errors as api(); never set Content-Type yourself (fetch adds the multipart boundary). */
export async function apiForm<T>(path: string, form: FormData, init: { method?: string } = {}): Promise<T> {
  const token = await getToken();
  let res: Response;
  try {
    res = await fetch(`${API}/api/mobile/v1${path}`, {
      method: init.method ?? 'POST',
      headers: { Accept: 'application/json', 'X-App-Version': APP_VERSION, ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: form,
    });
  } catch {
    throw new ApiError('offline', t('No connection. Check your internet and try again.'), 0);
  }
  const json = (await res.json().catch(() => null)) as Envelope<T> | null;
  if (!res.ok || !json) {
    const e = json?.errors?.[0];
    throw new ApiError(e?.code ?? 'request_failed', e?.message ?? 'Something went wrong. Try again.', res.status, e?.field);
  }
  return json.data;
}

/** A text body (printable HTML documents) with the same auth. Failures still arrive as the JSON error envelope. */
export async function apiText(path: string): Promise<string> {
  const token = await getToken();
  let res: Response;
  try {
    res = await fetch(`${API}/api/mobile/v1${path}`, { headers: { Accept: 'text/html', 'X-App-Version': APP_VERSION, ...(token ? { Authorization: `Bearer ${token}` } : {}) } });
  } catch {
    throw new ApiError('offline', t('No connection. Check your internet and try again.'), 0);
  }
  if (!res.ok) {
    const json = (await res.json().catch(() => null)) as Envelope<unknown> | null;
    const e = json?.errors?.[0];
    throw new ApiError(e?.code ?? 'request_failed', e?.message ?? 'Something went wrong. Try again.', res.status, e?.field);
  }
  return res.text();
}

export async function loginRequest(identity: string, password: string) {
  return api<LoginResult>('/auth/login', {
    method: 'POST',
    body: { identity, password, device_id: await getDeviceId(), device_name: `${Platform.OS} app`, platform: Platform.OS === 'ios' ? 'ios' : 'android', app_version: APP_VERSION },
  });
}

export type Profile = {
  user: { id: number; name: string; email: string | null; mobile: string | null };
  shop: { id: number; name: string; status: string } | null;
  access: 'ok' | 'pending' | 'rejected' | 'blocked' | 'expired';
  permissions: string[];
};
export type LoginResult = Profile & { token: string; expires_at: string | null; device_token: string };
