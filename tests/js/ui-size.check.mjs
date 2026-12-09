// Design-system size ratchet (spec section 0): control height, padding and font-size are written in resources/css/components.css (and the tokens
// file) ONLY. This test counts every place that still sets them elsewhere, and fails when a count goes UP versus ui-size.baseline.json.
// Pay the debt down, then lower the baseline:  UPDATE_BASELINE=1 node --test tests/js/ui-size.check.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync, writeFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(fileURLToPath(new URL('.', import.meta.url)), '..', '..');
const baselinePath = join(root, 'tests/js/ui-size.baseline.json');
const OWNERS = new Set(['components.css', 'khata-tokens.css']);

// A selector sizes a control when its LAST compound is a control element, or carries a control class (.btn*, search, chip, tab, pager, field classes).
const CONTROL_EL = /^(button|input|select|textarea)(\[[^\]]*\])*$/;
const CONTROL_CLASS = /\.(btn(?!-text)[\w-]*|[\w-]*-btn[\w-]*|fm-control|dh-form-control|dset-input|dset-textarea|dh-native-select|[\w-]*search[\w-]*|[\w-]*chip(?!s)[\w-]*|[\w-]*tab|[\w-]*pager-(?:btn|num|select|link))(?![\w-])/; // pager boxes and words are layout, only its buttons/numbers/select are controls
const isControl = (selector) => {
    const last = selector.replace(/::?[\w-]+(\([^)]*\))?/g, '').trim().split(/[\s>+~]+/).pop();
    return CONTROL_EL.test(last) || CONTROL_CLASS.test(last);
};
const PROP = /(?:^|;)\s*(height|min-height|padding(?:-(?:top|bottom|left|right|block|inline)(?:-(?:start|end))?)?|font-size):(?!\s*0\s*(?:!important)?\s*(?:;|$))/g; // `padding: 0` is a reset, not a size
// the box of a checkbox or radio is a glyph, not a control height
const GLYPH = /(?:check|choice|pick-box|pick-all)[\w-]*\s+input\b/;

// split on commas that are not inside :is(...) / :not(...) / [...]
const splitTop = (sel) => { const out = []; let depth = 0, cur = ''; for (const ch of sel) { if ('([' .includes(ch)) depth++; if (')]'.includes(ch)) depth--; if (ch === ',' && !depth) { out.push(cur); cur = ''; } else cur += ch; } return [...out, cur]; };
const css = (src) => src.replace(/\/\*[\s\S]*?\*\//g, '');
export function scanCss(source) {
    const hits = [];
    for (const m of css(source).matchAll(/([^{}@][^{}]*)\{([^{}]*)\}/g)) {
        const selectors = splitTop(m[1]).map((s) => s.trim()).filter(Boolean);
        const props = [...m[2].matchAll(PROP)].map((p) => p[1]);
        if (!props.length) continue;
        // only the LAST compound of each selector is the thing being sized
        const sized = selectors.filter((s) => isControl(s) && !GLYPH.test(s));
        for (const s of sized) for (const p of new Set(props)) hits.push(`${s} { ${p} }`);
    }
    return hits;
}
export function scanBlade(source) {
    const hits = [];
    // <button|input|select|textarea|a class="... btn ..."> carrying Tailwind size utilities
    for (const m of source.matchAll(/<(button|input|select|textarea|a)\b[^>]*\bclass="([^"]*)"/g)) {
        const tag = m[1], cls = m[2];
        if (tag === 'a' && !/\bbtn\b|kc-btn/.test(cls)) continue;
        for (const u of cls.split(/\s+/)) if (/^(?:[a-z]+:)*(px|py|p[trblxy]?|h|min-h|text)-(?:\d|\[|xs\b|sm\b|base\b|lg\b|xl\b)/.test(u) && !/^text-(?:left|center|right|red|green|gray|slate|white|black|\w+-\d{2,3})$/.test(u)) hits.push(`<${tag}> ${u}`);
    }
    return hits;
}
const walk = (dir, ext) => readdirSync(dir).flatMap((f) => {
    const p = join(dir, f);
    return statSync(p).isDirectory() ? walk(p, ext) : p.endsWith(ext) ? [p] : [];
});

export function currentCounts() {
    const out = {};
    for (const f of walk(join(root, 'resources/css'), '.css')) {
        if (OWNERS.has(f.split('/').pop())) continue;
        const n = scanCss(readFileSync(f, 'utf8')).length;
        if (n) out[relative(root, f)] = n;
    }
    for (const f of walk(join(root, 'resources/views'), '.blade.php')) {
        const n = scanBlade(readFileSync(f, 'utf8')).length;
        if (n) out[relative(root, f)] = n;
    }
    return out;
}

test('controls are sized in components.css only: no new size declarations or Tailwind size utilities', () => {
    const now = currentCounts();
    if (process.env.UPDATE_BASELINE) { writeFileSync(baselinePath, JSON.stringify(now, null, 1) + '\n'); return; }
    const base = JSON.parse(readFileSync(baselinePath, 'utf8'));
    const worse = Object.entries(now).filter(([f, n]) => n > (base[f] ?? 0)).map(([f, n]) => `${f}: ${n} (baseline ${base[f] ?? 0})`);
    assert.deepEqual(worse, [], 'control size set outside components.css; use x-ui.* components or the size tokens');
});

test('the scanner finds what it should', () => {
    assert.equal(scanCss('.btn-sm { min-height: 36px; padding: 0 4px; }').length, 2);
    assert.equal(scanCss('.card { padding: 12px; }').length, 0);
    assert.equal(scanCss('@media (min-width:1px){ input[type=text] { height: 40px } }').length, 1);
    assert.equal(scanCss('.dh-fbar-search input { font-size: 14px }').length, 1);
    assert.deepEqual(scanBlade('<button class="px-4 py-2 bg-white">x</button><div class="px-4"></div>'), ['<button> px-4', '<button> py-2']);
    assert.deepEqual(scanBlade('<a class="btn btn-primary text-sm" href="#">x</a><a class="px-2" href="#">y</a>'), ['<a> text-sm']);
});
