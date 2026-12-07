<?php

use App\Services\Pos\Inventory;
use App\Services\Pos\PosSettings;
use Database\Seeders\BoutiqueProductSeeder;
use Database\Seeders\NycahInventorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data migration: loads Nycah Clothing's stock count of 2026-12-07 the first time `php artisan migrate`
 * runs (Forge's deploy script already does that), so nobody has to run a seeder on the server.
 *
 *  - Adds the counted items (NycahInventorySeeder). Items that already exist are left alone.
 *  - Removes the sample "Demo item" products from `pos:demo-data`, but only those that were never sold,
 *    so the real collection isn't mixed with demo stock. Sold demo items stay for the sales history.
 *  - Names the store "Nycah Clothing" and uses the NYC barcode prefix, unless the shop already changed
 *    those settings from their defaults.
 *
 * Skipped in the test suite, whose tests expect an empty catalogue. It never alters or drops POS tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $this->removeUnsoldDemoItems();
        $this->brandStore();
        (new NycahInventorySeeder)->seedStock(app(Inventory::class));
    }

    public function down(): void
    {
        // Stock data is the shop's: it is never removed by rolling back.
    }

    private function removeUnsoldDemoItems(): void
    {
        $ids = DB::table('products')->where('notes', BoutiqueProductSeeder::NOTE)
            ->whereNotIn('id', DB::table('sale_lines')->select('product_id'))
            ->pluck('id');

        foreach ($ids->chunk(200) as $chunk) {
            DB::transaction(function () use ($chunk) {
                $rows = DB::table('products')->whereIn('id', $chunk)->get(['id', 'barcode']);
                // Markers let registers that cache the catalogue drop these items too (same as ProductService::delete).
                DB::table('pos_deleted_products')->insert($rows->map(fn ($r) => [
                    'product_id' => $r->id, 'barcode' => $r->barcode, 'deleted_at' => now(),
                ])->all());
                DB::table('product_images')->whereIn('product_id', $chunk)->delete();
                DB::table('stock_movements')->whereIn('product_id', $chunk)->delete();
                DB::table('products')->whereIn('id', $chunk)->delete();
            });
        }
    }

    private function brandStore(): void
    {
        $settings = app(PosSettings::class);
        $current = $settings->all();
        $changes = [];
        if ($current['StoreName'] === PosSettings::DEFAULTS['StoreName']) {
            $changes['StoreName'] = 'Nycah Clothing';
        }
        if ($current['BarcodePrefix'] === PosSettings::DEFAULTS['BarcodePrefix']) {
            $changes['BarcodePrefix'] = 'NYC';
        }
        if ($changes) {
            $settings->update($changes);
        }
    }
};
