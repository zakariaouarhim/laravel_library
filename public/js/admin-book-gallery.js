/**
 * Shared behaviour for the product gallery panel (the ADDITIONAL images beyond
 * the primary `books.image` cover). Used by three admin screens — products,
 * accessories and bundles — against one set of endpoints, because all three
 * product kinds are rows in `books`.
 *
 * Usage per screen:
 *   1. @include('Dashbord_Admin.partials.gallery-panel') inside the edit modal
 *   2. <script src="{{ asset('js/admin-book-gallery.js') }}" defer></script>
 *   3. window.bookGallery.load(id) when that modal opens, before .show()
 *
 * It self-initialises on DOMContentLoaded and exposes window.bookGallery, so
 * the per-screen hooks (which run at click time, long afterwards) do not depend
 * on this file's script order.
 *
 * All writes go through window.csrfFetch / window.csrfPostJson (public/js/csrf.js)
 * so a 419 refreshes the token and replays once, instead of losing the upload.
 */
(function () {
    'use strict';

    var input, list, counter, spinner, msg, base;
    var productId = null;
    var images = [];
    var max = 8;
    var seq = 0;

    function setMsg(text, isError) {
        if (!msg) { return; }
        msg.textContent = text || '';
        msg.className = 'd-block mt-1 ' + (isError ? 'text-danger' : 'text-muted');
    }

    function render() {
        list.innerHTML = '';

        if (!images.length) {
            var empty = document.createElement('span');
            empty.className = 'bg-empty';
            empty.textContent = productId ? 'لا صور إضافية بعد.' : '';
            list.appendChild(empty);
        }

        images.forEach(function (image, index) {
            var cell = document.createElement('div');
            cell.className = 'bg-thumb';
            cell.dataset.id = image.id;

            var img = document.createElement('img');
            img.src = image.thumb_url;
            img.alt = '';
            img.loading = 'lazy';
            cell.appendChild(img);

            var del = document.createElement('button');
            del.type = 'button';
            del.className = 'bg-del';
            del.dataset.bgDel = '';
            del.setAttribute('aria-label', 'حذف الصورة');
            del.innerHTML = '&times;';
            cell.appendChild(del);

            // Arrows read by MEANING, not by glyph direction: in RTL the start
            // of the strip is on the right, so "earlier" is the right-pointing
            // arrow. Labels carry the meaning for screen readers.
            var move = document.createElement('div');
            move.className = 'bg-move';
            move.appendChild(arrow('bgEarlier', '&#8594;', 'تقديم', index === 0));
            move.appendChild(arrow('bgLater', '&#8592;', 'تأخير', index === images.length - 1));
            cell.appendChild(move);

            list.appendChild(cell);
        });

        counter.textContent = images.length + ' / ' + max;
        input.disabled = !productId || images.length >= max;
    }

    function arrow(dataKey, glyph, label, disabled) {
        var button = document.createElement('button');
        button.type = 'button';
        button.dataset[dataKey] = '';
        button.innerHTML = glyph;
        button.setAttribute('aria-label', label);
        button.disabled = !!disabled;
        return button;
    }

    /** Apply a server payload. Every endpoint returns the full ordered list. */
    function apply(data) {
        if (data && Array.isArray(data.images)) { images = data.images; }
        if (data && data.max) { max = data.max; }
        render();
    }

    function busy(on) {
        spinner.classList.toggle('d-none', !on);
    }

    /**
     * Point the panel at a product (or null to blank it).
     *
     * The `seq` guard matters: reopening the modal for product B while A's list
     * is still in flight would otherwise paint A's images under B's id.
     */
    function load(id) {
        productId = id || null;
        var mine = ++seq;

        images = [];
        render();
        setMsg('');

        if (!productId) { return; }

        fetch(base + '/' + productId, { headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.json(); })
            .then(function (data) { if (mine === seq) { apply(data); } })
            .catch(function () { if (mine === seq) { setMsg('تعذّر تحميل صور المعرض', true); } });
    }

    /**
     * One file per request, sequentially. That avoids the post_max_size /
     * max_file_uploads cliff entirely, isolates a failure to its own file,
     * re-checks the per-product cap server-side on every call, and still
     * renders whatever already succeeded.
     */
    function upload(files) {
        busy(true);
        var startedWith = productId;

        var step = function (i) {
            if (i >= files.length || productId !== startedWith) {
                input.value = '';
                busy(false);
                return;
            }

            var body = new FormData();
            // No Content-Type header: the browser must set the multipart boundary.
            body.append('images[]', files[i]);

            window.csrfFetch(base + '/' + startedWith, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: body
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    return { ok: res.ok, data: data };
                });
            }).then(function (result) {
                apply(result.data);

                if (!result.ok || !result.data.success) {
                    setMsg(result.data.message || ('فشل رفع ' + files[i].name), true);
                    input.value = '';
                    busy(false);
                    return;
                }

                setMsg('تم رفع ' + (i + 1) + ' من ' + files.length);
                step(i + 1);
            }).catch(function () {
                setMsg('فشل الاتصال بالخادم', true);
                input.value = '';
                busy(false);
            });
        };

        step(0);
    }

    function remove(id) {
        if (!window.confirm('حذف هذه الصورة نهائياً؟')) { return; }

        busy(true);
        window.csrfFetch(base + '/' + productId + '/' + id, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json' }
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                return { ok: res.ok, data: data };
            });
        }).then(function (result) {
            apply(result.data);
            if (!result.ok || !result.data.success) { setMsg(result.data.message || 'تعذّر حذف الصورة', true); }
            busy(false);
        }).catch(function () {
            setMsg('تعذّر حذف الصورة', true);
            busy(false);
        });
    }

    /**
     * Optimistic: repaint first, then apply the server's echoed list, so a
     * rejected reorder self-corrects without a reload.
     */
    function move(id, delta) {
        var from = -1;
        for (var i = 0; i < images.length; i++) {
            if (String(images[i].id) === String(id)) { from = i; break; }
        }

        var to = from + delta;
        if (from < 0 || to < 0 || to >= images.length) { return; }

        var next = images.slice();
        next.splice(to, 0, next.splice(from, 1)[0]);
        images = next;
        render();

        window.csrfPostJson(base + '/' + productId + '/reorder', {
            order: images.map(function (image) { return image.id; })
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                return { ok: res.ok, data: data };
            });
        }).then(function (result) {
            apply(result.data);
            if (!result.ok || !result.data.success) { setMsg('تعذّر حفظ الترتيب', true); }
        }).catch(function () {
            setMsg('تعذّر حفظ الترتيب', true);
        });
    }

    function init(element) {
        base    = element.dataset.base;
        input   = element.querySelector('[data-bg-input]');
        list    = element.querySelector('[data-bg-list]');
        counter = element.querySelector('[data-bg-count]');
        spinner = element.querySelector('[data-bg-spinner]');
        msg     = element.querySelector('[data-bg-msg]');

        input.addEventListener('change', function () {
            if (!productId) {
                setMsg('احفظ المنتج أولاً، ثم أضف صور المعرض', true);
                this.value = '';
                return;
            }
            if (this.files && this.files.length) {
                upload(Array.prototype.slice.call(this.files));
            }
        });

        list.addEventListener('click', function (event) {
            var cell = event.target.closest('.bg-thumb');
            if (!cell) { return; }

            if (event.target.closest('[data-bg-del]')) {
                remove(cell.dataset.id);
            } else if (event.target.closest('[data-bg-earlier]')) {
                move(cell.dataset.id, -1);
            } else if (event.target.closest('[data-bg-later]')) {
                move(cell.dataset.id, 1);
            }
        });

        render();
    }

    /**
     * Initialise once, whenever we happen to run.
     *
     * The readyState branch matters: this file is loaded with `defer`, and a
     * deferred script runs BEFORE DOMContentLoaded — but if it is ever
     * evaluated after the event has already fired (injected dynamically, or
     * loaded without defer at the end of the body), waiting for the event
     * would leave the panel permanently dead. The `ready` latch is the other
     * half: it keeps a second DOMContentLoaded, or the file being included
     * twice on one page, from attaching duplicate handlers — which would make
     * every upload, delete and reorder fire twice.
     */
    var ready = false;

    function boot() {
        if (ready) { return; }
        var element = document.querySelector('[data-book-gallery]');
        if (!element) { return; }
        ready = true;
        init(element);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    window.bookGallery = { load: load };
})();
