<?php

namespace App\Services\Pos\Reports;

use App\Services\Pos\CheckoutOptions;
use App\Services\Pos\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sales report for one date range, compared with the equivalent period just before it.
 *
 * Money rules (all amounts are worked in whole cents, then shown in pesos):
 *  - A receipt's net sale (excl. tax) = total − tax = subtotal − receipt discount.
 *  - Net sales = sum of net sale over paid receipts, i.e. receipts dated in the period that are not refunded.
 *    A receipt refunded later is removed from the period it was SOLD in (by sale date), so it is never
 *    subtracted a second time. "Refunds issued" (by refund date) is shown separately and not subtracted.
 *  - Average order value = net sales ÷ paid receipts.
 *  - Line revenue = unit price × quantity, less the line's share of the receipt discount (in proportion to
 *    the line's value), excl. tax. Line revenue across a receipt adds up to its net sale.
 *  - Gross profit = line revenue − sale-time cost (unit_cost × quantity), only for lines whose cost was
 *    recorded when they were sold. Coverage says how much of revenue that is. Never net profit.
 *
 * Breakdowns are three different questions about the same paid receipts, so each one adds up to net sales:
 *  - Sales channel: where the customer bought (sales.channel; blank = "In store", the Windows registers).
 *  - Recorded at / by: the register or terminal and the cashier saved on the receipt ("Not recorded" if blank).
 *  - Payment method: how the customer paid (sales.payment_method, any tender ever used).
 */
class SalesReport
{
    /** Ledger filters: query parameter => receipt column. */
    public const FILTERS = ['channel' => 'channel', 'terminal' => 'terminal', 'cashier' => 'cashier', 'payment' => 'payment_method'];

    /** Filter value for receipts where the field was left blank. */
    public const NOT_RECORDED = '__none__';

    public const NOT_RECORDED_LABEL = 'Not recorded';

    /** Below this many paid receipts the page warns that percentages swing easily. */
    public const LOW_VOLUME = 10;

    public readonly Carbon $start;      // first day, 00:00 shop time

    public readonly Carbon $end;        // day after the last day, 00:00 (exclusive)

    public readonly Carbon $prevStart;

    public readonly int $days;

    /** @var Collection<int, object> every receipt dated in the period (paid and refunded) */
    public readonly Collection $receipts;

    /** @var Collection<int, object> receipts dated in the previous equivalent period */
    public readonly Collection $previousReceipts;

    /**
     * @param  string  $from  first day (Y-m-d), inclusive
     * @param  string  $to  last day (Y-m-d), inclusive
     * @param  array<string, string>  $filters  ledger filters (see FILTERS)
     */
    public function __construct(string $from, string $to, public readonly array $filters = [])
    {
        $this->start = Carbon::parse($from)->startOfDay();
        $this->end = Carbon::parse($to)->startOfDay()->addDay();
        $this->days = (int) round($this->start->diffInDays($this->end));
        $this->prevStart = $this->start->copy()->subDays($this->days);
        $this->receipts = $this->load($this->start, $this->end);
        $this->previousReceipts = $this->load($this->prevStart, $this->start);
    }

    // ------------------------------------------------------------------ data

    private function load(Carbon $start, Carbon $end): Collection
    {
        return DB::table('sales')
            ->where('sale_date', '>=', $start->format('Y-m-d H:i:s'))->where('sale_date', '<', $end->format('Y-m-d H:i:s'))
            ->orderByDesc('sale_date')->orderByDesc('number')
            ->get(['number', 'sale_date', 'subtotal', 'discount_amount', 'tax', 'total', 'payment_method', 'channel', 'terminal', 'cashier', 'refunded', 'refund_date'])
            ->map(function ($r) {
                $r->number = (int) $r->number;
                $r->refunded = (bool) $r->refunded;
                $r->subtotal_c = Money::toCents($r->subtotal);
                $r->discount_c = Money::toCents($r->discount_amount);
                $r->tax_c = Money::toCents($r->tax);
                $r->total_c = Money::toCents($r->total);
                $r->net_c = $r->total_c - $r->tax_c;
                $r->code = 'R'.str_pad((string) $r->number, 6, '0', STR_PAD_LEFT);
                foreach (array_keys(self::FILTERS) as $dim) {
                    $r->{$dim.'_key'} = self::key($dim, $r);
                }

                return $r;
            });
    }

