@php
    $outOfStock  = ($book->quantity ?? 0) <= 0;
    $inBundle    = $book->isStandard() && $book->relationLoaded('bundles') && $book->bundles->isNotEmpty();
    $bundledOnly = $inBundle && $outOfStock;
    $firstBundle = $inBundle ? $book->bundles->first() : null;
@endphp
<div class="book-item">
    <div class="book-card {{ ($outOfStock && !$bundledOnly) ? 'out-of-stock' : '' }}">
        <div class="quick-actions">
            <button class="action-btn wishlist-btn" title="إضافة للمفضلة" onclick="toggleWishlist({{ $book->id }}, this)" data-book-id="{{ $book->id }}">
                <i class="@if(in_array($book->id, $wishlistBookIds)) fas @else far @endif fa-heart"></i>
            </button>
            @if($bundledOnly)
                <a class="action-btn" href="{{ route('moredetail2.page', $book) }}" title="عرض الباقة">
                    <i class="fas fa-box"></i>
                </a>
            @elseif(!$outOfStock)
                <button class="action-btn" title="إضافة للسلة" onclick="addToCart({{ $book->id }},'{{ addslashes($book->title) }}', {{ $book->price }}, '{{ addslashes($book->image) }}')">
                    <i class="fas fa-shopping-cart"></i>
                </button>
            @endif
        </div>

        <a href="{{ route('moredetail2.page', $book) }}" class="book-image-wrapper">
            {{-- $eager is opt-in and defaults to lazy, because this partial is
                 included from 10+ pages. Only the homepage's first carousel
                 passes it: that cover is the LCP element, and lazy-loading it
                 cost 1,788ms of "Load Delay" in Lighthouse - the browser sat
                 idle before even requesting it. fetchpriority rides along so
                 the request also jumps the queue. --}}
            <img src="{{ asset($book->thumbnail) }}" alt="{{ $book->title }}" width="200" height="280"
                 loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}"
                 {{-- fetchpriority goes to the ONE LCP candidate, not to every
                      eager image: it reorders the request queue ahead of the
                      render-blocking CSS, so handing it to two images costs
                      first paint to buy nothing. --}}
                 @if($priorityHint ?? false) fetchpriority="high" @endif
                 decoding="async"
                 srcset="{{ asset($book->thumbnail) }} 150w, {{ asset($book->image ?? 'images/book-placeholder.png') }} 400w"
                 {{-- Mirrors --card-width in carouselstyle.css (250/220/200/160/145/130px);
                      the old flat "200px" lied at every breakpoint but one. --}}
                 sizes="(max-width: 400px) 130px, (max-width: 600px) 145px, (max-width: 768px) 160px, (max-width: 992px) 200px, (max-width: 1200px) 220px, 250px"
                 onerror="this.onerror=null;this.src='{{ asset('images/book-placeholder.png') }}'">
        </a>

        @include('partials._book-card-badges')

        <h6><a href="{{ route('moredetail2.page', $book) }}">{{ $book->title }}</a></h6>

        {{-- Empty for an item without an author (an accessory), rather than
             the author_name placeholder "Unknown Author"; the line keeps its
             min-height, so a row of cards stays aligned. --}}
        <p class="book-author">
            @if($book->primaryAuthor || ($book->relationLoaded('authors') && $book->authors->isNotEmpty()))
                <i class="fas fa-user-edit me-1"></i>
            @endif
            @if($book->primaryAuthor)
                <a href="{{ route('author.show', $book->primaryAuthor) }}">{{ $book->primaryAuthor->name }}</a>
                @if($book->primaryAuthor->nationality)
                    <small class="text-muted">({{ $book->primaryAuthor->nationality }})</small>
                @endif
            @elseif($book->relationLoaded('authors') && $book->authors->where('pivot.author_type', 'primary')->first())
                @php $pivotAuthor = $book->authors->where('pivot.author_type', 'primary')->first(); @endphp
                <a href="{{ route('author.show', $pivotAuthor) }}">{{ $pivotAuthor->name }}</a>
            @elseif($book->relationLoaded('authors') && $book->authors->isNotEmpty())
                <a href="{{ route('author.show', $book->authors->first()->id) }}">{{ $book->authors->first()->name }}</a>
                @if($book->authors->count() > 1)
                    <small class="text-muted">+{{ $book->authors->count() - 1 }} مؤلف آخر</small>
                @endif
            @endif
        </p>

        @if($book->relationLoaded('series') && $book->series)
            <p class="book-series"><i class="fas fa-layer-group"></i> {{ $book->series->name }}@if($book->volume_number) — الجزء {{ $book->volume_number }}@endif</p>
        @endif

        @include('partials._book-card-rating')

        <div class="price-section">
            @if($bundledOnly && $firstBundle)
                <span class="price">
                    {{ number_format((float) $firstBundle->price, 2) }} <span class="currency">د.م</span>
                    <small class="bundle-price-label">السلسلة كاملة</small>
                </span>
                <a class="add-btn" href="{{ route('moredetail2.page', $book) }}" title="عرض الباقة">
                    <i class="fas fa-box"></i>
                </a>
            @else
                <span class="price">{{ $book->price }} <span class="currency">د.م</span></span>
                @if(($book->discount ?? 0) > 0)
                    <span class="original-price">{{ round($book->price / (1 - $book->discount / 100)) }} <span class="currency">د.م</span></span>
                @endif
                @if($outOfStock)
                    <button class="notify-btn" onclick="notifyStock({{ $book->id }}, this)">
                        <i class="fas fa-bell"></i> أبلغني عند التوفر
                    </button>
                @else
                    {{-- Icon-only: without aria-label a screen reader announces
                         nothing at all. 143 of Lighthouse's 146 button-name
                         failures were this one button. --}}
                    <button class="add-btn" aria-label="إضافة {{ $book->title }} إلى السلة"
                            onclick="addToCart({{ $book->id }},'{{ addslashes($book->title) }}', {{ $book->price }}, '{{ addslashes($book->image) }}')">
                        <i class="fas fa-shopping-cart"></i>
                    </button>
                @endif
            @endif
        </div>
    </div>
</div>
