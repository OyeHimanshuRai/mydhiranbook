// showToast(message, 5000) keeps the old meaning: a duration, no tone. showToast(message,
// 'success'|'warning'|'error', duration?) picks the colour (#global-toast[data-tone] in
// app.css); with no tone the toast keeps the default .global-toast colour.
export function toastSettings(durationOrTone = 4000, duration) {
    if (typeof durationOrTone === 'number') return { tone: null, duration: durationOrTone };
    return {
        tone: typeof durationOrTone === 'string' && durationOrTone ? durationOrTone : null,
        duration: typeof duration === 'number' ? duration : durationOrTone === 'success' ? 5000 : 4000,
    };
}

// The layouts put each session flash in a meta tag. A warning tells the user what to do
// next (no return policy yet, for one), so it stays up twice as long as a confirmation.
const FLASHES = [
    ['flash-success', 'success', 5000],
    ['flash-error', 'error', 8000],
    ['flash-warning', 'warning', 8000],
];

export function showFlashes(doc, show) {
    for (const [name, tone, duration] of FLASHES) {
        const meta = doc.querySelector(`meta[name="${name}"]`);
        if (!meta) continue;
        show(meta.content, tone, duration);
        meta.remove();
    }
}

// ---- The toast stack (design system section 8). One job: the result of an action that already happened. ----
// Tones: success 4 s, info 5 s, warning 8 s, error stays until dismissed. At most 3 are shown, newest at the bottom; the rest wait in a queue.
// An identical message that is already showing is merged ("Saved x2") instead of stacking. Money is never undoable here: only callers that pass
// `undo` (reversible, non-money actions) get the Undo button, and their `commit` runs only after the window ends without an undo.
export const MAX_VISIBLE = 3;
export const UNDO_MS = 6000;
const TONE_MS = { success: 4000, info: 5000, warning: 8000, error: null };
const KNOWN_TONES = ['success', 'info', 'warning', 'error'];

export const toneDuration = (tone) => (tone in TONE_MS ? TONE_MS[tone] : TONE_MS.info);

// showToast(message) / showToast(message, 5000) / showToast(message, 'error', 8000): the signature every page already uses.
export function legacyArgs(message, durationOrTone, duration) {
    if (typeof durationOrTone === 'number') return { message, tone: 'info', duration: durationOrTone };
    const tone = KNOWN_TONES.includes(durationOrTone) ? durationOrTone : 'info';
    return { message, tone, duration: typeof duration === 'number' ? duration : toneDuration(tone) };
}

// Pure model: no DOM, no timers, so the rules above can be tested.
export class ToastQueue {
    constructor(max = MAX_VISIBLE) { this.max = max; this.items = []; this.seq = 0; }
    add({ message, tone = 'info', duration, undo = null, commit = null }) {
        const text = String(message ?? '').trim();
        if (!text) return null;
        const dup = !undo && this.items.slice(0, this.max).find((t) => !t.undo && t.message === text && t.tone === tone);
        if (dup) { dup.count += 1; dup.bump = (dup.bump || 0) + 1; return dup; }
        const item = { id: ++this.seq, message: text, tone, duration: undo ? UNDO_MS : (duration === undefined ? toneDuration(tone) : duration), undo, commit, count: 1 };
        this.items.push(item);
        return item;
    }
    visible() { return this.items.slice(0, this.max); }
    queued() { return this.items.slice(this.max); }
    remove(id) { const i = this.items.findIndex((t) => t.id === id); return i < 0 ? null : this.items.splice(i, 1)[0]; }
}

const ICONS = {
    success: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    error: '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
    warning: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
    info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
};
const CLASS_TONE = { success: 'ok', error: 'err', warning: 'warn', info: 'info' };

