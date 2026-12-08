<?php

namespace App\Services\Pos\Finance;

use App\Models\Pos\Sale;
use App\Models\Pos\Staff;
use App\Services\Pos\Money;
use App\Services\Pos\SaleService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * "Cancel order" from the back office. The sale is never deleted: it is marked refunded (its items go back
 * into stock through SaleService::refund) and a pos_sale_cancellations row records who cancelled it and why.
 * The ledger then shows the original sale and a separate cancellation entry with the opposite amount.
 *
 * Idempotent: the same client_ref, or a second request for a sale that is already cancelled, changes nothing.
 *
 * A cancelled order can then be deleted (deleteCancelled): the receipt, its lines, the cancellation note and the retry
 * key are removed after a full snapshot is written to pos_fin_audit (subject "sale"). Its stock was already put back by
 * the cancellation, and the stock_movements history is kept. Only cancelled orders can be deleted, so a deletion
 * never changes the money: the sale and its cancellation cancel each other out.
 */
class Cancellations
{
    public function __construct(private SaleService $sales) {}

    /** @return array{0:Sale, 1:bool} the sale and whether it was cancelled now */
    public function cancel(Sale $sale, string $reason, Staff $staff, string $clientRef): array
    {
        if (DB::table('pos_sale_cancellations')->where('client_ref', $clientRef)->orWhere('sale_number', $sale->number)->exists()
            || $sale->fresh()->refunded) {
            return [$sale->fresh('lines'), false];
        }

        try {
            DB::transaction(function () use ($sale, $reason, $staff, $clientRef) {
                DB::table('pos_sale_cancellations')->insert([
                    'sale_number' => $sale->number, 'amount_cents' => Money::toCents($sale->total), 'reason' => mb_substr($reason, 0, 500),
                    'client_ref' => $clientRef, 'staff_id' => $staff->id, 'staff_name' => $staff->cashierName(), 'created_at' => now(),
                ]);
                $this->sales->refund($staff, $sale->load('lines'));
            });
        } catch (QueryException $e) {
            return [$sale->fresh('lines'), false];   // another request cancelled it at the same moment
        } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
            return [$sale->fresh('lines'), false];   // refunded meanwhile (e.g. at a register)
        }

        return [$sale->fresh('lines'), true];
    }

    /** @return bool false when the order was already deleted (a repeated request changes nothing) */
    public function deleteCancelled(int $number, string $reason, Staff $staff): bool
    {
        return DB::transaction(function () use ($number, $reason, $staff) {
            $sale = DB::table('sales')->where('number', $number)->lockForUpdate()->first();
            if (! $sale) {
                return false;
            }
            if (! $sale->refunded) {
                throw \Illuminate\Validation\ValidationException::withMessages(['reason' => 'Only cancelled orders can be deleted. Cancel the order first.']);
            }
            $snapshot = [
                'sale' => (array) $sale,
                'lines' => DB::table('sale_lines')->where('sale_number', $number)->orderBy('line_no')->get()->map(fn ($l) => (array) $l)->all(),
                'cancellation' => ($c = DB::table('pos_sale_cancellations')->where('sale_number', $number)->first()) ? (array) $c : null,
                'discount' => ($dd = DB::table('pos_sale_discounts')->where('sale_number', $number)->first()) ? (array) $dd : null,
                'line_discounts' => DB::table('pos_sale_line_discounts')->where('sale_number', $number)->orderBy('line_no')->get()->map(fn ($x) => (array) $x)->all(),
            ];
            DB::table('pos_fin_audit')->insert([
                'subject' => 'sale', 'adjustment_id' => $number, 'adjustment_code' => Ledger::saleCode($number), 'action' => 'deleted',
                'before' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'after' => null, 'reason' => mb_substr($reason, 0, 500),
                'staff_id' => $staff->id, 'staff_name' => $staff->cashierName(), 'created_at' => now(),
            ]);
            DB::table('sale_lines')->where('sale_number', $number)->delete();
            DB::table('pos_sale_cancellations')->where('sale_number', $number)->delete();
            DB::table('pos_sale_discounts')->where('sale_number', $number)->delete();
            DB::table('pos_sale_line_discounts')->where('sale_number', $number)->delete();
            DB::table('pos_sale_requests')->where('sale_number', $number)->delete();
            DB::table('sales')->where('number', $number)->delete();

            return true;
        });
    }
}
