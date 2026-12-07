<?php

namespace App\Services\Pos;

use App\Models\Pos\Parcel;
use App\Models\Pos\ParcelLine;
use App\Models\Pos\Product;
use App\Models\Pos\Seller;
use App\Models\Pos\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Parcel tracking rules. Every stock change goes through Inventory::change, so it is logged in
 * stock_movements with the parcel code as reference and the item's history shows where it went:
 *
 *  - send     → −quantity, reason "parcel"            (pieces leave the shop)
 *  - return   → +returned, reason "parcel return"      (seller sends pieces back)
 *  - cancel   → +what the seller still had, reason "parcel cancelled"
 *  - delete   → +what the seller still had, reason "parcel deleted", then the parcel and its lines are removed
 *               after a full snapshot is saved to pos_fin_audit (subject "parcel"). Deleting a seller deletes
 *               their parcels the same way and snapshots the seller (subject "seller").
 */
class ParcelService
{
    public const TERMINAL = 'web';

    public function __construct(private Inventory $inventory) {}

    /**
     * @param  array{seller_id:int, sent_on:string, courier?:?string, tracking_no?:?string, note?:?string}  $v
     * @param  array<string,int>  $quantities  product id => pieces to send (0 / missing = not sent)
     */
    public function send(array $v, array $quantities, Staff $staff): Parcel
    {
        $quantities = array_filter(array_map('intval', $quantities), fn ($q) => $q > 0);
        if (! $quantities) {
            throw ValidationException::withMessages(['items' => 'Add at least one item to the parcel.']);
        }

        return DB::transaction(function () use ($v, $quantities, $staff) {
            $products = Product::whereIn('id', array_keys($quantities))->lockForUpdate()->get()->keyBy('id');
            $short = [];
            foreach ($quantities as $id => $qty) {
                $p = $products->get($id);
                if (! $p) {
                    throw ValidationException::withMessages(['items' => 'One of the items no longer exists. Reload the page and try again.']);
                }
                if ($qty > $p->quantity) {
                    $short[] = trim($p->name.' '.$p->size.' '.$p->color).' (only '.max(0, $p->quantity).' on hand)';
                }
            }
            if ($short) {
                throw ValidationException::withMessages(['items' => 'Not enough stock: '.implode('; ', $short).'.']);
            }

            $parcel = Parcel::create([
                'seller_id' => $v['seller_id'],
                'sent_on' => $v['sent_on'],
                'courier' => trim((string) ($v['courier'] ?? '')),
                'tracking_no' => trim((string) ($v['tracking_no'] ?? '')),
                'note' => trim((string) ($v['note'] ?? '')),
                'status' => 'in_transit',
                'staff_id' => $staff->id,
                'staff_name' => $staff->cashierName(),
            ]);
            $parcel->code = Parcel::codeFor($parcel->id);
            $parcel->save();

            foreach ($quantities as $id => $qty) {
                $p = $products[$id];
                $parcel->lines()->create([
                    'product_id' => $p->id, 'barcode' => $p->barcode, 'name' => $p->name, 'category' => $p->category,
                    'size' => $p->size, 'color' => $p->color, 'quantity' => $qty, 'returned' => 0,
                ]);
                $this->inventory->change($p->id, -$qty, 'parcel', $parcel->code, self::TERMINAL);
            }

            return $parcel->load('lines', 'seller');
        });
    }

    public function update(Parcel $parcel, array $v): Parcel
    {
        $parcel->fill([
            'courier' => trim((string) ($v['courier'] ?? '')),
            'tracking_no' => trim((string) ($v['tracking_no'] ?? '')),
            'note' => trim((string) ($v['note'] ?? '')),
        ]);
        if (! $parcel->isCancelled() && isset($v['status']) && in_array($v['status'], ['in_transit', 'delivered'], true)) {
            $parcel->status = $v['status'];
            $parcel->delivered_on = $v['status'] === 'delivered' ? ($v['delivered_on'] ?? $parcel->delivered_on ?? now()->toDateString()) : null;
        }
        $parcel->save();

        return $parcel;
    }

    /**
     * Records pieces the seller sent back and puts them in stock.
     *
     * @param  array<int,int>  $returns  parcel line id => pieces returned now
     */
    public function recordReturns(Parcel $parcel, array $returns): int
    {
        if ($parcel->isCancelled()) {
            throw ValidationException::withMessages(['returns' => 'This parcel was cancelled.']);
        }
        $returns = array_filter(array_map('intval', $returns), fn ($q) => $q > 0);
        if (! $returns) {
            throw ValidationException::withMessages(['returns' => 'Enter how many pieces came back.']);
        }

        return DB::transaction(function () use ($parcel, $returns) {
            $total = 0;
            $lines = $parcel->lines()->whereIn('id', array_keys($returns))->lockForUpdate()->get()->keyBy('id');
            foreach ($returns as $lineId => $qty) {
                /** @var ParcelLine|null $line */
                $line = $lines->get($lineId);
                if (! $line) {
                    continue;
                }
                if ($qty > $line->withSeller()) {
                    throw ValidationException::withMessages(['returns' => "Only {$line->withSeller()} of {$line->name} {$line->variant()} are still with the seller."]);
                }
                $line->increment('returned', $qty);
                $this->restock($line->product_id, $qty, 'parcel return', $parcel->code);
                $total += $qty;
            }

            return $total;
        });
    }

