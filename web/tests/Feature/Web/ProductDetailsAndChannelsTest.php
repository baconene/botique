<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Models\Pos\Staff;
use App\Services\Pos\PasswordHasher;
use App\Services\Pos\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Inventory rows open product details (stock in/out, where it sold); the Sales report shows sales per channel. */
class ProductDetailsAndChannelsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(int $role, string $name): Staff
    {
        $s = new Staff(['username' => $name, 'display_name' => ucfirst($name), 'role_id' => $role, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    private function product(array $o): Product
    {
        $p = new Product(array_merge(['category' => 'Dresses', 'size' => 'M', 'color' => 'Sage', 'price' => '100.00', 'cost' => '40.00', 'quantity' => 10], $o));
        $p->id = Product::newId();
        $p->save();

        return $p;
    }

    private function sell(Product $p, int $qty, string $channel, string $ref): void
    {
        $this->postJson('/admin/pos/sale', ['client_ref' => $ref, 'payment_method' => 'Card', 'channel' => $channel,
            'lines' => [['product_id' => $p->id, 'quantity' => $qty]]])->assertCreated();
    }

    public function test_product_details_show_stock_in_out_and_where_it_sold(): void
    {
        $dress = $this->product(['barcode' => 'BTQ000101', 'name' => 'Linen Dress', 'notes' => 'Hand wash cold']);
        $owner = $this->staff(1, 'owner');
        $this->actingAs($owner, 'staff');
        $this->sell($dress, 2, 'Shopee', 'a');
        $this->sell($dress, 1, 'Online', 'b');
        $this->sell($dress, 1, 'Shopee', 'c');
        app(SaleService::class)->refund($owner, Sale::findOrFail(1003));
        $this->post("/admin/inventory/{$dress->id}/adjust", ['delta' => 5, 'reason' => 'web adjust'])->assertRedirect();

        $this->get('/admin/inventory')->assertOk()->assertSee("/admin/inventory/{$dress->id}/details")->assertSee('id="detail-drawer"', false);
        $r = $this->get("/admin/inventory/{$dress->id}/details")->assertOk()
            ->assertSee('Item details')->assertSee('Linen Dress')->assertSee('BTQ000101')->assertSee('Hand wash cold')
            ->assertSee('Where it sold')->assertSee('Stock in and out')->assertSee('Refunded, back in stock')->assertSee('R001001')
            ->assertDontSee('<html', false);
        $this->assertSame(['Shopee' => 2, 'Online' => 1], $r->viewData('byChannel')->pluck('units', 'channel')->all(), 'refunded sale left out');
        $this->assertSame([6, 4], [$r->viewData('stockIn'), $r->viewData('stockOut')]);           // in: refund 1 + adjust 5; out: 2+1+1
        $this->assertSame('Shopee', $r->viewData('history')->firstWhere('sale_code', 'R001001')->channel);
        $this->assertSame(12, $dress->fresh()->quantity);
    }

    public function test_product_details_need_inventory_access(): void
    {
        $p = $this->product(['barcode' => 'BTQ000102', 'name' => 'Top']);
        $this->actingAs($this->staff(3, 'cashier'), 'staff');
        $this->get("/admin/inventory/{$p->id}/details")->assertForbidden();
        $this->actingAs($this->staff(4, 'clerk'), 'staff');     // stock clerks can edit items and adjust stock by default
        $this->get("/admin/inventory/{$p->id}/details")->assertOk()->assertSee('Edit item')->assertSee('Adjust stock');
        $this->get('/admin/inventory/'.str_repeat('0', 32).'/details')->assertNotFound();
    }

    public function test_sales_report_shows_sales_per_channel_and_products_by_channel(): void
    {
        $dress = $this->product(['barcode' => 'BTQ000103', 'name' => 'Linen Dress']);
        $top = $this->product(['barcode' => 'BTQ000104', 'name' => 'Silk Top', 'category' => 'Tops']);
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $this->sell($dress, 2, 'Shopee', 'a');
        $this->sell($top, 1, 'Shopee', 'b');
        $this->sell($dress, 1, '', 'c');          // register-style sale with no channel -> In store
        $this->sell($dress, 3, 'Online', 'd');
        Sale::where('number', 1004)->update(['refunded' => true]);

        $r = $this->get('/admin/reports/sales')->assertOk()->assertSee('Sales channel')->assertSee('Products by channel');
        $report = $r->viewData('report');
        $ch = $report->breakdowns()['channel']->keyBy('key');
        $this->assertSame(2, $ch['Shopee']['receipts']);
        $this->assertSame(1, $ch['In store']['receipts']);
        $this->assertFalse($ch->has('Online'), 'refunded receipts are left out');
        $this->assertEqualsWithDelta(100.0, $ch->sum('share'), 0.01);
        $this->assertSame(['Shopee' => 3, 'In store' => 1], $report->channelItems());
        $first = $report->productChannels()->first();
        $this->assertSame(['Linen Dress', 3, ['Shopee' => 2, 'In store' => 1]], [$first['name'], $first['units'], $first['channels']]);
    }
}
