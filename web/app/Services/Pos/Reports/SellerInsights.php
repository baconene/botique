<?php

namespace App\Services\Pos\Reports;

use App\Models\Pos\Seller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the external seller dashboard and the parcels overview.
 *
 * Formulas (cancelled parcels are left out of everything except the parcel list):
 *  - Pieces sent       = SUM(line quantity)
 *  - Returned          = SUM(line returned)
 *  - With seller now   = sent − returned (pieces still on consignment)
 *  - Return rate       = returned ÷ sent
 *  - Retail value held = with seller × the item's current price (items without a price are counted as not priced)
 */
class SellerInsights
{
    /** Parcel lines of non-cancelled parcels, joined to their parcel. */
    private function lines(?int $sellerId = null)
    {
        $q = DB::table('pos_parcel_lines as l')->join('pos_parcels as p', 'p.id', '=', 'l.parcel_id')->where('p.status', '!=', 'cancelled');
        if ($sellerId !== null) {
            $q->where('p.seller_id', $sellerId);
        }

        return $q;
    }

    /** One row of totals per seller id, for lists. */
    public function totalsBySeller(): Collection
    {
        $lines = $this->lines()->groupBy('p.seller_id')
            ->selectRaw('p.seller_id, SUM(l.quantity) as sent, SUM(l.returned) as returned')->get()->keyBy('seller_id');
        $parcels = DB::table('pos_parcels')->where('status', '!=', 'cancelled')->groupBy('seller_id')
            ->selectRaw("seller_id, COUNT(*) as parcels, MAX(sent_on) as last_sent, SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) as in_transit")
            ->get()->keyBy('seller_id');

        return $parcels->keys()->merge($lines->keys())->unique()->mapWithKeys(function ($id) use ($lines, $parcels) {
            $sent = (int) ($lines[$id]->sent ?? 0);
            $returned = (int) ($lines[$id]->returned ?? 0);

            return [$id => (object) [
                'parcels' => (int) ($parcels[$id]->parcels ?? 0),
                'in_transit' => (int) ($parcels[$id]->in_transit ?? 0),
                'last_sent' => $parcels[$id]->last_sent ?? null,
                'sent' => $sent, 'returned' => $returned, 'holding' => $sent - $returned,
            ]];
        });
    }

    /** Everything the seller profile shows. */
    public function forSeller(Seller $seller): array
    {
        $id = $seller->id;
        $rows = $this->lines($id)
            ->leftJoin('products as pr', 'pr.id', '=', 'l.product_id')
            ->select('l.*', 'p.sent_on', 'p.code', 'pr.price as current_price', 'pr.quantity as shop_stock')
            ->get();

        $sent = (int) $rows->sum('quantity');
        $returned = (int) $rows->sum('returned');
        $holding = $sent - $returned;
        $parcels = $seller->parcels()->withCount('lines')->withSum('lines as pieces', 'quantity')->withSum('lines as back', 'returned')
            ->orderByDesc('sent_on')->orderByDesc('id')->get();
        $active = $parcels->where('status', '!=', 'cancelled');

        $pricedHeld = $rows->filter(fn ($r) => (float) $r->current_price > 0);
        $first = $active->min('sent_on');
        $last = $active->max('sent_on');

        return [
            'kpis' => [
                'parcels' => $active->count(),
                'in_transit' => $active->where('status', 'in_transit')->count(),
                'delivered' => $active->where('status', 'delivered')->count(),
                'sent' => $sent,
                'returned' => $returned,
                'holding' => $holding,
                'return_rate' => $sent > 0 ? $returned / $sent * 100 : null,
                'designs' => $rows->pluck('name')->unique()->count(),
                'skus' => $rows->pluck('product_id')->unique()->count(),
                'avg_per_parcel' => $active->count() ? $sent / $active->count() : null,
                'first_sent' => $first,
                'last_sent' => $last,
                'days_since' => $last ? (int) Carbon::parse($last)->startOfDay()->diffInDays(now()->startOfDay()) : null,
                'retail_held' => $pricedHeld->sum(fn ($r) => ($r->quantity - $r->returned) * (float) $r->current_price),
                'unpriced_held' => (int) $rows->filter(fn ($r) => (float) $r->current_price <= 0)->sum(fn ($r) => $r->quantity - $r->returned),
            ],
            'monthly' => $this->monthly($rows),
            'designs' => $this->group($rows, fn ($r) => $r->name)->sortByDesc('sent')->values(),
            'sizes' => $this->group($rows, fn ($r) => $r->size ?: '—')->sortBy(fn ($g) => self::sizeRank($g->key))->values(),
            'colors' => $this->group($rows, fn ($r) => $r->color ?: '—')->sortByDesc('sent')->values(),
            'categories' => $this->group($rows, fn ($r) => $r->category ?: 'Uncategorised')->sortByDesc('sent')->values(),
            'holding' => $this->group($rows, fn ($r) => $r->product_id)
                ->filter(fn ($g) => $g->holding > 0)
                ->map(function ($g) use ($rows) {
                    $r = $rows->firstWhere('product_id', $g->key);
                    $g->name = $r->name;
                    $g->variant = trim($r->size.' / '.$r->color, ' /');
                    $g->barcode = $r->barcode;
                    $g->product_id = $r->product_id;
                    $g->exists = $r->shop_stock !== null;

                    return $g;
                })->sortBy([['name', 'asc'], ['variant', 'asc']])->values(),
            'parcels' => $parcels,
        ];
    }

    /** Pieces sent and returned per month, last 12 months including this one. */
    private function monthly(Collection $rows): Collection
    {
        $byMonth = $rows->groupBy(fn ($r) => Carbon::parse($r->sent_on)->format('Y-m'));

        return collect(range(11, 0))->map(function ($ago) use ($byMonth) {
            $m = now()->startOfMonth()->subMonths($ago);
            $g = $byMonth->get($m->format('Y-m'), collect());

            return ['key' => $m->format('Y-m'), 'label' => $m->format('M'), 'long' => $m->format('F Y'),
                'sent' => (int) $g->sum('quantity'), 'returned' => (int) $g->sum('returned')];
        });
    }

    private function group(Collection $rows, callable $key): Collection
    {
        $total = max(1, (int) $rows->sum('quantity'));

        return $rows->groupBy($key)->map(function ($g, $k) use ($total) {
            $sent = (int) $g->sum('quantity');
            $returned = (int) $g->sum('returned');

            return (object) [
                'key' => (string) $k, 'sent' => $sent, 'returned' => $returned, 'holding' => $sent - $returned,
                'share' => $sent / $total * 100, 'return_rate' => $sent > 0 ? $returned / $sent * 100 : null,
                'parcels' => $g->pluck('parcel_id')->unique()->count(),
            ];
        });
    }

    public static function sizeRank(string $size): int
    {
        $order = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '2XL', '3XL', '4XL'];
        $i = array_search(strtoupper($size), $order, true);

        return $i === false ? 99 : $i;
    }
}
