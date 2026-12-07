<?php

namespace App\Services\Pos\Finance;

use App\Models\Pos\Staff;
use App\Services\Pos\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Income and expense adjustments entered by hand. Never updated in place and never deleted:
 * cancelling one adds a reversal with the opposite amount. Both actions are idempotent.
 */
class Adjustments
{
    /**
     * @param  'income'|'expense'  $side
     * @param  array{entry_date:string, amount:string, category?:?string, tender?:?string, channel?:?string, description?:?string}  $v
     * @return array{0:object, 1:bool} the adjustment and whether it was created now (false = an earlier identical request)
     */
    public function create(string $side, array $v, Staff $staff, string $clientRef): array
    {
        if ($existing = DB::table('pos_fin_adjustments')->where('client_ref', $clientRef)->first()) {
            return [$existing, false];
        }
        $cents = Money::toCents($v['amount']);
        if ($cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }

        try {
            $id = DB::transaction(function () use ($side, $v, $staff, $clientRef, $cents) {
                $id = DB::table('pos_fin_adjustments')->insertGetId([
                    'side' => $side, 'is_reversal' => false, 'amount_cents' => $side === 'income' ? $cents : -$cents,
                    'entry_date' => $v['entry_date'],
                    'category' => mb_substr(trim((string) ($v['category'] ?? '')), 0, 60),
                    'tender' => mb_substr(trim((string) ($v['tender'] ?? '')), 0, 20),
                    'channel' => $side === 'income' ? mb_substr(trim((string) ($v['channel'] ?? '')), 0, 40) : '',
                    'description' => mb_substr(trim((string) ($v['description'] ?? '')), 0, 500),
                    'client_ref' => $clientRef, 'staff_id' => $staff->id, 'staff_name' => $staff->cashierName(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('pos_fin_adjustments')->where('id', $id)->update(['code' => self::code($id)]);

                return $id;
            });
        } catch (QueryException $e) {
            // Two identical requests at the same moment: the unique client_ref lets only one in.
            if ($existing = DB::table('pos_fin_adjustments')->where('client_ref', $clientRef)->first()) {
                return [$existing, false];
            }
            throw $e;
        }

        return [DB::table('pos_fin_adjustments')->find($id), true];
    }

    /**
     * Cancels an adjustment by adding its reversal (dated today). Asking again returns the same reversal.
     *
     * @return array{0:object, 1:bool} the reversal and whether it was created now
     */
    public function cancel(int $id, string $reason, Staff $staff, string $clientRef): array
    {
        $original = DB::table('pos_fin_adjustments')->find($id);
        if (! $original) {
            abort(404);
        }
        if ($original->is_reversal) {
            throw ValidationException::withMessages(['cancel' => 'A cancellation cannot be cancelled. Add a new adjustment instead.']);
        }
        if ($existing = DB::table('pos_fin_adjustments')->where('reverses_id', $id)->first()) {
            return [$existing, false];
        }

        try {
            $rid = DB::transaction(function () use ($original, $reason, $staff, $clientRef) {
                $rid = DB::table('pos_fin_adjustments')->insertGetId([
                    'side' => $original->side, 'is_reversal' => true, 'amount_cents' => -(int) $original->amount_cents,
                    'entry_date' => now()->toDateString(), 'category' => $original->category, 'tender' => $original->tender,
                    'channel' => $original->channel, 'description' => 'Cancelled '.$original->code.($reason !== '' ? ' · '.$reason : ''),
                    'reverses_id' => $original->id, 'client_ref' => $clientRef,
                    'staff_id' => $staff->id, 'staff_name' => $staff->cashierName(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('pos_fin_adjustments')->where('id', $rid)->update(['code' => self::code($rid)]);
                DB::table('pos_fin_adjustments')->where('id', $original->id)->update(['cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500), 'updated_at' => now()]);

                return $rid;
            });
        } catch (QueryException $e) {
            if ($existing = DB::table('pos_fin_adjustments')->where('reverses_id', $id)->first()) {
                return [$existing, false];
            }
            throw $e;
        }

        return [DB::table('pos_fin_adjustments')->find($rid), true];
    }

    public static function code(int $id): string
    {
        return 'ADJ-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }
}
