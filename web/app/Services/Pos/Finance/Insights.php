<?php

namespace App\Services\Pos\Finance;

use App\Support\Look;
use Illuminate\Support\Collection;

/**
 * Plain-language findings from the financial numbers. Each insight is [tone, headline, detail], tone being
 * good | bad | neutral. Only facts that the numbers support are stated; nothing is forecast.
 */
class Insights
{
    /** Current range compared with the previous one (Performance tab). */
    public function compare(array $now, array $before): array
    {
        $out = [];
        $m = fn ($c) => Look::money($c / 100);

        if ($before['net'] != 0 || $now['net'] != 0) {
            $d = self::change($now['net'], $before['net']);
            $out[] = [$now['net'] >= $before['net'] ? 'good' : 'bad', 'Net result '.($d === null ? 'is new this time' : ($d >= 0 ? 'up ' : 'down ').self::pct(abs($d))),
                $m($now['net']).' against '.$m($before['net']).' in '.$before['range']->label.'.'];
        }
        if ($now['receipts'] || $before['receipts']) {
            $d = self::change($now['net_sales'], $before['net_sales']);
            $out[] = [$now['net_sales'] >= $before['net_sales'] ? 'good' : 'bad', 'Net sales '.($d === null ? 'started this period' : ($d >= 0 ? 'grew ' : 'fell ').self::pct(abs($d))),
                $now['receipts'].' receipts against '.$before['receipts'].'.'.($now['aov'] !== null && $before['aov'] !== null ? ' Average order '.$m($now['aov']).' (was '.$m($before['aov']).').' : '')];
        }
        if ($now['expenses'] || $before['expenses']) {
            $d = self::change($now['expenses'], $before['expenses']);
            $out[] = [$now['expenses'] <= $before['expenses'] ? 'good' : 'bad', 'Expenses '.($d === null ? 'recorded for the first time' : ($d >= 0 ? 'rose ' : 'dropped ').self::pct(abs($d))),
                $m($now['expenses']).' against '.$m($before['expenses']).($now['expense_ratio'] !== null ? ', '.self::pct($now['expense_ratio']).' of income.' : '.')];
        }
        if ($now['cancel_rate'] !== null && $now['cancel_count'] > 0) {
            $worse = $before['cancel_rate'] !== null && $now['cancel_rate'] > $before['cancel_rate'];
            $out[] = [$worse ? 'bad' : 'neutral', self::pct($now['cancel_rate']).' of receipts were cancelled', $m($now['cancelled']).' given back on '.$now['cancel_count'].' '.($now['cancel_count'] === 1 ? 'order' : 'orders').'.'];
        }
        $out = array_merge($out, $this->movers($now['channels'], $before['channels'], 'channel'), $this->movers($now['tenders'], $before['tenders'], 'payment tender'));
        if ($best = collect($now['daily'])->sortByDesc('sales')->first(fn ($d) => $d['sales'] > 0)) {
            $out[] = ['neutral', 'Best day: '.$best['long'], $m($best['sales']).' in sales.'];
        }

        return $out;
    }

