// High-level confirm gate (client side): a [data-gate="LOAN-NO"] block keeps its form's submit disabled until the box is ticked and the loan
// number typed. Presentation only: the fields have no name, nothing is posted, and the server's checks for the dialog stay as they were.
export const gateOpen = (checked, typed, number) => !!checked && String(typed).trim().toUpperCase() === String(number).trim().toUpperCase() && String(number).trim() !== '';

if (typeof document !== 'undefined') {
    const state = (g) => gateOpen(g.querySelector('[data-gate-check]').checked, g.querySelector('[data-gate-number]').value, g.dataset.gate);
    const sync = (g) => { const b = g.closest('form')?.querySelector('button[type="submit"]'); if (b) b.disabled = !state(g); };
    const syncAll = () => document.querySelectorAll('[data-gate]').forEach(sync);
    const onEdit = (e) => { const g = e.target.closest?.('[data-gate]'); if (g) sync(g); };
    document.addEventListener('input', onEdit);
    document.addEventListener('change', onEdit);
    document.addEventListener('turbo:load', syncAll);
    // Every time the dialog closes the gate starts over, so a second visit has to be checked again.
    document.addEventListener('close', (e) => {
        e.target.querySelectorAll?.('[data-gate]').forEach((g) => { g.querySelector('[data-gate-check]').checked = false; g.querySelector('[data-gate-number]').value = ''; sync(g); });
    }, true);
    // Enter in the number field cannot get round a disabled button either.
    document.addEventListener('submit', (e) => {
        const g = e.target.querySelector?.('[data-gate]');
        if (g && !state(g)) e.preventDefault();
    }, true);
    syncAll();
}
