<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Models\Pos\Staff;
use App\Services\Pos\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sales channels and payment tenders configured in Settings → Checkout, and the POS item grid. */
class CheckoutOptionsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $username, int $roleId): Staff
    {
        $s = new Staff(['username' => $username, 'display_name' => ucfirst($username), 'role_id' => $roleId, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    private function product(array $over = []): Product
    {
        $p = new Product(array_merge(['barcode' => 'BTQ'.random_int(100000, 999999), 'name' => 'Linen Wrap Dress',
            'category' => 'Dresses', 'size' => 'M', 'color' => 'Sage', 'price' => '100.00', 'quantity' => 5], $over));
        $p->id = Product::newId();
        $p->save();

        return $p;
    }

    private function sell(Product $p, array $over = [])
    {
        return $this->postJson('/admin/pos/sale', array_merge([
            'client_ref' => 'ref-'.random_int(1, PHP_INT_MAX), 'payment_method' => 'Card',
            'lines' => [['product_id' => $p->id, 'quantity' => 1]],
        ], $over));
    }

    public function test_pos_offers_the_default_channels_and_tenders(): void
    {
        $this->actingAs($this->staff('owner', 1), 'staff');
        $this->get('/admin/pos')->assertOk()->assertSee('Sold via')
            ->assertSee('data-ch="Shopee"', false)->assertSee('data-m="GCash"', false);
    }

    public function test_sale_records_its_channel_and_tender(): void
    {
        $p = $this->product();
        $this->actingAs($this->staff('owner', 1), 'staff');

        $r = $this->sell($p, ['channel' => 'Shopee', 'payment_method' => 'GCash'])->assertCreated()
            ->assertJsonPath('data.channel', 'Shopee')->assertJsonPath('data.payment_method', 'GCash')->assertJsonPath('data.change_due', '0.00');
        $this->get($r->json('receipt_url'))->assertOk()->assertSee('Sold via')->assertSee('Shopee');
        $this->get('/admin/reports/sales')->assertOk()->assertSee('Sales per channel')->assertSee('Shopee');
    }

    public function test_unknown_channel_or_tender_is_rejected(): void
    {
        $p = $this->product();
        $this->actingAs($this->staff('owner', 1), 'staff');

        $this->sell($p, ['channel' => 'Lazada'])->assertUnprocessable()->assertJsonValidationErrors('channel');
        $this->sell($p, ['payment_method' => 'Crypto'])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->assertSame(0, Sale::count());
    }

    public function test_settings_change_the_lists_but_registers_keep_cash_card_other(): void
    {
        $p = $this->product();
        $this->actingAs($this->staff('owner', 1), 'staff');

        $this->put('/admin/settings/checkout', ['list' => 'channels', 'values' => "In store\nLazada\n lazada \nTikTok Shop"])->assertRedirect();
        $this->put('/admin/settings/checkout', ['list' => 'tenders', 'values' => "Cash\nMaya"])->assertRedirect();
        $this->get('/admin/settings')->assertOk()->assertSee('TikTok Shop')->assertSee('Maya');
        $this->get('/admin/pos')->assertSee('data-ch="Lazada"', false)->assertDontSee('data-ch="Shopee"', false)
            ->assertSee('data-m="Maya"', false)->assertDontSee('data-m="GCash"', false);

        $this->sell($p, ['channel' => 'Lazada', 'payment_method' => 'Maya'])->assertCreated();
        $this->sell($p, ['channel' => 'Shopee'])->assertUnprocessable();
        // A Windows register still sends Card and no channel.
        $this->sell($p)->assertCreated()->assertJsonPath('data.channel', '');

        $this->put('/admin/settings/checkout', ['list' => 'tenders', 'values' => "  \n"])->assertSessionHasErrors('values');
        $this->put('/admin/settings/checkout', ['list' => 'tenders', 'values' => str_repeat('x', 21)])->assertSessionHasErrors('values');
    }

    public function test_cashier_cannot_edit_checkout_lists(): void
    {
        $this->actingAs($this->staff('maria', 3), 'staff');
        $this->put('/admin/settings/checkout', ['list' => 'channels', 'values' => 'Somewhere'])->assertForbidden();
    }

    public function test_item_grid_pages_and_filters(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->product(['name' => 'Dress '.$i, 'size' => $i % 2 ? 'S' : 'M']);
        }
        $this->product(['name' => 'Sold Out Tee', 'category' => 'Tops', 'quantity' => 0]);
        $this->actingAs($this->staff('owner', 1), 'staff');

        $first = $this->getJson('/admin/pos/items?seed=7')->assertOk()->assertJsonPath('total', 30)->assertJsonPath('next', 2);
        $second = $this->getJson('/admin/pos/items?seed=7&page=2')->assertOk()->assertJsonPath('next', null);
        preg_match_all('/data-id="([0-9a-f]{32})"/', $first->json('html').$second->json('html'), $ids);
        $this->assertCount(30, array_unique($ids[1]), 'Pages of one shuffle never repeat or skip items');

        $this->getJson('/admin/pos/items?seed=7&size=S')->assertJsonPath('total', 15);
        $this->getJson('/admin/pos/items?seed=7&category=Tops')->assertJsonPath('total', 0);
        $this->getJson('/admin/pos/items?seed=7&sort=price_desc&max=50')->assertJsonPath('total', 0);
        $this->getJson('/admin/pos/items')->assertUnprocessable();
    }
}
