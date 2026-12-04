const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const settle = () => new Promise(resolve => setImmediate(resolve));
for (const [kind, table] of [['brand', 'brand'], ['unit', 'type']]) {
    const source = fs.readFileSync(`resources/views/pages/admin/master/manage_${kind}/index.blade.php`, 'utf8');
    const script = source.split('<script>')[1].split('    $(document).ready')[0];
    function setup({confirmed = true, swal = false} = {}) {
        const requests = [], dialogs = [], reloads = [];
        const $ = selector => ({attr: () => 'csrf', DataTable: () => ({ajax: {reload: () => reloads.push(selector)}})});
        $.ajax = options => requests.push(options);
        const window = {confirm: () => confirmed, alert: message => dialogs.push(message)};
        if (swal) window.Swal = {fire: options => {dialogs.push(options); return Promise.resolve({isConfirmed: confirmed});}};
        const context = vm.createContext({window, $, ...(swal ? {Swal: window.Swal} : {})});
        vm.runInContext(script, context);
        return {requests, dialogs, reloads, click: () => vm.runInContext('confirmDelete(7)', context)};
    }
    test(`${kind}: deletion works when SweetAlert is unavailable`, async () => {
        const h = setup(); h.click(); await settle();
        assert.equal(h.requests[0].url, `/master-${kind}/delete/7`);
        assert.equal(h.requests[0].type, 'DELETE');
        assert.equal(h.requests[0].data._token, 'csrf');
        h.requests[0].success({success: true, message: 'Deleted'}); await settle();
        assert.deepEqual(h.reloads, [`#table-${table}`]);
    });
    test(`${kind}: cancelling does not send deletion`, async () => {
        const h = setup({confirmed: false}); h.click(); await settle();
        assert.equal(h.requests.length, 0);
    });
    test(`${kind}: failed deletion is not shown as success and non-JSON errors are handled`, async () => {
        const h = setup({swal: true}); h.click(); await settle();
        h.requests[0].success({success: false, message: 'Failed'}); await settle();
        assert.equal(h.dialogs.at(-1).icon, 'error');
        assert.equal(h.reloads.length, 0);
        h.requests[0].error({status: 500});
        assert.equal(h.dialogs.at(-1).icon, 'error');
    });
}
