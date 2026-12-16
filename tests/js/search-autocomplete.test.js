/**
 * The header search dropdown (public/js/header.js): debounce, stale-request
 * abort, the client cache, and above all that nothing from the server, the
 * search box or localStorage is ever parsed as HTML.
 *
 * Loads the real header.js unmodified; only fetch is stubbed.
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { JSDOM } = require('jsdom');
const { suite, settle } = require('./helpers/assert');

const SCRIPT = path.join(__dirname, '..', '..', 'public', 'js', 'header.js');

/** A page with the header search box, header.js loaded, fetch stubbed. */
function page() {
    const dom = new JSDOM(
        '<!DOCTYPE html><html dir="rtl" lang="ar"><body>'
        + '<form action="/search-results" method="GET">'
        + '<input type="search" name="query" id="searchInputHeader">'
        + '<div id="searchResultsHeader"></div>'
        + '</form></body></html>',
        { url: 'https://alfokara.com/', runScripts: 'outside-only' }
    );
    const win = dom.window;

    // Each call is held open until the test resolves it, like a slow network.
    const calls = [];
    win.fetch = function (url, opts) {
        return new win.Promise(function (resolve, reject) {
            const call = { url: String(url), signal: opts && opts.signal, resolve: null };
            call.respond = function (body) {
                resolve({ json: function () { return win.Promise.resolve(body); } });
            };
            if (call.signal) {
                call.signal.addEventListener('abort', function () {
                    const e = new win.Error('aborted'); e.name = 'AbortError'; reject(e);
                });
            }
            calls.push(call);
        });
    };

    vm.runInContext(fs.readFileSync(SCRIPT, 'utf8'), dom.getInternalVMContext(), { filename: 'header.js' });

    const box = () => win.document.getElementById('searchResultsHeader');
    return {
        win: win,
        calls: calls,
        box: box,
        type: (q) => win.searchBooksAutocomplete(q, 'searchResultsHeader'),
        query: (url) => decodeURIComponent(url.split('query=')[1] || ''),
    };
}

const EVIL = '<img src=x onerror="window.__pwned=1"> "quoted"';

