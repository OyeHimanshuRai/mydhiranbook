import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// Exercise the actual Alpine component, including resize and cached-page restoration.
const blade = readFileSync(new URL('../../resources/views/components/dhiran/page-header.blade.php', import.meta.url), 'utf8');
const source = blade.match(/x-data="([\s\S]*?)"\s+x-init/)[1];
const classes = () => ({ add() {}, remove() {}, toggle() {}, contains() { return false; } });
function rig({ mobile = true, clipped = false, switchClipped = false } = {}) {
    const title = { clientWidth: 90, scrollWidth: clipped ? 120 : 90, clientHeight: 48, scrollHeight: clipped ? 72 : 48 };
    title.querySelector = () => switchClipped ? { clientWidth: 80, scrollWidth: 150 } : null;
    const parent = { insertBefore(node, next) { node.parentElement = this; this.next = next; } };
    const strip = { ...parent, appendChild(node) { node.parentElement = this; } };
    title.parentElement = parent;
    const header = { classList: classes() };
    globalThis.window = { matchMedia: () => ({ matches: mobile }) };
    const component = Function(`return (${source})`)();
    Object.assign(component, { $el: header, $nextTick: fn => fn(), dhHeaderTitle: title, dhHeaderTitleParent: parent, dhHeaderTitleStrip: strip });
    return { component, title, parent, strip };
}

test('only a clipped mobile title moves into the strip; the same heading returns on desktop', () => {
    const { component, title, parent, strip } = rig({ clipped: true });
    component.dhSyncHeaderTitle();
    assert.equal(title.parentElement, strip);
    component.dhSyncHeaderTitle(); // repeated resize must not oscillate
    assert.equal(title.parentElement, strip);
    window.matchMedia = () => ({ matches: false });
    component.dhSyncHeaderTitle();
    assert.equal(title.parentElement, parent);
});

test('a fitting heading such as Settings stays inline, even on mobile', () => {
    const { component, title, parent } = rig();
    component.dhSyncHeaderTitle();
    assert.equal(title.parentElement, parent);
});

test('a title which fits after resizing returns inline', () => {
    const { component, title, parent } = rig({ clipped: true });
    component.dhSyncHeaderTitle();
    title.scrollWidth = title.clientWidth;
    title.scrollHeight = title.clientHeight;
    component.dhSyncHeaderTitle();
    assert.equal(title.parentElement, parent);
});

test('cached navigation restores the one original heading before its subtitle', () => {
    const { component, title, parent } = rig({ clipped: true });
    const subtitle = {};
    component.dhHeaderTitleNext = subtitle;
    component.dhSyncHeaderTitle();
    component.dhRestoreHeaderActions();
    assert.equal(title.parentElement, parent);
    assert.equal(parent.next, subtitle);
});

test('mobile back navigation is hidden in the source, never offered in More; desktop retains it', () => {
    const { component } = rig();
    const back = { textContent: 'All Loans', dataset: { dhMobileBack: 'true' }, classList: classes() };
    const receipt = { textContent: 'Pledge Receipt', dataset: { dhMobilePin: 'true' }, classList: classes() };
    const tag = { textContent: 'Item Tag', dataset: {}, classList: classes() };
    const sourceActions = [];
    const menuActions = [];
    Object.assign(component, {
        dhHeaderSource: { classList: classes(), appendChild: node => sourceActions.push(node) },
        dhHeaderFabNav: { appendChild: node => menuActions.push(node) },
        dhHeaderOriginalActions: [back, receipt, tag], dhHeaderMedia: { matches: true },
    });
    component.dhSyncHeaderActions();
    assert.equal(back.dataset.dhMobileBack, 'true');
    assert.equal(component.dhHeaderHasFab, true);
    assert.deepEqual(menuActions, [tag]);
    assert.deepEqual(sourceActions, [back, receipt]);
    window.matchMedia = () => ({ matches: false });
    component.dhHeaderMedia.matches = false;
    component.dhSyncHeaderActions();
    assert.deepEqual(sourceActions.slice(-3), [back, receipt, tag]);
});

test('a clipped settings switch moves the heading into the full-width strip', () => {
    const { component, title, strip } = rig({ switchClipped: true });
    component.dhSyncHeaderTitle();
    assert.equal(title.parentElement, strip);
});
