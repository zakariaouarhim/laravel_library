/**
 * public/js/admin-book-gallery.js — the shared product-gallery panel used by the
 * books, accessories and bundles admin edit modals.
 *
 * Runs the REAL file in jsdom on top of the REAL csrf.js, with only the network
 * faked, for the reasons helpers/env.js documents. A local env rather than
 * helpers/env.js because this suite needs a server that answers the
 * /admin/product-images endpoints with their real payload shape.
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { JSDOM } = require('jsdom');
const { suite, settle } = require('./helpers/assert');

const ROOT = path.join(__dirname, '..', '..');
const readJs = (n) => fs.readFileSync(path.join(ROOT, 'public', 'js', n), 'utf8');

/** The panel markup, read from the real Blade partial so the two cannot drift. */
function panelHtml() {
    const blade = fs.readFileSync(
        path.join(ROOT, 'resources', 'views', 'Dashbord_Admin', 'partials', 'gallery-panel.blade.php'),
        'utf8'
    );
    const start = blade.indexOf('<div class="mb-3" data-book-gallery');
    if (start < 0) { throw new Error('gallery-panel.blade.php: panel root not found'); }

    return blade.slice(start)
        // the only Blade expression in the markup
        .replace(/\{\{ url\('admin\/product-images'\) \}\}/g, '/admin/product-images')
        .replace(/@\w+/g, '');
}

function makeEnv() {
    const dom = new JSDOM(
        '<!DOCTYPE html><html dir="rtl"><head><meta name="csrf-token" content="TOK"></head><body>'
        + panelHtml() + '</body></html>',
        { url: 'https://alfokara.com/admin/products', runScripts: 'outside-only' }
    );

    const win = dom.window;
    win.Response = Response;
    win.Headers = Headers;
    win.FormData = FormData;
    win.URLSearchParams = URLSearchParams;
    win.Blob = Blob;
    win.File = File;
    win.AbortController = AbortController;

    // Server state: a product id -> ordered list of images.
    const state = {
        calls: [],
        images: { 7: [], 9: [] },
        max: 8,
        nextId: 100,
        failNext: null,      // force one error response
        holdIndex: null,     // promise-gate a GET, to test the stale-response guard
        held: [],
    };

    const json = (body, status) => new Response(JSON.stringify(body), {
        status: status || 200,
        headers: { 'Content-Type': 'application/json' },
    });

    const payload = (id, extra) => Object.assign({
        success: true,
        max: state.max,
        images: (state.images[id] || []).map((im, i) => ({
            id: im.id,
            url: '/images/books/g' + im.id + '.webp',
            thumb_url: '/images/books/thumbs/g' + im.id + '.webp',
            sort_order: i + 1,
        })),
    }, extra || {});

    win.fetch = function (input, init) {
        const url = String(input && input.url ? input.url : input).replace('https://alfokara.com', '');
        const opts = init || {};
        const method = (opts.method || 'GET').toUpperCase();
        state.calls.push({ url: url, method: method, body: opts.body });

        const m = url.match(/^\/admin\/product-images\/(\d+)(\/reorder|\/(\d+))?$/);
        if (!m) { return Promise.resolve(json({ success: false }, 404)); }

        const id = m[1];

        if (state.failNext) {
            const message = state.failNext;
            state.failNext = null;
            return Promise.resolve(json(Object.assign(payload(id), { success: false, message: message }), 422));
        }

        if (method === 'GET') {
            const res = json(payload(id));
            if (state.holdIndex !== null) {
                // Return a promise this test resolves by hand, to interleave loads.
                let release;
                const gated = new Promise((r) => { release = () => r(res); });
                state.held.push(release);
                return gated;
            }
            return Promise.resolve(res);
        }

        if (method === 'POST' && m[2] === '/reorder') {
            const order = JSON.parse(String(opts.body)).order;
            state.images[id] = order.map((oid) => ({ id: oid }));
            return Promise.resolve(json(payload(id)));
        }

        if (method === 'POST') {
            if ((state.images[id] || []).length >= state.max) {
                return Promise.resolve(json(Object.assign(payload(id), {
                    success: false, message: 'بلغت الحد الأقصى: 8 صور إضافية.',
                }), 422));
            }
            state.images[id].push({ id: state.nextId++ });
            return Promise.resolve(json(payload(id, { added: 1 })));
        }

        if (method === 'DELETE') {
            const victim = Number(m[3]);
            state.images[id] = state.images[id].filter((im) => im.id !== victim);
            return Promise.resolve(json(payload(id)));
        }

        return Promise.resolve(json({ success: false }, 405));
    };

    const context = dom.getInternalVMContext();
    vm.runInContext(readJs('csrf.js'), context, { filename: 'csrf.js' });
    // No manual DOMContentLoaded: jsdom has already fired it by the time the
    // script is evaluated here, and the script boots off readyState. Dispatching
    // another one is how this suite first caught the double-init bug.
    vm.runInContext(readJs('admin-book-gallery.js'), context, { filename: 'admin-book-gallery.js' });

    const q = (sel) => win.document.querySelector(sel);

    return {
        win: win,
        state: state,
        q: q,
        thumbs: () => Array.from(win.document.querySelectorAll('.bg-thumb')),
        counter: () => q('[data-bg-count]').textContent.trim(),
        input: () => q('[data-bg-input]'),
        msg: () => q('[data-bg-msg]').textContent.trim(),
        msgIsError: () => q('[data-bg-msg]').className.indexOf('text-danger') !== -1,
        file: (name) => new File([new Uint8Array([1, 2, 3])], name || 'a.jpg', { type: 'image/jpeg' }),
        setFiles: function (files) {
            // jsdom input.files is read-only; define it, as a real picker would.
            Object.defineProperty(this.input(), 'files', { value: files, writable: true, configurable: true });
            this.input().dispatchEvent(new win.Event('change', { bubbles: true }));
        },
        click: (el) => el.dispatchEvent(new win.MouseEvent('click', { bubbles: true })),
    };
}

