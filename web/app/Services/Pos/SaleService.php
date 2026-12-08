<?php

namespace App\Services\Pos;

use App\Models\Pos\Product;
use App\Models\Pos\Staff;
use App\Models\Pos\Sale;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class SaleService
{
    public function __construct(private Inventory $inventory, private PosSettings $settings) {}

    /** Validation for a new sale - used by the register API and the web POS. */
    public static function rules(): array
    {
        return [
            'client_ref' => ['required', 'string', 'max:64'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.product_id' => ['nullable', 'regex:/^[0-9a-f]{32}$/'],
            'lines.*.barcode' => ['nullable', 'string', 'max:64'],
            'lines.*.name' => ['nullable', 'string', 'max:200'],
            'lines.*.size' => ['nullable', 'string', 'max:40'],
            'lines.*.color' => ['nullable', 'string', 'max:60'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'discount_fixed' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],   // web POS: peso discount on the receipt
            'discount_reason' => ['nullable', 'string', 'max:200'],
            'payment_method' => ['required', 'string', Rule::in(app(CheckoutOptions::class)->acceptedTenders())],
            'channel' => ['nullable', 'string', Rule::in(app(CheckoutOptions::class)->channels())],
            'amount_tendered' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'note' => ['nullable', 'string', 'max:500'],
            'sale_date' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }

    /**
     * Records a sale: totals are recomputed on the server, stock is decremented, and the
     * client_ref makes retries safe (same ref => same sale, no double charge or double stock change).
     *
     * @return array{sale: Sale, quantities: array<string,int>, replayed: bool}
     */
    public function create(Staff $staff, array $data): array
    {
        $fingerprint = self::fingerprint($data);
        if ($existing = $this->replay($data['client_ref'], $fingerprint)) {
            return ['sale' => $existing, 'quantities' => [], 'replayed' => true];
        }

        // Fill line details from the catalogue where the register only sent an id.
        $products = Product::whereIn('id', collect($data['lines'])->pluck('product_id')->filter()->all())->get()->keyBy('id');
        $lines = [];
        foreach ($data['lines'] as $i => $l) {
            $p = isset($l['product_id']) ? $products->get($l['product_id']) : null;
            if (! empty($l['product_id']) && ! $p) {
                throw new UnprocessableEntityHttpException("Line ".($i + 1).": product {$l['product_id']} does not exist.");
            }
            $unit = $l['unit_price'] ?? ($p ? $p->price : null);
            if ($unit === null) {
                throw new UnprocessableEntityHttpException("Line ".($i + 1).": unit_price is required for items not in inventory.");
            }
            $lines[] = [
                'product_id' => $p ? $p->id : '',
                'barcode' => $l['barcode'] ?? ($p->barcode ?? ''),
                'name' => $l['name'] ?? ($p->name ?? ''),
                'size' => $l['size'] ?? ($p->size ?? ''),
                'color' => $l['color'] ?? ($p->color ?? ''),
                'unit_cents' => Money::toCents($unit),
                'quantity' => (int) $l['quantity'],
                // Cost right now, kept on the line so later cost edits never rewrite this sale's margin.
                'unit_cost' => $p && Money::toCents($p->cost) > 0 ? $p->cost : null,
            ];
        }
        // Discounts and price changes on inventory items need the "discount" permission.
        $priceChanged = false;
        foreach ($data['lines'] as $i => $l) {
            $p = isset($l['product_id']) ? $products->get($l['product_id']) : null;
            if ($p && isset($l['unit_price']) && Money::toCents($l['unit_price']) !== Money::toCents($p->price)) {
                $priceChanged = true;
            }
        }
        $fixedCents = Money::toCents((string) ($data['discount_fixed'] ?? '0'));
        if (($priceChanged || $fixedCents > 0 || Money::scaled((string) ($data['discount_percent'] ?? '0'), 2) > 0) && ! $staff->hasPermission('discount')) {
            throw new AccessDeniedHttpException('Your role does not allow discounts or price changes.');
        }
        if (! array_filter($lines, fn ($l) => $l['name'] !== '')) {
            throw new UnprocessableEntityHttpException('Each line needs a product_id or a name.');
        }

        $discountPct = (string) ($data['discount_percent'] ?? '0');
        $taxRate = $this->settings->get('TaxRatePercent');
        $t = Money::saleTotals($lines, $discountPct, $taxRate, $fixedCents);

        $method = $data['payment_method'];
        $tendered = $t['total'];
        if ($method === 'Cash' && isset($data['amount_tendered'])) {
            $tendered = Money::toCents($data['amount_tendered']);
            if ($tendered < $t['total']) {
                throw new UnprocessableEntityHttpException('Cash received ('.Money::format($tendered).') is less than the total ('.Money::format($t['total']).').');
            }
        }
        $terminal = $staff->terminalLabel();
        $cashier = $staff->cashierName();
        $date = isset($data['sale_date']) ? Carbon::parse($data['sale_date'])->setTimezone(config('app.timezone')) : now();

        try {
            return DB::transaction(function () use ($data, $lines, $t, $method, $tendered, $terminal, $cashier, $date, $staff, $discountPct, $taxRate, $fingerprint, $fixedCents, $products) {
                $number = $this->inventory->nextNumber('sale');
                $sale = Sale::create([
                    'number' => $number,
                    'sale_date' => $date,
                    'subtotal' => Money::format($t['subtotal']),
                    'discount_percent' => $discountPct,
                    'discount_amount' => Money::format($t['discount']),
                    'tax_rate' => $taxRate,
                    'tax' => Money::format($t['tax']),
                    'total' => Money::format($t['total']),
                    'payment_method' => $method,
                    'amount_tendered' => Money::format($tendered),
                    'change_due' => Money::format($method === 'Cash' ? $tendered - $t['total'] : 0),
                    'refunded' => false,
                    'refund_date' => null,
                    'note' => substr($data['note'] ?? '', 0, 500),
                    'terminal' => $terminal,
                    'channel' => (string) ($data['channel'] ?? ''),
                    'cashier' => $cashier,
                ]);
                foreach ($lines as $i => $l) {
                    $sale->lines()->create([
                        'line_no' => $i + 1,
                        'product_id' => $l['product_id'],
                        'barcode' => $l['barcode'],
                        'name' => $l['name'],
                        'size' => $l['size'],
                        'color' => $l['color'],
                        'unit_price' => Money::format($l['unit_cents']),
                        'quantity' => $l['quantity'],
                        'unit_cost' => $l['unit_cost'],
                    ]);
                }
                // Per-item discounts: keep the catalogue price the line was discounted from.
                foreach ($lines as $i => $l) {
                    $p = $l['product_id'] !== '' ? $products->get($l['product_id']) : null;
                    if ($p && Money::toCents($p->price) > $l['unit_cents']) {
                        DB::table('pos_sale_line_discounts')->insert([
                            'sale_number' => $number, 'line_no' => $i + 1, 'list_cents' => Money::toCents($p->price),
                            'unit_cents' => $l['unit_cents'], 'quantity' => $l['quantity'],
                        ]);
                    }
                }
                if ($t['fixed'] > 0) {
                    DB::table('pos_sale_discounts')->insert([
                        'sale_number' => $number, 'fixed_cents' => $t['fixed'],
                        'reason' => mb_substr(trim((string) ($data['discount_reason'] ?? '')), 0, 200),
                        'channel' => (string) ($data['channel'] ?? ''), 'staff_name' => $cashier, 'created_at' => now(),
                    ]);
                }
                $quantities = $this->applyStock($lines, -1, 'sale', $sale->code, $terminal);
                DB::table('pos_sale_requests')->insert([
                    'client_ref' => $data['client_ref'],
                    'sale_number' => $number,
                    'register_id' => $staff->id,   // column predates staff logins; holds the staff id
                    'fingerprint' => $fingerprint,
                    'created_at' => now(),
                ]);

                return ['sale' => $sale->load('lines'), 'quantities' => $quantities, 'replayed' => false];
            });
        } catch (QueryException $e) {
            // Two retries raced: the other one won, so return its sale.
            if ($existing = $this->replay($data['client_ref'], $fingerprint)) {
                return ['sale' => $existing, 'quantities' => [], 'replayed' => true];
            }
            throw $e;
        }
    }

    /** @return array{sale: Sale, quantities: array<string,int>} */
    public function refund(Staff $staff, Sale $sale): array
    {
        $terminal = $staff->terminalLabel();

        return DB::transaction(function () use ($sale, $terminal) {
            $updated = Sale::whereKey($sale->number)->where('refunded', false)
                ->update(['refunded' => true, 'refund_date' => now()]);
            if ($updated === 0) {
                throw new ConflictHttpException("Sale {$sale->code} was already refunded.");
            }
            $lines = $sale->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => $l->quantity])->all();
            $quantities = $this->applyStock($lines, +1, 'refund', $sale->code, $terminal);

            return ['sale' => $sale->fresh('lines'), 'quantities' => $quantities];
        });
    }

    /**
     * The sale already recorded for this client_ref, if any. A retry must ask for the same thing: if the
     * items, prices, discount, payment or channel changed, it is refused (409) rather than answered with a
     * different sale, so the cashier sees that the earlier attempt went through.
     */
    private function replay(string $clientRef, ?string $fingerprint = null): ?Sale
    {
        $row = DB::table('pos_sale_requests')->where('client_ref', $clientRef)->first(['sale_number', 'fingerprint']);
        if ($row === null) {
            return null;
        }
        $sale = Sale::with('lines')->find($row->sale_number);
        if ($sale && $fingerprint !== null && $row->fingerprint !== null && ! hash_equals($row->fingerprint, $fingerprint)) {
            throw new ConflictHttpException("This sale was already recorded as {$sale->code} (".config('pos.currency_symbol').Money::format(Money::toCents($sale->total))."), with different items or payment. "
                .'Check that receipt; to ring up these items as well, start a new sale.');
        }

        return $sale;
    }

    /** What a sale request asks for, independent of key order and number formatting ("10" = "10.00"). */
    public static function fingerprint(array $data): string
    {
        $lines = array_map(fn ($l) => [
            (string) ($l['product_id'] ?? ''), (string) ($l['name'] ?? ''), (int) ($l['quantity'] ?? 0),
            isset($l['unit_price']) && $l['unit_price'] !== '' ? Money::toCents($l['unit_price']) : null,
        ], $data['lines'] ?? []);

        $parts = [
            (string) ($data['payment_method'] ?? ''),
            (string) ($data['channel'] ?? ''),
            Money::scaled((string) ($data['discount_percent'] ?? '0'), 2),
            isset($data['amount_tendered']) && $data['amount_tendered'] !== '' ? Money::toCents($data['amount_tendered']) : null,
            $lines,
        ];
        $fixed = Money::toCents((string) ($data['discount_fixed'] ?? '0'));
        if ($fixed > 0) {
            $parts[] = $fixed;   // only when used, so earlier requests keep the same fingerprint
        }

        return hash('sha256', json_encode($parts));
    }

    /** Whether a client_ref was recorded by this staff member, and as which sale (for a POS that reloaded mid-save). */
    public function status(Staff $staff, string $clientRef): ?Sale
    {
        $number = DB::table('pos_sale_requests')->where('client_ref', $clientRef)->where('register_id', $staff->id)->value('sale_number');

        return $number === null ? null : Sale::with('lines')->find($number);
    }

    /** @return array<string,int> product_id => new quantity */
    private function applyStock(array $lines, int $sign, string $reason, string $reference, string $terminal): array
    {
        $byProduct = [];
        foreach ($lines as $l) {
            if ($l['product_id'] !== '') {
                $byProduct[$l['product_id']] = ($byProduct[$l['product_id']] ?? 0) + $l['quantity'];
            }
        }
        $result = [];
        foreach ($byProduct as $id => $qty) {
            $q = $this->inventory->change($id, $sign * $qty, $reason, $reference, $terminal);
            if ($q !== null) {
                $result[$id] = $q;
            }
        }

        return $result;
    }
}
