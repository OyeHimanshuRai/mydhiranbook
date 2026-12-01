export function laptopPose(top, height, viewport) {
    const progress = Math.min(1, Math.max(0, -top / Math.max(1, height - viewport)));
    const open = Math.min(1, progress / 0.72);
    return { open, angle: open * (-110 * Math.PI / 180), copy: Math.max(0, 1 - progress / 0.38) };
}

function setupLaptop() {
    const hero = document.querySelector('[data-laptop-hero]');
    if (!hero) return;
    const copy = hero.querySelector('[data-hero-copy]');
    const device = hero.querySelector('[data-laptop-model]');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    let pending = false;
    let paint;
    let loading = false;
    let failed = false;
    const fallback = () => {
        paint = undefined;
        failed = true;
        device.removeAttribute('data-ready');
        device.dataset.laptopState = 'fallback';
        hero.removeAttribute('data-animated');
        hero.removeAttribute('style');
        copy.inert = false;
    };
    device.querySelector('canvas').addEventListener('webglcontextlost', event => {
        event.preventDefault();
        fallback();
    });
    const load = async () => {
        loading = true;
        device.dataset.laptopState = 'loading'; // tells the CSS the script is alive, so the photo stays hidden however long the model takes
        hero.setAttribute('data-animated', ''); // the scroll-scene layout from the start, so the page does not jump when the model is ready (fallback() undoes it)
        try {
            const { createLaptop } = await import('./landing-laptop.js');
            paint = await createLaptop(device);
            device.setAttribute('data-ready', '');
            schedule();
        } catch {
            fallback();
        }
    };
    const update = () => {
        pending = false;
        if (reduced.matches) {
            hero.removeAttribute('data-animated');
            hero.removeAttribute('style');
            copy.inert = false;
            return;
        }
        if (!paint) {
            if (!loading && !failed) load();
            return;
        }
        hero.setAttribute('data-animated', '');
        const rect = hero.getBoundingClientRect();
        const pose = laptopPose(rect.top, rect.height, window.innerHeight);
        hero.style.setProperty('--hl-open', pose.open);
        hero.style.setProperty('--hl-copy', pose.copy);
        copy.inert = pose.copy === 0;
        paint(pose.angle);
    };
    const schedule = () => {
        if (!pending) {
            pending = true;
            requestAnimationFrame(update);
        }
    };
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    reduced.addEventListener('change', schedule);
    update();
}

function setupTabs() {
    const tabs = Array.from(document.querySelectorAll('[data-lp-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-lp-panel]'));
    const activate = (name, focus = false) => {
        tabs.forEach(tab => {
            const on = tab.dataset.lpTab === name;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
            if (on && focus) tab.focus();
        });
        panels.forEach(panel => { panel.hidden = panel.dataset.lpPanel !== name; });
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.lpTab));
        tab.addEventListener('keydown', event => {
            if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
            activate(tabs[next].dataset.lpTab, true);
        });
    });
}

if (typeof document !== 'undefined') {
    setupLaptop();
    setupTabs();
    document.querySelector('.site-nav')?.addEventListener('click', event => {
        const menu = document.querySelector('[data-menu][aria-expanded="true"]');
        if (menu && event.target.closest('a[href^="#"]')) menu.click();
    });
}
