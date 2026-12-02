import { gcm } from '@noble/ciphers/aes.js';

// AES-256-GCM for the offline cache. Pure functions (no phone modules), so scripts/cache-selfcheck.mjs can run them under plain Node.
// @noble/ciphers is pure JS (audited), so this also runs in Expo Go. Stored form: "v1.<base64 nonce>.<base64 ciphertext+tag>".
const V = 'v1';

export const toB64 = (u: Uint8Array): string => {
  let s = '';
  for (let i = 0; i < u.length; i += 0x8000) s += String.fromCharCode(...u.subarray(i, i + 0x8000));
  return btoa(s);
};
export const fromB64 = (s: string): Uint8Array => Uint8Array.from(atob(s), (c) => c.charCodeAt(0));

/** Encrypts `text` under a 32-byte key with a fresh random 12-byte nonce each time (`random` is a secure byte source). */
export function seal(key: Uint8Array, text: string, random: (n: number) => Uint8Array): string {
  const nonce = random(12);
  return `${V}.${toB64(nonce)}.${toB64(gcm(key, nonce).encrypt(new TextEncoder().encode(text)))}`;
}

/** The text, or null when the blob is not ours, was changed, or the key is wrong (a wrong or tampered blob never throws). */
export function open(key: Uint8Array, blob: string): string | null {
  try {
    const [v, nonce, data, extra] = blob.split('.');
    if (v !== V || !nonce || !data || extra !== undefined) return null;
    return new TextDecoder().decode(gcm(key, fromB64(nonce)).decrypt(fromB64(data)));
  } catch {
    return null;
  }
}
