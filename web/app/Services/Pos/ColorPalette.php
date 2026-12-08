<?php

namespace App\Services\Pos;

use Illuminate\Support\Facades\DB;

/**
 * The shop's own colour swatches: colour name → hex picked with a colour picker in Inventory or Settings.
 * Stored as JSON in `settings` (Catalogue.colorHex), so the POS tables and the Windows app are unchanged.
 * A product can name several colours in its colour field ("Black, Red"); each name gets its own swatch.
 * Look::hex / Look::swatch read this first, so Inventory and the storefront always show the same colour.
 */
class ColorPalette
{
    public const KEY = 'Catalogue.colorHex';

    private static ?array $cache = null;

    /** @return array<string, array{name: string, hex: string}> keyed by lower-case name */
    public static function all(): array
    {
        if (self::$cache === null) {
            try {
                $raw = DB::table('settings')->where('name', self::KEY)->value('value');
                self::$cache = $raw ? (json_decode($raw, true) ?: []) : [];
            } catch (\Throwable) {
                self::$cache = [];   // e.g. before migrations ran
            }
        }

        return self::$cache;
    }

    public static function hexFor(string $name): ?string
    {
        $k = mb_strtolower(trim($name));

        return $k === '' ? null : (self::all()[$k]['hex'] ?? null);
    }

    /** Saves name → hex pairs (adds new names, updates existing ones). Invalid hex values are ignored. */
    public static function set(array $pairs): void
    {
        $all = self::all();
        foreach ($pairs as $name => $hex) {
            $name = trim((string) $name);
            $hex = mb_strtolower(trim((string) $hex));
            if ($name === '' || mb_strlen($name) > 60 || ! preg_match('/^#[0-9a-f]{6}$/', $hex)) {
                continue;
            }
            $all[mb_strtolower($name)] = ['name' => $name, 'hex' => $hex];
        }
        if (count($all) > 500) {
            $all = array_slice($all, -500, null, true);
        }
        DB::table('settings')->updateOrInsert(['name' => self::KEY], ['value' => json_encode($all, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        self::$cache = $all;
    }

    /** Splits a product colour field into its colour names: "Black, Red" / "Black & Red" / "Black + Red". */
    public static function split(?string $color): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\s*[,&+]\s*/u', (string) $color) ?: []), fn ($c) => $c !== ''));
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
