const CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

type CryptoLike = { getRandomValues?: (a: Uint8Array) => Uint8Array };

/** Random idempotency key of [A-Za-z0-9], 32 chars. Uses crypto.getRandomValues when the runtime has it. */
export function newKey(length = 32): string {
  const c = (globalThis as { crypto?: CryptoLike }).crypto;
  let key = '';
  while (key.length < length) {
    const buf = new Uint8Array(length);
    if (c?.getRandomValues) c.getRandomValues(buf);
    else for (let i = 0; i < length; i++) buf[i] = Math.floor(Math.random() * 256);
    // 248 = 62 * 4: drop higher bytes so every character is equally likely.
    for (let i = 0; i < length && key.length < length; i++) if (buf[i] < 248) key += CHARS[buf[i] % 62];
  }
  return key;
}
