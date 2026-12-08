<?php

namespace App\Services\Pos\Reports;

use App\Services\Pos\CheckoutOptions;
use App\Services\Pos\Finance\Range;
use App\Services\Pos\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reports → Discounts: what was given away, on which channel, on which products and on which orders.
 *
 * Formulas (cancelled orders are left out):
 *  - Receipt discount = sales.discount_amount (the % discount plus any peso discount, e.g. a channel that paid short).
 *  - Item discount    = (catalogue price − price charged) × pieces, from pos_sale_line_discounts. Recorded for web POS
 *                       sales; a price lowered at a Windows register is not known, so it is not counted here.
 *  - Short payment    = the peso part of a receipt discount whose reason starts with "Short payment".
 *  - Before discounts = paid total + receipt discount + item discounts (tax included in the paid total).
 *  - Discount rate    = discounts ÷ before discounts.
 */
class DiscountInsights
{
    public function report(Range $r, array $f = []): array
    {
        $q = DB::table('sales as s')->where('s.refunded', false)->whereBetween('s.sale_date', [$r->from, $r->to])
            ->leftJoin('pos_sale_discounts as d', 'd.sale_number', '=', 's.number')
            ->select('s.number', 's.sale_date', 's.total', 's.discount_amount', 's.discount_percent', 's.payment_method', 's.channel', 's.cashier',
                'd.fixed_cents', 'd.reason');
        if (! empty($f['tender'])) {
            $q->where('s.payment_method', $f['tender']);
        }
        if (! empty($f['channel'])) {
            $f['channel'] === 'In store'
                ? $q->where(fn ($w) => $w->whereNull('s.channel')->orWhere('s.channel', '')->orWhere('s.channel', 'In store'))
                : $q->where('s.channel', $f['channel']);
        }
        $sales = $q->get();
        $numbers = $sales->pluck('number')->all();
        $lineDisc = collect();
        foreach (array_chunk($numbers, 500) as $chunk) {
            $lineDisc = $lineDisc->concat(DB::table('pos_sale_line_discounts as ld')
                ->join('sale_lines as l', fn ($j) => $j->on('l.sale_number', '=', 'ld.sale_number')->on('l.line_no', '=', 'ld.line_no'))
                ->whereIn('ld.sale_number', $chunk)
                ->get(['ld.sale_number', 'ld.list_cents', 'ld.unit_cents', 'ld.quantity', 'l.product_id', 'l.name', 'l.size', 'l.color']));
        }
        $itemBySale = $lineDisc->groupBy('sale_number')->map(fn ($g) => (int) $g->sum(fn ($x) => ($x->list_cents - $x->unit_cents) * $x->quantity));

        $orders = $sales->map(function ($s) use ($itemBySale) {
            $receipt = Money::toCents($s->discount_amount);
            $item = (int) ($itemBySale[$s->number] ?? 0);
            $paid = Money::toCents($s->total);
            $fixed = (int) ($s->fixed_cents ?? 0);

            return (object) [
                'number' => (int) $s->number, 'code' => 'R'.str_pad((string) $s->number, 6, '0', STR_PAD_LEFT), 'at' => Carbon::parse($s->sale_date),
                'channel' => CheckoutOptions::label($s->channel), 'tender' => (string) $s->payment_method, 'cashier' => (string) $s->cashier,
                'paid' => $paid, 'receipt' => $receipt, 'item' => $item, 'discount' => $receipt + $item, 'before' => $paid + $receipt + $item,
                'percent' => (float) $s->discount_percent, 'fixed' => $fixed, 'reason' => (string) ($s->reason ?? ''),
                'short' => $fixed > 0 && str_starts_with((string) $s->reason, 'Short payment') ? $fixed : 0,
            ];
        });
        $discounted = $orders->filter(fn ($o) => $o->discount > 0)->sortByDesc('at')->values();
        $all = (int) $orders->sum('discount');
        $before = (int) $orders->sum('before');

        return [
            'kpis' => [
                'discounts' => $all, 'receipt' => (int) $orders->sum('receipt'), 'item' => (int) $orders->sum('item'), 'short' => (int) $orders->sum('short'),
                'before' => $before, 'paid' => (int) $orders->sum('paid'), 'rate' => $before > 0 ? $all / $before * 100 : null,
                'orders' => $orders->count(), 'discounted_orders' => $discounted->count(),
                'avg' => $discounted->count() ? intdiv($all, $discounted->count()) : null,
            ],
            'channels' => $orders->groupBy('channel')->map(fn ($g, $k) => (object) [
                'key' => $k, 'orders' => $g->count(), 'discounted' => $g->filter(fn ($o) => $o->discount > 0)->count(),
                'before' => (int) $g->sum('before'), 'receipt' => (int) $g->sum('receipt'), 'item' => (int) $g->sum('item'),
                'short' => (int) $g->sum('short'), 'discount' => (int) $g->sum('discount'), 'paid' => (int) $g->sum('paid'),
                'rate' => $g->sum('before') > 0 ? $g->sum('discount') / $g->sum('before') * 100 : null,
            ])->sortByDesc('discount')->values(),
            'products' => $this->products($lineDisc),
            'reasons' => $discounted->filter(fn ($o) => $o->fixed > 0)->groupBy(fn ($o) => $o->reason !== '' ? $o->reason : 'Discount')
                ->map(fn ($g, $k) => (object) ['key' => $k, 'orders' => $g->count(), 'amount' => (int) $g->sum('fixed')])->sortByDesc('amount')->values(),
            'orders' => $discounted,
        ];
    }

    /** Item discounts per product (one row per size / colour). */
    private function products(Collection $lines): Collection
    {
        return $lines->groupBy(fn ($x) => $x->product_id ?: $x->name.'|'.$x->size.'|'.$x->color)->map(function ($g) {
            $first = $g->first();
            $list = (int) $g->sum(fn ($x) => $x->list_cents * $x->quantity);
            $disc = (int) $g->sum(fn ($x) => ($x->list_cents - $x->unit_cents) * $x->quantity);

            return (object) [
                'product_id' => $first->product_id, 'name' => $first->name, 'variant' => trim($first->size.' / '.$first->color, ' /'),
                'pieces' => (int) $g->sum('quantity'), 'orders' => $g->pluck('sale_number')->unique()->count(),
                'list' => $list, 'discount' => $disc, 'rate' => $list > 0 ? $disc / $list * 100 : null,
            ];
        })->sortByDesc('discount')->values();
    }
}
