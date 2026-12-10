import { CryptoDigestAlgorithm, digestStringAsync, getRandomBytes } from 'expo-crypto';
import { Platform } from 'react-native';
import * as SecureStore from 'expo-secure-store';

// Keychain / Keystore on phones; localStorage only when developing in a browser.
const web = Platform.OS === 'web';
const get = async (k: string) => (web ? globalThis.localStorage?.getItem(k) ?? null : SecureStore.getItemAsync(k));
const set = async (k: string, v: string) => { if (web) globalThis.localStorage?.setItem(k, v); else await SecureStore.setItemAsync(k, v); };
const del = async (k: string) => { if (web) globalThis.localStorage?.removeItem(k); else await SecureStore.deleteItemAsync(k); };

/** Small per-device settings (the app-lock switch) in the same secure store. */
export const getPref = get;
export const setPref = set;
export const delPref = del;

export const getToken = () => get('mdb_token');
export const saveToken = (t: string) => set('mdb_token', t);
export const clearToken = async () => { await del('mdb_token'); await del('mdb_profile'); };

const hex = (bytes: Uint8Array) => Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');

function normalizeIdentity(identity: string): string {
  const trimmed = identity.trim().toLowerCase();
  if (trimmed.includes('@')) return trimmed;
  const d = trimmed.replace(/\D/g, '');
  if (d.length === 14 && d.startsWith('0091')) return d.slice(4);
  if (d.length === 13 && d.startsWith('091')) return d.slice(3);
  if (d.length === 12 && d.startsWith('91')) return d.slice(2);
  if (d.length === 11 && d.startsWith('0')) return d.slice(1);
  return d || trimmed;
}

async function deviceTokenKey(identity: string): Promise<string> {
  const hash = await digestStringAsync(CryptoDigestAlgorithm.SHA256, normalizeIdentity(identity));
  return `mdb_dt_${hash.slice(0, 32)}`;
}

/** Per-identity known-device token (HMAC issued by /auth/login) so failed-login floods cannot lock this phone out. */
export async function getDeviceToken(identity: string): Promise<string | null> {
  const norm = normalizeIdentity(identity);
  if (!norm) return null;
  try { return await get(await deviceTokenKey(norm)); } catch { return null; }
}

export async function saveDeviceToken(identity: string, token: string | null | undefined): Promise<void> {
  const norm = normalizeIdentity(identity);
  if (!norm || !token) return;
  try { await set(await deviceTokenKey(norm), token); } catch { /* best effort */ }
}

/** A CSPRNG random id for this install; the server ties the sign-in and its device token to it. */
export async function getDeviceId(): Promise<string> {
  let id = await get('mdb_device');
  if (!id) { id = hex(getRandomBytes(16)); await set('mdb_device', id); }
  return id;
}
