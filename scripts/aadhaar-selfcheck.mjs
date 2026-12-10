// The Aadhaar rule the customer form applies before it sends anything (the server checks again).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import ts from 'typescript';

const source = readFileSync(new URL('../src/customers/aadhaar.ts', import.meta.url), 'utf8');
const js = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText;
const module = { exports: {} };
vm.runInNewContext(js, { module, exports: module.exports });
const { isAadhaar } = module.exports;

for (const ok of ['234567890123', '2345 6789 0123', '2345-6789-0123', ' 234567890123 ']) assert.equal(isAadhaar(ok), true, ok);
for (const bad of ['', '1234', '12345678901', '2345678901234', 'ABCD EFGH IJKL', '2345 6789 012']) assert.equal(isAadhaar(bad), false, bad);
console.log('aadhaar selfcheck: ok');
