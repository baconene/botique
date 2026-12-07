<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Services\Pos\Inventory;
use Database\Seeders\NycahInventorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NycahInventorySeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_the_december_count_once(): void
    {
        $added = (new NycahInventorySeeder)->seedStock(app(Inventory::class));

        $this->assertSame(181, $added);
        $this->assertSame(181, Product::count());
        $this->assertSame(411, (int) Product::sum('quantity'));
        $this->assertSame(411, (int) DB::table('stock_movements')->where('reference', NycahInventorySeeder::REFERENCE)->sum('change_qty'));
        $this->assertSame(181, Product::distinct()->count('barcode'));

        $rust3xl = Product::where('name', 'Nycah Petal Story Semi-Crop Tee for Womens')->where('color', 'Rust')->where('size', '3XL')->first();
        $this->assertSame(4, $rust3xl->quantity);
        $this->assertSame("Ladies' Crop Tops", $rust3xl->category);

        // Running it again never duplicates items or touches their stock.
        $rust3xl->update(['quantity' => 1]);
        $this->assertSame(0, (new NycahInventorySeeder)->seedStock(app(Inventory::class)));
        $this->assertSame(181, Product::count());
        $this->assertSame(1, $rust3xl->fresh()->quantity);
    }

    public function test_storefront_shows_the_collection_and_logo(): void
    {
        (new NycahInventorySeeder)->seedStock(app(Inventory::class));

        $this->get('/')->assertOk()
            ->assertSee('images/nycah-logo.jpg', false)
            ->assertSee('Unisex T-Shirts')
            ->assertSee('Message us for price');
        $this->get('/shop?category=Unisex+T-Shirts')->assertOk()->assertSee('Nycah Upside Dream');
    }
}
