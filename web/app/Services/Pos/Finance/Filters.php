<?php

namespace App\Services\Pos\Finance;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The financial filter shared by Summary, Ledger and Performance. Ranges follow the accounting period
 * (cut-off) from Settings; "previous" is what Performance compares against:
 *
 *  current   this period                  vs the same days of the period before (period to date)
 *  previous  the period before this one   vs the one before that
 *  last3     the last 3 periods           vs the 3 before them
 *  ytd       Jan 1 to today               vs the same days last year
 *  custom    from – to                    vs the same number of days just before
 */
final class Filters
{
    public const PERIODS = ['current' => 'This period', 'previous' => 'Last period', 'last3' => 'Last 3 periods', 'ytd' => 'Year to date', 'custom' => 'Custom dates'];

    public function __construct(
        public string $period,
        public Range $range,
        public Range $previous,
        public ?string $tender,
        public ?string $channel,
    ) {}

    public static function fromRequest(Request $request, FinanceSettings $settings): self
    {
        $v = $request->validate([
            'period' => ['nullable', 'in:'.implode(',', array_keys(self::PERIODS))],
            'from' => ['nullable', 'date', 'required_if:period,custom'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'required_if:period,custom'],
            'tender' => ['nullable', 'string', 'max:20'],
            'channel' => ['nullable', 'string', 'max:40'],
        ]);
        $period = $v['period'] ?? 'current';
        $now = now();
        $cur = $settings->periodFor($now);

        switch ($period) {
            case 'previous':
                $range = $settings->periodFor($cur->from->copy()->subDay());
                $prev = $settings->periodFor($range->from->copy()->subDay());
                break;
            case 'last3':
                $first = $settings->lastPeriods(3)[0];
                $range = new Range($first->from, $cur->to);
                $before = $settings->periodFor($first->from->copy()->subDay());
                $prevFirst = $settings->periodFor($settings->periodFor($before->from->copy()->subDay())->from->copy()->subDay());
                $prev = new Range($prevFirst->from, $before->to);
                break;
            case 'ytd':
                $range = new Range($now->copy()->startOfYear(), $now->copy(), 'Year to date');
                $prev = new Range($now->copy()->subYearNoOverflow()->startOfYear(), $now->copy()->subYearNoOverflow(), 'Same days last year');
                break;
            case 'custom':
                $range = new Range(Carbon::parse($v['from']), Carbon::parse($v['to']));
                if ($range->days() > 731) {
                    $range = new Range($range->to->copy()->subDays(730), $range->to);
                }
                $prev = $range->previous();
                break;
            default:
                $period = 'current';
                $range = $cur;
                // The period is still running: compare with the same number of days of the previous period.
                $last = $settings->periodFor($cur->from->copy()->subDay());
                $elapsed = (int) $cur->from->copy()->startOfDay()->diffInDays($now->copy()->startOfDay());
                $end = $last->from->copy()->addDays($elapsed);
                $prev = new Range($last->from, $end->gt($last->to) ? $last->to : $end);
        }

        return new self($period, $range, $prev, ($v['tender'] ?? '') ?: null, ($v['channel'] ?? '') ?: null);
    }

    /** @return array{tender?:string, channel?:string} */
    public function scope(): array
    {
        return array_filter(['tender' => $this->tender, 'channel' => $this->channel]);
    }

    /** Query string to keep the filter when moving between tabs. */
    public function query(): array
    {
        return array_filter([
            'period' => $this->period === 'current' ? null : $this->period,
            'from' => $this->period === 'custom' ? $this->range->from->toDateString() : null,
            'to' => $this->period === 'custom' ? $this->range->to->toDateString() : null,
            'tender' => $this->tender, 'channel' => $this->channel,
        ]);
    }

    public function count(): int
    {
        return ($this->period !== 'current' ? 1 : 0) + ($this->tender ? 1 : 0) + ($this->channel ? 1 : 0);
    }
}
