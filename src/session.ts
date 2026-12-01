import { Platform } from 'react-native';
import * as SecureStore from 'expo-secure-store';

// Keychain / Keystore on phones; localStorage only when developing in a browser.
const web = Platform.OS === 'web';
const get = async (k: string) => (web ? globalThis.localStorage?.getItem(k) ?? null : SecureStore.getItemAsync(k));
const set = async (k: string, v: string) => { if (web) globalThis.localStorage?.setItem(k, v); else await SecureStore.setItemAsync(k, v); };
const del = async (k: string) => { if (web) globalThis.localStorage?.removeItem(k); else await SecureStore.deleteItemAsync(k); };

export const getToken = () => get('mdb_token');
export const saveToken = (t: string) => set('mdb_token', t);
export const clearToken = () => del('mdb_token');

/** A random id for this install; the server ties the sign-in and its device token to it. */
export async function getDeviceId(): Promise<string> {
  let id = await get('mdb_device');
  if (!id) { id = Array.from({ length: 24 }, () => Math.floor(Math.random() * 36).toString(36)).join(''); await set('mdb_device', id); }
  return id;
}
