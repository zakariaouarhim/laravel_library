<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>استيراد من الكتالوج المرجعي</title>
    <link rel="stylesheet" href="{{ asset('css/sidebardaschboard.css') }}">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: #f0f2f5; color: #1a1a2e; padding: 20px; }
        a { color: inherit; }

        .header { text-align: center; margin-bottom: 24px; }
        .header h1 { font-size: 1.6rem; margin-bottom: 10px; }
        .progress-bar { width: 100%; max-width: 700px; height: 8px; background: #e5e7eb; border-radius: 4px; margin: 0 auto 14px; overflow: hidden; }
        .progress-fill { height: 100%; background: #16a34a; transition: width 0.3s; }
        .stats { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; margin-bottom: 16px; }
        .stat { background: #fff; padding: 8px 16px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,.1); font-size: .9rem; }
        .stat strong { color: #2563eb; }

        .toolbar { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-bottom: 12px; align-items: center; }
        .toolbar input[type=search] { padding: 8px 14px; border: 1px solid #d1d5db; border-radius: 6px; min-width: 240px; }
        .toolbar select { padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; }
        .toolbar .chk { display: flex; align-items: center; gap: 5px; font-size: .85rem; background: #fff; padding: 7px 12px; border: 1px solid #d1d5db; border-radius: 6px; cursor: pointer; }
        .filters button { padding: 8px 16px; border: 1px solid #d1d5db; border-radius: 6px; cursor: pointer; background: #fff; margin: 0 3px; }
        .filters button.active { background: #2563eb; color: #fff; border-color: #2563eb; }

        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 360px), 1fr)); gap: 20px; max-width: 1500px; margin: 0 auto; }
        .card { background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.08); overflow: hidden; }
        .card.done { opacity: .6; }
        .card.busy { opacity: .5; pointer-events: none; }
        .card-top { display: flex; gap: 14px; padding: 14px; }
        .cover { width: 110px; height: 155px; object-fit: cover; border-radius: 6px; background: #e5e7eb; flex-shrink: 0; }
        .cover.missing { display: flex; align-items: center; justify-content: center; font-size: .7rem; color: #b91c1c; text-align: center; padding: 6px; }
        .info { flex: 1; min-width: 0; }

        .badges { margin-bottom: 6px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: .7rem; font-weight: 600; margin: 0 0 4px 4px; }
        .badge-comp { background: #dbeafe; color: #1d4ed8; }
        .badge-store { background: #fef3c7; color: #92400e; }
        .badge-seo { background: #ecfccb; color: #3f6212; }

        label { font-size: .75rem; color: #6b7280; font-weight: 600; display: block; margin-top: 8px; }
        .field { width: 100%; padding: 6px 8px; border: 1px solid #e5e7eb; border-radius: 4px; font-size: .88rem; margin-top: 3px; font-family: inherit; }
        .field:focus { border-color: #2563eb; outline: none; box-shadow: 0 0 0 2px rgba(37,99,235,.2); }
        textarea.field { resize: vertical; min-height: 56px; }
        .row2 { display: flex; gap: 8px; }
        .row2 > div { flex: 1; }

        .cat-summary { margin-top: 10px; font-size: .82rem; }
        .cat-summary b { color: #1d4ed8; }
        .edit-details { margin-top: 8px; width: 100%; padding: 7px; border: 1px solid #c7d2fe; background: #eef2ff; color: #1d4ed8; border-radius: 6px; font-weight: 700; cursor: pointer; }
        .edit-details:hover { background: #e0e7ff; }

        .actions { display: flex; gap: 8px; padding: 12px 14px; border-top: 1px solid #f3f4f6; }
        .btn { flex: 1; padding: 9px; border: none; border-radius: 6px; font-size: .9rem; font-weight: 700; cursor: pointer; }
        .btn-approve { background: #16a34a; color: #fff; }
        .btn-skip { background: #f3f4f6; color: #6b7280; }
        .status-line { text-align: center; padding: 10px; font-weight: 700; font-size: .9rem; }
        .status-line.imported { color: #16a34a; background: #f0fdf4; }
        .status-line.skipped { color: #dc2626; background: #fef2f2; }
        .status-line a.relink { font-weight: 600; text-decoration: underline; margin-right: 6px; }

        /* "Find this book": our own data first, then the web sources. */
        .find-btn { padding: 7px 14px; border: 1px solid #c7d2fe; background: #eef2ff; color: #1d4ed8; border-radius: 6px; font-weight: 700; cursor: pointer; font-size: .85rem; font-family: inherit; }
        .find-btn:hover { background: #e0e7ff; }
        .find-btn.big { margin-top: 14px; padding: 11px 22px; font-size: .95rem; }
        .find-step { border-top: 1px solid #eef0f3; padding: 14px 0 0; margin-top: 14px; }
        .find-step:first-child { border-top: none; padding-top: 0; margin-top: 0; }
        .find-step h4 { font-size: .95rem; margin-bottom: 8px; }
        .find-note { font-size: .82rem; color: #6b7280; margin-bottom: 8px; }
        .find-hit { display: flex; gap: 10px; align-items: center; padding: 8px; border: 1px solid #e5e7eb; border-radius: 8px; margin-bottom: 6px; background: #fff; }
        .find-hit img, .find-hit .ph { width: 38px; height: 54px; object-fit: cover; border-radius: 4px; background: #e5e7eb; flex-shrink: 0; }
        .find-hit .h-main { flex: 1; min-width: 0; font-size: .86rem; }
        .find-hit .h-sub { color: #6b7280; font-size: .76rem; }
        .find-hit a, .find-hit button { font-size: .78rem; font-weight: 700; white-space: nowrap; }
        .find-verdict { padding: 9px 12px; border-radius: 8px; font-size: .86rem; font-weight: 600; margin-bottom: 10px; }
        .fv-store { background: #fef3c7; color: #92400e; }
        .fv-cat { background: #dbeafe; color: #1d4ed8; }
        .fv-none { background: #f0fdf4; color: #15803d; }
        .find-grid { display: flex; gap: 8px; flex-wrap: wrap; }
        .find-grid > div { flex: 1 1 150px; }
        .draft-box { display: flex; gap: 14px; padding: 12px; border: 1px solid #bfdbfe; background: #f8fbff; border-radius: 8px; }
        .draft-box img, .draft-box .ph { width: 92px; height: 132px; object-fit: cover; border-radius: 6px; background: #e5e7eb; flex-shrink: 0; }
        .draft-f { font-size: .84rem; margin-bottom: 3px; }
        .draft-f b { color: #1d4ed8; }
        .draft-src { font-size: .74rem; color: #6b7280; margin-top: 6px; }

        .center { text-align: center; margin: 26px 0; }
        .load-more { padding: 10px 28px; border: none; border-radius: 8px; background: #2563eb; color: #fff; font-weight: 700; cursor: pointer; }
        .empty { text-align: center; padding: 60px 20px; color: #6b7280; }
        .toast { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); background: #1f2937; color: #fff; padding: 10px 18px; border-radius: 8px; opacity: 0; transition: opacity .25s; z-index: 200; max-width: min(92vw, 560px); text-align: center; line-height: 1.45; }
        .toast.show { opacity: 1; }
        /* Warnings must outlast a glance: the book WAS created, but needs a manual fix. */
        .toast.warn { background: #b45309; font-weight: 600; }

        /* Detail modal */
        .overlay { position: fixed; inset: 0; background: rgba(15,23,42,.55); display: none; align-items: flex-start; justify-content: center; padding: 24px; z-index: 100; overflow-y: auto; }
        .overlay.open { display: flex; }
        .modal { background: #fff; border-radius: 14px; width: 100%; max-width: 880px; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
        .modal-head { display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid #eef0f3; }
        .modal-head h3 { font-size: 1.15rem; }
        .modal-head button { border: none; background: none; font-size: 1.6rem; cursor: pointer; color: #6b7280; line-height: 1; }
        .modal-body { padding: 18px 20px; }
        .mgrid { display: flex; gap: 20px; }
        .mleft { width: 200px; flex-shrink: 0; }
        .mright { flex: 1; min-width: 0; }
        /* Zoom preview: .mcover-wrap is a clipping window sized by JS to the
           chosen per-axis center crop — the visible area IS exactly what the
           server saves at approve time (then uniformly scaled up to fit). */
        .mcover-box { width: 100%; height: 270px; display: flex; align-items: center; justify-content: center; background: #f3f4f6; border-radius: 8px; border: 1px solid #e5e7eb; overflow: hidden; }
        .mcover-wrap { position: relative; overflow: hidden; }
        .mcover { position: absolute; top: 0; left: 0; max-width: none; }
        .mzoom-row { display: flex; align-items: center; gap: 8px; margin-top: 8px; }
        .mzoom-row label { margin: 0; min-width: 52px; font-size: .78rem; }
        .mzoom-row input[type=range] { flex: 1; }
        .mzoom-row span { font-size: .8rem; color: #6b7280; min-width: 40px; text-align: center; }
        .mleft .field { margin-top: 10px; }
        .mbtn { display: inline-block; width: 100%; margin-top: 8px; padding: 8px; border: 1px solid #d1d5db; background: #f9fafb; border-radius: 6px; cursor: pointer; font-weight: 600; font-size: .85rem; }
        .mbtn:hover { background: #f1f5f9; }
        .mbtn.ai { background: #faf5ff; border-color: #e9d5ff; color: #7e22ce; }
        .mbtn.api { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
        .desc-tools { display: flex; gap: 8px; margin-top: 6px; }
        .desc-tools .mbtn { margin-top: 0; }

        .enrich-panel { margin-top: 10px; border: 1px solid #bfdbfe; background: #f8fbff; border-radius: 8px; padding: 10px; display: none; }
        .enrich-panel.open { display: block; }
        .enrich-field { padding: 7px 0; border-bottom: 1px dashed #e5e7eb; font-size: .82rem; }
        .enrich-field:last-of-type { border-bottom: none; }
        .enrich-field > .ekey { font-weight: 700; color: #2563eb; margin-bottom: 4px; }
        .esrc { display: flex; gap: 6px; align-items: flex-start; cursor: pointer; margin: 0 0 3px; padding: 2px 4px; border-radius: 5px; color: #1a1a2e; }
        .esrc:hover { background: #eef4ff; }
        .esrc input { margin-top: 3px; }
        .esrc-label { min-width: 84px; font-weight: 600; color: #16a34a; flex-shrink: 0; }
        .esrc-val { color: #374151; overflow: hidden; }
        .esrc img { width: 46px; height: 64px; object-fit: cover; border-radius: 4px; }
        .esrc-ignore .esrc-label { color: #9ca3af; }
        /* How well the sources back a value up: green = 2+ sources agree,
           amber = only one source had it, red = sources disagree. */
        .esrc-agree { border-right: 3px solid #16a34a; }
        .esrc-conflict { border-right: 3px solid #dc2626; }
        .esrc-unverified { border-right: 3px solid #f59e0b; }
        .esrc-badge { font-size: .66rem; font-weight: 700; margin-right: 4px; flex-shrink: 0; }
        .esrc-agree .esrc-badge { color: #16a34a; }
        .esrc-conflict .esrc-badge { color: #dc2626; }
        .esrc-unverified .esrc-badge { color: #b45309; }
        .enrich-legend { font-size: .7rem; color: #6b7280; margin-bottom: 6px; }

        .cat-box { max-height: 260px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 8px; padding: 6px 8px; margin-top: 4px; }
        .cat-row { display: flex; align-items: center; gap: 6px; padding: 1px 0; font-size: .85rem; }
        .cat-row.child { padding-right: 22px; }
        .cat-group { border-bottom: 1px solid #f3f4f6; }
        .cat-group:last-child { border-bottom: none; }
        .cat-parent-row { display: flex; align-items: center; gap: 6px; padding: 6px 0; font-weight: 700; font-size: .85rem; }
        .cat-toggle { width: 14px; text-align: center; color: #6b7280; transition: transform .15s; user-select: none; }
        .cat-parent-row.open .cat-toggle { transform: rotate(90deg); }
        .cat-parent-row.has-kids .cat-toggle, .cat-parent-row.has-kids .cat-pname { cursor: pointer; }
        .cat-pname { flex: 1; }
        .cat-count { color: #16a34a; font-weight: 600; font-size: .76rem; }
        .cat-children { padding: 2px 0 6px; }
        .cat-star { cursor: pointer; color: #d1d5db; font-size: 1rem; width: 18px; text-align: center; }
        .cat-star.primary { color: #f59e0b; }
        .cat-hint { font-size: .72rem; color: #6b7280; margin-top: 4px; }

        .ac-wrap { position: relative; }
        .ac-list { position: absolute; top: 100%; left: 0; right: 0; z-index: 300; background: #fff;
                   border: 1px solid #d1d5db; border-top: none; border-radius: 0 0 6px 6px;
                   max-height: 180px; overflow-y: auto; box-shadow: 0 6px 16px rgba(0,0,0,.12); display: none; }
        .ac-list.open { display: block; }
        .ac-item { padding: 6px 10px; font-size: .85rem; cursor: pointer; }
        .ac-item:hover, .ac-item.active { background: #eef2ff; }
        .ac-item small { color: #6b7280; }

        .modal-foot { display: flex; gap: 10px; padding: 14px 20px; border-top: 1px solid #eef0f3; }
        .modal-foot button { flex: 1; padding: 10px; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; }
        .mf-save { background: #2563eb; color: #fff; }
        .mf-approve { background: #16a34a; color: #fff; }
        .mf-cancel { background: #f3f4f6; color: #6b7280; }

        .main-content {
            margin-right: calc(var(--sidebar-width-expanded) + 12px);
            width: auto;
            transition: margin-right 0.3s ease;
        }
        .main-content.sidebar-collapsed {
            margin-right: calc(var(--sidebar-width-collapsed) + 12px);
        }
        @media (max-width: 768px) {
            body { padding: 12px; }
            .main-content { margin-right: 0; }

            .toolbar input[type=search] { min-width: 0; width: 100%; } /* search on its own row */

            /* Detail modal → full-width stacked sheet */
            .overlay   { padding: 10px; }
            .modal     { max-width: 100%; }
            .modal-head, .modal-foot { padding: 12px 14px; }
            .modal-body { padding: 14px; }
            .mgrid     { flex-direction: column; gap: 14px; } /* cover column on top, fields below */
            .mleft     { width: 100%; }
            .mcover-box { height: 220px; }
            .row2      { flex-wrap: wrap; }      /* 3-up fields wrap instead of crushing */
            .row2 > div { flex: 1 1 120px; }
            .desc-tools, .modal-foot { flex-wrap: wrap; }
        }

        @media (max-width: 420px) {
            .row2 { flex-direction: column; gap: 8px; }
        }
    </style>
</head>
<body>
    @include('Dashbord_Admin.Sidebar')
    <div class="main-content">
    <div class="header">
        <h1>استيراد من الكتالوج المرجعي</h1>
        <div class="progress-bar"><div class="progress-fill" id="progressFill" style="width:0%"></div></div>
        <div class="stats" id="stats"></div>
        <div class="toolbar">
            <input type="search" id="searchBox" placeholder="ابحث بالعنوان أو المؤلف أو ISBN…">
            <select id="fLang">
                <option value="">كل اللغات</option>
                <option value="arabic">العربية</option>
                <option value="french">الفرنسية</option>
                <option value="english">الإنجليزية</option>
                <option value="spanish">الإسبانية</option>
                <option value="german">الألمانية</option>
            </select>
            <select id="fComp">
                <option value="8">الجودة = 8</option>
                <option value="7" selected>الجودة ≥ 7</option>
                <option value="5">الجودة ≥ 5</option>
                <option value="0">كل الجودات</option>
            </select>
            <select id="fSource">
                <option value="">كل المصادر</option>
                <option value="almouggar">Almouggar</option>
                <option value="bod">BooksOnDemand</option>
                <option value="lm">Livremoi</option>
                <option value="ak">أسير الكتب</option>
                <option value="bh">بيت الكتب</option>
                <option value="kt">دار كتاب</option>
                <option value="api">بحث API</option>
            </select>
            <label class="chk"><input type="checkbox" id="fDesc"> بوصف فقط</label>
            <label class="chk"><input type="checkbox" id="fStore" checked> إخفاء المتوفر بالمتجر</label>
            <button type="button" class="find-btn" id="findBtn">🔎 لم تجد الكتاب؟</button>
        </div>
        <div class="toolbar">
            <div class="filters">
                <button class="active" data-status="pending">قيد المراجعة</button>
                <button data-status="imported">مستوردة</button>
                <button data-status="skipped">متخطّاة</button>
                <button data-status="all">الكل</button>
            </div>
        </div>
    </div>

    <div class="grid" id="grid"></div>
    <div class="empty" id="empty" style="display:none;">
        <p>لا توجد عناصر لعرضها.</p>
        <button type="button" class="find-btn big" id="findBtnEmpty">🔎 ابحث عن الكتاب في المتجر والمصادر</button>
    </div>
    <div class="center" id="moreWrap" style="display:none;">
        <button class="load-more" id="loadMore">تحميل المزيد</button>
    </div>
    </div><!-- /.main-content -->
    <div class="toast" id="toast"></div>

    <!-- "Find this book" panel: our own data first, then the web sources -->
    <div class="overlay" id="findOverlay">
      <div class="modal" style="max-width:720px">
        <div class="modal-head">
            <h3>البحث عن كتاب</h3>
            <button type="button" id="fClose">&times;</button>
        </div>
        <div class="modal-body">
            <div class="find-step">
                <h4>١. ابحث في بياناتنا أولًا</h4>
                <div class="find-note">مجاني وفوري — قبل استهلاك المصادر الخارجية.</div>
                <div class="find-grid">
                    <div style="flex:3 1 260px"><input class="field" id="fQuery" placeholder="العنوان أو ISBN"></div>
                    <div><button type="button" class="mbtn" id="fLookup" style="margin-top:0">ابحث</button></div>
                </div>
                <div id="fLocal" style="margin-top:10px"></div>
            </div>
            <div class="find-step" id="fApiStep" style="display:none">
                <h4>٢. ابحث في المصادر الخارجية</h4>
                <div class="find-note">BNF و Google Books و Open Library و Wikipedia. قد يستغرق حتى ٣٠ ثانية.</div>
                <div class="find-grid">
                    <div><label>العنوان</label><input class="field" id="fTitle"></div>
                    <div><label>المؤلف</label><input class="field" id="fAuthor" placeholder="اختياري"></div>
                </div>
                <div class="find-grid" style="margin-top:6px">
                    <div><label>ISBN</label><input class="field" id="fIsbn" placeholder="اختياري — أدقّ نتيجة"></div>
                    <div><label>اللغة</label><select class="field" id="fApiLang">
                        <option value="arabic">العربية</option>
                        <option value="french">الفرنسية</option>
                        <option value="english">الإنجليزية</option>
                        <option value="spanish">الإسبانية</option>
                        <option value="german">الألمانية</option>
                    </select></div>
                </div>
                <button type="button" class="mbtn api" id="fApiGo">ابحث في المصادر</button>
                <div id="fApiStatus" class="find-note" style="margin-top:6px"></div>
            </div>
            <div class="find-step" id="fDraftStep" style="display:none">
                <h4>٣. النتيجة</h4>
                <div class="find-note">أضِفها للمراجعة ثم أكمل التصنيف والسعر والغلاف كالمعتاد.</div>
                <div id="fDraft"></div>
                <button type="button" class="mbtn api" id="fAdopt" style="margin-top:10px">➕ أضِف للمراجعة</button>
            </div>
            <div class="find-note" style="margin-top:14px;border-top:1px solid #eef0f3;padding-top:10px">
                للإضافة الجماعية من ملف CSV: <code dir="ltr">php artisan books:ingest list.csv --language=arabic</code>
            </div>
        </div>
      </div>
    </div>

    <!-- Detail modal -->
    <div class="overlay" id="overlay">
      <div class="modal">
        <div class="modal-head">
            <h3>تحرير التفاصيل</h3>
            <button type="button" id="mClose">&times;</button>
        </div>
        <div class="modal-body">
          <div class="mgrid">
            <div class="mleft">
                <div class="mcover-box">
                    <div class="mcover-wrap" id="mCoverWrap"><img class="mcover" id="mCover" alt=""></div>
                </div>
                <div class="mzoom-row">
                    <label>قصّ العرض</label>
                    <input type="range" id="mZoomW" min="100" max="250" step="5" value="100">
                    <span id="mZoomWVal">100%</span>
                </div>
                <div class="mzoom-row">
                    <label>قصّ الارتفاع</label>
                    <input type="range" id="mZoomH" min="100" max="250" step="5" value="100">
                    <span id="mZoomHVal">100%</span>
                </div>
                <label>تغيير الصورة</label>
                <input type="file" class="field" id="mFile" accept="image/*">
            </div>
            <div class="mright">
                <label>العنوان</label>
                <input class="field" id="mName">
                <div class="row2">
                    <div><label>المؤلف</label>
                        <div class="ac-wrap"><input class="field" id="mAuthor" placeholder="غير معروف" autocomplete="off"><div class="ac-list" id="mAuthorAC"></div></div>
                        <small id="mAuthorHint" style="font-size:.7rem;color:#6b7280"></small>
                    </div>
                    <div><label>ISBN</label><input class="field" id="mIsbn" placeholder="—"></div>
                </div>
                <div class="row2">
                    <div><label>اللغة</label><select class="field" id="mLang"></select></div>
                    <div><label>السعر</label><input class="field" id="mPrice" type="number" step="0.01"></div>
                    <div><label>الكمية</label><input class="field" id="mQty" type="number" min="0" step="1"></div>
                </div>
                <div class="row2">
                    <div><label>دار النشر</label>
                        <div class="ac-wrap"><input class="field" id="mPublisher" placeholder="—" autocomplete="off"><div class="ac-list" id="mPublisherAC"></div></div>
                    </div>
                    <div><label>عدد الصفحات</label><input class="field" id="mPages" type="number" min="0"></div>
                </div>
                <div class="row2">
                    <div style="flex:2"><label>السلسلة <small style="font-weight:400">(اختياري)</small></label>
                        <select class="field" id="mSeries">
                            <option value="">— بدون سلسلة —</option>
                            @foreach($series ?? [] as $s)
                                <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                        {{-- New tab on purpose: the modal is an unsaved working copy, so
                             navigating away in this tab would discard the admin's edits. --}}
                        <small style="font-size:.7rem;color:#6b7280">السلسلة غير موجودة؟
                            <a href="{{ route('admin.series.index') }}" target="_blank" rel="noopener">أضِفها من إدارة السلاسل</a>
                        </small>
                    </div>
                    <div><label>رقم الجزء</label><input class="field" id="mVolume" type="number" min="1" placeholder="مثال: 1"></div>
                </div>

                <label>الوصف</label>
                <textarea class="field" id="mDesc" rows="5"></textarea>
                <div class="desc-tools">
                    <button type="button" class="mbtn api" id="mEnrich">إثراء من API (معاينة)</button>
                    <button type="button" class="mbtn ai" id="mRewrite">إعادة صياغة (SEO)</button>
                </div>
                <div class="enrich-panel" id="mEnrichPanel"></div>

                <label>التصنيفات <small style="font-weight:400">(اختر واحدة أو أكثر؛ النجمة = الفئة الرئيسية)</small></label>
                <div class="desc-tools" style="margin-bottom:6px">
                    <button type="button" class="mbtn" id="mSuggestCat">اقترح التصنيف</button>
                    <button type="button" class="mbtn ai" id="mSuggestCatAi" title="اقتراح بالذكاء الاصطناعي (يستهلك رصيد API)">✨ بالذكاء الاصطناعي</button>
                    <small id="mSuggestCatStatus" style="color:#6b7280"></small>
                </div>
                <div class="cat-box" id="mCats"></div>
                <div class="cat-hint">اضغط اسم الفئة الأمّ لعرض الفئات الفرعية. ⭐ أول فئة تحددها تصبح الرئيسية؛ اضغط النجمة لتغييرها. (اقتراح تلقائي حسب العنوان واللغة)</div>
            </div>
          </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="mf-save" id="mSave">حفظ</button>
            <button type="button" class="mf-approve" id="mApprove">اعتماد وإنشاء</button>
            <button type="button" class="mf-cancel" id="mCancel">إلغاء</button>
        </div>
      </div>
    </div>

    <script src="{{ asset('js/csrf.js') }}"></script>
    <script>
        const CATEGORIES = @json($categories);
        const CAT_BY_ID = {};
        CATEGORIES.forEach(c => CAT_BY_ID[c.id] = c);
        const BASE = '{{ url('admin/catalogue-import') }}';
        const LIST_URL = '{{ route('admin.catalogue-import.list') }}';
        const FIND_URL = '{{ route('admin.catalogue-import.find') }}';
        const API_SEARCH_URL = '{{ route('admin.catalogue-import.api-search') }}';
        const ADOPT_URL = '{{ route('admin.catalogue-import.adopt') }}';
        const SEARCH_AUTHORS = '{{ route('admin.search.authors') }}';
        const SEARCH_PUBLISHERS = '{{ route('admin.search.publishers') }}';
        const LANGS = { arabic: 'العربية', english: 'الإنجليزية', french: 'الفرنسية' };
        // How much the sources back a value up (set by EnrichPreviewService).
        const AGREE_MARK = {
            agree:      { icon: '✓✓', title: 'مصدران أو أكثر متفقان على هذه القيمة' },
            conflict:   { icon: '≠',  title: 'المصادر غير متفقة — تحقّق قبل الاختيار' },
            unverified: { icon: '!',  title: 'مصدر واحد فقط أورد هذه القيمة' },
        };

        let status = 'pending';
        let page = 1;
        let q = '';
        let filters = { language: '', min_completeness: '7', has_description: false, hide_in_store: true, source: '' };
        let loading = false;
        const STATE = {};            // id -> item object (mutable working copy)

        const grid = document.getElementById('grid');
        const empty = document.getElementById('empty');
        const moreWrap = document.getElementById('moreWrap');

        function esc(s) {
            return (s ?? '').toString().replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }
        function langOptions(selected) {
            return Object.entries(LANGS).map(([v, l]) =>
                `<option value="${v}" ${v === selected ? 'selected' : ''}>${l}</option>`
            ).join('');
        }
        // Cover: an admin-replaced webp lives under public/; otherwise the remote catalogue cover.
        function imgSrc(b) {
            if (b._customImage) return `/${b._customImage}${b._imgv ? '?v=' + b._imgv : ''}`;
            return b.cover_url || '';
        }
        function catSummary(b) {
            const primary = CAT_BY_ID[b.primary_category_id];
            const n = (b.category_ids || []).length;
            const extra = n > 1 ? ` <span style="color:#6b7280">(+${n - 1})</span>` : '';
            return primary
                ? `الفئة الرئيسية: <b>${esc(primary.name)}</b>${extra}`
                : '<span style="color:#b91c1c">— غير مصنّف —</span>';
        }

        function cardHtml(b) {
            const src = imgSrc(b);
            const cover = src
                ? `<img class="cover" src="${esc(src)}" loading="lazy" alt="" onerror="this.classList.add('missing');this.replaceWith(Object.assign(document.createElement('div'),{className:'cover missing',textContent:'لا توجد صورة'}))">`
                : `<div class="cover missing">لا توجد صورة</div>`;

            let footer;
            if (b.status === 'imported') {
                footer = `<div class="status-line imported">✔ تم الاستيراد</div>`;
            } else if (b.status === 'skipped') {
                footer = `<div class="status-line skipped">✕ تم التخطّي <a href="#" class="relink" data-act="unskip">إرجاع</a></div>`;
            } else {
                footer = `<div class="actions">
                    <button class="btn btn-approve" data-act="approve">اعتماد وإنشاء</button>
                    <button class="btn btn-skip" data-act="skip">تخطّي</button>
                </div>`;
            }

            return `<div class="card ${b.status !== 'pending' ? 'done' : ''}" data-id="${b.id}">
                <div class="card-top">
                    ${cover}
                    <div class="info">
                        <div class="badges">
                            <span class="badge badge-comp">الجودة: ${b.completeness}</span>
                            ${b.in_store ? '<span class="badge badge-store">متوفر بالمتجر</span>' : ''}
                            ${b.description_rewritten ? '<span class="badge badge-seo">SEO</span>' : ''}
                        </div>
                        <label>العنوان</label>
                        <input class="field" data-f="name" value="${esc(b.name)}">
                        <label>المؤلف</label>
                        <input class="field" data-f="author" value="${esc(b.author)}" placeholder="غير معروف">
                        <div class="row2">
                            <div>
                                <label>اللغة</label>
                                <select class="field" data-f="language">${langOptions(b.language)}</select>
                            </div>
                            <div>
                                <label>السعر</label>
                                <input class="field" data-f="price" type="number" step="0.01" value="${b.price}">
                            </div>
                            <div>
                                <label>الكمية</label>
                                <input class="field" data-f="quantity" type="number" min="0" step="1" value="${b.quantity}">
                            </div>
                        </div>
                        <div class="cat-summary" data-role="cat-summary">${catSummary(b)}</div>
                        <button type="button" class="edit-details" data-act="details">✎ تحرير التفاصيل</button>
                    </div>
                </div>
                ${footer}
            </div>`;
        }

        function renderCard(id) {
            const card = grid.querySelector(`.card[data-id="${id}"]`);
            if (card) card.outerHTML = cardHtml(STATE[id]);
        }

        function listUrl(pageNum) {
            const p = new URLSearchParams({
                status, page: pageNum, q,
                language: filters.language,
                source: filters.source,
                min_completeness: filters.min_completeness,
                has_description: filters.has_description ? 1 : 0,
                hide_in_store: filters.hide_in_store ? 1 : 0,
            });
            return `${LIST_URL}?${p.toString()}`;
        }

        async function fetchPage(replace) {
            if (loading) return;
            loading = true;
            try {
                const resp = await fetch(listUrl(page), { headers: { 'Accept': 'application/json' } });
                const data = await resp.json();

                if (replace) grid.innerHTML = '';
                data.books.forEach(b => {
                    b.quantity = b.quantity ?? 1;
                    b.category_ids = b.category_ids || [];
                    b._customImage = null;
                    STATE[b.id] = b;
                    grid.insertAdjacentHTML('beforeend', cardHtml(b));
                });

                empty.style.display = (replace && data.books.length === 0) ? 'block' : 'none';
                moreWrap.style.display = data.has_more ? 'block' : 'none';
                page = data.next_page;
                renderStats(data.counts);
            } catch (e) {
                toast('تعذّر تحميل البيانات');
            }
            loading = false;
        }

        function renderStats(c) {
            document.getElementById('stats').innerHTML = `
                <div class="stat">الإجمالي: <strong>${c.total}</strong></div>
                <div class="stat">قيد المراجعة: <strong>${c.pending}</strong></div>
                <div class="stat">مستوردة: <strong style="color:#16a34a">${c.imported}</strong></div>
                <div class="stat">متخطّاة: <strong style="color:#dc2626">${c.skipped}</strong></div>`;
            const done = c.imported + c.skipped;
            document.getElementById('progressFill').style.width = c.total ? `${(done / c.total * 100).toFixed(1)}%` : '0%';
        }

        function reload() { page = 1; fetchPage(true); }

        let toastTimer;
        function toast(msg, type) {
            const t = document.getElementById('toast');
            const warn = type === 'warn';
            t.textContent = msg;
            t.classList.toggle('warn', warn);
            t.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => t.classList.remove('show'), warn ? 9000 : 2500);
        }

        // csrfFetch (js/csrf.js) reads the token at call time and retries once on a
        // 419, so leaving this screen open past SESSION_LIFETIME no longer breaks
        // every action with "CSRF token mismatch".
        async function post(url, body) {
            const resp = await csrfFetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(body || {}),
            });
            return unwrap(resp);
        }
        async function postForm(url, formData) {
            const resp = await csrfFetch(url, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: formData,
            });
            return unwrap(resp);
        }
        async function unwrap(resp) {
            return { ok: resp.ok, status: resp.status, data: await resp.json().catch(() => ({})) };
        }

        function approvePayload(b) {
            return {
                name: b.name, author: b.author, author_id: b.author_id || null,
                isbn: b.isbn, page_num: b.page_num,
                publisher: b.publisher, language: b.language, price: b.price,
                quantity: b.quantity, description: b.description,
                series_id: b.series_id || null, volume_number: b.volume_number || null,
                category_ids: b.category_ids, primary_category_id: b.primary_category_id,
                custom_image: b._customImage || null,
                image_zoom_w: b._imgZoomW || 1,
                image_zoom_h: b._imgZoomH || 1,
                rewritten: !!b.description_rewritten,
                original_description: b._originalDescription || null,
            };
        }

        async function approveBook(id, card) {
            const b = STATE[id];
            if (!String(b.name || '').trim()) return toast('العنوان مطلوب');
            if (!b.category_ids || !b.category_ids.length) return toast('اختر تصنيفًا واحدًا على الأقل');
            if (!b.primary_category_id) return toast('حدد الفئة الرئيسية');
            if (b.quantity === '' || isNaN(b.quantity) || Number(b.quantity) < 0) return toast('الكمية غير صحيحة');

            card.classList.add('busy');
            let res = await post(`${BASE}/${id}/approve`, approvePayload(b));
            if (res.status === 409 && res.data.duplicate) {
                card.classList.remove('busy');
                if (!confirm('يوجد كتاب بنفس العنوان أو ISBN. هل تريد الاستيراد رغم ذلك؟')) return;
                card.classList.add('busy');
                res = await post(`${BASE}/${id}/approve`, { ...approvePayload(b), force: true });
            }
            card.classList.remove('busy');
            if (res.data.success) {
                // A missing cover doesn't fail the import — say so instead of a bare success.
                toast(res.data.warning || 'تم إنشاء الكتاب', res.data.warning ? 'warn' : null);
                b.status = 'imported';
                refreshAfterAction(card);
            }
            else {
                const errs = res.data.errors ? Object.values(res.data.errors).flat().join(' • ') : '';
                toast(errs || res.data.message || 'فشل الاستيراد');
            }
        }

        // ---- card-level interactions ----
        grid.addEventListener('input', (e) => {
            const el = e.target.closest('[data-f]');
            if (!el) return;
            const card = el.closest('.card');
            STATE[card.dataset.id][el.dataset.f] = el.value;
            // The card's author field has no autocomplete, so typing here can't
            // keep a binding made in the modal.
            if (el.dataset.f === 'author') STATE[card.dataset.id].author_id = null;
        });

        grid.addEventListener('click', async (e) => {
            const btn = e.target.closest('[data-act]');
            if (!btn) return;
            e.preventDefault();
            const card = btn.closest('.card');
            const id = card.dataset.id;
            const act = btn.dataset.act;

            if (act === 'details') return openModal(id);
            if (act === 'approve') return approveBook(id, card);

            if (act === 'skip') {
                card.classList.add('busy');
                const res = await post(`${BASE}/${id}/skip`);
                card.classList.remove('busy');
                if (res.data.success) { toast('تم التخطّي'); STATE[id].status = 'skipped'; refreshAfterAction(card); }
            }
            if (act === 'unskip') {
                const res = await post(`${BASE}/${id}/unskip`);
                if (res.data.success) { toast('تمت الإعادة'); STATE[id].status = 'pending'; refreshAfterAction(card); }
            }
        });

        function refreshAfterAction(card) {
            if (status === 'pending') {
                card.remove();
                if (!grid.children.length) reload();
            } else {
                reload();
            }
            fetchCountsOnly();
        }

        async function fetchCountsOnly() {
            try {
                const resp = await fetch(listUrl(1), { headers: { 'Accept': 'application/json' } });
                const data = await resp.json();
                renderStats(data.counts);
            } catch (e) {}
        }

        // ========================= Detail modal =========================
        const overlay = document.getElementById('overlay');
        let modalId = null;
        let modalCats = { ids: new Set(), primary: null };
        let modalAuthorId = null;   // set only by picking from the autocomplete

        function updateAuthorHint() {
            const el = $('mAuthorHint');
            if (!el) return;
            el.textContent = modalAuthorId
                ? '🔗 مرتبط بمؤلف موجود — لن يُنشأ مؤلف جديد'
                : 'اختر من القائمة لربطه بمؤلف موجود ومنع التكرار';
            el.style.color = modalAuthorId ? '#16a34a' : '#6b7280';
        }

        const $ = id => document.getElementById(id);

        // CATEGORIES is a flat, ordered list (each parent followed by its children).
        // Group it into parent → children for the collapsible accordion.
        function groupCategories() {
            const groups = [];
            let current = null;
            CATEGORIES.forEach(c => {
                if (c.parent) { current = { parent: c, children: [] }; groups.push(current); }
                else { if (!current) { current = { parent: null, children: [] }; groups.push(current); } current.children.push(c); }
            });
            return groups;
        }
        function catRow(c, cls) {
            const primary = modalCats.primary === c.id;
            return `<div class="cat-row ${cls}">
                <input type="checkbox" class="cat-cb" value="${c.id}" ${modalCats.ids.has(c.id) ? 'checked' : ''}>
                <span class="cat-star ${primary ? 'primary' : ''}" data-id="${c.id}">${primary ? '★' : '☆'}</span>
                <span>${esc(c.name)}</span>
            </div>`;
        }
        function buildCatBox() {
            $('mCats').innerHTML = groupCategories().map(g => {
                const p = g.parent;
                const selCount = (p && modalCats.ids.has(p.id) ? 1 : 0) + g.children.filter(c => modalCats.ids.has(c.id)).length;
                const open = selCount > 0; // reveal groups that already have a selection
                const primary = p && modalCats.primary === p.id;
                const hasKids = g.children.length > 0;
                const parentRow = p ? `<div class="cat-parent-row ${open ? 'open' : ''} ${hasKids ? 'has-kids' : ''}">
                    <span class="cat-toggle">${hasKids ? '▸' : ''}</span>
                    <input type="checkbox" class="cat-cb" value="${p.id}" ${modalCats.ids.has(p.id) ? 'checked' : ''}>
                    <span class="cat-star ${primary ? 'primary' : ''}" data-id="${p.id}">${primary ? '★' : '☆'}</span>
                    <span class="cat-pname">${esc(p.name)}</span>
                    <span class="cat-count">${selCount ? '(' + selCount + ')' : ''}</span>
                </div>` : '';
                const children = g.children.map(c => catRow(c, 'child')).join('');
                return `<div class="cat-group">${parentRow}<div class="cat-children" ${open ? '' : 'style="display:none"'}>${children}</div></div>`;
            }).join('');
        }
        function updateGroupCount(el) {
            const group = el.closest('.cat-group');
            if (!group) return;
            const n = group.querySelectorAll('.cat-cb:checked').length;
            const badge = group.querySelector('.cat-count');
            if (badge) badge.textContent = n ? '(' + n + ')' : '';
        }
        function refreshStars() {
            $('mCats').querySelectorAll('.cat-star').forEach(s => {
                const isP = Number(s.dataset.id) === modalCats.primary;
                s.classList.toggle('primary', isP);
                s.textContent = isP ? '★' : '☆';
            });
        }

        // Cover zoom (center crop, independent per axis): modal-local so إلغاء
        // discards it like the other edits; copied into STATE only by
        // harvestModalIntoState(). The preview is a clipping window over the
        // image sized to (displayed / zoom) per axis, then uniformly scaled up
        // to fit the box — exactly the region the server will crop.
        let modalZoom = { w: 1, h: 1 };
        const PREV_W = 198, PREV_H = 268;
        function applyPreviewZoom() {
            const img = $('mCover'), wrap = $('mCoverWrap');
            if (!img.naturalWidth) return;
            const r = Math.min(PREV_W / img.naturalWidth, PREV_H / img.naturalHeight);
            const dw = img.naturalWidth * r, dh = img.naturalHeight * r;
            const cw = dw / modalZoom.w, ch = dh / modalZoom.h;
            img.style.width = dw + 'px';
            img.style.height = dh + 'px';
            img.style.left = (-(dw - cw) / 2) + 'px';
            img.style.top = (-(dh - ch) / 2) + 'px';
            wrap.style.width = cw + 'px';
            wrap.style.height = ch + 'px';
            const fit = Math.min(PREV_W / cw, PREV_H / ch);
            wrap.style.transform = fit > 1.01 ? `scale(${fit})` : '';
        }
        function setZoom(w, h) {
            modalZoom = { w, h };
            $('mZoomW').value = Math.round(w * 100);
            $('mZoomWVal').textContent = Math.round(w * 100) + '%';
            $('mZoomH').value = Math.round(h * 100);
            $('mZoomHVal').textContent = Math.round(h * 100) + '%';
            applyPreviewZoom();
        }
        $('mZoomW').addEventListener('input', e => setZoom(Number(e.target.value) / 100, modalZoom.h));
        $('mZoomH').addEventListener('input', e => setZoom(modalZoom.w, Number(e.target.value) / 100));
        $('mCover').addEventListener('load', applyPreviewZoom);

        function openModal(id) {
            modalId = id;
            const b = STATE[id];
            setZoom(b._imgZoomW || 1, b._imgZoomH || 1);
            $('mCover').src = imgSrc(b);
            $('mName').value = b.name || '';
            $('mAuthor').value = b.author || '';
            $('mIsbn').value = b.isbn || '';
            $('mLang').innerHTML = langOptions(b.language);
            $('mPrice').value = b.price;
            $('mQty').value = b.quantity;
            $('mPublisher').value = b.publisher || '';
            $('mPages').value = b.page_num || '';
            $('mSeries').value = b.series_id || '';
            $('mVolume').value = b.volume_number || '';
            $('mDesc').value = b.description || '';
            $('mEnrichPanel').classList.remove('open');
            $('mEnrichPanel').innerHTML = '';
            $('mFile').value = '';

            modalAuthorId = b.author_id || null;
            updateAuthorHint();

            modalCats.ids = new Set((b.category_ids || []).map(Number));
            modalCats.primary = b.primary_category_id || null;
            buildCatBox();

            syncVolumeState();
            overlay.classList.add('open');
        }
        function closeModal() { overlay.classList.remove('open'); modalId = null; }

        function harvestModalIntoState() {
            const b = STATE[modalId];
            b._imgZoomW = modalZoom.w;
            b._imgZoomH = modalZoom.h;
            b.name = $('mName').value;
            b.author = $('mAuthor').value;
            b.author_id = modalAuthorId;
            b.isbn = $('mIsbn').value;
            b.language = $('mLang').value;
            b.price = $('mPrice').value;
            b.quantity = $('mQty').value;
            b.publisher = $('mPublisher').value;
            b.page_num = $('mPages').value;
            b.series_id = $('mSeries').value || null;
            b.volume_number = $('mVolume').value || null;
            b.description = $('mDesc').value;
            b.category_ids = Array.from(modalCats.ids);
            b.primary_category_id = modalCats.primary;
        }

        $('mCats').addEventListener('change', (e) => {
            const cb = e.target.closest('.cat-cb');
            if (!cb) return;
            const id = Number(cb.value);
            if (cb.checked) {
                modalCats.ids.add(id);
                if (!modalCats.primary) modalCats.primary = id;
            } else {
                modalCats.ids.delete(id);
                if (modalCats.primary === id) {
                    modalCats.primary = modalCats.ids.size ? modalCats.ids.values().next().value : null;
                }
            }
            refreshStars();
            updateGroupCount(cb);
        });
        $('mCats').addEventListener('click', (e) => {
            // Expand / collapse a parent's children.
            const toggle = e.target.closest('.cat-toggle, .cat-pname');
            if (toggle) {
                const group = toggle.closest('.cat-group');
                const kids = group.querySelector('.cat-children');
                if (!kids || !kids.children.length) return; // childless parent
                const row = group.querySelector('.cat-parent-row');
                const open = kids.style.display === 'none';
                kids.style.display = open ? 'block' : 'none';
                row.classList.toggle('open', open);
                return;
            }
            const star = e.target.closest('.cat-star');
            if (!star) return;
            const id = Number(star.dataset.id);
            if (!modalCats.ids.has(id)) { toast('فعّل الفئة أولاً'); return; }
            modalCats.primary = id;
            refreshStars();
        });

        // image upload -> returns a public webp path (not persisted; sent on approve)
        $('mFile').addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            const fd = new FormData();
            fd.append('image', file);
            const res = await postForm(`${BASE}/${modalId}/image`, fd);
            if (res.data.success) {
                const b = STATE[modalId];
                b._customImage = res.data.path; b._imgv = res.data.image_version;
                b._imgZoomW = b._imgZoomH = 1;
                setZoom(1, 1); // fresh image starts un-zoomed
                $('mCover').src = imgSrc(b);
                toast('تم تحديث الصورة');
            } else toast(res.data.message || 'فشل رفع الصورة');
        });

        // SEO rewrite
        $('mRewrite').addEventListener('click', async () => {
            const btn = $('mRewrite');
            btn.disabled = true; btn.textContent = '... جارٍ';
            const res = await post(`${BASE}/${modalId}/rewrite`, {
                name: $('mName').value, author: $('mAuthor').value,
                description: $('mDesc').value, language: $('mLang').value,
            });
            btn.disabled = false; btn.textContent = 'إعادة صياغة (SEO)';
            if (res.data.success) {
                const b = STATE[modalId];
                if (!b._originalDescription) b._originalDescription = $('mDesc').value; // keep pre-rewrite text
                $('mDesc').value = res.data.description;
                b.description = res.data.description;
                b.description_rewritten = true;
                toast('تمت إعادة الصياغة');
            } else toast(res.data.message || 'فشلت إعادة الصياغة');
        });

        // Category auto-suggest: keyword-match name+description+language + API
        // subjects (local, free) or Claude over a shortlist (ai, opt-in). Reuses
        // the generic admin.products.suggest-category endpoint (unbound to a row).
        async function runCatSuggest(mode, btn) {
            const label = btn.textContent;
            $('mSuggestCat').disabled = true; $('mSuggestCatAi').disabled = true;
            btn.textContent = '... جارٍ';
            $('mSuggestCatStatus').textContent = '';
            const res = await post('{{ route('admin.products.suggest-category') }}', {
                name: $('mName').value, author: $('mAuthor').value, isbn: $('mIsbn').value,
                description: $('mDesc').value, language: $('mLang').value, mode: mode,
            });
            btn.textContent = label;
            $('mSuggestCat').disabled = false; $('mSuggestCatAi').disabled = false;
            const d = res.data || {};
            if (!d.success) { $('mSuggestCatStatus').textContent = d.message || 'تعذّر الاقتراح'; return; }
            const ids = (d.category_ids || []).map(Number).filter(id => CAT_BY_ID[id]);
            if (!ids.length) { $('mSuggestCatStatus').textContent = 'لم يُعثر على تصنيف مناسب — اختر يدويًا'; return; }
            ids.forEach(id => modalCats.ids.add(id));
            const pid = Number(d.primary_category_id);
            if (pid && CAT_BY_ID[pid]) modalCats.primary = pid;
            else if (!modalCats.primary) modalCats.primary = ids[0];
            buildCatBox();
            const nm = CAT_BY_ID[modalCats.primary] ? CAT_BY_ID[modalCats.primary].name : '';
            $('mSuggestCatStatus').textContent = 'تم الاقتراح ✓' + (nm ? ' — ' + nm : '');
        }
        $('mSuggestCat').addEventListener('click', () => runCatSuggest('local', $('mSuggestCat')));
        $('mSuggestCatAi').addEventListener('click', () => runCatSuggest('ai', $('mSuggestCatAi')));

        // API enrich preview (all sources per field)
        $('mEnrich').addEventListener('click', async () => {
            const btn = $('mEnrich');
            btn.disabled = true; btn.textContent = '... جارٍ البحث';
            const res = await post(`${BASE}/${modalId}/enrich-preview`, {
                name: $('mName').value, author: $('mAuthor').value, isbn: $('mIsbn').value, language: $('mLang').value,
            });
            btn.disabled = false; btn.textContent = 'إثراء من API (معاينة)';
            const panel = $('mEnrichPanel');

            if (!res.data.success) { toast(res.data.message || 'فشل الإثراء'); return; }
            if (!res.data.found) { toast('لم يتم العثور على بيانات'); return; }

            const f = res.data.fields;
            const labels = { description: 'الوصف', image: 'الصورة', page_num: 'الصفحات', publisher: 'الناشر', language: 'اللغة', isbn: 'ISBN' };
            let rows = '';
            for (const key in f) {
                const opts = f[key];
                let optsHtml = '';
                opts.forEach((o, i) => {
                    const preview = key === 'image'
                        ? `<img src="${esc(o.value)}" alt="">`
                        : esc(String(key === 'language' && LANGS[o.value] ? LANGS[o.value] : o.value).slice(0, 140));
                    // agreement is absent for description/image, which aren't compared.
                    const mark = AGREE_MARK[o.agreement];
                    optsHtml += `<label class="esrc ${o.agreement ? 'esrc-' + o.agreement : ''}">
                        <input type="radio" name="ef_${key}" data-key="${key}" data-idx="${i}" ${i === 0 ? 'checked' : ''}>
                        ${mark ? `<span class="esrc-badge" title="${esc(mark.title)}">${mark.icon}</span>` : ''}
                        <span class="esrc-label">${esc(o.label)}</span><span class="esrc-val">${preview}</span></label>`;
                });
                optsHtml += `<label class="esrc esrc-ignore">
                    <input type="radio" name="ef_${key}" data-key="${key}" data-idx="-1">
                    <span class="esrc-label">تجاهل</span></label>`;
                rows += `<div class="enrich-field"><div class="ekey">${labels[key] || key}</div>${optsHtml}</div>`;
            }
            panel.dataset.fields = JSON.stringify(f);
            const srcList = (res.data.sources || []).join('، ');
            panel.innerHTML = `<div class="enrich-legend">✓✓ مصدران متفقان · ≠ المصادر مختلفة · ! مصدر واحد فقط</div>`
                + rows + `<button type="button" class="mbtn api" id="mApplyEnrich" style="margin-top:10px">تطبيق المحدد</button>
                <div style="font-size:.72rem;color:#6b7280;margin-top:4px">المصادر: ${esc(srcList) || '—'}</div>`;
            panel.classList.add('open');
        });

        // apply selected enriched fields
        $('mEnrichPanel').addEventListener('click', async (e) => {
            if (!e.target.closest('#mApplyEnrich')) return;
            const panel = $('mEnrichPanel');
            const f = JSON.parse(panel.dataset.fields || '{}');

            for (const key in f) {
                const checked = panel.querySelector(`input[name="ef_${key}"]:checked`);
                if (!checked) continue;
                const idx = parseInt(checked.dataset.idx, 10);
                if (isNaN(idx) || idx < 0 || !f[key][idx]) continue; // "تجاهل"
                const val = f[key][idx].value;
                if (key === 'description') $('mDesc').value = val;
                else if (key === 'page_num') $('mPages').value = val;
                else if (key === 'publisher') $('mPublisher').value = val;
                else if (key === 'isbn') $('mIsbn').value = val;
                else if (key === 'language' && LANGS[val]) $('mLang').value = val;
                else if (key === 'image') {
                    const res = await post(`${BASE}/${modalId}/image-from-url`, { url: val });
                    if (res.data.success) {
                        const b = STATE[modalId];
                        b._customImage = res.data.path; b._imgv = res.data.image_version;
                        b._imgZoomW = b._imgZoomH = 1;
                        setZoom(1, 1); // fresh image starts un-zoomed
                        $('mCover').src = imgSrc(b);
                    }
                }
            }
            panel.classList.remove('open');
            toast('تم تطبيق المحدد');
        });

        $('mClose').addEventListener('click', closeModal);
        $('mCancel').addEventListener('click', closeModal);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) closeModal(); });

        // volume_number is only ever read inside series-scoped queries
        // (Series::books, the series page, the bundle builder), so a volume
        // with no series is dead data. Keep the field unusable until a
        // series is picked.
        function syncVolumeState() {
            const picked = !!$('mSeries').value;
            $('mVolume').disabled = !picked;
            if (!picked) { $('mVolume').value = ''; }
        }
        $('mSeries').addEventListener('change', syncVolumeState);

        $('mSave').addEventListener('click', () => {
            harvestModalIntoState();
            renderCard(modalId);
            closeModal();
            toast('تم الحفظ');
        });
        $('mApprove').addEventListener('click', () => {
            harvestModalIntoState();
            renderCard(modalId);
            const card = grid.querySelector(`.card[data-id="${modalId}"]`);
            const id = modalId;
            closeModal();
            approveBook(id, card);
        });

        // ================== "Find this book" ==================
        // The grid hides rows by default (hide_in_store + quality >= 7), so
        // "I can't find it" usually means it's in the store or just below the
        // quality cut. Check ours first; only then pay for the web sources.
        const findOverlay = $('findOverlay');
        let findDraft = null;
        let findHits = {};   // catalogue hits from step 1, kept out of STATE

        // Drop a fully-presented row straight into the grid, bypassing the list
        // filters — a fresh api: row scores ~7 and a relaxed search may not match.
        function injectCard(b) {
            b.quantity = b.quantity ?? 1;
            b.category_ids = b.category_ids || [];
            b._customImage = null;
            STATE[b.id] = b;
            const existing = grid.querySelector(`.card[data-id="${b.id}"]`);
            if (existing) existing.outerHTML = cardHtml(b);
            else grid.insertAdjacentHTML('afterbegin', cardHtml(b));
            empty.style.display = 'none';
        }

        function openFind(prefill) {
            findDraft = null;
            $('fQuery').value = prefill || '';
            $('fLocal').innerHTML = '';
            $('fApiStep').style.display = 'none';
            $('fDraftStep').style.display = 'none';
            $('fApiStatus').textContent = '';
            findOverlay.classList.add('open');
            $('fQuery').focus();
            if (prefill) runLocalFind();
        }
        function closeFind() { findOverlay.classList.remove('open'); }

        function hitHtml(img, main, sub, action) {
            const thumb = img ? `<img src="${esc(img)}" alt="">` : `<div class="ph"></div>`;
            return `<div class="find-hit">${thumb}
                <div class="h-main"><div>${esc(main)}</div><div class="h-sub">${esc(sub)}</div></div>
                ${action}</div>`;
        }

        async function runLocalFind() {
            const q = $('fQuery').value.trim();
            if (q.length < 2) { $('fLocal').innerHTML = '<div class="find-note">أدخل حرفين على الأقل.</div>'; return; }
            const btn = $('fLookup');
            btn.disabled = true; btn.textContent = '... جارٍ';
            const res = await post(FIND_URL, { q });
            btn.disabled = false; btn.textContent = 'ابحث';
            const d = res.data || {};
            if (!d.success) { $('fLocal').innerHTML = `<div class="find-note">${esc(d.message || 'تعذّر البحث')}</div>`; return; }

            const inStore = d.in_store || [], inCat = d.in_catalogue || [];
            let html = '';
            if (inStore.length) {
                html += `<div class="find-verdict fv-store">⚠ موجود بالمتجر بالفعل — لا تُضِفه مرة أخرى.</div>`;
                inStore.forEach(b => {
                    html += hitHtml(b.image ? '/' + b.image : null, b.title,
                        [b.author, b.isbn ? 'ISBN ' + b.isbn : '', 'الكمية: ' + b.quantity].filter(Boolean).join(' • '),
                        `<a href="${esc(b.edit_url)}" target="_blank">تعديله ↗</a>`);
                });
            }
            if (inCat.length) {
                html += `<div class="find-verdict fv-cat">موجود في الكتالوج (قد تكون الفلاتر تخفيه).</div>`;
                findHits = {};
                inCat.forEach(b => {
                    findHits[b.id] = b; // so "اعرضها" injects without another request
                    const st = b.status === 'imported' ? ' • تم استيراده' : (b.status === 'skipped' ? ' • متخطّى' : '');
                    html += hitHtml(b.cover_url, b.name,
                        [b.author, b.isbn ? 'ISBN ' + b.isbn : '', 'الجودة ' + b.completeness, b.source].filter(Boolean).join(' • ') + st,
                        `<button type="button" class="find-btn" data-show="${b.id}">اعرضها</button>`);
                });
            }
            if (d.suggest_api) {
                html += `<div class="find-verdict fv-none">لا يوجد في المتجر ولا في الكتالوج — ابحث في المصادر الخارجية بالأسفل.</div>`;
            }
            $('fLocal').innerHTML = html;

            // Pre-fill step 2 from the query: digits-only -> ISBN, else title.
            const digits = q.replace(/[^0-9Xx]/g, '');
            const isIsbn = digits.length === 10 || digits.length === 13;
            $('fIsbn').value = isIsbn ? digits : '';
            $('fTitle').value = isIsbn ? '' : q;
            $('fApiLang').value = filters.language || 'arabic';
            $('fApiStep').style.display = 'block';
            $('fDraftStep').style.display = 'none';
        }

        $('fLocal').addEventListener('click', (e) => {
            const btn = e.target.closest('[data-show]');
            if (!btn) return;
            const b = findHits[btn.dataset.show];
            if (!b) return;
            injectCard(Object.assign({}, b));
            closeFind();
            toast('تم إظهار الكتاب في القائمة');
        });

        async function runApiSearch() {
            const btn = $('fApiGo');
            btn.disabled = true; btn.textContent = '... جارٍ البحث في المصادر';
            $('fApiStatus').textContent = 'قد يستغرق حتى ٣٠ ثانية — الصفحة تبقى قابلة للاستخدام.';
            const res = await post(API_SEARCH_URL, {
                title: $('fTitle').value.trim(), author: $('fAuthor').value.trim(),
                isbn: $('fIsbn').value.trim(), language: $('fApiLang').value,
            });
            btn.disabled = false; btn.textContent = 'ابحث في المصادر';
            const d = res.data || {};
            if (!d.success) { $('fApiStatus').textContent = d.message || 'فشل البحث'; $('fDraftStep').style.display = 'none'; return; }
            if (!d.found) { $('fApiStatus').textContent = d.message || 'لم يتم العثور على الكتاب.'; $('fDraftStep').style.display = 'none'; return; }

            findDraft = Object.assign({}, d.draft, { language: d.language });
            $('fApiStatus').textContent = `تم العثور عليه عبر ${d.search_method}.`;
            const f = d.draft;
            const thumb = f.cover_url ? `<img src="${esc(f.cover_url)}" alt="">` : `<div class="ph"></div>`;
            const line = (label, val) => val ? `<div class="draft-f"><b>${label}:</b> ${esc(val)}</div>` : '';
            $('fDraft').innerHTML = `<div class="draft-box">${thumb}<div style="flex:1;min-width:0">
                ${line('العنوان', f.title)}${line('المؤلف', f.author)}${line('ISBN', f.isbn)}
                ${line('الناشر', f.publisher)}${line('الصفحات', f.pages)}${line('التصنيف', f.category)}
                ${f.description ? `<div class="draft-f" style="color:#374151">${esc(String(f.description).slice(0, 220))}…</div>` : '<div class="draft-f" style="color:#b91c1c">لا يوجد وصف — يمكنك إضافته لاحقًا</div>'}
                <div class="draft-src">المصادر: ${esc(d.sources.join('، '))}</div>
            </div></div>`;
            $('fDraftStep').style.display = 'block';
        }

        async function runAdopt() {
            if (!findDraft) return;
            const btn = $('fAdopt');
            btn.disabled = true; btn.textContent = '... جارٍ الإضافة';
            const res = await post(ADOPT_URL, findDraft);
            btn.disabled = false; btn.textContent = '➕ أضِف للمراجعة';
            const d = res.data || {};
            if (!d.success) {
                const errs = d.errors ? Object.values(d.errors).flat().join(' • ') : '';
                toast(errs || d.message || 'تعذّرت الإضافة');
                return;
            }
            injectCard(d.book);
            closeFind();
            toast('تمت الإضافة للمراجعة — أكمل التصنيف والسعر ثم اعتمده');
            openModal(d.book.id); // straight into review, where the work actually happens
        }

        $('findBtn').addEventListener('click', () => openFind($('searchBox').value.trim()));
        $('findBtnEmpty').addEventListener('click', () => openFind($('searchBox').value.trim()));
        $('fClose').addEventListener('click', closeFind);
        findOverlay.addEventListener('click', (e) => { if (e.target === findOverlay) closeFind(); });
        $('fLookup').addEventListener('click', runLocalFind);
        $('fQuery').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); runLocalFind(); } });
        $('fApiGo').addEventListener('click', runApiSearch);
        $('fAdopt').addEventListener('click', runAdopt);

        // ---- toolbar ----
        document.querySelectorAll('.filters button').forEach(b => {
            b.addEventListener('click', () => {
                document.querySelectorAll('.filters button').forEach(x => x.classList.remove('active'));
                b.classList.add('active');
                status = b.dataset.status;
                reload();
            });
        });

        $('fLang').addEventListener('change', e => { filters.language = e.target.value; reload(); });
        $('fComp').addEventListener('change', e => { filters.min_completeness = e.target.value; reload(); });
        $('fSource').addEventListener('change', e => {
            filters.source = e.target.value;
            // bod (no ISBN), lm (no description), ak and api (no price) and
            // kt (no ISBN, no price) rows honestly score ~5-7: the default
            // "quality >= 7" filter would hide most of them. Relax it.
            if (['bod', 'lm', 'ak', 'api', 'kt'].includes(filters.source) && Number(filters.min_completeness) > 5) {
                filters.min_completeness = '0';
                $('fComp').value = '0';
            }
            reload();
        });
        $('fDesc').addEventListener('change', e => { filters.has_description = e.target.checked; reload(); });
        $('fStore').addEventListener('change', e => { filters.hide_in_store = e.target.checked; reload(); });

        let searchTimer;
        document.getElementById('searchBox').addEventListener('input', (e) => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => { q = e.target.value.trim(); reload(); }, 350);
        });

        document.getElementById('loadMore').addEventListener('click', () => fetchPage(false));

        // ---- author / publisher autocomplete ----
        // onPick(item|null): fires with the chosen row, or null the moment the
        // admin types again — callers use it to bind/unbind a real record id.
        function attachAutocomplete(input, list, url, onPick) {
            let timer, items = [], active = -1;

            const close = () => { list.classList.remove('open'); active = -1; };
            const render = () => {
                list.innerHTML = items.map((it, i) =>
                    `<div class="ac-item${i === active ? ' active' : ''}" data-i="${i}">${esc(it.name)}` +
                    ((it.nationality || it.country) ? ` <small>${esc(it.nationality || it.country)}</small>` : '') +
                    `</div>`
                ).join('');
            };
            const choose = (i) => {
                if (items[i]) { input.value = items[i].name; if (onPick) onPick(items[i]); }
                close();
            };

            input.addEventListener('input', () => {
                clearTimeout(timer);
                // Typing breaks the binding: the text may no longer be that record.
                if (onPick) onPick(null);
                const term = input.value.trim();
                if (term.length < 1) { close(); return; }
                timer = setTimeout(async () => {
                    try {
                        const resp = await fetch(`${url}?q=${encodeURIComponent(term)}`, { headers: { 'Accept': 'application/json' } });
                        items = await resp.json();
                        if (!Array.isArray(items) || !items.length) { close(); return; }
                        active = -1; render(); list.classList.add('open');
                    } catch (e) { close(); }
                }, 250);
            });

            input.addEventListener('keydown', (e) => {
                if (!list.classList.contains('open')) return;
                if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(active + 1, items.length - 1); render(); }
                else if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(active - 1, 0); render(); }
                else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); choose(active); }
                else if (e.key === 'Escape') { close(); }
            });

            list.addEventListener('mousedown', (e) => {
                const item = e.target.closest('.ac-item');
                if (!item) return;
                e.preventDefault();
                choose(Number(item.dataset.i));
            });

            input.addEventListener('blur', () => setTimeout(close, 150));
        }
        // Binding the picked author by id is what stops a spelling variant from
        // creating a second Author row at approve time.
        attachAutocomplete($('mAuthor'), $('mAuthorAC'), SEARCH_AUTHORS, (item) => {
            modalAuthorId = item ? item.id : null;
            updateAuthorHint();
        });
        attachAutocomplete($('mPublisher'), $('mPublisherAC'), SEARCH_PUBLISHERS);

        reload();
    </script>
</body>
</html>