    /** The filter value a receipt belongs to for one breakdown. */
    public static function key(string $dim, object $r): string
    {
        $raw = trim((string) ($r->{self::FILTERS[$dim]} ?? ''));
        if ($dim === 'channel') {
            return CheckoutOptions::label($raw);   // blank channel = In store (register sales)
        }

        return $raw === '' ? self::NOT_RECORDED : $raw;
    }

    public static function label(string $key): string
    {
        return $key === self::NOT_RECORDED ? self::NOT_RECORDED_LABEL : $key;
    }

    public function paid(): Collection
    {
        return $this->receipts->where('refunded', false)->values();
    }

    public function previousPaid(): Collection
    {
        return $this->previousReceipts->where('refunded', false)->values();
    }

    // ------------------------------------------------------------------ headline numbers

    /** @return array{net:int, receipts:int, aov:int|null, discounts:int, tax:int, collected:int, refunded:int, refunded_receipts:int} cents */
    public static function totals(Collection $receipts): array
    {
        $paid = $receipts->where('refunded', false);
        $refunded = $receipts->where('refunded', true);
        $net = (int) $paid->sum('net_c');
        $count = $paid->count();

        return [
            'net' => $net,
            'receipts' => $count,
            'aov' => $count ? intdiv($net + intdiv($count, 2), $count) : null,
            'discounts' => (int) $paid->sum('discount_c'),
            'tax' => (int) $paid->sum('tax_c'),
            'collected' => (int) $paid->sum('total_c'),
            'refunded' => (int) $refunded->sum('total_c'),          // incl. tax, receipts SOLD in the period
            'refunded_receipts' => $refunded->count(),
        ];
    }

    public function current(): array
    {
        return self::totals($this->receipts);
    }

    public function previous(): array
    {
        return self::totals($this->previousReceipts);
    }

    /**
     * Refunds handed out during the period (by refund date), whatever day the sale was made.
     * Information only: it is NOT subtracted from net sales, which already leave refunded receipts out.
     *
     * @return array{amount:int, receipts:int, from_earlier:int}
     */
    public function refundsIssued(): array
    {
        $rows = DB::table('sales')->where('refunded', true)
            ->where('refund_date', '>=', $this->start->format('Y-m-d H:i:s'))->where('refund_date', '<', $this->end->format('Y-m-d H:i:s'))
            ->get(['total', 'sale_date']);
        $startStr = $this->start->format('Y-m-d H:i:s');

        return [
            'amount' => (int) $rows->sum(fn ($r) => Money::toCents($r->total)),
            'receipts' => $rows->count(),
            'from_earlier' => $rows->filter(fn ($r) => (string) $r->sale_date < $startStr)->count(),
        ];
    }

    /** Percentage change, or null when there is nothing to compare with. */
    public static function change(int|float|null $now, int|float|null $before): ?float
    {
        if ($now === null || $before === null || $before == 0) {
            return null;
        }

        return ($now - $before) / abs($before) * 100;
    }

    // ------------------------------------------------------------------ breakdowns

    /**
     * Net sales of paid receipts grouped one way. Rows add up to net sales.
     *
     * @return Collection<int, array{key:string, label:string, net:int, receipts:int, share:float|null}>
     */
    public static function breakdown(Collection $paid, string $dim): Collection
    {
        $total = (int) $paid->sum('net_c');

        return $paid->groupBy($dim.'_key')->map(fn ($rows, $key) => [
            'key' => (string) $key,
            'label' => self::label((string) $key),
            'net' => (int) $rows->sum('net_c'),
            'receipts' => $rows->count(),
            'share' => $total ? $rows->sum('net_c') / $total * 100 : null,
        ])->sortBy([['net', 'desc'], ['label', 'asc']])->values();
    }

    public function breakdowns(): array
    {
        $paid = $this->paid();

        return collect(array_keys(self::FILTERS))->mapWithKeys(fn ($dim) => [$dim => self::breakdown($paid, $dim)])->all();
    }

