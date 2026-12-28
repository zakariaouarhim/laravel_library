/**
 * Inline stock editor for admin tables: the ± steppers, the quantity input and
 * the save button that PATCHes AdminBookController@updateStock. Used by the
 * dashboard's low-stock panel and the stock-requests page; each page decides
 * what to do with a row once it is saved (onSaved).
 *
 * Markup: a panel with data-stock-url="<base>/admin/products", rows with
 * data-id, and inside each row
 *   <div class="stock-editor">
 *     <button class="stock-step" data-step="-1">  <input class="stock-input">
 *     <button class="stock-step" data-step="1">   <button class="stock-save">
 *   </div>
 *
 *   initStockEditor(panel, { onSaved: function (row, data) { ... } });
 *
 * fetch is looked up on each click, not captured here, so csrf.js (deferred)
 * has wrapped it by then and a stale CSRF token is recovered.
 */
(function (window) {
    'use strict';

    var document = window.document;

    function adminToast(msg, ok) {
        if (ok === undefined) { ok = true; }
        var box = document.getElementById('dashToast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'dashToast';
            document.body.appendChild(box);
        }
        var el = document.createElement('div');
        el.className = 'dash-toast ' + (ok ? 'dash-toast-ok' : 'dash-toast-error');
        el.setAttribute('role', 'status');
        el.textContent = msg;
        box.appendChild(el);
        setTimeout(function () { el.remove(); }, 3200);
    }

    function initStockEditor(panel, options) {
        if (!panel) { return; }
        var onSaved = (options && options.onSaved) || function () {};
        var meta = document.querySelector('meta[name="csrf-token"]');
        var csrf = meta ? meta.getAttribute('content') : '';
        var base = String(panel.dataset.stockUrl || '').replace(/\/+$/, '');

        panel.addEventListener('click', function (e) {
            var editor = e.target.closest('.stock-editor');
            if (!editor) { return; }
            var input = editor.querySelector('.stock-input');

            // +/- steppers
            var step = e.target.closest('.stock-step');
            if (step) {
                var next = Math.max(0, (parseInt(input.value, 10) || 0) + parseInt(step.dataset.step, 10));
                input.value = next;
                editor.classList.add('dirty');
                return;
            }

            // Save
            var saveBtn = e.target.closest('.stock-save');
            if (!saveBtn) { return; }

            var row = editor.closest('[data-id]');
            var qty = parseInt(input.value, 10);
            if (!row || isNaN(qty) || qty < 0) { adminToast('قيمة غير صحيحة', false); return; }

            saveBtn.disabled = true;
            window.fetch(base + '/' + row.dataset.id + '/stock', {
                method: 'PATCH',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ quantity: qty })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                saveBtn.disabled = false;
                if (!data || !data.success) { adminToast((data && data.message) || 'حدث خطأ', false); return; }
                editor.classList.remove('dirty');
                input.value = data.quantity;
                adminToast(data.message || 'تم الحفظ');
                onSaved(row, data);
            })
            .catch(function () { saveBtn.disabled = false; adminToast('حدث خطأ في الاتصال', false); });
        });

        // Mark the editor dirty when typing
        panel.addEventListener('input', function (e) {
            if (e.target.classList.contains('stock-input')) {
                e.target.closest('.stock-editor').classList.add('dirty');
            }
        });
    }

    /** Fade a table row out, then remove it and call done(). */
    function fadeOutRow(row, done) {
        row.style.transition = 'opacity .4s';
        row.style.opacity = '0';
        setTimeout(function () { row.remove(); if (done) { done(); } }, 420);
    }

    window.initStockEditor = initStockEditor;
    window.adminToast = adminToast;
    window.fadeOutRow = fadeOutRow;
})(window);
