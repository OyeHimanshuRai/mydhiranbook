import test from 'node:test';
import assert from 'node:assert/strict';
import { restore } from '../../resources/js/ux/autosave.js';

test('restoring a large loan draft retains its final pledged items', async () => {
    const form = {elements: [], querySelector: () => ({click: addRow})};
    function addRow() {
        form.elements.push({tagName:'INPUT', type:'text', name:`items[${form.elements.length}][description]`, value:'',
            getAttribute: () => '', closest: () => null, dispatchEvent: () => {}});
    }
    addRow();
    const fields = Array.from({length:30}, (_, index) => ({n:`items[${index}][description]`, v:`Piece ${index+1}`}));
    await restore(form, fields);
    assert.equal(form.elements.length, 30);
    assert.equal(form.elements[29].value, 'Piece 30');
});