// DOM layer. `region` is the always-present live region (<x-ui.toasts id="kc-toasts">). It is a manual popover so it sits in the top layer ABOVE
// an open <dialog>; where popovers are unsupported it is a plain fixed element.
export function createToaster(doc = document, regionId = 'kc-toasts') {
    // looked up each time: a Turbo visit can replace the body (the region is data-turbo-permanent, but never rely on it)
    const getRegion = () => doc.getElementById(regionId);
    const queue = new ToastQueue();
    const timers = new Map();
    const remaining = new Map();

    const lift = () => { const region = getRegion(); try { if (region?.showPopover) { region.hidePopover?.(); region.showPopover(); } } catch { /* already open or unsupported */ } };
    const clearTimer = (id) => { clearTimeout(timers.get(id)?.handle); timers.delete(id); };
    const arm = (item, ms) => {
        clearTimer(item.id);
        if (ms == null) return;
        remaining.set(item.id, ms);
        timers.set(item.id, { start: Date.now(), handle: setTimeout(() => dismiss(item.id, true), ms) });
    };
    const pause = (item) => { const t = timers.get(item.id); if (!t) return; remaining.set(item.id, Math.max(500, remaining.get(item.id) - (Date.now() - t.start))); clearTimer(item.id); };
    const resume = (item) => { if (item.duration != null && !timers.has(item.id)) arm(item, remaining.get(item.id) ?? item.duration); };

    function dismiss(id, expired = false, undone = false) {
        const item = queue.remove(id);
        if (!item) return;
        clearTimer(id); remaining.delete(id);
        if (item.commit && !undone) item.commit();
        render();
    }

    function node(item) {
        const el = doc.createElement('div');
        el.className = `kc-toast kc-toast--${CLASS_TONE[item.tone]}`;
        el.dataset.toastId = String(item.id);
        el.setAttribute('role', item.tone === 'error' ? 'alert' : 'status');
        el.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20" aria-hidden="true">${ICONS[item.tone]}</svg><div class="kc-toast-body"></div><button type="button" class="kc-toast-x" aria-label="Dismiss"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" width="16" height="16" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>`;
        el.querySelector('.kc-toast-body').textContent = item.count > 1 ? `${item.message} (x${item.count})` : item.message; // text, never markup
        if (item.undo) {
            const b = doc.createElement('button');
            b.type = 'button'; b.className = 'kc-toast-undo'; b.textContent = 'Undo';
            b.addEventListener('click', () => { item.undo(); dismiss(item.id, false, true); });
            el.querySelector('.kc-toast-body').after(b);
        }
        if (item.duration != null) { const bar = doc.createElement('span'); bar.className = 'kc-toast-bar'; bar.style.animationDuration = `${item.duration}ms`; el.append(bar); }
        el.querySelector('.kc-toast-x').addEventListener('click', () => dismiss(item.id));
        el.addEventListener('pointerenter', () => pause(item)); el.addEventListener('pointerleave', () => resume(item));
        el.addEventListener('focusin', () => pause(item)); el.addEventListener('focusout', () => resume(item));
        let x0 = null;   // swipe sideways to dismiss on phones
        el.addEventListener('pointerdown', (e) => { if (e.pointerType === 'touch') x0 = e.clientX; });
        el.addEventListener('pointerup', (e) => { if (x0 !== null && Math.abs(e.clientX - x0) > 60) dismiss(item.id); x0 = null; });
        return el;
    }

    function render() {
        const region = getRegion();
        if (!region) return;
        const shown = queue.visible();
        for (const old of [...region.children]) if (!shown.some((t) => String(t.id) === old.dataset.toastId && !t.bump)) old.remove();
        for (const item of shown) {
            if (region.querySelector(`[data-toast-id="${item.id}"]`)) continue;
            region.append(node(item));
            if (item.bump) { item.bump = 0; arm(item, item.duration); }
            else if (!timers.has(item.id)) arm(item, item.duration);
        }
    }

    function show(opts) {
        const item = queue.add(opts);
        if (!item) return null;
        if (item.bump) { clearTimer(item.id); getRegion()?.querySelector(`[data-toast-id="${item.id}"]`)?.remove(); }
        lift(); render();
        return item.id;
    }
    lift();   // the live region exists (and is announced) before the first message
    return {
        show, dismiss,
        // Same call every existing page makes.
        legacy: (message, durationOrTone, duration) => show(legacyArgs(message, durationOrTone, duration)),
        clear() { [...queue.items].forEach((t) => dismiss(t.id, false, true)); },
        queue,
    };
}