    // ------------------------------------------------------------------ trend

    /**
     * Net sales per day (per week when the range is longer than 62 days), with empty days as zero.
     *
     * @return list<array{label:string, start:string, net:int, receipts:int}>
     */
    public function trend(): array
    {
        $weekly = $this->days > 62;
        $buckets = [];
        for ($d = $this->start->copy(); $d->lt($this->end); $d->addDays($weekly ? 7 : 1)) {
            $buckets[$d->toDateString()] = ['label' => $weekly ? 'Week of '.$d->format('M j') : $d->format('M j'), 'start' => $d->toDateString(), 'net' => 0, 'receipts' => 0];
        }
        $keys = array_keys($buckets);
        foreach ($this->paid() as $r) {
            $day = substr((string) $r->sale_date, 0, 10);
            $i = $weekly ? intdiv((int) round(Carbon::parse($day)->diffInDays($this->start, true)), 7) : array_search($day, $keys, true);
            if ($i === false || ! isset($keys[$i])) {
                continue;
            }
            $buckets[$keys[$i]]['net'] += $r->net_c;
            $buckets[$keys[$i]]['receipts']++;
        }

        return array_values($buckets);
    }

    // ------------------------------------------------------------------ products and gross profit

    /** Lines of the given paid receipts with their revenue share of the receipt discount. */
    private function lines(Collection $paid): Collection
    {
        if ($paid->isEmpty()) {
            return collect();
        }
        $receipts = $paid->keyBy('number');

        return $paid->pluck('number')->chunk(500)->flatMap(fn ($numbers) => DB::table('sale_lines')
            ->whereIn('sale_number', $numbers->all())
            ->get(['sale_number', 'product_id', 'barcode', 'name', 'size', 'color', 'unit_price', 'quantity', 'unit_cost']))
            ->map(function ($l) use ($receipts) {
                $r = $receipts[(int) $l->sale_number];
                $value = Money::toCents($l->unit_price) * (int) $l->quantity;
                // Share of the receipt discount in proportion to value; line revenue adds up to the receipt's net sale.
                $l->revenue_c = $r->subtotal_c > 0 ? $value * ($r->subtotal_c - $r->discount_c) / $r->subtotal_c : 0.0;
                $l->quantity = (int) $l->quantity;
                $l->cost_c = $l->unit_cost === null ? null : Money::toCents($l->unit_cost) * $l->quantity;
                $l->group = $l->product_id !== '' ? $l->product_id : 'custom:'.mb_strtolower($l->name);
                $l->channel = $r->channel_key;

                return $l;
            });
    }

    /** @return array{by_revenue: Collection, by_units: Collection} top 5 each */
    public function topProducts(int $limit = 5): array
    {
        $groups = $this->lines($this->paid())->groupBy('group')->map(function ($rows) {
            $first = $rows->first();

            return [
                'name' => $first->name !== '' ? $first->name : 'Unnamed item',
                'variant' => trim($first->size.' / '.$first->color, ' /'),
                'barcode' => $first->barcode,
                'custom' => $first->product_id === '',
                'units' => (int) $rows->sum('quantity'),
                'revenue' => (int) round($rows->sum('revenue_c')),
            ];
        })->values();

        return [
            'by_revenue' => $groups->sortBy([['revenue', 'desc'], ['units', 'desc'], ['name', 'asc']])->take($limit)->values(),
            'by_units' => $groups->sortBy([['units', 'desc'], ['revenue', 'desc'], ['name', 'asc']])->take($limit)->values(),
        ];
    }

    /** Units sold per sales channel (paid receipts), keyed like the channel breakdown. */
    public function channelItems(): array
    {
        return $this->lines($this->paid())->groupBy('channel')->map(fn ($rows) => (int) $rows->sum('quantity'))->all();
    }

