<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\StorePublishingHouseRequest;
use App\Http\Requests\Admin\UpdatePublishingHouseRequest;
use App\Models\Book;
use App\Models\PublisherMerge;
use App\Models\PublishingHouse;
use App\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminPublishingHouseController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        $status = $request->input('status');

        // canonical/aliases drive the "اسم بديل" badges and the link vs
        // unlink button; alias rows stay listed so they can be unlinked.
        $query = PublishingHouse::withCount(['books', 'aliases'])
            ->with('canonical:id,name,slug');

        if ($search) {
            $escaped = $this->escapeLike($search);
            $query->where(function ($q) use ($escaped) {
                $q->where('name', 'like', "%{$escaped}%")
                  ->orWhere('country', 'like', "%{$escaped}%")
                  ->orWhere('email', 'like', "%{$escaped}%")
                  // Searching an old spelling should find the house it was
                  // merged into, not nothing.
                  ->orWhereHas('aliases', fn ($a) => $a->where('name', 'like', "%{$escaped}%"));
            });
        }

        if ($status && in_array($status, ['active', 'inactive'])) {
            $query->where('status', $status);
        }

        $publishers = $query->orderBy('name')->paginate(15)->appends($request->query());

        $stats = PublishingHouse::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
            SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count,
            COUNT(DISTINCT NULLIF(country, '')) as countries_count
        ")->first();

        return view('Dashbord_Admin.publishing_houses', [
            'publishers'         => $publishers,
            'totalPublishers'    => $stats->total,
            'activePublishers'   => (int) $stats->active_count,
            'inactivePublishers' => (int) $stats->inactive_count,
            'totalCountries'     => (int) $stats->countries_count,
            'search'             => $search,
            'statusFilter'       => $status,
        ]);
    }

    public function store(StorePublishingHouseRequest $request)
    {
        $validated = $request->validated();

        if ($request->hasFile('logo')) {
            $validated['logo'] = app(ImageService::class)
                ->processPublisherLogo($request->file('logo'));
        } else {
            unset($validated['logo']);
        }

        PublishingHouse::create($validated);

        return redirect()->route('admin.publishing_houses.index')
            ->with('success', 'تم إضافة دار النشر بنجاح.');
    }

    public function show($id)
    {
        $publisher = PublishingHouse::withCount(['books', 'aliases'])
            ->with('canonical:id,name,slug')
            ->findOrFail($id);

        return response()->json($publisher);
    }

    public function update(UpdatePublishingHouseRequest $request, $id)
    {
        $publisher = PublishingHouse::findOrFail($id);
        $validated = $request->validated();

        if ($request->hasFile('logo')) {
            $validated['logo'] = app(ImageService::class)
                ->processPublisherLogo($request->file('logo'), $publisher->logo);
        } else {
            unset($validated['logo']);
        }

        $publisher->update($validated);

        if ($publisher->wasChanged('name')) {
            $this->reindexBooksOf($publisher->id);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تم تحديث دار النشر بنجاح.',
            ]);
        }

        return redirect()->route('admin.publishing_houses.index')
            ->with('success', 'تم تحديث دار النشر بنجاح.');
    }

    /**
     * Link a duplicate publisher row as an alias of the real one, moving its
     * books across.
     *
     * One house often exists as several rows ("عصير الكتب",
     * "عصير الكتب للنشر", "عصير الكتب للترجمة والنشر والتوزيع" - 86 books
     * between four rows on production), because every importer resolves
     * publishers by name.
     */
    public function linkCanonical(Request $request, $id)
    {
        $request->validate([
            'canonical_id' => 'required|integer|exists:publishing_houses,id',
        ]);

        $alias  = PublishingHouse::findOrFail($id);
        $target = PublishingHouse::findOrFail($request->input('canonical_id'));

        // Always link to the group's root, so chains can never form: picking a
        // row that is itself an alias resolves to ITS canonical instead.
        $root = $target->groupRoot();

        if ($root->id === $alias->id) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن ربط دار النشر بنفسها أو بإحدى أسمائها البديلة',
            ], 400);
        }

        $moved = DB::transaction(function () use ($alias, $root) {
            // Flatten: rows that pointed at the alias now point at the root.
            PublishingHouse::where('canonical_publisher_id', $alias->id)
                ->update(['canonical_publisher_id' => $root->id]);

            // Record the move before making it, so unlink can undo it exactly.
            $bookIds = Book::withTrashed()
                ->where('publishing_house_id', $alias->id)
                ->pluck('id');

            $now = now();
            foreach ($bookIds->chunk(500) as $chunk) {
                PublisherMerge::insert($chunk->map(fn ($bookId) => [
                    'book_id'           => $bookId,
                    'from_publisher_id' => $alias->id,
                    'to_publisher_id'   => $root->id,
                    'merged_at'         => $now,
                ])->all());
            }

            // Query-builder update on purpose: it bypasses Book's
            // publishing_house_id mutator, which is right here because the
            // target is already the canonical row.
            Book::withTrashed()
                ->where('publishing_house_id', $alias->id)
                ->update(['publishing_house_id' => $root->id]);

            // Shipment history points at publishers too (FK, nullOnDelete).
            DB::table('shipment_items')
                ->where('publishing_house_id', $alias->id)
                ->update(['publishing_house_id' => $root->id]);

            $this->moveFollows($alias->id, $root->id);

            // canonical_publisher_id is outside $fillable on purpose.
            $alias->forceFill(['canonical_publisher_id' => $root->id])->save();

            return $bookIds->count();
        });

        $this->bustPublisherCaches();
        $this->reindexBooksOf($root->id);

        return response()->json([
            'success' => true,
            'moved'   => $moved,
            'message' => "تم ربط «{$alias->name}» كاسم بديل لـ «{$root->name}»"
                . ($moved > 0 ? " ونقل {$moved} كتاب" : ''),
        ]);
    }

    /**
     * Undo a link, putting the books back on the row they came from.
     */
    public function unlinkCanonical($id)
    {
        $alias = PublishingHouse::findOrFail($id);

        if (!$alias->isAlias()) {
            return response()->json([
                'success' => false,
                'message' => 'دار النشر هذه ليست اسماً بديلاً',
            ], 400);
        }

        $restored = DB::transaction(function () use ($alias) {
            $canonicalId = $alias->canonical_publisher_id;

            // Only the books this particular merge moved - not everything
            // sitting on the canonical row, which may include its own books
            // and books from other merged aliases.
            $merges = PublisherMerge::where('from_publisher_id', $alias->id)
                ->where('to_publisher_id', $canonicalId)
                ->get();

            foreach ($merges->pluck('book_id')->chunk(500) as $chunk) {
                Book::withTrashed()
                    ->whereIn('id', $chunk)
                    ->where('publishing_house_id', $canonicalId)
                    ->update(['publishing_house_id' => $alias->id]);
            }

            PublisherMerge::where('from_publisher_id', $alias->id)
                ->where('to_publisher_id', $canonicalId)
                ->delete();

            $alias->forceFill(['canonical_publisher_id' => null])->save();

            return $merges->count();
        });

        $this->bustPublisherCaches();
        $this->reindexBooksOf($alias->id);

        return response()->json([
            'success'  => true,
            'restored' => $restored,
            'message'  => "تم فك ربط «{$alias->name}»"
                . ($restored > 0 ? " وإرجاع {$restored} كتاب" : ''),
        ]);
    }

    /**
     * The search index carries each book's publisher name, and the writes
     * above (a rename, or query-builder moves) don't go through Scout.
     */
    private function reindexBooksOf(int $publisherId): void
    {
        try {
            Book::where('publishing_house_id', $publisherId)->searchable();
        } catch (\Throwable $e) {
            \Log::warning("Publisher {$publisherId} changed, but search reindex failed: " . $e->getMessage());
        }
    }

    /**
     * Publishers that look like the same house as the given one, for the link
     * modal to offer.
     *
     * One SQL query rather than the authors approach
     * (AuthorEnrichmentService::findSimilarAuthors loads every row into PHP,
     * runs similar_text per row and fires a COUNT(*) per match).
     *
     * The signal is a shared leading word, which is suggestive and nothing
     * more: it pairs "دار الفكر" with "دار الفكر المعاصر" and "Penguin" with
     * "PENGUIN CLASSICS", which are different publishers. The admin decides.
     */
    public function suggestDuplicates(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|integer|exists:publishing_houses,id',
        ]);

        $publisher = PublishingHouse::findOrFail($data['id']);

        // Leading word, plus the first two words when there are two or more:
        // "دار" alone is far too broad, "عصير الكتب" is not.
        $words = preg_split('/\s+/u', trim($publisher->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return response()->json(['success' => true, 'suggestions' => []]);
        }

        $stem = count($words) >= 2 ? $words[0] . ' ' . $words[1] : $words[0];
        $like = '%' . $this->escapeLike($stem) . '%';

        $suggestions = PublishingHouse::withCount('books')
            ->whereKeyNot($publisher->id)
            ->canonicalOnly()
            ->where('name', 'like', $like)
            ->orderByDesc('books_count')
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(fn ($p) => [
                'id'          => $p->id,
                'name'        => $p->name,
                'country'     => $p->country,
                'books_count' => $p->books_count,
            ])
            ->values();

        return response()->json([
            'success'     => true,
            'stem'        => $stem,
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * Re-point a publisher's followers, dropping rows that would collide.
     *
     * follows is UNIQUE on (user_id, followable_id, followable_type), so a
     * user who follows both the alias and the canonical would otherwise cause
     * a duplicate-key error mid-merge.
     */
    private function moveFollows(int $fromId, int $toId): void
    {
        // Read the colliding users in a separate statement first: MySQL
        // refuses a subquery on the table being modified (error 1093), so a
        // correlated EXISTS against `follows` inside this DELETE fails.
        $alreadyFollowing = DB::table('follows')
            ->where('followable_type', 'publisher')
            ->where('followable_id', $toId)
            ->pluck('user_id');

        if ($alreadyFollowing->isNotEmpty()) {
            DB::table('follows')
                ->where('followable_type', 'publisher')
                ->where('followable_id', $fromId)
                ->whereIn('user_id', $alreadyFollowing)
                ->delete();
        }

        DB::table('follows')
            ->where('followable_type', 'publisher')
            ->where('followable_id', $fromId)
            ->update(['followable_id' => $toId]);
    }

    /**
     * The book-filter publisher checkboxes and the sitemap are both cached for
     * an hour, so a merge would stay invisible on the public site without this.
     */
    private function bustPublisherCaches(): void
    {
        Cache::forget('active_publishers');
        Cache::forget(PageController::SITEMAP_CACHE_KEY);
    }

    /** Escape a user string for a LIKE pattern (backslash, % and _). */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public function destroy($id)
    {
        $publisher = PublishingHouse::withCount('books')->findOrFail($id);

        // Soft deletes mean the FK's nullOnDelete never fires, so deleting a
        // row that still has aliases would leave them pointing at an
        // invisible canonical - groupRoot() would then quietly degrade and
        // un-merge the group. A merged alias also has 0 books, so the
        // books_count check below would not catch it.
        if (PublishingHouse::where('canonical_publisher_id', $id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن حذف دار النشر لأن لديها أسماء بديلة مرتبطة - فك الربط أولاً.',
            ], 422);
        }

        if ($publisher->books_count > 0) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن حذف دار نشر مرتبطة بكتب. يرجى نقل الكتب أولاً.',
            ], 422);
        }

        if ($publisher->logo && Storage::disk('public')->exists($publisher->logo)) {
            Storage::disk('public')->delete($publisher->logo);
        }

        $publisher->delete();

        return response()->json([
            'success' => true,
            'message' => 'تم حذف دار النشر بنجاح.',
        ]);
    }
}
