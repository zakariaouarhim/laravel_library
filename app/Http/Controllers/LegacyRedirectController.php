<?php

namespace App\Http\Controllers;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\CategoryRedirect;
use App\Models\PublishingHouse;
use App\Models\Series;

/**
 * 301 redirects to the canonical slug URLs: from legacy numeric-id URLs, and
 * from the ASCII spelling of the Arabic paths (/author/x -> /مؤلف/x).
 * Controller methods (not route closures) so `route:cache` works —
 * closures make the whole route file uncacheable.
 */
class LegacyRedirectController extends Controller
{
    public function book($id)
    {
        $book = Book::findOrFail($id);
        return redirect()->route('moredetail2.page', $book, 301);
    }

    public function category($id)
    {
        // A merged category's old id goes straight to the category that took
        // its books (one hop, not via its old slug).
        $category = Category::find($id) ?? CategoryRedirect::targetFor((string) $id) ?? abort(404);
        return redirect()->route('by-category', $category, 301);
    }

    public function author($id)
    {
        return $this->toAuthor(Author::findOrFail($id));
    }

    /**
     * ASCII convenience path: /author/{slug} -> /مؤلف/{slug}.
     *
     * The canonical author URL is the Arabic one, but the ASCII spelling is
     * what people type, hand-write and paste, and it used to 404 because
     * /author/{id} is constrained to digits.
     */
    public function authorBySlug(string $slug)
    {
        return $this->toAuthor(Author::where('slug', $slug)->firstOrFail());
    }

    public function publisher($id)
    {
        return $this->toPublisher(PublishingHouse::findOrFail($id));
    }

    /** ASCII convenience path: /publisher/{slug} -> /ناشر/{slug}. */
    public function publisherBySlug(string $slug)
    {
        return $this->toPublisher(PublishingHouse::where('slug', $slug)->firstOrFail());
    }

    /**
     * Resolve an alias row to its canonical one before redirecting, so the
     * visitor gets a single 301 instead of
     * /author/5 -> alias slug -> canonical slug.
     */
    private function toAuthor(Author $author)
    {
        $root = $author->groupRoot();
        if ($root->id !== $author->id && $root->status === 'active') {
            $author = $root;
        }
        return redirect()->route('author.show', $author, 301);
    }

    /** As toAuthor(), for a merged duplicate publishing house. */
    private function toPublisher(PublishingHouse $publisher)
    {
        $root = $publisher->groupRoot();
        if ($root->id !== $publisher->id && $root->status === 'active') {
            $publisher = $root;
        }
        return redirect()->route('publisher.show', $publisher, 301);
    }

    public function series($id)
    {
        $series = Series::findOrFail($id);
        return redirect()->route('series.show', $series, 301);
    }
}
