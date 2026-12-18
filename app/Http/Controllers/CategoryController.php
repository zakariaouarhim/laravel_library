<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Book;
use App\Models\Category;
use App\Services\Seo\MetaBuilder;
use App\Support\ArabicCount;


class CategoryController extends Controller
{

    public function index()
    {
        // Only categories with books: empty ones are hidden from the store.
        $categorie = Category::whereNull('parent_id')
            ->hasLiveBooks()
            ->with(['children' => function ($q) {
                $q->hasLiveBooks()->withCount(['books' => function ($q) {
                    $q->where('type', 'book');
                }]);
            }])
            ->withCount(['books' => function ($q) {
                $q->where('type', 'book');
            }])
            ->get();

        // Calculate total books (own + children) for each parent
        foreach ($categorie as $cat) {
            $cat->total_books = $cat->books_count + $cat->children->sum('books_count');
        }

        // Sort by total books descending
        $categorie = $categorie->sortByDesc('total_books')->values();

        $totalBooks = Book::where('type', 'book')->count();
        $totalCategories = Category::hasLiveBooks()->count();

        $seo = app(MetaBuilder::class)->forStatic(
            'الأقسام - مكتبة الفقراء',
            'تصفح جميع أقسام وتصنيفات الكتب المتوفرة في مكتبة الفقراء: '
                . ArabicCount::sections($totalCategories) . ' تضم ' . ArabicCount::books($totalBooks) . '.',
            route('categories.index')
        );

        return view('categories', compact('categorie', 'totalBooks', 'totalCategories', 'seo'));
    }
    
}