    /**
     * Top products by units, each split by the sales channels it sold through (channels in breakdown order).
     *
     * @return Collection<int, array{name:string, variant:string, units:int, revenue:int, channels:array<string,int>}>
     */
    public function productChannels(int $limit = 10): Collection
    {
        $order = self::breakdown($this->paid(), 'channel')->pluck('key')->all();

        return $this->lines($this->paid())->groupBy('group')->map(function ($rows) use ($order) {
            $first = $rows->first();
            $split = $rows->groupBy('channel')->map(fn ($r) => (int) $r->sum('quantity'));

            return [
                'name' => $first->name !== '' ? $first->name : 'Unnamed item',
                'variant' => trim($first->size.' / '.$first->color, ' /'),
                'units' => (int) $rows->sum('quantity'),
                'revenue' => (int) round($rows->sum('revenue_c')),
                'channels' => collect($order)->filter(fn ($c) => isset($split[$c]))->mapWithKeys(fn ($c) => [$c => $split[$c]])->all(),
            ];
        })->sortBy([['units', 'desc'], ['revenue', 'desc'], ['name', 'asc']])->take($limit)->values();
    }

    /**
     * Gross profit from sale-time costs only. Lines sold without a recorded cost (older sales, items with no
     * cost, custom charges) are left out of profit and reported as missing coverage, never costed at today's price.
     *
     * @return array{revenue:int, costed_revenue:int, cogs:int, gross_profit:int|null, margin:float|null, coverage:float|null, units:int, costed_units:int, status:string}
     */
    public function grossProfit(): array
    {
        $lines = $this->lines($this->paid());
        $costed = $lines->whereNotNull('cost_c');
        $revenue = (float) $lines->sum('revenue_c');
        $costedRevenue = (float) $costed->sum('revenue_c');
        $cogs = (int) $costed->sum('cost_c');
        $units = (int) $lines->sum('quantity');
        $costedUnits = (int) $costed->sum('quantity');
        $status = $units === 0 ? 'none' : ($costedUnits === 0 ? 'missing' : ($costedUnits === $units ? 'complete' : 'incomplete'));

        return [
            'revenue' => (int) round($revenue),
            'costed_revenue' => (int) round($costedRevenue),
            'cogs' => $cogs,
            'gross_profit' => $costedUnits ? (int) round($costedRevenue - $cogs) : null,
            'margin' => $costedRevenue > 0 ? ($costedRevenue - $cogs) / $costedRevenue * 100 : null,
            'coverage' => $revenue > 0 ? $costedRevenue / $revenue * 100 : null,
            'units' => $units,
            'costed_units' => $costedUnits,
            'status' => $status,
        ];
    }

    // ------------------------------------------------------------------ insights

    /**
     * Up to three short, factual observations. They describe what the numbers show; they never guess why.
     *
     * @return list<string>
     */
    public function insights(callable $money): array
    {
        $now = $this->current();
        $before = $this->previous();
        if ($now['receipts'] === 0) {
            return [];
        }
        $out = [];
        $prevLabel = 'the previous '.$this->days.' '.($this->days === 1 ? 'day' : 'days');

        if ($before['receipts'] === 0) {
            $out[] = 'No paid receipts in '.$prevLabel.', so there is nothing to compare net sales with yet.';
        } else {
            $pct = self::change($now['net'], $before['net']);
            $dir = $pct === null ? 'compared with' : ($pct > 0 ? 'up '.self::pct(abs($pct)).' from' : ($pct < 0 ? 'down '.self::pct(abs($pct)).' from' : 'the same as'));
            $out[] = 'Net sales were '.$money($now['net']).' from '.$now['receipts'].' paid '.self::plural($now['receipts'], 'receipt').', '.$dir.' '.$money($before['net']).' in '.$prevLabel.'.';
        }

        $channels = self::breakdown($this->paid(), 'channel');
        $top = $channels->first();
        if ($top && $top['share'] !== null) {
            $sentence = $top['label'].' accounted for '.self::pct($top['share']).' of net sales ('.$top['receipts'].' '.self::plural($top['receipts'], 'receipt').')';
            if ($before['net'] > 0) {
                $prev = self::breakdown($this->previousPaid(), 'channel')->firstWhere('key', $top['key']);
                $prevShare = $prev['share'] ?? 0.0;
                $a = (int) round($top['share']);
                $b = (int) round($prevShare);
                $sentence .= $a > $b ? ', up from '.$b.'% last period' : ($a < $b ? ', down from '.$b.'% last period' : ', the same share as last period');
            }
            $out[] = $sentence.'.';
        }

        if ($now['refunded_receipts'] > 0) {
            $out[] = $now['refunded_receipts'].' '.self::plural($now['refunded_receipts'], 'receipt').' sold in this period '.($now['refunded_receipts'] === 1 ? 'was' : 'were').' later refunded ('.$money($now['refunded']).' incl. tax); '.($now['refunded_receipts'] === 1 ? 'it is' : 'they are').' not counted in net sales.';
        } else {
            $best = $this->topProducts(1)['by_revenue']->first();
            if ($best && $best['revenue'] > 0) {
                $out[] = $best['name'].($best['variant'] !== '' ? ' ('.$best['variant'].')' : '').' brought in the most line revenue: '.$money($best['revenue']).' from '.$best['units'].' '.self::plural($best['units'], 'unit').'.';
            }
        }

        return array_slice($out, 0, 3);
    }

