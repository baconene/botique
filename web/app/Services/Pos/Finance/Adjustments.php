<?php

namespace App\Services\Pos\Finance;

use App\Models\Pos\Staff;
use App\Services\Pos\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Income and expense adjustments entered by hand.
 *
 *  - create / cancel: idempotent (client_ref; one reversal per original).
 *  - edit: changes the row in place. Only an active adjustment (not cancelled, not a reversal) can be edited.
 *  - delete: removes the row; an adjustment and its reversal are always deleted together, so the ledger stays balanced.
 *
 * Every one of these writes a snapshot to pos_fin_audit (before / after as JSON, who, when, why), so nothing is
 * lost: an edited or deleted entry can always be looked up in Financials → Change history.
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
                $this->audit($id, 'created', null, DB::table('pos_fin_adjustments')->find($id), '', $staff);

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
                $this->audit($original->id, 'cancelled', $original, DB::table('pos_fin_adjustments')->find($original->id), $reason, $staff);
                $this->audit($rid, 'created', null, DB::table('pos_fin_adjustments')->find($rid), 'Reversal of '.$original->code, $staff);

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

    /**
     * Edits an active adjustment in place and keeps a snapshot of what it was.
     *
     * @return bool false when nothing changed (submitting the same form twice changes nothing)
     */
    public function update(int $id, array $v, Staff $staff, string $reason): bool
    {
        return DB::transaction(function () use ($id, $v, $staff, $reason) {
            $before = DB::table('pos_fin_adjustments')->where('id', $id)->lockForUpdate()->first();
            if (! $before) {
                abort(404);
            }
            if ($before->is_reversal || $before->cancelled_at !== null) {
                throw ValidationException::withMessages(['amount' => $before->code.' is cancelled, so it can no longer be edited. Delete it, or add a new adjustment.']);
            }
            $cents = Money::toCents($v['amount']);
            if ($cents <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
            }
            $changes = [
                'amount_cents' => $before->side === 'income' ? $cents : -$cents,
                'entry_date' => $v['entry_date'],
                'category' => mb_substr(trim((string) ($v['category'] ?? '')), 0, 60),
                'tender' => mb_substr(trim((string) ($v['tender'] ?? '')), 0, 20),
                'channel' => $before->side === 'income' ? mb_substr(trim((string) ($v['channel'] ?? '')), 0, 40) : '',
                'description' => mb_substr(trim((string) ($v['description'] ?? '')), 0, 500),
            ];
            $same = (int) $before->amount_cents === $changes['amount_cents'] && substr((string) $before->entry_date, 0, 10) === $changes['entry_date']
                && $before->category === $changes['category'] && $before->tender === $changes['tender']
                && $before->channel === $changes['channel'] && $before->description === $changes['description'];
            if ($same) {
                return false;
            }
            DB::table('pos_fin_adjustments')->where('id', $id)->update($changes + ['edited_at' => now(), 'updated_at' => now()]);
            $this->audit($id, 'edited', $before, DB::table('pos_fin_adjustments')->find($id), $reason, $staff);

            return true;
        });
    }

    /**
     * Deletes an adjustment together with its reversal (or original), after saving a snapshot of each.
     *
     * @return list<string> codes deleted; empty when they were already gone (a repeated request changes nothing)
     */
    public function delete(int $id, Staff $staff, string $reason): array
    {
        return DB::transaction(function () use ($id, $staff, $reason) {
            $row = DB::table('pos_fin_adjustments')->where('id', $id)->lockForUpdate()->first();
            if (! $row) {
                return [];
            }
            $original = $row->reverses_id ? DB::table('pos_fin_adjustments')->find($row->reverses_id) : $row;
            $reversal = $original ? DB::table('pos_fin_adjustments')->where('reverses_id', $original->id)->first() : null;
            $deleted = [];
            foreach (array_filter([$reversal, $original]) as $r) {   // reversal first: it points at the original
                $this->audit($r->id, 'deleted', $r, null, $reason, $staff);
                DB::table('pos_fin_adjustments')->where('id', $r->id)->delete();
                $deleted[] = $r->code;
            }

            return array_reverse($deleted);
        });
    }

    /** Writes one change-history row with full before / after snapshots. */
    private function audit(int $id, string $action, ?object $before, ?object $after, string $reason, Staff $staff): void
    {
        DB::table('pos_fin_audit')->insert([
            'adjustment_id' => $id, 'adjustment_code' => (string) ($after->code ?? $before->code ?? self::code($id)), 'action' => $action,
            'before' => $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : null,
            'after' => $after ? json_encode($after, JSON_UNESCAPED_UNICODE) : null,
            'reason' => mb_substr($reason, 0, 500), 'staff_id' => $staff->id, 'staff_name' => $staff->cashierName(), 'created_at' => now(),
        ]);
    }

    public static function code(int $id): string
    {
        return 'ADJ-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }
}
