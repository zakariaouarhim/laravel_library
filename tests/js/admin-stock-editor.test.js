/**
 * The admin inline stock editor (public/js/admin-stock-editor.js), shared by
 * the dashboard's low-stock panel and the stock-requests page. It was moved
 * out of an inline script in dashboard.blade.php when the second page needed
 * it; these checks pin the behaviour both pages rely on.
 *
 * Loads the real script unmodified; only fetch is stubbed.
 */
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');
const { suite, settle } = require('./helpers/assert');

const SCRIPT = fs.readFileSync(path.join(__dirname, '..', '..', 'public', 'js', 'admin-stock-editor.js'), 'utf8');

/** A panel with one editable row (id 7); fetch answers with `reply`. */
function page(opts) {
    opts = opts || {};
    const dom = new JSDOM(
        '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta name="csrf-token" content="tok"></head><body>'
        + '<div id="panel" data-stock-url="' + (opts.base || 'https://alfokara.com/admin/products') + '">'
        + '<table><tbody><tr data-id="7"><td>'
        + '<div class="stock-editor">'
        + '<button type="button" class="stock-step" data-step="-1">-</button>'
        + '<input type="number" class="stock-input" value="' + (opts.value === undefined ? '0' : opts.value) + '">'
        + '<button type="button" class="stock-step" data-step="1">+</button>'
        + '<button type="button" class="stock-save">ok</button>'
        + '</div></td></tr></tbody></table></div></body></html>',
        { url: 'https://alfokara.com/admin/stock-requests', runScripts: 'outside-only' });
    const win = dom.window;
    const calls = [];
    const saved = [];
    const p = { win, calls, saved, reply: opts.reply };

    win.fetch = function (url, options) {
        calls.push({ url: String(url), options: options });
        if (p.reply instanceof Error) { return win.Promise.reject(p.reply); }
        return win.Promise.resolve({ json: function () { return win.Promise.resolve(p.reply); } });
    };
    win.eval(SCRIPT);

    const doc = win.document;
    p.panel = doc.getElementById('panel');
    p.input = doc.querySelector('.stock-input');
    p.editor = doc.querySelector('.stock-editor');
    p.save = doc.querySelector('.stock-save');
    p.minus = doc.querySelector('[data-step="-1"]');
    p.plus = doc.querySelector('[data-step="1"]');
    p.toasts = () => Array.from(doc.querySelectorAll('#dashToast .dash-toast'));
    p.lastToast = () => { const t = p.toasts(); return t.length ? t[t.length - 1] : null; };

    win.initStockEditor(p.panel, { onSaved: (row, data) => saved.push({ row, data }) });
    return p;
}

module.exports = async function run() {
    const { check, results } = suite('admin stock editor');

    // --- steppers: never below 0, mark the editor dirty, no request ---
    {
        const p = page({ value: '0' });
        p.minus.click();
        check(p.input.value === '0', 'minus at 0 stays 0', p.input.value);
        p.plus.click(); p.plus.click();
        check(p.input.value === '2', 'plus twice from 0 gives 2', p.input.value);
        check(p.editor.classList.contains('dirty'), 'stepping marks the editor dirty');
        check(p.calls.length === 0, 'steppers send nothing', p.calls.length);
    }

    // --- save: PATCH {quantity} to <base>/<id>/stock, then onSaved(row, data) ---
    {
        const p = page({ value: '0', reply: { success: true, message: 'تم تحديث الكمية بنجاح.', quantity: 3, waiting: 0 } });
        p.plus.click(); p.plus.click(); p.plus.click();
        p.save.click();
        check(p.save.disabled, 'save button disabled while saving');
        await settle();
        const c = p.calls[0] || { options: {} };
        check(c.url === 'https://alfokara.com/admin/products/7/stock', 'url is <base>/<id>/stock', c.url);
        check(c.options.method === 'PATCH', 'method is PATCH', c.options.method);
        check(c.options.body === '{"quantity":3}', 'body carries the quantity', c.options.body);
        check(c.options.headers && c.options.headers['X-CSRF-TOKEN'] === 'tok', 'sends the meta CSRF token');
        check(p.saved.length === 1 && p.saved[0].row.dataset.id === '7', 'onSaved gets the row');
        check(p.saved.length === 1 && p.saved[0].data.waiting === 0, 'onSaved gets the server reply');
        check(!p.editor.classList.contains('dirty') && !p.save.disabled, 'clean and re-enabled after save');
        const t = p.lastToast();
        check(t && t.classList.contains('dash-toast-ok') && t.textContent === 'تم تحديث الكمية بنجاح.', 'success toast shows the server message', t && t.textContent);
    }

    // --- a trailing slash on data-stock-url does not double up ---
    {
        const p = page({ base: 'https://alfokara.com/admin/products/', value: '4', reply: { success: true, quantity: 4 } });
        p.save.click();
        await settle();
        check(p.calls[0] && p.calls[0].url === 'https://alfokara.com/admin/products/7/stock', 'trailing slash normalised', p.calls[0] && p.calls[0].url);
    }

    // --- refused by the server: error toast, no onSaved, button back ---
    {
        const p = page({ value: '5', reply: { success: false, message: 'لا يمكن' } });
        p.save.click();
        await settle();
        const t = p.lastToast();
        check(p.saved.length === 0, 'success:false does not call onSaved', p.saved.length);
        check(t && t.classList.contains('dash-toast-error') && t.textContent === 'لا يمكن', 'error toast shows the server message', t && t.textContent);
        check(!p.save.disabled, 'button re-enabled after a refusal');
    }

    // --- network failure ---
    {
        const p = page({ value: '5', reply: new Error('offline') });
        p.save.click();
        await settle();
        const t = p.lastToast();
        check(p.saved.length === 0, 'network error does not call onSaved', p.saved.length);
        check(t && t.textContent === 'حدث خطأ في الاتصال', 'network error toast', t && t.textContent);
        check(!p.save.disabled, 'button re-enabled after a network error');
    }

    // --- invalid input: nothing is sent ---
    for (const bad of ['', '-3']) {
        const p = page({ value: bad, reply: { success: true, quantity: 0 } });
        p.save.click();
        await settle();
        check(p.calls.length === 0, 'invalid input "' + bad + '" sends nothing', p.calls.length);
        check(p.lastToast() && p.lastToast().textContent === 'قيمة غير صحيحة', 'invalid input "' + bad + '" is reported');
    }

    // --- fetch is looked up per click: csrf.js loads deferred and wraps it
    //     after this script has run, and its token recovery must still apply ---
    {
        const p = page({ value: '1', reply: { success: true, quantity: 1 } });
        const wrapped = [];
        const inner = p.win.fetch;
        p.win.fetch = function (url, options) { wrapped.push(String(url)); return inner(url, options); };
        p.save.click();
        await settle();
        check(wrapped.length === 1, 'a fetch wrapped after init is the one used', wrapped.length);
    }

    return results;
};