    /** Cancels the parcel and puts every piece the seller still holds back in stock. */
    public function cancel(Parcel $parcel): int
    {
        if ($parcel->isCancelled()) {
            return 0;
        }

        return DB::transaction(function () use ($parcel) {
            $total = 0;
            foreach ($parcel->lines()->lockForUpdate()->get() as $line) {
                $back = $line->withSeller();
                if ($back > 0) {
                    $line->increment('returned', $back);
                    $this->restock($line->product_id, $back, 'parcel cancelled', $parcel->code);
                    $total += $back;
                }
            }
            $parcel->status = 'cancelled';
            $parcel->cancelled_at = now();
            $parcel->save();

            return $total;
        });
    }

    /**
     * Deletes a parcel: pieces the seller still holds go back into stock, then the parcel is removed.
     *
     * @return int|null pieces put back, or null when the parcel was already deleted
     */
    public function delete(string $code, string $reason, Staff $staff): ?int
    {
        return DB::transaction(function () use ($code, $reason, $staff) {
            $parcel = Parcel::with('lines', 'seller')->where('code', $code)->lockForUpdate()->first();
            if (! $parcel) {
                return null;
            }
            $back = 0;
            if (! $parcel->isCancelled()) {
                foreach ($parcel->lines as $line) {
                    if ($line->withSeller() > 0) {
                        $this->restock($line->product_id, $line->withSeller(), 'parcel deleted', $parcel->code);
                        $back += $line->withSeller();
                    }
                }
            }
            $this->snapshot('parcel', $parcel->id, $parcel->code, [
                'parcel' => $parcel->only(['id', 'code', 'seller_id', 'sent_on', 'courier', 'tracking_no', 'status', 'delivered_on', 'cancelled_at', 'note', 'staff_name', 'created_at']),
                'seller' => $parcel->seller?->only(['id', 'name', 'platform', 'contact_person', 'phone']),
                'lines' => $parcel->lines->map(fn ($l) => $l->only(['product_id', 'barcode', 'name', 'category', 'size', 'color', 'quantity', 'returned']))->all(),
                'restocked' => $back,
            ], $reason, $staff);
            $parcel->lines()->delete();
            $parcel->delete();

            return $back;
        });
    }

    /**
     * Deletes an external seller and all their parcels (each one as in delete()).
     *
     * @return array{parcels:int, restocked:int}|null null when the seller was already deleted
     */
    public function deleteSeller(int $sellerId, string $reason, Staff $staff): ?array
    {
        return DB::transaction(function () use ($sellerId, $reason, $staff) {
            $seller = Seller::whereKey($sellerId)->lockForUpdate()->first();
            if (! $seller) {
                return null;
            }
            $codes = $seller->parcels()->orderBy('id')->pluck('code')->all();
            $restocked = 0;
            foreach ($codes as $code) {
                $restocked += (int) $this->delete($code, 'Seller '.$seller->name.' deleted'.($reason !== '' ? ': '.$reason : ''), $staff);
            }
            $this->snapshot('seller', $seller->id, 'SLR-'.str_pad((string) $seller->id, 5, '0', STR_PAD_LEFT), [
                'seller' => $seller->toArray(), 'parcels_deleted' => $codes, 'restocked' => $restocked,
            ], $reason, $staff);
            $seller->delete();

            return ['parcels' => count($codes), 'restocked' => $restocked];
        });
    }

    /** Saves a full copy of what is deleted in the change history (pos_fin_audit). */
    private function snapshot(string $subject, int $id, string $code, array $data, string $reason, Staff $staff): void
    {
        DB::table('pos_fin_audit')->insert([
            'subject' => $subject, 'adjustment_id' => $id, 'adjustment_code' => mb_substr($code, 0, 20), 'action' => 'deleted',
            'before' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 'after' => null,
            'reason' => mb_substr($reason, 0, 500), 'staff_id' => $staff->id, 'staff_name' => $staff->cashierName(), 'created_at' => now(),
        ]);
    }

    /** Puts pieces back on an item. If the item was deleted meanwhile, the pieces are only counted on the parcel. */
    private function restock(string $productId, int $qty, string $reason, string $code): void
    {
        if (Product::whereKey($productId)->exists()) {
            $this->inventory->change($productId, $qty, $reason, $code, self::TERMINAL);
        }
    }
}
