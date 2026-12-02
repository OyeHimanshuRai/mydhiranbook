import AsyncStorage from '@react-native-async-storage/async-storage';
import { getRandomBytes } from 'expo-crypto';
import { fromB64, open, seal, toB64 } from './cacheCrypto';
import { delPref, getPref, setPref } from './session';

// The offline cache is encrypted at rest: AsyncStorage holds only ciphertext, the random AES key lives in the Keychain / Keystore (SecureStore).
// Deleting the key (wipe) makes any copy of the old ciphertext unreadable even if removing the stored entry fails.
const KEY_PREF = 'mdb_cache_key';
let keyP: Promise<Uint8Array> | null = null;

function key(): Promise<Uint8Array> {
  keyP ??= (async () => {
    const saved = await getPref(KEY_PREF);
    const k = saved ? fromB64(saved) : null;
    if (k?.length === 32) return k;
    const fresh = getRandomBytes(32);
    await setPref(KEY_PREF, toB64(fresh));
    return fresh;
  })().catch((e) => { keyP = null; throw e; });
  return keyP;
}

export const encStore = {
  /** The saved text, or null when nothing is saved or it cannot be decrypted (an old plaintext copy, another key, damage): that entry is then dropped. */
  async get(name: string): Promise<string | null> {
    const raw = await AsyncStorage.getItem(name);
    if (!raw) return null;
    const text = open(await key(), raw);
    if (text === null) await AsyncStorage.removeItem(name).catch(() => {});
    return text;
  },
  async set(name: string, text: string): Promise<void> {
    await AsyncStorage.setItem(name, seal(await key(), text, getRandomBytes));
  },
  /** Removes the entries and the key. The next write makes a new key. */
  async wipe(names: string[]): Promise<void> {
    keyP = null;
    await Promise.all([AsyncStorage.multiRemove(names).catch(() => {}), delPref(KEY_PREF).catch(() => {})]);
  },
};
