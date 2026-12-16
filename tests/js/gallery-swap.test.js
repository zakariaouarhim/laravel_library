/**
 * The product-page thumbnail strip: clicking a thumb swaps the main image.
 *
 * The script under test is inline in resources/views/moredetail2.blade.php
 * (inline on purpose — it beats a sixth file request on the LCP page), so this
 * suite EXTRACTS it from the Blade and runs that exact text. Copying the logic
 * into the test instead would prove nothing about what ships.
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { JSDOM } = require('jsdom');
const { suite } = require('./helpers/assert');

const ROOT = path.join(__dirname, '..', '..');
const BLADE = path.join(ROOT, 'resources', 'views', 'moredetail2.blade.php');

/** The one inline <script> in moredetail2.blade.php that drives the strip. */
function swapScript() {
    const blade = fs.readFileSync(BLADE, 'utf8');
    const blocks = blade.match(/<script>[\s\S]*?<\/script>/g) || [];
    const hit = blocks.find((b) => b.indexOf('v2MainImage') !== -1 && b.indexOf('.v2-thumbs') !== -1);
    if (!hit) { throw new Error('moredetail2.blade.php: thumbnail-swap script not found'); }

    return hit.replace(/^<script>/, '').replace(/<\/script>$/, '');
}

const COVER       = '/images/books/cover.webp';
const COVER_LARGE = '/images/books/large/cover.webp';

/** Mirrors the Blade's rendered strip: cover thumb first, then gallery rows. */
function page(extras) {
    const thumbs = [
        '<button type="button" class="v2-thumb is-active" aria-pressed="true" aria-label="الصورة الرئيسية"'
        + ' data-full="' + COVER + '" data-large="' + COVER_LARGE + '" data-alt="عنوان الكتاب">'
        + '<img src="' + COVER + '" alt="" width="64" height="86"></button>',
    ].concat((extras || []).map(function (n, i) {
        return '<button type="button" class="v2-thumb" aria-pressed="false" aria-label="صورة ' + (i + 2) + '"'
            + ' data-full="/images/books/' + n + '.webp"'
            + ' data-large="/images/books/large/' + n + '.webp"'
            + ' data-alt="بديل ' + n + '">'
            + '<img src="/images/books/thumbs/' + n + '.webp" alt="" width="64" height="86"></button>';
    }));

    const strip = extras && extras.length
        ? '<div class="v2-thumbs" role="group" aria-label="صور المنتج">' + thumbs.join('') + '</div>'
        : '';

    const dom = new JSDOM(
        '<!DOCTYPE html><html dir="rtl" lang="ar"><head>'
        + '<link rel="preload" as="image" fetchpriority="high" href="' + COVER + '" type="image/webp">'
        + '</head><body><div class="v2-image-card">'
        + '<img id="v2MainImage" src="' + COVER + '" srcset="' + COVER + ' 400w, ' + COVER_LARGE + ' 800w"'
        + ' sizes="(max-width: 768px) 90vw, 400px" alt="عنوان الكتاب" width="400" height="560"'
        + ' fetchpriority="high" decoding="async">'
        + '</div>' + strip + '</body></html>',
        { url: 'https://alfokara.com/book', runScripts: 'outside-only' }
    );

    vm.runInContext(swapScript(), dom.getInternalVMContext(), { filename: 'moredetail2-swap.js' });

    const win = dom.window;
    return {
        win: win,
        main: () => win.document.getElementById('v2MainImage'),
        thumbs: () => Array.from(win.document.querySelectorAll('.v2-thumb')),
        preload: () => win.document.querySelector('link[rel="preload"]').getAttribute('href'),
        click: (el) => el.dispatchEvent(new win.MouseEvent('click', { bubbles: true })),
    };
}

