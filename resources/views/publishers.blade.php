@extends('layouts.public')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/publisher-pages.css') }}">
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700&display=swap" rel="stylesheet">
@endpush

@section('content')
    @include('partials.page-hero', [
        'title'       => 'دور النشر',
        'icon'        => 'fas fa-building',
        'subtitle'    => 'تصفح مجموعتنا من دور النشر واكتشف منشوراتهم',
        'breadcrumbs' => [
            ['label' => 'الرئيسية', 'url' => route('index.page')],
            ['label' => 'دور النشر'],
        ],
    ])

    <div class="container py-4">

        <!-- Search & Filters -->
        <div class="filters-bar">
            <form method="GET" action="{{ route('publishers.index') }}" class="filters-form" id="publishersFilterForm">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="q" id="publisherSearchInput" value="{{ request('q') }}" placeholder="ابحث عن دار نشر..." autocomplete="off">
                </div>
                <select name="country" id="countryFilter" class="filter-select" onchange="liveFilter()">
                    <option value="">كل الدول</option>
                    @foreach($countries as $country)
                        <option value="{{ $country }}" {{ request('country') == $country ? 'selected' : '' }}>{{ $country }}</option>
                    @endforeach
                </select>
                <select name="sort" id="sortFilter" class="filter-select" onchange="liveFilter()">
                    <option value="name" {{ request('sort', 'name') == 'name' ? 'selected' : '' }}>الاسم</option>
                    <option value="books" {{ request('sort') == 'books' ? 'selected' : '' }}>الأكثر كتباً</option>
                    <option value="newest" {{ request('sort') == 'newest' ? 'selected' : '' }}>الأحدث</option>
                </select>
                <button type="submit" class="filter-btn">
                    <i class="fas fa-filter"></i> بحث
                </button>
                <a href="{{ route('publishers.index') }}" class="reset-btn">
                    <i class="fas fa-times"></i> الكل
                </a>
            </form>
        </div>

        <!-- Results count -->
        <div class="results-info">
            <span id="resultsCount">{{ $publishers->total() }} دار نشر</span>
            @if(request('q'))
                <span class="search-term">نتائج: "{{ request('q') }}"</span>
            @endif
        </div>

        <!-- Publishers Grid -->
        <div class="publishers-grid" id="publishersGrid">
            @foreach($publishers as $publisher)
                <div class="publisher-card">
                    <a href="{{ route('publisher.show', $publisher) }}" class="publisher-card-logo">
                        @if($publisher->logo)
                            <img src="{{ asset('storage/' . $publisher->logo) }}" alt="{{ $publisher->name }}" width="120" height="120" loading="lazy">
                        @else
                            <div class="publisher-card-placeholder">
                                <i class="fas fa-building"></i>
                            </div>
                        @endif
                    </a>
                    <div class="publisher-card-info">
                        <a href="{{ route('publisher.show', $publisher) }}" class="publisher-card-name-link">
                            <h3 class="publisher-card-name">{{ $publisher->name }}</h3>
                        </a>
                        @if($publisher->country)
                            <span class="publisher-card-country">
                                <i class="fas fa-map-marker-alt"></i> {{ $publisher->country }}
                            </span>
                        @endif
                        <span class="publisher-card-books">
                            <i class="fas fa-book"></i> {{ \App\Support\ArabicCount::books((int) $publisher->books_count) }}
                        </span>
                    </div>
                    @auth
                        @php $isFollowing = \App\Models\Follow::isFollowing(Auth::id(), 'publisher', $publisher->id); @endphp
                        <button class="follow-btn-card {{ $isFollowing ? 'following' : '' }}"
                                onclick="toggleFollow('publisher', {{ $publisher->id }}, this)"
                                title="{{ $isFollowing ? 'إلغاء المتابعة' : 'متابعة' }}">
                            <i class="fas {{ $isFollowing ? 'fa-check' : 'fa-plus' }}"></i>
                        </button>
                    @endauth
                </div>
            @endforeach
        </div>

        <!-- Empty state -->
        <div class="empty-state" id="emptyState" style="{{ $publishers->count() === 0 ? '' : 'display:none;' }}">
            <i class="fas fa-building"></i>
            <h3>لا توجد نتائج</h3>
            <p>لم نعثر على دور نشر مطابقة لبحثك.</p>
            <a href="{{ route('publishers.index') }}" class="btn btn-primary">عرض جميع دور النشر</a>
        </div>

        <!-- Pagination -->
        <div id="paginationWrapper">
            @if($publishers instanceof \Illuminate\Pagination\LengthAwarePaginator)
                <nav>
                    {{ $publishers->links('pagination::bootstrap-4') }}
                </nav>
            @endif
        </div>

    </div>
