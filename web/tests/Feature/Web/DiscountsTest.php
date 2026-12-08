<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Models\Pos\Staff;
use App\Services\Pos\Money;
use App\Services\Pos\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Web POS discounts: a peso discount on the receipt (e.g. a channel that paid short), per-item discounts, and Reports → Discounts. */
class DiscountsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(int $role, string $name): Staff
    {
        $s = new Staff(['username' => $name, 'display_name' => ucfirst($name), 'role_id' => $role, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    private function product(string $price = '450.00'): Product
    {
        $p = new Product(['name' => 'Nycah Signature', 'brand' => 'Nycah', 'category' => 'Unisex T-Shirts', 'size' => 'M', 'color' => 'Black',
            'price' => $price, 'cost' => '0', 'quantity' => 20, 'barcode' => 'NYC'.random_int(100000, 999999)]);
        $p->id = Product::newId();
        $p->save();

        return $p;
    }

    private function setTax(string $rate): void
    {
        DB::table('settings')->updateOrInsert(['name' => 'TaxRatePercent'], ['value' => $rate]);
    }

    public function test_fixed_discount_keeps_old_totals_when_zero(): void
    {
        $lines = [['unit_cents' => 45000, 'quantity' => 2]];
        $this->assertSame(['subtotal' => 90000, 'discount' => 9000, 'fixed' => 0, 'tax' => 9720, 'total' => 90720], Money::saleTotals($lines, '10', '12'));
        $this->assertSame(['subtotal' => 90000, 'discount' => 14000, 'fixed' => 5000, 'tax' => 9120, 'total' => 85120], Money::saleTotals($lines, '10', '12', 5000));
        $t = Money::saleTotals($lines, '0', '0', 1_000_000);
        $this->assertSame(90000, $t['discount']);   // never more than the subtotal
        $this->assertSame(0, $t['total']);
    }

    public function test_short_payment_and_item_discount_are_recorded_for_reports(): void
    {
        $this->setTax('0');
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $a = $this->product();
        $b = $this->product('300.00');

        $r = $this->postJson('/admin/pos/sale', ['client_ref' => 'tiktok-1', 'payment_method' => 'GCash', 'channel' => 'Shopee',
            'discount_fixed' => '120.00', 'discount_reason' => 'Short payment from Shopee',
            'lines' => [['product_id' => $a->id, 'quantity' => 2, 'unit_price' => '400.00'], ['product_id' => $b->id, 'quantity' => 1]]])->assertCreated();
        $sale = Sale::findOrFail((int) $r->json('data.number'));
        $this->assertSame('1100.00', (string) $sale->subtotal);
        $this->assertSame('120.00', (string) $sale->discount_amount);
        $this->assertSame('980.00', (string) $sale->total);

        $this->assertDatabaseHas('pos_sale_discounts', ['sale_number' => $sale->number, 'fixed_cents' => 12000, 'channel' => 'Shopee', 'reason' => 'Short payment from Shopee']);
        $this->assertDatabaseHas('pos_sale_line_discounts', ['sale_number' => $sale->number, 'line_no' => 1, 'list_cents' => 45000, 'unit_cents' => 40000, 'quantity' => 2]);
        $this->assertSame(1, DB::table('pos_sale_line_discounts')->count());   // the full-price line is not a discount

        $this->get('/admin/reports/discounts')->assertOk()->assertSee('Discounts given')->assertSee('220.00')->assertSee('Short payment from Shopee')->assertSee($sale->code);
        $this->get('/admin/financials')->assertOk()->assertSee('Discounts given');
        $this->get('/admin/pos/receipt/'.$sale->code)->assertOk()->assertSee('Short payment from Shopee')->assertSee('less 50.00 each');
    }

    public function test_discounts_need_the_discount_permission(): void
    {
        $this->actingAs($this->staff(3, 'cashier'), 'staff');
        $p = $this->product();
        $this->postJson('/admin/pos/sale', ['client_ref' => 'x-1', 'payment_method' => 'GCash', 'channel' => 'Shopee', 'discount_fixed' => '10.00',
            'lines' => [['product_id' => $p->id, 'quantity' => 1]]])->assertForbidden();
        $this->assertSame(0, DB::table('pos_sale_discounts')->count());
    }

    public function test_deleting_a_cancelled_order_removes_its_discount_rows(): void
    {
        $this->setTax('0');
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $p = $this->product();
        $r = $this->postJson('/admin/pos/sale', ['client_ref' => 'd-1', 'payment_method' => 'GCash', 'channel' => 'Shopee', 'discount_fixed' => '50.00',
            'lines' => [['product_id' => $p->id, 'quantity' => 1, 'unit_price' => '400.00']]])->assertCreated();
        $n = (int) $r->json('data.number');
        app(\App\Services\Pos\Finance\Cancellations::class)->cancel(Sale::findOrFail($n), 'returned', auth('staff')->user(), 'c-1');
        app(\App\Services\Pos\Finance\Cancellations::class)->deleteCancelled($n, 'cleanup', auth('staff')->user());
        $this->assertSame(0, DB::table('pos_sale_discounts')->count());
        $this->assertSame(0, DB::table('pos_sale_line_discounts')->count());
    }
}