module.exports = async function run() {
    const { check, results } = suite('search-autocomplete.test.js');

    // --- debounce: typing fast sends one request, for the last value ---------
    {
        const p = page();
        p.type('ال'); p.type('الق'); p.type('القر');
        await settle(120);
        check(p.calls.length === 0, 'no request while still typing (<200ms)', p.calls.length);
        await settle(150);
        check(p.calls.length === 1, 'one request after the pause', p.calls.length);
        check(p.query(p.calls[0].url) === 'القر', 'request is for the last value', p.query(p.calls[0].url));
        check(p.box().textContent.indexOf('جاري البحث') !== -1, 'spinner shows while the fetch runs');
    }

    // --- a newer query aborts the older one; the late answer can't win -------
    {
        const p = page();
        p.type('first'); await settle(250);
        p.type('second'); await settle(250);
        check(p.calls.length === 2, 'two requests for two pauses', p.calls.length);
        check(p.calls[0].signal && p.calls[0].signal.aborted, 'older request aborted');

        p.calls[1].respond({ success: true, books: [{ id: 2, url: '/كتاب/second', title: 'second book', image: 'images/books/thumbs/b.webp' }] });
        await settle(10);
        p.calls[0].respond({ success: true, books: [{ id: 1, title: 'first book' }] });
        await settle(10);
        check(p.box().textContent.indexOf('second book') !== -1, 'newest answer rendered');
        check(p.box().textContent.indexOf('first book') === -1, 'stale answer ignored');

        // Retyping a query already answered is served from the cache.
        p.type('second');
        check(p.calls.length === 2, 'repeat query served from cache, no request', p.calls.length);
        check(p.box().textContent.indexOf('second book') !== -1, 'cached results rendered');
    }

    // --- rendering: slug link, thumbnail, highlight, and no HTML injection ---
    {
        const p = page();
        p.type('quoted'); await settle(250);
        p.calls[0].respond({ success: true, books: [
            { id: 7, url: '/%D9%83%D8%AA%D8%A7%D8%A8/slug-7', title: EVIL, image: 'images/books/thumbs/x.webp',
              price: '40.00', author_name: '<b>author</b>', publishing_house_name: 'A & B' },
            { id: 8, title: 'no url sent', image: null },
        ] });
        await settle(10);

        const doc = p.win.document;
        const links = Array.from(p.box().querySelectorAll('a.search-result-item'));
        const imgs = Array.from(p.box().querySelectorAll('a.search-result-item img'));

        check(links.length === 2, 'one link per book', links.length);
        check(links[0].getAttribute('href') === '/%D9%83%D8%AA%D8%A7%D8%A8/slug-7', 'links straight to the slug page', links[0].getAttribute('href'));
        check(links[1].getAttribute('href') === '/moredetail-v2/8', 'falls back to the id path without url', links[1].getAttribute('href'));
        check(imgs[0].getAttribute('src') === '/images/books/thumbs/x.webp', 'uses the thumbnail the server sent', imgs[0].getAttribute('src'));
        check(imgs[0].getAttribute('loading') === 'lazy', 'thumbnails load lazily');

        check(p.box().querySelectorAll('img').length === 2, 'no <img> injected from the title', p.box().querySelectorAll('img').length);
        check(!doc.querySelector('[onerror]'), 'no onerror attribute anywhere');
        check(p.win.__pwned === undefined, 'injected handler never ran');
        check(imgs[0].getAttribute('alt') === EVIL, 'alt holds the raw title, quotes intact', imgs[0].getAttribute('alt'));
        check(!p.box().querySelector('b'), 'author name not parsed as HTML');
        check(p.box().querySelector('.search-result-author').textContent.indexOf('<b>author</b>') !== -1, 'author shown as text');
        check(p.box().querySelector('.search-result-publisher').textContent.indexOf('A & B') !== -1, '"&" survives escaping');

        const mark = p.box().querySelector('.search-result-title mark');
        check(mark && mark.textContent === 'quoted', 'match highlighted with <mark>', mark && mark.textContent);
        check(p.box().querySelector('.search-result-title').textContent === EVIL, 'title text unchanged by highlighting');
    }

    // --- highlight can't land inside an escape sequence -----------------------
    {
        const p = page();
        p.type('amp'); await settle(250);
        p.calls[0].respond({ success: true, books: [{ id: 1, title: 'A & B', image: 'x.webp' }] });
        await settle(10);
        const title = p.box().querySelector('.search-result-title');
        check(title.textContent === 'A & B', 'query "amp" leaves "&" intact', title.textContent);
        check(!title.querySelector('mark'), 'nothing to highlight in "A & B" for "amp"');
    }

    // --- the no-results message shows the query as text -----------------------
    {
        const p = page();
        p.type('<i>zz</i>'); await settle(250);
        p.calls[0].respond({ success: true, books: [] });
        await settle(10);
        check(!p.box().querySelector('i:not(.fas)'), 'query not parsed as HTML in the no-results message');
        check(p.box().textContent.indexOf('<i>zz</i>') !== -1, 'query shown literally');
    }

    // --- recent searches from localStorage are text, too ---------------------
    {
        const p = page();
        p.win.localStorage.setItem('recentSearches', JSON.stringify(['<img src=x onerror="window.__pwned=2">']));
        p.win.showRecentSearches('searchResultsHeader');
        check(!p.box().querySelector('img'), 'recent search not parsed as HTML');
        check(p.win.__pwned === undefined, 'recent search handler never ran');
        check(p.box().querySelector('.search-recent-item span').textContent.indexOf('<img') === 0, 'recent search shown literally');
    }

    return results;
};
