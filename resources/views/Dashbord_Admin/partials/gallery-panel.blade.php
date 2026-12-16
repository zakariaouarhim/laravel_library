{{--
    Shared gallery panel for the books / accessories / bundles edit modals.

    These are the ADDITIONAL product images. The primary cover is still the
    `image` field above this panel on each screen, and it is what the cards,
    cart, checkout, orders and SEO builders read.

    There is no common admin layout, so this partial plus
    public/js/admin-book-gallery.js are the only shared pieces. Each screen
    needs: this @include, a <script src> for that JS, and one
    window.bookGallery.load(id) call when its edit modal opens.

    TWO HARD RULES — both would cause real damage:

    1. NO <form> element, and every button is type="button". On two of the three
       screens this partial sits INSIDE #editProductForm / #editAccessoryForm;
       nested forms are invalid HTML, and a bare <button> inside a form defaults
       to type="submit" and would submit the product form.

    2. The file input has NO name attribute. DashboardProduct.js and
       admin-accessories.js both build `new FormData(form)` over the whole edit
       form; FormData skips unnamed controls. With a name, every gallery file
       would be re-submitted on each cover save, and a name="image" collision
       would hijack the cover itself.
--}}
@once
<style>
    .bg-grid { display: flex; flex-wrap: wrap; gap: 8px; min-height: 8px; }
    .bg-thumb {
        position: relative; width: 72px; height: 96px; background: #fff;
        border: 1px solid var(--color-border, #e5e7eb); border-radius: 6px; overflow: hidden;
    }
    .bg-thumb img { width: 100%; height: 100%; object-fit: contain; display: block; }
    .bg-thumb .bg-del {
        position: absolute; top: 2px; left: 2px; width: 20px; height: 20px; padding: 0;
        line-height: 1; border: 0; border-radius: 50%;
        background: rgba(220, 38, 38, .92); color: #fff; font-size: 14px; cursor: pointer;
    }
    .bg-move { position: absolute; bottom: 0; inset-inline: 0; display: flex; background: rgba(0, 0, 0, .45); }
    .bg-move button { flex: 1; padding: 1px 0; border: 0; background: transparent; color: #fff; font-size: 12px; cursor: pointer; }
    .bg-move button[disabled] { opacity: .35; cursor: default; }
    .bg-empty { font-size: .85rem; color: #6b7280; }
</style>
@endonce

<div class="mb-3" data-book-gallery data-base="{{ url('admin/product-images') }}">
    <label class="form-label d-flex justify-content-between align-items-center">
        <span><i class="fas fa-images me-1"></i> صور إضافية (المعرض)</span>
        <small class="text-muted" data-bg-count>— / —</small>
    </label>

    <div class="d-flex align-items-center gap-2 mb-2">
        <input type="file" class="form-control form-control-sm"
               accept="image/jpeg,image/png,image/webp,image/gif" multiple data-bg-input>
        <div class="spinner-border spinner-border-sm text-primary d-none" role="status" data-bg-spinner>
            <span class="visually-hidden">جار الرفع…</span>
        </div>
    </div>

    <div class="bg-grid" data-bg-list></div>

    <small class="d-block mt-1 text-muted" data-bg-msg>
        تُرفع الصور فوراً عند اختيارها — لا حاجة لحفظ النموذج. الغلاف الرئيسي يُدار من الحقل أعلاه.
    </small>
</div>
