<?php

namespace App\Services\Pos\Reports;

use App\Services\Pos\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stock on hand valued at cost and at retail, per SKU (one product row = one size/color) and per category.
 *
 * Rules:
 *  - Extended cost = units on hand × unit cost, only for SKUs with a recorded cost and positive stock.
 *  - Retail value = units on hand × current price, for positive stock.
 *  - A cost of 0 (the database default) counts as NOT RECORDED: it is left out of the cost valuation and
 *    counted as excluded, never valued at zero. A cost above the price is flagged for checking.
 *  - Negative stock is flagged and left out of both valuations (it usually means a count needs fixing).
 *  - "Markup on costed stock" = retail value − extended cost for the same costed SKUs. It is potential
 *    markup before discounts, tax and expenses, not profit.
 */
class InventoryReport
{
    public const STOCK = ['all', 'low', 'out', 'negative'];

    public const COST = ['all', 'missing', 'check'];

    /** @var Collection<int, object> SKUs matching the filters, flags and values worked out */
    public readonly Collection $items;

    /** @param array{category?:string|null, stock?:string|null, cost?:string|null, q?:string|null} $filters */
    public function __construct(public readonly array $filters = [])
    {
        $q = DB::table('products');
        if (($filters['category'] ?? '') !== '') {
            $q->where('category', $filters['category'] === 'Uncategorized' ? '' : $filters['category']);
        }
        if (($filters['q'] ?? '') !== '') {
            foreach (preg_split('/\s+/', trim($filters['q']), -1, PREG_SPLIT_NO_EMPTY) as $token) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $token).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('barcode', 'like', $like)
                    ->orWhere('brand', 'like', $like)->orWhere('size', 'like', $like)->orWhere('color', 'like', $like));
            }
        }
        match ($filters['stock'] ?? 'all') {
            'low' => $q->whereColumn('quantity', '<=', 'reorder_level'),   // low, out or negative
            'out' => $q->where('quantity', '<=', 0),
            'negative' => $q->where('quantity', '<', 0),
            default => null,
        };

        $items = $q->orderBy('quantity')->orderBy('name')->orderBy('barcode')
            ->get(['id', 'barcode', 'name', 'category', 'brand', 'size', 'color', 'price', 'cost', 'quantity', 'reorder_level'])
            ->map(fn ($p) => self::value($p));

        $this->items = match ($filters['cost'] ?? 'all') {
            'missing' => $items->where('cost_missing', true)->values(),
            'check' => $items->where('cost_check', true)->values(),
            default => $items,
        };
    }

    public static function value(object $p): object
    {
        $p->quantity = (int) $p->quantity;
        $p->reorder_level = (int) $p->reorder_level;
        $p->price_c = Money::toCents($p->price);
        $p->cost_c = Money::toCents($p->cost);
        $p->cost_missing = $p->cost_c <= 0;
        $p->cost_check = ! $p->cost_missing && $p->price_c > 0 && $p->cost_c > $p->price_c;
        $p->negative = $p->quantity < 0;
        $p->out = $p->quantity === 0;
        $p->low = $p->quantity > 0 && $p->quantity <= $p->reorder_level;
        $on = max(0, $p->quantity);
        $p->extended_c = ! $p->cost_missing && $on > 0 ? $on * $p->cost_c : null;
        $p->retail_c = $on * $p->price_c;
        $p->category_label = trim((string) $p->category) !== '' ? $p->category : 'Uncategorized';
        $p->variant = trim($p->size.' / '.$p->color, ' /');

        return $p;
    }

    /** Totals for a set of SKUs (the whole filtered list, or one category). */
    public static function totals(Collection $items): array
    {
        $positive = $items->filter(fn ($p) => $p->quantity > 0);
        $costed = $positive->reject(fn ($p) => $p->cost_missing);
        $uncosted = $positive->filter(fn ($p) => $p->cost_missing);
        $negative = $items->where('negative', true);
        $extended = (int) $costed->sum('extended_c');
        $costedRetail = (int) $costed->sum('retail_c');

        return [
            'skus' => $items->count(),
            'units' => (int) $positive->sum('quantity'),
            'cost_value' => $extended,                                   // known-cost valuation only
            'retail_value' => (int) $positive->sum('retail_c'),
            'costed_retail' => $costedRetail,
            'markup' => $costed->isEmpty() ? null : $costedRetail - $extended,
            'costed_units' => (int) $costed->sum('quantity'),
            'missing_cost_skus' => $uncosted->count(),
            'missing_cost_units' => (int) $uncosted->sum('quantity'),
            'negative_skus' => $negative->count(),
            'negative_units' => (int) -$negative->sum('quantity'),
            'low_skus' => $items->where('low', true)->count(),
            'out_skus' => $items->where('out', true)->count(),
            'check_skus' => $items->where('cost_check', true)->count(),
            'coverage' => $positive->sum('quantity') > 0 ? $costed->sum('quantity') / $positive->sum('quantity') * 100 : null,
        ];
    }

    public function summary(): array
    {
        return self::totals($this->items);
    }

    /** @return Collection<int, array> category totals, largest retail value first */
    public function categories(): Collection
    {
        return $this->items->groupBy('category_label')
            ->map(fn ($rows, $name) => ['category' => (string) $name] + self::totals($rows))
            ->sortBy([['retail_value', 'desc'], ['category', 'asc']])->values();
    }

    /** The CSV download: header + the same filtered SKU list the page shows. */
    public function csvRows(): \Generator
    {
        $text = [SalesReport::class, 'csvText'];
        $amount = [SalesReport::class, 'csvAmount'];
        yield ['Barcode', 'Item', 'Category', 'Brand', 'Size', 'Color', 'On hand', 'Reorder at', 'Unit cost', 'Extended cost', 'Price', 'Retail value', 'Flags'];
        foreach ($this->items as $p) {
            $flags = array_keys(array_filter(['Cost not recorded' => $p->cost_missing, 'Cost above price' => $p->cost_check,
                'Negative stock' => $p->negative, 'Out of stock' => $p->out, 'Low stock' => $p->low]));
            yield [$text($p->barcode), $text($p->name), $text($p->category_label), $text($p->brand), $text($p->size), $text($p->color),
                $p->quantity, $p->reorder_level, $p->cost_missing ? '' : $amount($p->cost_c), $amount($p->extended_c),
                $amount($p->price_c), $amount($p->retail_c), implode('; ', $flags)];
        }
    }
}
