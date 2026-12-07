<?php

namespace App\Services\Pos\Reports;

use App\Models\Pos\Product;
use App\Services\Pos\CheckoutOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-product reports: the list of all items with their sold / sent / held totals, and the full report
 * of one item (one size/colour) next to the other sizes and colours of the same design.
 *
 * Formulas:
 *  - Sold      = units on receipts that were not refunded (sale_lines), any channel.
 *  - Sales     = SUM(unit price × units) on those lines, before receipt discounts and tax.
 *  - Sent      = pieces on parcels to external sellers, cancelled parcels left out.
 *  - With sellers = sent − returned.
 *  - Sell-through = sold ÷ (sold + on hand), the share of the shop's own stock that has sold.
 */
class ProductInsights
{
    /** Product query with sold / sales / sent / held totals as columns, for the product list. */
    public function listQuery(): Builder
    {
        $sold = DB::table('sale_lines')->join('sales', 'sales.number', '=', 'sale_lines.sale_number')
            ->whereColumn('sale_lines.product_id', 'products.id')->where('sales.refunded', false);
        $parcel = DB::table('pos_parcel_lines')->join('pos_parcels', 'pos_parcels.id', '=', 'pos_parcel_lines.parcel_id')
            ->whereColumn('pos_parcel_lines.product_id', 'products.id')->where('pos_parcels.status', '!=', 'cancelled');

        return Product::query()->select('products.*')
            ->selectSub((clone $sold)->selectRaw('COALESCE(SUM(sale_lines.quantity), 0)'), 'sold_units')
            ->selectSub((clone $sold)->selectRaw('COALESCE(SUM(sale_lines.quantity * sale_lines.unit_price), 0)'), 'sold_amount')
            ->selectSub((clone $parcel)->selectRaw('COALESCE(SUM(pos_parcel_lines.quantity), 0)'), 'sent_units')
            ->selectSub((clone $parcel)->selectRaw('COALESCE(SUM(pos_parcel_lines.quantity - pos_parcel_lines.returned), 0)'), 'held_units');
    }

    public function forProduct(Product $product): array
    {
        $sales = DB::table('sale_lines')->join('sales', 'sales.number', '=', 'sale_lines.sale_number')
            ->where('sale_lines.product_id', $product->id)->where('sales.refunded', false)
            ->select('sales.number', 'sales.sale_date', 'sales.channel', 'sale_lines.quantity', 'sale_lines.unit_price')
            ->orderByDesc('sales.sale_date')->get();
        $parcels = DB::table('pos_parcel_lines as l')->join('pos_parcels as p', 'p.id', '=', 'l.parcel_id')
            ->leftJoin('pos_sellers as s', 's.id', '=', 'p.seller_id')
            ->where('l.product_id', $product->id)
            ->select('p.code', 'p.sent_on', 'p.status', 'p.seller_id', 's.name as seller', 'l.quantity', 'l.returned')
            ->orderByDesc('p.sent_on')->orderByDesc('p.id')->get();
        $activeParcels = $parcels->where('status', '!=', 'cancelled');

        $sold = (int) $sales->sum('quantity');
        $sent = (int) $activeParcels->sum('quantity');
        $returned = (int) $activeParcels->sum('returned');

        return [
            'kpis' => [
                'on_hand' => $product->quantity,
                'sold' => $sold,
                'sales' => (float) $sales->sum(fn ($r) => $r->quantity * $r->unit_price),
                'receipts' => $sales->pluck('number')->unique()->count(),
                'last_sold' => $sales->max('sale_date'),
                'sent' => $sent,
                'returned' => $returned,
                'held' => $sent - $returned,
                'sell_through' => ($sold + max(0, $product->quantity)) > 0 ? $sold / ($sold + max(0, $product->quantity)) * 100 : null,
            ],
            'monthly' => $this->monthly($sales, $activeParcels),
            'channels' => $sales->groupBy(fn ($r) => CheckoutOptions::label($r->channel))
                ->map(fn ($g, $name) => (object) ['channel' => $name, 'units' => (int) $g->sum('quantity'),
                    'amount' => (float) $g->sum(fn ($r) => $r->quantity * $r->unit_price)])
                ->sortByDesc('units')->values(),
            'sellers' => $activeParcels->groupBy('seller_id')->map(fn ($g) => (object) [
                'seller_id' => $g->first()->seller_id, 'seller' => $g->first()->seller ?? 'Removed seller',
                'parcels' => $g->count(), 'sent' => (int) $g->sum('quantity'), 'returned' => (int) $g->sum('returned'),
                'held' => (int) $g->sum('quantity') - (int) $g->sum('returned'), 'last_sent' => $g->max('sent_on'),
            ])->sortByDesc('sent')->values(),
            'parcels' => $parcels,
            'variants' => $this->listQuery()->where('name', $product->name)->where('brand', $product->brand)->get()
                ->sortBy(fn ($p) => $p->color.'|'.str_pad((string) SellerInsights::sizeRank((string) $p->size), 3, '0', STR_PAD_LEFT))->values(),
        ];
    }

    /** Units sold and sent to sellers per month, last 12 months. */
    private function monthly(Collection $sales, Collection $parcels): Collection
    {
        $sold = $sales->groupBy(fn ($r) => Carbon::parse($r->sale_date)->format('Y-m'));
        $sent = $parcels->groupBy(fn ($r) => Carbon::parse($r->sent_on)->format('Y-m'));

        return collect(range(11, 0))->map(function ($ago) use ($sold, $sent) {
            $m = now()->startOfMonth()->subMonths($ago);
            $k = $m->format('Y-m');

            return ['label' => $m->format('M'), 'long' => $m->format('F Y'),
                'sold' => (int) $sold->get($k, collect())->sum('quantity'), 'sent' => (int) $sent->get($k, collect())->sum('quantity')];
        });
    }
}
