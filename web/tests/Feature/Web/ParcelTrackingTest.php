<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Parcel;
use App\Models\Pos\Product;
use App\Models\Pos\Seller;
use App\Models\Pos\Staff;
use App\Services\Pos\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Parcel tracking: external sellers, parcels that move stock, returns, cancelling, dashboards and product reports. */
class ParcelTrackingTest extends TestCase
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
        $p = new Product(array_merge(['name' => 'Nycah Signature', 'brand' => 'Nycah', 'category' => 'Unisex T-Shirts',
            'size' => 'M', 'color' => 'Black', 'price' => 0, 'quantity' => 10, 'barcode' => 'NYC'.random_int(100000, 999999)], $o));
        $p->id = Product::newId();
        $p->save();

        return $p;
    }

    private function seller(array $o = []): Seller
    {
        return Seller::create(array_merge(['name' => 'Kultura Shop', 'platform' => 'Physical store', 'phone' => '0917 111 2222'], $o));
    }

    public function test_seller_profile_can_be_created_and_edited(): void
    {
        $this->actingAs($this->staff(4, 'clerk'), 'staff');

        $r = $this->post('/admin/sellers', ['name' => 'Kultura Shop', 'contact_person' => 'Ana', 'platform' => 'Shopee', 'active' => '1']);
        $seller = Seller::firstWhere('name', 'Kultura Shop');
        $r->assertRedirect(route('admin.sellers.show', $seller));
        $this->assertSame('Shopee', $seller->platform);
        $this->assertTrue($seller->active);

        $this->put("/admin/sellers/{$seller->id}", ['name' => 'Kultura Shop Makati', 'active' => '0'])->assertRedirect();
        $this->assertFalse($seller->fresh()->active);
        $this->get('/admin/sellers')->assertOk()->assertDontSee('Kultura Shop Makati');
        $this->get('/admin/sellers?show=all')->assertOk()->assertSee('Kultura Shop Makati');
    }

    public function test_sending_a_parcel_takes_stock_out_and_logs_where_it_went(): void
    {
        $this->actingAs($this->staff(4, 'clerk'), 'staff');
        $seller = $this->seller();
        $m = $this->product(['size' => 'M', 'quantity' => 10]);
        $l = $this->product(['size' => 'L', 'quantity' => 4]);

        $r = $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'courier' => 'J&T Express',
            'tracking_no' => 'JT123', 'qty' => [$m->id => 3, $l->id => 4]]);

        $parcel = Parcel::first();
        $r->assertRedirect(route('admin.parcels.show', $parcel));
        $this->assertSame('PCL-00001', $parcel->code);
        $this->assertSame('in_transit', $parcel->status);
        $this->assertSame(7, (int) $parcel->lines()->sum('quantity'));
        $this->assertSame(7, $m->fresh()->quantity);
        $this->assertSame(0, $l->fresh()->quantity);
        $this->assertSame(-3, (int) DB::table('stock_movements')->where('product_id', $m->id)->where('reason', 'parcel')->where('reference', 'PCL-00001')->sum('change_qty'));

        $this->get('/admin/parcels/PCL-00001')->assertOk()->assertSee('JT123')->assertSee('Nycah Signature');
        $this->get("/admin/inventory/{$m->id}/details")->assertOk()->assertSee('Sent to seller')->assertSee('PCL-00001');
    }

    public function test_cannot_send_more_than_on_hand_or_an_empty_parcel(): void
    {
        $this->actingAs($this->staff(4, 'clerk'), 'staff');
        $seller = $this->seller();
        $p = $this->product(['quantity' => 2]);

        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$p->id => 5]])
            ->assertSessionHasErrors('items');
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$p->id => 0]])
            ->assertSessionHasErrors('items');
        $this->assertSame(0, Parcel::count());
        $this->assertSame(2, $p->fresh()->quantity);
    }

    public function test_returns_and_cancelling_put_stock_back(): void
    {
        $this->actingAs($this->staff(4, 'clerk'), 'staff');
        $seller = $this->seller();
        $p = $this->product(['quantity' => 10]);
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$p->id => 6]]);
        $parcel = Parcel::first();
        $line = $parcel->lines()->first();

        $this->post("/admin/parcels/{$parcel->code}/returns", ['returned' => [$line->id => 2]])->assertRedirect();
        $this->assertSame(2, $line->fresh()->returned);
        $this->assertSame(6, $p->fresh()->quantity);

        $this->post("/admin/parcels/{$parcel->code}/returns", ['returned' => [$line->id => 9]])->assertSessionHasErrors('returns');

        $this->put("/admin/parcels/{$parcel->code}", ['status' => 'delivered', 'delivered_on' => now()->toDateString()])->assertRedirect();
        $this->assertSame('delivered', $parcel->fresh()->status);

        $this->post("/admin/parcels/{$parcel->code}/cancel")->assertRedirect();
        $this->assertSame('cancelled', $parcel->fresh()->status);
        $this->assertSame(10, $p->fresh()->quantity);    // the 4 still with the seller came back
        $this->assertSame(6, $line->fresh()->returned);
    }

    public function test_seller_dashboard_shows_what_was_sent_and_what_they_hold(): void
    {
        $this->actingAs($this->staff(4, 'clerk'), 'staff');
        $seller = $this->seller();
        $black = $this->product(['name' => 'Nycah Upside Dream', 'color' => 'Black', 'quantity' => 10]);
        $white = $this->product(['name' => 'Nycah Rooted', 'color' => 'White', 'size' => 'XL', 'quantity' => 10]);
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$black->id => 5, $white->id => 2]]);
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$black->id => 1]]);

        $this->get("/admin/sellers/{$seller->id}")->assertOk()
            ->assertSee('Kultura Shop')->assertSee('Nycah Upside Dream')->assertSee('Nycah Rooted')
            ->assertSee('PCL-00001')->assertSee('PCL-00002')->assertSee('Pieces sent per month')->assertSee('What Kultura Shop holds now');
        $this->get('/admin/sellers')->assertOk()->assertSee('Kultura Shop');
        $this->get('/admin/parcels?seller='.$seller->id)->assertOk()->assertSee('PCL-00002');
    }

    public function test_product_reports_list_and_detail(): void
    {
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $seller = $this->seller();
        $p = $this->product(['quantity' => 8]);
        $sibling = $this->product(['size' => 'XL', 'quantity' => 3]);
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$p->id => 3]]);

        $this->get('/admin/inventory')->assertOk()->assertSee(route('admin.reports.product', $p), false);
        $this->get('/admin/reports/products')->assertOk()->assertSee('Nycah Signature')->assertSee('Product reports');
        $this->get('/admin/reports/products?sort=held')->assertOk();
        $this->get("/admin/reports/products/{$p->id}")->assertOk()
            ->assertSee('Every piece accounted for')->assertSee('Kultura Shop')->assertSee('PCL-00001')
            ->assertSee('All sizes and colours')->assertSee(route('admin.reports.product', $sibling), false);
    }

    public function test_deleting_a_parcel_or_seller_restocks_and_keeps_a_copy(): void
    {
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $seller = $this->seller();
        $p = $this->product(['quantity' => 10]);
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$p->id => 4]]);
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString(), 'qty' => [$p->id => 3]]);
        $line = Parcel::where('code', 'PCL-00001')->first()->lines()->first();
        $this->post('/admin/parcels/PCL-00001/returns', ['returned' => [$line->id => 1]]);
        $this->assertSame(4, $p->fresh()->quantity);

        $this->delete('/admin/parcels/PCL-00001', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->delete('/admin/parcels/PCL-00001', ['reason' => 'recorded by mistake'])->assertRedirect();
        $this->delete('/admin/parcels/PCL-00001', ['reason' => 'again'])->assertRedirect();      // already gone
        $this->assertNull(Parcel::where('code', 'PCL-00001')->first());
        $this->assertSame(7, $p->fresh()->quantity);                                            // the 3 still held came back
        $snap = json_decode(DB::table('pos_fin_audit')->where('subject', 'parcel')->value('before'), true);
        $this->assertSame(4, $snap['lines'][0]['quantity']);
        $this->assertSame(3, $snap['restocked']);

        $this->delete("/admin/sellers/{$seller->id}", ['reason' => 'no longer a partner'])->assertRedirect(route('admin.sellers.index'));
        $this->assertNull(Seller::find($seller->id));
        $this->assertSame(0, Parcel::count());
        $this->assertSame(10, $p->fresh()->quantity);                                           // PCL-00002's 3 came back too
        $this->assertSame(['parcel', 'parcel', 'seller'], DB::table('pos_fin_audit')->orderBy('id')->pluck('subject')->all());
        $this->get('/admin/financials/history?subject=seller')->assertOk()->assertSee('Kultura Shop')->assertSee('no longer a partner');
        $this->get('/admin/financials/history?subject=parcel')->assertOk()->assertSee('PCL-00001');

        $other = $this->seller(['name' => 'Other']);
        $this->actingAs($this->staff(4, 'clerk'), 'staff');                                      // stock clerks cannot delete
        $this->delete("/admin/sellers/{$other->id}", ['reason' => 'x'])->assertForbidden();
    }

    public function test_cashiers_cannot_open_parcels_and_clerks_without_adjust_cannot_send(): void
    {
        $seller = $this->seller();
        $this->actingAs($this->staff(3, 'cashier'), 'staff');
        $this->get('/admin/sellers')->assertForbidden();
        $this->get('/admin/parcels')->assertForbidden();
        $this->post('/admin/parcels', ['seller_id' => $seller->id, 'sent_on' => now()->toDateString()])->assertForbidden();
    }
}