module.exports = async function run() {
    const { check, results } = suite('gallery-swap.test.js');

    // --- a page with no extras must not throw -------------------------------
    {
        const p = page([]);
        check(p.thumbs().length === 0, 'no strip rendered without extra images');
        check(p.main().getAttribute('src') === COVER, 'cover untouched');
        check(true, 'script exits cleanly with no strip present');
    }

    // --- clicking a gallery thumb swaps the main image ----------------------
    {
        const p = page(['g1', 'g2']);
        check(p.thumbs().length === 3, 'cover + two gallery thumbs', p.thumbs().length);

        p.click(p.thumbs()[1]);

        check(
            p.main().getAttribute('src') === '/images/books/g1.webp',
            'src swapped to the gallery image',
            p.main().getAttribute('src')
        );
        check(
            p.main().getAttribute('srcset') === '/images/books/g1.webp 400w, /images/books/large/g1.webp 800w',
            'srcset rebuilt with the 400w/800w pair',
            p.main().getAttribute('srcset')
        );
        check(p.main().getAttribute('alt') === 'بديل g1', 'alt text swapped', p.main().getAttribute('alt'));
        check(
            p.main().hasAttribute('fetchpriority') === false,
            'fetchpriority dropped: the preload only covers the cover'
        );
        check(
            p.main().getAttribute('sizes') === '(max-width: 768px) 90vw, 400px',
            'sizes left alone'
        );
        check(p.preload() === COVER, 'the LCP preload still points at the cover', p.preload());
    }

    // --- srcset is set BEFORE src (no throw-away request) -------------------
    {
        const p = page(['g1']);
        const order = [];
        const img = p.main();
        // Record the order the script writes the two attributes in. Setting src
        // first would make the browser fetch the OLD srcset candidate and throw
        // it away.
        const native = p.win.HTMLElement.prototype.setAttribute;
        ['src', 'srcset'].forEach(function (name) {
            Object.defineProperty(img, name, {
                set: function (v) { order.push(name); native.call(img, name, v); },
                get: function () { return img.getAttribute(name); },
                configurable: true,
            });
        });

        p.click(p.thumbs()[1]);
        check(
            order.indexOf('srcset') !== -1 && order.indexOf('srcset') < order.indexOf('src'),
            'srcset is assigned before src',
            order.join(' then ')
        );
    }

    // --- active state tracks the selection, for CSS and screen readers ------
    {
        const p = page(['g1', 'g2']);

        p.click(p.thumbs()[2]);
        const states = p.thumbs().map((t) => (t.classList.contains('is-active') ? '1' : '0')).join('');
        check(states === '001', 'only the clicked thumb is active', states);
        const pressed = p.thumbs().map((t) => t.getAttribute('aria-pressed')).join(',');
        check(pressed === 'false,false,true', 'aria-pressed follows the active thumb', pressed);

        // Back to the cover.
        p.click(p.thumbs()[0]);
        check(
            p.main().getAttribute('src') === COVER,
            'clicking the first thumb restores the cover',
            p.main().getAttribute('src')
        );
        check(
            p.main().getAttribute('srcset') === COVER + ' 400w, ' + COVER_LARGE + ' 800w',
            'cover srcset restored',
            p.main().getAttribute('srcset')
        );
        check(
            p.thumbs().map((t) => (t.classList.contains('is-active') ? '1' : '0')).join('') === '100',
            'cover thumb active again'
        );
    }

    // --- clicking the already-active thumb is a no-op -----------------------
    {
        const p = page(['g1']);
        let writes = 0;
        const img = p.main();
        const native = p.win.HTMLElement.prototype.setAttribute;
        Object.defineProperty(img, 'src', {
            set: function (v) { writes++; native.call(img, 'src', v); },
            get: function () { return img.getAttribute('src'); },
            configurable: true,
        });

        p.click(p.thumbs()[0]);   // already active
        check(writes === 0, 'no re-assignment when the active thumb is clicked', 'writes=' + writes);

        p.click(p.thumbs()[1]);
        check(writes === 1, 'a real change does assign once', 'writes=' + writes);
        p.click(p.thumbs()[1]);
        check(writes === 1, 'and clicking it again does nothing', 'writes=' + writes);
    }

    // --- a click on the inner <img> still selects its thumb -----------------
    {
        const p = page(['g1']);
        p.click(p.thumbs()[1].querySelector('img'));
        check(
            p.main().getAttribute('src') === '/images/books/g1.webp',
            'click on the child image is delegated to the button',
            p.main().getAttribute('src')
        );
    }

    // --- a thumb with no data-large falls back to data-full -----------------
    {
        const p = page(['g1']);
        const t = p.thumbs()[1];
        t.removeAttribute('data-large');
        p.click(t);
        check(
            p.main().getAttribute('srcset') === '/images/books/g1.webp 400w, /images/books/g1.webp 800w',
            'missing data-large falls back to data-full',
            p.main().getAttribute('srcset')
        );
    }

    return results;
};