module.exports = async function run() {
    const { check, results } = suite('book-gallery.test.js');

    /**
     * jsdom fires DOMContentLoaded on a later tick, and the panel boots from it
     * (readyState is still 'loading' when the script is evaluated here), so wait
     * one tick before asserting anything about the rendered panel.
     */
    const env = async () => { const e = makeEnv(); await settle(5); return e; };

    // --- the partial and the JS agree on the hooks the other needs ----------
    {
        const html = panelHtml();
        check(html.indexOf('data-bg-input') !== -1, 'partial exposes data-bg-input');
        check(html.indexOf('data-bg-list') !== -1, 'partial exposes data-bg-list');
        check(html.indexOf('data-bg-count') !== -1, 'partial exposes data-bg-count');

        // The reason this is a test and not a comment: a name attribute here
        // would make FormData(editForm) re-upload every gallery file on each
        // cover save, and name="image" would hijack the cover itself.
        const inputTag = html.slice(html.indexOf('<input'), html.indexOf('>', html.indexOf('<input')) + 1);
        check(inputTag.indexOf('name=') === -1, 'file input has NO name attribute', inputTag.replace(/\s+/g, ' '));
        check(html.indexOf('<form') === -1, 'partial contains no nested <form>');
        check(html.indexOf('type="submit"') === -1, 'partial contains no submit button');
    }

    // --- boots blank, and refuses uploads with no product ------------------
    {
        const e = await env();
        check(typeof e.win.bookGallery === 'object', 'exposes window.bookGallery');
        check(typeof e.win.bookGallery.load === 'function', 'exposes bookGallery.load()');
        check(e.thumbs().length === 0, 'no thumbs before load()');
        check(e.input().disabled === true, 'input disabled with no product');

        e.setFiles([e.file()]);
        await settle();
        check(e.state.calls.length === 0, 'no request fired without a product id');
        check(e.msgIsError(), 'warns the admin to save the product first', e.msg());
    }

    // --- load() renders the server list ------------------------------------
    {
        const e = await env();
        e.state.images[7] = [{ id: 11 }, { id: 12 }];
        e.win.bookGallery.load(7);
        await settle();

        check(e.thumbs().length === 2, 'renders two thumbs', e.thumbs().length);
        check(e.counter() === '2 / 8', 'counter shows 2 / 8', e.counter());
        check(e.input().disabled === false, 'input enabled below the cap');
        check(
            e.q('.bg-thumb img').getAttribute('src') === '/images/books/thumbs/g11.webp',
            'thumb uses the thumbs/ variant',
            e.q('.bg-thumb img').getAttribute('src')
        );
        const first = e.thumbs()[0];
        check(first.querySelector('[data-bg-earlier]').disabled === true, 'first thumb cannot move earlier');
        check(first.querySelector('[data-bg-later]').disabled === false, 'first thumb can move later');
        const last = e.thumbs()[1];
        check(last.querySelector('[data-bg-later]').disabled === true, 'last thumb cannot move later');
        check(
            Array.from(e.win.document.querySelectorAll('.bg-thumb button')).every((b) => b.type === 'button'),
            'every panel button is type=button'
        );
    }

    // --- uploads go one request per file, with the token ---------------------
    {
        const e = await env();
        e.win.bookGallery.load(7);
        await settle();
        const before = e.state.calls.length;

        e.setFiles([e.file('a.jpg'), e.file('b.jpg'), e.file('c.jpg')]);
        await settle(120);

        const posts = e.state.calls.slice(before).filter((c) => c.method === 'POST');
        check(posts.length === 3, 'three files => three POSTs, not one batch', posts.length);
        check(posts.every((c) => c.url === '/admin/product-images/7'), 'every POST hits this product');
        check(posts.every((c) => typeof c.body !== 'string'), 'each POST body is FormData, not JSON');
        check(e.thumbs().length === 3, 'three thumbs after upload', e.thumbs().length);
        check(e.counter() === '3 / 8', 'counter updated', e.counter());
        check(e.input().value === '', 'file input cleared after the batch');
        check(!e.msgIsError(), 'no error reported', e.msg());
    }

    // --- an upload failure stops the batch and is surfaced -------------------
    {
        const e = await env();
        e.win.bookGallery.load(7);
        await settle();
        e.state.failNext = 'تعذّر إنشاء كل نسخ الصورة';

        e.setFiles([e.file('a.jpg'), e.file('b.jpg'), e.file('c.jpg')]);
        await settle(120);

        const posts = e.state.calls.filter((c) => c.method === 'POST');
        check(posts.length === 1, 'stops after the failing file', posts.length);
        check(e.msgIsError(), 'failure shown as an error');
        check(e.msg().indexOf('تعذّر إنشاء') !== -1, 'shows the server message', e.msg());
        check(e.input().value === '', 'input cleared after a failure');
    }

    // --- the cap disables the input -----------------------------------------
    {
        const e = await env();
        e.state.images[7] = [1, 2, 3, 4, 5, 6, 7, 8].map((n) => ({ id: n }));
        e.win.bookGallery.load(7);
        await settle();

        check(e.counter() === '8 / 8', 'counter at the cap', e.counter());
        check(e.input().disabled === true, 'input disabled at the cap');
    }

    // --- delete asks first, then removes ------------------------------------
    {
        const e = await env();
        e.state.images[7] = [{ id: 11 }, { id: 12 }];
        e.win.bookGallery.load(7);
        await settle();

        e.win.confirm = () => false;
        e.click(e.thumbs()[0].querySelector('[data-bg-del]'));
        await settle();
        check(e.state.calls.filter((c) => c.method === 'DELETE').length === 0, 'declining the confirm sends nothing');
        check(e.thumbs().length === 2, 'both thumbs still shown');

        e.win.confirm = () => true;
        e.click(e.thumbs()[0].querySelector('[data-bg-del]'));
        await settle();
        const dels = e.state.calls.filter((c) => c.method === 'DELETE');
        check(dels.length === 1, 'confirming sends one DELETE', dels.length);
        check(dels[0].url === '/admin/product-images/7/11', 'DELETE targets the right image', dels[0].url);
        check(e.thumbs().length === 1, 'thumb removed', e.thumbs().length);
        check(e.counter() === '1 / 8', 'counter updated after delete', e.counter());
    }

    // --- reorder is optimistic and posts the whole order --------------------
    {
        const e = await env();
        e.state.images[7] = [{ id: 11 }, { id: 12 }, { id: 13 }];
        e.win.bookGallery.load(7);
        await settle();

        // "later" on the first thumb: 11 moves one place back.
        e.click(e.thumbs()[0].querySelector('[data-bg-later]'));
        check(
            e.thumbs().map((t) => t.dataset.id).join(',') === '12,11,13',
            'repaints before the server answers (optimistic)',
            e.thumbs().map((t) => t.dataset.id).join(',')
        );

        await settle();
        const posts = e.state.calls.filter((c) => c.url === '/admin/product-images/7/reorder');
        check(posts.length === 1, 'one reorder POST', posts.length);
        check(
            JSON.parse(posts[0].body).order.join(',') === '12,11,13',
            'posts the full new order',
            posts[0].body
        );
        check(
            e.state.images[7].map((i) => i.id).join(',') === '12,11,13',
            'server state matches',
            e.state.images[7].map((i) => i.id).join(',')
        );
        check(
            e.thumbs().map((t) => t.dataset.id).join(',') === '12,11,13',
            'still correct after the server echo'
        );

        // "earlier" on the last thumb brings it to the front over time.
        e.click(e.thumbs()[2].querySelector('[data-bg-earlier]'));
        await settle();
        check(
            e.thumbs().map((t) => t.dataset.id).join(',') === '12,13,11',
            'earlier moves a thumb toward the start',
            e.thumbs().map((t) => t.dataset.id).join(',')
        );
    }

    // --- a rejected reorder self-corrects from the server echo --------------
    {
        const e = await env();
        e.state.images[7] = [{ id: 11 }, { id: 12 }];
        e.win.bookGallery.load(7);
        await settle();

        e.state.failNext = 'ترتيب غير صالح';
        e.click(e.thumbs()[0].querySelector('[data-bg-later]'));
        await settle();

        check(
            e.thumbs().map((t) => t.dataset.id).join(',') === '11,12',
            'reverts to the server order',
            e.thumbs().map((t) => t.dataset.id).join(',')
        );
        check(e.msgIsError(), 'reorder failure reported', e.msg());
    }

    // --- a stale load() cannot paint over a newer one -----------------------
    {
        const e = await env();
        e.state.images[7] = [{ id: 11 }, { id: 12 }, { id: 13 }];
        e.state.images[9] = [{ id: 91 }];
        e.state.holdIndex = 0;

        e.win.bookGallery.load(7);   // held
        e.win.bookGallery.load(9);   // held
        await settle();
        check(e.thumbs().length === 0, 'nothing painted while both are in flight');

        // Answer the SECOND request first, then the stale first one.
        e.state.held[1]();
        await settle();
        check(e.thumbs().length === 1, 'product 9 painted', e.thumbs().length);

        e.state.held[0]();
        await settle();
        check(
            e.thumbs().length === 1 && e.thumbs()[0].dataset.id === '91',
            'the stale product-7 response is discarded',
            e.thumbs().map((t) => t.dataset.id).join(',')
        );
    }

    // --- load(null) blanks the panel ----------------------------------------
    {
        const e = await env();
        e.state.images[7] = [{ id: 11 }];
        e.win.bookGallery.load(7);
        await settle();
        check(e.thumbs().length === 1, 'loaded one thumb');

        e.win.bookGallery.load(null);
        await settle();
        check(e.thumbs().length === 0, 'load(null) clears the strip');
        check(e.input().disabled === true, 'input disabled again');
    }

    return results;
};
