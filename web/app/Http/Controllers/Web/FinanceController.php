<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Sale;
use App\Services\Pos\CheckoutOptions;
use App\Services\Pos\Finance\Adjustments;
use App\Services\Pos\Finance\Cancellations;
use App\Services\Pos\Finance\FinanceSettings;
use App\Services\Pos\Finance\Filters;
use App\Services\Pos\Finance\Insights;
use App\Services\Pos\Finance\Ledger;
use App\Services\Pos\Finance\Range;
use App\Services\Pos\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Financials: Summary | Ledger | Performance, manual adjustments, order cancellation and the Financial recap report. */
class FinanceController extends Controller
{
    public const EXPENSE_CATEGORIES = ['Production', 'Supplies & packaging', 'Shipping & delivery', 'Rent', 'Salaries & wages', 'Marketing & ads', 'Utilities & internet', 'Platform & payment fees', 'Equipment', 'Other'];

    public const INCOME_CATEGORIES = ['Consignment payout', 'Wholesale', 'Event / pop-up', 'Capital / owner funds', 'Refund received', 'Other'];

    public function __construct(private Ledger $ledger, private FinanceSettings $settings, private CheckoutOptions $checkout, private Insights $insights) {}

    public function summary(Request $request): View
    {
        $f = Filters::fromRequest($request, $this->settings);

        return view('admin.finance.summary', $this->common($f) + [
            's' => $this->ledger->summary($f->range, $f->scope()),
            'opening' => $this->ledger->openingBalance($f->range->from, $f->scope()),
        ]);
    }

