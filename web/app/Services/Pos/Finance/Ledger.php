<?php

namespace App\Services\Pos\Finance;

use App\Models\Pos\Sale;
use App\Services\Pos\CheckoutOptions;
use App\Services\Pos\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Nycah's money trail. All amounts are in cents; a positive amount is money in, a negative one money out.
 *
 *  sale          + sale total (incl. tax) on the sale date. A sale that was later cancelled still shows here.
 *  cancellation  − the same total on the date it was cancelled/refunded (web "Cancel order" or a register refund).
 *  income        + an income adjustment entered by hand.
 *  expense       − an expense adjustment entered by hand.
 *  reversal      the opposite of a cancelled adjustment, dated the day it was cancelled.
 *
 * Balance = opening balance (every entry before the range) + the running total of the entries in the range.
 * Nothing is deleted, so a balance shown for a past date never changes, except when a back-dated entry is added.
 */
class Ledger
{
    public const KINDS = [
        'sale' => 'Sale', 'cancellation' => 'Order cancelled', 'income' => 'Income adjustment',
        'expense' => 'Expense adjustment', 'reversal' => 'Adjustment cancelled',
    ];

    /** @param  array{tender?:?string, channel?:?string}  $f */
    public function entries(Range $r, array $f = []): Collection
    {
        $sales = $this->salesQuery($f)->whereBetween('s.sale_date', [$r->from, $r->to])
            ->get(['s.number', 's.sale_date', 's.total', 's.tax', 's.payment_method', 's.channel', 's.refunded', 's.refund_date', 's.cashier', 's.discount_amount']);
        // Item discounts (catalogue price − price charged) recorded by the web POS, per receipt.
        $itemDisc = DB::table('pos_sale_line_discounts')->whereIn('sale_number', $sales->pluck('number')->all() ?: [0])
            ->groupBy('sale_number')->selectRaw('sale_number, SUM((list_cents - unit_cents) * quantity) as c')->pluck('c', 'sale_number');
        $cancelled = $this->salesQuery($f)->where('s.refunded', true)->whereBetween('s.refund_date', [$r->from, $r->to])
            ->leftJoin('pos_sale_cancellations as c', 'c.sale_number', '=', 's.number')
            ->get(['s.number', 's.sale_date', 's.total', 's.tax', 's.payment_method', 's.channel', 's.refund_date', 'c.reason', 'c.staff_name']);
        $adjustments = $this->adjustmentQuery($f)->whereBetween('entry_date', [$r->from->toDateString(), $r->to->toDateString()])->get();

        $rows = collect();
        foreach ($sales as $s) {
            $rows->push((object) [
                'at' => Carbon::parse($s->sale_date), 'kind' => 'sale', 'ref' => self::saleCode($s->number), 'sale_number' => (int) $s->number,
                'description' => 'Receipt '.self::saleCode($s->number).(trim((string) $s->cashier) !== '' ? ' · '.$s->cashier : ''),
                'tender' => (string) $s->payment_method, 'channel' => CheckoutOptions::label($s->channel), 'category' => 'Sales',
                'amount' => Money::toCents($s->total), 'tax' => Money::toCents($s->tax ?? 0), 'side' => 'sales',
                'cancelled' => (bool) $s->refunded, 'staff' => (string) $s->cashier, 'adjustment_id' => null, 'order' => 1,
                'discount' => Money::toCents($s->discount_amount ?? 0) + (int) ($itemDisc[$s->number] ?? 0),
            ]);
        }
        foreach ($cancelled as $s) {
            $rows->push((object) [
                'at' => Carbon::parse($s->refund_date), 'kind' => 'cancellation', 'ref' => self::saleCode($s->number), 'sale_number' => (int) $s->number,
                'description' => 'Cancelled '.self::saleCode($s->number).' of '.Carbon::parse($s->sale_date)->format('M j').(trim((string) $s->reason) !== '' ? ' · '.$s->reason : ''),
                'tender' => (string) $s->payment_method, 'channel' => CheckoutOptions::label($s->channel), 'category' => 'Cancellations',
                'amount' => -Money::toCents($s->total), 'tax' => -Money::toCents($s->tax ?? 0), 'side' => 'sales',
                'cancelled' => false, 'staff' => (string) ($s->staff_name ?? ''), 'adjustment_id' => null, 'order' => 2,
            ]);
        }
        foreach ($adjustments as $a) {
            $kind = $a->is_reversal ? 'reversal' : $a->side;
            $created = $a->created_at ? Carbon::parse($a->created_at) : null;
            $rows->push((object) [
                'at' => Carbon::parse($a->entry_date)->setTime($created?->hour ?? 12, $created?->minute ?? 0, $created?->second ?? 0),
                'kind' => $kind, 'ref' => (string) $a->code, 'sale_number' => null,
                'description' => trim((string) $a->description) !== '' ? $a->description : self::KINDS[$kind],
                'tender' => (string) $a->tender, 'channel' => (string) $a->channel, 'category' => $a->category !== '' ? $a->category : 'Other',
                'amount' => (int) $a->amount_cents, 'tax' => 0, 'side' => $a->side,
                'cancelled' => $a->cancelled_at !== null, 'staff' => (string) $a->staff_name, 'adjustment_id' => (int) $a->id, 'order' => 3,
                'edited' => ($a->edited_at ?? null) !== null, 'reverses_id' => $a->reverses_id,
            ]);
        }

        return $rows->sortBy(fn ($e) => $e->at->format('Y-m-d H:i:s').'|'.$e->order.'|'.str_pad((string) ($e->sale_number ?? $e->adjustment_id), 10, '0', STR_PAD_LEFT))->values();
    }

