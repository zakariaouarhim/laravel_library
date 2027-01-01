@extends('layouts.public')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/homepage.css') }}?v={{ filemtime(public_path('css/homepage.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/book-card.css') }}">
    <link rel="stylesheet" href="{{ asset('css/carouselstyle.css') }}?v={{ filemtime(public_path('css/carouselstyle.css')) }}">
    {{-- Amiri only. "Scheherazade New" was requested here but appears in no
         CSS file and no view - downloaded on every homepage visit, never
         applied to anything. --}}
    <link href="https://fonts.googleapis.com/css2?family=Amiri&display=swap" rel="stylesheet">
@endpush

@push('head')
    <x-seo.json-ld :schema="$schemas['website']" />
    @isset($schemas['bookstore'])
        <x-seo.json-ld :schema="$schemas['bookstore']" />
    @endisset
@endpush

@section('content')
    @include('Index-searchbar')

    <div class="layout-indexpage">
        {{-- All carousels (built-in + custom) are admin-managed and resolved by
             HomeCarouselService, ordered by sort_order. Empty ones are filtered out. --}}
        @foreach($homeCarousels as $c)
            <div id="{{ $c->dom_id }}">
                {{-- :priority on the FIRST carousel only - its first cover is the
                     page's LCP element. Carousels 2-13 stay lazy; eager-loading
                     all of them would trade one slow image for thirteen. --}}
                @if($c->render === 'series')
                    <x-series-carousel :series="$c->payload" :title="$c->title" :link="$c->link" :priority="$loop->first" />
                @elseif($c->render === 'categories')
                    @include('categories_carousel2', ['categorieIcons' => $c->payload, 'title' => $c->title, 'link' => $c->link])
                @else
                    <x-book-carousel :books="$c->payload" :title="$c->title" :link="$c->link" :priority="$loop->first" />
                @endif
            </div>
        @endforeach
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/scripts.js') }}" defer></script>
    <script src="{{ asset('js/carousel.js') }}" defer></script>
    <script src="{{ asset('js/header.js') }}?v={{ filemtime(public_path('js/header.js')) }}" defer></script>
    <script src="{{ asset('js/Index-searchbar.js') }}" defer></script>
    <script src="{{ asset('js/categories_carousel2.js') }}" defer></script>
    <script src="{{ asset('js/card.js') }}" defer></script>
@endpush
