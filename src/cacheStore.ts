import AsyncStorage from '@react-native-async-storage/async-storage';
import { getRandomBytes } from 'expo-crypto';
import { File, Paths } from 'expo-file-system';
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

// The ciphertext lives in a private file, not an AsyncStorage row: the legacy SQLite backend cannot read a row over about 2 MB
// and caps the whole store at 6 MB, which a week of cached lists can pass. AsyncStorage is still read once for a copy from older builds.
const fileFor = (name: string) => new File(Paths.document, `${name}.enc`);

export const encStore = {
  /** The saved text, or null when nothing is saved or it cannot be decrypted (an old plaintext copy, another key, damage): that entry is then dropped. */
  async get(name: string): Promise<string | null> {
    const file = fileFor(name);
    const raw = file.exists ? await file.text() : await AsyncStorage.getItem(name).catch(() => null);
    if (!raw) return null;
    const text = open(await key(), raw);
    if (text === null) { try { if (file.exists) file.delete(); } catch { /* dropped on the next write */ } }
    await AsyncStorage.removeItem(name).catch(() => {}); // the old row is no longer used
    return text;
  },
  async set(name: string, text: string): Promise<void> {
    const file = fileFor(name);
    if (!file.exists) file.create({ intermediates: true });
    file.write(seal(await key(), text, getRandomBytes));
  },
  /** Removes the entries and the key. The next write makes a new key. */
  async wipe(names: string[]): Promise<void> {
    keyP = null;
    for (const n of names) { try { const f = fileFor(n); if (f.exists) f.delete(); } catch { /* the key is gone, so the ciphertext is unreadable anyway */ } }
    await Promise.all([AsyncStorage.multiRemove(names).catch(() => {}), delPref(KEY_PREF).catch(() => {})]);
  },
};
