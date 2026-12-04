const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('resources/views/pages/admin/inventory/index.blade.php', 'utf8');
const script = source.slice(source.indexOf('    const totalDiffQtyEl'), source.indexOf('    const setButtonBusy'));

function setup() {
    const element = (textContent = '') => ({textContent, value: '', handlers: {},
        addEventListener(type, fn) { this.handlers[type] = fn; },
        click() { this.handlers.click?.({target: this}); },
    });
    const ids = ['total-diff-qty', 'total-minus-unit', 'total-minus-value', 'total-plus-unit', 'total-plus-value', 'total-plus-minus', 'restockZeroBtn', 'balanceBtn'];
    const elements = Object.fromEntries(ids.map(id => [id, element()]));
    const rows = ['12', '1,250', '-5'].map((stock, index) => {
        const cells = Object.fromEntries(['.system-stock', '.physical-qty', '.diff-qty', '.minus-qty', '.minus-value', '.plus-qty', '.plus-value'].map(s => [s, element('0')]));
        cells['.system-stock'].textContent = stock;
        cells['.physical-qty'].value = '9';
        const row = {style: {display: index === 1 ? 'none' : ''},
            querySelector: s => cells[s], getAttribute: () => '1000'};
        cells['.physical-qty'].closest = () => row;
        return row;
    });
    vm.runInNewContext(script, {
        document: {getElementById: id => elements[id]},
        table: {querySelectorAll: selector => selector === 'tbody tr' ? rows : rows.map(r => r.querySelector('.physical-qty'))},
    });
    return {elements, rows, quantities: () => rows.map(r => String(r.querySelector('.physical-qty').value))};
}

test('restock zero fills every row including hidden search results and updates totals', () => {
    const h = setup();
    h.elements.restockZeroBtn.click();
    assert.deepEqual(h.quantities(), ['0', '0', '0']);
    assert.equal(h.elements['total-minus-unit'].textContent, '1.262');
    assert.equal(h.elements['total-plus-unit'].textContent, '5');
    assert.equal(h.elements['total-plus-minus'].textContent, 'Rp -1.257.000');
});

test('balance restores system quantities after zeroing and recalculates differences', () => {
    const h = setup();
    h.elements.restockZeroBtn.click();
    h.elements.balanceBtn.click();
    assert.deepEqual(h.quantities(), ['12', '1250', '-5']);
    assert.equal(h.elements['total-diff-qty'].textContent, '0');
    assert.equal(h.elements['total-plus-minus'].textContent, 'Rp 0');
});

test('manual input still recalculates totals after bulk fill', () => {
    const h = setup();
    h.elements.balanceBtn.click();
    const input = h.rows[0].querySelector('.physical-qty');
    input.value = '15';
    input.handlers.input({target: input});
    assert.equal(h.elements['total-plus-unit'].textContent, '3');
    assert.equal(h.elements['total-plus-minus'].textContent, 'Rp 3.000');
});
