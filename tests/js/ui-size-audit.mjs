// Measures every control on the /dev/ui showcase at 360, 768 and 1280 and fails when a height is off its tier (design system section 0):
//   sm  -> 44 below 1024px, 32 from 1024px      md -> 44 below 1024px, 40 from 1024px      lg -> 48      chip -> 32 (hit area 44)
// and when the search bar differs from its neighbouring buttons by more than 1px. Needs Playwright (not a project dependency):
//   npm i --no-save playwright && npx playwright install chromium
//   npm run build && node tests/js/ui-size-audit.mjs                       (renders the showcase with scripts/render-ui.php, no database)
//   node tests/js/ui-size-audit.mjs --url http://127.0.0.1:8000/dev/ui     (a running local app)
import { execFileSync } from 'node:child_process';
import { readFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const root = resolve(new URL('../..', import.meta.url).pathname);
const argUrl = process.argv.includes('--url') ? process.argv[process.argv.indexOf('--url') + 1] : null;
let target = argUrl;
if (!target) {
    const buildDir = process.env.BUILD_DIR || join(root, 'public/build'); // verify-design-system.sh builds into a temp folder
    const manifestPath = join(buildDir, 'manifest.json');
    if (!existsSync(manifestPath)) { console.error('Run `npm run build` first (manifest.json missing in ' + buildDir + ').'); process.exit(2); }
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const css = ['resources/css/app.css', 'resources/css/dhiran.css'].map((k) => pathToFileURL(join(buildDir, manifest[k].file)).href);
    const out = join(tmpdir(), 'dhiran-ui-showcase.html');
    execFileSync('php', [join(root, 'scripts/render-ui.php'), out, ...css], { stdio: 'inherit' });
    target = pathToFileURL(out).href;
}

let chromium;
try { ({ chromium } = await import('playwright')); } catch { console.error('Playwright is not installed: npm i --no-save playwright && npx playwright install chromium'); process.exit(2); }

const expected = (tier, w) => ({ sm: w >= 1024 ? 32 : 44, md: w >= 1024 ? 40 : 44, lg: 48, chip: 32 })[tier];
const browser = await chromium.launch();
const rows = [];
for (const w of [360, 768, 1280]) {
    const page = await browser.newPage({ viewport: { width: w, height: 900 } });
    await page.goto(target);
    const measured = await page.evaluate(() => [...document.querySelectorAll('[data-ui]')].filter((e) => e.offsetParent !== null).map((e) => {
        const r = e.getBoundingClientRect(), cs = getComputedStyle(e);
        const prev = e.previousElementSibling, next = e.nextElementSibling;
        return { tier: e.dataset.ui, name: `${e.tagName.toLowerCase()}.${[...e.classList].slice(0, 2).join('.')} "${(e.textContent || e.getAttribute('aria-label') || '').trim().slice(0, 18)}"`, h: Math.round(r.height * 10) / 10, fs: cs.fontSize, search: e.classList.contains('kc-search'), sibs: [prev, next].filter((s) => s && s.matches('.kc-btn')).map((s) => s.getBoundingClientRect().height) };
    }));
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
    for (const m of measured) {
        const want = expected(m.tier, w);
        const ok = Math.abs(m.h - want) <= 0.6 && (!m.search || m.sibs.every((s) => Math.abs(s - m.h) <= 1));
        rows.push({ width: w, element: m.name, tier: m.tier, want, got: m.h, font: m.fs, ok: ok ? 'ok' : 'FAIL' });
    }
    if (overflow) rows.push({ width: w, element: 'page', tier: '-', want: 'no horizontal scroll', got: 'overflow', font: '-', ok: 'FAIL' });
    await page.close();
}
await browser.close();
console.table(rows.filter((r) => r.ok !== 'ok'));
console.log(`${rows.length} controls measured, ${rows.filter((r) => r.ok !== 'ok').length} failing`);
process.exit(rows.some((r) => r.ok !== 'ok') ? 1 : 0);
