// The date picker's pure helpers (src/dateFormat.ts): display format, local-day conversion and parsing, in India's time zone.
process.env.TZ = 'Asia/Kolkata';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import ts from 'typescript';

const source = readFileSync(new URL('../src/dateFormat.ts', import.meta.url), 'utf8');
const js = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText;
const module = { exports: {} };
vm.runInNewContext(js, { module, exports: module.exports, Date });
const { toDisplay, fromDate, parseYmd, todayYmd } = module.exports;

assert.equal(new Date(2026, 0, 1).getTimezoneOffset(), -330, 'TZ must be Asia/Kolkata for this check');

// Display
assert.equal(toDisplay('2026-03-05'), '05-03-2026');
assert.equal(toDisplay('2024-02-29'), '29-02-2024');
assert.equal(toDisplay(''), '');
assert.equal(toDisplay('2026-3-5'), '');

// Date -> YYYY-MM-DD, single digit days and months padded
assert.equal(fromDate(new Date(2026, 0, 7)), '2026-01-07');
assert.equal(fromDate(new Date(2026, 8, 9)), '2026-09-09');

// No UTC shift: 23:30 and 00:15 in India are still that calendar day (toISOString would give the day before for 00:15).
const lateEvening = new Date(2026, 2, 15, 23, 30);
assert.equal(fromDate(lateEvening), '2026-03-15');
const earlyMorning = new Date(2026, 2, 15, 0, 15);
assert.equal(earlyMorning.toISOString().slice(0, 10), '2026-03-14'); // the bug this guards against
assert.equal(fromDate(earlyMorning), '2026-03-15');

// Parse: local midnight, real days only
const p = parseYmd('2026-03-05');
assert.deepEqual([p.getFullYear(), p.getMonth(), p.getDate(), p.getHours()], [2026, 2, 5, 0]);
assert.equal(parseYmd(''), null);
assert.equal(parseYmd('2026-02-30'), null);
assert.equal(parseYmd('2025-02-29'), null);
assert.equal(parseYmd('2026-13-01'), null);
assert.equal(parseYmd('05-03-2026'), null);

// Leap day and round trips
assert.equal(fromDate(parseYmd('2024-02-29')), '2024-02-29');
for (const d of ['2026-01-01', '2026-12-31', '2024-02-29', '2000-02-29', '2026-07-04']) assert.equal(fromDate(parseYmd(d)), d);
assert.match(todayYmd(), /^\d{4}-\d{2}-\d{2}$/);

console.log('date-selfcheck: all passed');
