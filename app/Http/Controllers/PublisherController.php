<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Book;
use App\Models\Author;
use App\Models\PublishingHouse;
use App\Services\Seo\MetaBuilder;
use App\Services\Seo\SchemaBuilder;

class PublisherController extends Controller
{
    public function search(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $query = $request->query('q', '');

        $escaped = $this->escapeLike($query);

        // Only canonical rows are offerable as a merge target, and an alias's
        // old spelling resolves to the row that absorbed it.
        $publishers = PublishingHouse::canonicalOnly()
            ->where(function ($q) use ($escaped) {
                $q->where('name', 'like', "%{$escaped}%")
                  ->orWhereHas('aliases', fn ($a) => $a->where('name', 'like', "%{$escaped}%"));
            })
            ->select('id', 'name', 'country')
            ->limit(10)
            ->get();

        return response()->json($publishers);
    }

    public function publicIndex(Request $request)
    {
        $request->validate([
            'q'       => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'sort'    => 'nullable|in:name,books,newest',
        ]);

        // canonicalOnly: merged duplicates are not separate houses, so they
        // must not appear as separate entries. Their books already live on the
        // canonical row, so its count is the full figure.
        $query = PublishingHouse::active()->canonicalOnly()->withCount(['books' => function ($q) {
            $q->where('type', 'book');
        }]);

        if ($request->filled('q')) {
            $search = $this->escapeLike($request->input('q'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('country', 'like', "%{$search}%")
                  // An old spelling should still find the house it was merged
                  // into, rather than returning nothing.
                  ->orWhereHas('aliases', fn ($a) => $a->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('country')) {
            $query->where('country', $request->input('country'));
        }

        $sort = $request->input('sort', 'name');
        switch ($sort) {
            case 'books':
                $query->orderBy('books_count', 'desc');
                break;
            case 'newest':
                $query->orderBy('created_at', 'desc');
                break;
            default:
                $query->orderBy('name', 'asc');
        }

        $publishers = $query->paginate(24);

        $countries = PublishingHouse::active()
            ->whereNotNull('country')
            ->where('country', '!=', '')
            ->distinct()
            ->pluck('country')
            ->sort();

        if ($request->ajax()) {
            return response()->json([
                'publishers' => $publishers->items(),
                'total' => $publishers->total(),
            ]);
        }

        $seo = app(MetaBuilder::class)->forStatic(
            'دور النشر - مكتبة الفقراء',
            'تصفح جميع دور النشر المتوفرة في مكتبة الفقراء. اكتشف كتبهم ومنشوراتهم.',
            route('publishers.index')
        );
        if ($publishers->currentPage() > 1) {
            $seo['robots']    = 'noindex,follow';
            $seo['canonical'] = route('publishers.index');
        }

        return view('publishers', compact('publishers', 'countries', 'seo'));
    }

    public function publicShow(PublishingHouse $publisher)
    {
        // A duplicate row that has been merged away 301s to the real house, so
        // the two never compete for the same search terms. If the canonical
        // row is inactive, fall through and render this one standalone rather
        // than redirecting into a 404.
        if ($publisher->isAlias()) {
            $canonical = PublishingHouse::active()->find($publisher->canonical_publisher_id);
            if ($canonical) {
                return redirect()->route('publisher.show', $canonical, 301);
            }
        }

        // Re-fetch with active() scope + book count.
        $publisher = PublishingHouse::active()
            ->withCount(['books' => fn($q) => $q->where('type', 'book')])
            ->whereKey($publisher->id)
            ->firstOrFail();

        $books = $publisher->books()->where('type', 'book')->standardOnly()->with(['primaryAuthor', 'bundles:id,title,price,image'])->paginate(12);

        // The description names the count the page lists and its first books.
        $seo = app(MetaBuilder::class)->forPublisher($publisher, $books->total(), collect($books->items()));
        if ($books->currentPage() > 1) {
            $seo['robots']    = 'noindex,follow';
            $seo['canonical'] = route('publisher.show', $publisher);
        }

        $schemaBuilder = app(SchemaBuilder::class);
        $trail = [
            ['label' => 'الرئيسية', 'url' => url('/')],
            ['label' => 'دور النشر', 'url' => route('publishers.index')],
            ['label' => $publisher->name],
        ];
        $schemas = [
            'organization' => $schemaBuilder->forPublisher($publisher),
            'breadcrumbs'  => $schemaBuilder->forBreadcrumbs($trail),
            // Named, so it is emitted with its @context (Google skips it without).
            'itemList'     => $books->count() > 0
                ? $schemaBuilder->forItemList(
                    collect($books->items()),
                    ($books->currentPage() - 1) * $books->perPage() + 1,
                    "إصدارات {$publisher->name}"
                )
                : null,
        ];

        return view('publisher', compact('publisher', 'books', 'seo', 'schemas'));
    }

    /** Escape a user string for a LIKE pattern (backslash, % and _). */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
