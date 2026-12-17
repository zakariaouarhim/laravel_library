/**
 * JSON POST with CSRF recovery.
 *
 * js/csrf.js refreshes a stale token and retries once on a 419. This file used
 * to read the token ONCE at DOMContentLoaded, so a cart page left open past
 * SESSION_LIFETIME could never recover - every quantity change and removal
 * failed with a generic error until the page was reloaded.
 *
 * Degrades to a plain POST with the page token when csrf.js is absent, so the
 * cart keeps working rather than breaking outright.
 */
function cartPost(url, body) {
    if (window.csrfPostJson) { return window.csrfPostJson(url, body); }

    const meta = document.querySelector('meta[name="csrf-token"]');
    const options = {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': meta ? meta.getAttribute('content') : '',
        },
    };
    if (body !== undefined && body !== null) { options.body = JSON.stringify(body); }
    return fetch(url, options);
}

document.addEventListener('DOMContentLoaded', function () {

    // Quantity increase buttons
    document.querySelectorAll('.qty-increase').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = this.dataset.id;
            var input = document.getElementById('qty_' + id);
            var oldQty = parseInt(input.value);
            var newQty = oldQty + 1;
            input.value = newQty;
            updateQuantityOnServer(id, newQty, oldQty);
        });
    });

    // Quantity decrease buttons
    document.querySelectorAll('.qty-decrease').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = this.dataset.id;
            var input = document.getElementById('qty_' + id);
            var currentQty = parseInt(input.value);
            if (currentQty > 1) {
                var newQty = currentQty - 1;
                input.value = newQty;
                updateQuantityOnServer(id, newQty, currentQty);
            }
        });
    });

    // Remove buttons
    document.querySelectorAll('.remove-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = this.dataset.id;
            removeCartItem(id);
        });
    });

    // Clear cart button
    var clearBtn = document.getElementById('clearCartBtn');
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            clearCart();
        });
    }

    function updateQuantityOnServer(itemId, newQuantity, oldQuantity) {
        var input = document.getElementById('qty_' + itemId);
        cartPost(window.routes.updateCartQuantity, { id: parseInt(itemId), quantity: newQuantity })
        .then(function (response) { return response.json(); })
        .then(function (data) {
            if (data.success) {
                updateItemTotal(itemId);
                updateSummary(data.summary);
            } else {
                // Refused (e.g. not enough stock): the cart still holds the
                // old quantity, so the box must show it too.
                if (input) input.value = oldQuantity;
                showToast(data.message || 'حدث خطأ', 'danger');
            }
        })
        .catch(function () {
            if (input) input.value = oldQuantity;
            showToast('حدث خطأ في الاتصال', 'danger');
        });
    }

    function removeCartItem(itemId) {
        var itemEl = document.getElementById('cartItem' + itemId);
        if (itemEl) {
            itemEl.classList.add('removing');
        }

        cartPost(window.routes.removeFromCart, { id: parseInt(itemId) })
        .then(function (response) { return response.json(); })
        .then(function (data) {
            if (data.success) {
                setTimeout(function () {
                    if (itemEl) itemEl.remove();
                    updateSummary(data.summary);
                    updateCartCount(data.cartCount);

                    // Check if cart is empty
                    var remaining = document.querySelectorAll('.cart-item');
                    if (remaining.length === 0) {
                        location.reload();
                    }

                    // Update items count badge
                    var countEl = document.getElementById('countcart');
                    if (countEl) {
                        countEl.textContent = remaining.length + ' منتج';
                    }
                }, 400);
                showToast('تم حذف المنتج بنجاح', 'success');
            } else {
                if (itemEl) itemEl.classList.remove('removing');
                showToast('حدث خطأ أثناء الحذف', 'danger');
            }
        })
        .catch(function () {
            if (itemEl) itemEl.classList.remove('removing');
            showToast('حدث خطأ في الاتصال', 'danger');
        });
    }

    function clearCart() {
        var items = document.querySelectorAll('.cart-item');
        var ids = [];
        items.forEach(function (item) {
            ids.push(item.dataset.itemId);
            item.classList.add('removing');
        });

        // Remove items one by one
        var chain = Promise.resolve();
        ids.forEach(function (id) {
            chain = chain.then(function () {
                return cartPost(window.routes.removeFromCart, { id: parseInt(id) });
            });
        });

        chain.then(function () {
            setTimeout(function () {
                location.reload();
            }, 500);
        });
    }

    function updateItemTotal(itemId) {
        var itemEl = document.getElementById('cartItem' + itemId);
        if (!itemEl) return;
        var price = parseFloat(itemEl.dataset.price);
        var qty = parseInt(document.getElementById('qty_' + itemId).value);
        var totalEl = document.getElementById('itemTotal_' + itemId);
        if (totalEl) {
            totalEl.textContent = (price * qty).toFixed(2);
        }
    }

    /**
     * Show the summary the server sent back (CartService::summary). This used
     * to recompute it here with a hardcoded 25 shipping, so a 295 cart with
     * free shipping showed a 320 total. Without a summary (a response from
     * before this change), reload: the page then renders it server-side.
     */
    function updateSummary(summary) {
        if (summary && window.renderOrderSummary) {
            window.renderOrderSummary(summary, 0);
        } else {
            location.reload();
        }
    }

    function updateCartCount(count) {
        var badge = document.getElementById('cartCount');
        if (badge) badge.textContent = count;
    }

    function showToast(message, type) {
        // Remove existing toast
        var existing = document.querySelector('.cart-toast');
        if (existing) existing.remove();

        var toast = document.createElement('div');
        toast.className = 'cart-toast ' + type;
        toast.textContent = message;
        document.querySelector('.layout-cart').appendChild(toast);

        setTimeout(function () { toast.classList.add('show'); }, 10);
        setTimeout(function () {
            toast.classList.remove('show');
            setTimeout(function () { toast.remove(); }, 400);
        }, 2500);
    }
});
