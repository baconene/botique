<?php

namespace App\Services\Pos\Finance;

use Illuminate\Support\Carbon;

/** A date range (whole days, inclusive) with a label, used by every financial view. */
final class Range
{
    public function __construct(public Carbon $from, public Carbon $to, public string $label = '')
    {
        $this->from = $from->copy()->startOfDay();
        $this->to = $to->copy()->endOfDay();
        if ($this->label === '') {
            $this->label = self::describe($this->from, $this->to);
        }
    }

    public function days(): int
    {
        return (int) $this->from->copy()->startOfDay()->diffInDays($this->to->copy()->startOfDay()) + 1;
    }

    /** The range of the same length that ends the day before this one starts. */
    public function previous(string $label = ''): self
    {
        $to = $this->from->copy()->subDay();

        return new self($to->copy()->subDays($this->days() - 1), $to, $label);
    }

    public function contains(Carbon $at): bool
    {
        return $at->betweenIncluded($this->from, $this->to);
    }

    public static function describe(Carbon $from, Carbon $to): string
    {
        if ($from->day === 1 && $to->copy()->addDay()->day === 1 && $from->isSameMonth($to)) {
            return $from->format('F Y');
        }
        if ($from->year === $to->year) {
            return $from->format('M j').' – '.$to->format('M j, Y');
        }

        return $from->format('M j, Y').' – '.$to->format('M j, Y');
    }
}