    /** Balance before the range starts: every entry dated earlier. */
    public function openingBalance(Carbon $before, array $f = []): int
    {
        $sales = (string) $this->salesQuery($f)->where('s.sale_date', '<', $before)->sum('s.total');
        $cancels = (string) $this->salesQuery($f)->where('s.refunded', true)->where('s.refund_date', '<', $before)->sum('s.total');
        $adj = (int) $this->adjustmentQuery($f)->where('entry_date', '<', $before->toDateString())->sum('amount_cents');

        return Money::toCents($sales) - Money::toCents($cancels) + $adj;
    }

    /** Entries with the balance after each one. */
    public function withBalance(Collection $entries, int $opening): Collection
    {
        $balance = $opening;

        return $entries->map(function ($e) use (&$balance) {
            $balance += $e->amount;
            $e->balance = $balance;

            return $e;
        });
    }

    /** Totals for one range (see the formulas in the class comment and on the Summary page). */
    public function summary(Range $r, array $f = [], ?Collection $entries = null): array
    {
        $e = $entries ?? $this->entries($r, $f);
        $sales = $e->where('kind', 'sale');
        $cancels = $e->where('kind', 'cancellation');
        $kept = $sales->where('cancelled', false);
        $income = $e->where('side', 'income');
        $expense = $e->where('side', 'expense');
        $gross = (int) $sales->sum('amount');
        $cancelled = -(int) $cancels->sum('amount');
        $netSales = $gross - $cancelled;
        $otherIncome = (int) $income->sum('amount');
        $expenses = -(int) $expense->sum('amount');

        return [
            'range' => $r,
            'gross_sales' => $gross,
            'receipts' => $sales->count(),
            'cancelled' => $cancelled,
            'cancel_count' => $cancels->count(),
            'net_sales' => $netSales,
            'tax' => (int) $e->sum('tax'),
            // Discounts given on receipts that were not cancelled (receipt discounts + recorded item discounts).
            'discounts' => (int) $kept->sum(fn ($x) => $x->discount ?? 0),
            'other_income' => $otherIncome,
            'expenses' => $expenses,
            'net' => (int) $e->sum('amount'),
            'money_in' => (int) $e->where('amount', '>', 0)->sum('amount'),
            'money_out' => -(int) $e->where('amount', '<', 0)->sum('amount'),
            'kept_receipts' => $kept->count(),
            'aov' => $kept->count() ? intdiv((int) $kept->sum('amount'), $kept->count()) : null,
            'cancel_rate' => $sales->count() ? $sales->where('cancelled', true)->count() / $sales->count() * 100 : null,
            'expense_ratio' => ($netSales + $otherIncome) > 0 ? $expenses / ($netSales + $otherIncome) * 100 : null,
            'margin' => ($netSales + $otherIncome) > 0 ? ($netSales + $otherIncome - $expenses) / ($netSales + $otherIncome) * 100 : null,
            'tenders' => $this->groupMoney($e, fn ($x) => $x->tender !== '' ? $x->tender : 'Not recorded'),
            'channels' => $this->channels($e),
            'expense_categories' => $this->groupMoney($expense, fn ($x) => $x->category)->sortByDesc('out')->values(),
            'income_categories' => $this->groupMoney($income, fn ($x) => $x->category)->sortByDesc('in')->values(),
            'daily' => $this->daily($r, $e),
        ];
    }

