// Round-trip check for the encrypted offline cache: `npm run check:cache` (needs `npm install` first, for @noble/ciphers and typescript).
// Compiles src/cacheCrypto.ts on the fly, then checks: round trip, ciphertext hides the text, fresh nonce each time, wrong key / tampering / old plaintext all give null.
import { randomBytes } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import ts from 'typescript';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const out = join(root, 'node_modules', '.cache', 'cache-selfcheck');
mkdirSync(out, { recursive: true });
const js = ts.transpileModule(readFileSync(join(root, 'src', 'cacheCrypto.ts'), 'utf8'), { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } }).outputText;
writeFileSync(join(out, 'cacheCrypto.mjs'), js);
const { seal, open } = await import(pathToFileURL(join(out, 'cacheCrypto.mjs')).href);

const rand = (n) => new Uint8Array(randomBytes(n));
const key = rand(32);
const assert = (ok, what) => { if (!ok) { console.error(`FAIL: ${what}`); process.exit(1); } };

const text = JSON.stringify({ clientState: { queries: [{ queryKey: ['loans'], data: 'Rämesh ₹1,00,000 ' + 'x'.repeat(300000) }] } });
const blob = seal(key, text, rand);
assert(open(key, blob) === text, 'round trip');
assert(!blob.includes('Rämesh') && !blob.includes('loans'), 'ciphertext must not contain the plaintext');
assert(seal(key, text, rand) !== blob, 'a fresh nonce every time');
assert(open(rand(32), blob) === null, 'wrong key gives null');
const flipped = blob.slice(0, -6) + (blob.at(-6) === 'A' ? 'B' : 'A') + blob.slice(-5);
assert(open(key, flipped) === null, 'tampered data gives null');
assert(open(key, text) === null, 'old plaintext JSON gives null');
assert(open(key, '') === null && open(key, 'v1..') === null, 'junk gives null');
console.log('cache self-check OK');
