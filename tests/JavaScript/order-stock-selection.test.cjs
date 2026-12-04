const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('resources/views/pages/admin/order-stock/index.blade.php', 'utf8').split('<script>')[1].split('</script>')[0];
function page(storage, ids, {store = 1, success = false, user = 'admin'} = {}) {
    const element = (value = '') => ({value, checked: false, handlers: {}, children: [], dataset: {},
        addEventListener(name, fn) { (this.handlers[name] ??= []).push(fn); },
        emit(name) { for (const fn of this.handlers[name] ?? []) fn({target: this}); },
        appendChild(child) { this.children.push(child); }, replaceChildren() { this.children = []; }});
    const rows = ids.map(id => {
        const checkbox = element(String(id));
        const input = element('10');
        const cell = element();
        return {checkbox, input, getAttribute: () => '1000', querySelector: s => s === '.row-check' ? checkbox : s === '.row-total' ? cell : input};
    });
    const elements = Object.fromEntries(['check-all', 'grand-total', 'order-stock-idempotency-key', 'order-stock-submit', 'order-stock-selected-count', 'order-stock-hidden-items'].map(id => [id, element()]));
    const form = element();
    const script = source.replace(/\{\{ route\('order-stock.restock'\) \}\}/g, '/order-stock/restock').replace(/@json\(\(string\) auth\(\)->id\(\)\)/g, JSON.stringify(user))
        .replace(/@json\(\$selected\)/g, JSON.stringify(store))
        .replace(/@json\(session\('success'\) !== null\)/g, JSON.stringify(success));
    vm.runInNewContext(script, {
        document: {getElementById: id => elements[id], querySelector: () => form,
            querySelectorAll: s => s === '.order-row' ? rows : s === '.row-check' ? rows.map(r => r.checkbox) : rows.map(r => r.input),
            createElement: () => element()},
        window: {crypto: {randomUUID: () => 'uuid'}, sessionStorage: {
            getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key)}},
    });
    return {rows, elements, form};
}

test('selection and custom PO survive searches and submit includes hidden selected products', () => {
    const storage = new Map();
    let p = page(storage, [1]);
    p.rows[0].checkbox.checked = true;
    p.rows[0].checkbox.emit('change');
    p.rows[0].input.value = '7';
    p.rows[0].input.emit('input');
    p = page(storage, [2]);
    p.rows[0].checkbox.checked = true;
    p.rows[0].checkbox.emit('change');
    p.form.emit('submit');
    assert.deepEqual(p.elements['order-stock-hidden-items'].children.map(e => [e.name, e.value]), [['items[]', '1'], ['po_qty[1]', '7']]);
    p = page(storage, [1, 2]);
    assert.deepEqual(p.rows.map(r => r.checkbox.checked), [true, true]);
    assert.equal(p.rows[0].input.value, '7');
    assert.equal(p.elements['order-stock-selected-count'].textContent, '2');
});

test('select all and deselect only change visible results, including empty searches', () => {
    const storage = new Map();
    let p = page(storage, [1]);
    p.elements['check-all'].checked = true;
    p.elements['check-all'].emit('change');
    page(storage, []);
    p = page(storage, [2]);
    p.elements['check-all'].checked = true;
    p.elements['check-all'].emit('change');
    p.elements['check-all'].checked = false;
    p.elements['check-all'].emit('change');
    p = page(storage, [1, 2]);
    assert.deepEqual(p.rows.map(r => r.checkbox.checked), [true, false]);
    p.rows[0].checkbox.checked = false;
    p.rows[0].checkbox.emit('change');
    assert.equal(page(storage, [1]).rows[0].checkbox.checked, false);
});

test('drafts are isolated by store and user and cleared only after success', () => {
    const storage = new Map();
    let p = page(storage, [1]);
    p.rows[0].checkbox.checked = true;
    p.rows[0].checkbox.emit('change');
    assert.equal(page(storage, [1], {store: 2}).rows[0].checkbox.checked, false);
    assert.equal(page(storage, [1], {user: 'other'}).rows[0].checkbox.checked, false);
    assert.equal(page(storage, [1]).rows[0].checkbox.checked, true);
    assert.equal(page(storage, [1], {success: true}).rows[0].checkbox.checked, false);
});
