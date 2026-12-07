<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Services\Pos\Reports\InventoryReport;
use App\Services\Pos\Reports\SalesReport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Back-office reports. The numbers come from App\Services\Pos\Reports (formulas documented there and on
 * the pages). The CSV exports use the very same filtered lists as the pages, so they always reconcile.
 */
class ReportController extends Controller
{
    public function sales(Request $request): View
    {
        $report = $this->salesReport($request);
        $ledger = $report->ledger();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $receipts = (new LengthAwarePaginator($ledger->forPage($page, 25)->values(), $ledger->count(), 25, $page, [
            'path' => $request->url(), 'pageName' => 'page', 'fragment' => 'receipts',
        ]))->withQueryString();

        return view('admin.reports.sales', [
            'report' => $report,
            'presets' => self::presets(),
            'receipts' => $receipts,
            // Kept for the existing tests and any custom views: paid totals and refunded value by sale date.
            'totals' => (object) ['orders' => $report->current()['receipts'], 'total' => $report->current()['collected'] / 100],
            'refunds' => $report->current()['refunded'] / 100,
        ]);
    }

    public function salesExport(Request $request): StreamedResponse
    {
        $report = $this->salesReport($request);
        $name = 'sales-'.$report->start->toDateString().'-to-'.$report->end->copy()->subDay()->toDateString().'.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            foreach ($report->csvRows() as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function inventory(Request $request): View
    {
        $report = $this->inventoryReport($request);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $products = (new LengthAwarePaginator($report->items->forPage($page, 25)->values(), $report->items->count(), 25, $page, [
            'path' => $request->url(), 'pageName' => 'page', 'fragment' => 'stock-detail',
        ]))->withQueryString();
        $summary = $report->summary();

        return view('admin.reports.inventory', [
            'report' => $report,
            'summary' => $summary,
            'breakdown' => $report->categories(),
            'filters' => $report->filters,
            'categories' => DB::table('products')->select('category')->distinct()->orderBy('category')->pluck('category')
                ->map(fn ($c) => trim((string) $c) !== '' ? $c : 'Uncategorized')->unique()->values(),
            'products' => $products,
            // Kept for the existing tests and any custom views (pesos; cost = known-cost valuation only).
            'totals' => (object) ['items' => $summary['skus'], 'units' => $summary['units'], 'cost' => $summary['cost_value'] / 100, 'retail' => $summary['retail_value'] / 100],
        ]);
    }

    public function inventoryExport(Request $request): StreamedResponse
    {
        $report = $this->inventoryReport($request);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            foreach ($report->csvRows() as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'inventory-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ------------------------------------------------------------------ helpers

    private function salesReport(Request $request): SalesReport
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'channel' => ['nullable', 'string', 'max:100'],
            'terminal' => ['nullable', 'string', 'max:100'],
            'cashier' => ['nullable', 'string', 'max:100'],
            'payment' => ['nullable', 'string', 'max:100'],
        ]);
        $from = Carbon::parse($v['from'] ?? today()->subDays(29))->startOfDay();
        $to = Carbon::parse($v['to'] ?? today())->startOfDay();
        if ($to->lt($from) || $from->diffInDays($to) > 365) {
            throw ValidationException::withMessages(['to' => 'Choose an end date after the start, within a 366-day range.']);
        }

        return new SalesReport($from->toDateString(), $to->toDateString(), array_filter([
            'channel' => $v['channel'] ?? '', 'terminal' => $v['terminal'] ?? '', 'cashier' => $v['cashier'] ?? '', 'payment' => $v['payment'] ?? '',
        ], fn ($x) => $x !== ''));
    }

    private function inventoryReport(Request $request): InventoryReport
    {
        $v = $request->validate([
            'category' => ['nullable', 'string', 'max:100'],
            'stock' => ['nullable', 'in:'.implode(',', InventoryReport::STOCK)],
            'cost' => ['nullable', 'in:'.implode(',', InventoryReport::COST)],
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        return new InventoryReport($v);
    }

    /** Quick date ranges, worked out in the shop's timezone. */
    public static function presets(): array
    {
        $t = today();

        return [
            'Today' => [$t->toDateString(), $t->toDateString()],
            'Yesterday' => [$t->copy()->subDay()->toDateString(), $t->copy()->subDay()->toDateString()],
            'Last 7 days' => [$t->copy()->subDays(6)->toDateString(), $t->toDateString()],
            'Last 30 days' => [$t->copy()->subDays(29)->toDateString(), $t->toDateString()],
            'This month' => [$t->copy()->startOfMonth()->toDateString(), $t->toDateString()],
            'Last month' => [$t->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $t->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'This year' => [$t->copy()->startOfYear()->toDateString(), $t->toDateString()],
        ];
    }

    /** Receipt details for the drawer on the Sales report: the receipt and the products on it. */
    public function receipt(string $code): View
    {
        $number = Sale::numberFromCode($code);
        abort_if($number === null, 404);
        $sale = Sale::with('lines')->findOrFail($number);
        $products = Product::with('image')->whereIn('id', $sale->lines->pluck('product_id')->filter()->unique()->all())->get()->keyBy('id');

        $cancellation = \Illuminate\Support\Facades\DB::table('pos_sale_cancellations')->where('sale_number', $sale->number)->first();

        return view('admin.reports.receipt-drawer', ['sale' => $sale, 'products' => $products, 'cancellation' => $cancellation]);
    }
}