    public static function pct(float $value): string
    {
        return (abs($value) < 10 && round($value, 1) != round($value) ? number_format($value, 1) : (string) round($value)).'%';
    }

    public static function plural(int $n, string $word): string
    {
        return $n === 1 ? $word : $word.'s';
    }

    // ------------------------------------------------------------------ ledger (receipt list + export)

    /** Active ledger filters with their display labels. */
    public function activeFilters(): array
    {
        $names = ['channel' => 'Channel', 'terminal' => 'Recorded at', 'cashier' => 'Recorded by', 'payment' => 'Payment'];
        $out = [];
        foreach (self::FILTERS as $dim => $col) {
            if (($this->filters[$dim] ?? '') !== '') {
                $out[$dim] = ['name' => $names[$dim], 'value' => $this->filters[$dim], 'label' => self::label($this->filters[$dim])];
            }
        }

        return $out;
    }

    /**
     * Receipts in the period that match every active filter (paid and refunded, newest first).
     * The receipt list, its totals and the CSV export all use this same list.
     */
    public function ledger(): Collection
    {
        return $this->receipts->filter(function ($r) {
            foreach (self::FILTERS as $dim => $col) {
                $want = $this->filters[$dim] ?? '';
                if ($want !== '' && $r->{$dim.'_key'} !== $want) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /** @return array{paid:int, net:int, collected:int, refunded:int, refunded_amount:int} totals of the filtered receipt list */
    public function ledgerTotals(): array
    {
        $rows = $this->ledger();
        $paid = $rows->where('refunded', false);

        return [
            'paid' => $paid->count(),
            'net' => (int) $paid->sum('net_c'),
            'collected' => (int) $paid->sum('total_c'),
            'refunded' => $rows->where('refunded', true)->count(),
            'refunded_amount' => (int) $rows->where('refunded', true)->sum('total_c'),
        ];
    }

    // ------------------------------------------------------------------ CSV

    /** Amount for CSV: plain number with 2 decimals. */
    public static function csvAmount(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    }

    /** Text for CSV, safe to open in a spreadsheet (a leading = + - @ is not run as a formula). */
    public static function csvText(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && str_contains('=+-@', $value[0]) ? "'".$value : $value;
    }

    /** The CSV download: header + the same filtered receipt list the page shows. */
    public function csvRows(): \Generator
    {
        yield ['Receipt', 'Sale date', 'Status', 'Refund date', 'Sales channel', 'Recorded at', 'Recorded by', 'Payment method',
            'Subtotal', 'Discount', 'Net sale excl. tax', 'Tax', 'Total incl. tax'];
        foreach ($this->ledger() as $r) {
            yield [$r->code, (string) $r->sale_date, $r->refunded ? 'Refunded' : 'Paid', (string) ($r->refund_date ?? ''),
                self::csvText(self::label($r->channel_key)), self::csvText(self::label($r->terminal_key)),
                self::csvText(self::label($r->cashier_key)), self::csvText(self::label($r->payment_key)),
                self::csvAmount($r->subtotal_c), self::csvAmount($r->discount_c), self::csvAmount($r->net_c), self::csvAmount($r->tax_c), self::csvAmount($r->total_c)];
        }
    }
}