    /** Over many periods (Financial recap report). */
    public function recap(Collection $periods): array
    {
        $out = [];
        $m = fn ($c) => Look::money($c / 100);
        $active = $periods->filter(fn ($p) => $p['receipts'] || $p['expenses'] || $p['other_income']);
        if ($active->isEmpty()) {
            return [['neutral', 'No financial activity yet', 'Sales and adjustments will be summarised here period by period.']];
        }
        $best = $active->sortByDesc('net')->first();
        $worst = $active->sortBy('net')->first();
        $out[] = ['good', 'Best period: '.$best['range']->label, 'Net result '.$m($best['net']).' on '.$m($best['net_sales']).' net sales.'];
        if ($worst !== $best) {
            $out[] = [$worst['net'] < 0 ? 'bad' : 'neutral', 'Weakest period: '.$worst['range']->label, 'Net result '.$m($worst['net']).'.'];
        }
        $losses = $active->filter(fn ($p) => $p['net'] < 0)->count();
        if ($losses) {
            $out[] = ['bad', $losses.' '.($losses === 1 ? 'period' : 'periods').' ended below zero', 'Expenses and cancellations were larger than income.'];
        }
        $out[] = ['neutral', 'Average per period: '.$m(intdiv((int) $active->sum('net'), $active->count())), 'Net result over '.$active->count().' active '.($active->count() === 1 ? 'period' : 'periods').'.'];
        if ($periods->count() >= 6) {
            $recent = (int) $periods->slice(-3)->sum('net_sales');
            $prior = (int) $periods->slice(-6, 3)->sum('net_sales');
            $d = self::change($recent, $prior);
            if ($d !== null) {
                $out[] = [$d >= 0 ? 'good' : 'bad', 'Sales trend '.($d >= 0 ? 'up ' : 'down ').self::pct(abs($d)), 'Last 3 periods '.$m($recent).' against the 3 before ('.$m($prior).').'];
            }
        }
        $income = (int) $periods->sum(fn ($p) => $p['net_sales'] + $p['other_income']);
        $expenses = (int) $periods->sum('expenses');
        if ($income > 0 && $expenses > 0) {
            $out[] = ['neutral', 'Expenses take '.self::pct($expenses / $income * 100).' of income', $m($expenses).' spent against '.$m($income).' earned.'];
        }
        $channels = $periods->flatMap(fn ($p) => $p['channels'])->groupBy('key')->map(fn ($g) => (int) $g->sum('net'))->sortDesc();
        if ($channels->count() > 1 && $channels->sum() > 0) {
            $out[] = ['neutral', $channels->keys()->first().' brings in the most', self::pct($channels->first() / max(1, $channels->sum()) * 100).' of channel sales.'];
        }
        $tenders = $periods->flatMap(fn ($p) => $p['tenders'])->groupBy('key')->map(fn ($g) => (int) $g->sum('in'))->sortDesc();
        if ($tenders->count() > 1) {
            $out[] = ['neutral', 'Most used tender: '.$tenders->keys()->first(), self::pct($tenders->first() / max(1, $tenders->sum()) * 100).' of money received.'];
        }

        return $out;
    }

    /** Biggest gain and biggest drop between two groupings (by net). */
    private function movers(Collection $now, Collection $before, string $what): array
    {
        $prev = $before->keyBy('key');
        $moves = $now->keyBy('key')->map(fn ($r, $k) => (object) ['key' => $k, 'diff' => $r->net - ($prev[$k]->net ?? 0), 'now' => $r->net, 'before' => $prev[$k]->net ?? 0]);
        foreach ($prev as $k => $r) {
            if (! $moves->has($k)) {
                $moves[$k] = (object) ['key' => $k, 'diff' => -$r->net, 'now' => 0, 'before' => $r->net];
            }
        }
        $out = [];
        $up = $moves->sortByDesc('diff')->first();
        if ($up && $up->diff > 0 && $moves->count() > 1) {
            $out[] = ['good', $up->key.' gained the most ('.$what.')', Look::money($up->now / 100).', up '.Look::money($up->diff / 100).'.'];
        }
        $down = $moves->sortBy('diff')->first();
        if ($down && $down->diff < 0 && $moves->count() > 1) {
            $out[] = ['bad', $down->key.' dropped the most ('.$what.')', Look::money($down->now / 100).', down '.Look::money(-$down->diff / 100).'.'];
        }

        return $out;
    }

    /** % change, null when there is nothing to compare with. */
    public static function change(int|float $now, int|float $before): ?float
    {
        if ($before == 0) {
            return null;
        }

        return ($now - $before) / abs($before) * 100;
    }

    public static function pct(?float $v): string
    {
        if ($v === null) {
            return '—';
        }

        return (abs($v - round($v)) < 0.05 ? (string) (int) round($v) : number_format($v, 1)).'%';
    }
}