    /** Money in / out / net per key, biggest net first. */
    private function groupMoney(Collection $e, callable $key): Collection
    {
        $all = max(1, (int) $e->where('amount', '>', 0)->sum('amount'));

        return $e->groupBy($key)->map(function ($g, $k) use ($all) {
            $in = (int) $g->where('amount', '>', 0)->sum('amount');
            $out = -(int) $g->where('amount', '<', 0)->sum('amount');

            return (object) ['key' => (string) $k, 'in' => $in, 'out' => $out, 'net' => $in - $out, 'count' => $g->count(),
                'sales' => $g->where('kind', 'sale')->count(), 'share' => $in / $all * 100];
        })->sortByDesc('net')->values();
    }

    /** Per sales channel: sales, cancellations and income adjustments that carry a channel. */
    private function channels(Collection $e): Collection
    {
        $rows = $e->filter(fn ($x) => in_array($x->kind, ['sale', 'cancellation'], true) || ($x->side === 'income' && $x->channel !== ''));
        $netAll = max(1, (int) $rows->sum('amount'));

        return $rows->groupBy(fn ($x) => $x->channel !== '' ? $x->channel : 'In store')->map(function ($g, $k) use ($netAll) {
            $sales = $g->where('kind', 'sale');
            $kept = $sales->where('cancelled', false);
            $net = (int) $g->sum('amount');

            return (object) [
                'key' => (string) $k, 'gross' => (int) $sales->sum('amount'), 'cancelled' => -(int) $g->where('kind', 'cancellation')->sum('amount'),
                'other' => (int) $g->where('side', 'income')->sum('amount'), 'net' => $net, 'receipts' => $sales->count(),
                'discount' => (int) $kept->sum(fn ($x) => $x->discount ?? 0),
                'aov' => $kept->count() ? intdiv((int) $kept->sum('amount'), $kept->count()) : null, 'share' => $net / $netAll * 100,
            ];
        })->sortByDesc('net')->values();
    }

    /** Money in, out and net per day of the range. */
    private function daily(Range $r, Collection $e): Collection
    {
        $byDay = $e->groupBy(fn ($x) => $x->at->toDateString());
        $out = collect();
        for ($d = $r->from->copy(); $d->lte($r->to) && $out->count() < 400; $d->addDay()) {
            $g = $byDay->get($d->toDateString(), collect());
            $out->push(['date' => $d->toDateString(), 'label' => $d->format('j'), 'long' => $d->format('D, M j'),
                'in' => (int) $g->where('amount', '>', 0)->sum('amount'), 'out' => -(int) $g->where('amount', '<', 0)->sum('amount'),
                'net' => (int) $g->sum('amount'), 'sales' => (int) $g->whereIn('kind', ['sale', 'cancellation'])->sum('amount')]);
        }

        return $out;
    }

    private function salesQuery(array $f)
    {
        $q = DB::table('sales as s');
        if (! empty($f['tender'])) {
            $q->where('s.payment_method', $f['tender']);
        }
        if (! empty($f['channel'])) {
            $f['channel'] === 'In store'
                ? $q->where(fn ($w) => $w->whereNull('s.channel')->orWhere('s.channel', '')->orWhere('s.channel', 'In store'))
                : $q->where('s.channel', $f['channel']);
        }

        return $q;
    }

    private function adjustmentQuery(array $f)
    {
        $q = DB::table('pos_fin_adjustments');
        if (! empty($f['tender'])) {
            $q->where('tender', $f['tender']);
        }
        if (! empty($f['channel'])) {
            $q->where('channel', $f['channel']);
        }

        return $q;
    }

    public static function saleCode(int|string $number): string
    {
        return 'R'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}
