// Motion layer: entrance stagger, money counters, button ripple, sliding tab indicator, pull-to-refresh, sheet swipe-down.
// Presentation only. Nothing here changes data, and nothing shows a money action as done before the server answers.
// Mode (Settings > This device, kept in localStorage): full | reduced | off. The OS setting "reduce motion" caps Full at Reduced.

const KEY = 'kc-motion';
const MODES = ['full', 'reduced', 'off'];

// ---- pure helpers (unit tested) ----
export function resolveMode(pref, osReduce) {
    if (pref === 'off') return 'off';
    if (pref === 'reduced') return 'reduced';
    return osReduce ? 'reduced' : 'full'; // 'full' or nothing saved: follow the OS
}
// "12,34,567.50" -> { n: 1234567.5, dec: 2 }; null when there is nothing worth counting up.
export function parseCount(text) {
    const clean = String(text).trim().replace(/,/g, '');
    if (!/^\d+(\.\d+)?$/.test(clean)) return null;
    const n = parseFloat(clean);
    return n >= 10 ? { n, dec: (clean.split('.')[1] || '').length } : null;
}
export const formatCount = (n, dec) => n.toLocaleString('en-IN', { minimumFractionDigits: dec, maximumFractionDigits: dec });
export const easeOut = (t) => 1 - Math.pow(1 - t, 3);
// A swipe-down closes a sheet when it went far enough, or short but fast (px, ms).
export const shouldClose = (dy, ms) => dy > 120 || (dy > 40 && dy / Math.max(ms, 1) > 0.6);
export const PULL_DISTANCE = 110;

if (typeof document !== 'undefined') init();

