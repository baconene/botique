<?php

namespace Database\Seeders;

use App\Models\Pos\Product;
use App\Services\Pos\Inventory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Nycah Clothing's real stock count as of 7 December 2026 (from the shop's inventory sheet).
 * Every colour/size is its own POS item with a barcode; sizes counted at 0 are kept as sold-out items,
 * so the storefront shows them crossed out and they can be restocked later.
 *
 * Runs automatically once, from the migration 2026_12_07_000001_seed_nycah_inventory (so a Forge deploy
 * with `php artisan migrate --force` loads it). It is also safe to run again by hand:
 *
 *   php artisan db:seed --class=NycahInventorySeeder
 *
 * An item whose name, colour and size already exist is left alone (its stock is never overwritten).
 * Prices are not on the sheet, so items start at ₱0.00: set them in Inventory → Edit.
 */
class NycahInventorySeeder extends Seeder
{
    public const BRAND = 'Nycah';

    public const NOTE = 'Stock count 2026-12-07';

    /** Reference written on the opening stock movement of each item. */
    public const REFERENCE = 'count-2026-12-07';

    private const CROP_SIZES = ['S', 'M', 'L', 'XL', '2XL', '3XL'];

    private const TEE_SIZES = ['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL'];

    /** category => [sizes, [[name, colour, quantities in the order of sizes], ...]] */
    public const STOCK = [
        "Ladies' Crop Tops" => [self::CROP_SIZES, [
            ['Nycah Classic Semi-Crop Tee for Womens', 'Rust', [0, 1, 2, 3, 3, 3]],
            ['Nycah Classic Semi-Crop Tee for Womens', 'Moss Green', [0, 2, 2, 2, 2, 3]],
            ['Nycah Classic Semi-Crop Tee for Womens', 'Black', [0, 1, 2, 3, 3, 3]],
            ['Nycah Classic Semi-Crop Tee for Womens', 'Navy Blue', [0, 1, 2, 1, 2, 2]],
            ['Nycah Petal Story Semi-Crop Tee for Womens', 'Moss Green', [0, 2, 2, 4, 3, 3]],
            ['Nycah Petal Story Semi-Crop Tee for Womens', 'Black', [0, 3, 3, 2, 1, 2]],
            ['Nycah Petal Story Semi-Crop Tee for Womens', 'Rust', [0, 2, 3, 3, 1, 4]],
            ['Nycah Petal Story Semi-Crop Tee for Womens', 'Navy Blue', [0, 3, 2, 3, 2, 2]],
        ]],
        'Unisex T-Shirts' => [self::TEE_SIZES, [
            ['Nycah Varsity Font', 'Black', [0, 0, 4, 1, 5, 3, 5]],
            ['Nycah Proven Growth', 'Black', [0, 0, 3, 8, 6, 8, 6]],
            ['Nycah One Vision', 'Black', [0, 3, 5, 5, 8, 10, 6]],
            ['Nycah Brotherhood', 'White', [0, 2, 4, 0, 10, 7, 7]],
            ['Nycah Rooted', 'White', [1, 2, 6, 3, 6, 6, 5]],
            ['Nycah Hustle Hero', 'Black', [0, 1, 1, 0, 3, 2, 3]],
            ['Nycah Signature', 'Black', [4, 0, 1, 0, 0, 1, 5]],
            ['Nycah Signature', 'White', [3, 0, 3, 2, 1, 2, 2]],
            ['Nycah Nostalgia', 'White', [0, 3, 2, 2, 4, 5, 7]],
            ['Nycah Pop Graphic', 'Red', [0, 3, 1, 1, 1, 4, 0]],
            ['Nycah Upside Dream', 'Black', [0, 2, 6, 5, 5, 9, 9]],
            ['Nycah Reggae', 'Black', [0, 5, 1, 0, 0, 0, 0]],
            ['Nycah Luck We Create', 'Gray', [0, 1, 2, 0, 1, 0, 0]],
            ['Nycah Melt Drip Logo', 'Gray', [0, 3, 0, 0, 0, 1, 0]],
            ['Nycah MONO-X', 'Black', [0, 2, 4, 0, 5, 5, 3]],
            ['Nycah Board Life', 'White', [0, 2, 0, 0, 1, 4, 3]],
            ['Nycah Paradise', 'White', [0, 1, 0, 2, 4, 0, 0]],
            ['Nycah Paradise', 'Black', [0, 2, 0, 0, 2, 2, 0]],
            ['Nycah Dream Catcher', 'Black', [0, 3, 3, 0, 1, 7, 0]],
        ]],
    ];

    public function run(): void
    {
        $added = $this->seedStock(app(Inventory::class));
        if ($this->command) {
            $this->command->info("Added {$added} Nycah items ({$this->units()} pieces counted on 2026-12-07).");
        }
    }

    /** Adds every missing colour/size and returns how many items were created. */
    public function seedStock(Inventory $inventory): int
    {
        $added = 0;
        DB::transaction(function () use ($inventory, &$added) {
            foreach (self::rows() as [$category, $name, $color, $size, $qty]) {
                $exists = Product::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                    ->whereRaw('LOWER(TRIM(color)) = ?', [mb_strtolower($color)])
                    ->whereRaw('UPPER(TRIM(size)) = ?', [$size])->exists();
                if ($exists) {
                    continue;
                }
                $p = new Product([
                    'name' => $name, 'brand' => self::BRAND, 'category' => $category, 'color' => $color, 'size' => $size,
                    'price' => 0, 'cost' => 0, 'quantity' => $qty, 'reorder_level' => 1, 'notes' => self::NOTE,
                ]);
                $p->id = Product::newId();
                $p->barcode = $inventory->nextBarcode();
                $p->save();
                $inventory->log($p->id, $qty, 'stock count', self::REFERENCE, 'web');
                $added++;
            }
        });

        return $added;
    }

    /** @return list<array{0:string,1:string,2:string,3:string,4:int}> category, name, colour, size, quantity */
    public static function rows(): array
    {
        $rows = [];
        foreach (self::STOCK as $category => [$sizes, $styles]) {
            foreach ($styles as [$name, $color, $quantities]) {
                foreach ($sizes as $i => $size) {
                    $rows[] = [$category, $name, $color, $size, (int) $quantities[$i]];
                }
            }
        }

        return $rows;
    }

    public static function units(): int
    {
        return array_sum(array_column(self::rows(), 4));
    }
}
