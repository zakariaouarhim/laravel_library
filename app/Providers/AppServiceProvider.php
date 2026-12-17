<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use App\Models\Category;
use App\Models\Book;
use App\Models\Series;
use App\View\Composers\AdminSidebarComposer;
use App\Models\SystemSetting;
use App\Observers\BookObserver;
use App\Observers\SeriesObserver;
use Illuminate\Support\Facades\Cache;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
       Schema::defaultStringLength(191);

       // Site loads Bootstrap 5 RTL — render paginator with Bootstrap markup
       // instead of Laravel's Tailwind default (which renders raw SVG chevrons
       // that look like giant arrows on a non-Tailwind page). Bootstrap 4 markup
       // (.pagination > .page-item > .page-link) works fine with Bootstrap 5 CSS.
       Paginator::useBootstrap();

        Book::observe(BookObserver::class);
        Series::observe(SeriesObserver::class);

        View::composer('header', function ($view) {
           // v2: eager-load children — the mega menu reads $category->children,
           // which lazy-loaded one query per category on every page render.
           // Only categories with books: empty ones are hidden from the store.
           $navCategories = Cache::remember(Category::HEADER_NAV_CACHE_KEY, 3600, function () {
               $visible = fn ($q) => $q->hasLiveBooks();
               return Category::whereHas('children', $visible)->with(['children' => $visible])->get();
           });
           $view->with('navCategories', $navCategories);

           $wishlistCount = 0;
           if (auth()->check()) {
               $wishlistCount = auth()->user()->wishlist()->count();
           } elseif (session()->has('wishlist')) {
               $wishlistCount = count(session('wishlist'));
           }
           $view->with('wishlistCount', $wishlistCount);

           // Admin settings "store email"; the header shows no email while it is empty.
           $view->with('storeEmail', SystemSetting::getSetting('store_email', ''));
       });

       View::composer('Dashbord_Admin.Sidebar', AdminSidebarComposer::class);

       View::composer('footer', function ($view) {
           $view->with('footerSettings', [
               'store_name'    => SystemSetting::getSetting('store_name', 'مكتبة الفقراء'),
               'store_email'   => SystemSetting::getSetting('store_email', ''),
               'store_phone'   => SystemSetting::getSetting('store_phone', ''),
               'store_address' => SystemSetting::getSetting('store_address', ''),
               'facebook_url'  => SystemSetting::getSetting('facebook_url', ''),
               'instagram_url' => SystemSetting::getSetting('instagram_url', ''),
               'whatsapp_number' => SystemSetting::getSetting('whatsapp_number', ''),
               'tiktok_url'    => SystemSetting::getSetting('tiktok_url', ''),
           ]);
       });

       View::composer(['components.book-carousel', 'partials.book-card-grid', 'moredetail', 'moredetail2'], function ($view) {
           static $wishlistBookIds = null;
           static $followedAuthorIds = null;
           static $followedPublisherIds = null;

           if ($wishlistBookIds === null) {
               if (auth()->check()) {
                   $wishlistBookIds = auth()->user()->wishlist()->pluck('book_id')->toArray();

                   $userFollows = \App\Models\Follow::where('user_id', auth()->id())->get();
                   $followedAuthorIds = $userFollows->where('followable_type', 'author')
                       ->pluck('followable_id')->toArray();
                   $followedPublisherIds = $userFollows->where('followable_type', 'publisher')
                       ->pluck('followable_id')->toArray();
               } else {
                   $wishlistBookIds = session()->get('wishlist', []);
                   $followedAuthorIds = [];
                   $followedPublisherIds = [];
               }
           }
           $view->with('wishlistBookIds', $wishlistBookIds);
           $view->with('followedAuthorIds', $followedAuthorIds);
           $view->with('followedPublisherIds', $followedPublisherIds);
       });
    }
}