function init() {
    const root = document.documentElement;
    const os = matchMedia('(prefers-reduced-motion: reduce)');
    const saved = () => { try { return localStorage.getItem(KEY); } catch (e) { return null; } };
    const mode = () => resolveMode(saved(), os.matches);
    const full = () => mode() === 'full';

    function apply() {
        const m = mode();
        root.dataset.motionMode = m;
        // Turbo reads this tag at each visit: only Full cross-fades between pages.
        const meta = document.querySelector('meta[name="view-transition"]');
        if (meta) meta.content = m === 'full' ? 'same-origin' : 'none';
        document.querySelectorAll('[data-motion-pref]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.motionPref === (saved() || 'full'))));
        document.querySelectorAll('[data-motion-os-note]').forEach((n) => { n.hidden = !os.matches; });
    }
    apply();
    os.addEventListener('change', apply);
    document.addEventListener('turbo:load', apply);
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-motion-pref]');
        if (!b || !MODES.includes(b.dataset.motionPref)) return;
        try { localStorage.setItem(KEY, b.dataset.motionPref); } catch (err) { /* private mode: the choice lasts until reload */ }
        apply();
        window.showToast?.(`Motion: ${b.dataset.motionPref} (this device)`, 'success');
    });

    // ---- first view of a page in this tab: stagger + counters. A page seen before just appears. ----
    let seen;
    try { seen = new Set(JSON.parse(sessionStorage.getItem('kc-seen') || '[]')); } catch (e) { seen = new Set(); }
    const firstView = (path) => {
        if (seen.has(path)) return false;
        seen.add(path);
        try { sessionStorage.setItem('kc-seen', JSON.stringify([...seen].slice(-60))); } catch (e) { /* ignore */ }
        return true;
    };
    const entrance = (scope, path) => {
        if (!full() || !firstView(path)) return;
        scope.querySelectorAll('[data-stagger]').forEach((el) => {
            [...el.children].forEach((c, i) => c.style.setProperty('--i', i));
            el.dataset.motion = 'stagger';
        });
        const io = new IntersectionObserver((hits) => hits.forEach((h) => { if (h.isIntersecting) { io.unobserve(h.target); countUp(h.target); } }), { threshold: 0.4 });
        scope.querySelectorAll('[data-count]').forEach((el) => io.observe(el));
    };
    // A counter only borrows the figure's text for 600 ms; anything that interrupts it puts the server's exact text straight back.
    const counting = new Map();
    const restoreCounters = () => { counting.forEach((text, el) => { el.textContent = text; }); counting.clear(); };
    function countUp(el) {
        const text = el.textContent;
        const c = parseCount(text);
        if (!c || counting.has(el)) return;
        counting.set(el, text);
        const t0 = performance.now();
        const step = (now) => {
            if (!counting.has(el)) return; // restored by an interruption
            const t = Math.min((now - t0) / 600, 1); // 600 = --dur-counter
            if (t < 1 && el.isConnected && !document.hidden) { el.textContent = formatCount(c.n * easeOut(t), c.dec); requestAnimationFrame(step); return; }
            el.textContent = text; // last frame, or a hidden/removed page: the exact text from the server
            counting.delete(el);
        };
        requestAnimationFrame(step);
    }
    ['turbo:before-cache', 'turbo:before-render', 'visibilitychange', 'pagehide', 'beforeprint'].forEach((n) => (n === 'visibilitychange' ? document : window).addEventListener(n, restoreCounters));
    entrance(document, location.pathname);
    // Turbo swaps in newBody itself, so what is observed here is what ends up on screen.
    document.addEventListener('turbo:before-render', (e) => { if (!e.detail.isPreview) entrance(e.detail.newBody, location.pathname); });

    // ---- button ripple: a clipped layer inside the button, so the button itself never clips its 44px hit area ----
    document.addEventListener('pointerdown', (e) => {
        if (!full() || e.button) return;
        const b = e.target.closest('.kc-btn, .btn');
        if (!b || b.disabled || b.getAttribute('aria-disabled') === 'true') return;
        const r = b.getBoundingClientRect();
        const d = Math.max(r.width, r.height) * 2;
        const layer = document.createElement('span');
        const dot = document.createElement('i');
        layer.className = 'kc-ripple';
        layer.setAttribute('aria-hidden', 'true');
        dot.style.cssText = `width:${d}px;height:${d}px;left:${e.clientX - r.left - d / 2}px;top:${e.clientY - r.top - d / 2}px`;
        layer.append(dot);
        b.append(layer);
        dot.addEventListener('animationend', () => layer.remove());
    }, { passive: true });

    // ---- tabs: one indicator that slides (transform only) ----
    function tabs() {
        document.querySelectorAll('.kc-tabs').forEach((bar) => {
            const on = bar.querySelector('.kc-tab[aria-selected="true"], .kc-tab.is-on');
            if (!on) { bar.removeAttribute('data-slide'); return; }
            const pad = parseFloat(getComputedStyle(on).paddingInlineStart) || 0;
            bar.style.setProperty('--ind-x', `${on.offsetLeft + pad}px`);
            bar.style.setProperty('--ind-w', String(Math.max(on.offsetWidth - pad * 2, 1)));
            if (!bar.dataset.slide) { bar.dataset.slide = '1'; requestAnimationFrame(() => requestAnimationFrame(() => { bar.dataset.slideOn = '1'; })); }
        });
    }
    const soon = () => requestAnimationFrame(() => requestAnimationFrame(tabs));
    document.addEventListener('click', (e) => { if (e.target.closest('.kc-tab')) soon(); });
    document.addEventListener('keyup', (e) => { if (e.target.closest?.('.kc-tab')) soon(); });
    document.addEventListener('turbo:load', soon);
    window.addEventListener('resize', soon, { passive: true });
    tabs();

    // ---- pull to refresh (list pages, touch only) ----
    let y0 = null, dy = 0, busy = false, pill = null;
    const scrolledAway = (el) => {
        for (; el && el !== document.body; el = el.parentElement) {
            const o = getComputedStyle(el).overflowY;
            if ((o === 'auto' || o === 'scroll') && el.scrollTop > 0) return true;
        }
        return document.scrollingElement.scrollTop > 0;
    };
    const pillEl = () => {
        if (pill && pill.isConnected) return pill;
        pill = document.createElement('div');
        pill.className = 'kc-ptr';
        pill.setAttribute('aria-hidden', 'true');
        document.body.append(pill);
        return pill;
    };
    document.addEventListener('touchstart', (e) => {
        y0 = null; dy = 0;
        if (busy || e.touches.length !== 1 || !document.body.classList.contains('dh-page--list')) return;
        if (document.querySelector('dialog[open]') || e.target.closest('input, select, textarea, [data-no-pull]') || scrolledAway(e.target)) return;
        y0 = e.touches[0].clientY;
    }, { passive: true });
    document.addEventListener('touchmove', (e) => {
        if (y0 === null) return;
        dy = e.touches[0].clientY - y0;
        if (dy <= 0) { pillEl().style.opacity = '0'; return; }
        const p = pillEl();
        p.style.opacity = String(Math.min(dy / PULL_DISTANCE, 1));
        p.style.transform = `translate(-50%, ${Math.min(dy * 0.5, 64)}px) rotate(${Math.min(dy * 2, 360)}deg)`;
    }, { passive: true });
    document.addEventListener('touchend', () => {
        if (y0 === null) return;
        const go = dy >= PULL_DISTANCE;
        y0 = null;
        const p = pillEl();
        if (!go) { p.style.opacity = '0'; p.style.transform = ''; return; }
        busy = true;
        p.classList.add('is-busy');
        window.Turbo.visit(location.href, { action: 'replace' });
    }, { passive: true });
    document.addEventListener('turbo:load', () => { busy = false; pill?.remove(); pill = null; });

    // ---- sheet swipe-down: phones, by the sheet's header; a sheet with typed work snaps back instead of closing ----
    let sheet = null, sy = 0, sdy = 0, st = 0;
    const typed = (d) => [...d.querySelectorAll('input:not([type=hidden]), textarea, select')].some((f) =>
        f.matches('[type=checkbox], [type=radio]') ? f.checked !== f.defaultChecked
            : f.tagName === 'SELECT' ? [...f.options].some((o) => o.selected !== o.defaultSelected) : f.value !== f.defaultValue);
    document.addEventListener('pointerdown', (e) => {
        if (e.pointerType !== 'touch' || !matchMedia('(max-width: 639px)').matches) return;
        const head = e.target.closest('.kc-sheet-head, .dd-sheet-head');
        if (!head || e.target.closest('button, a, input, select, textarea')) return;
        sheet = head.closest('dialog[open]');
        if (!sheet) return;
        sy = e.clientY; sdy = 0; st = e.timeStamp;
        head.setPointerCapture(e.pointerId);
    });
    document.addEventListener('pointermove', (e) => {
        if (!sheet) return;
        sdy = Math.max(0, e.clientY - sy);
        sheet.style.transition = 'none';
        sheet.style.transform = `translateY(${sdy}px)`;
    });
    const release = (e) => {
        if (!sheet) return;
        const d = sheet;
        sheet = null;
        // Same road as Esc: a page can veto a cancel; a sheet that is mid-submit or holds typed work never closes by swipe.
        const busy = d.querySelector('[aria-busy="true"], form[data-turbo-submitting], [data-turbo-submits-with][disabled]');
        const close = e.type === 'pointerup' && shouldClose(sdy, e.timeStamp - st) && !busy && !typed(d) && d.dispatchEvent(new Event('cancel', { cancelable: true }));
        d.style.transition = `transform var(--dur-2) var(--ease-out)`;
        d.style.transform = close ? 'translateY(100%)' : '';
        const done = () => { d.style.transition = ''; d.style.transform = ''; if (close && d.open) d.close(); };
        d.addEventListener('transitionend', done, { once: true });
        setTimeout(done, 300); // transitionend does not fire when nothing moved
    };
    document.addEventListener('pointerup', release);
    document.addEventListener('pointercancel', release);
}