    public function ledger(Request $request): View
    {
        $f = Filters::fromRequest($request, $this->settings);
        $v = $request->validate(['kind' => ['nullable', 'in:'.implode(',', array_keys(Ledger::KINDS))], 'q' => ['nullable', 'string', 'max:100']]);
        $opening = $this->ledger->openingBalance($f->range->from, $f->scope());
        $entries = $this->ledger->withBalance($this->ledger->entries($f->range, $f->scope()), $opening);
        $closing = $entries->last()->balance ?? $opening;

        // Kind / search only hide rows; balances stay those of the full ledger.
        $shown = $entries->when($v['kind'] ?? null, fn ($c, $k) => $c->where('kind', $k))
            ->when($v['q'] ?? null, fn ($c, $q) => $c->filter(fn ($e) => Str::contains(mb_strtolower($e->ref.' '.$e->description.' '.$e->category.' '.$e->tender.' '.$e->channel), mb_strtolower($q))))
            ->reverse()->values();   // newest first
        $page = max(1, (int) $request->query('page', 1));
        $paged = new LengthAwarePaginator($shown->forPage($page, 50)->values(), $shown->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('admin.finance.ledger', $this->common($f) + [
            'entries' => $paged, 'opening' => $opening, 'closing' => $closing, 'ledgerFilters' => $v,
            'totals' => ['in' => (int) $entries->where('amount', '>', 0)->sum('amount'), 'out' => -(int) $entries->where('amount', '<', 0)->sum('amount'), 'count' => $entries->count()],
        ]);
    }

    public function ledgerExport(Request $request): StreamedResponse
    {
        $f = Filters::fromRequest($request, $this->settings);
        $opening = $this->ledger->openingBalance($f->range->from, $f->scope());
        $entries = $this->ledger->withBalance($this->ledger->entries($f->range, $f->scope()), $opening);
        $name = 'nycah-ledger-'.$f->range->from->toDateString().'-to-'.$f->range->to->toDateString().'.csv';

        return response()->streamDownload(function () use ($entries, $opening, $f) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Time', 'Type', 'Reference', 'Description', 'Category', 'Tender', 'Channel', 'Money in', 'Money out', 'Balance', 'Status', 'Recorded by']);
            fputcsv($out, [$f->range->from->toDateString(), '', 'Opening balance', '', '', '', '', '', '', '', Money::format($opening), '', '']);
            foreach ($entries as $e) {
                fputcsv($out, [$e->at->toDateString(), $e->at->format('H:i'), Ledger::KINDS[$e->kind], $e->ref, $e->description, $e->category, $e->tender, $e->channel,
                    $e->amount > 0 ? Money::format($e->amount) : '', $e->amount < 0 ? Money::format(-$e->amount) : '', Money::format($e->balance),
                    $e->cancelled ? 'Cancelled later' : '', $e->staff]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function performance(Request $request): View
    {
        $f = Filters::fromRequest($request, $this->settings);
        $now = $this->ledger->summary($f->range, $f->scope());
        $before = $this->ledger->summary($f->previous, $f->scope());

        return view('admin.finance.performance', $this->common($f) + [
            'now' => $now, 'before' => $before, 'insights' => $this->insights->compare($now, $before),
        ]);
    }

    public function recap(Request $request): View
    {
        $v = $request->validate(['periods' => ['nullable', 'in:3,6,12']]);
        $n = (int) ($v['periods'] ?? 6);
        $periods = collect($this->settings->lastPeriods($n))->map(fn (Range $r) => $this->ledger->summary($r));
        $total = $this->ledger->summary(new Range($periods->first()['range']->from, $periods->last()['range']->to));

        return view('admin.reports.financials', [
            'periods' => $periods, 'total' => $total, 'n' => $n, 'startDay' => $this->settings->periodStartDay(),
            'insights' => $this->insights->recap($periods),
            'channelNames' => $periods->flatMap(fn ($p) => $p['channels']->pluck('key'))->unique()->values(),
        ]);
    }

    /** Reports → Discounts: by channel, product and order (same period / tender / channel filter as Financials). */
    public function discounts(Request $request, \App\Services\Pos\Reports\DiscountInsights $insights): View
    {
        $f = Filters::fromRequest($request, $this->settings);

        return view('admin.reports.discounts', $this->common($f) + ['d' => $insights->report($f->range, $f->scope())]);
    }

    public function createAdjustment(Request $request, string $side): View
    {
        abort_unless(in_array($side, ['income', 'expense'], true), 404);

        return view('admin.finance.adjustment', [
            'side' => $side, 'clientRef' => (string) Str::uuid(),
            'categories' => $side === 'income' ? self::INCOME_CATEGORIES : self::EXPENSE_CATEGORIES,
            'tenders' => $this->checkout->tenders(), 'channels' => $this->checkout->channels(),
        ]);
    }

    public function storeAdjustment(Request $request, Adjustments $adjustments, string $side): RedirectResponse
    {
        abort_unless(in_array($side, ['income', 'expense'], true), 404);
        $v = $request->validate([
            'client_ref' => ['required', 'string', 'max:64'],
            'entry_date' => ['required', 'date', 'before_or_equal:'.now()->addDay()->toDateString()],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'category' => ['required', 'string', 'max:60'],
            'tender' => ['nullable', 'string', 'max:20'],
            'channel' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:500'],
        ], ['amount.regex' => 'Enter an amount like 1500 or 1500.50.']);

        [$adj, $created] = $adjustments->create($side, $v, $request->user('staff'), $v['client_ref']);
        $what = $side === 'income' ? 'Income' : 'Expense';
        $msg = $created ? "{$what} adjustment {$adj->code} recorded: ".config('pos.currency_symbol').Money::format(abs((int) $adj->amount_cents)).'.'
            : "{$adj->code} was already recorded, so nothing was added twice.";

        return redirect()->route('admin.finance.ledger', ['period' => 'custom', 'from' => substr((string) $adj->entry_date, 0, 10), 'to' => substr((string) $adj->entry_date, 0, 10)])->with('status', $msg);
    }

    public function cancelAdjustment(Request $request, Adjustments $adjustments, int $adjustment): RedirectResponse
    {
        $v = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'client_ref' => ['required', 'string', 'max:64']]);
        [$rev, $created] = $adjustments->cancel($adjustment, trim((string) ($v['reason'] ?? '')), $request->user('staff'), $v['client_ref']);
        $original = DB::table('pos_fin_adjustments')->find($adjustment);

        return back()->with('status', $created ? "{$original->code} cancelled. Reversal {$rev->code} was added to the ledger; nothing was deleted."
            : "{$original->code} was already cancelled ({$rev->code}).");
    }

    /** Deletes a cancelled order after saving a full copy of it in the change history. */
    public function deleteSale(Request $request, Cancellations $cancellations, string $code): RedirectResponse
    {
        $number = Sale::numberFromCode($code);
        abort_if($number === null, 404);
        $v = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the order is deleted. It is kept in the change history.']);
        $deleted = $cancellations->deleteCancelled($number, trim($v['reason']), $request->user('staff'));
        $code = Ledger::saleCode($number);

        return back()->with('status', $deleted
            ? "Cancelled order {$code} deleted. A full copy of the receipt is kept in the change history."
            : "Order {$code} was already deleted.");
    }

    public function editAdjustment(int $adjustment): View
    {
        $a = DB::table('pos_fin_adjustments')->find($adjustment);
        abort_unless($a, 404);

        return view('admin.finance.adjustment', [
            'side' => $a->side, 'clientRef' => (string) Str::uuid(), 'adjustment' => $a,
            'categories' => $a->side === 'income' ? self::INCOME_CATEGORIES : self::EXPENSE_CATEGORIES,
            'tenders' => $this->checkout->tenders(), 'channels' => $this->checkout->channels(),
            'history' => DB::table('pos_fin_audit')->where('adjustment_id', $a->id)->orderByDesc('id')->get(),
        ]);
    }

    public function updateAdjustment(Request $request, Adjustments $adjustments, int $adjustment): RedirectResponse
    {
        $v = $request->validate([
            'entry_date' => ['required', 'date', 'before_or_equal:'.now()->addDay()->toDateString()],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'category' => ['required', 'string', 'max:60'],
            'tender' => ['nullable', 'string', 'max:20'],
            'channel' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['amount.regex' => 'Enter an amount like 1500 or 1500.50.']);
        $changed = $adjustments->update($adjustment, $v, $request->user('staff'), trim((string) ($v['reason'] ?? '')));
        $code = DB::table('pos_fin_adjustments')->where('id', $adjustment)->value('code');

        return redirect()->route('admin.finance.ledger', ['period' => 'custom', 'from' => $v['entry_date'], 'to' => $v['entry_date']])
            ->with('status', $changed ? "{$code} updated. The previous version is saved in the change history." : "{$code} had no changes.");
    }

    public function deleteAdjustment(Request $request, Adjustments $adjustments, int $adjustment): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why it is deleted. It is kept in the change history.']);
        $codes = $adjustments->delete($adjustment, $request->user('staff'), trim($v['reason']));

        return back()->with('status', $codes
            ? implode(' and ', $codes).' deleted. A copy is kept in the change history.'
            : 'That entry was already deleted.');
    }

    /** Financials → Change history: every create / edit / cancel / delete of an adjustment, with snapshots. */
    public function history(Request $request): View
    {
        $v = $request->validate(['q' => ['nullable', 'string', 'max:30'], 'action' => ['nullable', 'in:created,edited,cancelled,deleted'], 'subject' => ['nullable', 'in:adjustment,sale,parcel,seller']]);
        $rows = DB::table('pos_fin_audit')->orderByDesc('id')
            ->when($v['q'] ?? null, fn ($q, $code) => $q->where('adjustment_code', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $code).'%'))
            ->when($v['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
            ->when($v['subject'] ?? null, fn ($q, $sub) => $q->where('subject', $sub))
            ->paginate(40)->withQueryString();
        $rows->getCollection()->transform(function ($r) {
            $r->before = $r->before ? json_decode($r->before, true) : null;
            $r->after = $r->after ? json_decode($r->after, true) : null;
            $r->changes = match ($r->subject ?? 'adjustment') {
                'sale' => self::saleSummary($r->before),
                'parcel' => self::parcelSummary($r->before),
                'seller' => self::sellerSummary($r->before),
                default => self::diff($r->before, $r->after),
            };

            return $r;
        });

        return view('admin.finance.history', ['rows' => $rows, 'filters' => $v, 'canAdjust' => auth('staff')->user()->hasPermission('settings.manage')]);
    }

    /** What a deleted parcel was. */
    public static function parcelSummary(?array $snap): array
    {
        if (! $snap || empty($snap['parcel'])) {
            return [];
        }
        $p = $snap['parcel'];
        $lines = collect($snap['lines'] ?? []);

        return [
            'Seller' => [($snap['seller']['name'] ?? '') ?: '—', null],
            'Sent on' => [substr((string) ($p['sent_on'] ?? ''), 0, 10), null],
            'Status' => [\App\Models\Pos\Parcel::STATUSES[$p['status'] ?? ''] ?? ($p['status'] ?? '—'), null],
            'Courier' => [trim(($p['courier'] ?? '').' '.($p['tracking_no'] ?? '')) ?: '—', null],
            'Pieces' => [$lines->sum('quantity').' sent · '.$lines->sum('returned').' returned', null],
            'Items' => [$lines->map(fn ($l) => $l['quantity'].' × '.$l['name'].(trim(($l['size'] ?? '').' '.($l['color'] ?? '')) !== '' ? ' ('.trim($l['size'].' '.$l['color']).')' : ''))->implode('; ') ?: '—', null],
            'Back in stock' => [(string) ($snap['restocked'] ?? 0).' pieces', null],
        ];
    }

    /** What a deleted seller was. */
    public static function sellerSummary(?array $snap): array
    {
        if (! $snap || empty($snap['seller'])) {
            return [];
        }
        $s = $snap['seller'];

        return array_filter([
            'Name' => [$s['name'] ?? '—', null],
            'Contact' => [trim(($s['contact_person'] ?? '').' '.($s['phone'] ?? '').' '.($s['email'] ?? '')) ?: '—', null],
            'Sells on' => [($s['platform'] ?? '') ?: '—', null],
            'Address' => [($s['address'] ?? '') ?: '—', null],
            'Parcels deleted' => [implode(', ', $snap['parcels_deleted'] ?? []) ?: 'None', null],
            'Back in stock' => [(string) ($snap['restocked'] ?? 0).' pieces', null],
        ]);
    }

    /** What a deleted order was: Field => [value, null], in the same shape as diff(). */
    public static function saleSummary(?array $snap): array
    {
        if (! $snap || empty($snap['sale'])) {
            return [];
        }
        $s = $snap['sale'];
        $m = fn ($v) => config('pos.currency_symbol').Money::format(Money::toCents((string) $v));
        $items = collect($snap['lines'] ?? [])->map(fn ($l) => $l['quantity'].' × '.$l['name'].(trim(($l['size'] ?? '').' '.($l['color'] ?? '')) !== '' ? ' ('.trim($l['size'].' '.$l['color']).')' : '').' @ '.$m($l['unit_price']))->implode('; ');

        return array_filter([
            'Total' => [$m($s['total']), null],
            'Sold on' => [substr((string) $s['sale_date'], 0, 16), null],
            'Cancelled on' => [substr((string) ($s['refund_date'] ?? ''), 0, 16) ?: '—', null],
            'Payment' => [($s['payment_method'] ?? '') ?: '—', null],
            'Channel' => [CheckoutOptions::label($s['channel'] ?? ''), null],
            'Cashier' => [($s['cashier'] ?? '') ?: '—', null],
            'Items' => [$items ?: '—', null],
            'Cancel reason' => [($snap['cancellation']['reason'] ?? '') ?: '—', null],
        ]);
    }

    /** Field => [before, after] for the fields people care about, formatted for reading. */
    public static function diff(?array $before, ?array $after): array
    {
        $labels = ['amount_cents' => 'Amount', 'entry_date' => 'Date', 'category' => 'Category', 'tender' => 'Tender', 'channel' => 'Channel', 'description' => 'Description', 'cancelled_at' => 'Cancelled'];
        $fmt = function ($k, $val) {
            if ($val === null || $val === '') {
                return '—';
            }
            if ($k === 'amount_cents') {
                return ((int) $val < 0 ? '−' : '').config('pos.currency_symbol').Money::format(abs((int) $val));
            }
            if ($k === 'entry_date') {
                return substr((string) $val, 0, 10);
            }

            return (string) $val;
        };
        $out = [];
        foreach ($labels as $k => $label) {
            $b = $before[$k] ?? null;
            $a = $after[$k] ?? null;
            if ($before === null || $after === null) {
                $val = $after === null ? $b : $a;
                if ($val !== null && $val !== '') {
                    $out[$label] = [$after === null ? $fmt($k, $b) : null, $after === null ? null : $fmt($k, $a)];
                }
            } elseif ((string) $b !== (string) $a && ! ($k === 'entry_date' && substr((string) $b, 0, 10) === substr((string) $a, 0, 10))) {
                $out[$label] = [$fmt($k, $b), $fmt($k, $a)];
            }
        }

        return $out;
    }

    public function cancelSale(Request $request, Cancellations $cancellations, string $code): RedirectResponse
    {
        $number = Sale::numberFromCode($code);
        abort_if($number === null, 404);
        $sale = Sale::with('lines')->findOrFail($number);
        $v = $request->validate(['reason' => ['required', 'string', 'max:500'], 'client_ref' => ['required', 'string', 'max:64']],
            ['reason.required' => 'Say why the order is cancelled. It is kept on the ledger.']);
        [$sale, $created] = $cancellations->cancel($sale, trim($v['reason']), $request->user('staff'), $v['client_ref']);

        return back()->with('status', $created
            ? "Order {$sale->code} cancelled. Its items are back in stock and a cancellation entry of ".config('pos.currency_symbol').Money::format(Money::toCents($sale->total)).' was added to the ledger.'
            : "Order {$sale->code} was already cancelled. Nothing changed.");
    }

    private function common(Filters $f): array
    {
        return [
            'f' => $f,
            'periodLabel' => $f->range->label,
            'startDay' => $this->settings->periodStartDay(),
            'tenders' => collect($this->checkout->acceptedTenders())->merge(DB::table('sales')->where('payment_method', '!=', '')->distinct()->pluck('payment_method'))->unique()->values(),
            'channels' => collect($this->checkout->channels())->merge(DB::table('sales')->where('channel', '!=', '')->distinct()->pluck('channel'))->prepend('In store')->unique()->values(),
            'canAdjust' => auth('staff')->user()->hasPermission('settings.manage'),
        ];
    }
}
