<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>طلبات التوفر</title>

    <link rel="stylesheet" href="{{ asset('css/variables.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.rtl.min.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="{{ asset('images/logo.svg') }}" type="image/svg+xml">

    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/sidebardaschboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin-stock-editor.css') }}">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script src="{{ asset('js/csrf.js') }}" defer></script>
    <style>
        .sr-help {
            background: var(--color-accent-bg, #f0f4fa);
            border-right: 4px solid var(--color-accent, #5A84C3);
            border-radius: 10px;
            padding: 1rem 1.25rem;
            margin-bottom: 1.5rem;
            color: var(--color-text, #333);
            line-height: 1.8;
        }
        .sr-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.25rem; margin-bottom: 1.5rem; }
        .sr-stat-card {
            background: #fff; border-radius: 14px; padding: 1.25rem 1.5rem;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        }
        .sr-stat-label { font-size: .85rem; color: var(--color-text-muted, #888); margin-bottom: .35rem; }
        .sr-stat-value { font-size: 2rem; font-weight: 700; color: var(--color-primary-dark, #203a61); }
        .sr-stat-value.warn { color: #e67e22; }
        .sr-tabs { margin-bottom: 1rem; gap: .5rem; }
        .sr-tabs .nav-link { border-radius: 10px; font-weight: 600; color: var(--color-primary-dark, #203a61); background: #fff; }
        .sr-tabs .nav-link.active { background: var(--color-primary-dark, #203a61); color: #fff; }
        .sr-card {
            background: #fff; border-radius: 14px; padding: 1.5rem;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            margin-bottom: 1.5rem;
        }
        .sr-table { width: 100%; border-collapse: collapse; }
        .sr-table th, .sr-table td {
            padding: .7rem .75rem; text-align: start; vertical-align: top;
            border-bottom: 1px solid var(--color-border-light, #f0f0f0);
        }
        .sr-table th { font-size: .8rem; color: var(--color-text-muted); font-weight: 600; }
        .sr-table tr:hover > td { background: var(--color-accent-bg, #f0f4fa); }
        .sr-book { display: flex; align-items: center; gap: 10px; }
        .sr-book img { object-fit: cover; border-radius: 4px; flex-shrink: 0; }
        .sr-book a { font-weight: 600; color: var(--color-text-dark, #1a2f4e); text-decoration: none; }
        .sr-book a:hover { text-decoration: underline; }
        .sr-badge { display: inline-block; padding: .2rem .6rem; border-radius: 999px; font-size: .75rem; color: #fff; white-space: nowrap; }
        .sr-badge.out   { background: #e74c3c; }
        .sr-badge.stuck { background: #e67e22; }
        .sr-badge.ok    { background: #27ae60; }
        .sr-waiting summary { cursor: pointer; font-weight: 700; color: var(--color-primary-dark, #203a61); }
        .sr-waiting ul { list-style: none; padding: 0; margin: .5rem 0 0; font-size: .82rem; }
        .sr-waiting li { padding: .3rem 0; border-top: 1px dashed #e5e8ee; }
        .sr-waiting li span { color: var(--color-text-muted, #888); }
        .sr-actions { display: flex; flex-direction: column; gap: .5rem; align-items: flex-start; }
        .send-notify-btn { white-space: nowrap; }
        .sr-empty { text-align: center; padding: 2.5rem; color: var(--color-text-muted); }
        @media (max-width: 992px) { .sr-stats { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 576px) { .sr-stats { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<div class="dashboard_layout">
    <div class="container-fluid">
        <div class="row">
            @include('Dashbord_Admin.Sidebar')

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="dashboard-header">
                    <h1>
                        <i class="fas fa-bell"></i>
                        طلبات التوفر
                    </h1>
                </div>

                <div class="sr-help">
                    عندما ينقر زبون على <strong>«أبلغني عند التوفر»</strong> في كتاب نفد مخزونه، يُسجَّل طلبه هنا.
                    حدّث الكمية من هذه الصفحة: عندما ينتقل الكتاب من 0 إلى كمية متوفرة، يصل بريد وإشعار لكل المنتظرين تلقائياً.
                    <br>
                    <span class="sr-badge stuck">متوفر — لم يُشعَروا</span>
                    يعني أن الكتاب عاد إلى المخزون دون أن يصل الإشعار (فشل البريد، أو تحديث للكمية لم يمر عبر لوحة التحكم).
                    استخدم «أرسل الإشعار الآن» لإبلاغهم.
                </div>

                {{-- Totals (always the pending requests) --}}
                <div class="sr-stats">
                    <div class="sr-stat-card">
                        <div class="sr-stat-label">كتب مطلوبة</div>
                        <div class="sr-stat-value">{{ number_format($stats['books']) }}</div>
                    </div>
                    <div class="sr-stat-card">
                        <div class="sr-stat-label">طلبات منتظرة</div>
                        <div class="sr-stat-value">{{ number_format($stats['requests']) }}</div>
                    </div>
                    <div class="sr-stat-card">
                        <div class="sr-stat-label">عملاء ينتظرون</div>
                        <div class="sr-stat-value">{{ number_format($stats['customers']) }}</div>
                    </div>
                    <div class="sr-stat-card">
                        <div class="sr-stat-label">متوفرة ولم يُشعَر أصحابها</div>
                        <div class="sr-stat-value {{ $stats['stuck'] > 0 ? 'warn' : '' }}">{{ number_format($stats['stuck']) }}</div>
                    </div>
                </div>

                <ul class="nav nav-pills sr-tabs">
                    <li class="nav-item">
                        <a class="nav-link {{ $status === 'pending' ? 'active' : '' }}" href="{{ route('admin.stock-requests.index') }}">
                            <i class="fas fa-hourglass-half me-1"></i> طلبات منتظرة
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $status === 'notified' ? 'active' : '' }}" href="{{ route('admin.stock-requests.index', ['status' => 'notified']) }}">
                            <i class="fas fa-check-double me-1"></i> تم إشعارها
                        </a>
                    </li>
                </ul>

                <div class="sr-card" id="requestsPanel"
                     data-stock-url="{{ url('admin/products') }}"
                     data-notify-url="{{ url('admin/stock-requests') }}">
                    @if($books->isEmpty())
                        <div class="sr-empty">
                            {{ $status === 'pending' ? 'لا توجد طلبات منتظرة حالياً 🎉' : 'لم يُرسل أي إشعار توفر بعد.' }}
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="sr-table">
                                <thead>
                                    <tr>
                                        <th>الكتاب</th>
                                        <th>المخزون</th>
                                        <th>{{ $status === 'pending' ? 'المنتظرون' : 'تم إشعارهم' }}</th>
                                        <th>{{ $status === 'pending' ? 'آخر طلب' : 'آخر إشعار' }}</th>
                                        @if($status === 'pending')
                                            <th>تعديل الكمية</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody id="requestsBody">
                                @foreach($books as $book)
                                    @php
                                        $people = $requesters->get($book->id, collect());
                                        $lastAt = $status === 'pending' ? $book->last_requested_at : $book->last_notified_at;
                                    @endphp
                                    <tr data-id="{{ $book->id }}">
                                        <td>
                                            <div class="sr-book">
                                                <img src="{{ $book->image ? asset($book->image) : asset('images/book-placeholder.png') }}" alt="{{ $book->title }}" width="35" height="45" loading="lazy"
                                                     onerror="this.onerror=null;this.src='{{ asset('images/book-placeholder.png') }}'">
                                                <a href="{{ route('moredetail2.page', $book) }}" target="_blank" rel="noopener">{{ $book->title }}</a>
                                            </div>
                                        </td>
                                        <td>
                                            <strong class="stock-qty">{{ $book->quantity }}</strong>
                                            @if($status === 'pending')
                                                <div class="mt-1">
                                                    <span class="sr-badge stock-status {{ $book->quantity > 0 ? 'stuck' : 'out' }}">
                                                        {{ $book->quantity > 0 ? 'متوفر — لم يُشعَروا' : 'نفد المخزون' }}
                                                    </span>
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <details class="sr-waiting">
                                                <summary><span class="waiting-count">{{ $book->request_count }}</span> عميل</summary>
                                                <ul>
                                                    @foreach($people as $request)
                                                        <li>
                                                            {{ $request->user->name ?? '—' }}<br>
                                                            <a href="mailto:{{ $request->email }}">{{ $request->email }}</a><br>
                                                            <span>
                                                                طلب في {{ $request->created_at->format('Y-m-d') }}
                                                                @if($request->notified_at)
                                                                    · أُشعر في {{ $request->notified_at->format('Y-m-d') }}
                                                                @endif
                                                            </span>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        </td>
                                        <td title="{{ $lastAt }}">
                                            {{ $lastAt ? \Carbon\Carbon::parse($lastAt)->diffForHumans() : '—' }}
                                        </td>
                                        @if($status === 'pending')
                                            <td>
                                                <div class="sr-actions">
                                                    <div class="stock-editor">
                                                        <button type="button" class="stock-step" data-step="-1" aria-label="إنقاص">&minus;</button>
                                                        <input type="number" class="stock-input" min="0" value="{{ $book->quantity }}" aria-label="الكمية">
                                                        <button type="button" class="stock-step" data-step="1" aria-label="زيادة">+</button>
                                                        <button type="button" class="stock-save" title="حفظ"><i class="fas fa-check"></i></button>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-warning send-notify-btn" {{ $book->quantity > 0 ? '' : 'hidden' }}>
                                                        <i class="fas fa-paper-plane me-1"></i> أرسل الإشعار الآن
                                                    </button>
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <nav class="mt-3">{{ $books->withQueryString()->links('pagination::bootstrap-4') }}</nav>
                    @endif
                </div>

            </main>
        </div>
    </div>
</div>

<div id="dashToast"></div>

<script src="{{ asset('js/admin-stock-editor.js') }}"></script>
@if($status === 'pending')
<script>
    (function () {
        const panel = document.getElementById('requestsPanel');
        if (!panel || !document.getElementById('requestsBody')) return;

        const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const notifyUrl = id => panel.dataset.notifyUrl.replace(/\/+$/, '') + '/' + id + '/notify';

        function refreshEmpty() {
            if (!panel.querySelector('#requestsBody tr')) {
                panel.querySelector('.table-responsive').outerHTML =
                    '<div class="sr-empty">لا توجد طلبات منتظرة في هذه الصفحة 🎉</div>';
            }
        }

        // Bring a row in line with the server's answer: quantity, people still
        // waiting, and whether the "send now" button applies.
        function applyResult(row, data) {
            if (typeof data.quantity !== 'undefined') {
                row.querySelector('.stock-qty').textContent = data.quantity;
            }
            if (data.waiting === 0) {
                fadeOutRow(row, refreshEmpty);
                return;
            }
            if (typeof data.waiting === 'number') {
                row.querySelector('.waiting-count').textContent = data.waiting;
            }
            const inStock = (parseInt(row.querySelector('.stock-qty').textContent, 10) || 0) > 0;
            const badge = row.querySelector('.stock-status');
            badge.classList.toggle('stuck', inStock);
            badge.classList.toggle('out', !inStock);
            badge.textContent = inStock ? 'متوفر — لم يُشعَروا' : 'نفد المخزون';
            row.querySelector('.send-notify-btn').hidden = !inStock;
        }

        initStockEditor(panel, {
            onSaved: function (row, data) {
                if (data.waiting === 0) adminToast('تم إشعار المنتظرين بتوفر الكتاب');
                applyResult(row, data);
            }
        });

        panel.addEventListener('click', function (e) {
            const btn = e.target.closest('.send-notify-btn');
            if (!btn) return;
            const row = btn.closest('[data-id]');

            btn.disabled = true;
            window.fetch(notifyUrl(row.dataset.id), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                adminToast(data.message || 'حدث خطأ', !!data.success);
                applyResult(row, data);
            })
            .catch(() => { btn.disabled = false; adminToast('حدث خطأ في الاتصال', false); });
        });
    })();
</script>
@endif

</body>
</html>
