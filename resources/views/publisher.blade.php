@extends('layouts.public')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/book-card.css') }}">
    <link rel="stylesheet" href="{{ asset('css/publisher-pages.css') }}">
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700&display=swap" rel="stylesheet">
@endpush

@push('head')
    <x-seo.json-ld :schema="$schemas['organization']" />
    <x-seo.json-ld :schema="$schemas['breadcrumbs']" />
    @if($schemas['itemList'])
        <x-seo.json-ld :schema="$schemas['itemList']" />
    @endif
@endpush

@section('content')
    <!-- Hero Section -->
    <div class="publisher-hero">
        <div class="container">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('index.page') }}"><i class="fas fa-home"></i> الرئيسية</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('publishers.index') }}">دور النشر</a></li>
                    <li class="breadcrumb-item active">{{ $publisher->name }}</li>
                </ol>
            </nav>
            <div class="hero-profile">
                <div class="hero-logo">
                    @if($publisher->logo)
                        <img src="{{ asset('storage/' . $publisher->logo) }}" alt="{{ $publisher->name }}" width="120" height="120" loading="lazy">
                    @else
                        <div class="logo-placeholder">
                            <i class="fas fa-building"></i>
                        </div>
                    @endif
                </div>
                <div class="hero-info">
                    <h1>{{ $publisher->name }}</h1>
                    <div class="hero-meta">
                        @if($publisher->country)
                            <span><i class="fas fa-map-marker-alt"></i> {{ $publisher->country }}</span>
                        @endif
                        @if($publisher->founded_year)
                            <span><i class="fas fa-calendar-alt"></i> تأسست {{ $publisher->founded_year }}</span>
                        @endif
                        <span><i class="fas fa-book"></i> {{ \App\Support\ArabicCount::books((int) $publisher->books_count) }}</span>
                    </div>
                    @auth
                    @php $isFollowing = \App\Models\Follow::isFollowing(Auth::id(), 'publisher', $publisher->id); @endphp
                    <button class="follow-btn mt-3 {{ $isFollowing ? 'following' : '' }}"
                            id="followPublisherBtn"
                            onclick="toggleFollow('publisher', {{ $publisher->id }}, this)">
                        <i class="fas {{ $isFollowing ? 'fa-building' : 'fa-plus' }}"></i>
                        <span>{{ $isFollowing ? 'متابَع' : 'متابعة' }}</span>
                    </button>
                    @endauth
                </div>
            </div>
        </div>
    </div>

    <!-- Publisher Details -->
    <div class="container">
        <div class="publisher-details-section">
            <div class="details-grid">
                @if($publisher->description)
                    <div class="detail-card bio-card">
                        <div class="detail-card-header">
                            <i class="fas fa-info-circle"></i>
                            <h3>نبذة عن دار النشر</h3>
                        </div>
                        <p class="bio-text">{{ $publisher->description }}</p>
                    </div>
                @endif

                <div class="detail-card info-card">
                    <div class="detail-card-header">
                        <i class="fas fa-address-card"></i>
                        <h3>معلومات</h3>
                    </div>
                    <ul class="info-list">
                        @if($publisher->country)
                            <li>
                                <span class="info-label"><i class="fas fa-flag"></i> الدولة</span>
                                <span class="info-value">{{ $publisher->country }}</span>
                            </li>
                        @endif
                        @if($publisher->founded_year)
                            <li>
                                <span class="info-label"><i class="fas fa-calendar"></i> سنة التأسيس</span>
                                <span class="info-value">{{ $publisher->founded_year }}</span>
                            </li>
                        @endif
                        @if($publisher->years_in_business)
                            <li>
                                <span class="info-label"><i class="fas fa-clock"></i> سنوات النشاط</span>
                                <span class="info-value">{{ $publisher->years_in_business }} سنة</span>
                            </li>
                        @endif
                        @if($publisher->website)
                            <li>
                                <span class="info-label"><i class="fas fa-globe"></i> الموقع</span>
                                <a href="{{ $publisher->website }}" target="_blank" rel="noopener noreferrer" class="info-value info-link">
                                    زيارة الموقع <i class="fas fa-external-link-alt"></i>
                                </a>
                            </li>
                        @endif
                        @if($publisher->email)
                            <li>
                                <span class="info-label"><i class="fas fa-envelope"></i> البريد</span>
                                <span class="info-value">{{ $publisher->email }}</span>
                            </li>
                        @endif
                        @if($publisher->phone)
                            <li>
                                <span class="info-label"><i class="fas fa-phone"></i> الهاتف</span>
                                <span class="info-value">{{ $publisher->phone }}</span>
                            </li>
                        @endif
                        @if($publisher->address)
                            <li>
                                <span class="info-label"><i class="fas fa-map-marker-alt"></i> العنوان</span>
                                <span class="info-value">{{ $publisher->address }}</span>
                            </li>
                        @endif
                        <li>
                            <span class="info-label"><i class="fas fa-book-open"></i> عدد الكتب</span>
                            <span class="info-value">{{ $publisher->books_count }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Books Section -->
    <section class="publisher-books">
        <div class="container">
            @if($books->count() > 0)
                <div class="books-section">
                    <h2 class="section-title">
                        <i class="fas fa-book"></i>
                        كتب دار النشر
                    </h2>
                    <div class="books-grid">
                        @foreach($books as $book)
                            @include('partials.book-card-grid', ['book' => $book])
                        @endforeach
                    </div>
                    @if($books->hasPages())
                        <div class="pagination-wrapper">
                            {{ $books->appends(request()->query())->links() }}
                        </div>
                    @endif
                </div>
            @else
                <div class="empty-state">
                    <i class="fas fa-book-open"></i>
                    <h3>لا توجد كتب متوفرة حالياً</h3>
                    <p>لم نعثر على كتب لدار النشر هذه في المتجر حالياً.</p>
                    <a href="{{ route('index.page') }}" class="btn btn-primary">
                        <i class="fas fa-home me-2"></i>العودة للرئيسية
                    </a>
                </div>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js" defer></script>
    <script src="{{ asset('js/cart.js') }}?v={{ filemtime(public_path('js/cart.js')) }}" defer></script>
    <script src="{{ asset('js/scripts.js') }}" defer></script>
    <script>
    function toggleFollow(type, id, btn) {
        var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        btn.disabled = true;
        fetch('/follow/' + type + '/' + id, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (data.redirect) { window.location.href = data.redirect; return; }
            if (data.success) {
                var icon = btn.querySelector('i');
                var label = btn.querySelector('span');
                if (data.following) {
                    btn.classList.add('following');
                    icon.className = 'fas fa-building';
                    label.textContent = 'متابَع';
                } else {
                    btn.classList.remove('following');
                    icon.className = 'fas fa-plus';
                    label.textContent = 'متابعة';
                }
                if (typeof showCartAlert === 'function') showCartAlert(data.message, 'success');
            }
        })
        .catch(() => { btn.disabled = false; });
    }
    </script>
@endpush
