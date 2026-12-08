<?php

namespace App\Services\Pos;

use App\Models\Pos\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * "Delete all data" from Settings: clears the shop's items, stock history and sales, and keeps the staff
 * accounts and user types. Admin only, after the admin re-enters their password (SettingsController).
 *
 * Kept on purpose:
 *  - staff, staff_roles, sign-in sessions and API tokens (the users);
 *  - external seller profiles (their parcels are deleted with the stock history);
 *  - finance settings and tender QR codes (financial adjustments and order cancellations are deleted with the sales);
 *  - receipt and barcode counters, so numbers continue and an old printed receipt or label never matches a
 *    new sale or item;
 *  - store settings, unless the admin also ticks "reset store settings".
 * Every deleted item gets a pos_deleted_products marker, so registers that cache the catalogue drop it too.
 */
class DataReset
{
    /** Tables cleared, in a safe order (lines before sales). */
    public const TABLES = ['pos_fin_adjustments', 'pos_sale_cancellations', 'pos_sale_discounts', 'pos_sale_line_discounts', 'pos_parcel_lines', 'pos_parcels', 'sale_lines', 'sales', 'pos_sale_requests', 'stock_movements', 'product_images', 'products'];

    /** What would be deleted right now. */
    public function counts(): array
    {
        return [
            'products' => DB::table('products')->count(),
            'units' => (int) DB::table('products')->where('quantity', '>', 0)->sum('quantity'),
            'sales' => DB::table('sales')->count(),
            'movements' => DB::table('stock_movements')->count(),
            'photos' => DB::table('product_images')->count(),
        ];
    }

    /**
     * Everything this reset can delete, as JSON-ready data, for the "Download a backup" button.
     * Photos are listed by path or link; the uploaded image files themselves are not included.
     */
    public function backup(): array
    {
        $tables = ['products', 'product_images', 'sales', 'sale_lines', 'stock_movements', 'settings', 'counters', 'pos_sellers', 'pos_parcels', 'pos_parcel_lines', 'pos_fin_adjustments', 'pos_sale_cancellations', 'pos_sale_discounts', 'pos_sale_line_discounts', 'pos_fin_audit'];

        return [
            'app' => 'Boutique POS',
            'exported_at' => now()->toIso8601String(),
            'schema_version' => (int) DB::table('schema_info')->max('version'),
            'tables' => collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->get()->all()])->all(),
        ];
    }

    /** @return array<string,int> how many rows were deleted per kind */
    public function run(Staff $by, bool $resetSettings = false): array
    {
        $before = $this->counts();
        $files = DB::table('product_images')->pluck('path')
            ->reject(fn ($p) => preg_match('#^https?://#i', (string) $p))->unique()->values();

        DB::transaction(function () use ($resetSettings) {
            // Registers that cache the catalogue learn about each deletion through these markers.
            DB::table('products')->select(['id', 'barcode'])->orderBy('id')->chunk(500, function ($rows) {
                DB::table('pos_deleted_products')->insert($rows->map(fn ($p) => [
                    'product_id' => $p->id, 'barcode' => $p->barcode, 'deleted_at' => now(),
                ])->all());
            });
            DB::table('pos_fin_adjustments')->whereNotNull('reverses_id')->delete();   // reversals point at their originals
            foreach (self::TABLES as $table) {
                DB::table($table)->delete();
            }
            if ($resetSettings) {
                DB::table('settings')->delete();   // store details, tax, checkout and catalogue lists go back to defaults
            }
        });

        foreach ($files as $path) {
            Storage::disk(ProductImages::DISK)->delete($path);
        }

        $note = ['at' => now()->toIso8601String(), 'by' => $by->username, 'deleted' => $before, 'settings_reset' => $resetSettings];
        DB::table('settings')->updateOrInsert(['name' => 'Data.lastReset'], ['value' => json_encode($note)]);
        Log::warning('POS data deleted from Settings', $note);

        return $before;
    }

    /** When the data was last deleted, and by whom (shown in Settings). */
    public function lastReset(): ?array
    {
        $raw = DB::table('settings')->where('name', 'Data.lastReset')->value('value');

        return $raw ? json_decode($raw, true) : null;
    }
}