@endsection

@push('scripts')
    <script>
        let searchTimer = null;
        const searchInput = document.getElementById('publisherSearchInput');
        const countryFilter = document.getElementById('countryFilter');
        const sortFilter = document.getElementById('sortFilter');
        const publishersGrid = document.getElementById('publishersGrid');
        const resultsCount = document.getElementById('resultsCount');
        const emptyState = document.getElementById('emptyState');
        const paginationWrapper = document.getElementById('paginationWrapper');
        const baseUrl = "{{ route('publishers.index') }}";
        const publisherShowUrl = "{{ url('/publisher') }}";
        const storageUrl = "{{ asset('storage') }}";

        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(liveFilter, 400);
        });

        function liveFilter() {
            const q = searchInput.value.trim();
            const country = countryFilter.value;
            const sort = sortFilter.value;

            const params = new URLSearchParams();
            if (q) params.set('q', q);
            if (country) params.set('country', country);
            if (sort && sort !== 'name') params.set('sort', sort);

            fetch(baseUrl + '?' + params.toString(), {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                renderPublishers(data.publishers);
                resultsCount.textContent = data.total + ' دار نشر';
                paginationWrapper.style.display = 'none';

                if (data.publishers.length === 0) {
                    emptyState.style.display = '';
                    publishersGrid.style.display = 'none';
                } else {
                    emptyState.style.display = 'none';
                    publishersGrid.style.display = '';
                }
            })
            .catch(err => console.error('Search error:', err));
        }

        function renderPublishers(publishers) {
            let html = '';
            const isAuth = document.querySelector('meta[name="csrf-token"]') !== null;
            publishers.forEach(pub => {
                const logoHtml = pub.logo
                    ? `<img src="${storageUrl}/${pub.logo}" alt="${pub.name}" width="120" height="120" loading="lazy">`
                    : `<div class="publisher-card-placeholder"><i class="fas fa-building"></i></div>`;

                const countryHtml = pub.country
                    ? `<span class="publisher-card-country"><i class="fas fa-map-marker-alt"></i> ${pub.country}</span>`
                    : '';

                const booksCount = pub.books_count || 0;

                const followBtnHtml = isAuth
                    ? `<button class="follow-btn-card" onclick="toggleFollow('publisher', ${pub.id}, this)" title="متابعة">
                           <i class="fas fa-plus"></i>
                       </button>`
                    : '';

                // Use slug for SEO-friendly URLs; legacy /publisher/{id} 301-redirects to slug.
                const publisherUrl = pub.slug ? `${publisherShowUrl}/${encodeURIComponent(pub.slug)}` : `${publisherShowUrl}/${pub.id}`;

                html += `
                    <div class="publisher-card">
                        <a href="${publisherUrl}" class="publisher-card-logo">${logoHtml}</a>
                        <div class="publisher-card-info">
                            <a href="${publisherUrl}" class="publisher-card-name-link">
                                <h3 class="publisher-card-name">${pub.name}</h3>
                            </a>
                            ${countryHtml}
                            <span class="publisher-card-books">
                                <i class="fas fa-book"></i> ${booksCount} كتاب
                            </span>
                        </div>
                        ${followBtnHtml}
                    </div>
                `;
            });
            publishersGrid.innerHTML = html;
        }

        function toggleFollow(type, id, btn) {
            var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            btn.disabled = true;
            fetch('/follow/' + type + '/' + id, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                btn.disabled = false;
                if (data.redirect) { window.location.href = data.redirect; return; }
                if (data.success) {
                    if (data.following) {
                        btn.classList.add('following');
                        btn.querySelector('i').className = 'fas fa-check';
                        btn.title = 'إلغاء المتابعة';
                    } else {
                        btn.classList.remove('following');
                        btn.querySelector('i').className = 'fas fa-plus';
                        btn.title = 'متابعة';
                    }
                }
            })
            .catch(function() { btn.disabled = false; });
        }
    </script>
@endpush
