@extends('layouts.public')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/categories.css') }}">
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
@endpush

@section('content')
    @include('partials.page-hero', [
        'title'       => 'الأقسام',
        'icon'        => 'fas fa-th-large',
        'subtitle'    => 'تصفح ' . \App\Support\ArabicCount::sections($totalCategories) . ' تضم ' . \App\Support\ArabicCount::books($totalBooks),
        'breadcrumbs' => [
            ['label' => 'الرئيسية', 'url' => route('index.page')],
            ['label' => 'الأقسام'],
        ],
    ])

    <div class="container py-4">
        <!-- Search Bar -->
        <div class="search-bar">
            <i class="fas fa-search"></i>
            <input type="text" id="categorySearch" placeholder="ابحث عن قسم..." autocomplete="off">
        </div>

        <!-- Categories Grid -->
        <div class="categories-grid" id="categoriesGrid">
            @if($categorie->count() > 0)
                @foreach ($categorie as $category)
                    <div class="category-card" data-name="{{ $category->name }}">
                        <a href="{{ route('by-category', $category) }}" class="category-link">
                            <div class="category-header">
                                <div class="category-icon">
                                    @if($category->categorie_icon)
                                        <i class="{{ $category->categorie_icon }}"></i>
                                    @else
                                        <i class="fas fa-book-open"></i>
                                    @endif
                                </div>
                                <div class="category-info">
                                    <h3>{{ $category->name }}</h3>
                                    <span class="books-count">{{ \App\Support\ArabicCount::books((int) $category->total_books) }}</span>
                                </div>
                            </div>
                        </a>

                        @if ($category->children->isNotEmpty())
                            <div class="category-toggle" onclick="toggleChildren(event, {{ $category->id }})">
                                <span>{{ $category->children->count() }} قسم فرعي</span>
                                <i class="fas fa-chevron-down"></i>
                            </div>

                            <div id="children-{{ $category->id }}" class="children-container">
                                @foreach ($category->children as $child)
                                    <a href="{{ route('by-category', $child) }}" class="child-item">
                                        <i class="fas fa-angle-left"></i>
                                        <span>{{ $child->name }}</span>
                                        <span class="child-count">{{ $child->books_count }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            @else
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <h3>لا توجد أقسام</h3>
                    <p>لم يتم إضافة أي أقسام حتى الآن</p>
                </div>
            @endif
        </div>

        <!-- No Results -->
        <div class="no-results" id="noResults" style="display: none;">
            <i class="fas fa-search"></i>
            <h3>لا توجد نتائج</h3>
            <p>لم يتم العثور على أقسام تطابق بحثك</p>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/header.js') }}?v={{ filemtime(public_path('js/header.js')) }}" defer></script>
    <script>
        function toggleChildren(event, id) {
            event.preventDefault();
            event.stopPropagation();
            const container = document.getElementById('children-' + id);
            const toggle = event.currentTarget;
            const icon = toggle.querySelector('i');

            container.classList.toggle('open');
            icon.classList.toggle('fa-chevron-down');
            icon.classList.toggle('fa-chevron-up');
        }

        const searchInput = document.getElementById('categorySearch');
        const grid = document.getElementById('categoriesGrid');
        const noResults = document.getElementById('noResults');

        searchInput.addEventListener('input', function () {
            const query = this.value.trim().toLowerCase();
            const cards = grid.querySelectorAll('.category-card');
            let found = 0;

            cards.forEach(card => {
                const name = card.getAttribute('data-name').toLowerCase();
                const childrenText = card.textContent.toLowerCase();
                if (name.includes(query) || childrenText.includes(query)) {
                    card.style.display = '';
                    found++;
                } else {
                    card.style.display = 'none';
                }
            });

            noResults.style.display = found === 0 ? '' : 'none';
        });
    </script>
@endpush
