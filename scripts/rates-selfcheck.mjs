// Run with node scripts/rates-selfcheck.mjs; no API or database access.
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import ts from 'typescript';
const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const out = join(root, 'node_modules', '.cache', 'rates-selfcheck');
mkdirSync(out, { recursive: true });
const compiled = ts.transpileModule(readFileSync(join(root, 'src/newloan/types.ts'), 'utf8'), { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } }).outputText;
writeFileSync(join(out, 'types.mjs'), compiled);
const { rateError } = await import(pathToFileURL(join(out, 'types.mjs')).href);
const message = 'Enter a rate from 0 to 10 with at most 2 decimal places.';
for (const value of ['2.345', '0.001', '10.01', '-1', 'abc', 'NaN', 'Infinity', '1e-3', '1.2.3']) {
  assert.equal(rateError?.(value), message, 'Refuse ' + value + ' without silently rounding it');
}
for (const value of ['', '0', '0.01', '.5', '1', '1.5', '2.35', '10', '10.00']) {
  assert.equal(rateError(value), null, 'Keep supported rate ' + (value || '(shop default)'));
}
console.log('rate precision self-check OK');
