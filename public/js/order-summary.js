/**
 * Shows the order summary (cart page and checkout page) exactly as the server
 * computed it: CartService::summary(), sent with every cart change. Nothing
 * here does pricing. cart.js and checkout.js used to recompute the totals in
 * the browser and drifted from the server: the cart page added a hardcoded 25
 * shipping even above the free-shipping threshold (295 showed as 320), and
 * checkout left the offers out.
 *
 * The only sum done here is the coupon: the checkout page subtracts the
 * discount it was given by /checkout/apply-coupon. The server checks the
 * coupon again when the order is placed.
 *
 *   window.renderOrderSummary(summary, couponDiscount)
 */
(function () {
    function number(n) {
        return Number(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function money(n) {
        return number(n) + ' د.م';
    }

    function setText(id, text) {
        var el = document.getElementById(id);
        if (el) { el.textContent = text; }
    }

    function show(id, visible) {
        var el = document.getElementById(id);
        if (el) { el.hidden = !visible; }
    }

    window.renderOrderSummary = function (summary, couponDiscount) {
        var discount = Number(couponDiscount) || 0;

        setText('subtotal', money(summary.subtotal));

        var shippingEl = document.getElementById('shipping');
        if (shippingEl) {
            if (summary.free_shipping) {
                var free = document.createElement('span');
                free.style.color = '#28a745';
                free.style.fontWeight = '600';
                free.textContent = 'مجاني';
                shippingEl.textContent = '';
                shippingEl.appendChild(free);
            } else {
                shippingEl.textContent = money(summary.shipping);
            }
        }

        show('freeShippingBadge', summary.free_shipping);
        var remaining = summary.free_shipping_remaining;
        show('freeShippingHint', remaining !== null && remaining !== undefined);
        if (remaining !== null && remaining !== undefined) {
            setText('freeShippingRemaining', number(remaining));
        }

        setText('discount', '-' + money(discount));
        setText('total', money(summary.total - discount));
    };
})();
