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
}
