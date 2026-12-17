<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>سلّة التسوق</title>
    <!-- Stylesheets -->
    <link rel="stylesheet" href="{{ asset('css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('css/headerstyle.css') }}">
    <link rel="stylesheet" href="{{ asset('css/by-category.css') }}?v={{ filemtime(public_path('css/by-category.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/cart.css') }}">
    <link rel="stylesheet" href="{{ asset('css/footer.css') }}">
    <!-- Favicon -->
    <link rel="icon" href="{{ asset('images/logo.svg') }}" type="image/svg+xml">
    <!-- Bootstrap RTL CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts - Tajawal -->
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700&display=swap" rel="stylesheet">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
        <meta name="auth-user" content="true">
    @endauth
</head>
<body>
    @include('header')

    @include('partials.page-hero', [
        'title'       => 'سلّة التسوق',
        'icon'        => 'fas fa-shopping-cart',
        'centered'    => true,
        'breadcrumbs' => [
            ['label' => 'الرئيسية', 'url' => url('/')],
            ['label' => 'سلّة التسوق'],
        ],
    ])

    @php
        $offerGroups = $offerGroups ?? [];
        $offerBookCount = array_sum(array_map(fn($g) => count($g['books']), $offerGroups));
        $cartItemCount = count($cart) + $offerBookCount;
    @endphp
    <div class="layout-cart">
        <div class="container py-4">
            @if($cartItemCount > 0)
                <div class="row g-4">
                    <!-- Cart Items Section -->
                    <div class="col-lg-8">
                        <div class="cart-card">
                            <div class="cart-card-header">
                                <h2><i class="fas fa-shopping-bag me-2"></i> المنتجات</h2>
                                <span class="items-count" id="countcart">{{ $cartItemCount }} منتج</span>
                            </div>
                            <div class="cart-card-body">
                                <div class="cart-items" id="cartItemsList">
                                    @foreach($cart as $id => $item)
                                        <div class="cart-item" id="cartItem{{ $id }}" data-item-id="{{ $id }}" data-price="{{ $item['price'] }}">
                                            <div class="cart-item-image">
                                                <a href="{{ route('moredetail2.page', $item['slug'] ?? $id) }}">
                                                    <img src="{{ asset($item['image']) }}" alt="{{ $item['title'] }}"
                                                        width="100" height="150" loading="lazy"
                                                        onerror="this.src='{{ asset('images/book-placeholder.png') }}'">
                                                </a>
                                            </div>
                                            <div class="cart-item-details">
                                                <h3 class="cart-item-title">
                                                    <a href="{{ route('moredetail2.page', $item['slug'] ?? $id) }}">{{ $item['title'] }}</a>
                                                </h3>
                                                <div class="cart-item-price">
                                                    <span class="unit-price">{{ number_format($item['price'], 2) }} د.م</span>
                                                </div>
                                            </div>
                                            <div class="cart-item-actions">
                                                <div class="quantity-control">
                                                    <button type="button" class="qty-btn qty-decrease" data-id="{{ $id }}">
                                                        <i class="fas fa-minus"></i>
                                                    </button>
                                                    <input type="number" class="qty-input" id="qty_{{ $id }}"
                                                        value="{{ $item['quantity'] }}" min="1" readonly
                                                        data-id="{{ $id }}">
                                                    <button type="button" class="qty-btn qty-increase" data-id="{{ $id }}">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                                <div class="item-total">
                                                    <span id="itemTotal_{{ $id }}">{{ number_format($item['price'] * $item['quantity'], 2) }}</span> د.م
                                                </div>
                                                <button type="button" class="remove-btn" data-id="{{ $id }}" title="حذف المنتج">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach

                                    {{-- Offer groups ("N books for fixed price") --}}
                                    @foreach($offerGroups as $group)
                                        <div class="cart-offer-group" style="border:1px solid #cdddff;background:#f5f9ff;border-radius:12px;padding:1rem;margin-top:1rem;">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <strong><i class="fas fa-tags me-1 text-primary"></i> {{ $group['title'] }}</strong>
                                                <span style="font-weight:700;color:#0d6efd;">
                                                    {{ $group['quantity'] }} كتب بـ {{ number_format($group['fixed_price'], 2) }} د.م
                                                </span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2 mb-2">
                                                @foreach($group['books'] as $b)
                                                    <span style="display:inline-flex;align-items:center;gap:.4rem;background:#fff;border:1px solid #e3e7ee;border-radius:20px;padding:.2rem .6rem;font-size:.82rem;">
                                                        <img src="{{ asset($b['image']) }}" alt="" width="22" height="30" style="object-fit:cover;border-radius:3px;"
                                                             onerror="this.src='{{ asset('images/book-placeholder.png') }}'">
                                                        {{ \Illuminate\Support\Str::limit($b['title'], 30) }}
                                                    </span>
                                                @endforeach
                                            </div>
                                            <button type="button" class="remove-offer-btn btn btn-sm btn-outline-danger" data-uid="{{ $group['uid'] }}">
                                                <i class="fas fa-trash-alt me-1"></i> إزالة العرض
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="cart-card-footer">
                                <a href="{{ route('index.page') }}" class="continue-shopping">
                                    <i class="fas fa-arrow-right me-2"></i> متابعة التسوق
                                </a>
                                <button type="button" class="clear-cart-btn" id="clearCartBtn">
                                    <i class="fas fa-trash me-2"></i> تفريغ السلة
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Order Summary Section -->
                    <div class="col-lg-4">
                        <div class="summary-card">
                            <div class="summary-card-header">
                                <h2><i class="fas fa-receipt me-2"></i> ملخص الطلب</h2>
                            </div>
                            <div class="summary-card-body">
                                <div class="summary-row">
                                    <span>المجموع الفرعي</span>
                                    <span id="subtotal">{{ number_format($subtotal, 2) }} د.م</span>
                                </div>
                                <div class="summary-row">
                                    <span>رسوم الشحن</span>
                                    <span id="shipping">
                                        @if($shipping == 0 && $freeThreshold > 0)
                                            <span style="color: #28a745; font-weight: 600;">مجاني</span>
                                        @else
                                            {{ number_format($shipping, 2) }} د.م
                                        @endif
                                    </span>
                                </div>
                                {{-- Both always present: js/order-summary.js shows the one that applies after a cart change. --}}
                                <div id="freeShippingBadge" class="free-shipping-badge" style="background: linear-gradient(135deg, #d4edda, #c3e6cb); color: #155724; padding: 8px 12px; border-radius: 8px; text-align: center; font-size: 0.85rem; font-weight: 600; margin-top: 4px;" @unless($cartSummary['free_shipping']) hidden @endunless>
                                    <i class="fas fa-truck me-1"></i> شحن مجاني! طلبك تجاوز {{ number_format($freeThreshold, 0) }} د.م
                                </div>
                                <div id="freeShippingHint" class="free-shipping-hint" style="background: #fff3cd; color: #856404; padding: 8px 12px; border-radius: 8px; text-align: center; font-size: 0.82rem; margin-top: 4px;" @if($cartSummary['free_shipping_remaining'] === null) hidden @endif>
                                    <i class="fas fa-info-circle me-1"></i> أضف <span id="freeShippingRemaining">{{ number_format($cartSummary['free_shipping_remaining'] ?? 0, 2) }}</span> د.م للحصول على شحن مجاني
                                </div>
                                <div class="summary-row discount-row">
                                    <span>الخصم</span>
                                    <span id="discount">-{{ number_format($discount, 2) }} د.م</span>
                                </div>
                                <div class="summary-divider"></div>
                                <div class="summary-row total-row">
                                    <span>الإجمالي</span>
                                    <span id="total">{{ number_format($total, 2) }} د.م</span>
                                </div>
                            </div>
                            <div class="summary-card-footer">
                                <a href="{{ route('checkout.page') }}" class="checkout-btn" id="checkoutBtn">
                                    <i class="fas fa-credit-card me-2"></i> إتمام الشراء
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <!-- Empty Cart State -->
                <div class="empty-cart">
                    <div class="empty-cart-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <h3>سلّة التسوق فارغة</h3>
                    <p>لم تقم بإضافة أي منتج إلى سلة التسوق بعد.</p>
                    <a href="{{ route('index.page') }}" class="btn btn-primary mt-3">
                        <i class="fas fa-book me-2"></i> تصفح الكتب
                    </a>
                </div>
            @endif
        </div>
    </div>

    @include('footer')

    <!-- Scripts -->
    <script>
        window.routes = {
            updateCartQuantity: "{{ route('cart.update-quantity') }}",
            removeFromCart: "/remove-from-cart",
            cartPage: "{{ route('cart.page') }}"
        };
    </script>
    <script src="{{ asset('js/header.js') }}?v={{ filemtime(public_path('js/header.js')) }}" defer></script>
    <script src="{{ asset('js/scripts.js') }}" defer></script>
    <script src="{{ asset('js/csrf.js') }}" defer></script>
    <script src="{{ asset('js/order-summary.js') }}?v={{ filemtime(public_path('js/order-summary.js')) }}" defer></script>
    <script src="{{ asset('js/cart.js') }}?v={{ filemtime(public_path('js/cart.js')) }}" defer></script>
    <script>
        // Remove a whole offer group, then reload to recompute totals.
        document.querySelectorAll('.remove-offer-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                // cartPost (js/cart.js) recovers from a stale CSRF token. Safe to
                // call from here even though cart.js is deferred: this only
                // registers a listener, and the call happens on click.
                cartPost("{{ route('cart.offer.remove') }}", { uid: btn.dataset.uid })
                .then(r => r.json())
                .then(d => { if (d.success) window.location.reload(); })
                .catch(() => {});
            });
        });
    </script>
</body>
</html>
