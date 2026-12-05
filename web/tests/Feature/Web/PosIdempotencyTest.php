<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Models\Pos\Staff;
use App\Services\Pos\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One sale per client_ref: double taps, lost responses, reloads and changed retries never create duplicates. */
class PosIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $name, int $role = 1): Staff
    {
        $s = new Staff(['username' => $name, 'display_name' => ucfirst($name), 'role_id' => $role, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    private function product(): Product
    {
        $p = new Product(['barcode' => 'BTQ000321', 'name' => 'Linen Dress', 'category' => 'Dresses', 'price' => '100.00', 'quantity' => 10]);
        $p->id = Product::newId();
        $p->save();

        return $p;
    }

    public function test_repeated_submit_records_one_sale_and_reports_the_replay(): void
    {
        $p = $this->product();
        $this->actingAs($this->staff('maria'), 'staff');
        $body = ['client_ref' => 'tap-1', 'payment_method' => 'Cash', 'amount_tendered' => '250', 'lines' => [['product_id' => $p->id, 'quantity' => 2, 'unit_price' => '100']]];

        $first = $this->postJson('/admin/pos/sale', $body)->assertCreated()->assertJsonPath('replayed', false);
        $again = $this->postJson('/admin/pos/sale', array_merge($body, ['amount_tendered' => '250.00', 'lines' => [['unit_price' => '100.00', 'quantity' => 2, 'product_id' => $p->id]]]))
            ->assertOk()->assertJsonPath('replayed', true);

        $this->assertSame($first->json('data.number'), $again->json('data.number'));
        $this->assertSame(1, Sale::count());
        $this->assertSame(8, $p->fresh()->quantity, 'stock taken once');
    }

    public function test_retry_with_a_changed_cart_or_payment_is_refused(): void
    {
        $p = $this->product();
        $this->actingAs($this->staff('maria'), 'staff');
        $body = ['client_ref' => 'lost-1', 'payment_method' => 'Card', 'lines' => [['product_id' => $p->id, 'quantity' => 1]]];
        $this->postJson('/admin/pos/sale', $body)->assertCreated();

        $this->postJson('/admin/pos/sale', array_merge($body, ['lines' => [['product_id' => $p->id, 'quantity' => 2]]]))
            ->assertStatus(409)->assertJsonFragment(['message' => 'This sale was already recorded as R001001 (₱107.00), with different items or payment. Check that receipt; to ring up these items as well, start a new sale.']);
        $this->postJson('/admin/pos/sale', array_merge($body, ['payment_method' => 'Cash']))->assertStatus(409);
        $this->assertSame(1, Sale::count());
        $this->assertSame(9, $p->fresh()->quantity);

        // A deliberate new receipt (new client_ref) is a second sale.
        $this->postJson('/admin/pos/sale', array_merge($body, ['client_ref' => 'lost-2', 'lines' => [['product_id' => $p->id, 'quantity' => 2]]]))->assertCreated();
        $this->assertSame(2, Sale::count());
    }

    public function test_status_tells_a_reloaded_pos_whether_its_sale_went_through(): void
    {
        $p = $this->product();
        $maria = $this->staff('maria');
        $this->actingAs($maria, 'staff');
        $this->getJson('/admin/pos/sale-status?ref=ref-9')->assertOk()->assertExactJson(['recorded' => false]);
        $this->postJson('/admin/pos/sale', ['client_ref' => 'ref-9', 'payment_method' => 'Card', 'lines' => [['product_id' => $p->id, 'quantity' => 1]]])->assertCreated();
        $this->getJson('/admin/pos/sale-status?ref=ref-9')->assertOk()->assertJsonPath('recorded', true)->assertJsonPath('data.code', 'R001001')
            ->assertJsonMissingPath('data.lines.0.unit_cost');
        $this->getJson('/admin/pos/sale-status')->assertUnprocessable();

        $this->actingAs($this->staff('bea'), 'staff');
        $this->getJson('/admin/pos/sale-status?ref=ref-9')->assertOk()->assertExactJson(['recorded' => false]);
        $this->actingAs($this->staff('sam', 4), 'staff');   // stock clerk: no sell permission
        $this->getJson('/admin/pos/sale-status?ref=ref-9')->assertForbidden();
    }

    public function test_pos_page_has_an_accessible_complete_button(): void
    {
        $this->actingAs($this->staff('maria'), 'staff');
        $this->get('/admin/pos')->assertOk()
            ->assertSee('id="complete" data-state="empty" aria-describedby="complete-hint"', false)
            ->assertSee('Saved once, even if you tap twice or the connection drops.')
            ->assertSee('role="dialog" aria-modal="true" aria-labelledby="done-title"', false)
            ->assertSee('data-status="', false);
    }
}
