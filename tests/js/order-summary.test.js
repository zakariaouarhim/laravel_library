/**
 * The order summary on the cart page (cart.js) and the checkout page
 * (checkout.js), both drawn by public/js/order-summary.js from the summary the
 * server sends with each cart change (CartService::summary).
 *
 * The case that started this: a customer's cart page showed subtotal 295,
 * shipping "free", total 320. cart.js recomputed the total itself with a
 * hardcoded 25 shipping and no free-shipping threshold. Pricing now comes only
 * from the server, so these check that the pages show its numbers as given.
 *
 * Loads the real scripts unmodified; only fetch (and bootstrap's toast) is stubbed.
 */
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');
const { suite, settle } = require('./helpers/assert');

const JS = path.join(__dirname, '..', '..', 'public', 'js');

const FREE = { subtotal: 295, shipping: 0, free_shipping: true, free_shipping_remaining: null, total: 295 };
const PAID = { subtotal: 245, shipping: 35, free_shipping: false, free_shipping_remaining: 25, total: 280 };

const SUMMARY_HTML =
    '<span id="subtotal">345.00 د.م</span>'
    + '<span id="shipping"><span>مجاني</span></span>'
    + '<div id="freeShippingBadge">شحن مجاني!</div>'
    + '<div id="freeShippingHint" hidden>أضف <span id="freeShippingRemaining">0.00</span> د.م</div>'
    + '<span id="discount">-0.00 د.م</span>'
    + '<span id="total">345.00 د.م</span>';

/** A page with the given body and scripts; fetch answers from `replies` by path. */
function page(body, scripts, opts) {
    const dom = new JSDOM('<!DOCTYPE html><html dir="rtl" lang="ar"><body>' + body + '</body></html>',
        { url: 'https://alfokara.com/cart', runScripts: 'outside-only' });
    const win = dom.window;
    const calls = [];
    const replies = {};

    win.fetch = function (url, options) {
        const p = new URL(String(url), 'https://alfokara.com').pathname;
        calls.push({ path: p, body: options && options.body ? JSON.parse(options.body) : undefined });
        const reply = replies[p];
        if (reply instanceof Error) { return win.Promise.reject(reply); }
        return win.Promise.resolve({ json: function () { return win.Promise.resolve(reply); } });
    };
    win.bootstrap = { Toast: function () { this.show = function () {}; } };
    win.routes = { updateCartQuantity: '/cart/update-quantity', removeFromCart: '/remove-from-cart' };
    if (opts && opts.jquery) { win.jQuery = win.$ = require('jquery')(win); }
    if (opts && opts.cartSummary) { win.cartSummary = opts.cartSummary; }

    scripts.forEach(function (f) { win.eval(fs.readFileSync(path.join(JS, f), 'utf8')); });
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));

    const $ = (id) => win.document.getElementById(id);
    return { win, calls, replies, $, text: (id) => $(id).textContent.trim() };
}

function cartPage() {
    return page(
        '<div class="layout-cart">'
        + '<div class="cart-item" id="cartItem7" data-item-id="7" data-price="245">'
        + '<button class="qty-decrease" data-id="7"></button><input class="qty-input" id="qty_7" value="1">'
        + '<button class="qty-increase" data-id="7"></button><span id="itemTotal_7">245.00</span>'
        + '<button class="remove-btn" data-id="7"></button></div>'
        + '<div class="cart-item" id="cartItem8" data-item-id="8" data-price="50">'
        + '<button class="qty-decrease" data-id="8"></button><input class="qty-input" id="qty_8" value="2">'
        + '<button class="qty-increase" data-id="8"></button><span id="itemTotal_8">100.00</span>'
        + '<button class="remove-btn" data-id="8"></button></div>'
        + SUMMARY_HTML + '</div>',
        ['order-summary.js', 'cart.js']
    );
}

function checkoutPage() {
    const item = (id, price, qty) =>
        '<div data-item-id="' + id + '" id="element' + id + '"><div>'
        + '<button type="button" class="quantity-decrease"></button>'
        + '<input class="quantity-input" value="' + qty + '" data-price="' + price + '" readonly>'
        + '<button type="button" class="quantity-increase"></button></div>'
        + '<input type="hidden" class="hidden-quantity" value="' + qty + '">'
        + '<span class="fw-bold text-primary"></span></div>';
    return page(
        '<form id="checkoutForm">' + item(7, 145, 1) + item(8, 50, 1)
        + '<input id="couponCode"><button type="button" id="applyCoupon">تطبيق</button><div id="couponMessage"></div>'
        + SUMMARY_HTML + '<button id="completeOrder"></button></form>'
        + '<div id="cartToast"><div class="toast-body"></div></div>',
        ['order-summary.js', 'checkout.js'],
        // 100 of the 295 is an offer: the page's own items add up to 195 only.
        { jquery: true, cartSummary: FREE }
    );
}

