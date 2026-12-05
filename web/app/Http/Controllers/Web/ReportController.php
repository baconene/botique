<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Services\Pos\CheckoutOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function sales(Request $request): View
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $from = Carbon::parse($v['from'] ?? today()->subDays(29))->startOfDay();
        $to = Carbon::parse($v['to'] ?? today())->startOfDay();
        if ($to->lt($from) || $from->diffInDays($to) > 365) {
            throw ValidationException::withMessages(['to' => 'Choose an end date after the start, within a 366-day range.']);
        }

        return view('admin.reports.sales', $this->salesData($from, $to));
    }

    /** Everything the Sales report shows for a date range (days in shop time, both inclusive). */
    private function salesData(Carbon $from, Carbon $to): array
    {
        $range = Sale::where('sale_date', '>=', $from)->where('sale_date', '<', $to->copy()->addDay());
        $completed = (clone $range)->where('refunded', false);
        $totals = (clone $completed)->selectRaw('COUNT(*) as orders, COALESCE(SUM(total),0) as total, COALESCE(SUM(tax),0) as tax, COALESCE(SUM(discount_amount),0) as discounts')->first();
        $refunds = (clone $range)->where('refunded', true)->sum('total');
        $daily = (clone $completed)->selectRaw('DATE(sale_date) as day, SUM(total) as total')->groupByRaw('DATE(sale_date)')->orderBy('day')->get();
        $payments = (clone $completed)->selectRaw('payment_method, COUNT(*) as orders, SUM(total) as total')->groupBy('payment_method')->get();
        // Register sales have no channel and count as "In store".
        $channels = (clone $completed)->selectRaw('channel, COUNT(*) as orders, SUM(total) as total')->groupBy('channel')->get()
            ->groupBy(fn ($r) => CheckoutOptions::label($r->channel))
            ->map(fn ($rows, $name) => (object) ['channel' => $name, 'orders' => $rows->sum('orders'), 'total' => $rows->sum(fn ($r) => (float) $r->total)])
            ->sortByDesc('total')->values();
        // Items on paid receipts in the period, with the receipt's sales channel (blank = In store, the registers).
        $lines = DB::table('sale_lines')->join('sales', 'sales.number', '=', 'sale_lines.sale_number')
            ->where('sales.sale_date', '>=', $from)->where('sales.sale_date', '<', $to->copy()->addDay())->where('sales.refunded', false)
            ->get(['sales.channel', 'sale_lines.product_id', 'sale_lines.name', 'sale_lines.size', 'sale_lines.color', 'sale_lines.quantity', 'sale_lines.unit_price'])
            ->each(fn ($l) => $l->channel = CheckoutOptions::label($l->channel));
        $itemsByChannel = $lines->groupBy('channel')->map(fn ($rows) => (int) $rows->sum('quantity'));
        $channels = $channels->map(function ($c) use ($itemsByChannel, $totals) {
            $c->items = $itemsByChannel[$c->channel] ?? 0;
            $c->share = (float) $totals->total > 0 ? $c->total / (float) $totals->total * 100 : 0.0;

            return $c;
        });
        // Top products by units, each split by the channels it sold through.
        $top = $lines->groupBy(fn ($l) => $l->product_id !== '' ? $l->product_id : 'custom:'.mb_strtolower($l->name))
            ->map(function ($rows) use ($channels) {
                $first = $rows->first();
                $split = $rows->groupBy('channel')->map(fn ($r) => (int) $r->sum('quantity'));

                return (object) [
                    'name' => $first->name !== '' ? $first->name : 'Item',
                    'variant' => trim($first->size.' / '.$first->color, ' /'),
                    'units' => (int) $rows->sum('quantity'),
                    'revenue' => (float) $rows->sum(fn ($l) => $l->unit_price * $l->quantity),
                    // in the same order as the channel list, so colours match
                    'channels' => $channels->pluck('channel')->filter(fn ($c) => isset($split[$c]))->mapWithKeys(fn ($c) => [$c => $split[$c]])->all(),
                ];
            })->sortBy([['units', 'desc'], ['revenue', 'desc']])->take(10)->values();

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'totals' => $totals, 'refunds' => $refunds, 'daily' => $daily, 'payments' => $payments, 'channels' => $channels, 'top' => $top,
            'sales' => $range->orderByDesc('sale_date')->paginate(25)->withQueryString(),
        ];
    }

    public function inventory(Request $request): View
    {
        $v = $request->validate(['category' => ['nullable', 'string', 'max:100'], 'stock' => ['nullable', 'in:all,low,out']]);
        $query = Product::query()->when($v['category'] ?? null, fn ($q, $category) => $q->where('category', $category));
        if (($v['stock'] ?? '') === 'low') {
            $query->whereColumn('quantity', '<=', 'reorder_level');
        } elseif (($v['stock'] ?? '') === 'out') {
            $query->where('quantity', '<=', 0);
        }
        $totals = (clone $query)->selectRaw('COUNT(*) as items, COALESCE(SUM(quantity),0) as units, COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity * cost ELSE 0 END),0) as cost, COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity * price ELSE 0 END),0) as retail')->first();
        $categories = (clone $query)->selectRaw('category, COUNT(*) as items, SUM(quantity) as units')->groupBy('category')->orderByDesc('units')->get();

        return view('admin.reports.inventory', [
            'totals' => $totals, 'breakdown' => $categories, 'filters' => $v,
            'categories' => Product::where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'),
            'products' => $query->orderBy('quantity')->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    /** Receipt details for the drawer on the Sales report: the receipt and the products on it. */
    public function receipt(string $code): View
    {
        $number = Sale::numberFromCode($code);
        abort_if($number === null, 404);
        $sale = Sale::with('lines')->findOrFail($number);
        $products = Product::with('image')->whereIn('id', $sale->lines->pluck('product_id')->filter()->unique()->all())->get()->keyBy('id');

        return view('admin.reports.receipt-drawer', ['sale' => $sale, 'products' => $products]);
    }
}
