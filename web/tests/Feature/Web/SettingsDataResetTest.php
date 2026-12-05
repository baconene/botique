<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Staff;
use App\Services\Pos\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Settings → Delete all data: Admin only, password + typed phrase, keeps staff accounts. */
class SettingsDataResetTest extends TestCase
{
    use RefreshDatabase;

    private function staff(int $role, string $name): Staff
    {
        $s = new Staff(['username' => $name, 'display_name' => ucfirst($name), 'role_id' => $role, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    private function seedShop(Staff $by): void
    {
        $p = new Product(['barcode' => 'BTQ000501', 'name' => 'Linen Dress', 'price' => '100.00', 'quantity' => 5]);
        $p->id = Product::newId();
        $p->save();
        $this->actingAs($by, 'staff')->postJson('/admin/pos/sale', ['client_ref' => 'x', 'payment_method' => 'Cash',
            'lines' => [['product_id' => $p->id, 'quantity' => 1]]])->assertCreated();
    }

    public function test_admin_deletes_all_data_but_keeps_staff(): void
    {
        $admin = $this->staff(1, 'owner');
        $this->staff(3, 'maria');
        $this->seedShop($admin);
        DB::table('settings')->insert(['name' => 'TaxRatePercent', 'value' => '12']);

        $this->get('/admin/settings')->assertOk()->assertSee('Delete all data')->assertSee('Download a backup first');
        $this->post('/admin/settings/data/reset', ['password' => 'secret123', 'confirm' => 'DELETE'])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertSame(0, DB::table('products')->count());
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('sale_lines')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(2, Staff::count(), 'staff accounts kept');
        $this->assertSame(1, DB::table('pos_deleted_products')->where('barcode', 'BTQ000501')->count(), 'registers are told the item is gone');
        $this->assertSame('12', DB::table('settings')->where('name', 'TaxRatePercent')->value('value'), 'settings kept unless ticked');
        $this->assertSame(1001, (int) DB::table('counters')->where('name', 'sale')->value('value'), 'receipt numbers continue');
        $this->get('/admin/settings')->assertSee('Last deleted');
    }

    public function test_reset_settings_option_restores_defaults(): void
    {
        $admin = $this->staff(1, 'owner');
        DB::table('settings')->insert(['name' => 'TaxRatePercent', 'value' => '12']);
        $this->actingAs($admin, 'staff')->post('/admin/settings/data/reset', ['password' => 'secret123', 'confirm' => 'DELETE', 'reset_settings' => '1'])->assertRedirect();
        $this->assertNull(DB::table('settings')->where('name', 'TaxRatePercent')->value('value'));
    }

    public function test_wrong_password_or_phrase_deletes_nothing(): void
    {
        $admin = $this->staff(1, 'owner');
        $this->seedShop($admin);
        $this->post('/admin/settings/data/reset', ['password' => 'wrong-pass', 'confirm' => 'DELETE'])->assertSessionHasErrors('password', null, 'reset');
        $this->post('/admin/settings/data/reset', ['password' => 'secret123', 'confirm' => 'delete'])->assertSessionHasErrors('confirm', null, 'reset');
        $this->post('/admin/settings/data/reset', ['password' => 'secret123'])->assertSessionHasErrors('confirm');
        $this->assertSame(1, DB::table('products')->count());
        $this->assertSame(1, DB::table('sales')->count());
    }

    public function test_only_admins_can_delete_or_download_everything(): void
    {
        $admin = $this->staff(1, 'owner');
        $this->seedShop($admin);
        $this->actingAs($this->staff(2, 'manager'), 'staff');   // managers can manage settings, but not delete all data
        $this->get('/admin/settings')->assertOk()->assertDontSee('Delete all data');
        $this->post('/admin/settings/data/reset', ['password' => 'secret123', 'confirm' => 'DELETE'])->assertForbidden();
        $this->get('/admin/settings/data/backup')->assertForbidden();
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_backup_downloads_everything_that_would_be_deleted(): void
    {
        $admin = $this->staff(1, 'owner');
        $this->seedShop($admin);
        $json = json_decode($this->get('/admin/settings/data/backup')->assertOk()->streamedContent(), true);
        $this->assertSame('Boutique POS', $json['app']);
        $this->assertCount(1, $json['tables']['products']);
        $this->assertCount(1, $json['tables']['sales']);
        $this->assertArrayHasKey('stock_movements', $json['tables']);
    }
}
