<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\StockNotification;
use App\Services\BookAdminService;
use App\Services\DashboardReportService;
use Illuminate\Http\Request;

/**
 * The customers' «أبلغني عند التوفر» requests (stock_notifications), per
 * book, so the admin sees which books people are waiting for and who they
 * are. Restocking from this page goes through AdminBookController@updateStock,
 * which notifies the waiting customers when a book goes from 0 to in stock.
 */
class AdminStockRequestController extends Controller
{
    public function __construct(
        private DashboardReportService $reportService,
        private BookAdminService $adminService,
    ) {}

    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending,notified',
        ]);

        $status  = $request->input('status', 'pending');
        $pending = $status === 'pending';

        $books = $this->reportService->requestedBooksQuery($pending)->paginate(25);

        $requesters = StockNotification::with('user:id,name')
            ->whereIn('book_id', $books->pluck('id'))
            ->when($pending,
                fn ($q) => $q->whereNull('notified_at'),
                fn ($q) => $q->whereNotNull('notified_at'))
            ->latest()
            ->get()
            ->groupBy('book_id');

        // whereHas('book') skips soft-deleted books, so these match the list.
        $waiting = fn () => StockNotification::pending()->whereHas('book');
        $stats = [
            'books'     => $waiting()->distinct()->count('book_id'),
            'requests'  => $waiting()->count(),
            'customers' => $waiting()->distinct()->count('user_id'),
            // Back in stock but nobody told: the notice only fires when stock
            // goes from 0 to above 0, so restocking again would not send it.
            'stuck'     => StockNotification::pending()
                ->whereHas('book', fn ($q) => $q->where('quantity', '>', 0))
                ->distinct()->count('book_id'),
        ];

        return view('Dashbord_Admin.stock_requests', compact('books', 'requesters', 'stats', 'status'));
    }

    /**
     * «أرسل الإشعار الآن»: e-mail the customers still waiting for a book that
     * is already in stock. Reports how many were actually sent: a failed
     * e-mail leaves its request pending, and the admin should know.
     */
    public function notify($id)
    {
        $book = Book::findOrFail($id);

        if ((int) $book->quantity <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'الكتاب غير متوفر بعد. حدّث الكمية أولاً وسيصل الإشعار للمنتظرين تلقائياً.',
            ], 422);
        }

        $pendingCount = fn () => StockNotification::pending()->where('book_id', $book->id)->count();

        $before = $pendingCount();
        if ($before === 0) {
            return response()->json([
                'success' => true,
                'message' => 'لا يوجد منتظرون لهذا الكتاب.',
                'waiting' => 0,
            ]);
        }

        $this->adminService->notifyStockSubscribers($book);

        $after = $pendingCount();
        $sent  = $before - $after;

        return response()->json([
            'success' => $after === 0,
            'message' => $after === 0
                ? "تم إرسال الإشعار إلى {$sent} من {$before}."
                : "تم الإرسال إلى {$sent} من {$before}. تعذّر إرسال البريد إلى {$after}، راجع سجل الأخطاء.",
            'waiting' => $after,
        ]);
    }
}
