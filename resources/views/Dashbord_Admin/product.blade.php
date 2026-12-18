<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إدارة المنتجات</title>
    <link rel="stylesheet" href="{{ asset('css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('css/components/modal.css') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="{{ asset('images/logo.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/sidebardaschboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/product.css') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script src="{{ asset('js/csrf.js') }}"></script>

    
</head>
<body>
    

    <div class="container-fluid">
        <div class="row">
            @include('Dashbord_Admin.Sidebar')

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                
                <!-- Page Header -->
                <div class="page-header">
                    <h1>
                        <i class="fas fa-box"></i>
                        إدارة المنتجات
                    </h1>
                    <button class="btn-add" data-bs-toggle="modal" data-bs-target="#addProductModal">
                        <i class="fas fa-plus me-2"></i>إضافة منتج جديد
                    </button>
                </div>

                <!-- Stats Cards -->
                <div class="stats-row">
                    <div class="stat-card">
                        <div class="stat-label">إجمالي المنتجات</div>
                        <div class="stat-value">{{ $totalProducts ?? 0 }}</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #27ae60;">
                        <div class="stat-label">المنتجات المتاحة</div>
                        <div class="stat-value">{{ $availableProducts ?? 0 }}</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #f39c12;">
                        <div class="stat-label">إجمالي الفئات</div>
                        <div class="stat-value">{{ $totalCategories ?? 0 }}</div>
                    </div>
                </div>

                <!-- Search and Filter Section -->
                <div class="search-section">
                    <form action="{{ route('admin.products.index') }}" method="GET" class="search-controls" style="width: 100%; display: flex; gap: 15px;">
                        
                        <div class="form-group" style="flex: 1;">
                            <label for="searchInput">بحث</label>
                            <div class="input-group">
                                <input 
                                    type="text" 
                                    name="search" 
                                    id="searchInput" 
                                    class="form-control" 
                                    placeholder="ابحث عن اسم أو مؤلف..."
                                    value="{{ request('search') }}" 
                                >
                                <button class="btn btn-outline-primary" type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group" style="width: 250px;">
                            <label for="categoryFilter">الفئة</label>
                            <select name="category" id="categoryFilter" class="form-select" onchange="this.form.submit()">
                                <option value="">جميع الفئات</option>
                                @foreach ($categories as $cat)
                                            @if($cat->parent_id == null)
                                                <option value="{{ $cat->id }}" {{ request('category') == $cat->id ? 'selected' : '' }} style="font-weight: bold;">{{ $cat->name }}</option>
                                                @foreach($cat->children as $child)
                                                    <option value="{{ $child->id }}" {{ request('category') == $child->id ? 'selected' : '' }} style="padding-left: 20px;">── {{ $child->name }}</option>
                                                @endforeach
                                            @endif
                                        @endforeach
                                
                            </select>
                        </div>

                        <div class="form-group" style="display: flex; align-items: end; gap: 10px;">
                            <a href="{{ route('admin.products.index') }}" class="btn-add" style="background: #95a5a6; text-decoration: none; padding: 8px 15px; display: inline-block;">
                                <i class="fas fa-redo me-2"></i>إعادة تعيين
                            </a>
                            {{-- Exports exactly the rows the current filter shows; with no filter, the whole catalogue. --}}
                            <a href="{{ route('admin.products.export', request()->only('search','category')) }}"
                               class="btn-add"
                               style="background: linear-gradient(135deg, #27ae60, #219a52); text-decoration: none; padding: 8px 15px; display: inline-block; white-space: nowrap;"
                               title="تنزيل بيانات المنتجات بصيغة CSV مع روابط الصور">
                                <i class="fas fa-file-csv me-2"></i>تصدير CSV
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Alerts -->
                @if ($errors->any())
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                @if (session('success'))
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        {{ session('success') }}
                    </div>
                @endif

                <!-- Table Section -->
                <div class="table-section">
                    <div class="table-responsive">
                        <table class="table table-hover" id="productsTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>الصورة</th>
                                    <th>المنتج</th>
                                    <th>الوصف</th>
                                    <th>المؤلف</th>
                                    <th>السعر</th>
                                    <th>الصفحات</th>
                                    <th>اللغة</th>
                                    <th>ISBN</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($products ?? [] as $product)
                                <tr data-product-id="{{ $product->id }}">
                                    <td>#{{ $product->id }}</td>
                                    <td>
                                        <div class="product-image-cell">
                                            @if($product->image)
                                                <img src="{{ asset('/' . $product->image) }}" alt="{{ $product->title }}" class="product-image" width="60" height="80" loading="lazy">
                                            @else
                                                <div style="width: 60px; height: 80px; background: #e9ecef; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                                                    <i class="fas fa-book" style="color: #bdc3c7;"></i>
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="product-name">{{ $product->title }}</div>
                                    </td>
                                    <td>
                                        <div class="product-description" title="{{ $product->description }}">
                                            {{ $product->description }}
                                        </div>
                                    </td>
                                    <td>
                                        <div class="product-author">{{ $product->author_name }}</div>
                                    </td>
                                    <td>
                                        <div class="product-price">{{ number_format($product->price, 2) }} د.م</div>
                                    </td>
                                    <td>{{ $product->page_num ?? '-' }}</td>
                                    <td>{{ $product->language ?? '-' }}</td>
                                    <td>{{ $product->isbn ?? '-' }}</td>
                                    <td>
                                        <div class="action-buttons">
                                            <button 
                                                class="btn-action btn-view" 
                                                onclick="viewProduct({{ $product->id }})"
                                                title="عرض التفاصيل"
                                            >
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button 
                                                class="btn-action btn-edit" 
                                                onclick="editProduct({{ $product->id }})"
                                                title="تعديل"
                                            >
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button 
                                                class="btn-action btn-delete" 
                                                onclick="deleteProduct({{ $product->id }})"
                                                title="حذف"
                                            >
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="10">
                                        <div class="empty-state">
                                            <i class="fas fa-inbox"></i>
                                            <p>لا توجد منتجات</p>
                                        </div>
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pagination -->
                @if($products instanceof \Illuminate\Pagination\Paginator || $products instanceof \Illuminate\Pagination\LengthAwarePaginator)
                <nav>
                    {{ $products->links('pagination::bootstrap-4') }}
                </nav>
                @endif
            </main>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus-circle me-2"></i>إضافة منتج جديد
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="addProductForm" action="{{ route('admin.product.add') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">اسم المنتج</label>
                                    <input type="text" class="form-control" name="productName" id="productName" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">المؤلف</label>
                                    <input type="text" class="form-control" name="productauthor" id="productauthor" required autocomplete="off">
                                    <input type="hidden" name="productauthor_id" id="productauthor_id">
                                    <small class="text-muted small d-block" id="productauthor_hint"></small>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">الوصف</label>
                            <textarea class="form-control" name="productDescription" id="productDescription" rows="3" required></textarea>
                            <button type="button" class="btn btn-outline-secondary btn-sm mt-1" id="addRewriteBtn">
                                <i class="fas fa-magic me-1"></i>إعادة صياغة (SEO)
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-sm mt-1" id="addEnrichBtn">
                                <i class="fas fa-cloud-download-alt me-1"></i>إثراء من API
                            </button>
                            <div class="enrich-panel" id="addEnrichPanel"></div>
                            <input type="hidden" name="description_rewritten" id="addRewrittenFlag" value="0">
                            <input type="hidden" name="original_description" id="addOriginalDesc" value="">
                            <input type="hidden" name="image_url" id="addImageUrl" value="">
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">السعر</label>
                                    <input type="number" class="form-control" name="productPrice" id="productPrice" step="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">عدد الصفحات</label>
                                    <input type="number" class="form-control" name="productNumPages" id="productNumPages" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">اللغة</label>
                                    <select name="productLanguage"id="productLanguage" class="form-select"  required>
                                        @foreach(App\Models\Book::LANGUAGES as $lang)
                                            <option value="{{ $lang }}">{{ ucfirst($lang) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">ISBN</label>
                                    <input type="text" class="form-control" name="productIsbn" id="productIsbn" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">دار النشر</label>
                                    <input type="text" class="form-control" name="ProductPublishingHouse" id="ProductPublishingHouse" required autocomplete="off">
                                    <input type="hidden" name="ProductPublishingHouse_id" id="ProductPublishingHouse_id">
                                    <small class="text-muted small d-block" id="ProductPublishingHouse_hint"></small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">الكمية </label>
                                    <input type="text" class="form-control" id="productQuantity" name="productQuantity" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label class="form-label">السلسلة <small class="text-muted">(اختياري)</small></label>
                                    <select name="series_id" id="productSeriesId" class="form-select">
                                        <option value="">— بدون سلسلة —</option>
                                        @foreach($allSeries ?? [] as $s)
                                            <option value="{{ $s->id }}">{{ $s->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">رقم الجزء</label>
                                    <input type="number" class="form-control" name="volume_number" id="productVolumeNumber" min="1" placeholder="مثال: 1">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">الفئات <small class="text-muted">(اختر واحدة أو أكثر)</small></label>
                                    <div class="cat-suggest-bar mb-1 d-flex align-items-center gap-2 flex-wrap">
                                        <button type="button" class="btn btn-outline-success btn-sm" id="addSuggestCatBtn">
                                            <i class="fas fa-lightbulb me-1"></i>اقترح التصنيف
                                        </button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" id="addSuggestCatAiBtn" title="اقتراح بالذكاء الاصطناعي (يستهلك رصيد API)">
                                            <i class="fas fa-magic me-1"></i>بالذكاء الاصطناعي
                                        </button>
                                        <small class="text-muted cat-suggest-status" id="addSuggestCatStatus"></small>
                                    </div>
                                    <div class="category-checkbox-list" style="max-height: 200px; overflow-y: auto; border: 1px solid var(--color-border); border-radius: 6px; padding: 8px;">
                                        @foreach ($categories as $cat)
                                            @if($cat->parent_id == null)
                                                <div style="font-weight: bold; margin-top: 4px;">
                                                    <label class="d-flex align-items-center gap-2">
                                                        <input type="checkbox" name="categories[]" value="{{ $cat->id }}" class="form-check-input add-category-cb">
                                                        <input type="radio" name="primary_category_id" value="{{ $cat->id }}" class="form-check-input add-primary-radio" style="display:none;">
                                                        {{ $cat->name }}
                                                    </label>
                                                </div>
                                                @foreach($cat->children as $child)
                                                    <div style="padding-right: 20px;">
                                                        <label class="d-flex align-items-center gap-2">
                                                            <input type="checkbox" name="categories[]" value="{{ $child->id }}" class="form-check-input add-category-cb">
                                                            <input type="radio" name="primary_category_id" value="{{ $child->id }}" class="form-check-input add-primary-radio" style="display:none;">
                                                            ── {{ $child->name }}
                                                        </label>
                                                    </div>
                                                @endforeach
                                            @endif
                                        @endforeach
                                    </div>
                                    <small class="text-muted mt-1 d-block add-primary-hint" style="display:none !important;">⭐ الفئة الأولى المحددة ستكون الرئيسية. اضغط الدائرة لتغييرها.</small>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">صورة المنتج</label>
                            <input type="file" class="form-control" name="productImage" id="productImage" accept="image/*" required>
                            <small class="text-muted">الصيغ المدعومة: JPG, PNG, GIF (الحد الأقصى 5MB)</small>
                            <!-- Crop preview: the visible area is exactly what gets saved -->
                            <div class="mt-2 d-none" id="addCropBox">
                                <div class="d-flex justify-content-center align-items-center" style="height:240px;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
                                    <div id="addCropWrap" style="position:relative;overflow:hidden;"><img id="addCropImg" alt="" style="position:absolute;top:0;left:0;max-width:none;"></div>
                                </div>
                                <div class="d-flex align-items-center gap-2 mt-2">
                                    <label class="form-label m-0 small" style="min-width:72px">قصّ العرض</label>
                                    <input type="range" class="form-range" id="addZoomW" min="100" max="250" step="5" value="100">
                                    <span class="small text-muted text-center" id="addZoomWVal" style="min-width:42px">100%</span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <label class="form-label m-0 small" style="min-width:72px">قصّ الارتفاع</label>
                                    <input type="range" class="form-range" id="addZoomH" min="100" max="250" step="5" value="100">
                                    <span class="small text-muted text-center" id="addZoomHVal" style="min-width:42px">100%</span>
                                </div>
                            </div>
                            <input type="hidden" name="image_zoom_w" id="addZoomWInput" value="1">
                            <input type="hidden" name="image_zoom_h" id="addZoomHInput" value="1">
                        </div>

                        <!-- SEO override fields (optional). Empty = use auto-generated MetaBuilder fallback. -->
                        <div class="accordion mb-3" id="addSeoAccordion">
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#addSeoCollapse">
                                        <i class="fas fa-search me-2"></i>إعدادات SEO <span class="text-muted ms-2 small">(اختياري — اتركه فارغاً للتوليد التلقائي)</span>
                                    </button>
                                </h2>
                                <div id="addSeoCollapse" class="accordion-collapse collapse" data-bs-parent="#addSeoAccordion">
                                    <div class="accordion-body">
                                        <div class="mb-3">
                                            <label class="form-label">عنوان SEO <small class="text-muted">(الحد الأقصى 70 حرف)</small></label>
                                            <input type="text" class="form-control" name="meta_title" id="addMetaTitle" maxlength="70">
                                            <small class="text-muted">يظهر كعنوان نتيجة البحث في Google</small>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">وصف SEO <small class="text-muted">(الحد الأقصى 160 حرف)</small></label>
                                            <textarea class="form-control" name="meta_description" id="addMetaDescription" rows="2" maxlength="160"></textarea>
                                            <small class="text-muted">يظهر تحت العنوان في نتائج البحث</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>حفظ التعديلات
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Product Modal -->
    <div class="modal fade" id="viewProductModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-book me-2"></i>تفاصيل المنتج
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewProductContent">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">جاري التحميل...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Edit Product Modal -->
    <div class="modal fade" id="editProductModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>تعديل المنتج
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="editProductForm" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <input type="hidden" id="productId">

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">اسم المنتج</label>
                                    <input type="text" class="form-control" id="editProductName" name="title" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">المؤلف</label>
                                    <input type="text" class="form-control" id="editAuthor" name="author" required autocomplete="off">
                                    <input type="hidden" name="author_id" id="editAuthor_id">
                                    <small class="text-muted small d-block" id="editAuthor_hint"></small>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">الوصف</label>
                            <textarea class="form-control" id="editProductDescription" name="description" rows="3" required></textarea>
                            <button type="button" class="btn btn-outline-secondary btn-sm mt-1" id="editRewriteBtn">
                                <i class="fas fa-magic me-1"></i>إعادة صياغة (SEO)
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-sm mt-1" id="editEnrichBtn">
                                <i class="fas fa-cloud-download-alt me-1"></i>إثراء من API
                            </button>
                            <div class="enrich-panel" id="editEnrichPanel"></div>
                            <input type="hidden" name="description_rewritten" id="editRewrittenFlag" value="0">
                            <input type="hidden" name="original_description" id="editOriginalDesc" value="">
                            <input type="hidden" name="image_url" id="editImageUrl" value="">
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">السعر</label>
                                    <input type="number" class="form-control" id="editProductPrice" name="price" step="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">عدد الصفحات</label>
                                    <input type="number" class="form-control" id="editProductPageNum" name="page_num" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    
                                    <label class="form-label">اللغة</label>
                                    <select name="language" id="editProductLanguage" class="form-select"  required>
                                        @foreach(App\Models\Book::LANGUAGES as $lang)
                                            <option value="{{ $lang }}">{{ ucfirst($lang) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">ISBN</label>
                                    <input type="text" class="form-control" id="editProductISBN" name="isbn" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">دار النشر</label>
                                    {{-- Optional (the server allows none): a book without a publisher
                                         gets an empty box, no longer the "Unknown Publisher" placeholder. --}}
                                    <input type="text" class="form-control" id="editProductPublishingHouse" name="publishing_house" autocomplete="off">
                                    <input type="hidden" name="publishing_house_id" id="editProductPublishingHouse_id">
                                    <small class="text-muted small d-block" id="editProductPublishingHouse_hint"></small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">الكمية </label>
                                    <input type="text" class="form-control" id="editProductQuantity" name="quantity" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label class="form-label">السلسلة <small class="text-muted">(اختياري)</small></label>
                                    <select name="series_id" id="editSeriesId" class="form-select">
                                        <option value="">— بدون سلسلة —</option>
                                        @foreach($allSeries ?? [] as $s)
                                            <option value="{{ $s->id }}">{{ $s->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">رقم الجزء</label>
                                    <input type="number" class="form-control" name="volume_number" id="editVolumeNumber" min="1" placeholder="مثال: 1">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">الفئات <small class="text-muted">(اختر واحدة أو أكثر)</small></label>
                                    <div class="cat-suggest-bar mb-1 d-flex align-items-center gap-2 flex-wrap">
                                        <button type="button" class="btn btn-outline-success btn-sm" id="editSuggestCatBtn">
                                            <i class="fas fa-lightbulb me-1"></i>اقترح التصنيف
                                        </button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" id="editSuggestCatAiBtn" title="اقتراح بالذكاء الاصطناعي (يستهلك رصيد API)">
                                            <i class="fas fa-magic me-1"></i>بالذكاء الاصطناعي
                                        </button>
                                        <small class="text-muted cat-suggest-status" id="editSuggestCatStatus"></small>
                                    </div>
                                    <div class="category-checkbox-list" style="max-height: 200px; overflow-y: auto; border: 1px solid var(--color-border); border-radius: 6px; padding: 8px;">
                                        @foreach ($categories as $cat)
                                            @if($cat->parent_id == null)
                                                <div style="font-weight: bold; margin-top: 4px;">
                                                    <label class="d-flex align-items-center gap-2">
                                                        <input type="checkbox" name="categories[]" value="{{ $cat->id }}" class="form-check-input edit-category-cb">
                                                        <input type="radio" name="primary_category_id" value="{{ $cat->id }}" class="form-check-input edit-primary-radio" style="display:none;">
                                                        {{ $cat->name }}
                                                    </label>
                                                </div>
                                                @foreach($cat->children as $child)
                                                    <div style="padding-right: 20px;">
                                                        <label class="d-flex align-items-center gap-2">
                                                            <input type="checkbox" name="categories[]" value="{{ $child->id }}" class="form-check-input edit-category-cb">
                                                            <input type="radio" name="primary_category_id" value="{{ $child->id }}" class="form-check-input edit-primary-radio" style="display:none;">
                                                            ── {{ $child->name }}
                                                        </label>
                                                    </div>
                                                @endforeach
                                            @endif
                                        @endforeach
                                    </div>
                                    <small class="text-muted mt-1 d-block edit-primary-hint" style="display:none !important;">⭐ الفئة الأولى المحددة ستكون الرئيسية. اضغط الدائرة لتغييرها.</small>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">صورة المنتج</label>
                            <!-- Crop preview: works on the current image or a newly chosen file;
                                 the visible area is exactly what gets saved -->
                            <div class="mb-2 d-none" id="editCropBox">
                                <div class="d-flex justify-content-center align-items-center" style="height:240px;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
                                    <div id="editCropWrap" style="position:relative;overflow:hidden;"><img id="editProductImagePreview" alt="" style="position:absolute;top:0;left:0;max-width:none;"></div>
                                </div>
                                <div class="d-flex align-items-center gap-2 mt-2">
                                    <label class="form-label m-0 small" style="min-width:72px">قصّ العرض</label>
                                    <input type="range" class="form-range" id="editZoomW" min="100" max="250" step="5" value="100">
                                    <span class="small text-muted text-center" id="editZoomWVal" style="min-width:42px">100%</span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <label class="form-label m-0 small" style="min-width:72px">قصّ الارتفاع</label>
                                    <input type="range" class="form-range" id="editZoomH" min="100" max="250" step="5" value="100">
                                    <span class="small text-muted text-center" id="editZoomHVal" style="min-width:42px">100%</span>
                                </div>
                            </div>
                            <input type="hidden" name="image_zoom_w" id="editZoomWInput" value="1">
                            <input type="hidden" name="image_zoom_h" id="editZoomHInput" value="1">
                            <input type="file" class="form-control" id="editProductImage" name="image" accept="image/*">
                            <small class="text-muted">اترك الحقل فارغاً للاحتفاظ بالصورة الحالية — تحريك أشرطة القصّ يقصّ الصورة الحالية عند الحفظ</small>
                        </div>

                        {{-- Additional images. Uploads immediately via its own
                             endpoints, independent of this form's save. --}}
                        @include('Dashbord_Admin.partials.gallery-panel')

                        <!-- SEO override fields. Populated by editProduct() JS from the product's stored values. -->
                        <div class="accordion mb-3" id="editSeoAccordion">
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#editSeoCollapse">
                                        <i class="fas fa-search me-2"></i>إعدادات SEO <span class="text-muted ms-2 small">(اختياري — اتركه فارغاً للتوليد التلقائي)</span>
                                    </button>
                                </h2>
                                <div id="editSeoCollapse" class="accordion-collapse collapse" data-bs-parent="#editSeoAccordion">
                                    <div class="accordion-body">
                                        <div class="mb-3">
                                            <label class="form-label">عنوان SEO <small class="text-muted">(الحد الأقصى 70 حرف)</small></label>
                                            <input type="text" class="form-control" id="editMetaTitle" name="meta_title" maxlength="70">
                                            <small class="text-muted">يظهر كعنوان نتيجة البحث في Google</small>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">وصف SEO <small class="text-muted">(الحد الأقصى 160 حرف)</small></label>
                                            <textarea class="form-control" id="editMetaDescription" name="meta_description" rows="2" maxlength="160"></textarea>
                                            <small class="text-muted">يظهر تحت العنوان في نتائج البحث</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>حفظ المنتج
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <!-- Enrich picker panel (add/edit product modals) -->
    <style>
        .enrich-panel { display: none; margin-top: 8px; border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px; background: #f9fafb; max-height: 340px; overflow-y: auto; }
        .enrich-panel.open { display: block; }
        .enrich-field { margin-bottom: 10px; }
        .enrich-field .ekey { font-weight: 700; font-size: .85rem; margin-bottom: 4px; }
        .esrc { display: flex; gap: 6px; align-items: flex-start; font-size: .8rem; margin-bottom: 3px; cursor: pointer; }
        .esrc img { max-width: 60px; border-radius: 4px; }
        .esrc-label { font-weight: 600; min-width: 84px; color: #2563eb; }
        .esrc-val { color: #374151; word-break: break-word; }
    </style>
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js" defer></script>
    <script src="{{ asset('js/DashboardProduct.js') }}?v={{ filemtime(public_path('js/DashboardProduct.js')) }}" defer></script>
    <script src="{{ asset('js/admin-book-gallery.js') }}" defer></script>
    <script>
    // Multi-category checkbox/radio logic
    function setupCategoryCheckboxes(prefix) {
        const checkboxes = document.querySelectorAll(`.${prefix}-category-cb`);
        const radios = document.querySelectorAll(`.${prefix}-primary-radio`);
        const hint = document.querySelector(`.${prefix}-primary-hint`);

        checkboxes.forEach(cb => {
            cb.addEventListener('change', function() {
                const radio = this.closest('label').querySelector(`.${prefix}-primary-radio`);
                const checked = document.querySelectorAll(`.${prefix}-category-cb:checked`);

                if (this.checked) {
                    radio.style.display = '';
                    // Auto-select as primary if it's the first checked
                    if (checked.length === 1) {
                        radio.checked = true;
                    }
                } else {
                    radio.style.display = 'none';
                    radio.checked = false;
                    // If unchecked was the primary, auto-select first remaining
                    if (checked.length > 0) {
                        const firstChecked = checked[0];
                        firstChecked.closest('label').querySelector(`.${prefix}-primary-radio`).checked = true;
                    }
                }

                // Show/hide hint
                if (hint) hint.style.cssText = checked.length > 1 ? '' : 'display:none !important;';
            });
        });
    }

    // Initialize both add and edit modal checkbox logic
    setupCategoryCheckboxes('add');
    setupCategoryCheckboxes('edit');

    // ─────────────────────────────────────────────────────────────────────
    // Cover crop sliders (same behaviour as the catalogue-import modal):
    // the preview is a clipping window over the image sized to
    // (displayed / zoom) per axis, uniformly scaled up to fit — exactly the
    // center crop the server saves via ImageService::centerCrop().
    // ─────────────────────────────────────────────────────────────────────
    function initCoverCrop(ids) {
        const img = document.getElementById(ids.img), wrap = document.getElementById(ids.wrap),
              box = document.getElementById(ids.box),
              sw = document.getElementById(ids.sw), sh = document.getElementById(ids.sh),
              swVal = document.getElementById(ids.swVal), shVal = document.getElementById(ids.shVal),
              iw = document.getElementById(ids.iw), ih = document.getElementById(ids.ih);
        const PW = 220, PH = 238;
        function apply() {
            const zw = sw.value / 100, zh = sh.value / 100;
            swVal.textContent = sw.value + '%'; shVal.textContent = sh.value + '%';
            iw.value = zw; ih.value = zh;
            if (!img.naturalWidth) return;
            const r = Math.min(PW / img.naturalWidth, PH / img.naturalHeight);
            const dw = img.naturalWidth * r, dh = img.naturalHeight * r;
            const cw = dw / zw, ch = dh / zh;
            img.style.width = dw + 'px'; img.style.height = dh + 'px';
            img.style.left = (-(dw - cw) / 2) + 'px'; img.style.top = (-(dh - ch) / 2) + 'px';
            wrap.style.width = cw + 'px'; wrap.style.height = ch + 'px';
            const fit = Math.min(PW / cw, PH / ch);
            wrap.style.transform = fit > 1.01 ? 'scale(' + fit + ')' : '';
        }
        sw.addEventListener('input', apply);
        sh.addEventListener('input', apply);
        // Self-arming: whatever code sets the img src (inline or
        // DashboardProduct.js), the box unhides itself once the image loads.
        img.addEventListener('load', () => { box.classList.remove('d-none'); apply(); });
        return {
            setSrc(src) { box.classList.remove('d-none'); img.src = src; apply(); },
            reset() { sw.value = 100; sh.value = 100; apply(); },
            hide() { box.classList.add('d-none'); img.removeAttribute('src'); sw.value = 100; sh.value = 100; iw.value = 1; ih.value = 1; swVal.textContent = shVal.textContent = '100%'; }
        };
    }

    const addCrop = initCoverCrop({ img: 'addCropImg', wrap: 'addCropWrap', box: 'addCropBox',
        sw: 'addZoomW', sh: 'addZoomH', swVal: 'addZoomWVal', shVal: 'addZoomHVal',
        iw: 'addZoomWInput', ih: 'addZoomHInput' });
    const editCrop = initCoverCrop({ img: 'editProductImagePreview', wrap: 'editCropWrap', box: 'editCropBox',
        sw: 'editZoomW', sh: 'editZoomH', swVal: 'editZoomWVal', shVal: 'editZoomHVal',
        iw: 'editZoomWInput', ih: 'editZoomHInput' });
    window._editCrop = editCrop; // used by the editProduct() populate below

    document.getElementById('productImage').addEventListener('change', function () {
        const f = this.files[0];
        if (f) {
            const u = document.getElementById('addImageUrl');
            if (u) u.value = ''; // a chosen file beats a picked URL
            addCrop.reset();
            addCrop.setSrc(URL.createObjectURL(f));
        } else addCrop.hide();
    });

    // ─────────────────────────────────────────────────────────────────────
    // AI SEO rewrite (same DescriptionRewriteService as the catalogue-import
    // screen). Replaces the textarea text; the hidden flag + original are
    // sent on save so the nightly rewrite cron skips the book.
    // ─────────────────────────────────────────────────────────────────────
    function initSeoRewrite(o) {
        const btn = document.getElementById(o.btn), desc = document.getElementById(o.desc),
              flag = document.getElementById(o.flag), orig = document.getElementById(o.orig);
        btn.addEventListener('click', async () => {
            const text = desc.value.trim();
            if (!text) { alert('لا يوجد وصف لإعادة صياغته.'); return; }
            const old = btn.innerHTML;
            btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>جارٍ إعادة الصياغة…';
            try {
                const res = await csrfFetch('{{ route('admin.products.rewrite-description') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        name: (document.getElementById(o.name) || {}).value || '',
                        author: (document.getElementById(o.author) || {}).value || '',
                        description: text,
                        language: (document.getElementById(o.lang) || {}).value || ''
                    })
                });
                const data = await res.json();
                if (data.success) {
                    if (flag.value !== '1') orig.value = text; // keep the first original
                    desc.value = data.description;
                    flag.value = '1';
                } else {
                    alert(data.message || 'فشلت إعادة الصياغة');
                }
            } catch (e) {
                alert('فشل الاتصال بالخادم');
            }
            btn.disabled = false; btn.innerHTML = old;
        });
        return { reset() { flag.value = '0'; orig.value = ''; } };
    }
    const addRewrite = initSeoRewrite({ btn: 'addRewriteBtn', desc: 'productDescription', flag: 'addRewrittenFlag', orig: 'addOriginalDesc', name: 'productName', author: 'productauthor', lang: 'productLanguage' });
    const editRewrite = initSeoRewrite({ btn: 'editRewriteBtn', desc: 'editProductDescription', flag: 'editRewrittenFlag', orig: 'editOriginalDesc', name: 'editProductName', author: 'editAuthor', lang: 'editProductLanguage' });

    // ─────────────────────────────────────────────────────────────────────
    // Enrich from APIs (same EnrichPreviewService as the import screens):
    // fetch every source's value per field, let the admin pick, apply into
    // the form. A picked cover goes into the hidden image_url input (the
    // server downloads it on save, honoring the crop sliders) and shows in
    // the crop preview immediately.
    // ─────────────────────────────────────────────────────────────────────
    function initEnrich(o) {
        const btn = document.getElementById(o.btn), panel = document.getElementById(o.panel);
        const LABELS = { description: 'الوصف', image: 'الصورة', page_num: 'الصفحات', publisher: 'الناشر', language: 'اللغة', isbn: 'ISBN' };
        const escE = s => (s ?? '').toString().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        const val = id => (document.getElementById(id) || {}).value || '';

        btn.addEventListener('click', async () => {
            const old = btn.innerHTML;
            btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>جارٍ البحث…';
            try {
                const res = await csrfFetch('{{ route('admin.products.enrich-preview') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ name: val(o.name), author: val(o.author), isbn: val(o.isbn), language: val(o.lang) })
                });
                const data = await res.json();
                if (!data.success) { alert(data.message || 'فشل الإثراء'); }
                else if (!data.found) { alert('لم يتم العثور على بيانات في أي مصدر'); }
                else {
                    const f = data.fields;
                    let rows = '';
                    for (const key in f) {
                        let optsHtml = '';
                        f[key].forEach((op, i) => {
                            const preview = key === 'image'
                                ? `<img src="${escE(op.value)}" alt="">`
                                : escE(String(op.value).slice(0, 140));
                            optsHtml += `<label class="esrc"><input type="radio" name="${o.panel}_${key}" data-idx="${i}" ${i === 0 ? 'checked' : ''}>
                                <span class="esrc-label">${escE(op.label)}</span><span class="esrc-val">${preview}</span></label>`;
                        });
                        optsHtml += `<label class="esrc"><input type="radio" name="${o.panel}_${key}" data-idx="-1">
                            <span class="esrc-label">تجاهل</span></label>`;
                        rows += `<div class="enrich-field"><div class="ekey">${LABELS[key] || key}</div>${optsHtml}</div>`;
                    }
                    panel.dataset.fields = JSON.stringify(f);
                    rows += `<button type="button" class="btn btn-primary btn-sm mt-1" data-apply="1">تطبيق المحدد</button>
                        <div style="font-size:.72rem;color:#6b7280;margin-top:4px">المصادر: ${escE((data.sources || []).join('، ')) || '—'}</div>`;
                    panel.innerHTML = rows;
                    panel.classList.add('open');
                }
            } catch (e) {
                alert('فشل الاتصال بالخادم');
            }
            btn.disabled = false; btn.innerHTML = old;
        });

        panel.addEventListener('click', (e) => {
            if (!e.target.closest('[data-apply]')) return;
            const f = JSON.parse(panel.dataset.fields || '{}');
            for (const key in f) {
                const checked = panel.querySelector(`input[name="${o.panel}_${key}"]:checked`);
                if (!checked) continue;
                const idx = parseInt(checked.dataset.idx, 10);
                if (isNaN(idx) || idx < 0 || !f[key][idx]) continue; // تجاهل
                const v = f[key][idx].value;
                if (key === 'description') document.getElementById(o.desc).value = v;
                else if (key === 'page_num') document.getElementById(o.pages).value = v;
                else if (key === 'isbn') document.getElementById(o.isbn).value = v;
                else if (key === 'publisher') {
                    document.getElementById(o.publisher).value = v;
                    const pubId = document.getElementById(o.publisherId);
                    if (pubId) pubId.value = ''; // rebind/firstOrCreate by name on save
                }
                else if (key === 'language') {
                    const sel = document.getElementById(o.lang);
                    if (sel && [...sel.options].some(x => x.value === v)) sel.value = v;
                }
                else if (key === 'image') {
                    document.getElementById(o.imgUrl).value = v;
                    const fileInput = document.getElementById(o.fileInput);
                    if (fileInput) {
                        fileInput.value = '';       // URL replaces any chosen file
                        fileInput.required = false; // picked URL satisfies the cover requirement
                    }
                    o.crop.reset();
                    o.crop.setSrc(v); // CSP already allowlists the enrich hosts
                }
            }
            panel.classList.remove('open');
        });

        return { reset() {
            panel.classList.remove('open');
            panel.innerHTML = '';
            document.getElementById(o.imgUrl).value = '';
            const fileInput = document.getElementById(o.fileInput);
            if (fileInput && o.fileRequiredDefault) fileInput.required = true;
        } };
    }

    const addEnrich = initEnrich({ btn: 'addEnrichBtn', panel: 'addEnrichPanel',
        name: 'productName', author: 'productauthor', isbn: 'productIsbn', lang: 'productLanguage',
        desc: 'productDescription', pages: 'productNumPages',
        publisher: 'ProductPublishingHouse', publisherId: 'ProductPublishingHouse_id',
        imgUrl: 'addImageUrl', fileInput: 'productImage', fileRequiredDefault: true, crop: addCrop });
    const editEnrich = initEnrich({ btn: 'editEnrichBtn', panel: 'editEnrichPanel',
        name: 'editProductName', author: 'editAuthor', isbn: 'editProductISBN', lang: 'editProductLanguage',
        desc: 'editProductDescription', pages: 'editProductPageNum',
        publisher: 'editProductPublishingHouse', publisherId: 'editProductPublishingHouse_id',
        imgUrl: 'editImageUrl', fileInput: 'editProductImage', crop: editCrop });

    // ─────────────────────────────────────────────────────────────────────
    // Category suggestion: pre-check a category from title+description+language
    // + API subjects (local, free) or Claude (ai, opt-in). Admin confirms.
    function initCategorySuggest(o) {
        const prefix = o.prefix;
        const btn = document.getElementById(o.btn);
        const aiBtn = document.getElementById(o.aiBtn);
        const status = document.getElementById(o.status);
        const val = id => (document.getElementById(id) || {}).value || '';

        function applyIds(ids, primaryId) {
            let firstCb = null;
            (ids || []).forEach(id => {
                const cb = document.querySelector(`.${prefix}-category-cb[value="${id}"]`);
                if (!cb) return;
                if (!cb.checked) { cb.checked = true; cb.dispatchEvent(new Event('change', { bubbles: true })); }
                if (!firstCb) firstCb = cb;
            });
            const pid = primaryId || (ids && ids[0]);
            if (pid) {
                const radio = document.querySelector(`.${prefix}-primary-radio[value="${pid}"]`);
                if (radio) { radio.style.display = ''; radio.checked = true; }
            }
            if (firstCb) {
                const label = firstCb.closest('label');
                if (label) {
                    label.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    const orig = label.style.backgroundColor;
                    label.style.transition = 'background-color .3s';
                    label.style.backgroundColor = '#fff3cd';
                    setTimeout(() => { label.style.backgroundColor = orig; }, 1600);
                }
            }
        }

        async function run(mode, srcBtn) {
            const old = srcBtn.innerHTML;
            btn.disabled = true; if (aiBtn) aiBtn.disabled = true;
            srcBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>جارٍ الاقتراح…';
            status.textContent = '';
            try {
                const res = await csrfFetch('{{ route('admin.products.suggest-category') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        name: val(o.name), author: val(o.author), isbn: val(o.isbn),
                        description: val(o.desc), language: val(o.lang), mode: mode
                    })
                });
                const data = await res.json();
                if (!data.success) { status.textContent = data.message || 'تعذّر الاقتراح'; }
                else if (!data.matched || !(data.category_ids || []).length) { status.textContent = 'لم يُعثر على تصنيف مناسب — اختر يدويًا'; }
                else {
                    applyIds(data.category_ids, data.primary_category_id);
                    status.textContent = 'تم الاقتراح ✓' + (data.matched_name ? ' — ' + data.matched_name : '');
                }
            } catch (e) {
                status.textContent = 'فشل الاتصال بالخادم';
            }
            srcBtn.innerHTML = old;
            btn.disabled = false; if (aiBtn) aiBtn.disabled = false;
        }

        btn.addEventListener('click', () => run('local', btn));
        if (aiBtn) aiBtn.addEventListener('click', () => run('ai', aiBtn));
    }

    initCategorySuggest({ prefix: 'add', btn: 'addSuggestCatBtn', aiBtn: 'addSuggestCatAiBtn', status: 'addSuggestCatStatus',
        name: 'productName', author: 'productauthor', isbn: 'productIsbn', desc: 'productDescription', lang: 'productLanguage' });
    initCategorySuggest({ prefix: 'edit', btn: 'editSuggestCatBtn', aiBtn: 'editSuggestCatAiBtn', status: 'editSuggestCatStatus',
        name: 'editProductName', author: 'editAuthor', isbn: 'editProductISBN', desc: 'editProductDescription', lang: 'editProductLanguage' });

    document.getElementById('addProductModal').addEventListener('show.bs.modal', () => { addCrop.hide(); addRewrite.reset(); addEnrich.reset(); });

    document.getElementById('editProductImage').addEventListener('change', function () {
        const f = this.files[0];
        if (f) {
            document.getElementById('editImageUrl').value = ''; // a chosen file beats a picked URL
            editCrop.reset();
            editCrop.setSrc(URL.createObjectURL(f));
        }
    });
    // Fresh sliders + empty file input + rewrite/enrich state every time the edit modal opens.
    document.getElementById('editProductModal').addEventListener('show.bs.modal', () => {
        document.getElementById('editProductImage').value = '';
        editCrop.reset();
        editRewrite.reset();
        editEnrich.reset();
    });

    // Override editProduct to also populate categories
    const _originalEditProduct = window.editProduct;
    window.editProduct = function(productId) {
        // Reset edit checkboxes
        document.querySelectorAll('.edit-category-cb').forEach(cb => { cb.checked = false; });
        document.querySelectorAll('.edit-primary-radio').forEach(r => { r.checked = false; r.style.display = 'none'; });

        // Fetch product with categories and populate. The API returns {success, data: {...}}
        // so we unwrap data before reading fields.
        fetch(`/admin/products/api/${productId}`, {
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(res => {
            const product = res.data || res;
            document.getElementById('productId').value = product.id;
            document.getElementById('editProductName').value = product.title;
            // Empty, not a placeholder, without an author or publisher: the
            // endpoint sends null so a save never stores "Unknown ..." as a name.
            document.getElementById('editAuthor').value = product.author_name || '';
            document.getElementById('editAuthor_id').value = product.author_id || '';
            document.getElementById('editProductDescription').value = product.description;
            document.getElementById('editProductPrice').value = product.price;
            document.getElementById('editProductPageNum').value = product.page_num;
            document.getElementById('editProductLanguage').value = product.language;
            document.getElementById('editProductISBN').value = product.isbn;
            document.getElementById('editProductPublishingHouse').value = product.publishing_house_name || '';
            document.getElementById('editProductPublishingHouse_id').value = product.publishing_house_id || '';
            document.getElementById('editProductQuantity').value = product.quantity;
            document.getElementById('editSeriesId').value = product.series_id || '';
            document.getElementById('editVolumeNumber').value = product.volume_number || '';
            document.getElementById('editMetaTitle').value = product.meta_title || '';
            document.getElementById('editMetaDescription').value = product.meta_description || '';

            // Refresh autocomplete hints to reflect the just-populated bound IDs.
            if (window._editAuthorAC) window._editAuthorAC.refreshHint();
            if (window._editPubAC)    window._editPubAC.refreshHint();

            document.getElementById('editProductImage').value = '';
            if (product.image) {
                window._editCrop.reset();
                window._editCrop.setSrc(`/${product.image}`);
            } else {
                window._editCrop.hide();
            }

            // Populate categories from pivot
            if (product.categories) {
                product.categories.forEach(cat => {
                    const cb = document.querySelector(`.edit-category-cb[value="${cat.id}"]`);
                    if (cb) {
                        cb.checked = true;
                        const radio = cb.closest('label').querySelector('.edit-primary-radio');
                        radio.style.display = '';
                        if (cat.pivot && cat.pivot.is_primary) {
                            radio.checked = true;
                        }
                    }
                });
                // If no primary was set from pivot, default to category_id
                if (!document.querySelector('.edit-primary-radio:checked') && product.category_id) {
                    const fallback = document.querySelector(`.edit-category-cb[value="${product.category_id}"]`);
                    if (fallback) {
                        fallback.checked = true;
                        const radio = fallback.closest('label').querySelector('.edit-primary-radio');
                        radio.style.display = '';
                        radio.checked = true;
                    }
                }
                // Show hint if multiple
                const hint = document.querySelector('.edit-primary-hint');
                const checked = document.querySelectorAll('.edit-category-cb:checked');
                if (hint) hint.style.cssText = checked.length > 1 ? '' : 'display:none !important;';
            }

            // Point the gallery panel at this product. Called here, not from a
            // show.bs.modal handler, because .show() runs after this and would
            // race the in-flight fetch; load() clears and has its own guard.
            if (window.bookGallery) window.bookGallery.load(product.id);

            new bootstrap.Modal(document.getElementById('editProductModal')).show();
        })
        .catch(err => { console.error('Error:', err); alert('فشل في تحميل بيانات المنتج'); });
    };

    // ─────────────────────────────────────────────────────────────────────
    // Author + Publisher autocomplete with hidden ID binding.
    // Prevents duplicate Author / PublishingHouse rows when admin types a
    // name that matches an existing row with different casing/spacing.
    // ─────────────────────────────────────────────────────────────────────
    function setupAutocomplete({ inputId, idInputId, hintId, endpoint, subKey }) {
        var input = document.getElementById(inputId);
        var idInput = document.getElementById(idInputId);
        var hint  = hintId ? document.getElementById(hintId) : null;
        if (!input || !idInput) return null;

        var wrapper = input.parentElement;
        if (getComputedStyle(wrapper).position === 'static') wrapper.style.position = 'relative';
        var list = document.createElement('ul');
        list.className = 'list-group position-absolute w-100 shadow-sm';
        list.style.cssText = 'display:none;z-index:1050;top:100%;max-height:260px;overflow-y:auto;';
        wrapper.appendChild(list);

        var debounceTimer, currentAbort;
        function hideList() { list.style.display = 'none'; list.innerHTML = ''; }
        function render(items) {
            if (!items.length) return hideList();
            list.innerHTML = items.map(function (a) {
                var sub = subKey && a[subKey] ? ' <span class="text-muted small">(' + a[subKey] + ')</span>' : '';
                return '<li class="list-group-item list-group-item-action" style="cursor:pointer" data-name="' + a.name.replace(/"/g, '&quot;') + '" data-id="' + a.id + '">' + a.name + sub + '</li>';
            }).join('');
            list.style.display = '';
        }
        function updateHint() {
            if (!hint) return;
            hint.innerHTML = idInput.value
                ? '<i class="fas fa-link text-success"></i> مرتبط بـ #' + idInput.value
                : '';
        }
        updateHint();
        input.addEventListener('input', function () {
            idInput.value = '';
            updateHint();
            var q = input.value.trim();
            clearTimeout(debounceTimer);
            if (q.length < 2) return hideList();
            debounceTimer = setTimeout(function () {
                if (currentAbort) currentAbort.abort();
                currentAbort = new AbortController();
                fetch(endpoint + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, signal: currentAbort.signal })
                    .then(function (r) { return r.ok ? r.json() : []; })
                    .then(render).catch(function () {});
            }, 200);
        });
        list.addEventListener('mousedown', function (e) {
            var li = e.target.closest('li[data-name]');
            if (!li) return;
            e.preventDefault();
            input.value = li.dataset.name;
            idInput.value = li.dataset.id;
            updateHint();
            hideList();
        });
        input.addEventListener('blur',    function () { setTimeout(hideList, 150); });
        input.addEventListener('keydown', function (e) { if (e.key === 'Escape') hideList(); });

        return { refreshHint: updateHint };
    }

    setupAutocomplete({ inputId: 'productauthor',           idInputId: 'productauthor_id',           hintId: 'productauthor_hint',           endpoint: '{{ route('admin.search.authors') }}',     subKey: 'nationality' });
    setupAutocomplete({ inputId: 'ProductPublishingHouse',  idInputId: 'ProductPublishingHouse_id',  hintId: 'ProductPublishingHouse_hint',  endpoint: '{{ route('admin.search.publishers') }}',  subKey: 'country' });
    window._editAuthorAC = setupAutocomplete({ inputId: 'editAuthor',              idInputId: 'editAuthor_id',              hintId: 'editAuthor_hint',              endpoint: '{{ route('admin.search.authors') }}',     subKey: 'nationality' });
    window._editPubAC    = setupAutocomplete({ inputId: 'editProductPublishingHouse', idInputId: 'editProductPublishingHouse_id', hintId: 'editProductPublishingHouse_hint', endpoint: '{{ route('admin.search.publishers') }}',  subKey: 'country' });
    </script>
</body>
</html>
                        

   