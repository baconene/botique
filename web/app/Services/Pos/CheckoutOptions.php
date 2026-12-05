<?php

namespace App\Services\Pos;

use Illuminate\Support\Facades\DB;

/**
 * Checkout lists the shop edits in Settings: where a sale came from (sales channels such as
 * In store, Online, Shopee) and how it was paid (payment tenders). Stored in the shared
 * `settings` table as JSON under "Checkout.channels" and "Checkout.tenders".
 */
class CheckoutOptions
{
    /** The Windows registers always offer these three, so the server always accepts them. */
    public const BUILT_IN_TENDERS = ['Cash', 'Card', 'Other'];

    /** Longest value per list (sales.channel is VARCHAR(40), sales.payment_method VARCHAR(20)). */
    public const LIMITS = ['channels' => 40, 'tenders' => 20];

    public const MAX_VALUES = 30;

    public const DEFAULTS = [
        'channels' => ['In store', 'Online', 'Shopee'],
        'tenders' => ['Cash', 'Card', 'GCash', 'Other'],
    ];

    /** @return list<string> Never empty: an empty or unreadable list falls back to the defaults. */
    public function get(string $list): array
    {
        $stored = DB::table('settings')->where('name', 'Checkout.'.$list)->value('value');
        $values = $stored === null ? null : json_decode($stored, true);

        return is_array($values) && $values ? array_values($values) : self::DEFAULTS[$list];
    }

    public function channels(): array
    {
        return $this->get('channels');
    }

    public function tenders(): array
    {
        return $this->get('tenders');
    }

    /** Tenders a sale may use: the configured ones plus the registers' built-in Cash / Card / Other. */
    public function acceptedTenders(): array
    {
        return array_values(array_unique(array_merge($this->tenders(), self::BUILT_IN_TENDERS)));
    }

    /** @param  list<string>  $values */
    public function save(string $list, array $values): void
    {
        DB::table('settings')->updateOrInsert(['name' => 'Checkout.'.$list], ['value' => json_encode(array_values($values), JSON_THROW_ON_ERROR)]);
    }

    /** Sales from the Windows registers carry no channel; they were rung up in the shop. */
    public static function label(?string $channel): string
    {
        return trim((string) $channel) !== '' ? (string) $channel : 'In store';
    }
}
