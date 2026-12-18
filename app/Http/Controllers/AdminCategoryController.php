<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\CategoryMergeService;
use App\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminCategoryController extends Controller
{
    public function index()
    {
        $categories = Category::withCount('books')
            ->with(['children' => fn ($q) => $q->withCount('books')])
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();

        $stats = [
            'total'    => Category::count(),
            'parents'  => Category::whereNull('parent_id')->count(),
            'children' => Category::whereNotNull('parent_id')->count(),
        ];

        // Flat list of parents for the "parent" dropdown in the create/edit modals
        $parentOptions = $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name]);

        // Categories the store shows; the rest get a "hidden" badge here.
        $visibleIds = Category::hasLiveBooks()->pluck('id')->flip();

        return view('Dashbord_Admin.categories', compact('categories', 'stats', 'parentOptions', 'visibleIds'));
    }

    public function store(StoreCategoryRequest $request)
    {
        $validated = $request->validated();

        // Guard: prevent grandchild (chosen parent must itself be a root)
        if (!empty($validated['parent_id'])) {
            $parent = Category::find($validated['parent_id']);
            if ($parent->parent_id !== null) {
                return back()->withErrors(['parent_id' => 'لا يمكن إضافة فئة فرعية داخل فئة فرعية أخرى'])->withInput();
            }
        }

        if ($request->hasFile('categorie_image')) {
            $validated['categorie_image'] = app(ImageService::class)
                ->processCategoryImage($request->file('categorie_image'));
        }

        Category::create($validated);

        return back()->with('success', 'تم إنشاء الفئة بنجاح.');
    }

    public function update(UpdateCategoryRequest $request, Category $category)
    {
        $validated = $request->validated();

        // Guard: a parent that has children cannot become a child itself
        if (!empty($validated['parent_id']) && $category->children()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن تحويل فئة رئيسية تحتوي على فئات فرعية إلى فئة فرعية',
            ], 422);
        }

        // Guard: circular reference
        if ((int) ($validated['parent_id'] ?? 0) === $category->id) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن أن تكون الفئة أباً لنفسها',
            ], 422);
        }

        // Guard: prevent grandchild
        if (!empty($validated['parent_id'])) {
            $parent = Category::find($validated['parent_id']);
            if ($parent && $parent->parent_id !== null) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن إضافة فئة فرعية داخل فئة فرعية أخرى',
                ], 422);
            }
        }

        if ($request->hasFile('categorie_image')) {
            $validated['categorie_image'] = app(ImageService::class)
                ->processCategoryImage($request->file('categorie_image'), $category->categorie_image);
        } else {
            // Keep existing image; don't overwrite with null
            unset($validated['categorie_image']);
        }

        $category->update($validated);

        return response()->json(['success' => true, 'message' => 'تم تحديث الفئة بنجاح.']);
    }

    /**
     * Merge this category into another (see CategoryMergeService): its books
     * move there, it is deleted, and its old address 301s to the other one.
     */
    public function merge(Request $request, Category $category, CategoryMergeService $merger)
    {
        $validated = $request->validate(['into' => 'required|integer|exists:categories,id']);
        $into = Category::findOrFail($validated['into']);

        try {
            $result = $merger->merge($category, $into);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "تم دمج «{$category->name}» في «{$into->name}»: نُقل {$result['moved']} كتاب، "
                . "و{$result['already']} كانت فيها من قبل. الرابط القديم يُحوَّل إليها.",
        ]);
    }

    public function destroy(Category $category)
    {
        if ($category->books()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن حذف هذه الفئة لأنها تحتوي على كتب. يرجى نقل الكتب أولاً.',
            ], 422);
        }

        if ($category->children()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن حذف فئة رئيسية تحتوي على فئات فرعية. يرجى حذف الفئات الفرعية أولاً.',
            ], 422);
        }

        if ($category->categorie_image) {
            Storage::disk('public')->delete($category->categorie_image);
        }

        $category->delete();

        return response()->json(['success' => true, 'message' => 'تم حذف الفئة بنجاح.']);
    }
}
