<?php

namespace App\Services\Pos\Finance;

use App\Services\Pos\CheckoutOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Finance settings kept in the shared `settings` table (Laravel-only keys, the registers ignore them):
 *  - Finance.periodStartDay: the day of the month an accounting period starts (1–28, default 1).
 *  - Checkout.tenderDetails: per payment tender, its QR code image, account name/number and instructions,
 *    shown at the web POS when that tender is chosen.
 */
class FinanceSettings
{
    public const PERIOD_KEY = 'Finance.periodStartDay';

    public const TENDER_KEY = 'Checkout.tenderDetails';

    public const QR_DIR = 'tender-qr';

    public function __construct(private CheckoutOptions $checkout) {}

    public function periodStartDay(): int
    {
        $v = (int) DB::table('settings')->where('name', self::PERIOD_KEY)->value('value');

        return $v >= 1 && $v <= 28 ? $v : 1;
    }

    public function setPeriodStartDay(int $day): void
    {
        DB::table('settings')->updateOrInsert(['name' => self::PERIOD_KEY], ['value' => (string) max(1, min(28, $day))]);
    }

    /** The accounting period that contains the date. */
    public function periodFor(Carbon $date): Range
    {
        $d = $this->periodStartDay();
        $start = $date->day >= $d ? $date->copy()->day($d) : $date->copy()->startOfMonth()->subMonthNoOverflow()->day($d);
        $end = $start->copy()->addMonthNoOverflow()->subDay();

        return new Range($start, $end);
    }

    /** The current period and the n−1 before it, oldest first. */
    public function lastPeriods(int $n, ?Carbon $today = null): array
    {
        $p = $this->periodFor($today ?? now());
        $out = [$p];
        for ($i = 1; $i < $n; $i++) {
            $p = $this->periodFor($p->from->copy()->subDay());
            array_unshift($out, $p);
        }

        return $out;
    }

    /** @return array<string, array{qr:?string, account_name:string, account_number:string, instructions:string}> keyed by tender name */
    public function tenderDetails(): array
    {
        $raw = json_decode((string) DB::table('settings')->where('name', self::TENDER_KEY)->value('value'), true);
        $raw = is_array($raw) ? $raw : [];
        $out = [];
        foreach ($this->checkout->tenders() as $t) {
            $d = $raw[$t] ?? [];
            $out[$t] = [
                'qr' => isset($d['qr']) && is_string($d['qr']) && $d['qr'] !== '' ? $d['qr'] : null,
                'account_name' => (string) ($d['account_name'] ?? ''),
                'account_number' => (string) ($d['account_number'] ?? ''),
                'instructions' => (string) ($d['instructions'] ?? ''),
            ];
        }

        return $out;
    }

    public function saveTenderDetails(array $details): void
    {
        DB::table('settings')->updateOrInsert(['name' => self::TENDER_KEY], ['value' => json_encode($details, JSON_THROW_ON_ERROR)]);
    }
}
