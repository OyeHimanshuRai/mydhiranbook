// Screenshots of the key pages at 360, 768 and 1280 px from a RUNNING local app, saved under .runtime/shots/<width>/ (gitignored).
// Also fails on a page that answers 500+, on uncaught page errors and on pages wider than the screen (sideways scroll).
// Needs Playwright (not a project dependency):  npm i --no-save playwright && npx playwright install chromium
//   node tests/js/page-shots.mjs --login     opens a browser window: sign in yourself; the session is kept in .runtime/shots/auth.json
//   node tests/js/page-shots.mjs              takes the screenshots (BASE_URL defaults to http://127.0.0.1:8000)
// It only reads pages (GET) and writes inside .runtime/shots/.
import { mkdirSync, existsSync } from 'node:fs';
import { join, resolve } from 'node:path';

const root = resolve(new URL('../..', import.meta.url).pathname);
const out = join(root, '.runtime/shots');
const authFile = join(out, 'auth.json');
const base = (process.env.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
mkdirSync(out, { recursive: true });

let chromium;
try { ({ chromium } = await import('playwright')); } catch { console.error('Playwright is not installed: npm i --no-save playwright && npx playwright install chromium'); process.exit(2); }

if (process.argv.includes('--login')) {
    const browser = await chromium.launch({ headless: false });
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await page.goto(`${base}/login`);
    console.log('Sign in in the browser window (3 minutes)...');
    await page.waitForURL((u) => !/\/(login|mfa)/.test(u.pathname), { timeout: 180000 });
    await ctx.storageState({ path: authFile });
    await browser.close();
    console.log(`Session saved to ${authFile}`);
    process.exit(0);
}

const guestPages = [['login', '/login'], ['register', '/register'], ['forgot-password', '/forgot-password'], ['error-404', '/this-page-does-not-exist']];
const shopPages = [
    ['loans', '/dhiran/loans'], ['customers', '/dhiran/borrowers'], ['old-loans', '/dhiran/old-loans'], ['new-loan', '/dhiran/create'],
    ['reports', '/dhiran/reports'], ['report-active', '/dhiran/reports/active'], ['report-overdue', '/dhiran/reports/overdue'],
    ['report-interest', '/dhiran/reports/interest'], ['report-cashbook', '/dhiran/reports/cashbook'], ['report-profitability', '/dhiran/reports/profitability'],
    ['report-forfeiture', '/dhiran/reports/forfeiture'], ['settings', '/dhiran/settings'], ['settings-receipt', '/dhiran/settings/receipt'],
    ['settings-notifications', '/dhiran/settings/notifications'], ['staff', '/staff'], ['dev-ui', '/dev/ui'],
];
const signedIn = existsSync(authFile);
if (!signedIn) console.log('No saved session: only the sign-in and error pages are taken. Run with --login first for the shop pages.');

const browser = await chromium.launch();
const problems = [];
for (const width of [360, 768, 1280]) {
    const dir = join(out, String(width));
    mkdirSync(dir, { recursive: true });
    const guest = await browser.newContext({ viewport: { width, height: 900 } });
    const shop = signedIn ? await browser.newContext({ viewport: { width, height: 900 }, storageState: authFile }) : null;
    const list = [...guestPages.map((p) => [...p, guest]), ...(shop ? shopPages.map((p) => [...p, shop]) : [])];
    if (shop) { // one loan page and its print documents: the first loan link on the loans list
        const p = await shop.newPage();
        await p.goto(`${base}/dhiran/loans`);
        const href = await p.evaluate(() => [...document.querySelectorAll('a[href*="/dhiran/loans/"]')].map((a) => new URL(a.href).pathname).find((h) => /^\/dhiran\/loans\/\d+$/.test(h)));
        await p.close();
        if (href) for (const [n, s] of [['loan', ''], ['receipt', '/receipt'], ['closure-certificate', '/closure-certificate'], ['forfeiture-notice', '/forfeiture-notice']]) list.push([n, href + s, shop]);
    }
    for (const [name, path, ctx] of list) {
        const page = await ctx.newPage();
        const errors = [];
        page.on('pageerror', (e) => errors.push(String(e.message || e)));
        const res = await page.goto(base + path, { waitUntil: 'networkidle' }).catch((e) => ({ status: () => 0, err: e }));
        const status = res.status();
        if (status >= 500 || status === 0) problems.push(`${width}px ${path}: HTTP ${status}`);
        if (/\/login$/.test(new URL(page.url()).pathname) && !/login|register|forgot/.test(name)) problems.push(`${width}px ${path}: sent to sign-in (session expired? run --login again)`);
        const wide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (wide > 1) problems.push(`${width}px ${path}: page is ${wide}px wider than the screen`);
        errors.forEach((e) => problems.push(`${width}px ${path}: page error ${e}`));
        await page.screenshot({ path: join(dir, `${name}.png`), fullPage: true });
        await page.close();
        console.log(`${width}px ${name.padEnd(24)} HTTP ${status}`);
    }
    await guest.close();
    if (shop) await shop.close();
}
await browser.close();
console.log(`\nScreenshots: ${out}`);
if (problems.length) { console.log('\nProblems:'); problems.forEach((p) => console.log('  ' + p)); process.exit(1); }
console.log('No problems found.');
