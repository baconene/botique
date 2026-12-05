<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Staff;
use App\Services\Pos\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sales ledger rows open a drawer with the receipt and the products on it. */
class ReceiptDrawerTest extends TestCase
{
    use RefreshDatabase;

    private function staff(int $role): Staff
    {
        $s = new Staff(['username' => 'u'.random_int(1000, 9999), 'display_name' => 'Maria', 'role_id' => $role, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    public function test_ledger_rows_open_receipt_details_with_products(): void
    {
        $p = new Product(['barcode' => 'BTQ000777', 'name' => 'Linen Wrap Dress', 'category' => 'Dresses', 'size' => 'M', 'color' => 'Sage', 'price' => '110.00', 'quantity' => 5]);
        $p->id = Product::newId();
        $p->save();
        $this->actingAs($this->staff(1), 'staff');
        $this->postJson('/admin/pos/sale', ['client_ref' => 'd-1', 'payment_method' => 'Card', 'channel' => 'Shopee',
            'lines' => [['product_id' => $p->id, 'quantity' => 2], ['name' => 'Alteration', 'unit_price' => '15.00', 'quantity' => 1]]])->assertCreated();

        $this->get('/admin/reports/sales')->assertOk()->assertSee('/admin/reports/sales/receipts/R001001')->assertSee('id="detail-drawer"', false);
        $this->get('/admin/reports/sales/receipts/R001001')->assertOk()
            ->assertSee('Receipt R001001')->assertSee('Linen Wrap Dress')->assertSee('2 × ', false)->assertSee('Alteration')->assertSee('Custom charge')
            ->assertSee('Shopee')->assertSee('Card')->assertSee('3 items purchased')->assertSee('Open printable receipt')->assertDontSee('<html', false);
        $this->get('/admin/reports/sales/receipts/R009999')->assertNotFound();
        $this->get('/admin/reports/sales/receipts/bad')->assertNotFound();
    }

    public function test_receipt_details_need_sales_permission(): void
    {
        $this->actingAs($this->staff(3), 'staff');   // cashier
        $this->get('/admin/reports/sales/receipts/R001001')->assertForbidden();
    }
}