module.exports = async function run() {
    const { check, results } = suite('order summary (cart + checkout)');

    // --- the reported case: 345 -> 295, still above the 270 threshold ---
    {
        const p = cartPage();
        p.replies['/cart/update-quantity'] = { success: true, summary: FREE };
        p.$('cartItem8').querySelector('.qty-decrease').click();
        await settle();
        check(p.text('total') === '295.00 د.م', 'cart: free shipping total is the subtotal', p.text('total'));
        check(p.text('shipping') === 'مجاني', 'cart: shipping still says free', p.text('shipping'));
        check(p.text('subtotal') === '295.00 د.م', 'cart: subtotal from the server', p.text('subtotal'));
        check(!p.$('freeShippingBadge').hidden && p.$('freeShippingHint').hidden, 'cart: badge shown, hint hidden');
        check(JSON.stringify(p.calls[0].body) === '{"id":8,"quantity":1}', 'cart: sends the new quantity', JSON.stringify(p.calls[0].body));
        check(p.text('itemTotal_8') === '50.00', 'cart: line total updated', p.text('itemTotal_8'));
    }

    // --- dropping below the threshold: the real fee (35), not 25 ---
    {
        const p = cartPage();
        p.replies['/remove-from-cart'] = { success: true, cartCount: 1, summary: PAID };
        p.$('cartItem8').querySelector('.remove-btn').click();
        await settle(500);   // cart.js waits 400 ms for the removal animation
        check(p.text('total') === '280.00 د.م', 'cart: below threshold total includes 35', p.text('total'));
        check(p.text('shipping') === '35.00 د.م', 'cart: shipping fee from the server', p.text('shipping'));
        check(p.$('freeShippingBadge').hidden && !p.$('freeShippingHint').hidden, 'cart: hint shown, badge hidden');
        check(p.text('freeShippingRemaining') === '25.00', 'cart: amount missing for free shipping', p.text('freeShippingRemaining'));
    }

    // --- refused or failed changes leave the quantity as the cart has it ---
    {
        const p = cartPage();
        p.replies['/cart/update-quantity'] = { success: false, message: 'الكمية المطلوبة غير متوفرة. المتوفر: 1' };
        p.$('cartItem7').querySelector('.qty-increase').click();
        await settle();
        check(p.$('qty_7').value === '1', 'cart: refused increase reverts the box', p.$('qty_7').value);
        check(p.text('total') === '345.00 د.م', 'cart: refused change leaves the summary', p.text('total'));
    }
    {
        const p = cartPage();
        p.replies['/cart/update-quantity'] = new Error('offline');
        p.$('cartItem8').querySelector('.qty-decrease').click();
        await settle();
        check(p.$('qty_8').value === '2', 'cart: network error reverts the box', p.$('qty_8').value);
    }

    // --- formatting matches Blade's number_format(.., 2) ---
    {
        const p = cartPage();
        p.replies['/cart/update-quantity'] = { success: true, summary: { subtotal: 1295, shipping: 0, free_shipping: true, free_shipping_remaining: null, total: 1295 } };
        p.$('cartItem7').querySelector('.qty-increase').click();
        await settle();
        check(p.text('total') === '1,295.00 د.م', 'thousands separator', p.text('total'));
    }

    // --- checkout: the server's total, offers included, then the coupon ---
    {
        const p = checkoutPage();
        p.replies['/checkout/apply-coupon'] = { success: true, discount: 20, message: 'ok' };
        p.$('couponCode').value = 'BOOK20';
        p.$('applyCoupon').click();
        await settle();
        check(p.calls[0].body.subtotal === 295, 'checkout: coupon checked against 295 (offers in)', JSON.stringify(p.calls[0].body));
        check(p.text('total') === '275.00 د.م', 'checkout: coupon off the server total', p.text('total'));
        check(p.text('discount') === '-20.00 د.م', 'checkout: discount shown', p.text('discount'));

        p.replies['/cart/update-quantity'] = { success: true, summary: PAID };
        p.$('element8').querySelector('.quantity-increase').click();
        await settle();
        check(p.text('total') === '260.00 د.م', 'checkout: new server total, coupon kept', p.text('total'));
        check(p.text('shipping') === '35.00 د.م', 'checkout: fee is not the free 0 from page load', p.text('shipping'));
        check(!p.$('freeShippingHint').hidden, 'checkout: hint shown below threshold');

        p.replies['/checkout/remove-coupon'] = { success: true };
        p.$('applyCoupon').click();   // now the remove button
        await settle();
        check(p.text('total') === '280.00 د.م', 'checkout: coupon removed', p.text('total'));
        check(p.text('discount') === '-0.00 د.م', 'checkout: discount back to 0', p.text('discount'));
    }

    return results;
};
